<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\BorderSidesUpgrade;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;

/**
 * The 2.5.0 border sides (docs/figma/J8-STYLES.md S4): every stored preset whose nodes set borderSide is
 * rewritten in Project Config through ConfigRewrite by BorderSidesUpgrade, which gives each side or axis its
 * own width group. The registry no longer has borderSide; the HTML is unchanged.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-border-sides.
 *
 * @internal
 */
class m261020_000600_fl_border_sides extends Migration
{
    public const SCHEMA_VERSION = '2.5.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored preset that sets borderSide is rewritten (one line printed
    //       each), or nothing is written and false is returned when an upgraded preset does not validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.5.0: border widths per side',
            static fn (Preset $preset): ?array => BorderSidesUpgrade::upgradeSettings($preset->settings),
        );
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261020_000600_fl_border_sides cannot be reverted: the registry no longer has borderSide. Restore the DDEV snapshot pre-border-sides with the plugin and site code it was taken from.\n";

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
