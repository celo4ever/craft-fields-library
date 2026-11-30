<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\CarouselControlsUpgrade;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;

/**
 * The 2.12.0 carousel controls (docs/specs/CAROUSEL.md): a carousel's rotation control, arrows and dots are elements a
 * preset styles. Every stored carousel and hero-carousel preset is rewritten in Project Config through ConfigRewrite
 * by CarouselControlsUpgrade: each control takes the values that draw it as before, and the toggles Page dots and
 * Prev/Next buttons become the visibility of their controls.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-carousel-controls.
 *
 * @internal
 */
class m261112_001500_fl_carousel_controls extends Migration
{
    public const SCHEMA_VERSION = '2.12.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored carousel and hero-carousel preset with the dots or arrows toggle is
    //       rewritten (one line printed each), or nothing is written and false is returned when an upgraded preset does
    //       not validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.12.0: the carousel controls',
            static fn (Preset $preset): ?array => CarouselControlsUpgrade::upgradeSettings($preset->component, $preset->settings),
        );
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261112_001500_fl_carousel_controls cannot be reverted: the carousel presets style their controls and show them through their visibility. Restore the DDEV snapshot pre-carousel-controls with the plugin and site code it was taken from.\n";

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
