<?php

namespace celo4ever\fieldslibrary\console\controllers;

use Craft;
use craft\console\Controller;
use craft\helpers\UrlHelper;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\FoundationsExport;
use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandFile;
use celo4ever\fieldslibrary\console\InertOutput;
use celo4ever\fieldslibrary\figma\build\DemoContent;
use celo4ever\fieldslibrary\figma\build\Detach;
use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\build\PackageBuilder;
use celo4ever\fieldslibrary\figma\build\SampleImages;
use celo4ever\fieldslibrary\figma\extract\Extractor;
use celo4ever\fieldslibrary\figma\extract\FigmaComments;
use celo4ever\fieldslibrary\figma\extract\FigmaUrl;
use celo4ever\fieldslibrary\figma\extract\RestFigmaSource;
use celo4ever\fieldslibrary\figma\extract\SetFingerprint;
use celo4ever\fieldslibrary\figma\extract\SnapshotBuilder;
use celo4ever\fieldslibrary\figma\interpret\Interpreter;
use celo4ever\fieldslibrary\figma\model\Modeler;
use celo4ever\fieldslibrary\figma\Doctor;
use celo4ever\fieldslibrary\figma\ImportRemoval;
use celo4ever\fieldslibrary\figma\ImportRings;
use celo4ever\fieldslibrary\figma\ImportSteps;
use celo4ever\fieldslibrary\figma\Pipeline;
use celo4ever\fieldslibrary\figma\Rebuild;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\toolkit\Naming;
use celo4ever\fieldslibrary\figma\toolkit\Workspace;
use celo4ever\fieldslibrary\figma\translate\Mapping;
use celo4ever\fieldslibrary\figma\translate\Translator;
use celo4ever\fieldslibrary\figma\translate\Vocabulary;
use celo4ever\fieldslibrary\figma\styles\StyleLooks;
use celo4ever\fieldslibrary\figma\styles\StylePresetBuilder;
use celo4ever\fieldslibrary\figma\sync\CommentReadback;
use celo4ever\fieldslibrary\figma\sync\FigmaSync;
use celo4ever\fieldslibrary\figma\sync\FileSets;
use celo4ever\fieldslibrary\figma\sync\NullSyncRecorder;
use celo4ever\fieldslibrary\figma\sync\SyncRecorder;
use celo4ever\fieldslibrary\figma\sync\Webhooks;
use celo4ever\fieldslibrary\figma\validate\FoundationsCheck;
use celo4ever\fieldslibrary\figma\validate\PreflightSpec;
use celo4ever\fieldslibrary\figma\validate\PrepareReport;
use celo4ever\fieldslibrary\figma\verify\PreviewRenderer;
use celo4ever\fieldslibrary\figma\verify\VerifyMeta;
use celo4ever\fieldslibrary\helpers\Folders;
use celo4ever\fieldslibrary\packages\ContentModelApplier;
use celo4ever\fieldslibrary\packages\MigrationWriter;
use celo4ever\fieldslibrary\packages\PackageInstaller;
use celo4ever\fieldslibrary\packages\PackageModel;
use celo4ever\fieldslibrary\packages\SampleAssets;
use celo4ever\fieldslibrary\presets\Outcome;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\render\OverlayPresetSource;
use celo4ever\fieldslibrary\line\Ingest;
use celo4ever\fieldslibrary\line\ItemRef;
use celo4ever\fieldslibrary\line\Line;
use celo4ever\fieldslibrary\line\LineApi;
use celo4ever\fieldslibrary\line\LineSyncRecorder;
use celo4ever\fieldslibrary\line\Problem;
use celo4ever\fieldslibrary\line\Station;
use celo4ever\fieldslibrary\line\Subject;
use celo4ever\fieldslibrary\line\channels\Channel;
use celo4ever\fieldslibrary\line\channels\Channels;
use celo4ever\fieldslibrary\line\channels\DevResourceLink;
use celo4ever\fieldslibrary\line\channels\FigmaCommentChannel;
use celo4ever\fieldslibrary\line\channels\Links;
use celo4ever\fieldslibrary\line\channels\ReportChannel;
use celo4ever\fieldslibrary\richtext\RichTextFields;
use celo4ever\fieldslibrary\services\Components;
use yii\console\ExitCode;
use yii\helpers\Console;

/**
 * The Figma importer's commands (docs/internal/figma/PLAN.md). Each runs one module, or the chain the plan names,
 * over the workspace storage/fields-library/figma/<handle>/; only build and remove write outside it.
 *
 *   craft fields-library/figma/pull <figma url | fileKey/nodeId> [--handle=…]   Extract
 *   craft fields-library/figma/plan <handle> [--name=…] [--map=<file>]           Interpret, Translate, Model
 *   craft fields-library/figma/prepare <handle> [--name=…] [--map=<file>]        the plan, and prepare.md (J7)
 *   craft fields-library/figma/preflight [<handle>] [--json] [--name=…] [--map=<file>]  contract spec or plan pre-flight evaluation
 *   craft fields-library/figma/styles <handle> [--system=…] [--component=…] [--dry-run]   style presets from a button or link set (J8); --system names another design system's presets
 *   craft fields-library/figma/keyboard-looks [--dry-run]                       the imported style presets take the keyboard looks they lack, an import's controls over a video the media ring
 *   craft fields-library/figma/foundations [--file=<export>] [--dry-run] [--take=…] [--keep=…] [--drop=…] [--json]   foundations.json, or --file, loaded into the Brand (BRAND-TOKENS §5)
 *   craft fields-library/figma/build <handle> [--dry-run]                        Build: package + migration
 *   craft fields-library/figma/demo <handle,…> --page=… [--dry-run]              a page with their Figma content (J8)
 *   craft fields-library/figma/form <handle> <element> [--place=start|end] | --remove   a form's place, after the import
 *   craft fields-library/figma/render <handle> [--brand=<file>] [--presets=<file>]   Verify's page (vendor/bin/figma-verify)
 *   craft fields-library/figma/explain <handle> <node>                           one node through every artifact
 *   craft fields-library/figma/list                                              the imported packages
 *   craft fields-library/figma/sync [<fileKey>]                                  Figma's Dev Mode status and fingerprints (the line)
 *   craft fields-library/figma/remove <handle>                                   uninstall (dev only)
 *   craft fields-library/figma/forget <fileKey> [--dry-run]                      a file no component is imported from, off the line
 *   craft fields-library/figma/doctor [<figma url>]                              what the project lacks to import (from that file)
 *   craft fields-library/figma/import <figma url> [--handle=<h>] [--name=<n>] [--install]   pull, plan and build in one go
 *   craft fields-library/figma/detach <handle>                                   make an import the site's own
 *
 * The import assembly line (docs/figma/ASSEMBLY-LINE.md §6), over the line's tables (line\Line):
 *   craft fields-library/figma/check <handle>                                    the automatic problems of the plan and verify
 *   craft fields-library/figma/status [<fileKey>]                                the board, by station
 *   craft fields-library/figma/review <handle> [--ok | --changes [--note=…] | --problem="…" --target=… [--node=…]
 *                                     | --resolve=<id> | --dismiss=<id> | --move=<id> --target=… | --report
 *                                     | --send=figma [--resend] | --send=report]
 *   craft fields-library/figma/webhooks [<fileKey>] [--url=<https base> | --pause | --remove]   Figma's webhooks (§13)
 *
 * @internal
 */
class FigmaController extends Controller
{
    use InertOutput;

    public $defaultAction = 'list';

    /** @var string|null The component handle of the import (default: the Figma component name after its last '/', kebab-case). */
    public ?string $handle = null;

    /** @var string|null The component's display name (default: the Figma component name after its last '/'). */
    public ?string $name = null;

    /** @var bool Report what build would write, writing nothing. */
    public bool $dryRun = false;

    /** @var bool figma/import: install the built package too (a database backup, craft up, the Project Config check and the CSS export), leaving the site's front-end build. */
    public bool $install = false;

    /** @var string|null A workspace directory instead of storage/fields-library/figma/<handle> (the bench's). */
    public ?string $workspace = null;

    /** @var string|null A Brand file (brand/save) to plan and render with instead of the site's Brand, which is not
     * changed: the bench measures each design system's fixtures under its own Brand. */
    public ?string $brand = null;

    /** @var string|null figma/plan, figma/prepare: a map.json to read the buttons and version names through instead of
     * the site's fields-library/figma/map.json: the bench plans each design system's fixtures with its own map. */
    public ?string $map = null;

    /** @var string|null figma/render: a presets/import payload whose presets the render serves before the site's: the
     * bench renders each design system's fixtures with its own style presets. */
    public ?string $presets = null;

    /** @var string|null figma/styles, figma/render: the style component a button or link set's presets belong to (button-style or link-style), when its description does not say. */
    public ?string $component = null;

    /** @var string|null figma/demo: the single section whose page gets the demo content; required, since a site's pages are its own. */
    public ?string $page = null;

    /** @var bool figma/review: approve the current import (refused while a problem is open or sent). */
    public bool $ok = false;

    /** @var bool figma/review: ask for changes on the current import. */
    public bool $changes = false;

    /** @var string|null figma/review: the note of a verdict (--ok, --changes). */
    public ?string $note = null;

    /** @var string|null figma/review: add a problem with this message (with --target, and --node). */
    public ?string $problem = null;

    /** @var string|null figma/review: where a problem is fixed: figma, preset or importer (--problem, --move). */
    public ?string $target = null;

    /** @var string|null figma/review: the importer node a new problem is on (--problem). */
    public ?string $node = null;

    /** @var string|null figma/review: the id of a problem to mark resolved. */
    public ?string $resolve = null;

    /** @var string|null figma/review: the id of a problem to set aside as a false positive. */
    public ?string $dismiss = null;

    /** @var string|null figma/review: the id of a problem to move to --target. */
    public ?string $move = null;

    /** @var bool figma/review: print the report of the problems to fix, as Markdown for Claude Code. */
    public bool $report = false;

    /** @var string|null figma/review: send the problems to a channel: figma (a comment pinned on the set in Figma) or report (as --report). */
    public ?string $send = null;

    /** @var bool figma/review --send=figma: post the problems already sent again, in a new comment. */
    public bool $resend = false;

    /** @var string|null foundations: the figma-foundations@1 export to load (alias allowed), instead of the site's fields-library/figma/foundations.json. */
    public ?string $file = null;

    /** @var string|null foundations: the rows that take Figma's value, comma-separated: a row key (color:primary-500, textStyle:h1.sizes), a prefix of keys (textStyle:h1, color) or all. */
    public ?string $take = null;

    /** @var string|null foundations: the rows that keep the Brand's value, as --take names them. */
    public ?string $keep = null;

    /** @var string|null foundations: the rows removed in Figma that leave the Brand too, as --take names them. */
    public ?string $drop = null;

    /** @var bool foundations: print the load as JSON (status, rows, unfilled, errors, warnings). */
    public bool $json = false;

    /** @var string|null styles, render: the design system the set's presets are named after («Area» → «Area · Button · Primary»), so another system's styles keep their own presets. */
    public ?string $system = null;

    /** @var string|null webhooks: point the line's Figma webhooks at the site's public https address (the tunnel's, under ddev share), creating the missing ones. */
    public ?string $url = null;

    /** @var bool webhooks: pause the line's Figma webhooks (the tunnel closed). */
    public bool $pause = false;

    /** @var bool webhooks: delete the line's Figma webhooks; form: take the form out of the component. */
    public bool $remove = false;

    /** @var string form: where in its container the form goes, start or end of its children. */
    public string $place = 'end';

    // figma/foundations: each choice's option.
    private const FLAGS = [FoundationsMerge::TAKE => 'take', FoundationsMerge::KEEP => 'keep', FoundationsMerge::REMOVE => 'drop'];

    // figma/webhooks --url: how many times the receiver is asked for a PING before nothing is pointed.
    private const RECEIVER_TRIES = 15;

    // figma/demo: the section preset the demo's section blocks take (the imports carry their own spacing).
    private const DEMO_SECTION_PRESET = 'vertical-none';

    // figma/demo: the kit's image field, whose upload location takes the samples.
    private const DEMO_IMAGE_FIELD = 'fl_image_video';

    // Pre:  $actionID is one of this controller's action ids
    // Post: returns the console options accepted by that action
    public function options($actionID): array
    {
        return [...parent::options($actionID), ...match ($actionID) {
            'pull' => ['handle'],
            'import' => ['handle', 'name', 'install'],
            'plan', 'prepare' => ['name', 'workspace', 'brand', 'map'],
            'preflight' => ['name', 'workspace', 'brand', 'map', 'json'],
            'build' => ['dryRun'],
            'foundations' => ['dryRun', 'file', 'take', 'keep', 'drop', 'json'],
            'demo' => ['page', 'dryRun'],
            'styles' => ['component', 'dryRun', 'workspace', 'system'],
            'keyboard-looks' => ['dryRun'],
            'render' => ['workspace', 'brand', 'presets', 'component', 'system'],
            'explain', 'check' => ['workspace'],
            'review' => ['ok', 'changes', 'note', 'problem', 'target', 'node', 'resolve', 'dismiss', 'move', 'report', 'send', 'resend', 'workspace'],
            'webhooks' => ['url', 'pause', 'remove'],
            'forget' => ['dryRun'],
            'form' => ['place', 'remove'],
            default => [],
        }];
    }

    // Pre:  FIGMA_TOKEN is set; $source addresses a Figma node
    // Post: the workspace of the handle holds snapshot.json and one PNG per variant; returns OK, or
    //       DATAERR/UNAVAILABLE on a bad address, a bad handle or a failed read
    public function actionPull(string $source): int
    {
        $exit = ExitCode::OK;
        $pulled = $this->pullSet($source, $exit);
        if ($pulled !== null) {
            $this->stdout('  next: ' . ImportSteps::afterPull($pulled['handle'], $pulled['snapshot']['root']['description'] ?? null) . "\n");
        }

        return $exit;
    }

