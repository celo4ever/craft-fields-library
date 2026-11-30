<?php

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use celo4ever\fieldslibrary\console\controllers\FigmaController;
use celo4ever\fieldslibrary\figma\extract\RestFigmaSource;
use celo4ever\fieldslibrary\line\ItemRef;
use celo4ever\fieldslibrary\line\Line;
use celo4ever\fieldslibrary\line\Subject;
use celo4ever\fieldslibrary\line\channels\FigmaCommentChannel;
use celo4ever\fieldslibrary\line\channels\Links;
use celo4ever\fieldslibrary\presets\Outcome;
use celo4ever\fieldslibrary\presets\ValidationOutcome;
use celo4ever\fieldslibrary\tests\Line\Support\MemoryTables;
use celo4ever\fieldslibrary\tests\Render\Support\Translations;

require_once __DIR__ . '/support.php';

// The import line's commands (docs/figma/ASSEMBLY-LINE.md §6), whose controller only reads, writes and prints: which
// item a handle names (line\Subject), and what figma/check, figma/status and figma/review print, through the
// plugin's catalogue (every message must be in it: Translations refuses one it lacks); and the actions' options.

// Pre:  none
// Post: returns the translator the reports take, over the plugin's source-language catalogue
function fl_cm_t(): Closure
{
    return static fn (string $message, array $params = []): string => Translations::translate($message, 'fields-library', $params);
}

const FL_CM_TOKEN = 'figd_secret_commands';

// Pre:  $responses are the responses Figma gives, in order
// Post: returns [a RestFigmaSource with the token FL_CM_TOKEN answered by them, the list its requests are recorded in]
function fl_cm_rest(array $responses): array
{
    $history = new ArrayObject();
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    return [new RestFigmaSource(FL_CM_TOKEN, $stack), $history];
}

// Pre:  none
// Post: returns the links of the ilumnia-services import, its CP URLs under https://site.test/admin/
function fl_cm_links(): Links
{
    return new Links(FL_LN_FILE, FL_LN_HANDLE, static fn (string $path, array $query): string => "https://site.test/admin/{$path}");
}

// Pre:  none
// Post: returns the reference of the ilumnia-services import after a check of its plan on $line, which adds four
//       problems to fix in Figma and four for the importer
function fl_cm_checked(Line $line): ItemRef
{
    $ref = new ItemRef(FL_LN_FILE, FL_LN_NODE, '03 / Services', FL_LN_HANDLE, true, 'f1');
    $line->check($ref, \celo4ever\fieldslibrary\line\Ingest::problems(FL_LN_HANDLE, ...fl_ln_plan(), fidelity: null), Line::PLAN_SOURCES, null);

    return $ref;
}

// Pre:  none
// Post: returns the ImportCatalog source of the ilumnia-services package (the lock's), with the import fingerprint
//       $fingerprint
function fl_cm_source(?string $fingerprint = 'f1'): array
{
    return ['fileKey' => FL_LN_FILE, 'fileName' => 'Ilumnia Duplicate claude code', 'nodeId' => FL_LN_NODE, 'rootName' => '03 / Services', 'lastModified' => '2026-10-22T14:16:43Z', 'fingerprint' => $fingerprint];
}

