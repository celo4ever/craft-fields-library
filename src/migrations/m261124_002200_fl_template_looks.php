<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;

/**
 * The 2.19.0 template looks (docs/specs/P15-EVERY-VALUE.md): the looks a component's templates and the runtime drew
 * themselves are its preset's values, on nodes of their own, and the runtime marks states its presets style. Every
 * stored preset is rewritten in Project Config through ConfigRewrite: the settings upgrades every rewrite applies turn
 * the choices that only chose a look into values (RetiredChoicesUpgrade), and TemplateLooksUpgrade, applied here only,
 * gives each stored preset what its templates drew, so it renders as before. An unmodified one then equals its shipped
 * file.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-template-looks.
 *
 * @internal
 */
class m261124_002200_fl_template_looks extends Migration
{
    public const SCHEMA_VERSION = '2.19.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored preset of a component whose templates drew a look is rewritten with
    //       it as values, or nothing is written and false is returned when an upgraded preset does not validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.19.0: the looks the templates drew are preset values',
            static fn (Preset $preset): ?array => self::upgrade($preset),
        );
    }

    // Pre:  $preset is a stored preset
    // Post: returns its settings through the upgrades every rewrite applies (among them 2.19.0's retired choices and free
    //       tokens), then with the looks its templates drew (TemplateLooksUpgrade), in the order an import of an older
    //       file takes them (SettingsUpgrades::apply(), then sinceSchema()): a node those upgrades give its settings,
    //       such as a carousel's arrows, takes the looks after them; null when neither changes it
    public static function upgrade(Preset $preset): ?array
    {
        $applied = SettingsUpgrades::apply($preset->component, $preset->variant, $preset->settings);
        $since = SettingsUpgrades::sinceSchema('2.18.0', $preset->component, $preset->variant, $applied['settings']);

        return $applied['applied'] === [] && $since['applied'] === [] ? null : $since['settings'];
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261124_002200_fl_template_looks cannot be reverted: the templates draw no look of their own. Restore the DDEV snapshot pre-template-looks with the plugin and site code it was taken from.\n";

        return false;
    }
}
