<?php

namespace celo4ever\fieldslibrary\migrations;

use Craft;
use craft\db\Migration;
use celo4ever\fieldslibrary\install\PageTemplateUpgrade;
use celo4ever\fieldslibrary\presets\ConfigRewrite;

/**
 * Plugin schema 2.27.0, page templates phase B1 (docs/specs/PAGE-TEMPLATES.md §4.6): a page can follow a page template.
 * The page entry type gets the kit's Template field (`fl_page_template`), after its title. Project Config is written
 * only while the project config files are below 2.27.0, as the install bundle's change; other environments take it from
 * the files with `project-config/apply`. Every page stays free: no page is linked by this migration.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-page-template.
 *
 * @internal
 */
class m261129_003100_fl_page_template extends Migration
{
    public const SCHEMA_VERSION = '2.27.0';

    // Pre:  the plugin is installed
    // Post: while the project config files are below SCHEMA_VERSION, the Template field exists and the page entry type
    //       holds it (PageTemplateUpgrade::run()); one line printed per step
    public function safeUp(): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();
        if (!ConfigRewrite::pending($projectConfig->get('plugins.fields-library.schemaVersion', true), self::SCHEMA_VERSION)) {
            echo '    > the project config files are already at ' . self::SCHEMA_VERSION . "\n";

            return true;
        }
        PageTemplateUpgrade::run(static function (string $line): void {
            echo "    > {$line}\n";
        });

        return true;
    }

    // Pre:  none
    // Post: refuses: the field may hold links by now (rollback: the snapshot pre-page-template)
    public function safeDown(): bool
    {
        echo "    > m261129_003100_fl_page_template cannot be reverted: restore the snapshot pre-page-template.\n";

        return false;
    }
}
