<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\RetiredChoicesUpgrade;

/**
 * The 2.22.0 Section without its Vertical spacing: the option drew nothing (the CP listing grouped Section presets by it),
 * and the editor offered it as if it did. The listing now groups them by the Space above their root draws. Every stored
 * Section preset is rewritten in Project Config through ConfigRewrite by RetiredChoicesUpgrade, which drops the option;
 * nothing renders differently. An unmodified one then equals its shipped file.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-section-spacing.
 *
 * @internal
 */
class m261126_002500_fl_section_spacing extends Migration
{
    public const SCHEMA_VERSION = '2.22.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored Section preset that holds the Vertical spacing is rewritten without
    //       it, or nothing is written and false is returned when an upgraded preset does not validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.22.0: the Section without its Vertical spacing',
            static fn (Preset $preset): ?array => RetiredChoicesUpgrade::upgradeSettings($preset->component, $preset->settings),
        );
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261126_002500_fl_section_spacing cannot be reverted: the Section presets no longer hold their Vertical spacing. Restore the DDEV snapshot pre-section-spacing with the plugin and site code it was taken from.\n";

        return false;
    }
}
