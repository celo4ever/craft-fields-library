<?php

namespace celo4ever\fieldslibrary\brand;

use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\ValidationOutcome;

/**
 * A Brand saved to a file and loaded back (docs/specs/P4-BRAND.md §9): the whole Brand as Project Config stores it at
 * fieldsLibrary.brand (BrandModel::toConfig(), its Figma foundations included), so loading it gives back exactly the
 * Brand that was saved. It moves a Brand between sites and keeps one aside while another is tried, as when each
 * design system of a test campaign brings its own (the importer reads one file's foundations at a time). Pure.
 *
 * File: {schema: fields-library-brand@2, savedAt (ISO 8601), site (the site's name, for a person), brand (the
 * config map)}. A fields-library-brand@1 file holds a schema-1 map, which BrandModel::fromConfig() upgrades.
 *
 * @internal
 */
final class BrandFile
{
    public const SCHEMA = 'fields-library-brand@2';

    // The schemas read() takes: this one, and the one before the Brand's schema 2 (docs/specs/BRAND-TOKENS.md §7).
    public const READS = ['fields-library-brand@1', self::SCHEMA];

    // Pre:  $model is a Brand model; $savedAt an ISO 8601 time; $site the site's name
    // Post: returns the file of $model
    public static function of(array $model, string $savedAt, string $site): array
    {
        return ['schema' => self::SCHEMA, 'savedAt' => $savedAt, 'site' => $site, 'brand' => BrandModel::toConfig($model)];
    }

    // Pre:  $file is a decoded file, or anything
    // Post: returns ['model' => the Brand model the file holds (BrandModel::fromConfig() of its brand, a @1 file's
    //       through BrandUpgrade), or null, 'errors' => refusals at 'file' (not an object, another schema, no brand map,
    //       a @2 file whose brand is not of schema 2)]
    public static function read(mixed $file): array
    {
        if (!is_array($file) || (array_is_list($file) && $file !== [])) {
            return ['model' => null, 'errors' => [ValidationOutcome::error('file', PresetManager::E_INVALID_TYPE, 'A Brand file is a JSON object.')]];
        }
        if (!in_array($file['schema'] ?? null, self::READS, true)) {
            return ['model' => null, 'errors' => [ValidationOutcome::error('file.schema', PresetManager::E_INVALID, sprintf('This is not a Brand file: its schema is %s, not %s.', json_encode($file['schema'] ?? null), self::SCHEMA))]];
        }
        if (!is_array($file['brand'] ?? null) || (array_is_list($file['brand']) && $file['brand'] !== [])) {
            return ['model' => null, 'errors' => [ValidationOutcome::error('file.brand', PresetManager::E_REQUIRED, 'The Brand file holds no brand.')]];
        }

        if ($file['schema'] === self::SCHEMA && ($file['brand']['schema'] ?? null) !== BrandModel::SCHEMA) {
            return ['model' => null, 'errors' => [ValidationOutcome::error('file.brand.schema', PresetManager::E_INVALID, sprintf('A %s file holds a Brand of schema %d.', self::SCHEMA, BrandModel::SCHEMA))]];
        }

        return ['model' => BrandModel::fromConfig($file['schema'] === self::SCHEMA ? $file['brand'] : BrandUpgrade::config($file['brand'])), 'errors' => []];
    }

