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
use celo4ever\fieldslibrary\presets\KeyboardLooksUpgrade;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetExport;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\ValidationOutcome;
use celo4ever\fieldslibrary\presets\WriteResult;
use celo4ever\fieldslibrary\services\PresetRefIndex;
use celo4ever\fieldslibrary\services\Presets;
use celo4ever\fieldslibrary\services\Usage;
use yii\console\ExitCode;

/**
 * Console twins of the v2 preset API (docs/specs/P2-CONTRACTS.md §3). Writes go through services\Presets,
 * so they land in Project Config and refuse while allowAdminChanges is false. Delete refuses a preset in
 * use with the API's rule, which is the preset domain's (PresetManager::deleteRefusal(), P4-CONTRACTS
 * §0.1.4), and lists its users.
 *
 *   craft fields-library/presets/list [--component=<handle>] [--json]
 *   craft fields-library/presets/validate <file> [--json]
 *   craft fields-library/presets/import <file> [--dry-run] [--json]
 *   craft fields-library/presets/export <file> [--component=<handle>] [--uid=<uid>]
 *   craft fields-library/presets/install [--dry-run] [--json]
 *   craft fields-library/presets/keyboard-looks [--dry-run]
 *   craft fields-library/presets/reindex
 *   craft fields-library/presets/delete <uid>
 *
 * @internal
 */
class PresetsController extends Controller
{
    use InertOutput;

    public $defaultAction = 'list';

    /** @var string|null Only list or export the presets of this component. */
    public ?string $component = null;

    /** @var string|null Only export the preset with this uid. */
    public ?string $uid = null;

    /** @var bool Report what would change without writing. */
    public bool $dryRun = false;

    /** @var bool Print the result as the API's JSON envelope instead of text. */
    public bool $json = false;

    /** @var bool Replace the presets a figma/styles file would keep because the site changed them in the editor. */
    public bool $overwrite = false;

    // Pre:  $actionID is one of this controller's action ids
    // Post: returns the console options accepted by that action
    public function options($actionID): array
    {
        $options = parent::options($actionID);
        if (in_array($actionID, ['list', 'export'], true)) {
            $options[] = 'component';
        }
        if ($actionID === 'export') {
            $options[] = 'uid';
        }
        if (in_array($actionID, ['import', 'install', 'keyboard-looks'], true)) {
            $options[] = 'dryRun';
        }
        if ($actionID === 'import') {
            $options[] = 'overwrite';
        }
        if (in_array($actionID, ['list', 'validate', 'import', 'install'], true)) {
            $options[] = 'json';
        }

        return $options;
    }

    // Pre:  the fieldslibrary_presets table exists
    // Post: prints the stored presets (of --component when given); returns ExitCode::OK
    public function actionList(): int
    {
        $presets = $this->presets()->getAll($this->component);
        if ($this->json) {
            $this->stdout(ApiEnvelope::encode(ApiEnvelope::success(array_map(ApiEnvelope::presetData(...), $presets))) . "\n");

            return ExitCode::OK;
        }

        if ($presets === []) {
            $this->stdout("No presets.\n");

            return ExitCode::OK;
        }
        foreach ($presets as $preset) {
            $modified = $preset->isModified();
            $this->stdout(sprintf(
                "%-36s  %-18s %-14s %-28s %-9s%s%s\n",
                $preset->uid,
                $preset->component,
                $preset->variant,
                $preset->handle,
                $preset->source,
                $preset->isDefault ? ' default' : '',
                $modified === true ? ' modified' : '',
            ));
        }
        $this->stdout(count($presets) . " preset(s).\n");

        return ExitCode::OK;
    }

    // Pre:  $file is a path (aliases allowed) to an import payload JSON file
    // Post: prints the validation report of the file; never writes; returns ExitCode::OK when every entry
    //       is valid, DATAERR otherwise, NOINPUT when the file cannot be read
    public function actionValidate(string $file): int
    {
        [$exit, $payload] = $this->readJson($file);
        if ($exit !== null) {
            return $exit;
        }

        return $this->report($this->presets()->validatePayload($payload));
    }

    // Pre:  $file is a path (aliases allowed) to an import payload JSON file
    // Post: imports the file (only when every entry is valid, and not with --dry-run) and prints the
    //       report; a figma/styles file keeps the styles the site changed in the editor unless --overwrite;
    //       returns ExitCode::OK, DATAERR for invalid entries, NOPERM when read-only, NOINPUT when the file cannot
    //       be read
    public function actionImport(string $file): int
    {
        [$exit, $payload] = $this->readJson($file);
        if ($exit !== null) {
            return $exit;
        }

        return $this->report($this->presets()->import($payload, $this->dryRun, $this->overwrite));
    }

