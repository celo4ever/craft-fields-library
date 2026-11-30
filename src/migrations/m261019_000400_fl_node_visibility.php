<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\VisibilityUpgrade;

/**
 * The P8 node visibility (docs/specs/P8-VISIBILITY.md): every stored preset whose toggles still hold a gate is
 * rewritten in Project Config through ConfigRewrite by VisibilityUpgrade: a gate that was off becomes the
 * 'hidden' visibility of the nodes it gated, and every gate leaves the toggles. The rendered HTML is the same.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-node-visibility.
 *
 * @internal
 */
class m261019_000400_fl_node_visibility extends Migration
{
    public const SCHEMA_VERSION = '2.3.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored preset that holds a gate is rewritten (one line printed
    //       each), or nothing is written and false is returned when an upgraded preset does not validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library P8: node visibility',
            static fn (Preset $preset): ?array => VisibilityUpgrade::upgradeSettings($preset->component, $preset->variant, $preset->settings),
        );
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261019_000400_fl_node_visibility cannot be reverted: the manifests no longer declare the gate toggles. Restore the DDEV snapshot pre-node-visibility with the plugin and site code it was taken from.\n";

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