describe('the item a handle names', function () {
    it('is for a check the plan\'s Figma node, imported with the lock\'s fingerprint and nodes when the lock names it', function () {
        [$structure] = fl_ln_fixture();
        [$ref, $places] = Subject::forCheck(FL_LN_HANDLE, $structure, fl_cm_source(), ['ghost' => ['lg' => '9:9']]);
        [$moved, $movedPlaces] = Subject::forCheck(FL_LN_HANDLE, $structure, ['nodeId' => '1:1'] + fl_cm_source(), ['ghost' => ['lg' => '9:9']]);
        [$fresh] = Subject::forCheck(FL_LN_HANDLE, $structure, null, []);

        expect([$ref->fileKey, $ref->nodeId, $ref->name, $ref->handle, $ref->imported, $ref->importHash])->toBe([FL_LN_FILE, FL_LN_NODE, '03 / Services', FL_LN_HANDLE, true, 'f1'])
            ->and($places->has('ghost'))->toBeTrue()
            ->and([$moved->nodeId, $moved->imported, $moved->importHash])->toBe([FL_LN_NODE, false, null])
            ->and($movedPlaces->has('ghost'))->toBeFalse()
            ->and([$fresh->nodeId, $fresh->name, $fresh->handle, $fresh->imported])->toBe([FL_LN_NODE, '03 / Services', FL_LN_HANDLE, false]);
    });

    it('is for a review the package\'s node when there is one, else the plan\'s, else none', function () {
        [$structure] = fl_ln_fixture();
        [$package, $places] = Subject::forReview(FL_LN_HANDLE, ['nodeId' => '1:1'] + fl_cm_source(null), $structure, ['title' => ['lg' => '9:9']]);
        [$plan] = Subject::forReview(FL_LN_HANDLE, null, $structure, []);

        expect([$package->nodeId, $package->imported, $package->importHash])->toBe(['1:1', true, null])
            // The plan is of another node, so only the lock places the package's nodes.
            ->and($places->figmaId('title', 'lg'))->toBe('9:9')
            ->and($places->has('cards'))->toBeFalse()
            ->and([$plan->nodeId, $plan->imported])->toBe([FL_LN_NODE, false])
            ->and(Subject::forReview(FL_LN_HANDLE, null, null, []))->toBeNull()
            ->and(Subject::forReview(FL_LN_HANDLE, null, ['source' => []], []))->toBeNull();
    });
});

describe('figma/check', function () {
    it('prints the counts, the station, the verify report\'s state and each problem to fix', function () {
        $line = new Line((new MemoryTables())->store());
        $ref = new ItemRef(FL_LN_FILE, FL_LN_NODE, '03 / Services', FL_LN_HANDLE, true, 'f1');
        [$structure, $styles, $content] = fl_ln_plan();
        $result = $line->check($ref, \celo4ever\fieldslibrary\line\Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, null), Line::PLAN_SOURCES, null);
        $lines = FigmaController::checkReport(FL_LN_HANDLE, $result, ['fidelity' => false, 'stale' => false], fl_cm_t());

        expect(array_slice($lines, 0, 5))->toBe([
            'ilumnia-services: 8 problem(s) to fix; this check added 8, found 0 again, reopened 0 and resolved 0.',
            '  station: To check',
            '  verify report: none, so the render was not checked: run vendor/bin/figma-verify ilumnia-services, then check again.',
            '    #1 open → figma  contract.tree: C2 · S9: “Background” is in Desktop but not in Mobile.',
            '    #2 open → figma  interpret.layer.unsupported: Vector “Icon” is left out: the CMS draws no vector.',
        ])
            ->and($lines[6])->toBe('    #4 open → importer  translate.grid.align [cardService] md: “Card Service” sits at the end of its grid cell in Figma.')
            ->and($lines[7])->toBe('    #5 open → figma  contract.token [title]: C4 · S2: the padding of 13 px is bound to no spacing variable.')
            ->and(end($lines))->toBe('  next: php craft fields-library/figma/review ilumnia-services --report, the problems for Claude Code; a person then gives the verdict (--ok, --changes).')
            ->and(count($lines))->toBe(12)
            ->and(FigmaController::checkReport('x', ['problems' => [], 'station' => 'design', 'added' => 0, 'kept' => 0, 'reopened' => 0, 'resolved' => 2], ['fidelity' => true, 'stale' => true], fl_cm_t()))->toBe([
                'x: 0 problem(s) to fix; this check added 0, found 0 again, reopened 0 and resolved 2.',
                '  station: In design',
                '  verify report: older than the plan, so it may not be of this plan: run vendor/bin/figma-verify x, then check again.',
                '  next: php craft fields-library/figma/review x --report, the problems for Claude Code; a person then gives the verdict (--ok, --changes).',
            ])
            ->and(FigmaController::checkReport('x', ['problems' => [], 'station' => 'check', 'added' => 0, 'kept' => 0, 'reopened' => 0, 'resolved' => 0], ['fidelity' => true, 'stale' => false], fl_cm_t())[2])->toBe('  verify report: read.');
    });

    it('lists the Brand\'s edits of the file as notes after the verify report, a token the Brand dropped with a dash', function () {
        $edits = [
            ['key' => 'color:primary-500', 'kind' => 'color', 'slug' => 'primary-500', 'field' => null, 'figma' => '#112233', 'brand' => '#445566'],
            ['key' => 'textStyle:h1.letterSpacings', 'kind' => 'textStyle', 'slug' => 'h1', 'field' => 'letterSpacings', 'figma' => ['base' => -0.01], 'brand' => ['base' => 0.02]],
            ['key' => 'color:navy-bg', 'kind' => 'color', 'slug' => 'navy-bg', 'field' => null, 'figma' => '#000080', 'brand' => null],
        ];
        $lines = FigmaController::checkReport('x', ['problems' => [], 'station' => 'check', 'added' => 0, 'kept' => 0, 'reopened' => 0, 'resolved' => 0], ['fidelity' => true, 'stale' => false], fl_cm_t(), $edits);

        expect(array_slice($lines, 3, 4))->toBe([
            '  Brand edits (notes, no problems: the check measures the Figma file\'s values; the site draws 3 token(s) otherwise):',
            '    color:primary-500  Figma #112233 → Brand #445566',
            '    textStyle:h1.letterSpacings  Figma {"base":-0.01} → Brand {"base":0.02}',
            '    color:navy-bg  Figma #000080 → Brand —',
        ])
            ->and(count($lines))->toBe(8);
    });
});

