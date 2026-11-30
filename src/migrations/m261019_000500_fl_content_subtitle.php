<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\ContentSubtitleUpgrade;
use celo4ever\fieldslibrary\presets\Preset;

/**
 * The 2.4.0 Content subtitle removal (docs/internal/figma/PLAN.md, I0): every stored Content preset that still holds
 * settings for 'heading.subtitle' is rewritten in Project Config through ConfigRewrite by
 * ContentSubtitleUpgrade, which drops them. The Content manifest no longer has a subtitle.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-figma-cleanup.
 *
 * @internal
 */
class m261019_000500_fl_content_subtitle extends Migration
{
    public const SCHEMA_VERSION = '2.4.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored Content preset that holds a subtitle is rewritten (one
    //       line printed each), or nothing is written and false is returned when an upgraded preset does
    //       not validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.4.0: Content without a subtitle',
            static fn (Preset $preset): ?array => ContentSubtitleUpgrade::upgradeSettings($preset->component, $preset->settings),
        );
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261019_000500_fl_content_subtitle cannot be reverted: the Content manifest no longer has a subtitle. Restore the DDEV snapshot pre-figma-cleanup with the plugin and site code it was taken from.\n";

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
