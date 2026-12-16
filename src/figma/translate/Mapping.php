<?php

namespace celo4ever\fieldslibrary\figma\translate;

use celo4ever\fieldslibrary\figma\interpret\Versions;
use celo4ever\fieldslibrary\figma\toolkit\CmsDeclaration;

/**
 * The shared mapping of the imports (docs/figma/CONTRACTS.md §7.1), map.json in the site's
 * fields-library/figma/: what a design system's components and version names are in this site, once for every
 * import. Colours, text styles and spacing need no entry: the Brand's Figma foundations name them (D11).
 *
 * - components: '<fileKey>/<component set>|<style>' => {preset, component, name, status, node}: the style preset (a
 *   button-style or link-style uid) an instance of a Figma component of that file takes, written by `figma/styles`
 *   with the Figma node of the set it read (since 2026-11-27), so a second set of that name in the file is refused
 *   (StylePresetBuilder, styles.set.duplicate) rather than taking the first one's keys and presets;
 *   with its set's `CMS: button` or `CMS: link` line, the only declaration of a button or a link (declaresButton(),
 *   C5). The file scope lets two design systems have a «Button|Style=Primary» each (docs/specs/P4-BRAND.md §9); a key
 *   written before it, '<component set>|<style>', applies to every file, after its file's own;
 * - versions: '<version option>' => '<breakpoint>': a design system's names for its versions (D7), read before
 *   Mobile, Tablet, Desktop and Wide; written by hand.
 * 'status' is 'proposed' until a person confirms it ('confirmed'); both are used. A map written before the one
 * path may still hold 'colors' and 'textStyles' sections: nothing reads them.
 *
 * @internal
 */
final class Mapping
{
    public const SCHEMA = 'figma-map@1';

    // Pre:  $data is a figma-map@1 document, or [] for no mapping; $fileKey is the Figma file read through it, or null
    // Post: the mapping holds its sections (missing ones empty), looking components up for $fileKey (forFile())
    public function __construct(private readonly array $data = [], private readonly ?string $fileKey = null)
    {
    }

    // Pre:  none
    // Post: returns this mapping reading the components of Figma file $fileKey: its own keys ('<fileKey>/…'), then
    //       the keys without a file
    public function forFile(?string $fileKey): self
    {
        return new self($this->data, $fileKey === '' ? null : $fileKey);
    }

    // Pre:  $key is a style key (styleKey()); $fileKey the file it is of, or null
    // Post: returns the map.json key of that style in that file: '<fileKey>/<key>', or $key without a file
    public static function scoped(?string $fileKey, string $key): string
    {
        return $fileKey === null || $fileKey === '' ? $key : "{$fileKey}/{$key}";
    }

    // Pre:  $fileKeys are the Figma files the site knows (its imports, the import line's files, the Brand's)
    // Post: returns preset uid => fileKey for each components entry of one of $fileKeys ('<fileKey>/…', scoped()): the
    //       preset a variant of that file takes, figma/styles' own or one a person pointed it at; a preset two files'
    //       entries name keeps the first in map.json's order; an entry without a file, of another file or without a
    //       preset names none
    public function presetFiles(array $fileKeys): array
    {
        $known = array_flip($fileKeys);
        $files = [];
        foreach (is_array($this->data['components'] ?? null) ? $this->data['components'] : [] as $key => $entry) {
            $fileKey = strstr((string) $key, '/', true);
            if ($fileKey !== false && isset($known[$fileKey]) && is_array($entry) && is_string($entry['preset'] ?? null) && $entry['preset'] !== '') {
                $files[$entry['preset']] ??= $fileKey;
            }
        }

        return $files;
    }

    // Pre:  $components are style component handles (StylePresetBuilder::COMPONENTS' keys)
    // Post: returns preset uid => component for each components entry of one of $components that names a preset, of
    //       every file and every status, in map.json's order, without repeats: the style presets figma/styles made,
    //       or one a person pointed a style at
    public function stylePresets(array $components): array
    {
        $presets = [];
        foreach (is_array($this->data['components'] ?? null) ? $this->data['components'] : [] as $entry) {
            if (is_array($entry) && in_array($entry['component'] ?? null, $components, true) && is_string($entry['preset'] ?? null) && $entry['preset'] !== '') {
                $presets[$entry['preset']] ??= $entry['component'];
            }
        }

        return $presets;
    }