describe('figma/status', function () {
    it('prints each file\'s station counts, then its items by station, the ones not imported with their pull command', function () {
        $line = new Line((new MemoryTables())->store());
        $services = new ItemRef(FL_LN_FILE, FL_LN_NODE, '03 / Services', FL_LN_HANDLE, true, 'f1');
        $hero = new ItemRef(FL_LN_FILE, '251:917', '01', 'ilumnia-hero', true, null);
        $kit = new ItemRef('Kit1', '9:1', 'Kit / Tags', 'kit-tags', true, null);
        $line->check($services, \celo4ever\fieldslibrary\line\Ingest::problems(FL_LN_HANDLE, ...fl_ln_plan(), fidelity: null), Line::PLAN_SOURCES, null);
        $line->verdict($hero, 'ok', null, null);
        $line->addProblem(new ItemRef(FL_LN_FILE, '77:1', 'Next'), 'Ready soon.', 'figma', null, null, null, null, null);
        $line->addProblem(new ItemRef('Loose', '5:5', 'Elsewhere'), 'A thought.', 'figma', null, null, null, null, null);
        $names = [FL_LN_FILE => 'Ilumnia Duplicate claude code', 'Kit1' => 'agency kit'];

        expect(FigmaController::statusReport($line->board([$hero, $services, $kit]), $names, null, fl_cm_t()))->toBe([
            'agency kit (Kit1)',
            '  In design 0 · Ready to import 0 · To check 1 · Review 0 · Ok 0',
            '  To check:',
            '    kit-tags  “Kit / Tags”, node 9:1, 0 problem(s) to fix',
            'Ilumnia Duplicate claude code (aBO6tKTGKPyZFnKAWRG9Vn)',
            '  In design 1 · Ready to import 0 · To check 1 · Review 0 · Ok 1',
            '  In design:',
            '    “Next”, node 77:1, not imported, 1 problem(s) to fix: php craft fields-library/figma/pull aBO6tKTGKPyZFnKAWRG9Vn/77:1 --handle=<handle>',
            '  To check:',
            '    ilumnia-services  “03 / Services”, node 2087:4348, 8 problem(s) to fix',
            '  Ok:',
            '    ilumnia-hero  “01”, node 251:917, 0 problem(s) to fix',
            'Figma file (Loose)',
            '  In design 1 · Ready to import 0 · To check 0 · Review 0 · Ok 0',
            '  In design:',
            '    “Elsewhere”, node 5:5, not imported, 1 problem(s) to fix: php craft fields-library/figma/pull Loose/5:5 --handle=<handle>',
        ])
            ->and(FigmaController::statusReport($line->board([$hero, $services, $kit], 'Kit1'), $names, 'Kit1', fl_cm_t()))->toHaveCount(4)
            ->and(FigmaController::statusReport([], [], null, fl_cm_t()))->toBe(['The line is empty: no component is imported from Figma, and no item was checked or reviewed.'])
            ->and(FigmaController::statusReport([], [], 'K9', fl_cm_t()))->toBe(['The line has nothing of the Figma file K9.']);
    });
});

