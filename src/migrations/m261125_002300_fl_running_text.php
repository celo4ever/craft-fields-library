<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;

/**
 * The 2.20.0 running text (docs/specs/P15-EVERY-VALUE.md, follow-ups): no preset depends on the site's body rule. Every
 * stored preset is rewritten in Project Config through ConfigRewrite, and RunningTextUpgrade, applied here only, gives
 * the texts that took their type or ink from the site's body the Brand's running-text style and an ink of their own,
 * where neither they nor a node around them sets one, so each draws as before. An unmodified one then equals its
 * shipped file.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-running-text.
 *
 * @internal
 */
class m261125_002300_fl_running_text extends Migration
{
    public const SCHEMA_VERSION = '2.20.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored preset with a text that took its type or ink from the site's body is
    //       rewritten with its own, or nothing is written and false is returned when an upgraded preset does not validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.20.0: the texts take their type and ink from their presets',
            static fn (Preset $preset): ?array => self::upgrade($preset),
        );
    }

    // Pre:  $preset is a stored preset
    // Post: returns its settings through the upgrades every rewrite applies, then with its texts' running-text style and
    //       ink (RunningTextUpgrade), in the order an import of an older file takes them (SettingsUpgrades::apply(),
    //       then sinceSchema()); null when neither changes it
    public static function upgrade(Preset $preset): ?array
    {
        $applied = SettingsUpgrades::apply($preset->component, $preset->variant, $preset->settings);
        $since = SettingsUpgrades::sinceSchema('2.19.0', $preset->component, $preset->variant, $applied['settings']);

        return $applied['applied'] === [] && $since['applied'] === [] ? null : $since['settings'];
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261125_002300_fl_running_text cannot be reverted: the texts no longer take their type from the site's body. Restore the DDEV snapshot pre-running-text with the plugin and site code it was taken from.\n";

        return false;
    }
}
