<?php

namespace celo4ever\fieldslibrary\migrations;

use Craft;
use craft\db\Migration;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\presets\ConfigRewrite;

/**
 * The 2.15.0 Brand, schema 2 (docs/specs/BRAND-TOKENS.md §2, §7): the stored Brand becomes the one place a site's tokens
 * live, in lists a Figma file can add to, drawing the same CSS values (BrandUpgrade): every colour group's ten stops
 * written out, the fonts as a list, the type scale as text styles each with its own letter spacing (in em, from its
 * font's), the spacing and radius as lists. The Figma foundations and the text marks are kept as they are, and no
 * preset changes.
 *
 * Project Config is written only while the project config files are below 2.15.0; an environment whose files hold
 * the change gets it from project-config/apply.
 *
 * down: irreversible; the rollback is the DDEV snapshot taken before it (pre-brand-v2).
 *
 * @internal
 */
class m261117_001800_fl_brand_v2 extends Migration
{
    public const SCHEMA_VERSION = '2.15.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: while the project config files are below 2.15.0 and the stored Brand is of schema 1, it is written as
    //       schema 2 (BrandModel::toConfig() of its upgrade), one line printed per part that moved; otherwise nothing
    //       is written
    public function safeUp(): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();
        $schemaVersion = $projectConfig->get('plugins.fields-library.schemaVersion', true);
        if (!ConfigRewrite::pending($schemaVersion, self::SCHEMA_VERSION)) {
            echo "    > the project config files are at schema {$schemaVersion}: the Brand comes with them\n";

            return true;
        }
        $stored = $projectConfig->get(Brand::CONFIG_PATH);
        if (!is_array($stored)) {
            echo "    > no stored Brand: the defaults are schema 2\n";

            return true;
        }
        if (($stored['schema'] ?? null) === BrandModel::SCHEMA) {
            echo "    > the stored Brand is schema 2 already\n";

            return true;
        }
        $model = BrandModel::fromConfig($stored);
        $projectConfig->set(Brand::CONFIG_PATH, BrandModel::toConfig($model), 'Fields Library 2.15.0: the Brand in schema 2');
        foreach (self::report($stored, $model) as $line) {
            echo "    > {$line}\n";
        }

        return true;
    }

    // Pre:  none
    // Post: prints why the change cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261117_001800_fl_brand_v2 cannot be reverted: restore the DDEV snapshot pre-brand-v2 with the plugin and site code it was taken from.\n";

        return false;
    }

    // Pre:  $stored is the schema-1 map; $model its schema-2 model
    // Post: returns what moved, a line each: the colour groups and their stops, the fonts (a secondary font that was
    //       off, left out), and each text style's letter spacing
    public static function report(array $stored, array $model): array
    {
        $lines = [sprintf('%d colour group(s), %d colours: %s', count($model['colorGroups']), count($model['colors']), implode(', ', array_column($model['colorGroups'], 'slug')))];
        $lines[] = 'fonts: ' . implode(', ', array_map(static fn (array $f): string => "{$f['slug']} ({$f['family']})", $model['fonts']));
        $secondary = $stored['fonts']['secondary'] ?? null;
        if (is_array($secondary) && !(bool) ($secondary['enabled'] ?? false)) {
            $named = array_keys(array_filter(is_array($stored['typeScale'] ?? null) ? $stored['typeScale'] : [], static fn (mixed $role): bool => is_array($role) && ($role['family'] ?? null) === 'secondary'));
            $marks = array_column(array_filter(is_array($stored['marks'] ?? null) ? $stored['marks'] : [], static fn (mixed $mark): bool => is_array($mark) && ($mark['font'] ?? null) === 'secondary'), 'name');
            $lines[] = sprintf(
                'the secondary font (%s) was off, so nothing drew with it: left out%s%s',
                is_string($secondary['family'] ?? null) ? $secondary['family'] : '?',
                $named === [] ? '' : '; the styles that named it draw with the principal one, as they rendered: ' . implode(', ', $named),
                $marks === [] ? '' : '; the marks that named it set no font: ' . implode(', ', $marks),
            );
        }
        $spacings = [];
        foreach ($model['textStyles'] as $style) {
            $spacings[] = "{$style['slug']} {$style['letterSpacings']['base']}em";
        }
        $lines[] = 'letter spacing per text style: ' . implode(', ', $spacings);

        return $lines;
    }
}