describe('figma/review', function () {
    it('reads a verdict as current only on the build it was given on, its fingerprint alone not enough (launch decision 14)', function () {
        $line = new Line((new MemoryTables())->store([3 => 'Alex']));
        $given = new ItemRef(FL_LN_FILE, FL_LN_NODE, '03 / Services', FL_LN_HANDLE, true, 'f1', 'b1');
        $line->verdict($given, 'review', null, 3);
        $verdictOf = static fn (ItemRef $ref): string => FigmaController::reviewReport($ref, $line->item($ref), [], [], fl_cm_t())[2];

        expect($verdictOf($given))->toBe('  verdict: Needs changes on the import b1 (2026-10-23T10:00:00+00:00)')
            ->and($verdictOf(new ItemRef(FL_LN_FILE, FL_LN_NODE, '03 / Services', FL_LN_HANDLE, true, 'f1', 'b2')))->toBe('  verdict: Needs changes on the import b1 (2026-10-23T10:00:00+00:00), an earlier import');
    });

    it('prints the item: its station, verdict, problems to fix, history and actions', function () {
        $tables = new MemoryTables();
        $line = new Line($tables->store([3 => 'Alex']));
        $ref = new ItemRef(FL_LN_FILE, FL_LN_NODE, '03 / Services', FL_LN_HANDLE, true, 'f2');
        $first = $line->addProblem($ref, "The hover is too slow.\nAnd too dark.", 'preset', 'cardService', null, null, 'lg', 3)->data;
        $line->addProblem($ref, 'Fine after all.', 'figma', null, null, null, null, null);
        $line->closeProblem($ref, $first['id'] + 1, 'dismissed', null);
        $line->verdict(new ItemRef(FL_LN_FILE, FL_LN_NODE, '03 / Services', FL_LN_HANDLE, true, 'f1'), 'review', 'Cards too tight.', 3);
        $item = $line->item($ref);
        $lines = FigmaController::reviewReport($ref, $item, $line->problems($item['id']), $line->history($item['id']), fl_cm_t());

        expect($lines)->toBe([
            'ilumnia-services (“03 / Services”): Figma aBO6tKTGKPyZFnKAWRG9Vn/2087:4348, imported',
            '  station: To check',
            '  verdict: Needs changes on the import f1 (2026-10-23T10:00:00+00:00), an earlier import: Cards too tight.',
            '  problems: 1 open, 0 sent, 0 resolved, 1 dismissed',
            '    #1 open → preset  manual [cardService] lg: The hover is too slow.',
            '  history:',
            '    2026-10-23T10:00:00+00:00 problem {"action":"added","problem":1,"target":"preset"} (Alex)',
            '    2026-10-23T10:00:00+00:00 problem {"action":"added","problem":2,"target":"figma"}',
            '    2026-10-23T10:00:00+00:00 problem {"action":"dismissed","problem":2,"from":"open"}',
            '    2026-10-23T10:00:00+00:00 verdict {"verdict":"review","importHash":"f1","note":"Cards too tight."} (Alex)',
            '  act: --ok | --changes [--note=…] | --problem="…" --target=figma|preset|importer [--node=…] | --resolve=<id> | --dismiss=<id> | --move=<id> --target=… | --report | --send=figma [--resend]',
        ])
            ->and(FigmaController::reviewReport(new ItemRef('K', '1:1', null), null, [], [], fl_cm_t()))->toBe([
                '<handle> (“1:1”): Figma K/1:1, not imported',
                '  station: In design',
                '  verdict: none',
                '  problems: 0 open, 0 sent, 0 resolved, 0 dismissed',
                '  act: --ok | --changes [--note=…] | --problem="…" --target=figma|preset|importer [--node=…] | --resolve=<id> | --dismiss=<id> | --move=<id> --target=… | --report | --send=figma [--resend]',
            ]);
    });

    it('prints what an action did and the station, or each refusal with the problems still to fix', function () {
        $line = new Line((new MemoryTables())->store());
        $ref = new ItemRef(FL_LN_FILE, FL_LN_NODE, '03 / Services', FL_LN_HANDLE, true, 'f1');
        $added = $line->addProblem($ref, 'The hover is too slow.', 'preset', 'cardService', null, null, null, null);
        $refused = $line->verdict($ref, 'ok', null, null);
        $changes = $line->verdict($ref, 'review', null, null);
        $unknown = $line->verdict(new ItemRef(FL_LN_FILE, FL_LN_NODE, null, FL_LN_HANDLE, true, null), 'review', null, null);
        $resolved = $line->closeProblem($ref, $added->data['id'], 'resolved', null);
        $moved = $line->moveProblem($ref, $added->data['id'], 'importer', null);
        $t = fl_cm_t();

        expect(FigmaController::outcomeReport(FL_LN_HANDLE, 'problem', $added, 'check', $t))->toBe([
            ['ilumnia-services: problem #1 added, target preset.', false],
            ['  station: To check', false],
        ])
            ->and(FigmaController::outcomeReport(FL_LN_HANDLE, 'ok', $refused, 'check', $t))->toBe([
                ['verdict: 1 problem(s) of this import are open or sent: resolve or dismiss them before Ok.', true],
                ['    #1 open → preset  manual [cardService]: The hover is too slow.', true],
            ])
            ->and(FigmaController::outcomeReport(FL_LN_HANDLE, 'changes', $changes, 'review', $t)[0])->toBe(['ilumnia-services: Needs changes on the import f1.', false])
            ->and(FigmaController::outcomeReport(FL_LN_HANDLE, 'changes', $unknown, 'review', $t)[0])->toBe(['ilumnia-services: Needs changes on the import of unknown fingerprint.', false])
            ->and(FigmaController::outcomeReport(FL_LN_HANDLE, 'resolve', $resolved, 'review', $t)[0])->toBe(['ilumnia-services: problem #1 is resolved.', false])
            ->and(FigmaController::outcomeReport(FL_LN_HANDLE, 'move', $moved, 'review', $t)[0])->toBe(['ilumnia-services: problem #1 moved to target importer.', false])
            ->and(FigmaController::outcomeReport(FL_LN_HANDLE, 'ok', Outcome::success($changes->data + ['verdict' => 'ok']), 'ok', $t))->toBe([
                ['ilumnia-services: Ok on the import f1.', false],
                ['  station: Ok', false],
            ])
            ->and(FigmaController::outcomeReport(FL_LN_HANDLE, 'move', Outcome::failure([ValidationOutcome::error('target', 'invalid_value', 'The target must be one of: figma, preset, importer.')]), 'check', $t))->toBe([
                ['target: The target must be one of: figma, preset, importer.', true],
            ]);
    });
});

