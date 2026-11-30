<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\MarqueeLoopUpgrade;
use celo4ever\fieldslibrary\presets\Preset;

/**
 * The 2.25.0 scrolling strips: a strip's speed and way are its preset's Loop duration and Direction. Effects › Animation's
 * seven marquees, whose speed, way, easing and repeats resources/css/animations.css fixed, are two loops, `marquee-x`
 * and `marquee-y`. Every stored preset that holds a retired value is rewritten in Project Config through ConfigRewrite
 * by MarqueeLoopUpgrade, taking the loop with the duration and direction it drew with, so each strip moves as before.
 * An unmodified one then equals its shipped file.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-marquee-loops.
 *
 * @internal
 */
class m261127_002900_fl_marquee_loops extends Migration
{
    public const SCHEMA_VERSION = '2.25.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored preset that holds a retired marquee is rewritten with its loop,
    //       duration and direction, or nothing is written and false is returned when an upgraded preset does not
    //       validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.25.0: the scrolling strips\' speed and way as preset values',
            static fn (Preset $preset): ?array => MarqueeLoopUpgrade::upgradeSettings($preset->settings),
        );
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261127_002900_fl_marquee_loops cannot be reverted: the stored presets no longer hold the retired marquees. Restore the DDEV snapshot pre-marquee-loops with the plugin and site code it was taken from.\n";

        return false;
    }
}