    // Pre:  Project Config is loaded; $file is a writable path (alias allowed)
    // Post: writes the preset file (PresetExport) of the preset --uid names, the presets of --component, or every
    //       preset there, as pretty JSON, and prints its path, how many presets of each component it holds and its
    //       warnings; exits DATAERR when --uid names no preset or --component no component, 1 when the file cannot
    //       be written. It never writes Project Config, so it runs while read-only
    public function actionExport(string $file): int
    {
        if ($this->component !== null && $this->presets()->getManager()->catalog()->component($this->component) === null) {
            $this->stderr("No component '{$this->component}'.\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $export = $this->presets()->export($this->component, $this->uid);
        if ($export === null) {
            $this->stderr("No preset {$this->uid}.\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $path = (string) Craft::getAlias($file);
        $json = json_encode(PresetExport::jsonValue($export['file']), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        if ((!is_dir(dirname($path)) && !@mkdir(dirname($path), 0775, true)) || @file_put_contents($path, $json) === false) {
            $this->stderr("Could not write {$path}.\n", Console::FG_RED);

            return ExitCode::UNSPECIFIED_ERROR;
        }
        $this->stdout("Wrote {$path}\n", Console::FG_GREEN);
        foreach (array_count_values(array_column($export['file']['presets'], 'component')) as $component => $count) {
            $this->stdout(sprintf("  %-18s %d preset(s)\n", $component, $count));
        }
        foreach (self::issueOutput('stdout', 'warning', $export['warnings']) as [, $text]) {
            $this->stdout($text);
        }

        return ExitCode::OK;
    }

    // Pre:  none
    // Post: installs the shipped defaults (add missing, update unmodified, skip modified; nothing written
    //       with --dry-run) and prints the report, where a package of another design system than the Brand's
    //       is 'inactive' (it waits for its Brand); returns ExitCode::OK, DATAERR when a shipped preset is
    //       invalid, NOPERM when read-only
    public function actionInstall(): int
    {
        return $this->report($this->presets()->install($this->dryRun));
    }

    // Pre:  writable unless --dry-run
    // Post: each preset presets/install leaves (a site's own, and a shipped one it edited) takes the keyboard looks the
    //       shipped presets have and it lacks, a value it stores kept and the rings the library wrote replaced, a preset
    //       of a component imported before the importer gave its controls over a video the media ring left for a
    //       rebuild (KeyboardLooksUpgrade::run()); prints each preset with what it replaces, takes and keeps
    //       (KeyboardLooksUpgrade::lines()); with --dry-run nothing is written; returns OK, NOPERM while admin changes
    //       are not allowed (nothing is written then), DATAERR when a preset could not be saved (the others are)
    public function actionKeyboardLooks(): int
    {
        $run = KeyboardLooksUpgrade::run($this->presets()->getManager(), $this->dryRun, BaseFields::componentsService()->getImports()->handles());
        if ($run['readOnly']) {
            $this->stderr('  ' . PresetManager::READ_ONLY_REASON . " Nothing was changed: run it where admin changes are allowed, then deploy its Project Config. With --dry-run it lists what it would add.\n", Console::FG_RED);

            return ExitCode::NOPERM;
        }
        foreach (KeyboardLooksUpgrade::lines($run['items']) as $line) {
            $this->stdout("{$line}\n");
        }
        if ($this->dryRun) {
            $this->stdout("  dry run: nothing written\n");
        }

        return in_array(KeyboardLooksUpgrade::ERROR, array_column($run['items'], 'status'), true) ? ExitCode::DATAERR : ExitCode::OK;
    }

    // Pre:  $uid is a preset uid
    // Post: runDelete() over the stored preset, PresetManager::deleteRefusal(), the console confirmation
    //       (skipped with --interactive=0) and Presets::delete(); prints its output and returns its exit code
    public function actionDelete(string $uid): int
    {
        $presets = $this->presets();
        $outcome = self::runDelete(
            $uid,
            $presets->getByUid($uid),
            static fn (string $uid): ?WriteResult => $presets->getManager()->deleteRefusal($uid),
            fn (string $question): bool => $this->confirm($question),
            static fn (string $uid): WriteResult => $presets->delete($uid),
        );
        foreach ($outcome['output'] as [$kind, $text]) {
            match ($kind) {
                'warning' => $this->warning($text),
                'success' => $this->success($text),
                'stderr' => $this->stderr($text),
                default => $this->stdout($text),
            };
        }

        return $outcome['exit'];
    }

    // Pre:  $preset is the stored preset with $uid, or null; $refusal(uid) returns the failure a delete of
    //       uid would return, or null (PresetManager::deleteRefusal()); $confirm(question) returns the
    //       user's answer; $delete(uid) deletes as Presets::delete()
    // Post: presets/delete with the domain's rule; returns ['output' => list of [kind, text] in print order
    //       (kind stdout, stderr, warning or success), 'exit' => exit code]: NOINPUT for an unknown uid;
    //       $refusal's refusal before anything is asked or deleted (refusedOutput()); OK with no output
    //       when not confirmed; else $delete's warnings, then its refusal, or the success line with OK
    /**
     * @param \Closure(string): ?WriteResult $refusal
     * @param \Closure(string): bool $confirm
     * @param \Closure(string): WriteResult $delete
     */
    public static function runDelete(string $uid, ?Preset $preset, \Closure $refusal, \Closure $confirm, \Closure $delete): array
    {
        if ($preset === null) {
            return ['output' => [['stderr', "No preset with uid {$uid}.\n"]], 'exit' => ExitCode::NOINPUT];
        }
        $refused = $refusal($uid);
        if ($refused !== null) {
            return self::refusedOutput($preset, $refused);
        }
        if (!$confirm("Delete the “{$preset->name}” {$preset->component} preset ({$preset->handle})?")) {
            return ['output' => [], 'exit' => ExitCode::OK];
        }

        $result = $delete($uid);
        $output = array_map(static fn (array $warning): array => ['warning', self::issueLine($warning)], $result->warnings);
        if (!$result->ok) {
            $refusedOutput = self::refusedOutput($preset, $result);

            return ['output' => [...$output, ...$refusedOutput['output']], 'exit' => $refusedOutput['exit']];
        }
        $output[] = ['success', "Deleted {$preset->component}/{$preset->handle} ({$uid})."];

        return ['output' => $output, 'exit' => ExitCode::OK];
    }

    // Pre:  $result is a failed delete of $preset
    // Post: returns ['output', 'exit'] of the refusal: renderInUse() of its usage with DATAERR when the
    //       preset is in use, else its errors on stderr with NOPERM (read-only) or UNSPECIFIED_ERROR
    public static function refusedOutput(Preset $preset, WriteResult $result): array
    {
        if ($result->usage !== null) {
            return ['output' => self::renderInUse($preset, $result->usage), 'exit' => ExitCode::DATAERR];
        }

        return [
            'output' => self::issueOutput('stderr', 'error', $result->errors),
            'exit' => $result->hasErrorCode(PresetManager::E_READ_ONLY) ? ExitCode::NOPERM : ExitCode::UNSPECIFIED_ERROR,
        ];
    }

    // Pre:  $usage is the usage of a refused delete of $preset (Usage::blocking())
    // Post: returns the refusal as [stream, text] lines: the in_use error (Usage::inUseMessage()) on
    //       stderr, then on stdout 'Used by:' and one line per user: content as type, title, field and
    //       edit URL (revisions marked as not blocking, values with no preset of their own as relying on
    //       the default), presets as 'preset', component/handle, via, paths and uid, page templates as 'template',
    //       handle, name, paths and uid
    public static function renderInUse(Preset $preset, array $usage): array
    {
        $output = self::issueOutput('stderr', 'error', [ValidationOutcome::error('uid', Usage::E_IN_USE, Usage::inUseMessage($preset, $usage))]);
        $output[] = ['stdout', "Used by:\n"];
        foreach ($usage['content'] ?? [] as $item) {
            $output[] = ['stdout', sprintf(
                "    %-9s %-36s %-24s %s%s\n",
                $item['type'],
                (string) ($item['title'] ?? "Element {$item['elementId']}"),
                $item['field'],
                $item['cpEditUrl'] ?? "element {$item['elementId']}, site {$item['siteId']}",
                match (true) {
                    $item['type'] === Usage::TYPE_REVISION => '  (kept, not blocking)',
                    ($item['via'] ?? null) === Usage::VIA_DEFAULT => '  (relies on the default)',
                    default => '',
                },
            )];
        }
        foreach ($usage['presets'] ?? [] as $item) {
            $output[] = ['stdout', sprintf(
                "    %-9s %-36s %-24s %s  (%s)\n",
                'preset',
                "{$item['component']}/{$item['handle']}",
                $item['via'],
                implode(', ', $item['paths'] ?? []),
                $item['uid'],
            )];
        }
        foreach ($usage['templates'] ?? [] as $item) {
            $output[] = ['stdout', sprintf(
                "    %-9s %-36s %-24s %s  (%s)\n",
                'template',
                $item['handle'],
                $item['name'],
                implode(', ', $item['paths'] ?? []),
                $item['uid'],
            )];
        }

        return $output;
    }

    // Pre:  $report is a finished batch report
    // Post: prints renderReport()'s output in order and returns its exit code
    private function report(BatchReport $report): int
    {
        $rendered = self::renderReport($report, $this->json);
        foreach ($rendered['output'] as [$stream, $text]) {
            $stream === 'stderr' ? $this->stderr($text) : $this->stdout($text);
        }

        return $rendered['exit'];
    }

    // Pre:  $report is a finished batch report
    // Post: returns ['output' => list of ['stdout'|'stderr', text] in print order, 'exit' => exit code]:
    //       with $json one stdout line holding the API envelope (warnings included); else the batch errors,
    //       then per item one line, its errors (stderr) and its warnings (stdout), then the counts. The exit
    //       code is NOPERM for a read-only refusal, DATAERR when the report is not ok, else OK; warnings
    //       never change it
    public static function renderReport(BatchReport $report, bool $json): array
    {
        $output = [];
        if ($json) {
            $output[] = ['stdout', ApiEnvelope::encode(ApiEnvelope::fromReport($report)['body']) . "\n"];
        } else {
            array_push($output, ...self::issueOutput('stderr', 'error', $report->errors()));
            foreach ($report->items() as $item) {
                $output[] = ['stdout', sprintf(
                    "%-9s %-18s %-28s %s%s\n",
                    $item['action'],
                    (string) ($item['component'] ?? '-'),
                    (string) ($item['handle'] ?? '-'),
                    (string) ($item['uid'] ?? ($item['path'] ?? '')),
                    isset($item['reason']) ? '  (' . $item['reason'] . ')' : '',
                )];
                array_push($output, ...self::issueOutput('stderr', 'error', $item['errors'] ?? [], '    '));
                array_push($output, ...self::issueOutput('stdout', 'warning', $item['warnings'] ?? [], '    '));
            }
            $counts = [];
            foreach ($report->counts() as $action => $count) {
                $counts[] = "{$action}: {$count}";
            }
            $output[] = ['stdout', ucfirst($report->operation) . ($report->dryRun ? ' (dry run)' : '') . ' — ' . ($counts === [] ? 'nothing to do' : implode(', ', $counts)) . "\n"];
        }

        $exit = $report->ok() ? ExitCode::OK : ExitCode::DATAERR;
        foreach ($report->errors() as $error) {
            if ($error['code'] === PresetManager::E_READ_ONLY) {
                $exit = ExitCode::NOPERM;
            }
        }

        return ['output' => $output, 'exit' => $exit];
    }

    // Pre:  $issue is a ValidationOutcome::error()/warning() entry
    // Post: returns '[<code>] <path>: <message>', without '<path>: ' when the path is empty
    public static function issueLine(array $issue): string
    {
        $path = (string) ($issue['path'] ?? '');

        return "[{$issue['code']}] " . ($path !== '' ? $path . ': ' : '') . $issue['message'];
    }

    // Pre:  $issues is a list of ValidationOutcome::error()/warning() entries
    // Post: returns one [$stream, "<indent><label> <issueLine>\n"] per issue
    private static function issueOutput(string $stream, string $label, array $issues, string $indent = ''): array
    {
        return array_map(static fn (array $issue) => [$stream, "{$indent}{$label} " . self::issueLine($issue) . "\n"], $issues);
    }

    // Pre:  $errors is a list of ValidationOutcome::error() entries
    // Post: prints one line per error to stderr, prefixed with $indent
    private function printErrors(array $errors, string $indent = ''): void
    {
        foreach (self::issueOutput('stderr', 'error', $errors, $indent) as [, $text]) {
            $this->stderr($text);
        }
    }

    // Pre:  $file is a path, aliases allowed
    // Post: returns [null, decoded JSON of the file], or prints why it cannot be read and returns
    //       [ExitCode::NOINPUT, null] (missing/unreadable) or [ExitCode::DATAERR, null] (not JSON)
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
            $this->printErrors([ValidationOutcome::error('', ApiEnvelope::E_BAD_JSON, "{$path} is not valid JSON: {$e->getMessage()}")]);

            return [ExitCode::DATAERR, null];
        }
    }

    // Pre:  the plugin is installed and the Presets service is registered under Presets::SERVICE_ID
    // Post: rebuilds {{%fieldslibrary_preset_refs}} from elements_sites and prints the row count; returns ExitCode::OK
    public function actionReindex(): int
    {
        if (!PresetRefIndex::tableReady()) {
            $this->stderr("The preset reference index table does not exist yet: run php craft up first.\n");

            return ExitCode::UNSPECIFIED_ERROR;
        }
        $count = PresetRefIndex::rebuildAll();
        $this->stdout("Reindexed {$count} preset reference(s).\n");

        return ExitCode::OK;
    }

    // Pre:  the plugin is installed and the Presets service is registered under Presets::SERVICE_ID
    // Post: returns the Presets service
    private function presets(): Presets
    {
        return BaseFields::presetsService();
    }
}
