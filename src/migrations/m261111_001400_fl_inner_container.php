<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\InnerContainerUpgrade;
use celo4ever\fieldslibrary\presets\Preset;

/**
 * The 2.11.0 container (docs/specs/LAYOUT.md, the inner rule): the nav and the footer hold their content in a Container,
 * so their background spans the screen above the content width. Every stored nav and footer preset is rewritten in
 * Project Config through ConfigRewrite by InnerContainerUpgrade: the groups that lay its content out move from its
 * root to its Container, and it draws as before up to the content width.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-inner-container.
 *
 * @internal
 */
class m261111_001400_fl_inner_container extends Migration
{
    public const SCHEMA_VERSION = '2.11.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored nav and footer preset whose root lays its content out is rewritten
    //       (one line printed each), or nothing is written and false is returned when an upgraded preset does not
    //       validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.11.0: the content in a Container',
            static fn (Preset $preset): ?array => InnerContainerUpgrade::upgradeSettings($preset->component, $preset->settings),
        );
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261111_001400_fl_inner_container cannot be reverted: the nav and footer presets laid their content out in their Container. Restore the DDEV snapshot pre-inner-container with the plugin and site code it was taken from.\n";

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