describe('the commands', function () {
    $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/console/controllers/FigmaController.php');

    it('take their options: figma/check the workspace, figma/review one action and its companions', function () use ($source) {
        expect($source)->toContain("'explain', 'check' => ['workspace'],")
            // The bench plans each fixture with its design system's Brand file and map, and renders it with that
            // Brand and the system's style presets.
            ->and($source)->toContain("'plan', 'prepare' => ['name', 'workspace', 'brand', 'map'],")
            // A button or link set renders its style presets as figma/styles names them (VerifyMeta::styles()).
            ->and($source)->toContain("'render' => ['workspace', 'brand', 'presets', 'component', 'system'],")
            ->and($source)->toContain("'review' => ['ok', 'changes', 'note', 'problem', 'target', 'node', 'resolve', 'dismiss', 'move', 'report', 'send', 'resend', 'workspace'],")
            ->and($source)->toContain('public function actionCheck(string $handle): int')
            ->and($source)->toContain('public function actionStatus(?string $fileKey = null): int')
            ->and($source)->toContain('public function actionReview(string $handle): int');
    });

    it('figma/pull gives the import line the fingerprint it read, and goes on when the line cannot take it', function () use ($source) {
        $pull = substr($source, (int) strpos($source, 'private function pullSet(string $source, int &$exit): ?array'), 4000);

        expect($pull)->toContain("Line::craft()->recordPull(\$address['fileKey'], \$address['nodeId'], \$snapshot['root']['name'], (string) \$snapshot['source']['fingerprint']);")
            ->and($pull)->toContain('if (Line::available()) {');
    });

    it('figma/import --install installs the presets a build added or changed, after the migration', function () use ($source) {
        $import = substr($source, (int) strpos($source, 'public function actionImport(string $source): int'), 3000);

        expect($import)->toContain("foreach (ImportSteps::installable(\$build['presetsChanged']) as \$step) {")
            ->and($import)->toContain('ImportSteps::frontEnd()');
    });

    it('figma/demo assumes no page: it refuses before reading anything when --page names none', function () use ($source) {
        $demo = substr($source, (int) strpos($source, 'public function actionDemo(string $handles): int'), 400);

        expect($source)->toContain('public ?string $page = null;')
            ->and($demo)->toContain("if (\$this->page === null || \$this->page === '') {")
            ->and($demo)->toContain('return ExitCode::USAGE;');
    });

    it('send to Figma only with FIGMA_TOKEN, through the Figma channel and the line only', function () use ($source) {
        $review = substr($source, (int) strpos($source, 'public function actionReview(string $handle): int'), 9000);

        expect($review)->toContain("if (\$action === 'send') {")
            ->and($review)->toContain('$figma = Channels::craft()->get(FigmaCommentChannel::KEY);')
            ->and($review)->toContain('self::sendFigma($line, $figma->for($this->resend, static fn (array $problem): ?string => $places->layerName($problem[\'cmsNode\'])), $ref, $links, $handle, $t)')
            ->and($review)->toContain('return $sent[\'exit\'];')
            ->and($review)->not->toContain('Db::')
            ->and($source)->not->toContain('LineStore')
            ->and($source)->not->toContain("App::env('FIGMA_TOKEN')");
    });
});

