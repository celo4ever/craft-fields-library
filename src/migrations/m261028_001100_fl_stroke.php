<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\StrokeUpgrade;

/**
 * The 2.9.0 stroke (docs/specs/P14-STROKE.md): every stored preset whose boxShadow holds the inset layers the Figma
 * importer drew a stroke with is rewritten in Project Config through ConfigRewrite by StrokeUpgrade: those layers
 * become the node's stroke, its own inset shadow, and its other shadows stay. Each node paints as before.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-stroke.
 *
 * @internal
 */
class m261028_001100_fl_stroke extends Migration
{
    public const SCHEMA_VERSION = '2.9.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored preset whose boxShadow holds stroke layers is rewritten (one line
    //       printed each), or nothing is written and false is returned when an upgraded preset does not validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.9.0: a stroke is its own group',
            static fn (Preset $preset): ?array => StrokeUpgrade::upgradeSettings($preset->settings),
        );
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261028_001100_fl_stroke cannot be reverted: the stroke layers left boxShadow for the group stroke. Restore the DDEV snapshot pre-stroke with the plugin and site code it was taken from.\n";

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