    // Pre:  $set is a component set's name in this mapping's file
    // Post: returns the Figma nodes of the sets figma/styles wrote entries of that name from in that file ('node' of
    //       '<fileKey>/<set>' and '<fileKey>/<set>|…'), in map.json's order, without repeats: more than one, or one
    //       that is not the set at hand, is another set of the same name (F12); entries written before they recorded
    //       their set name none
    public function setNodes(string $set): array
    {
        $own = self::scoped($this->fileKey, $set);
        $nodes = [];
        foreach (is_array($this->data['components'] ?? null) ? $this->data['components'] : [] as $key => $entry) {
            $key = (string) $key;
            if (($key === $own || str_starts_with($key, "{$own}|")) && is_array($entry) && is_string($entry['node'] ?? null) && $entry['node'] !== '') {
                $nodes[$entry['node']] = true;
            }
        }

        return array_keys($nodes);
    }

    // Pre:  $instance is a structure node's {componentId, component, set}
    // Post: returns the entry of the instance's style, or null: the key figma/styles writes for it, its set and its
    //       variant's style properties (styleKeyOf()), or a standalone component's name
    public function component(array $instance): ?array
    {
        $components = is_array($this->data['components'] ?? null) ? $this->data['components'] : [];
        $key = self::styleKeyOf($instance) ?? (string) ($instance['component'] ?? '');
        $entry = $components[self::scoped($this->fileKey, $key)] ?? $components[$key] ?? null;

        return is_array($entry) && is_string($entry['preset'] ?? null) ? $entry : null;
    }

    // Pre:  $instance is a structure node's {componentId, component, set, cms?} (Layers::instance())
    // Post: returns whether the instance is a button or a link (C5): its set's description (a standalone
    //       component's own) declares it (cms: CMS: button or CMS: link, CmsDeclaration), or map.json maps its
    //       component or a variant of its set (mapsSet()). An instance of a declared set whose own variant map.json
    //       does not map is still one (a set not imported yet, or a Style option added since, which Translate
    //       reports as contract.button); any other instance is not, whatever its name
    public function declaresButton(array $instance): bool
    {
        return in_array($instance['cms'] ?? null, [CmsDeclaration::BUTTON, CmsDeclaration::LINK], true) || $this->mapsSet($instance);
    }