describe('figma/review --send', function () {
    it('takes figma or report, --send=report being --report, and --resend only with --send=figma', function () {
        $t = fl_cm_t();

        expect(FigmaController::sendAction(null, false, $t))->toBe([null, null])
            ->and(FigmaController::sendAction('figma', false, $t))->toBe(['send', null])
            ->and(FigmaController::sendAction('figma', true, $t))->toBe(['send', null])
            ->and(FigmaController::sendAction('report', false, $t))->toBe(['report', null])
            ->and(FigmaController::sendAction('report', true, $t))->toBe([null, '--resend goes with --send=figma.'])
            ->and(FigmaController::sendAction(null, true, $t))->toBe([null, '--resend goes with --send=figma.'])
            ->and(FigmaController::sendAction('slack', false, $t))->toBe([null, '--send takes figma or report, not “slack”.']);
    });

    it('prints the comment id, the set\'s Figma link, the review page and the station, then that nothing is left to send', function () {
        $line = new Line((new MemoryTables())->store());
        $ref = fl_cm_checked($line);
        [$figma, $history] = fl_cm_rest([new Response(200, [], '{"id":"1446201437"}')]);
        $channel = new FigmaCommentChannel($figma);
        $sent = FigmaController::sendFigma($line, $channel, $ref, fl_cm_links(), FL_LN_HANDLE, fl_cm_t());
        $again = FigmaController::sendFigma($line, $channel, $ref, fl_cm_links(), FL_LN_HANDLE, fl_cm_t());

        expect($sent)->toBe(['lines' => [
            ['ilumnia-services: Figma comment 1446201437 posted on “03 / Services” with 4 problem(s), now sent.', false],
            ['  in Figma: https://www.figma.com/design/aBO6tKTGKPyZFnKAWRG9Vn?node-id=2087-4348', false],
            ['  review: https://site.test/admin/fields-library/imports/aBO6tKTGKPyZFnKAWRG9Vn/ilumnia-services/review', false],
            ['  station: To check', false],
        ], 'exit' => 0])
            ->and($again)->toBe(['lines' => [
                ['ilumnia-services: nothing to send to Figma: no open problem\'s target is Figma.', false],
                ['  4 problem(s) were sent already: --resend posts them again in a new comment.', false],
                ['  station: To check', false],
            ], 'exit' => 0])
            ->and(count($history))->toBe(1);
    });

    it('says how many problems did not fit and stay open', function () {
        $line = new Line((new MemoryTables())->store());
        $ref = fl_cm_checked($line);
        [$figma] = fl_cm_rest([new Response(200, [], '{"id":"77"}')]);
        $sent = FigmaController::sendFigma($line, new FigmaCommentChannel($figma, false, null, 833), $ref, fl_cm_links(), FL_LN_HANDLE, fl_cm_t());

        expect($sent['lines'][0])->toBe(['ilumnia-services: Figma comment 77 posted on “03 / Services” with 2 problem(s), now sent.', false])
            ->and($sent['lines'][3])->toBe(['  2 problem(s) did not fit in the comment and stay open: send again to post them.', false])
            ->and($sent['exit'])->toBe(0);
    });

    it('exits 69 with Figma\'s refusal, the scope on a 403, recording nothing and never printing the token', function () {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $ref = fl_cm_checked($line);
        [$figma] = fl_cm_rest([new Response(403, [], '{"status":403,"err":"Invalid scope"}'), new Response(429, ['Retry-After' => '41'], '')]);
        $before = $tables->rows;
        $forbidden = FigmaController::sendFigma($line, new FigmaCommentChannel($figma), $ref, fl_cm_links(), FL_LN_HANDLE, fl_cm_t());
        $limited = FigmaController::sendFigma($line, new FigmaCommentChannel($figma), $ref, fl_cm_links(), FL_LN_HANDLE, fl_cm_t());

        expect($forbidden)->toBe(['lines' => [["Figma refused the file aBO6tKTGKPyZFnKAWRG9Vn (403: Invalid scope): FIGMA_TOKEN needs the scope file_comments:write and an account that can open the file. A personal access token's scopes are set when it is created, and it lasts 90 days at most: create a new one with the scope if it lacks it or expired.", true]], 'exit' => 69])
            ->and($limited)->toBe(['lines' => [["Figma's rate limit stopped the request on the file aBO6tKTGKPyZFnKAWRG9Vn (429): wait 41 seconds (Retry-After) and run it again.", true]], 'exit' => 69])
            ->and($tables->rows)->toBe($before)
            ->and(json_encode([$forbidden, $limited]))->not->toContain(FL_CM_TOKEN);
    });
});
