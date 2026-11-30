<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\DividersUpgrade;
use celo4ever\fieldslibrary\presets\Preset;

/**
 * The 2.21.0 shape dividers (docs/specs/DIVIDERS.md): the Section gained a divider at each edge, 'dividerTop' and
 * 'dividerBottom', hidden until a preset shows them. Every stored Section preset is rewritten in Project Config through
 * ConfigRewrite by DividersUpgrade, applied here only: one that lacks them takes their starting values, hidden, so it
 * draws as before. An unmodified one then equals its shipped file.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-section-dividers.
 *
 * @internal
 */
class m261125_002400_fl_section_dividers extends Migration
{
    public const SCHEMA_VERSION = '2.21.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored Section preset that lacks its dividers is rewritten with them, hidden,
    //       or nothing is written and false is returned when an upgraded preset does not validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.21.0: the Section\'s shape dividers',
            static fn (Preset $preset): ?array => DividersUpgrade::upgradeSettings($preset->component, $preset->variant, $preset->settings),
        );
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261125_002400_fl_section_dividers cannot be reverted: the Section presets hold their dividers. Restore the DDEV snapshot pre-section-dividers with the plugin and site code it was taken from.\n";

        return false;
    }
}