    // Pre:  $instance is as declaresButton()'s
    // Post: returns whether map.json maps a variant of the instance's set (a set imported with `figma/styles`), or
    //       the instance's own component outside a set
    public function mapsSet(array $instance): bool
    {
        if ($this->component($instance) !== null) {
            return true;
        }
        $set = $instance['set'] ?? null;
        if (!is_string($set) || $set === '') {
            return false;
        }
        $own = self::scoped($this->fileKey, $set);
        foreach (is_array($this->data['components'] ?? null) ? $this->data['components'] : [] as $key => $entry) {
            $key = (string) $key;
            if (is_array($entry) && is_string($entry['preset'] ?? null) && ($key === $own || str_starts_with($key, "{$own}|") || $key === $set || str_starts_with($key, "{$set}|"))) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $document is a figma-map@1 document, or [] when there is no map.json yet; $set is a component set's name
    //       in Figma file $fileKey (null: keys without a file); $entries are the map entries figma/styles builds for it
    //       (StylePresetBuilder::build()'s 'map': scoped() keys => {component, preset, name, status})
    // Post: returns [the document with the set's entries, the keys dropped, in order]: the set's styles are what
    //       it builds now, so a key of the set in that file that $entries lacks is dropped, and so is the key without
    //       a file that one of $entries now holds (another file's keys are left as they are); an entry a person
    //       confirmed is kept as it is; every other key of $entries takes its new entry
    public static function withStyles(array $document, string $set, array $entries, ?string $fileKey = null): array
    {
        $document = ['schema' => self::SCHEMA] + $document;
        $dropped = [];
        $own = self::scoped($fileKey, $set);
        $legacy = self::unscopedKeys($entries, $fileKey);
        foreach (array_keys(is_array($document['components'] ?? null) ? $document['components'] : []) as $key) {
            $key = (string) $key;
            if ((($key === $own || str_starts_with($key, "{$own}|")) && !isset($entries[$key])) || ($own !== $set && isset($legacy[$key]))) {
                unset($document['components'][$key]);
                $dropped[] = $key;
            }
        }
        foreach ($entries as $key => $entry) {
            if (($document['components'][$key]['status'] ?? null) !== 'confirmed') {
                $document['components'][$key] = $entry;
            }
        }

        return [$document, $dropped];
    }

    // Pre:  $document is a figma-map@1 document; $entries are a set's new entries (withStyles()'s) of Figma file
    //       $fileKey
    // Post: returns the keys of another file, or of none that is not one of $entries' styles, whose entries map
    //       one of $entries' presets: loading them would replace a style preset another design system's instances
    //       take, so figma/styles refuses
    public static function claimedElsewhere(array $document, array $entries, ?string $fileKey): array
    {
        $uids = array_flip(array_filter(array_map(static fn (array $entry): ?string => is_string($entry['preset'] ?? null) ? $entry['preset'] : null, $entries)));
        $own = $fileKey === null || $fileKey === '' ? null : "{$fileKey}/";
        $legacy = self::unscopedKeys($entries, $fileKey);
        $claimed = [];
        foreach (is_array($document['components'] ?? null) ? $document['components'] : [] as $key => $entry) {
            $key = (string) $key;
            $ours = isset($entries[$key]) || ($own !== null && str_starts_with($key, $own)) || isset($legacy[$key]);
            if (is_array($entry) && isset($uids[$entry['preset'] ?? '']) && !$ours) {
                $claimed[] = $key;
            }
        }

        return $claimed;
    }

    // Pre:  $entries are keyed scoped() keys of Figma file $fileKey
    // Post: returns key => true for each entry's key without its file: the form a map written before the file scope
    //       holds the same style in
    private static function unscopedKeys(array $entries, ?string $fileKey): array
    {
        $prefix = $fileKey === null || $fileKey === '' ? '' : "{$fileKey}/";
        $keys = [];
        foreach (array_keys($entries) as $key) {
            $keys[$prefix !== '' && str_starts_with((string) $key, $prefix) ? substr((string) $key, strlen($prefix)) : (string) $key] = true;
        }

        return $keys;
    }

    // Pre:  none
    // Post: returns version option => registry breakpoint, every entry whose breakpoint is a string
    public function versions(): array
    {
        $versions = is_array($this->data['versions'] ?? null) ? $this->data['versions'] : [];

        return array_filter($versions, static fn (mixed $bp): bool => is_string($bp) && $bp !== '');
    }

    // Pre:  $set is a component set's name; $style its style properties' options (property => option)
    // Post: returns the map.json key of that style (J8-STYLES.md S7): '<set>|<property>=<option>, …' over
    //       the style properties sorted by name ('Button|Size=Small, Style=Primary'), or the set's name alone
    //       when it has none
    public static function styleKey(string $set, array $style): string
    {
        ksort($style);

        return $style === [] ? $set : $set . '|' . implode(', ', array_map(static fn (string $property, string $option): string => "{$property}={$option}", array_keys($style), $style));
    }

    // Pre:  $instance is a structure instance {componentId, component, set}
    // Post: returns its style key (styleKey()) from its variant's name ('Size=Small, Style=Primary,
    //       State=Default' → 'Button|Size=Small, Style=Primary'), its role properties (Versions::isRole()) left out,
    //       the set's name alone for a variant without a style property, as figma/styles keys them; null for an
    //       instance of a standalone component
    public static function styleKeyOf(array $instance): ?string
    {
        $set = $instance['set'] ?? null;
        if (!is_string($set) || $set === '') {
            return null;
        }
        $style = [];
        foreach (explode(',', (string) ($instance['component'] ?? '')) as $pair) {
            $parts = array_map('trim', explode('=', $pair, 2));
            [$name, $value] = [$parts[0], $parts[1] ?? null];
            if ($value !== null && !Versions::isRole($name)) {
                $style[$name] = $value;
            }
        }

        return self::styleKey($set, $style);
    }

    // Pre:  $instance is {component, set}
    // Post: returns the instance's full name, '<set>|<variant>' ('<component>' alone outside a set), as Translate's
    //       decisions and messages name it
    public static function componentKey(array $instance): string
    {
        $set = $instance['set'] ?? null;

        return is_string($set) && $set !== '' ? $set . '|' . (string) ($instance['component'] ?? '') : (string) ($instance['component'] ?? '');
    }
}
