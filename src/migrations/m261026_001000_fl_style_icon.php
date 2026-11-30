<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\StyleIconUpgrade;

/**
 * The 2.8.0 style icon (docs/specs/P13-STYLE-ICON.md): every stored button or link style is rewritten in Project
 * Config through ConfigRewrite by StyleIconUpgrade: its icon becomes its «Icon» element (hidden for a style with
 * no icon, first in the row for one on the left), its iconGap its gap. The registry no longer has iconGap, and the
 * manifests no longer have the option iconPosition nor the drawing 'none'. A style with no icon renders as before;
 * one with an icon draws it as an <svg> in the button's flex row, spaced by the gap.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-style-icon.
 *
 * @internal
 */
class m261026_001000_fl_style_icon extends Migration
{
    public const SCHEMA_VERSION = '2.8.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored button or link style that holds the old icon options is
    //       rewritten (one line printed each), or nothing is written and false is returned when an upgraded preset
    //       does not validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.8.0: a style\'s icon is an element',
            static fn (Preset $preset): ?array => StyleIconUpgrade::upgradeSettings($preset->component, $preset->settings),
        );
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261026_001000_fl_style_icon cannot be reverted: the registry no longer has iconGap nor the manifests iconPosition. Restore the DDEV snapshot pre-style-icon with the plugin and site code it was taken from.\n";

        return false;
    }

    // Pre:  $schemaVersion is plugins.fields-library.schemaVersion from the project config files (or null)
    // Post: returns whether the Project Config rewrite is still to make: no schema version, or one below
    //       SCHEMA_VERSION
    public static function configPending(mixed $schemaVersion): bool
    {
        return ConfigRewrite::pending($schemaVersion, self::SCHEMA_VERSION);
    }
}
