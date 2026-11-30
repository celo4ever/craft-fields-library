<?php

namespace celo4ever\fieldslibrary\migrations;

use craft\db\Migration;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\TemplateValuesUpgrade;

/**
 * The 2.6.0 template values (docs/specs/TEMPLATE-VALUES.md): every stored preset that holds the footer newsletter
 * or the featured entries link row, or does not set a value its template used to draw, is rewritten in Project
 * Config through ConfigRewrite by TemplateValuesUpgrade. The dropped nodes leave its settings, and the values
 * become its own, so every preset renders as before.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-template-values.
 *
 * @internal
 */
class m261022_000700_fl_template_values extends Migration
{
    public const SCHEMA_VERSION = '2.6.0';

    // Pre:  the plugin is installed; Project Config is writable
    // Post: as ConfigRewrite::run(): every stored preset the upgrade changes is rewritten (one line printed
    //       each), or nothing is written and false is returned when an upgraded preset does not validate
    public function safeUp(): bool
    {
        return ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.6.0: template values in the presets',
            static fn (Preset $preset): ?array => TemplateValuesUpgrade::upgradeSettings($preset->component, $preset->variant, $preset->settings),
        );
    }

    // Pre:  none
    // Post: prints why the upgrade cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261022_000700_fl_template_values cannot be reverted: the footer newsletter and the featured link row left the manifests, and the templates no longer draw the values the presets took. Restore the DDEV snapshot pre-template-values with the plugin and site code it was taken from.\n";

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
