<?php

namespace celo4ever\fieldslibrary\console\controllers;

use Craft;
use craft\console\Controller;
use craft\helpers\FileHelper;
use celo4ever\fieldslibrary\console\InertOutput;
use celo4ever\fieldslibrary\css\SourceList;
use celo4ever\fieldslibrary\install\ContentModel;
use celo4ever\fieldslibrary\install\FrontendStarter;
use celo4ever\fieldslibrary\install\SiteInstaller;
use celo4ever\fieldslibrary\richtext\CkeditorUpgrade;
use celo4ever\fieldslibrary\richtext\RichTextFields;
use yii\console\ExitCode;
use yii\helpers\Console;

/**
 * Sets a site up for Fields Library v2 (docs/specs/P5-INSTALL.md). Idempotent: what the site already has is
 * kept, so it is safe to run again, and on the reference site it changes nothing.
 *
 *   craft fields-library/install [--dry-run] [--presets=0]
 *     The CKEditor plugin when its package is there (optional), the 'localAssets' filesystem, the 'global' volume,
 *     the bundled content model (fields, entry types, global sets), the home page, pages and posts sections, then the
 *     shipped presets.
 *   craft fields-library/install/plan
 *     The same report without writing anything (--dry-run).
 *   craft fields-library/install/ckeditor
 *     On a site that started without CKEditor and has it now: the content migration that gives the kit's plain text
 *     rich text fields CKEditor, their content kept (richtext\CkeditorUpgrade).
 *   craft fields-library/install/frontend [--dry-run]
 *     The site's front end (install\FrontendStarter): the files of the plugin's resources/starter/ the site lacks,
 *     and what the plugin needs from the ones it has.
 *
 * @internal
 */
class InstallController extends Controller
{
    use InertOutput;

    public $defaultAction = 'all';

    /** @var bool Report what would be created, writing nothing. */
    public bool $dryRun = false;

    /** @var bool Install the shipped presets after the content model. */
    public bool $presets = true;

    // Pre:  $actionID is one of this controller's action ids
    // Post: returns the console options accepted by that action
    public function options($actionID): array
    {
        $options = parent::options($actionID);
        if ($actionID === 'all') {
            array_push($options, 'dryRun', 'presets');
        }
        if ($actionID === 'frontend') {
            $options[] = 'dryRun';
        }

        return $options;
    }

    // Pre:  the plugin is installed (its tables exist)
    // Post: runs SiteInstaller (writing nothing with --dry-run) and prints one line per step, then the next
    //       steps; returns OK, or UNSPECIFIED_ERROR when a step failed
    public function actionAll(): int
    {
        return $this->runInstaller($this->dryRun);
    }

    // Pre:  the plugin is installed
    // Post: prints what actionAll() would do, writing nothing; returns OK, or UNSPECIFIED_ERROR when the
    //       plan has an error (a conflict, a missing prerequisite)
    public function actionPlan(): int
    {
        return $this->runInstaller(true);
    }

    // Pre:  none
    // Post: with the CKEditor plugin enabled, admin changes allowed and a kit rich text field the site has as plain text,
    //       writes the site's content migration that gives them CKEditor (CkeditorUpgrade), unless the site has it,
    //       and prints the next steps; returns OK, or UNSPECIFIED_ERROR when CKEditor is not enabled or admin changes
    //       are not allowed
    public function actionCkeditor(): int
    {
        if (!RichTextFields::enabled()) {
            $this->stderr("CKEditor is not installed: composer require craftcms/ckeditor && php craft plugin/install ckeditor, then run this again.\n", Console::FG_RED);

            return ExitCode::UNSPECIFIED_ERROR;
        }
        if (!Craft::$app->getConfig()->getGeneral()->allowAdminChanges) {
            $this->stderr("Admin changes are not allowed here: run this where you change fields (allowAdminChanges), and deploy its migration.\n", Console::FG_RED);

            return ExitCode::UNSPECIFIED_ERROR;
        }
        $plain = array_values(array_filter(array_keys(RichTextFields::FALLBACK), static function (string $handle): bool {
            $field = Craft::$app->getFields()->getFieldByHandle($handle);

            return $field !== null && RichTextFields::isPlain($handle, get_class($field));
        }));
        if ($plain === []) {
            $this->stdout("The kit's rich text fields are CKEditor's already: nothing to do.\n", Console::FG_GREEN);

            return ExitCode::OK;
        }
        $dir = (string) Craft::getAlias('@root/migrations');
        $existing = CkeditorUpgrade::existing($dir);
        if ($existing !== null) {
            $this->stdout("migrations/{$existing} gives " . implode(' and ', $plain) . " CKEditor: run php craft up.\n", Console::FG_YELLOW);

            return ExitCode::OK;
        }
        $class = CkeditorUpgrade::className(new \DateTimeImmutable());
        FileHelper::writeToFile("{$dir}/{$class}.php", CkeditorUpgrade::source($class));
        $this->stdout("create migrations/{$class}.php: " . implode(' and ', $plain) . " take CKEditor, their content as HTML\n", Console::FG_GREEN);
        $this->stdout("Next: back the database up (in DDEV, ddev snapshot), then php craft up. Commit the migration and config/project: on every other environment php craft up converts its content too.\n");

        return ExitCode::OK;
    }