    // Pre:  none
    // Post: prints what the project has and lacks to import from Figma (Doctor::checks()), each check with what fixes
    //       it, for $source's file when given (a Figma URL or <fileKey>/<nodeId>), then the import command when nothing
    //       is missing; returns OK, or DATAERR when something is missing or $source is no Figma address. Never prints
    //       the token
    public function actionDoctor(string $source = ''): int
    {
        try {
            $address = $source === '' ? null : FigmaUrl::parse($source);
        } catch (\InvalidArgumentException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $checks = Doctor::checks($this->doctorFacts($address));
        foreach ($checks as $check) {
            $color = match ($check['status']) {
                Doctor::OK => Console::FG_GREEN,
                Doctor::MISSING => Console::FG_RED,
                default => Console::FG_YELLOW,
            };
            $this->stdout(sprintf('  %-7s ', $check['status']), $color);
            $this->stdout("{$check['check']}: {$check['detail']}\n");
            foreach ($check['fix'] as $fix) {
                $this->stdout("            {$fix}\n");
            }
        }
        if (!Doctor::ready($checks)) {
            $this->stderr("The project is not ready to import: fix what is missing, then run this again.\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $this->stdout("Ready to import.\n", Console::FG_GREEN);
        if ($address !== null) {
            $this->stdout('  next: ' . ImportSteps::import("{$address['fileKey']}/{$address['nodeId']}", '<handle>') . "\n");
        }

        return ExitCode::OK;
    }

    // Pre:  FIGMA_TOKEN is set; $source addresses a Figma component set
    // Post: pulls it (actionPull()'s), plans it (actionPlan()'s) and builds it (actionBuild()'s) in one go, then prints
    //       the steps that install it (ImportSteps::install()), or with --install runs the ones a console command can
    //       (ImportSteps::installable(), presets/install among them when a preset file is new or changed) and prints the
    //       front-end ones left. A plan with errors stops it before anything is built: the errors print, and the
    //       workspace's prepare.md lists what to fix in Figma, step by step. Returns OK, DATAERR (a bad address or
    //       handle, a plan with errors, a refused build), UNAVAILABLE (Figma could not be read) or UNSPECIFIED_ERROR
    //       (an install step failed)
    public function actionImport(string $source): int
    {
        $exit = ExitCode::OK;
        $pulled = $this->pullSet($source, $exit);
        if ($pulled === null) {
            return $exit;
        }
        $handle = $pulled['handle'];
        try {
            $report = $this->rebuild()->plan($handle, null, $this->name);
        } catch (\InvalidArgumentException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        if ($report['failed']) {
            $this->printIssues($report['issues']);
            foreach ($report['conflicts'] as $conflict) {
                $this->stdout("    error content model: {$conflict}\n", Console::FG_RED);
            }
            $prepare = $report['workspace']->path(PrepareReport::FILE);
            file_put_contents($prepare, PrepareReport::markdown($report['plan']));
            $this->stderr("The design does not meet the contract yet, so nothing is built. {$prepare} lists what to fix in Figma, step by step (the figma-prepare skill works through it); then import it again.\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $this->stdout("  planned: no error\n");
        $build = $this->rebuild()->build($handle);
        if (!$this->printBuild($handle, $build)) {
            return ExitCode::DATAERR;
        }
        if (!$this->install || (!$build['written'] && !$build['presetsChanged'])) {
            return ExitCode::OK;
        }

        $craft = (string) Craft::getAlias('@root') . '/craft';
        foreach (ImportSteps::installable($build['presetsChanged']) as $step) {
            $this->stdout("  running {$step}\n", Console::FG_CYAN);
            $args = array_slice(explode(' ', $step), 2);
            passthru(implode(' ', array_map('escapeshellarg', [PHP_BINARY, $craft, ...$args, ...($args === ['up'] ? ['--interactive=0'] : [])])), $status);
            if ($status !== 0) {
                $this->stderr("  {$step} failed (exit {$status}): the install stops here.\n", Console::FG_RED);

                return ExitCode::UNSPECIFIED_ERROR;
            }
        }
        $this->stdout("  left, the site's front-end:\n" . implode('', array_map(static fn (string $step): string => "    {$step}\n", ImportSteps::frontEnd())));

        return ExitCode::OK;
    }

    // Pre:  $source addresses a Figma node
    // Post: the workspace of the set's handle (--handle, else the one its Figma name gives) holds its snapshot, with
    //       the drawing of every icon its components declare or its package's overrides.json does (Pipeline::iconNodes()),
    //       and the set's variants are printed, with a warning when the set is imported already under other handles
    //       (Rebuild::importedAs()); the import line takes the fingerprint it read (Line::recordPull()); returns
    //       {handle, snapshot, workspace}, or null after printing why, with $exit DATAERR (a bad address, a bad
    //       handle, or one whose package imports another set: Rebuild::setProblem()) or UNAVAILABLE (Figma could not
    //       be read)
    private function pullSet(string $source, int &$exit): ?array
    {
        try {
            $address = FigmaUrl::parse($source);
            $figma = new RestFigmaSource();
            $payload = $figma->nodes($address['fileKey'], [$address['nodeId']]);
            $handle = $this->handle ?? Naming::kebab(Naming::componentName((string) ($payload['nodes'][$address['nodeId']]['document']['name'] ?? '')), $address['nodeId']);
            $rebuild = $this->rebuild();
            if (($problem = $this->handleProblem($handle) ?? $rebuild->setProblem($handle, $address['fileKey'], $address['nodeId'])) !== null) {
                $this->stderr($problem . "\n", Console::FG_RED);
                $exit = ExitCode::DATAERR;

                return null;
            }
            $others = $rebuild->importedAs($address['fileKey'], $address['nodeId'], $handle);
            $workspace = Workspace::forHandle($handle);
            $iconNodes = Pipeline::iconNodes(Pipeline::overrides($rebuild->dir($handle) . '/overrides.json'));
            $snapshot = (new Extractor($figma))->extract($address['fileKey'], $address['nodeId'], $workspace, $iconNodes);
        } catch (\InvalidArgumentException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);
            $exit = ExitCode::DATAERR;

            return null;
        } catch (\Throwable $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);
            $exit = ExitCode::UNAVAILABLE;

            return null;
        }
        try {
            if (Line::available()) {
                Line::craft()->recordPull($address['fileKey'], $address['nodeId'], $snapshot['root']['name'], (string) $snapshot['source']['fingerprint']);
            }
        } catch (\Throwable $e) {
            $this->stderr('  the import line kept the fingerprint of its last sync, not this pull\'s: ' . $e->getMessage() . "\n", Console::FG_YELLOW);
        }

        $this->stdout("{$handle}: {$snapshot['root']['name']} ({$snapshot['root']['type']}) from {$snapshot['source']['fileName']}\n");
        if ($others !== []) {
            $this->stdout('  warning: this Figma set is imported already as ' . implode(', ', $others) . ", so {$handle} would be one more component of it, sharing its review on the import line; to import it again, pull it with --handle={$others[0]}\n", Console::FG_YELLOW);
        }
        foreach ($snapshot['variants'] as $variant) {
            $this->stdout("  variant {$variant['nodeId']} {$variant['name']}" . (is_file($workspace->path($variant['image'])) ? '' : ' (no image)') . "\n");
        }
        $this->stdout("  workspace {$workspace->dir}\n");

        return ['handle' => $handle, 'snapshot' => $snapshot, 'workspace' => $workspace];
    }

    // Pre:  $address is FigmaUrl::parse()'s, or null for the project alone
    // Post: returns Doctor::checks()'s facts of this project: the token (never its value), the file's name or Figma's
    //       refusal, the Brand's Figma foundations, the files map.json holds styles of and, per file, the styles whose
    //       preset the site does not store (a set styled but never imported), admin changes, the folders a
    //       build writes, the import line, the site's generated and built CSS, and the Node and Tailwind Verify needs
    private function doctorFacts(?array $address): array
    {
        $token = RestFigmaSource::configured();
        $file = null;
        if ($address !== null) {
            $file = ['fileKey' => $address['fileKey'], 'name' => null, 'refusal' => null];
            if ($token) {
                try {
                    $name = (new RestFigmaSource())->file($address['fileKey'], 1)['name'] ?? null;
                    $file['name'] = is_string($name) && $name !== '' ? $name : null;
                } catch (\Throwable $e) {
                    $file['refusal'] = $e->getMessage();
                }
            }
        }
        $source = Brand::service()->current()['source'] ?? null;
        $map = is_file(Rebuild::mapPath()) ? Artifact::read(Rebuild::mapPath(), Mapping::SCHEMA) : [];
        $keys = array_map('strval', array_keys($map['components'] ?? []));
        $styles = array_values(array_unique(array_map(static fn (string $key): string => explode('/', $key, 2)[0], array_filter($keys, static fn (string $key): bool => str_contains($key, '/')))));
        if ($address !== null && array_filter($keys, static fn (string $key): bool => !str_contains($key, '/')) !== []) {
            $styles[] = $address['fileKey'];
        }
        $pending = [];
        foreach ($map['components'] ?? [] as $key => $entry) {
            if (str_contains((string) $key, '/') && is_string($entry['preset'] ?? null) && BaseFields::presetsService()->getByUid($entry['preset']) === null) {
                $pending[explode('/', (string) $key, 2)[0]][] = (string) ($entry['name'] ?? $key);
            }
        }
        $folders = [];
        foreach ([(string) Craft::getAlias(BaseFields::componentsService()->siteComponentsPath), (string) Craft::getAlias('@root/migrations')] as $dir) {
            $folders[$dir] = Folders::writable($dir);
        }
        exec('node --version 2>/dev/null', $version, $status);

        return [
            'token' => $token,
            'file' => $file,
            'foundations' => is_array($source) ? ['fileKey' => (string) ($source['fileKey'] ?? ''), 'fileName' => (string) ($source['fileName'] ?? '')] : null,
            'styles' => $styles,
            'stylesPending' => $pending,
            'adminChanges' => Craft::$app->getConfig()->getGeneral()->allowAdminChanges,
            'folders' => $folders,
            'line' => Line::available(),
            'css' => [
                'sources' => is_file((string) Craft::getAlias(CssController::SOURCES)),
                'brand' => is_file((string) Craft::getAlias(Brand::CSS_FILE)),
                'build' => is_file((string) Craft::getAlias(CssController::MANIFEST)),
            ],
            'node' => $status === 0 && isset($version[0]) ? trim($version[0]) : null,
            'tailwind' => is_dir((string) Craft::getAlias('@root/node_modules/@tailwindcss/node')),
            'playwright' => is_dir((string) Craft::getAlias('@root/node_modules/@playwright/test')),
        ];
    }

    // Pre:  the workspace of $handle holds snapshot.json
    // Post: it holds structure.json, styles.json and content.json, with the corrections of the package's
    //       overrides.json (with --workspace, the workspace's); the name is --name, else the installed
    //       package's, else the Figma component's; prints the tree, the props, the issues and the site's own
    //       objects under a handle the import derives (ContentModelApplier::conflicts()); returns OK, or DATAERR when
    //       an artifact is missing, a module reports an error or a derived handle is taken
    public function actionPlan(string $handle): int
    {
        try {
            $report = $this->rebuild()->plan($handle, $this->workspace === null ? null : $this->workspaceOf($handle), $this->name);
        } catch (\InvalidArgumentException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $this->printPlan($handle, $report);

        return $report['failed'] ? ExitCode::DATAERR : ExitCode::OK;
    }

    // Pre:  $report is Rebuild::plan()'s for $handle
    // Post: prints the plan: the tree, the props, the presets, the issues, the conflicts and the next step
    private function printPlan(string $handle, array $report): void
    {
        $plan = $report['plan'];
        $this->stdout("{$handle} ({$plan['structure']['name']}): " . count($plan['structure']['nodes']) . ' nodes, ' . count($plan['content']['props']) . " props\n");
        foreach (self::planTree($plan['structure'], $plan['content']) as $line) {
            $this->stdout($line . "\n");
        }
        if (($plan['styles']['presets'] ?? []) !== []) {
            $presets = '';
            foreach ($plan['styles']['presets'] as $h => $p) {
                $presets .= ", {$h} ({$p['name']})";
            }
            $this->stdout('  presets: default (' . ($plan['structure']['style']['name'] ?? 'Default') . ')' . $presets . "\n");
        }
        $this->printIssues($report['issues']);
        foreach ($report['conflicts'] as $conflict) {
            $this->stdout("    error content model: {$conflict}\n", Console::FG_RED);
        }
        $this->stdout('  next: ' . ImportSteps::afterPlan($handle, $report['failed']) . "\n");
    }

    // Pre:  the workspace of $handle holds snapshot.json
    // Post: it holds the plan's three documents, as actionPlan() writes them, and prepare.md: the steps of the build
    //       method the component still misses (PrepareReport, DESIGN-CONTRACT §6), the foundations' F1 among them
    //       when the Brand does not mirror the component's file; prints its path and its count of steps; returns
    //       OK, or DATAERR when an artifact is missing
    public function actionPrepare(string $handle): int
    {
        try {
            ['plan' => $plan, 'workspace' => $workspace] = $this->rebuild()->plan($handle, $this->workspace === null ? null : $this->workspaceOf($handle), $this->name, true);
        } catch (\InvalidArgumentException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $file = $workspace->path(PrepareReport::FILE);
        file_put_contents($file, PrepareReport::markdown($plan));
        $steps = PrepareReport::steps($plan);
        $count = array_sum(array_map('count', $steps));
        $this->stdout("{$handle}: " . ($count === 0 ? 'nothing is missing from the design contract' : "{$count} item(s) in " . count($steps) . ' step(s) of the method: ' . implode(', ', array_keys($steps))) . "\n  {$file}\n");

        return ExitCode::OK;
    }

    // Pre:  $handle is empty (prints the machine-readable contract spec) or names a pulled component workspace
    // Post: prints PreflightSpec::contract() or PreflightSpec::evaluate() as JSON (--json) or text summary; returns OK,
    //       or DATAERR when the evaluated plan fails or an artifact is missing
    public function actionPreflight(string $handle = ''): int
    {
        if ($handle === '') {
            $source = Brand::service()->current()['source'] ?? null;
            $project = [
                'foundations' => is_array($source) ? ['fileKey' => (string) ($source['fileKey'] ?? ''), 'fileName' => (string) ($source['fileName'] ?? '')] : null,
                'map' => is_file(Rebuild::mapPath()),
            ];
            $spec = PreflightSpec::contract($project);
            if ($this->json) {
                $this->stdout(json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
            } else {
                $this->stdout(sprintf(
                    "%s: %d rules, %d codes, %d steps, severities: %s\n",
                    $spec['schema'],
                    count($spec['rules']),
                    count($spec['codes']),
                    count($spec['steps']),
                    implode(', ', $spec['severities']),
                ));
            }

            return ExitCode::OK;
        }
        try {
            $report = $this->rebuild()->plan($handle, $this->workspace === null ? null : $this->workspaceOf($handle), $this->name, true);
        } catch (\InvalidArgumentException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $eval = PreflightSpec::evaluate($handle, $report);
        if ($this->json) {
            $this->stdout(json_encode($eval, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        } else {
            $c = $eval['counts'];
            $this->stdout(sprintf(
                "%s: %s (%d error(s), %d warning(s), %d info)\n",
                $handle,
                $eval['ok'] ? 'ready' : 'blocked',
                $c[Issues::ERROR],
                $c[Issues::WARNING],
                $c[Issues::INFO],
            ));
        }

        return $report['failed'] ? ExitCode::DATAERR : ExitCode::OK;
    }

    // Pre:  none
    // Post: returns the plan and build of this command's site, its pipeline over the vocabulary of --brand, else of the
    //       site's Brand, and over --map, else the site's map.json; throws \InvalidArgumentException when --brand names
    //       no Brand file or --map no file
    private function rebuild(): Rebuild
    {
        $map = $this->map === null ? Rebuild::mapPath() : $this->rootPath($this->map);
        if ($this->map !== null && !is_file($map)) {
            throw new \InvalidArgumentException("No map.json at {$map}.");
        }

        return Rebuild::craft(new Pipeline($this->vocabulary(), Pipeline::mapping($map), FoundationsMerge::baseline($this->brandModel())));
    }

    // Pre:  $path is an option's file path, absolute or relative to the project root
    // Post: returns it absolute
    private function rootPath(string $path): string
    {
        return str_starts_with($path, '/') ? $path : Craft::getAlias('@root') . '/' . $path;
    }

    // Pre:  none
    // Post: returns the presets of --presets (OverlayPresetSource::presetsOf()), or [] without it; throws
    //       \InvalidArgumentException naming the file when it cannot be read as a presets payload
    private function overlayPresets(): array
    {
        if ($this->presets === null) {
            return [];
        }
        $path = $this->rootPath($this->presets);
        $json = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        try {
            return OverlayPresetSource::presetsOf($json, $this->brandModel());
        } catch (\InvalidArgumentException $e) {
            throw new \InvalidArgumentException("{$path}: {$e->getMessage()}", 0, $e);
        }
    }

    // Pre:  the workspace of $handle holds the snapshot of a button or link component set (figma/pull)
    // Post: fields-library/figma/styles/<handle>.json holds one preset per Style option of the set
    //       (Pipeline::styles(), docs/figma/CONTRACTS.md §10), canonical and validated, as a presets/import payload,
    //       and map.json maps each option's instances to its preset (entries already confirmed are kept); with
    //       --dry-run nothing is written; the style component is --component, else the one the set's `CMS: button` or
    //       `CMS: link` line declares (C5); returns OK, DATAERR when an artifact is missing, the set declares neither, a
    //       preset is invalid or
    //       the set has an error (contract.foundations, when the Brand's Figma foundations are not the set's file's,
    //       a contract or a Translate error), and then writes nothing
    public function actionStyles(string $handle): int
    {
        try {
            $snapshot = Artifact::read($this->workspaceOf($handle)->path(Workspace::SNAPSHOT), SnapshotBuilder::SCHEMA);
        } catch (\InvalidArgumentException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $built = $this->styleSet($handle, $snapshot);
        if ($built === null) {
            return ExitCode::DATAERR;
        }
        ['component' => $component, 'result' => $result] = $built;
        $components = BaseFields::componentsService();
        $fileKey = is_string($snapshot['source']['fileKey'] ?? null) ? $snapshot['source']['fileKey'] : null;
        $claimed = Mapping::claimedElsewhere(is_file(Rebuild::mapPath()) ? Artifact::read(Rebuild::mapPath(), Mapping::SCHEMA) : [], $result['map'], $fileKey);
        if ($claimed !== []) {
            $this->stderr('  ' . count($claimed) . " of these presets are another file's styles already (map.json: " . implode(', ', $claimed) . "), so loading them would replace a design system's buttons or links: name this set's presets after its design system with --system=<name> (for example --system=\"Area\").\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $invalid = in_array(Issues::ERROR, array_column($result['issues'], 'severity'), true);
        ['presets' => $result['presets'], 'errors' => $errors] = self::validatedPresets($component, $result['presets']);
        foreach ($errors as $error) {
            $this->stderr("  {$error}\n", Console::FG_RED);
            $invalid = true;
        }
        foreach ($result['presets'] as $preset) {
            $this->stdout("  {$preset['handle']}  “{$preset['name']}”  {$preset['uid']}\n");
        }
        $this->printIssues($result['issues'], true);
        if ($invalid) {
            $this->stderr("  nothing written: fix the errors above, then run it again.\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $shown = "fields-library/figma/styles/{$handle}.json";
        $file = Craft::getAlias("@root/{$shown}");
        if ($this->dryRun) {
            $this->stdout('  dry run: would write ' . count($result['presets']) . " preset(s) to {$shown} and " . count($result['map']) . " map.json entries\n");

            return ExitCode::OK;
        }
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0775, true);
        }
        // keepEdited: importing it again keeps a style the site changed in the editor (PresetManager::import()).
        file_put_contents($file, json_encode(['keepEdited' => true, 'presets' => $result['presets']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        [$map, $dropped] = Mapping::withStyles(is_file(Rebuild::mapPath()) ? Artifact::read(Rebuild::mapPath(), Mapping::SCHEMA) : [], $result['set'], $result['map'], $fileKey);
        foreach ($dropped as $key) {
            $this->stdout("  map.json: dropped {$key}\n");
        }
        Artifact::write(Rebuild::mapPath(), $map);
        $this->stdout("  {$shown}\n  map.json: " . count($result['map']) . " entries\n  next: vendor/bin/figma-verify {$handle}, then take a snapshot and php craft fields-library/presets/import {$shown}\n");

        return ExitCode::OK;
    }

    // Pre:  fields-library/figma/map.json is the site's map (figma/styles' entries), or there is none; Project Config is
    //       writable unless --dry-run
    // Post: each button or link style map.json names that figma/styles imported takes the keyboard looks it lacks, a
    //       value the site stored kept wherever it is (StyleLooks::run()), then each imported component's controls over
    //       a video take the media ring in place of the Brand's ring an import gave them, or where it gave none
    //       (ImportRings::run()); prints each style and import with what it takes (StyleLooks::lines(),
    //       ImportRings::lines()); with --dry-run nothing is written; returns OK, NOPERM while admin changes are not
    //       allowed (nothing is written then), DATAERR when map.json cannot be read or a preset could not be saved (the
    //       others are)
    public function actionKeyboardLooks(): int
    {
        try {
            $map = is_file(Rebuild::mapPath()) ? Artifact::read(Rebuild::mapPath(), Mapping::SCHEMA) : [];
        } catch (\InvalidArgumentException $e) {
            return $this->refuse($e->getMessage(), ExitCode::DATAERR);
        }
        $manager = BaseFields::presetsService()->getManager();
        $run = StyleLooks::run($manager, new Mapping($map), $this->dryRun);
        if ($run['readOnly']) {
            return $this->refuse('  ' . PresetManager::READ_ONLY_REASON . ' Nothing was changed: run it where admin changes are allowed, then deploy its Project Config. With --dry-run it lists what it would add.', ExitCode::NOPERM);
        }
        $rings = ImportRings::run($manager, $this->dryRun, $this->importCatalog()->handles());
        foreach ([...StyleLooks::lines($run['items']), ...ImportRings::lines($rings['items'])] as $line) {
            $this->stdout("{$line}\n");
        }
        if ($this->dryRun) {
            $this->stdout("  dry run: nothing written\n");
        }

        return in_array(StyleLooks::ERROR, array_column($run['items'], 'status'), true) || in_array(ImportRings::ERROR, array_column($rings['items'], 'status'), true) ? ExitCode::DATAERR : ExitCode::OK;
    }

    // Pre:  $snapshot is the snapshot in the workspace of $handle
    // Post: returns ['component' => its style component (--component, else the one its description declares), 'result'
    //       => StylePresetBuilder::build() of it, through the pipeline, with the component's option defaults, over
    //       the foundations and the registry of one Brand (--brand's file, else the site's)], or null after printing
    //       why: the set declares no button or link, or there is no such style component; throws
    //       \InvalidArgumentException when --brand's file cannot be read
    private function styleSet(string $handle, array $snapshot): ?array
    {
        $component = $this->component ?? StylePresetBuilder::componentFor($snapshot);
        if ($component === null) {
            $this->stderr("“{$snapshot['root']['name']}” declares neither `CMS: button` nor `CMS: link` in its description (C5 · F2): add the line to the set in Figma and pull it again, or pass --component.\n", Console::FG_RED);

            return null;
        }
        $definition = BaseFields::componentsService()->get($component);
        if (!isset(StylePresetBuilder::COMPONENTS[$component]) || $definition === null) {
            $this->stderr("No style component {$component} (button-style or link-style).\n", Console::FG_RED);

            return null;
        }
        $options = array_map(static fn (array $option): mixed => $option['default'] ?? null, $definition->options());
        $pipeline = new Pipeline($this->vocabulary(), Pipeline::mapping(Rebuild::mapPath()), FoundationsMerge::baseline($this->brandModel()));
        $workspace = $this->workspaceOf($handle);
        $read = static fn (string $path): ?string => is_file($workspace->path($path)) ? (string) file_get_contents($workspace->path($path)) : null;
        $allowed = [];
        foreach ($definition->nodeIds('default') as $id) {
            $allowed[$id] = $definition->allowedGroups('default', $id) ?? [];
        }

        return ['component' => $component, 'result' => $pipeline->styles($snapshot, $component, $allowed, $options, $this->system, $read)];
    }

    // Pre:  --file, else fields-library/figma/foundations.json, holds a figma-foundations@1 export (the
    //       figma-prepare skill's exportFoundations); Project Config is writable unless --dry-run
    // Post: the export is loaded into the Brand (Brand::applyFoundations(), docs/specs/BRAND-TOKENS.md §5): each row the
    //       file and the Brand differ on takes its choice (--take, --keep, --drop; else its status's default), the
    //       brand CSS is exported; prints what it read, its fingerprint (FoundationsExport::check()), every row that
    //       differs and the library names the file does not fill (or all of it as JSON with --json); returns OK (also
    //       when nothing changed, and on a dry run), DATAERR on a missing or invalid file, one whose content is not the
    //       export its fingerprint was taken of, a row changed both in Figma and in the Brand with no choice, or a
    //       refused choice (nothing is written then), NOPERM while admin changes are not allowed
    public function actionFoundations(): int
    {
        $path = Craft::getAlias($this->file ?? FoundationsExport::PATH);
        $export = json_decode((string) @file_get_contents($path), true);
        if (!is_array($export)) {
            $this->stderr("No foundations at {$path}: export them from Figma first (the figma-prepare skill).\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $read = FoundationsExport::read($export);
        if (!$this->json) {
            foreach ($read['lines'] as $line) {
                $read['refused'] ? $this->stderr("  {$line}\n", Console::FG_RED) : $this->stdout("  {$line}\n");
            }
        }
        $section = $read['section'];
        if ($section === null) {
            foreach ($read['errors'] as $error) {
                $this->stderr("  {$error}\n", Console::FG_RED);
            }

            return ExitCode::DATAERR;
        }
        $brand = Brand::service();
        $was = $brand->sourceFileKey();
        $choices = self::choices(FoundationsMerge::rows($brand->current(), $section), ['take' => $this->take, 'keep' => $this->keep, 'remove' => $this->drop]);
        if ($choices['errors'] !== []) {
            foreach ($choices['errors'] as $error) {
                $this->stderr("  {$error}\n", Console::FG_RED);
            }

            return ExitCode::DATAERR;
        }
        $loaded = $brand->applyFoundations($section, $choices['choices'], ['fingerprint' => $read['fingerprint'], 'loadedAt' => gmdate('Y-m-d\TH:i:s\Z')], $this->dryRun);
        if ($this->json) {
            $this->stdout(json_encode(array_intersect_key($loaded, array_flip(['status', 'rows', 'unfilled', 'notes', 'errors', 'warnings'])), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        } else {
            if ($was !== null && $was !== $section['source']['fileKey']) {
                $this->stdout("  the Brand was loaded from another file ({$was}): its rows compare with that file, and its tokens this file lacks stay as the Brand's own\n", Console::FG_YELLOW);
            }
            $this->printLoad($section, $loaded, $choices['choices']);
        }

        return match ($loaded['status']) {
            'read_only' => $this->refuse('  The Brand is read-only here (allowAdminChanges is off).', ExitCode::NOPERM),
            'refused' => ExitCode::DATAERR,
            default => ExitCode::OK,
        };
    }

    // Pre:  $rows are FoundationsMerge::rows(); $flags maps the choices take, keep and remove (--drop) to their
    //       comma-separated list or null
    // Post: returns ['choices' => row key => choice for every row a flag names (a key; or a prefix of keys before '.'
    //       or ':', or all, among the rows that take the choice: FoundationsMerge::choicesFor()), 'errors' => a flag
    //       naming no row, or one row named by two flags]
    public static function choices(array $rows, array $flags): array
    {
        $choices = [];
        $errors = [];
        foreach ($flags as $choice => $list) {
            foreach ($list === null ? [] : array_filter(array_map('trim', explode(',', $list))) as $item) {
                // A prefix or all names the rows the choice applies to; a key names its row, for the load to refuse.
                $named = array_filter($rows, static fn (array $row): bool => $row['status'] !== FoundationsMerge::SAME && ($row['key'] === $item || (($item === 'all' || str_starts_with($row['key'], "{$item}.") || str_starts_with($row['key'], "{$item}:")) && in_array($choice, FoundationsMerge::choicesFor($row), true))));
                if ($named === [] && $item !== 'all') {
                    $errors[] = '--' . self::FLAGS[$choice] . "={$item} names no row of this load that differs.";
                }
                foreach ($named as $row) {
                    if (isset($choices[$row['key']]) && $choices[$row['key']] !== $choice) {
                        $errors[] = "{$row['key']} is named by --" . self::FLAGS[$choices[$row['key']]] . ' and --' . self::FLAGS[$choice] . '.';
                    }
                    $choices[$row['key']] = $choice;
                }
            }
        }

        return ['choices' => $choices, 'errors' => $errors];
    }

    // Pre:  $loaded is Brand::applyFoundations()'s answer for $section; $choices the choices made
    // Post: prints the file, every row that differs (key, Figma, Brand, status, what it does), the library names the
    //       file does not fill, the errors and warnings, and what was written
    private function printLoad(array $section, array $loaded, array $choices): void
    {
        $this->stdout(sprintf("  %s (%s), exported %s; modes: %s\n", $section['source']['fileName'], $section['source']['fileKey'], $section['source']['exportedAt'], implode(', ', array_map(static fn (array $mode): string => "{$mode['name']} → {$mode['breakpoint']}", $section['modes']))));
        $show = static fn (mixed $value): string => $value === null ? '—' : (is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $differ = array_filter($loaded['rows'], static fn (array $row): bool => $row['status'] !== FoundationsMerge::SAME);
        $this->stdout(sprintf("  %d row(s), %d the same, %d differ\n", count($loaded['rows']), count($loaded['rows']) - count($differ), count($differ)));
        foreach ($differ as $row) {
            $choice = $choices[$row['key']] ?? $row['default'] ?? 'choose';
            $this->stdout(sprintf("    %-34s %-12s %s: Figma %s · Brand %s\n", $row['key'], $row['status'], $choice, $show($row['figma']), $show($row['brand'])));
        }
        if ($loaded['unfilled'] !== []) {
            $this->stdout('  library names this file does not fill (the Brand keeps its own): ' . implode(', ', $loaded['unfilled']) . "\n");
        }
        foreach ($loaded['notes'] as $note) {
            $this->stdout("  note: {$note}\n", Console::FG_YELLOW);
        }
        foreach ($loaded['errors'] as $error) {
            $this->stderr("  {$error}\n", Console::FG_RED);
        }
        foreach ($loaded['warnings'] as $warning) {
            $this->stdout("  warning: {$warning['message']}\n", Console::FG_YELLOW);
        }
        $this->stdout(match ($loaded['status']) {
            'planned' => "  dry run: nothing written\n",
            'saved' => "  the Brand is loaded; build the site's CSS next: npm run build\n",
            'unchanged' => "  the Brand already holds this file\n",
            default => '',
        });
    }

    // Pre:  none
    // Post: prints $message in red and returns $code
    private function refuse(string $message, int $code): int
    {
        $this->stderr("{$message}\n", Console::FG_RED);

        return $code;
    }

    // Pre:  $handles names imported components (comma-separated), installed with their presets; --page is a single
    //       section whose entry has the page's sections field; take a snapshot first, since this writes content
    // Post: the page's sections are one block per module, in order, each in the section preset
    //       DEMO_SECTION_PRESET and holding the component's module block with its Figma content (DemoContent) and
    //       its default preset, and a global's global set holds its content and preset (the page is left alone
    //       when only globals are given); each image is uploaded to the image field's upload location, as Figma
    //       gave it where the pull the package was built from is here (Pipeline::originals()), else the package's
    //       sample, said in yellow, and a demo's asset already there takes the image again; returns
    //       OK, USAGE before anything is read when --page names no section, or DATAERR when a component, the page
    //       or a save fails, or when --page is not a single, whose one
    //       entry is the page (a channel's or a structure's first entry is a real page) (nothing is saved then)
    public function actionDemo(string $handles): int
    {
        if ($this->page === null || $this->page === '') {
            $this->stderr("figma/demo needs --page=<handle>: the single section whose page shows the imports.\n", Console::FG_RED);

            return ExitCode::USAGE;
        }
        $components = BaseFields::componentsService();
        $presets = BaseFields::presetsService();
        $section = Craft::$app->getEntries()->getSectionByHandle($this->page);
        if ($section !== null && $section->type !== \craft\models\Section::TYPE_SINGLE) {
            $this->stderr("The section {$this->page} is a {$section->type}: figma/demo writes the one page of a single, never a page of a channel or a structure.\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $page = $section === null ? null : \craft\elements\Entry::find()->sectionId($section->id)->status(null)->one();
        $sectionPreset = $presets->getByHandle('section', self::DEMO_SECTION_PRESET);
        if (!$page instanceof \craft\elements\Entry || $sectionPreset === null) {
            $this->stderr(!$page instanceof \craft\elements\Entry ? "No page entry in the section {$this->page} (create it with its migration).\n" : 'No section preset ' . self::DEMO_SECTION_PRESET . ".\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $dir = Craft::getAlias($components->siteComponentsPath);
        $blocks = [];
        foreach (array_filter(array_map('trim', explode(',', $handles))) as $handle) {
            $definition = $components->get($handle);
            $model = is_file("{$dir}/{$handle}/content-model.json") ? json_decode((string) file_get_contents("{$dir}/{$handle}/content-model.json"), true) : null;
            $global = $definition?->craft()['global'] ?? null;
            if ($definition === null || !is_array($model) || (($definition->craft()['entryType'] ?? null) === null && $global === null)) {
                $this->stderr("{$handle} is not an imported module or global ({$dir}/{$handle}/).\n", Console::FG_RED);

                return ExitCode::DATAERR;
            }
            $lists = [];
            foreach ($model['lists'] ?? [] as $list) {
                $lists[$list['field']['handle']] = $list['entryType']['handle'];
            }
            $originals = Pipeline::originals(Workspace::forHandle($handle), "{$dir}/{$handle}");
            if ($originals['reason'] !== null && glob("{$dir}/{$handle}/samples/*") !== []) {
                $this->stderr("  {$handle}: its images are the package's " . SampleImages::WIDTH . " px samples: {$originals['reason']}\n", Console::FG_YELLOW);
            }
            $assets = $this->dryRun ? [] : SampleAssets::demo($handle, $definition, "{$dir}/{$handle}/samples", $originals['images'], self::DEMO_IMAGE_FIELD, fn (string $line) => str_starts_with($line, 'ERROR') ? $this->stderr("  {$line}\n", Console::FG_RED) : $this->stdout("  {$line}\n"));
            $preset = $presets->defaultFor($handle) ?? ($presets->getAll($handle)[0] ?? null);
            if ($global !== null) {
                // A global's content lives in its global set, which every page's layout renders.
                [$setHandle, $presetField] = explode('.', $global, 2);
                $values = DemoContent::fields($definition, $presetField, $preset?->uid, $lists, $assets, \craft\helpers\UrlHelper::siteUrl(), RichTextFields::holdsHtml());
                $set = Craft::$app->getGlobals()->getSetByHandle($setHandle);
                $this->stdout("  {$handle}: “{$definition->name()}”, global {$setHandle}, preset " . ($preset->handle ?? 'none') . ', ' . count($values) . " fields\n");
                if (!$this->dryRun && $set !== null) {
                    $set->setFieldValues($values);
                    if (!Craft::$app->getElements()->saveElement($set)) {
                        $this->stderr("The global set {$setHandle} did not save: " . json_encode($set->getErrors(), JSON_UNESCAPED_UNICODE) . "\n", Console::FG_RED);

                        return ExitCode::DATAERR;
                    }
                }
                continue;
            }
            $blocks[] = DemoContent::section($sectionPreset->uid, [DemoContent::module($definition, $preset?->uid, $lists, $assets, \craft\helpers\UrlHelper::siteUrl(), RichTextFields::holdsHtml())]);
            $this->stdout("  {$handle}: “{$definition->name()}”, preset " . ($preset->handle ?? 'none') . ', ' . count($blocks[array_key_last($blocks)]['fields'][DemoContent::MODULES_FIELD]['entries']['new1']['fields']) . " fields\n");
        }
        if ($blocks === []) {
            return ExitCode::OK;
        }
        if ($this->dryRun) {
            $this->stdout("  dry run: would replace the sections of {$this->page} (#{$page->id}) with " . count($blocks) . " block(s)\n");

            return ExitCode::OK;
        }
        $page->setFieldValue(DemoContent::PAGE_FIELD, DemoContent::matrix($blocks));
        if (!Craft::$app->getElements()->saveElement($page)) {
            $this->stderr('The page did not save: ' . json_encode($page->getErrors(), JSON_UNESCAPED_UNICODE) . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $this->stdout("  {$this->page} (#{$page->id}): " . count($blocks) . ' section(s); ' . ($page->getUrl() ?? '') . "\n");

        return ExitCode::OK;
    }

    // Pre:  the workspace of $handle holds a plan; Project Config is writable unless --dry-run
    // Post: the site package fields-library/components/<handle>/ holds the built files and no other but its
    //       overrides.json (PackageBuilder::stale()), and migrations/ holds one import migration of it
    //       (MigrationWriter::plan()): the newest that installs it, else a new one, every other of the handle
    //       removed; prints each file as new, changed, unchanged or removed, and the command that deletes the
    //       stored preset of each preset file removed; with --dry-run writes and removes nothing ('would write',
    //       'would remove'); returns OK, or DATAERR when the plan is missing or has an error (an untranslated
    //       plan, contract.foundations, among them), or a handle it derives is the site's own object's
    //       (ContentModelApplier::conflicts()), checked before anything is built
    public function actionBuild(string $handle): int
    {
        try {
            $report = $this->rebuild()->build($handle, $this->dryRun);
        } catch (\InvalidArgumentException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }

        return $this->printBuild($handle, $report) ? ExitCode::OK : ExitCode::DATAERR;
    }

    // Pre:  $report is Rebuild::build()'s for $handle
    // Post: prints its refusal, or each file as new, changed, unchanged or removed, the migration, the command that
    //       deletes the stored preset of each preset file removed and the step left; returns whether it built
    private function printBuild(string $handle, array $report): bool
    {
        $refused = $report['refused'];
        if ($refused !== null) {
            $this->stderr(match ($refused['reason']) {
                'plan' => "The plan has errors, so nothing is built:\n" . implode('', array_map(static fn (string $m): string => "  {$m}\n", $refused['messages'])),
                'missing' => $refused['messages'][0] . "\n  run php craft fields-library/figma/plan {$handle} first\n",
                'conflicts' => "The site refuses this import, so nothing is built:\n" . implode('', array_map(static fn (string $c): string => "  {$c}\n", $refused['messages'])),
                default => $refused['messages'][0] . "\n",
            }, Console::FG_RED);

            return false;
        }
        $this->stdout(($this->dryRun ? 'Would write' : 'Writing') . " {$report['dir']}\n");
        foreach ($report['files'] as $path => $state) {
            $this->stdout("  {$state} {$path}\n");
        }
        foreach ($report['removed'] as $path) {
            $this->stdout('  ' . ($this->dryRun ? 'would remove' : 'removed') . " {$path}\n");
        }
        if ($report['added'] !== []) {
            $this->stdout('  new parts: ' . implode(', ', $report['added']) . " (settings version {$report['settingsVersion']}): " . ImportSteps::PRESETS_INSTALL . " gives them to the presets edited before\n");
        }
        if (!$report['written']) {
            $this->stdout("  the content model and the sample images are unchanged: no migration (migrations/{$report['migration']} installs them)\n");
        } else {
            $this->stdout('  ' . ($this->dryRun ? 'would write' : 'new') . " migrations/{$report['migration']}\n");
        }
        foreach ($report['removedMigrations'] as $file) {
            $this->stdout('  ' . ($this->dryRun ? 'would remove' : 'removed') . " migrations/{$file}\n");
        }
        foreach ($report['dropped'] as $path => $uid) {
            $this->stdout("  {$path} is no longer built: php craft fields-library/presets/delete {$uid} removes its stored preset\n");
        }
        $this->stdout(match (true) {
            $this->dryRun => "  dry run: nothing written\n",
            $report['written'] => "  next, to install it:\n" . implode('', array_map(static fn (string $step): string => "    {$step}\n", ImportSteps::install())),
            $report['presetsChanged'] => '  next: ' . ImportSteps::PRESETS_INSTALL . " installs the new presets, updates the changed ones (unless someone modified them) and gives a modified one the parts that came after it was saved\n",
            default => "  nothing to install\n",
        });

        return true;
    }

    // Pre:  the package of $handle is built (figma/build) and its workspace holds its plan (figma/plan)
    // Post: marks the form's place (docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md §2): overrides.json's model.form
    //       names container $element with --place (start or end of its children), or, with --remove, the form is taken
    //       out; then plans and builds the import again, so its template, manifest, content model and migration hold
    //       the form, and prints the step left (craft up). Returns DATAERR for an element that is not a container of
    //       the component outside its lists, or for a --place that is neither start nor end
    public function actionForm(string $handle, ?string $element = null): int
    {
        try {
            $report = $this->rebuild()->placeForm($handle, $this->remove ? null : ($element ?? ''), $this->place);
        } catch (\InvalidArgumentException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        if ($report['plan'] === null && $report['refused'] !== null) {
            $messages = $report['refused']['messages'];
            $this->stderr($messages[0] . ($report['refused']['reason'] === 'missing' ? "\n  run php craft fields-library/figma/plan {$handle} first" : '') . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $this->stdout(($this->remove ? 'Took the form out of' : "Placed the form at the {$this->place} of “{$element}” in") . " {$handle} ({$report['file']})\n");
        $this->printPlan($handle, $report['plan']);
        if (!$report['plan']['failed'] && $this->printBuild($handle, $report['build']) && $report['refused'] === null) {
            $this->stdout("Next: php craft up, to apply the import's migration.\n");

            return ExitCode::OK;
        }
        $this->stderr("The form's place is not kept: overrides.json and the plan are back as they were.\n", Console::FG_RED);

        return ExitCode::DATAERR;
    }

    // Pre:  the workspace of $handle holds a plan, or the snapshot of a button or link set; node runs in this environment
    // Post: for a button or link set, as renderStyles(); else the workspace's verify/ holds the package built from the plan (not installed) and no other file
    //       under package/<handle>/, render.html (its default preset in preview mode, with the site's compiled
    //       CSS inline, under the Brand at its Figma file's values: FoundationsMerge::figmaValues() of the site's
    //       Brand or --brand's, so an edit the Brand made since the load is no import problem), where the plan has an
    //       image or a loop a site may fill with a looping video (VerifyMeta::loops()) render.video.html (the same
    //       page with each of their samples as a video, its classes compiled with the others) and meta.json (the
    //       width and the Figma image of every version); prints them; returns OK, or DATAERR/UNSPECIFIED_ERROR when a
    //       step fails (an untranslated plan, contract.foundations, has no package to render)
    public function actionRender(string $handle): int
    {
        $workspace = $this->workspaceOf($handle);
        try {
            $set = Artifact::read($workspace->path(Workspace::SNAPSHOT), SnapshotBuilder::SCHEMA);
        } catch (\InvalidArgumentException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        if (StylePresetBuilder::componentFor($set) !== null) {
            return $this->renderStyles($handle, $workspace, $set);
        }
        try {
            $files = Pipeline::package($workspace);
            $structure = Artifact::read($workspace->path(Workspace::STRUCTURE), Interpreter::SCHEMA);
            $styles = Artifact::read($workspace->path(Workspace::STYLES), Translator::SCHEMA);
            $snapshot = Artifact::read($workspace->path(Workspace::SNAPSHOT), SnapshotBuilder::SCHEMA);
        } catch (\InvalidArgumentException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $verify = $workspace->path('verify');
        $packageDir = "{$verify}/package/{$handle}";
        // The page renders what the package directory holds, so a file an earlier render left is removed.
        foreach (PackageBuilder::stale($files, Rebuild::filesIn($packageDir)) as $path) {
            Rebuild::removeFile($packageDir, $path);
        }
        foreach ($files as $path => $body) {
            if (!is_dir(dirname("{$packageDir}/{$path}"))) {
                mkdir(dirname("{$packageDir}/{$path}"), 0775, true);
            }
            file_put_contents("{$packageDir}/{$path}", $body);
        }
        $meta = VerifyMeta::of($handle, $structure, $styles, $snapshot);
        try {
            $brand = FoundationsMerge::figmaValues($this->brandModel());
            $overlay = $this->overlayPresets();
        } catch (\InvalidArgumentException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $page = PreviewRenderer::page($handle, $packageDir, PackageBuilder::PRESET, $brand, $overlay);
        $pages = [];
        foreach (array_keys($meta['presets']) as $preset) {
            $pages[$preset] = PreviewRenderer::page($handle, $packageDir, (string) $preset, $brand, $overlay);
        }
        $video = isset($meta['video']) ? PreviewRenderer::page($handle, $packageDir, PackageBuilder::PRESET, $brand, $overlay, VerifyMeta::loops($structure)) : null;
        file_put_contents("{$verify}/render.raw.html", $page . implode("\n", $pages) . ($video === null ? '' : "\n{$video}"));

        $compiled = $this->compileVerifyCss($verify, $brand);
        if ($compiled === null) {
            return ExitCode::UNSPECIFIED_ERROR;
        }
        ['css' => $css, 'output' => $output] = $compiled;
        file_put_contents("{$verify}/" . VerifyMeta::page(), str_replace('/*FL_CSS*/', $css, $page));
        foreach ($pages as $preset => $presetPage) {
            file_put_contents("{$verify}/" . VerifyMeta::page((string) $preset), str_replace('/*FL_CSS*/', $css, $presetPage));
        }
        if ($video !== null) {
            file_put_contents("{$verify}/" . VerifyMeta::VIDEO_PAGE, str_replace('/*FL_CSS*/', $css, $video));
        }
        Artifact::write("{$verify}/meta.json", $meta);
        $widths = [];
        foreach ($meta['widths'] as $bp => $w) {
            $widths[] = "{$bp} {$w} px";
        }
        $this->stdout("{$handle}: verify/render.html for " . implode(', ', $widths) . ' (' . implode(' ', $output) . ")\n  next on the host: vendor/bin/figma-verify {$handle}\n");

        return ExitCode::OK;
    }

    // Pre:  $set is the snapshot of a button or link set (it declares CMS: button or CMS: link) in $workspace
    // Post: verify/ holds render.html (each of its style presets, as figma/styles builds them, alone in preview mode,
    //       PreviewRenderer::specimens(), with the site's compiled CSS inline, under the Brand at its Figma file's
    //       values, as actionRender()) and meta.json (VerifyMeta::styles(): the variant, box, sizing, «Label» and
    //       background each is measured against); prints them; returns OK, or DATAERR when the set's presets cannot
    //       be built (its errors printed), UNSPECIFIED_ERROR when the CSS does not compile
    private function renderStyles(string $handle, Workspace $workspace, array $set): int
    {
        try {
            $brand = FoundationsMerge::figmaValues($this->brandModel());
            $overlay = $this->overlayPresets();
        } catch (\InvalidArgumentException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $built = $this->styleSet($handle, $set);
        if ($built === null) {
            return ExitCode::DATAERR;
        }
        $result = $built['result'];
        $errors = array_map(static fn (array $issue): string => "{$issue['code']} {$issue['message']}", array_filter($result['issues'], static fn (array $issue): bool => $issue['severity'] === Issues::ERROR));
        ['presets' => $result['presets'], 'errors' => $invalid] = self::validatedPresets($built['component'], $result['presets']);
        foreach ([...$errors, ...$invalid] as $error) {
            $this->stderr("  {$error}\n", Console::FG_RED);
        }
        if ($result['presets'] === []) {
            $this->stderr("  {$result['set']} builds no style preset: its style options give none (figma/styles {$handle} says why).\n", Console::FG_RED);
        }
        if ($errors !== [] || $invalid !== [] || $result['presets'] === []) {
            return ExitCode::DATAERR;
        }
        $verify = $workspace->path('verify');
        if (!is_dir($verify)) {
            mkdir($verify, 0775, true);
        }
        $page = PreviewRenderer::specimens($result['presets'], $brand, $overlay);
        file_put_contents("{$verify}/render.raw.html", $page);
        $compiled = $this->compileVerifyCss($verify, $brand);
        if ($compiled === null) {
            return ExitCode::UNSPECIFIED_ERROR;
        }
        file_put_contents("{$verify}/" . VerifyMeta::page(), str_replace('/*FL_CSS*/', $compiled['css'], $page));
        Artifact::write("{$verify}/meta.json", VerifyMeta::styles($set, $result));
        $this->stdout("{$handle}: verify/render.html for " . count($result['presets']) . ' style presets of ' . $result['set'] . ' (' . implode(' ', $compiled['output']) . ")\n  next on the host: vendor/bin/figma-verify {$handle}\n");

        return ExitCode::OK;
    }

    // Pre:  $presets are style presets of $component (StylePresetBuilder::build()'s)
    // Post: returns ['presets' => them with their settings canonical, 'errors' => '<handle>: <path> <code> <message>' for
    //       each setting the component refuses], as presets/import would check them
    private static function validatedPresets(string $component, array $presets): array
    {
        $components = BaseFields::componentsService();
        $errors = [];
        foreach ($presets as $i => $preset) {
            foreach ($components->validateSettings($component, 'default', $preset['settings'])->errors() as $error) {
                $errors[] = "{$preset['handle']}: {$error['path']} {$error['code']} {$error['message']}";
            }
            $presets[$i]['settings'] = $components->canonicalizeSettings($component, 'default', $preset['settings']);
        }

        return ['presets' => $presets, 'errors' => $errors];
    }

    // Pre:  $verify holds render.raw.html; $brand is the Brand model to render with (FoundationsMerge::figmaValues())
    // Post: returns ['css' => the site's Tailwind compiled over the page (verify/render.css) under $brand's CSS
    //       (verify/brand.css, in place of the site's src/css/_fl-brand.css), 'output' => what the compiler printed],
    //       or null after printing why it did not compile
    private function compileVerifyCss(string $verify, array $brand): ?array
    {
        $site = Craft::getAlias('@root');
        $script = dirname(__DIR__, 3) . '/resources/figma/compile-css.mjs';
        $brandCss = "{$verify}/brand.css";
        file_put_contents($brandCss, Brand::service()->css($brand));
        exec('node ' . escapeshellarg($script) . ' ' . escapeshellarg($site) . ' ' . escapeshellarg("{$verify}/render.raw.html") . ' ' . escapeshellarg("{$verify}/render.css") . ' ' . escapeshellarg($brandCss) . ' 2>&1', $output, $status);
        if ($status !== 0) {
            $this->stderr("The CSS did not compile:\n" . implode("\n", $output) . "\n", Console::FG_RED);

            return null;
        }

        return ['css' => (string) file_get_contents("{$verify}/render.css"), 'output' => $output];
    }

    // Pre:  the workspace of $handle holds a plan
    // Post: prints node $node of every artifact: its Figma layer, role and size, its style decisions (or why the
    //       plan has none: contract.foundations), its prop, and the issues that name it; returns OK, or DATAERR
    //       when the node or the plan is missing
    public function actionExplain(string $handle, string $node): int
    {
        $workspace = $this->workspaceOf($handle);
        try {
            $structure = Artifact::read($workspace->path(Workspace::STRUCTURE), Interpreter::SCHEMA);
            $styles = Artifact::read($workspace->path(Workspace::STYLES), Translator::SCHEMA);
            $content = Artifact::read($workspace->path(Workspace::CONTENT), Modeler::SCHEMA);
        } catch (\InvalidArgumentException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $entry = array_values(array_filter($structure['nodes'], static fn (array $n): bool => $n['id'] === $node))[0] ?? null;
        if ($entry === null) {
            $this->stderr("No node '{$node}'. Nodes: " . implode(', ', array_column($structure['nodes'], 'id')) . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }

        $this->stdout("{$node}: “{$entry['label']}” <{$entry['tag']}> {$entry['role']}, Figma layer " . json_encode($entry['figmaId']) . "\n");
        // A node present only from a wider version (a card's hover-only layer) is read at its first one.
        $first = (string) array_key_first($entry['size']);
        $this->stdout('  interpret  size ' . json_encode($entry['size'][$first]['h']) . ' × ' . json_encode($entry['size'][$first]['v']) . ($first === 'base' ? '' : " (from {$first})") . "\n");
        foreach (['layout', 'text'] as $key) {
            if (isset($entry[$key][$first])) {
                $this->stdout("  interpret  {$key} " . json_encode($entry[$key][$first], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
            }
        }
        foreach (array_filter($structure['issues'], static fn (array $i): bool => $i['code'] === FoundationsCheck::CODE) as $unread) {
            $this->stdout("  translate  not translated: {$unread['message']}\n");
        }
        foreach ($styles['nodes'][$node]['decisions'] ?? [] as $d) {
            $value = is_string($d['value']) ? $d['value'] : json_encode($d['value']);
            $this->stdout(sprintf("  translate  %s%s = %s  (%s; figma %s, measure %s, delta %s)\n", $d['breakpoint'] === null ? '' : "[{$d['breakpoint']}] ", $d['group'], $value, $d['rule'], json_encode($d['figma']), json_encode($d['measure']), json_encode($d['delta'])));
        }
        if (($styles['nodes'][$node]['controls'] ?? []) !== []) {
            $this->stdout('  translate  controls ' . implode(' ', $styles['nodes'][$node]['controls']) . "\n");
        }
        $template = array_column($structure['nodes'], null, 'id')[$node] ?? null;
        $list = is_array($template['list'] ?? null) ? self::listPropOf($content['props'], $template['list']['id']) : null;
        if ($list !== null) {
            $this->stdout("  model      list prop “{$list['label']}” ({$template['list']['id']}): the Matrix {$list['handle']}, " . count($list['placeholder']) . " items in Figma\n");
        }
        [$prop, $list] = self::propOf($content, $node);
        if ($prop !== null) {
            $this->stdout("  model      {$prop['kind']} prop, field instance “{$prop['label']}” ({$prop['handle']}) of " . PackageModel::KIT[$prop['kind']] . ($list === null ? '' : " in the item entry type of “{$list['label']}”") . "\n");
        }
        $this->printIssues(array_filter([...$structure['issues'], ...$styles['issues'], ...$content['issues']], static fn (array $i): bool => $i['node'] === $node));

        return ExitCode::OK;
    }

    // Pre:  $structure is a figma-structure@1 document; $content the figma-content@1 document modelled from it
    // Post: returns figma/plan's tree, one line per node with its tag, its role, its list and its field; a form
    //       placed after the import (content's form) is a line of its own, first or last among its container's
    //       children as Build places it, marked as no part of the Figma design
    public static function planTree(array $structure, array $content): array
    {
        $form = $content['form'] ?? null;
        $formText = $form === null ? '' : "{$form['id']} <div> form → form field “{$content['props'][$form['id']]['label']}” ({$content['props'][$form['id']]['handle']}), placed after the import";
        $lines = [];
        /** @var array<string, int> $depth */
        $depth = [];
        // The depth of the container whose last descendant the form follows (place end), while the walk is inside it.
        $closing = null;
        foreach ($structure['nodes'] as $node) {
            $depth[$node['id']] = $node['parent'] === null ? 0 : $depth[$node['parent']] + 1;
            if ($closing !== null && $depth[$node['id']] <= $closing) {
                $lines[] = str_repeat('  ', $closing + 2) . $formText;
                $closing = null;
            }
            $line = str_repeat('  ', $depth[$node['id']] + 1) . "{$node['id']} <{$node['tag']}> {$node['role']}";
            if (isset($node['menu']['panel']) || isset($node['menu']['toggle'])) {
                $line .= isset($node['menu']['panel']) ? ' (menu panel)' : ' (menu toggle)';
            }
            if (isset($node['mirror'])) {
                $line .= " → shows {$node['mirror']}'s content";
            } else {
                $list = is_array($node['list'] ?? null) ? self::listPropOf($content['props'], $node['list']['id']) : null;
                if ($list !== null) {
                    $line .= ' × ' . count($node['list']['items']) . " → list “{$list['label']}” (Matrix {$list['handle']}, one entry per item)";
                }
                [$prop, $list] = self::propOf($content, $node['id']);
                if ($prop !== null) {
                    $line .= " → {$prop['kind']} field “{$prop['label']}” ({$prop['handle']})" . ($list === null ? '' : " in each “{$list['label']}” item");
                }
            }
            $lines[] = $line;
            if ($form !== null && $node['id'] === $form['in']) {
                if ($form['place'] === 'start') {
                    $lines[] = str_repeat('  ', $depth[$node['id']] + 2) . $formText;
                } else {
                    $closing = $depth[$node['id']];
                }
            }
        }
        if ($closing !== null) {
            $lines[] = str_repeat('  ', $closing + 2) . $formText;
        }

        return $lines;
    }

    // Pre:  $content is a figma-content@1 document; $list, when given, the list prop to search in
    // Post: returns [the prop of node $node, the innermost list prop holding it or null], or [null, null]
    //       when the node has no prop
    private static function propOf(array $content, string $node, ?array $list = null): array
    {
        foreach ($list === null ? $content['props'] : $list['items'] as $prop) {
            if ($prop['kind'] !== 'list' && $prop['node'] === $node) {
                return [$prop, $list];
            }
            if ($prop['kind'] === 'list') {
                $found = self::propOf($content, $node, $prop);
                if ($found[0] !== null) {
                    return $found;
                }
            }
        }

        return [null, null];
    }

    // Pre:  $props are figma-content@1 props (or a list's items)
    // Post: returns the list prop $listId, at any depth, or null
    private static function listPropOf(array $props, string $listId): ?array
    {
        foreach ($props as $key => $prop) {
            if ($prop['kind'] === 'list') {
                if ((string) $key === $listId || ($prop['tabs']['list'] ?? null) === $listId) {
                    return $prop;
                }
                $found = self::listPropOf($prop['items'], $listId);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    // Pre:  none
    // Post: prints every site package imported from Figma (listReport()): its handle, Figma file and node and
    //       whether its workspace exists, and a warning line for each lock that cannot be read; returns OK,
    //       warnings or not
    public function actionList(): int
    {
        $report = self::listReport(dirname(PackageInstaller::dir('x')), static fn (string $handle): bool => is_dir(Workspace::forHandle($handle)->dir));
        foreach ($report['warnings'] as $warning) {
            $this->stderr("Warning: {$warning}\n", Console::FG_YELLOW);
        }
        foreach ($report['lines'] as $line) {
            $this->stdout("{$line}\n");
        }

        return ExitCode::OK;
    }

    // Pre:  $root is the site's components directory; $hasWorkspace says whether a handle's import workspace
    //       exists
    // Post: returns {lines, warnings} for figma/list, read through ImportCatalog: one line per imported
    //       package, by Figma file (the catalogue's order) then handle, '<handle>: <file name> node <node id>
    //       (“<root name>”), workspace|no workspace', or the line saying none is when there is none; a package
    //       without a lock is a site component of its own and is left out, and each lock that cannot be read
    //       is a warning naming the package and why
    public static function listReport(string $root, \Closure $hasWorkspace): array
    {
        $catalog = ImportCatalog::onDisk($root);
        $lines = [];
        foreach ($catalog->imports() as $import) {
            foreach ($import['components'] as $component) {
                $rootName = $catalog->sourceOf($component['handle'])['rootName'] ?? '';
                $workspace = $hasWorkspace($component['handle']) ? 'workspace' : 'no workspace';
                $lines[] = "{$component['handle']}: {$import['name']} node {$component['nodeId']} (“{$rootName}”), {$workspace}";
            }
        }

        return [
            'lines' => $lines === [] ? ["No component imported from Figma yet ({$root})."] : $lines,
            'warnings' => $catalog->warnings(),
        ];
    }

    // Pre:  the workspace of $handle holds a plan (figma/plan); the line's tables exist (craft up)
    // Post: the line holds the automatic problems of the plan's Figma node (Line::check(), ASSEMBLY-LINE §2): the
    //       warnings and errors of the plan's three documents and, when the workspace holds verify/fidelity.json, the
    //       report's node boxes and range problems, each kept, resolved or added; prints the counts, the station, the
    //       verify report's state and every open or sent problem (checkReport()); returns OK, DATAERR when a plan
    //       document or the verify report cannot be read, or UNAVAILABLE when the line cannot be written
    public function actionCheck(string $handle): int
    {
        $workspace = $this->workspaceOf($handle);
        $source = $this->importCatalog()->sourceOf($handle);
        $lockNodes = $source === null ? [] : self::lockNodes($handle);
        try {
            $structure = Artifact::read($workspace->path(Workspace::STRUCTURE), Interpreter::SCHEMA);
            [$ref] = Subject::forCheck($handle, $structure, $source, $lockNodes);
            $read = Ingest::fromWorkspace($workspace, $handle, $ref->imported ? $lockNodes : []);
        } catch (\InvalidArgumentException|\JsonException $e) {
            $t = self::translator();
            $this->stderr($e->getMessage() . "\n  " . $t('A check reads the plan (php craft fields-library/figma/plan {handle}) and the verify report, when there is one (vendor/bin/figma-verify {handle}).', ['handle' => $handle]) . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        try {
            $result = Line::craft()->check($ref, $read['drafts'], $read['sources'], null);
        } catch (\RuntimeException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::UNAVAILABLE;
        }
        $edits = LineApi::brandEditsOf(Brand::service()->current(), $ref->fileKey) ?? [];
        foreach (self::checkReport($handle, $result, $read, self::translator(), $edits) as $line) {
            $this->stdout("{$line}\n");
        }

        return ExitCode::OK;
    }

    // Pre:  $result is Line::check()'s; $read says whether the check read a verify report (fidelity) and whether it
    //       was older than the plan (stale); $t translates a message of the plugin's category with its params; $edits
    //       are the Brand's edits of the import's Figma file (LineApi::brandEditsOf())
    // Post: returns the lines figma/check prints: the counts, the station, the verify report's state, the Brand's
    //       edits as notes (each token, its Figma value then the Brand's, a dash where the Brand has none), each open
    //       or sent problem (problemLine()) and the next command
    public static function checkReport(string $handle, array $result, array $read, \Closure $t, array $edits = []): array
    {
        $open = array_values(array_filter($result['problems'], Problem::unresolved(...)));
        $lines = [
            $t('{handle}: {open} problem(s) to fix; this check added {added}, found {kept} again, reopened {reopened} and resolved {resolved}.', ['handle' => $handle, 'open' => count($open), 'added' => $result['added'], 'kept' => $result['kept'], 'reopened' => $result['reopened'], 'resolved' => $result['resolved']]),
            '  ' . $t('station: {station}', ['station' => $t(Station::LABELS[$result['station']])]),
            match (true) {
                !$read['fidelity'] => '  ' . $t('verify report: none, so the render was not checked: run vendor/bin/figma-verify {handle}, then check again.', ['handle' => $handle]),
                $read['stale'] => '  ' . $t('verify report: older than the plan, so it may not be of this plan: run vendor/bin/figma-verify {handle}, then check again.', ['handle' => $handle]),
                default => '  ' . $t('verify report: read.'),
            },
        ];
        if ($edits !== []) {
            $lines[] = '  ' . $t('Brand edits (notes, no problems: the check measures the Figma file\'s values; the site draws {count} token(s) otherwise):', ['count' => count($edits)]);
            $show = static fn (mixed $value): string => $value === null ? '—' : (is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            foreach ($edits as $edit) {
                $lines[] = '    ' . $t('{key}  Figma {figma} → Brand {brand}', ['key' => $edit['key'], 'figma' => $show($edit['figma']), 'brand' => $show($edit['brand'])]);
            }
        }
        foreach ($open as $problem) {
            $lines[] = self::problemLine($problem, $t);
        }
        $lines[] = '  ' . $t('next: php craft fields-library/figma/review {handle} --report, the problems for Claude Code; a person then gives the verdict (--ok, --changes).', ['handle' => $handle]);

        return $lines;
    }

    // Pre:  the line's tables exist (craft up)
    // Post: prints the board of the line by Figma file (statusReport()): every imported component and every item the
    //       line holds that no package names, by station, of every file or of $fileKey only; returns OK
    public function actionStatus(?string $fileKey = null): int
    {
        $catalog = $this->importCatalog();
        $board = Line::craft()->board(ItemRef::allOf($catalog), $fileKey);
        $names = array_column($catalog->imports(), 'name', 'fileKey');
        foreach (self::statusReport($board, $names, $fileKey, self::translator()) as $line) {
            $this->stdout("{$line}\n");
        }

        return ExitCode::OK;
    }

    // Pre:  $board is Line::board()'s; $names maps a Figma file key to its name; $fileKey the file asked for, or null
    // Post: returns the lines figma/status prints: per file (by name, a file of items only after the imported ones),
    //       its name and key and the count of each station in line order, then each station with items and its items
    //       (an imported one by handle, with its set's name, node and unresolved problems; one not imported with the
    //       command that imports it); a line saying the board is empty when it is
    public static function statusReport(array $board, array $names, ?string $fileKey, \Closure $t): array
    {
        $files = [];
        foreach ($board as $row) {
            $files[$row['ref']->fileKey][] = $row;
        }
        if ($files === []) {
            return [$fileKey === null
                ? $t('The line is empty: no component is imported from Figma, and no item was checked or reviewed.')
                : $t('The line has nothing of the Figma file {fileKey}.', ['fileKey' => $fileKey])];
        }
        uksort($files, static fn (string $a, string $b): int => [!isset($names[$a]), strtolower($names[$a] ?? $a), $a] <=> [!isset($names[$b]), strtolower($names[$b] ?? $b), $b]);
        $lines = [];
        foreach ($files as $key => $rows) {
            $counts = array_count_values(array_column($rows, 'station'));
            $lines[] = $t('{name} ({fileKey})', ['name' => $names[$key] ?? $t('Figma file'), 'fileKey' => $key]);
            $lines[] = '  ' . implode(' · ', array_map(static fn (string $station): string => $t('{station} {count}', ['station' => $t(Station::LABELS[$station]), 'count' => $counts[$station] ?? 0]), Station::all()));
            foreach (Station::all() as $station) {
                $at = array_values(array_filter($rows, static fn (array $row): bool => $row['station'] === $station));
                if ($at === []) {
                    continue;
                }
                usort($at, static fn (array $a, array $b): int => [$a['ref']->handle === null, $a['ref']->handle ?? $a['ref']->name ?? '', $a['ref']->nodeId] <=> [$b['ref']->handle === null, $b['ref']->handle ?? $b['ref']->name ?? '', $b['ref']->nodeId]);
                $lines[] = '  ' . $t('{station}:', ['station' => $t(Station::LABELS[$station])]);
                foreach ($at as $row) {
                    $ref = $row['ref'];
                    $name = $ref->name ?? $row['item']['name'] ?? $ref->nodeId;
                    $lines[] = $ref->imported
                        ? '    ' . $t('{handle}  “{name}”, node {nodeId}, {open} problem(s) to fix', ['handle' => $ref->handle, 'name' => $name, 'nodeId' => $ref->nodeId, 'open' => $row['unresolved']])
                        : '    ' . $t('“{name}”, node {nodeId}, not imported, {open} problem(s) to fix: php craft fields-library/figma/pull {fileKey}/{nodeId} --handle=<handle>', ['name' => $name, 'nodeId' => $ref->nodeId, 'fileKey' => $ref->fileKey, 'open' => $row['unresolved']]);
                }
            }
        }

        return $lines;
    }

    // Pre:  $handle is an imported component, or a workspace with a plan; at most one action option is given; the
    //       line's tables exist (craft up)
    // Post: with no action, prints the item (reviewReport()). Otherwise runs the one action on the item and prints its
    //       outcome and the station: --ok or --changes (with --note) gives the verdict on the current import;
    //       --problem="…" --target=figma|preset|importer [--node=<importer node>] adds a problem; --resolve=<id> and
    //       --dismiss=<id> close one; --move=<id> --target=… moves one; --report or --send=report prints the report
    //       Markdown (the report channel); --send=figma [--resend] posts the open problems whose target is Figma as a
    //       comment pinned on the set (sendFigma()), the sent ones again with --resend. Returns OK, USAGE for several
    //       actions, a missing --target, a --send that names no channel or a --resend without --send=figma, DATAERR
    //       when the item is unknown or the line refuses (the refusal printed), UNAVAILABLE when the line cannot be
    //       written, FIGMA_TOKEN is not set for --send=figma, or Figma refuses the comment (a 403 naming the scope)
    public function actionReview(string $handle): int
    {
        $t = self::translator();
        $actions = array_keys(array_filter(['ok' => $this->ok, 'changes' => $this->changes, 'problem' => $this->problem !== null, 'resolve' => $this->resolve !== null, 'dismiss' => $this->dismiss !== null, 'move' => $this->move !== null, 'report' => $this->report, 'send' => $this->send !== null]));
        if (count($actions) > 1) {
            $this->stderr($t('Give one action at a time, not --{actions}.', ['actions' => implode(', --', $actions)]) . "\n", Console::FG_RED);

            return ExitCode::USAGE;
        }
        [$sendAction, $sendRefusal] = self::sendAction($this->send, $this->resend, $t);
        if ($sendRefusal !== null) {
            $this->stderr($sendRefusal . "\n", Console::FG_RED);

            return ExitCode::USAGE;
        }
        $action = ($actions[0] ?? null) === 'send' ? $sendAction : ($actions[0] ?? null);
        if (in_array($action, ['problem', 'move'], true) && $this->target === null) {
            $this->stderr($t('--{action} needs --target=figma|preset|importer.', ['action' => $action]) . "\n", Console::FG_RED);

            return ExitCode::USAGE;
        }
        foreach (['note' => ['ok', 'changes'], 'target' => ['problem', 'move'], 'node' => ['problem']] as $option => $with) {
            if ($this->{$option} !== null && !in_array($action, $with, true)) {
                $this->stderr($t('--{option} goes with --{with}.', ['option' => $option, 'with' => implode(' or --', $with)]) . "\n", Console::FG_RED);

                return ExitCode::USAGE;
            }
        }
        $source = $this->importCatalog()->sourceOf($handle);
        $structureFile = $this->workspaceOf($handle)->path(Workspace::STRUCTURE);
        try {
            $structure = is_file($structureFile) ? Artifact::read($structureFile, Interpreter::SCHEMA) : null;
            $subject = Subject::forReview($handle, $source, $structure, $source === null ? [] : self::lockNodes($handle));
        } catch (\InvalidArgumentException|\JsonException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        if ($subject === null) {
            $this->stderr($t('{handle} is neither an imported component nor a workspace with a plan: run php craft fields-library/figma/pull and figma/plan first.', ['handle' => $handle]) . "\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        [$ref, $places] = $subject;
        $line = Line::craft();
        $links = new Links($ref->fileKey, $ref->imported ? $ref->handle : null, static fn (string $path, array $params): string => UrlHelper::cpUrl($path, $params));
        try {
            if ($action === 'report') {
                $this->stdout((string) $line->deliver(new ReportChannel(), $ref, $links, null)->output);

                return ExitCode::OK;
            }
            if ($action === 'send') {
                $figma = Channels::craft()->get(FigmaCommentChannel::KEY);
                if (!$figma instanceof FigmaCommentChannel) {
                    $this->stderr($t('Sending to Figma needs FIGMA_TOKEN in the site .env: a Figma personal access token with the scopes file_comments:write and file_comments:read.') . "\n", Console::FG_RED);

                    return ExitCode::UNAVAILABLE;
                }
                $sent = self::sendFigma($line, $figma->for($this->resend, static fn (array $problem): ?string => $places->layerName($problem['cmsNode'])), $ref, $links, $handle, $t);
                foreach ($sent['lines'] as [$text, $failed]) {
                    $failed ? $this->stderr("{$text}\n", Console::FG_RED) : $this->stdout("{$text}\n");
                }

                return $sent['exit'];
            }
            if ($action === null) {
                $item = $line->item($ref);
                foreach (self::reviewReport($ref, $item, $item === null ? [] : $line->problems($item['id']), $item === null ? [] : $line->history($item['id']), $t) as $text) {
                    $this->stdout("{$text}\n");
                }

                return ExitCode::OK;
            }
            if ($action === 'problem' && $this->node !== null && !$places->has($this->node)) {
                $this->stderr($t('{handle} has no node “{node}”: give one of the plan\'s node ids (php craft fields-library/figma/plan {handle} lists them).', ['handle' => $handle, 'node' => $this->node]) . "\n", Console::FG_RED);

                return ExitCode::DATAERR;
            }
            $id = (int) ($this->resolve ?? $this->dismiss ?? $this->move ?? 0);
            $outcome = match ($action) { // @phpstan-ignore match.unhandled (report, send and no action returned above)
                'ok' => $line->verdict($ref, Station::VERDICT_OK, $this->note, null),
                'changes' => $line->verdict($ref, Station::VERDICT_REVIEW, $this->note, null),
                'problem' => $line->addProblem($ref, $this->problem, $this->target, $this->node, $places->figmaId($this->node, null), $ref->imported ? $places->presetUid($this->node, null) : null, null, null),
                'resolve' => $line->closeProblem($ref, $id, Problem::STATUS_RESOLVED, null),
                'dismiss' => $line->closeProblem($ref, $id, Problem::STATUS_DISMISSED, null),
                'move' => $line->moveProblem($ref, $id, $this->target, null),
            };
            $item = $line->item($ref);
            $station = Line::station($ref, $item, $item === null ? [] : $line->problems($item['id']));
        } catch (\RuntimeException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::UNAVAILABLE;
        }
        foreach (self::outcomeReport($handle, $action, $outcome, $station, $t) as [$text, $failed]) {
            $failed ? $this->stderr("{$text}\n", Console::FG_RED) : $this->stdout("{$text}\n");
        }
        // An Ok links the set to the item's review page in Figma, as the CP's does; a refusal leaves the verdict.
        $link = $action === 'ok' && $outcome->ok ? DevResourceLink::craft() : null;
        $reason = $link?->link($ref->fileKey, $ref->nodeId, $links->review($ref->nodeId));
        if ($link !== null) {
            $reason === null
                ? $this->stdout('  ' . $t('figma: the set links to its review page (a Dev resource).') . "\n")
                : $this->stderr('  ' . $t('figma: the set does not link to its review page: {reason}', ['reason' => $reason]) . "\n", Console::FG_YELLOW);
        }

        return $outcome->ok ? ExitCode::OK : ExitCode::DATAERR;
    }

    // Pre:  $send is --send's value, null without it; $resend is --resend's; $t translates a message of the plugin's
    //       category with its params
    // Post: returns [action, refusal]: the action --send stands for, 'send' for --send=figma and 'report' for
    //       --send=report (the --report action), null without --send; and the refusal of a --send that names neither
    //       channel or of a --resend without --send=figma, else null
    public static function sendAction(?string $send, bool $resend, \Closure $t): array
    {
        if ($send !== null && !in_array($send, [FigmaCommentChannel::KEY, ReportChannel::KEY], true)) {
            return [null, $t('--send takes figma or report, not “{send}”.', ['send' => $send])];
        }
        if ($resend && $send !== FigmaCommentChannel::KEY) {
            return [null, $t('--{option} goes with --{with}.', ['option' => 'resend', 'with' => 'send=figma'])];
        }

        return [match ($send) {
            FigmaCommentChannel::KEY => 'send',
            ReportChannel::KEY => 'report',
            default => null,
        }, null];
    }

    // Pre:  $channel is the Figma channel (FigmaCommentChannel); $links address $ref's Figma file and CP pages; $t
    //       translates a message of the plugin's category with its params
    // Post: delivers $ref's problems through $channel (Line::deliver()) and returns {lines: [[text, failed]], exit}:
    //       - posted: the comment's id, the set and the count of the problems it holds (now sent), the set's Figma
    //         link, the item's review page, the problems that did not fit and stay for a next post, the station; OK;
    //       - nothing to post (no open problem's target is Figma): says so, and how many a resend posts again; OK;
    //       - Figma refuses the comment or the request fails: its message (a 403 names the scope and the token's 90
    //         days); UNAVAILABLE, nothing recorded
    public static function sendFigma(Line $line, Channel $channel, ItemRef $ref, Links $links, string $handle, \Closure $t): array
    {
        try {
            $delivery = $line->deliver($channel, $ref, $links, null);
        } catch (\RuntimeException $e) {
            return ['lines' => [[$e->getMessage(), true]], 'exit' => ExitCode::UNAVAILABLE];
        }
        $item = $line->item($ref);
        $problems = $item === null ? [] : $line->problems($item['id']);
        $station = ['  ' . $t('station: {station}', ['station' => $t(Station::LABELS[Line::station($ref, $item, $problems)])]), false];
        if ($delivery->refs === []) {
            $sent = count(array_filter($problems, static fn (array $p): bool => $p['target'] === Problem::TARGET_FIGMA && $p['status'] === Problem::STATUS_SENT));
            $lines = [[$t('{handle}: nothing to send to Figma: no open problem\'s target is Figma.', ['handle' => $handle]), false]];
            if ($sent > 0) {
                $lines[] = ['  ' . $t('{count} problem(s) were sent already: --resend posts them again in a new comment.', ['count' => $sent]), false];
            }

            return ['lines' => [...$lines, $station], 'exit' => ExitCode::OK];
        }
        $left = count(array_filter($problems, static fn (array $p): bool => $channel->takes($p) && !isset($delivery->refs[$p['id']])));
        $lines = [
            [$t('{handle}: Figma comment {comment} posted on “{name}” with {count} problem(s), now sent.', ['handle' => $handle, 'comment' => (string) array_values($delivery->refs)[0], 'name' => $ref->name ?? $item['name'] ?? $ref->nodeId, 'count' => count($delivery->refs)]), false],
            ['  ' . $t('in Figma: {url}', ['url' => $links->figmaNode($ref->nodeId)]), false],
            ['  ' . $t('review: {url}', ['url' => $links->review($ref->nodeId)]), false],
        ];
        if ($left > 0) {
            $lines[] = ['  ' . $t('{count} problem(s) did not fit in the comment and stay open: send again to post them.', ['count' => $left]), false];
        }

        return ['lines' => [...$lines, $station], 'exit' => ExitCode::OK];
    }

    // Pre:  $outcome is the outcome of figma/review's $action (ok, changes, problem, resolve, dismiss, move) on
    //       $handle's item, whose station is now $station
    // Post: returns the lines to print, [text, failed]: what was done and the station, or each refusal (and, for Ok
    //       refused, every problem still to fix)
    public static function outcomeReport(string $handle, string $action, Outcome $outcome, string $station, \Closure $t): array
    {
        if (!$outcome->ok) {
            $lines = array_map(static fn (array $error): array => ["{$error['path']}: {$error['message']}", true], $outcome->errors);
            foreach ($outcome->data['problems'] ?? [] as $problem) {
                $lines[] = [self::problemLine($problem, $t), true];
            }

            return $lines;
        }
        $data = $outcome->data;
        $done = match ($action) {
            'ok', 'changes' => $t('{handle}: {verdict} on the import {hash}.', ['handle' => $handle, 'verdict' => $action === 'ok' ? $t('Ok') : $t('Needs changes'), 'hash' => $data['verdictHash'] ?? $t('of unknown fingerprint')]),
            'problem' => $t('{handle}: problem #{id} added, target {target}.', ['handle' => $handle, 'id' => $data['id'], 'target' => $data['target']]),
            'move' => $t('{handle}: problem #{id} moved to target {target}.', ['handle' => $handle, 'id' => $data['id'], 'target' => $data['target']]),
            default => $t('{handle}: problem #{id} is {status}.', ['handle' => $handle, 'id' => $data['id'], 'status' => $data['status']]),
        };

        return [[$done, false], ['  ' . $t('station: {station}', ['station' => $t(Station::LABELS[$station])]), false]];
    }

    // Pre:  $item is $ref's item payload or null, with its problems and history
    // Post: returns the lines figma/review prints without an action: the item, its station, its verdict, the count of
    //       its problems by status and each open or sent one, its history, and the commands that act on it
    public static function reviewReport(ItemRef $ref, ?array $item, array $problems, array $history, \Closure $t): array
    {
        $handle = $ref->handle ?? '<handle>';
        $lines = [
            $t('{handle} (“{name}”): Figma {fileKey}/{nodeId}, {imported}', ['handle' => $handle, 'name' => $ref->name ?? $item['name'] ?? $ref->nodeId, 'fileKey' => $ref->fileKey, 'nodeId' => $ref->nodeId, 'imported' => $ref->imported ? $t('imported') : $t('not imported')]),
            '  ' . $t('station: {station}', ['station' => $t(Station::LABELS[Line::station($ref, $item, $problems)])]),
        ];
        $verdict = $item['verdict'] ?? null;
        if ($verdict === null) {
            $lines[] = '  ' . $t('verdict: none');
        } else {
            $current = ($item['verdictHash'] ?? null) === ($ref->buildHash ?? $ref->importHash);
            $lines[] = '  ' . $t('verdict: {verdict} on the import {hash} ({when}){current}{note}', [
                'verdict' => $verdict === Station::VERDICT_OK ? $t('Ok') : $t('Needs changes'),
                'hash' => $item['verdictHash'] ?? $t('of unknown fingerprint'),
                'when' => $item['verdictAt'] ?? '',
                'current' => $current ? '' : $t(', an earlier import'),
                'note' => ($item['note'] ?? null) === null ? '' : ': ' . Naming::oneLine($item['note']),
            ]);
        }
        $counts = array_count_values(array_column($problems, 'status'));
        $lines[] = '  ' . $t('problems: {open} open, {sent} sent, {resolved} resolved, {dismissed} dismissed', ['open' => $counts['open'] ?? 0, 'sent' => $counts['sent'] ?? 0, 'resolved' => $counts['resolved'] ?? 0, 'dismissed' => $counts['dismissed'] ?? 0]);
        foreach (array_filter($problems, Problem::unresolved(...)) as $problem) {
            $lines[] = self::problemLine($problem, $t);
        }
        if ($history !== []) {
            $lines[] = '  ' . $t('history:');
            foreach ($history as $event) {
                $lines[] = '    ' . ($event['dateCreated'] ?? '') . ' ' . $event['type'] . ' ' . json_encode($event['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ($event['userName'] === null ? '' : " ({$event['userName']})");
            }
        }
        $lines[] = '  ' . $t('act: --ok | --changes [--note=…] | --problem="…" --target=figma|preset|importer [--node=…] | --resolve=<id> | --dismiss=<id> | --move=<id> --target=… | --report | --send=figma [--resend]');

        return $lines;
    }

    // Pre:  $problem is a problem payload
    // Post: returns its line: id, status, target, code (or source), node and breakpoint, and its message's first line
    private static function problemLine(array $problem, \Closure $t): string
    {
        $where = Naming::oneLine(trim(($problem['cmsNode'] === null ? '' : "[{$problem['cmsNode']}]") . ' ' . ($problem['breakpoint'] ?? '')));

        return '    ' . $t('#{id} {status} → {target}  {code}{where}: {message}', [
            'id' => $problem['id'],
            'status' => $problem['status'],
            'target' => $problem['target'],
            'code' => $problem['code'] ?? $problem['source'],
            'where' => $where === '' ? '' : " {$where}",
            'message' => Naming::oneLine((preg_split('/\r\n|\r|\n/', $problem['message']) ?: [''])[0]),
        ]);
    }

    // Pre:  none
    // Post: returns the nodes of the package lock of $handle (importer node => breakpoint => Figma layer), [] without
    //       a readable lock
    private static function lockNodes(string $handle): array
    {
        try {
            $lock = Artifact::read(PackageInstaller::dir($handle) . '/' . ImportCatalog::LOCK, PackageBuilder::LOCK_SCHEMA);
        } catch (\InvalidArgumentException|\JsonException) {
            return [];
        }

        return is_array($lock['nodes'] ?? null) ? $lock['nodes'] : [];
    }

    // Pre:  the Components service is registered
    // Post: returns the site's import catalogue (Components::getImports())
    private function importCatalog(): ImportCatalog
    {
        return BaseFields::componentsService()->getImports();
    }

    // Pre:  none
    // Post: returns the translator the line's reports take: a message of the plugin's category with its params
    private static function translator(): \Closure
    {
        return static fn (string $message, array $params = []): string => Craft::t('fields-library', $message, $params);
    }

    // Pre:  FIGMA_TOKEN is set; $fileKey, when given, is a Figma file key (ImportCatalog::FILE_KEY_PATTERN)
    // Post: syncs $fileKey, or every file the site's imports come from (syncReport()): prints each file's sets with
    //       their Figma status and fingerprint and, for an imported one, its package and whether its import
    //       fingerprint differs, and hands each set to the line's recorder (recorder()); reads back the comments the
    //       line's Figma channel posted in the file, printing each one resolved there, and warns once when the token
    //       cannot read comments; returns OK, DATAERR for a key that is no file key, or UNAVAILABLE when Figma
    //       refused a file (the others are synced all the same)
    public function actionSync(?string $fileKey = null): int
    {
        if ($fileKey !== null && preg_match('/^' . ImportCatalog::FILE_KEY_PATTERN . '$/D', $fileKey) !== 1) {
            $this->stderr("'{$fileKey}' is not a Figma file key: pass the part of the file's URL after /design/.\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $catalog = ImportCatalog::onDisk(dirname(PackageInstaller::dir('x')));
        foreach ($catalog->warnings() as $warning) {
            $this->stderr("Warning: {$warning}\n", Console::FG_YELLOW);
        }
        try {
            $figma = RestFigmaSource::forSync();
        } catch (\RuntimeException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::UNAVAILABLE;
        }
        $report = self::syncReport(new FigmaSync($figma), $catalog, $fileKey === null ? array_column($catalog->imports(), 'fileKey') : [$fileKey], $this->recorder(), $figma, self::translator());
        foreach ($report['lines'] as $line) {
            $this->stdout("{$line}\n");
        }
        foreach ($report['warnings'] as $warning) {
            $this->stderr("Warning: {$warning}\n", Console::FG_YELLOW);
        }
        foreach ($report['errors'] as $error) {
            $this->stderr("{$error}\n", Console::FG_RED);
        }

        return $report['errors'] === [] ? ExitCode::OK : ExitCode::UNAVAILABLE;
    }

    // Pre:  $catalog is the site's imports; $fileKeys the Figma files to sync; $comments, when given, reads a file's
    //       comments; $t translates a message of the plugin's category with its params (by default it only fills them)
    // Post: returns {lines, errors, warnings}: each file of $fileKeys synced through $sync, the nodes of its imports
    //       among its sets, every set handed to $recorder and the file's syncLines(); then, when $comments is given and
    //       the recorder awaits comments of the file (problems sent to Figma), the file's comments, read once, handed
    //       to the recorder, with a line per comment resolved in Figma and a warning per awaited comment the file no
    //       longer has. A 403 on the comments is one warning, after which no file's comments are read; any other
    //       failure to read them is a warning for that file. A file Figma refuses records nothing and adds its message
    //       to errors; with no file, the line saying nothing is imported
    public static function syncReport(FigmaSync $sync, ImportCatalog $catalog, array $fileKeys, SyncRecorder $recorder, ?FigmaComments $comments = null, ?\Closure $t = null): array
    {
        if ($fileKeys === []) {
            return ['lines' => ['No component imported from Figma yet: pass a file key (php craft fields-library/figma/sync <fileKey>).'], 'errors' => [], 'warnings' => []];
        }
        $t ??= static fn (string $message, array $params = []): string => strtr($message, array_combine(array_map(static fn (string|int $key): string => '{' . $key . '}', array_keys($params)), array_map('strval', array_values($params))));
        $lines = [];
        $errors = [];
        $warnings = [];
        foreach ($fileKeys as $fileKey) {
            $imported = [];
            foreach ($catalog->import($fileKey)['components'] ?? [] as $component) {
                $imported[$component['nodeId']] ??= $catalog->sourceOf($component['handle'])['rootName'] ?? '';
            }
            try {
                $file = $sync->file($fileKey, $imported, $recorder->held($fileKey));
            } catch (\RuntimeException $e) {
                $errors[] = $e->getMessage();
                continue;
            }
            foreach ($file['sets'] as $set) {
                $recorder->record($fileKey, $set);
            }
            $lines = [...$lines, ...self::syncLines($file, $catalog)];
            if ($comments === null) {
                continue;
            }
            $back = CommentReadback::file($fileKey, $recorder, $comments);
            if ($back['error'] !== null) {
                if ($back['error']['forbidden']) {
                    $warnings[] = $t('The Figma comments are not read back, so a comment resolved in Figma resolves none of its problems: {message}', ['message' => $back['error']['message']]);
                    $comments = null;
                } else {
                    $warnings[] = $t('The Figma comments of the file {fileKey} were not read: {message}', ['fileKey' => $fileKey, 'message' => $back['error']['message']]);
                }
                continue;
            }
            foreach ($back['resolved'] as $resolution) {
                $lines[] = '  ' . $t('comment {commentId} resolved in Figma ({resolvedAt}): {count} problem(s) of “{name}”, node {nodeId}, resolved; pull and build it again to check the fixes.', [
                    'commentId' => $resolution['commentId'],
                    'resolvedAt' => $resolution['resolvedAt'],
                    'count' => count($resolution['problems']),
                    'name' => $resolution['name'],
                    'nodeId' => $resolution['nodeId'],
                ]);
            }
            foreach ($back['gone'] as $gone) {
                $warnings[] = $t('The Figma comment {commentId} of the file {fileKey}, where problems were sent, is no longer in Figma (its author deleted it): send them again with php craft fields-library/figma/review <handle> --send=figma --resend.', ['commentId' => $gone, 'fileKey' => $fileKey]);
            }
        }

        return ['lines' => $lines, 'errors' => $errors, 'warnings' => $warnings];
    }

    // Pre:  $file is FigmaSync::file()'s result; $catalog the site's imports
    // Post: returns the lines figma/sync prints for it: '<file name> (<key>), version <v> of <date>: <n> set(s)', then
    //       per set '  <name> · node <id> · Figma <status> · fingerprint <short>|none|not read · <packages>' (none:
    //       Figma's answer lacks the set; not read: no answer for it was read), where <packages> is
    //       'not imported' or, per package imported from the node, '<handle>, import fingerprint the same|differs|
    //       unknown (why)', and a line per warning, '    warning <code>: <message>' (a nested set's only when it is
    //       imported)
    public static function syncLines(array $file, ImportCatalog $catalog): array
    {
        $packages = [];
        foreach ($catalog->import($file['fileKey'])['components'] ?? [] as $component) {
            $packages[$component['nodeId']][] = $component['handle'];
        }
        $count = count($file['sets']);
        $lines = ["{$file['fileName']} ({$file['fileKey']}), version {$file['version']} of {$file['lastModified']}: {$count} " . ($count === 1 ? 'set' : 'sets')];
        foreach ($file['sets'] as $set) {
            $status = match ($set['figmaStatus']) {
                FileSets::NONE => 'not marked',
                FileSets::READY => 'Ready for dev',
                FileSets::COMPLETED => 'Completed',
                default => 'unknown',
            };
            $imports = array_map(static function (string $handle) use ($catalog, $set): string {
                $import = $catalog->sourceOf($handle)['fingerprint'] ?? null;
                $state = match (true) {
                    $set['figmaHash'] === null => 'not compared (no Figma fingerprint)',
                    $import === null => 'unknown (built before the line: build it again)',
                    default => match (SetFingerprint::differs($import, $set['figmaHash'])) {
                        false => 'the same',
                        true => 'differs',
                        null => 'unknown (taken under another trimming: pull and build it again)',
                    },
                };

                return "{$handle}, import fingerprint {$state}";
            }, $packages[$set['nodeId']] ?? []);
            $fingerprint = $set['figmaHash'] !== null ? SetFingerprint::short($set['figmaHash']) : (($set['read'] ?? true) ? 'none' : 'not read');
            $lines[] = "  {$set['name']} · node {$set['nodeId']} · Figma {$status} · fingerprint {$fingerprint} · " . ($imports === [] ? 'not imported' : implode('; ', $imports));
            foreach ($set['warnings'] as $warning) {
                // A set nested in a frame matters only when it is imported: the others are a file's parts and drafts.
                if ($warning['code'] === 'sync.set.nested' && $imports === []) {
                    continue;
                }
                $lines[] = "    warning {$warning['code']}: {$warning['message']}";
            }
        }

        return $lines;
    }

    // Pre:  FIGMA_TOKEN is set; $fileKey, when given, is a Figma file key; at most one of --url, --pause and --remove
    // Post: for $fileKey, or every file the site's imports come from, lists the import line's Figma webhooks with
    //       each one's last delivery; with --url=<base>, points them at the receiver under that public https base
    //       (creating the missing ones), with --pause pauses them, with --remove deletes them (webhooksReport());
    //       returns OK, DATAERR for a bad key, option or URL, or UNAVAILABLE when Figma refused a file
    public function actionWebhooks(?string $fileKey = null): int
    {
        if ($fileKey !== null && preg_match('/^' . ImportCatalog::FILE_KEY_PATTERN . '$/D', $fileKey) !== 1) {
            $this->stderr("'{$fileKey}' is not a Figma file key: pass the part of the file's URL after /design/.\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        if (count(array_filter([$this->url !== null, $this->pause, $this->remove])) > 1) {
            $this->stderr("--url, --pause and --remove are one at a time.\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        if ($this->url !== null && preg_match('#^https://[^/?\#\s]+#', $this->url) !== 1) {
            $this->stderr("--url takes the site's public https address, the tunnel's under ddev share (https://….trycloudflare.com).\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $catalog = ImportCatalog::onDisk(dirname(PackageInstaller::dir('x')));
        try {
            $webhooks = new Webhooks(new RestFigmaSource(), Webhooks::passcode(Craft::$app->getConfig()->getGeneral()->securityKey));
        } catch (\RuntimeException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::UNAVAILABLE;
        }
        $endpoint = $this->url === null ? null : self::webhookEndpoint($this->url);
        if ($endpoint !== null && !self::receiverAnswers($endpoint, Webhooks::passcode(Craft::$app->getConfig()->getGeneral()->securityKey))) {
            $this->stderr("Nothing pointed: this site's receiver does not answer at {$endpoint}. Check that the address reaches this site (under ddev share, that the tunnel is open).\n", Console::FG_RED);

            return ExitCode::UNAVAILABLE;
        }
        $report = self::webhooksReport($webhooks, $catalog, $fileKey === null ? array_column($catalog->imports(), 'fileKey') : [$fileKey], $endpoint, $this->pause, $this->remove);
        foreach ($report['lines'] as $line) {
            $this->stdout("{$line}\n");
        }
        foreach ($report['errors'] as $error) {
            $this->stderr("{$error}\n", Console::FG_RED);
        }

        return $report['errors'] === [] ? ExitCode::OK : ExitCode::UNAVAILABLE;
    }

    // Pre:  $endpoint is the receiver's URL under a public base; $passcode the site's
    // Post: returns whether this site's receiver answers there: a PING with $passcode answered 200 {ok: true}, tried
    //       for up to RECEIVER_TRIES × 2 seconds, since a tunnel routes a few seconds after its address is known and
    //       Figma sends its PING the moment it creates a webhook
    private static function receiverAnswers(string $endpoint, string $passcode): bool
    {
        $client = Craft::createGuzzleClient(['timeout' => 10, 'http_errors' => false]);
        for ($try = 1; $try <= self::RECEIVER_TRIES; $try++) {
            try {
                $response = $client->post($endpoint, ['json' => ['event_type' => 'PING', 'passcode' => $passcode]]);
                if ($response->getStatusCode() === 200 && json_decode((string) $response->getBody(), true) === ['ok' => true]) {
                    return true;
                }
            } catch (\Throwable) {
            }
            if ($try < self::RECEIVER_TRIES) {
                sleep(2);
            }
        }

        return false;
    }

    // Pre:  $base is an absolute https URL the site answers at (its own, or a tunnel's)
    // Post: returns the receiver's URL under $base: the path and query of the site's action URL for Webhooks::ROUTE
    public static function webhookEndpoint(string $base): string
    {
        $action = parse_url(UrlHelper::actionUrl(Webhooks::ROUTE));

        return rtrim($base, '/') . ($action['path'] ?? '') . (isset($action['query']) ? "?{$action['query']}" : '');
    }

    // Pre:  $fileKeys are Figma file keys; $endpoint, when given, is the receiver's URL; at most one of $endpoint,
    //       $pause and $remove
    // Post: returns {lines, errors}: per file of $fileKeys, a line naming it, then what Webhooks did there: pointed at
    //       $endpoint (point(): each event created or pointed, and where it posted before), paused, removed, or by
    //       default listed (report(): each event's status, endpoint and last delivery, and the file's other webhooks).
    //       A file Figma refuses adds its message to errors; with no file, the line saying nothing is imported
    public static function webhooksReport(Webhooks $webhooks, ImportCatalog $catalog, array $fileKeys, ?string $endpoint, bool $pause, bool $remove): array
    {
        if ($fileKeys === []) {
            return ['lines' => ['No component imported from Figma yet: pass a file key (php craft fields-library/figma/webhooks <fileKey>).'], 'errors' => []];
        }
        $lines = [];
        $errors = [];
        foreach ($fileKeys as $fileKey) {
            $name = $catalog->import($fileKey)['name'] ?? null;
            $lines[] = $name === null ? $fileKey : "{$name} ({$fileKey})";
            try {
                if ($endpoint !== null) {
                    foreach ($webhooks->point($fileKey, $endpoint) as $done) {
                        $lines[] = "  {$done['event']} {$done['action']} → {$endpoint}" . ($done['was'] === null ? '' : " (it posted to {$done['was']})");
                    }
                } elseif ($pause) {
                    $paused = $webhooks->pause($fileKey);
                    $lines = [...$lines, ...($paused === [] ? ['  nothing to pause'] : array_map(static fn (array $webhook): string => "  {$webhook['event']} paused", $paused))];
                } elseif ($remove) {
                    $removed = $webhooks->remove($fileKey);
                    $lines = [...$lines, ...($removed === [] ? ['  no webhook of the import line'] : array_map(static fn (array $webhook): string => "  {$webhook['event']} removed", $removed))];
                } else {
                    $report = $webhooks->report($fileKey);
                    if ($report['ours'] === []) {
                        $lines[] = "  no webhook of the import line (--url=<the site's public https address> creates them)";
                    }
                    foreach ($report['ours'] as $webhook) {
                        $last = $webhook['last'];
                        $delivery = match (true) {
                            $last === null => 'nothing sent in the last week',
                            $last['status'] === null => "last {$last['event']} {$last['sentAt']} not answered" . ($last['error'] === null ? '' : ": {$last['error']}"),
                            default => "last {$last['event']} {$last['sentAt']} answered {$last['status']}",
                        };
                        $lines[] = "  {$webhook['event']} · {$webhook['status']} · {$webhook['endpoint']} · {$delivery}";
                    }
                    if ($report['others'] > 0) {
                        $lines[] = "  and {$report['others']} other " . ($report['others'] === 1 ? 'webhook' : 'webhooks') . ' of the file';
                    }
                }
            } catch (\RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }

        return ['lines' => $lines, 'errors' => $errors];
    }

    // Pre:  none
    // Post: returns the line's recorder (LineSyncRecorder over the site's imports) when the line's tables exist,
    //       else a recorder that keeps nothing and a warning that `craft up` creates them
    private function recorder(): SyncRecorder
    {
        if (!Line::available()) {
            $this->stderr("Warning: the line's tables are missing (php craft up creates them): nothing of this sync is recorded.\n", Console::FG_YELLOW);

            return new NullSyncRecorder();
        }

        return new LineSyncRecorder(Line::craft(), ImportCatalog::onDisk(dirname(PackageInstaller::dir('x'))));
    }


    // Pre:  Project Config is writable; the package $handle exists
    // Post: after confirmation its presets, sample images and content model are removed (PackageInstaller::remove(),
    //       which checks first and logs each step), its set's review taken off the import line (Line::forgetItem()) and its
    //       Dev resource unlinked unless another import of the same set keeps them (ImportCatalog::sharing()), then
    //       its package folder and its import migrations; returns OK,
    //       DATAERR when it is missing, or UNSPECIFIED_ERROR when a preset is in use or a step fails, the package and
    //       its migrations then kept so the command can run again
    public function actionRemove(string $handle): int
    {
        $dir = PackageInstaller::dir($handle);
        if (!is_file("{$dir}/figma.lock.json")) {
            $this->stderr("No imported component '{$handle}' in {$dir}.\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        if (!$this->confirm("Remove the imported component '{$handle}': its presets, sample images, content model, package and migrations?")) {
            return ExitCode::OK;
        }
        $removed = ImportRemoval::craft()->remove(
            $handle,
            fn (string $line) => $this->stdout("  {$line}\n"),
            fn (string $line) => $this->stderr("  {$line}\n", Console::FG_YELLOW),
        );

        return $removed ? ExitCode::OK : ExitCode::UNSPECIFIED_ERROR;
    }

    // Pre:  $n is a count, $noun singular
    // Post: returns «1 item», «2 items»
    private static function count(int $n, string $noun): string
    {
        return "{$n} {$noun}" . ($n === 1 ? '' : 's');
    }

    // Pre:  the plugin is installed
    // Post: after confirmation (not with --dry-run), Figma file $fileKey is off the import line (LineApi::forget()): its
    //       items with their problems and history, so the CP's Imports pages stop listing it, each count printed and
    //       logged; with --dry-run only what would go. Returns OK, or
    //       DATAERR, nothing changed, for a key that is no file key, a file a component is still imported from, or one the
    //       line holds nothing of; UNAVAILABLE without the line's tables
    public function actionForget(string $fileKey): int
    {
        $api = LineApi::craft();
        if (!$this->dryRun) {
            $plan = $api->forget($fileKey, true, true);
            if ($plan->ok && !$this->confirm("Take the Figma file {$fileKey} off the import line: " . self::count($plan->data['items'], 'item') . ', with their problems and history?')) {
                return ExitCode::OK;
            }
        }
        $outcome = $api->forget($fileKey, true, $this->dryRun);
        if (!$outcome->ok) {
            foreach ($outcome->errors as $error) {
                $this->stderr("{$error['message']}\n", Console::FG_RED);
            }

            return array_column($outcome->errors, 'code') === [LineApi::E_UNAVAILABLE] ? ExitCode::UNAVAILABLE : ExitCode::DATAERR;
        }
        $data = $outcome->data;
        $verb = $this->dryRun ? 'would take' : 'took';
        $this->stdout("The Figma file {$fileKey}: {$verb} " . self::count($data['items'], 'item') . ', ' . self::count($data['problems'], 'problem') . ' and ' . self::count($data['events'], 'event') . " off the line.\n");
        if (!$this->dryRun) {
            Craft::info("The Figma file {$fileKey} was taken off the import line from the console: " . json_encode($data), __METHOD__);
            $this->stdout("  its Figma webhooks, if any: php craft fields-library/figma/webhooks {$fileKey} --remove\n");
        }

        return ExitCode::OK;
    }

    // Pre:  $source is ImportCatalog::sourceOf($handle); $warnings are the catalogue's lock warnings
    // Post: returns why figma/detach refuses import $handle when its lock gives no Figma file to record (unreadable, or
    //       its manifest does not load, so the catalogue skipped it): detach deletes the lock, which would lose where
    //       the component came from; null when $source names it
    public static function detachRefusal(string $handle, ?array $source, array $warnings): ?string
    {
        if ($source !== null) {
            return null;
        }
        $why = array_values(array_filter($warnings, static fn (string $w): bool => str_contains($w, "'{$handle}'")));

        return "The lock of '{$handle}' gives no Figma file to record, so detaching it would lose where it came from: " . ($why === [] ? 'its manifest does not load.' : implode(' ', $why)) . ' Fix it first.';
    }

    // Pre:  the plugin is installed
    // Post: after confirmation the import $handle is the site's own component (P2-CONTRACTS §1.6): the set's link to
    //       its review page leaves Figma, its manifest's and templates' headers say where it came from (Detach), and its
    //       figma.lock.json and overrides.json are deleted, so the importer no longer rebuilds it (Rebuild::ownProblem());
    //       its Craft objects, presets and migration stay. Returns OK, or DATAERR, changing nothing, when it is no
    //       import or its Brand is not active (its presets would no longer validate against the active Brand)
    public function actionDetach(string $handle): int
    {
        $dir = PackageInstaller::dir($handle);
        if (!is_file("{$dir}/" . ImportCatalog::LOCK)) {
            $this->stderr("No imported component '{$handle}' in {$dir}.\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $catalog = $this->importCatalog();
        $source = $catalog->sourceOf($handle);
        $refusal = self::detachRefusal($handle, $source, $catalog->warnings());
        if ($refusal !== null || $source === null) {
            $this->stderr("{$refusal}\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        $waiting = $catalog->brandInactive($handle, Brand::service()->sourceFileKey());
        if ($waiting !== null) {
            $this->stderr("{$waiting} Load that design system's Brand (php craft fields-library/brand/load) and detach it then: its presets use that Brand's tokens.\n", Console::FG_RED);

            return ExitCode::DATAERR;
        }
        if (!$this->confirm("Detach '{$handle}' from its import: the importer stops rebuilding it, and its files become the site's to edit?")) {
            return ExitCode::OK;
        }
        // The set's link to the review page would lead nowhere once the component is no import.
        $reason = DevResourceLink::craft()?->unlink($source['fileKey'], $source['nodeId']);
        if ($reason !== null) {
            $this->stderr("  the set's link to its review page is left in Figma: {$reason}\n", Console::FG_YELLOW);
        }
        foreach (Detach::apply($dir, $handle, $source, date('Y-m-d')) as $file) {
            $this->stdout("  deleted {$file}\n");
        }
        $this->stdout('  recorded ' . ImportCatalog::ORIGIN . ": the Figma file it came from, so the CP lists it under Imported, detached\n");
        $this->stdout("Detached {$handle}: a component of the site's own now. Its migration stays; after a change to its content model, write the next with `php craft fields-library/components/migration {$handle}`. The import line keeps the set's review and its history.\n", Console::FG_GREEN);

        return ExitCode::OK;
    }

    // Pre:  none
    // Post: returns why $handle cannot name an imported component (not kebab-case, or a plugin component's
    //       handle), or null
    private function handleProblem(string $handle): ?string
    {
        return Rebuild::handleProblem($handle, is_dir(BaseFields::componentsService()->pluginComponentsDir() . '/' . $handle));
    }

    // Pre:  none
    // Post: returns the workspace of $handle: --workspace when given, else storage/fields-library/figma/<handle>
    private function workspaceOf(string $handle): Workspace
    {
        return $this->workspace !== null ? new Workspace(rtrim($this->workspace, '/')) : Workspace::forHandle($handle);
    }

    // Pre:  none
    // Post: returns the vocabulary of this site: the current registry and the current Brand's variables
    private function vocabulary(): Vocabulary
    {
        $components = BaseFields::componentsService();
        $model = $this->brandModel();

        return new Vocabulary($this->brand === null ? $components->getRegistry() : $components->registryFor($model), BrandCss::vars($model));
    }

    // Pre:  none
    // Post: returns the Brand model this command works with: --brand's file (BrandFile::read()), else the site's
    //       Brand; throws \InvalidArgumentException naming the file when it cannot be read as a Brand file
    private function brandModel(): array
    {
        if ($this->brand === null) {
            return Brand::service()->current();
        }
        $path = $this->rootPath($this->brand);
        $json = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        $read = BrandFile::read($json);
        if ($read['model'] === null) {
            throw new \InvalidArgumentException("--brand {$this->brand} is no Brand file: " . implode(' ', array_column($read['errors'], 'message')));
        }

        return $read['model'];
    }

    // Pre:  $issues are module issues
    // Post: prints issueLines()'s lines, an error in red and a warning in yellow
    private function printIssues(array $issues, bool $infos = false): void
    {
        foreach (self::issueLines($issues, $infos) as [$line, $severity]) {
            $this->stdout("{$line}\n", ...match ($severity) {
                'error' => [Console::FG_RED],
                'warning' => [Console::FG_YELLOW],
                default => [],
            });
        }
    }

    // Pre:  $issues are module issues
    // Post: returns [line, severity|null] per line to print: a count per severity, then every warning and error, and
    //       with $infos every info too, in their order (a style set keeps its infos in no plan a reader can open)
    public static function issueLines(array $issues, bool $infos = false): array
    {
        $counts = array_count_values(array_column($issues, 'severity'));
        ksort($counts);
        $lines = [['  issues: ' . ($counts === [] ? 'none' : json_encode($counts)), null]];
        foreach ($issues as $issue) {
            if ($infos || $issue['severity'] !== 'info') {
                $lines[] = ["    {$issue['severity']} {$issue['code']}" . ($issue['node'] === null ? '' : " [{$issue['node']}]") . " {$issue['message']}", $issue['severity']];
            }
        }

        return $lines;
    }
}
