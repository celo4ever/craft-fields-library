<?php

namespace celo4ever\fieldslibrary\migrations;

use Craft;
use craft\db\Migration;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\presets\ConfigRewrite;

/**
 * The 2.13.0 type scale: a preset's Brand text size applies its slot's weight, line height, family and letter spacing
 * (resources/css/type-scale.css), and the shipped presets' titles take their weight and line height from the Brand
 * instead of setting bold and tight themselves. The headings' defaults became that bold and tight (700, 1.25); a
 * stored heading weight or line height still at its old default (600, 1.1), which nothing read before, takes the new
 * one, so the shipped titles look as they did. A value the site changed keeps it, and now applies.
 *
 * Project Config is written only while the project config files are below 2.13.0; an environment whose files hold
 * the change gets it from project-config/apply.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-type-scale.
 *
 * @internal
 */
class m261113_001600_fl_type_scale extends Migration
{
    public const SCHEMA_VERSION = '2.13.0';

    /** The slots whose defaults changed. */
    public const HEADINGS = ['display', 'h1', 'h2', 'h3'];

    /** [weight, line height] of a heading before and after 2.13.0. */
    public const OLD = [600, 1.1];

    public const NEW = [700, 1.25];

    // Pre:  the plugin is installed; Project Config is writable
    // Post: while the project config files are below 2.13.0, the stored Brand's type scale is upgraded() and written
    //       when a heading value changed, one line printed; otherwise nothing is written
    public function safeUp(): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();
        $schemaVersion = $projectConfig->get('plugins.fields-library.schemaVersion', true);
        if (!self::configPending($schemaVersion)) {
            echo "    > the project config files are at schema {$schemaVersion}: the Brand comes with them\n";

            return true;
        }
        $brand = $projectConfig->get(Brand::CONFIG_PATH);
        if (is_array($brand) && is_array($brand['textStyles'] ?? null)) {
            // A Brand the P6 move wrote in schema 2 (2.15.0 and later): its text styles are the type scale.
            ['textStyles' => $styles, 'slots' => $slots] = self::upgradedStyles($brand['textStyles']);
            if ($slots !== []) {
                $projectConfig->set(Brand::CONFIG_PATH, ['textStyles' => $styles] + $brand, 'Fields Library 2.13.0: the headings take the weight and line height the shipped titles had');
            }
            echo '    > ' . ($slots === [] ? 'no stored heading weight or line height at the old defaults: kept' : implode(', ', $slots) . ": a weight 600 at 700 and a line height 1.1 at 1.25, the shipped titles' look") . "\n";

            return true;
        }
        if (!is_array($brand) || !is_array($brand['typeScale'] ?? null)) {
            echo "    > no stored type scale: the Brand's defaults are the new ones\n";

            return true;
        }
        ['typeScale' => $typeScale, 'slots' => $slots] = self::upgraded($brand['typeScale']);
        if ($slots === []) {
            echo "    > no stored heading weight or line height at the old defaults: kept\n";

            return true;
        }
        $projectConfig->set(Brand::CONFIG_PATH, ['typeScale' => $typeScale] + $brand, 'Fields Library 2.13.0: the headings take the weight and line height the shipped titles had');
        echo '    > ' . implode(', ', $slots) . ": a weight 600 at 700 and a line height 1.1 at 1.25, the shipped titles' look\n";

        return true;
    }

    // Pre:  none
    // Post: prints why the change cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261113_001600_fl_type_scale cannot be reverted: restore the DDEV snapshot pre-type-scale with the plugin and site code it was taken from.\n";

        return false;
    }

    // Pre:  $typeScale is a stored type scale: slot => {family, lineHeight, size, weight}
    // Post: returns {typeScale, slots}: $typeScale with, in each of HEADINGS, a stored weight or line height equal to
    //       its OLD value (as a number) at its NEW one, and the slots that changed in HEADINGS order; a value a slot
    //       does not store already reads as NEW (BrandModel's defaults)
    public static function upgraded(array $typeScale): array
    {
        $slots = [];
        foreach (self::HEADINGS as $slot) {
            $role = $typeScale[$slot] ?? null;
            if (!is_array($role)) {
                continue;
            }
            foreach (['weight', 'lineHeight'] as $i => $key) {
                if (is_numeric($role[$key] ?? null) && abs((float) $role[$key] - self::OLD[$i]) < 1e-9) {
                    $role[$key] = self::NEW[$i];
                }
            }
            if ($role !== $typeScale[$slot]) {
                $typeScale[$slot] = $role;
                $slots[] = $slot;
            }
        }

        return ['typeScale' => $typeScale, 'slots' => $slots];
    }

    // Pre:  $styles is a schema-2 Brand's stored text styles: slug => {weight, lineHeights {base, …}, …}
    // Post: returns {textStyles, slots}: upgraded()'s change on each of HEADINGS' weight and base line height
    public static function upgradedStyles(array $styles): array
    {
        $scale = [];
        foreach (self::HEADINGS as $slot) {
            if (is_array($styles[$slot] ?? null)) {
                $scale[$slot] = ['weight' => $styles[$slot]['weight'] ?? null, 'lineHeight' => $styles[$slot]['lineHeights']['base'] ?? null];
            }
        }
        ['typeScale' => $scale, 'slots' => $slots] = self::upgraded($scale);
        foreach ($slots as $slot) {
            $styles[$slot]['weight'] = $scale[$slot]['weight'];
            $styles[$slot]['lineHeights']['base'] = $scale[$slot]['lineHeight'];
        }

        return ['textStyles' => $styles, 'slots' => $slots];
    }

    // Pre:  $schemaVersion is plugins.fields-library.schemaVersion from the project config files (or null)
    // Post: returns whether the Project Config write is still to make: no schema version, or one below SCHEMA_VERSION
    public static function configPending(mixed $schemaVersion): bool
    {
        return ConfigRewrite::pending($schemaVersion, self::SCHEMA_VERSION);
    }
}
