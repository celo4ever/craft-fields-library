<?php

namespace celo4ever\fieldslibrary\console\controllers;

use Craft;
use craft\console\Controller;
use craft\helpers\Console;
use craft\helpers\FileHelper;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\console\InertOutput;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\BatchReport;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\ValidationOutcome;
use celo4ever\fieldslibrary\services\Templates;
use yii\console\ExitCode;

/**
 * The page templates on the console (docs/specs/PAGE-TEMPLATES.md §4.1). Writes go through services\Templates, so they
 * land in Project Config and refuse while allowAdminChanges is false. A template file (templates\TemplateExport)
 * carries the presets its templates use, and its import brings them in first.
 *
 *   craft fields-library/templates/list
 *   craft fields-library/templates/validate <file>
 *   craft fields-library/templates/import <file> [--dry-run]
 *   craft fields-library/templates/export <file> [--uid=<uid>]
 *   craft fields-library/templates/delete <uid>
 *
 * @internal
 */
class TemplatesController extends Controller
{
    use InertOutput;

    public $defaultAction = 'list';

    /** @var string|null Only export the template with this uid. */
    public ?string $uid = null;

    /** @var bool Report what would change without writing. */
    public bool $dryRun = false;

    // Pre:  $actionID is one of this controller's action ids
    // Post: returns the console options accepted by that action
    public function options($actionID): array
    {
        $options = parent::options($actionID);
        if ($actionID === 'export') {
            $options[] = 'uid';
        }
        if ($actionID === 'import') {
            $options[] = 'dryRun';
        }

        return $options;
    }

    // Pre:  none
    // Post: prints every template: its uid, handle, name and how many Sections and blocks it holds; returns OK
    public function actionList(): int
    {
        $templates = $this->templates()->all();
        if ($templates === []) {
            $this->stdout("No templates.\n");

            return ExitCode::OK;
        }
        foreach ($templates as $template) {
            $blocks = array_sum(array_map(static fn (array $section): int => count($section['modules']), $template->sections));
            $this->stdout(sprintf("%-36s  %-28s %-28s %d Section(s), %d block(s)\n", $template->uid, $template->handle, $template->name, count($template->sections), $blocks));
        }
        $this->stdout(count($templates) . " template(s).\n");

        return ExitCode::OK;
    }

    // Pre:  $file is a path (aliases allowed) to a template file
    // Post: prints what importing it would do, writing nothing; returns OK when it would import, DATAERR otherwise,
    //       NOINPUT when the file cannot be read
    public function actionValidate(string $file): int
    {
        [$exit, $payload] = $this->readJson($file);

        return $exit ?? $this->report($this->templates()->import($payload, true));
    }

    // Pre:  $file is a path (aliases allowed) to a template file
    // Post: imports its presets, then its templates (nothing with --dry-run, nothing when a template does not
    //       validate) and prints the report; returns OK, DATAERR, NOPERM when read-only, NOINPUT when unreadable
    public function actionImport(string $file): int
    {
        [$exit, $payload] = $this->readJson($file);

        return $exit ?? $this->report($this->templates()->import($payload, $this->dryRun));
    }

    // Pre:  $file is a writable path (alias allowed)
    // Post: writes the template file of the template --uid names, else of every template, as pretty JSON, and prints
    //       its path, its templates and presets and its warnings; exits DATAERR when --uid names no template, 1 when
    //       the file cannot be written. It never writes Project Config, so it runs while read-only
    public function actionExport(string $file): int
    {
        $export = $this->templates()->export($this->uid);
        if ($export === null) {
            $this->stderr("No template {$this->uid}.\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $path = (string) Craft::getAlias($file);
        $json = json_encode($export['file'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        if ((!is_dir(dirname($path)) && !@mkdir(dirname($path), 0775, true)) || @file_put_contents($path, $json) === false) {
            $this->stderr("Could not write {$path}.\n", Console::FG_RED);

            return ExitCode::UNSPECIFIED_ERROR;
        }
        $this->stdout("Wrote {$path}\n", Console::FG_GREEN);
        $this->stdout(sprintf("  %d template(s), %d preset(s)\n", count($export['file']['templates']), count($export['file']['presets'])));
        foreach ($export['warnings'] as $warning) {
            $this->stdout('  warning ' . PresetsController::issueLine($warning) . "\n");
        }

        return ExitCode::OK;
    }

    // Pre:  $uid is a template uid
    // Post: after confirmation (skipped with --interactive=0), removes the template and prints it; returns NOINPUT for
    //       an unknown uid, NOPERM when read-only, OK otherwise (also when not confirmed)
    public function actionDelete(string $uid): int
    {
        $template = $this->templates()->getManager()->byUid($uid);
        if ($template === null) {
            $this->stderr("No template with uid {$uid}.\n");

            return ExitCode::NOINPUT;
        }
        if (!$this->confirm("Delete the “{$template->name}” page template ({$template->handle})?")) {
            return ExitCode::OK;
        }
        $outcome = $this->templates()->getManager()->delete($uid);
        if (!$outcome->ok) {
            foreach ($outcome->errors as $error) {
                $this->stderr('error ' . PresetsController::issueLine($error) . "\n");
            }

            return in_array(PresetManager::E_READ_ONLY, array_column($outcome->errors, 'code'), true) ? ExitCode::NOPERM : ExitCode::UNSPECIFIED_ERROR;
        }
        $this->success("Deleted the page template {$template->handle} ({$uid}).");

        return ExitCode::OK;
    }

    // Pre:  $report is a finished batch report
    // Post: prints it as presets/import does (PresetsController::renderReport()) and returns its exit code
    private function report(BatchReport $report): int
    {
        $rendered = PresetsController::renderReport($report, false);
        foreach ($rendered['output'] as [$stream, $text]) {
            $stream === 'stderr' ? $this->stderr($text) : $this->stdout($text);
        }

        return $rendered['exit'];
    }

    // Pre:  $file is a path, aliases allowed
    // Post: returns [null, decoded JSON of the file], or prints why it cannot be read and returns [NOINPUT, null]
    //       (missing or unreadable) or [DATAERR, null] (not JSON)
    private function readJson(string $file): array
    {
        $path = FileHelper::normalizePath(Craft::getAlias($file));
        if (!is_file($path) || !is_readable($path)) {
            $this->stderr("Cannot read {$path}.\n");

            return [ExitCode::NOINPUT, null];
        }
        try {
            return [null, json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR)];
        } catch (\JsonException $e) {
            $this->stderr('error ' . PresetsController::issueLine(ValidationOutcome::error('', ApiEnvelope::E_BAD_JSON, "{$path} is not valid JSON: {$e->getMessage()}")) . "\n");

            return [ExitCode::DATAERR, null];
        }
    }

    // Pre:  the plugin is installed
    // Post: returns the templates service
    private function templates(): Templates
    {
        return BaseFields::templatesService();
    }
}