    // Pre:  $current and $next are Brand models
    // Post: returns what loading $next over $current changes, a line per part that differs, in the Brand page's
    //       order: the colour groups (each named, with its CSS name, on/off and whose stops changed), the gradient, the
    //       Background tones, the timing, the page transitions, the motion system (each choice that changes, from →
    //       to) and its values (how many change), the
    //       fonts, the text styles, the text marks (each named, with its CSS name), the motions (each named, with its CSS
    //       name), the spacing, the layout, the radius
    //       and the Figma file the Brand was loaded from (the file, and whether its foundations changed); [] when nothing
    //       differs
    public static function changes(array $current, array $next): array
    {
        $lines = [];
        $stops = static fn (array $model, string $group): array => array_column(array_filter($model['colors'], static fn (array $c): bool => $c['group'] === $group), 'hex', 'slug');
        $was = array_column($current['colorGroups'], null, 'slug');
        $will = array_column($next['colorGroups'], null, 'slug');
        $groups = [
            'added' => array_diff_key($will, $was),
            'removed' => array_diff_key($was, $will),
            'changed' => array_filter($will, static fn (array $g): bool => isset($was[$g['slug']]) && ($was[$g['slug']] != $g || $stops($current, $g['slug']) != $stops($next, $g['slug']))),
        ];
        foreach ($groups as $what => $list) {
            if ($list !== []) {
                $lines[] = sprintf('Colours %s: %s', $what, implode(', ', array_map(static fn (array $g): string => "{$g['name']} ({$g['slug']}" . ($g['enabled'] ? '' : ', off') . ')', $list)));
            }
        }
        $named = static fn (array $model): array => array_column(array_filter($model['colors'], static fn (array $c): bool => $c['group'] === null), 'hex', 'slug');
        if ($named($current) != $named($next)) {
            $lines[] = 'Named colours';
        }
        if ($current['gradient'] != $next['gradient']) {
            $lines[] = 'Gradient';
        }
        if (BrandGrounds::read($current['grounds'] ?? null) != BrandGrounds::read($next['grounds'] ?? null)) {
            $lines[] = 'Background tones';
        }
        if (BrandTiming::read($current['timing'] ?? null) != BrandTiming::read($next['timing'] ?? null)) {
            $lines[] = 'Timing';
        }
        if (($current['pageTransition'] ?? false) !== ($next['pageTransition'] ?? false)) {
            $lines[] = 'Page transitions';
        }
        $was = BrandMotionSystem::readChoices($current['motionSystem'] ?? null);
        foreach (BrandMotionSystem::readChoices($next['motionSystem'] ?? null) as $key => $option) {
            if ($was[$key] !== $option) {
                $lines[] = "Motion system: {$key} {$was[$key]} → {$option}";
            }
        }
        $was = BrandMotionSystem::values($current);
        $differ = count(array_filter(BrandMotionSystem::values($next), static fn (int|float|string $value, string $key): bool => $was[$key] !== $value, ARRAY_FILTER_USE_BOTH));
        if ($differ > 0) {
            $lines[] = "Motion values: {$differ} changed";
        }
        foreach (['fonts' => ['Fonts', 'family'], 'textStyles' => ['Text styles', 'name']] as $list => [$label, $nameKey]) {
            $was = array_column($current[$list], null, 'slug');
            $will = array_column($next[$list], null, 'slug');
            $differ = array_merge(array_keys(array_diff_key($was, $will)), array_keys(array_filter($will, static fn (array $item): bool => ($was[$item['slug']] ?? null) != $item)));
            if ($differ !== []) {
                $lines[] = "{$label}: " . implode(', ', array_map(static fn (string $slug): string => (string) (($will[$slug] ?? $was[$slug])[$nameKey]), $differ));
            }
        }
        $was = array_column($current['marks'], null, 'slug');
        $will = array_column($next['marks'], null, 'slug');
        $marks = [
            'added' => array_diff_key($will, $was),
            'removed' => array_diff_key($was, $will),
            'changed' => array_filter($will, static fn (array $mark): bool => isset($was[$mark['slug']]) && array_diff_key($was[$mark['slug']], ['uid' => true]) != array_diff_key($mark, ['uid' => true])),
        ];
        foreach ($marks as $what => $list) {
            if ($list !== []) {
                $lines[] = sprintf('Text marks %s: %s', $what, implode(', ', array_map(static fn (array $mark): string => "{$mark['name']} ({$mark['slug']})", $list)));
            }
        }
        // The motions every preset's Motion plays: a file that changes the library's or adds its own says so.
        $was = array_column($current['motions'] ?? [], null, 'slug');
        $will = array_column($next['motions'] ?? [], null, 'slug');
        $motions = [
            'added' => array_diff_key($will, $was),
            'removed' => array_diff_key($was, $will),
            'changed' => array_filter($will, static fn (array $motion): bool => isset($was[$motion['slug']]) && $was[$motion['slug']] != $motion),
        ];
        foreach ($motions as $what => $list) {
            if ($list !== []) {
                $lines[] = sprintf('Motions %s: %s', $what, implode(', ', array_map(static fn (array $motion): string => "{$motion['name']} ({$motion['slug']})", $list)));
            }
        }
        foreach (['spacing' => 'Spacing', 'layout' => 'Layout', 'radius' => 'Radius'] as $key => $label) {
            if ($current[$key] != $next[$key]) {
                $lines[] = $label;
            }
        }
        $was = $current['source'] ?? null;
        $will = $next['source'] ?? null;
        if (array_diff_key($was ?? [], ['loadedAt' => true]) != array_diff_key($will ?? [], ['loadedAt' => true])) {
            $lines[] = 'Figma file: ' . self::sourceText($was) . ' → ' . self::sourceText($will);
        }

        return $lines;
    }

    // Pre:  $source is a model's source, or null
    // Post: returns «“<file name>” (<file key>)», or «none»
    private static function sourceText(?array $source): string
    {
        return $source === null ? 'none' : sprintf('“%s” (%s)', $source['fileName'], $source['fileKey']);
    }
}