    // Pre:  none
    // Post: writes the starter files the project lacks (nothing with --dry-run) and prints one row per file, and per
    //       piece a file it has lacks, a warning when the Vite plugin for Craft is not installed, then the next steps;
    //       never changes a file the project has; returns OK
    public function actionFrontend(): int
    {
        $root = (string) Craft::getAlias('@root');
        $starter = FrontendStarter::starter();
        $project = [];
        foreach (array_keys($starter) as $file) {
            $project[$file] = is_file("{$root}/{$file}") ? (string) file_get_contents("{$root}/{$file}") : null;
        }
        $plugin = is_dir("{$root}/" . FrontendStarter::PLUGIN) ? FrontendStarter::PLUGIN : SourceList::relative($root, dirname(__DIR__, 3));
        $ddev = is_file("{$root}/.ddev/config.yaml");

        $counts = [];
        foreach (FrontendStarter::plan($starter, $project, $plugin, $ddev) as $row) {
            if ($row['action'] === FrontendStarter::CREATE && !$this->dryRun) {
                FileHelper::writeToFile("{$root}/{$row['what']}", (string) $row['content']);
            }
            $line = SiteInstaller::formatRow($row) . "\n";
            match ($row['action']) {
                FrontendStarter::CREATE => $this->stdout($line, Console::FG_GREEN),
                FrontendStarter::LACKS => $this->stdout($line, Console::FG_YELLOW),
                default => $this->stdout($line),
            };
            $counts[$row['action']] = ($counts[$row['action']] ?? 0) + 1;
        }

        if (!Craft::$app->getPlugins()->isPluginInstalled('vite')) {
            $this->stdout("The layout loads the build through the Vite plugin for Craft, which is not installed: composer require nystudio107/craft-vite && php craft plugin/install vite\n", Console::FG_YELLOW);
        }
        if (!$this->dryRun && is_dir("{$root}/src/css") && Craft::$app->getPlugins()->isPluginInstalled('fields-library')) {
            try {
                Craft::$app->runAction('fields-library/brand/export');
                Craft::$app->runAction('fields-library/css/export');
            } catch (\Throwable $e) {
                $this->stdout("Initial CSS export skipped ({$e->getMessage()}): run `php craft fields-library/brand/export && php craft fields-library/css/export` after installing.\n", Console::FG_YELLOW);
            }
        }
        $summary = implode(', ', array_map(static fn (string $action, int $n): string => "{$action}: {$n}", array_keys($counts), $counts));
        $this->stdout(($this->dryRun ? 'Plan (dry run, nothing written)' : 'Front end done') . " — {$summary}\n", Console::FG_GREEN);
        $this->stdout("Next: npm install, then npm run build where php craft runs (in DDEV, ddev npm run build), then php craft fields-library/css/verify.\n");
        $this->stdout($ddev
            ? "The dev server starts with the project after ddev restart.\n"
            : "To work with the dev server, run npm run dev with VITE_DEV_SERVER=true in .env.\n");

        return ExitCode::OK;
    }

    // Pre:  none
    // Post: runs the installer and prints its rows, colored by action, and a closing line
    private function runInstaller(bool $dryRun): int
    {
        $result = (new SiteInstaller(ContentModel::load(), $dryRun))->run($this->presets);

        $counts = [];
        foreach ($result['rows'] as $row) {
            $color = match ($row['action']) {
                SiteInstaller::CREATE => Console::FG_GREEN,
                SiteInstaller::ERROR => Console::FG_RED,
                SiteInstaller::SKIP => Console::FG_YELLOW,
                default => null,
            };
            $line = SiteInstaller::formatRow($row) . "\n";
            $color === null ? $this->stdout($line) : $this->stdout($line, $color);
            $counts[$row['action']] = ($counts[$row['action']] ?? 0) + 1;
        }

        $summary = implode(', ', array_map(static fn (string $action, int $n): string => "{$action}: {$n}", array_keys($counts), $counts));
        if (!$result['ok']) {
            $this->stderr("Install stopped — {$summary}\n", Console::FG_RED);

            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout(($dryRun ? 'Plan (dry run, nothing written)' : 'Install done') . " — {$summary}\n", Console::FG_GREEN);
        if (!$dryRun) {
            $this->stdout("Next: build the site CSS with `php craft fields-library/brand/export && php craft fields-library/css/export && vite build` (the site's npm run build).\n");
        }

        return ExitCode::OK;
    }
}
