<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\HoverModelUpgrade;
use celo4ever\fieldslibrary\presets\Preset;

/**
 * The P7 hover model (docs/specs/P7-EDITOR-UX.md): every stored preset whose nodes use a hover animation that
 * P7 replaced (HoverModelUpgrade::REPLACED) is rewritten in Project Config through ConfigRewrite, which
 * applies the whole upgrade list (SettingsUpgrades: this hover model first, then the P8 gate toggles, the
 * 2.4.0 Content subtitle and the 2.5.0 border sides), since the settings are validated against the current
 * manifests. Import upgrades an exported payload through the same list.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-editor-ux.
 *
 * @internal
 */
class m261019_000300_fl_hover_model extends Migration
{
    public const SCHEMA_VERSION = '2.2.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored preset that needs the upgrade is rewritten (one line printed
    //       each), or nothing is written and false is returned when an upgraded preset does not validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(self::SCHEMA_VERSION, 'Fields Library P7: hover model', static fn (Preset $preset): ?array => HoverModelUpgrade::upgradeSettings($preset->settings));
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261019_000300_fl_hover_model cannot be reverted: the replaced hover values no longer exist in the registry. Restore the DDEV snapshot pre-editor-ux with the plugin and site code it was taken from.\n";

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
