<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\MarqueeControlUpgrade;
use celo4ever\fieldslibrary\presets\Preset;

/**
 * The 2.18.0 marquee control (resources/runtime/HOOKS.md §14, WCAG 2.2.2): Brands › Scroll and the Testimonials scroll
 * and vertical variants gained a pause control, 'marquee.pause'. Every stored preset of those variants is rewritten in
 * Project Config through ConfigRewrite by MarqueeControlUpgrade, applied here only: one that lacks the control takes its
 * starting look, so its button draws as a new preset's does. An unmodified one keeps that state and then equals its
 * shipped file.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-marquee-control.
 *
 * @internal
 */
class m261124_002100_fl_marquee_control extends Migration
{
    public const SCHEMA_VERSION = '2.18.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored preset of a moving variant that lacks its pause control is rewritten
    //       with it, or nothing is written and false is returned when an upgraded preset does not validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.18.0: the marquee pause control',
            static fn (Preset $preset): ?array => MarqueeControlUpgrade::upgradeSettings($preset->component, $preset->variant, $preset->settings),
        );
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261124_002100_fl_marquee_control cannot be reverted: the moving variants hold their pause control. Restore the DDEV snapshot pre-marquee-control with the plugin and site code it was taken from.\n";

        return false;
    }
}
