<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\AnimationSlotsUpgrade;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;

/**
 * The 2.24.0 animation slots (docs/specs/ANIMATIONS.md): the image slots of Hero, Content, CTA, Features, Tabs and Timeline
 * gained a capsule for a block's animation and its pause control (WCAG 2.2.2). Every stored preset of those variants is
 * rewritten in Project Config through ConfigRewrite by AnimationSlotsUpgrade, applied here only: one that lacks them
 * takes their starting values, and its slot's box a place for the control where it sets none, so it draws as before.
 * An unmodified one then equals its shipped file.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-animation-slots.
 *
 * @internal
 */
class m261126_002700_fl_animation_slots extends Migration
{
    public const SCHEMA_VERSION = '2.24.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored preset of a variant with an animation slot that lacks its nodes is
    //       rewritten with them, or nothing is written and false is returned when an upgraded preset does not validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.24.0: the animation slots',
            static fn (Preset $preset): ?array => AnimationSlotsUpgrade::upgradeSettings($preset->component, $preset->variant, $preset->settings),
        );
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261126_002700_fl_animation_slots cannot be reverted: the presets hold their animation slots. Restore the DDEV snapshot pre-animation-slots with the plugin and site code it was taken from.\n";

        return false;
    }
}
