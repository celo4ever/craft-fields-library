<?php

use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\extract\FigmaComments;
use celo4ever\fieldslibrary\figma\extract\FigmaDevResources;
use celo4ever\fieldslibrary\figma\extract\FigmaSource;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use celo4ever\fieldslibrary\line\Ingest;
use celo4ever\fieldslibrary\line\ItemRef;
use celo4ever\fieldslibrary\line\Line;
use celo4ever\fieldslibrary\line\LineApi;
use celo4ever\fieldslibrary\line\channels\Channels;
use celo4ever\fieldslibrary\line\channels\DevResourceLink;
use celo4ever\fieldslibrary\line\channels\ReportChannel;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\Outcome;
use celo4ever\fieldslibrary\tests\Line\Support\MemoryTables;

require_once dirname(__DIR__) . '/Figma/support.php';

// Helpers of the import line's tests (docs/figma/ASSEMBLY-LINE.md). The plan is a real one, the installed
// home-entries import's (tests/fixtures/figma/home-entries/expected/), whose documents hold info issues only:
// the warnings and errors a check reads are added to it in the shapes the modules write them (CONTRACTS §1, §9, §11),
// and the verify report is synthetic in the shape of CONTRACTS §8, since no fixture holds one.

const FL_LN_HANDLE = 'home-entries';

const FL_LN_FILE = '8VW2gunA28l3ZGMtMl1Y9X';

const FL_LN_NODE = '93:38';

// Pre:  none
// Post: returns the plan of home-entries [structure, styles, content], read from its fixture, its issues the infos
//       only: the line's tests read the warnings and errors they add themselves, whatever the importer finds in the
//       real design as it grows
function fl_ln_fixture(): array
{
    $dir = fl_fg_fixture(FL_LN_HANDLE . '/expected');
    $read = static function (string $name) use ($dir): array {
        $document = json_decode((string) file_get_contents("{$dir}/{$name}.json"), true);
        $document['issues'] = array_values(array_filter($document['issues'] ?? [], static fn (array $issue): bool => $issue['severity'] === 'info'));

        return $document;
    };

    return [$read('structure'), $read('styles'), $read('content')];
}

// Pre:  none
// Post: returns the package lock of home-entries, read from its fixture
function fl_ln_lock(): array
{
    return json_decode((string) file_get_contents(fl_fg_fixture(FL_LN_HANDLE . '/expected/package/' . FL_LN_HANDLE . '/figma.lock.json')), true);
}

// Pre:  none
// Post: returns the plan of fl_ln_fixture() with the warnings and errors the ingestion tests read added to each
//       document after its own issues: in structure.json a contract error on a layer Interpret left out, an
//       unsupported layer and a maximum width on a node; in styles.json a grid child's alignment at md, two unbound
//       tokens of one node (one problem), a style variant's text fills and a layer only that variant has; in
//       content.json an empty list
function fl_ln_plan(): array
{
    [$structure, $styles, $content] = fl_ln_fixture();
    $cite = static fn (string $rule, string $step, string $fix): array => ['rule' => $rule, 'step' => $step, 'fix' => $fix];
    array_push(
        $structure['issues'],
        ['code' => 'contract.tree', 'severity' => 'error', 'node' => null, 'message' => 'C2 · S9: “Thumbnail” is in Desktop but not in Mobile.', 'data' => $cite('C2', 'S9', 'Add “Thumbnail” to Mobile, hidden there.') + ['figmaId' => 'I93:29;93:7', 'versions' => ['Mobile', 'Desktop']]],
        ['code' => 'interpret.layer.unsupported', 'severity' => 'warning', 'node' => null, 'message' => 'Vector “Icon” is left out: the CMS draws no vector.', 'data' => ['figmaId' => 'I93:29;93:999']],
        ['code' => 'contract.layout', 'severity' => 'warning', 'node' => 'articles', 'message' => 'C8 · S3: “Articles” has a maximum width.', 'data' => $cite('C8', 'S3', 'Let “Articles” fill instead of capping it.') + ['figmaId' => '93:28']],
    );
    array_push(
        $styles['issues'],
        ['code' => 'translate.grid.align', 'severity' => 'warning', 'node' => 'article', 'message' => '“Article” sits at the end of its grid cell in Figma.', 'data' => ['property' => 'gridChildHorizontalAlign', 'value' => 'MAX', 'breakpoint' => 'base']],
        ['code' => 'contract.token', 'severity' => 'error', 'node' => 'title', 'message' => 'C4 · S2: the padding of 13 px is bound to no spacing variable.', 'data' => ['group' => 'padding', 'figma' => 13] + $cite('C4', 'S2', 'Bind its padding (13 px) to a spacing variable.')],
        ['code' => 'contract.token', 'severity' => 'error', 'node' => 'title', 'message' => 'C4 · S2: the gap of 7 px is bound to no spacing variable.', 'data' => ['group' => 'gap', 'figma' => 7] + $cite('C4', 'S2', 'Bind its gap (7 px) to a spacing variable.')],
        ['code' => 'translate.text.fills', 'severity' => 'warning', 'node' => 'heading', 'message' => 'Dark: “Heading” has 2 visible fills.', 'data' => ['fills' => 2, 'breakpoint' => 'lg', 'preset' => 'dark']],
        ['code' => 'translate.preset.extra', 'severity' => 'warning', 'node' => null, 'message' => '“Badge” is only in Dark: it is left out.', 'data' => ['preset' => 'dark', 'figmaId' => ['base' => '143:9998', 'lg' => '93:9999']]],
    );
    $content['issues'][] = ['code' => 'model.list.empty', 'severity' => 'warning', 'node' => 'article', 'message' => 'The list “Articles” holds no text, button or image.', 'data' => []];

    return [$structure, $styles, $content];
}

// Pre:  none
// Post: returns a figma-fidelity@1 verify report of home-entries: at lg the title 12 px off, the second article 6 px
//       off and the third article's paragraph missing, the section ok; at base the product demo shown where Figma has
//       no layer; the range with the articles leaving the section at 1024 px and the page scrolling sideways at 360
//       and 767 px
function fl_ln_fidelity(): array
{
    $box = static fn (float $x, float $y, float $w, float $h): array => ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];
    $ok = static fn (array $b): array => ['figma' => $b, 'render' => $b, 'delta' => ['x' => 0, 'y' => 0, 'w' => 0, 'h' => 0], 'off' => 0, 'ok' => true];

    return [
        'schema' => 'figma-fidelity@1',
        'handle' => FL_LN_HANDLE,
        'tolerancePx' => 4,
        'score' => ['nodes' => 5, 'withinTolerance' => 1, 'ratio' => 0.2],
        'pixels' => ['differing' => 3.1, 'hover' => null],
        'breakpoints' => [
            'lg' => ['width' => 1440, 'score' => ['nodes' => 4, 'withinTolerance' => 1, 'ratio' => 0.25], 'pixels' => ['differing' => 2.2], 'nodes' => [
                'section' => $ok($box(0, 0, 1440, 900)),
                'title' => ['figma' => $box(80, 80, 600, 64), 'render' => $box(80, 92, 597, 64), 'delta' => ['x' => 0, 'y' => 12, 'w' => -3, 'h' => 0], 'off' => 12, 'ok' => false],
                'article#2' => ['figma' => $box(500, 300, 400, 400), 'render' => $box(506, 300, 400, 400), 'delta' => ['x' => 6, 'y' => 0, 'w' => 0, 'h' => 0], 'off' => 6, 'ok' => false],
                'paragraph#3' => ['figma' => $box(900, 500, 300, 40), 'render' => null, 'delta' => null, 'off' => null, 'ok' => false],
            ]],
            'base' => ['width' => 390, 'score' => ['nodes' => 1, 'withinTolerance' => 0, 'ratio' => 0], 'pixels' => ['differing' => 4], 'nodes' => [
                'productDemo' => ['figma' => null, 'render' => $box(0, 0, 390, 400), 'delta' => null, 'off' => null, 'ok' => false],
            ]],
        ],
        'range' => [
            ['breakpoint' => 'base', 'width' => 360, 'problems' => [['kind' => 'overflow', 'by' => 12.5]]],
            ['breakpoint' => 'base', 'width' => 767, 'problems' => [['kind' => 'overflow', 'by' => 3]]],
            ['breakpoint' => 'lg', 'width' => 1024, 'problems' => [['kind' => 'escape', 'node' => 'articles', 'parent' => 'section', 'by' => 344]]],
            ['breakpoint' => 'lg', 'width' => 1920, 'problems' => []],
        ],
        'presets' => [],
    ];
}

// Pre:  none
// Post: returns fl_ln_fidelity() with looks at lg: the title's colour, size and weight off, the second card hidden,
//       the section holding
function fl_ln_fidelity_looks(): array
{
    $fidelity = fl_ln_fidelity();
    $fidelity['looks'] = ['checks' => 6, 'within' => 2];
    $fidelity['breakpoints']['lg']['looks'] = ['score' => ['checks' => 6, 'within' => 2], 'nodes' => [
        'section' => ['checks' => [['prop' => 'visibility', 'figma' => 'visible', 'render' => 'visible', 'ok' => true]], 'ok' => true],
        'title' => ['checks' => [
            ['prop' => 'visibility', 'figma' => 'visible', 'render' => 'visible', 'ok' => true],
            ['prop' => 'colour', 'figma' => '#3154e9', 'render' => '#20211f', 'deltaE' => 38.56, 'ok' => false],
            ['prop' => 'size', 'figma' => 16, 'render' => 18, 'ok' => false],
            ['prop' => 'weight', 'figma' => 500, 'render' => 400, 'ok' => false],
            ['prop' => 'lineHeight', 'skipped' => 'auto'],
        ], 'ok' => false],
        'article#2' => ['checks' => [['prop' => 'visibility', 'figma' => 'visible', 'render' => 'hidden', 'ok' => false]], 'ok' => false],
    ]];

    return $fidelity;
}

// Pre:  none
// Post: returns fl_ln_fidelity() with Verify's focus walk (CONTRACTS §8): at lg the section's ring holding, the second
//       card's 1 px thin and in the wrong colour, the third card's cut 3 px by the cards' row; at base the product
//       demo drawing no ring
function fl_ln_fidelity_focus(): array
{
    $brand = ['style' => 'solid', 'width' => '2px', 'offset' => '2px', 'color' => 'rgb(12, 95, 214)'];
    $want = ['outside' => $brand, 'inside' => ['offset' => '-2px'] + $brand];
    $ring = static fn (string $key, array $off = [], array $cut = ['px' => 0, 'by' => null]): array => [
        'key' => $key,
        'ring' => ['style' => 'solid', 'width' => '2px', 'offset' => '2px', 'color' => 'rgb(12, 95, 214)', 'radii' => [0, 0, 0, 0], 'w' => 320, 'h' => 400],
        'around' => null,
        'want' => $want,
        'cut' => $cut,
        'checks' => array_map(static fn (array $check): array => ($off[$check['prop']] ?? []) + $check, [
            ['prop' => 'style', 'brand' => 'solid', 'render' => 'solid', 'ok' => true],
            ['prop' => 'width', 'brand' => 2, 'render' => 2, 'ok' => true],
            ['prop' => 'offset', 'brand' => '2 or -2', 'render' => 2, 'ok' => true],
            ['prop' => 'colour', 'brand' => '#0c5fd6', 'render' => '#0c5fd6', 'deltaE' => 0, 'ok' => true],
            ['prop' => 'cut', 'brand' => 0, 'render' => $cut['by'] === null ? $cut['px'] : "{$cut['px']} by {$cut['by']}", 'ok' => $cut['px'] <= 1],
        ]),
        'ok' => $off === [] && $cut['px'] <= 1,
    ];
    $fidelity = fl_ln_fidelity();
    $fidelity['focus'] = ['checks' => 16, 'within' => 12];
    $fidelity['breakpoints']['lg']['focus'] = ['reached' => 3, 'rings' => [
        $ring('section'),
        $ring('article#2', ['width' => ['render' => 1, 'ok' => false], 'colour' => ['render' => '#20211f', 'deltaE' => 38.56, 'ok' => false]]),
        $ring('article#3', [], ['px' => 3, 'by' => 'articles']),
    ], 'score' => ['checks' => 15, 'within' => 12]];
    $fidelity['breakpoints']['base']['focus'] = ['reached' => 1, 'rings' => [
        ['checks' => [['prop' => 'style', 'brand' => 'solid', 'render' => 'none', 'ok' => false]], 'ok' => false] + $ring('productDemo'),
    ], 'score' => ['checks' => 1, 'within' => 0]];

    return $fidelity;
}

// Post: returns fl_ln_fidelity_focus() as Verify writes it, its rings' contrast measured: the section's holds; at lg the
//       second article's sits on Articles' fill and the third's on an image, at base the product demo's on the page,
//       and none of those holds
function fl_ln_fidelity_contrast(): array
{
    $fidelity = fl_ln_fidelity_focus();
    $held = ['top' => 1, 'right' => 1, 'bottom' => 1, 'left' => 1];
    $rings = &$fidelity['breakpoints']['lg']['focus']['rings'];
    $rings[0]['contrast'] = ['sides' => $held, 'ok' => true, 'over' => null];
    $rings[1]['contrast'] = ['sides' => ['top' => 0.12, 'right' => 1, 'bottom' => 0, 'left' => 1], 'ok' => false, 'over' => ['node' => 'articles', 'media' => false]];
    $rings[2]['contrast'] = ['sides' => ['top' => 0.5] + $held, 'ok' => false, 'over' => ['node' => 'article', 'media' => true]];
    $fidelity['breakpoints']['base']['focus']['rings'][0]['contrast'] = ['sides' => ['top' => 0.4, 'right' => null, 'bottom' => 0.4, 'left' => null], 'ok' => false, 'over' => null];
    $fidelity['breakpoints']['lg']['focus']['contrast'] = ['rings' => 3, 'within' => 1];
    $fidelity['breakpoints']['base']['focus']['contrast'] = ['rings' => 1, 'within' => 0];
    $fidelity['contrast'] = ['rings' => 4, 'within' => 1];

    return $fidelity;
}

// Pre:  $plan is [structure, styles, content]; $fidelity a verify report or null
// Post: returns a new workspace directory holding the plan's three documents and, when given, verify/fidelity.json
function fl_ln_workspace(array $plan, ?array $fidelity): string
{
    $dir = fl_fg_temp();
    [$structure, $styles, $content] = $plan;
    Artifact::write("{$dir}/structure.json", $structure);
    Artifact::write("{$dir}/styles.json", $styles);
    Artifact::write("{$dir}/content.json", $content);
    if ($fidelity !== null) {
        Artifact::write("{$dir}/verify/fidelity.json", $fidelity);
    }

    return $dir;
}

// Set fingerprints in their real form (SetFingerprint: '<scheme>:<sha1>'), one scheme.
const FL_FP_1 = 'abcd1234:1111111111111111111111111111111111111111';
const FL_FP_2 = 'abcd1234:2222222222222222222222222222222222222222';
const FL_FP_9 = 'abcd1234:9999999999999999999999999999999999999999';

// Pre:  none
// Post: returns the build hash of the home-entries fixture's package (its lock's fingerprint and its built files):
//       what its review page sends with a verdict
function fl_ln_build_hash(): ?string
{
    return \celo4ever\fieldslibrary\line\ItemRef::ofImport(FL_LN_HANDLE, (array) fl_ln_catalog()->sourceOf(FL_LN_HANDLE))->buildHash;
}

// Pre:  none
// Post: returns the import fingerprint of the home-entries fixture's lock
function fl_ln_import_hash(): ?string
{
    return \celo4ever\fieldslibrary\line\ItemRef::ofImport(FL_LN_HANDLE, (array) fl_ln_catalog()->sourceOf(FL_LN_HANDLE))->importHash;
}

// Pre:  none
// Post: returns the import catalogue of the six installed Home imports, built from their golden packages (the
//       site's byte for byte), the header and the footer globals, the others modules
function fl_ln_catalog(): ImportCatalog
{
    static $catalog = null;
    if ($catalog === null) {
        $dirs = glob(fl_fg_fixture('home-*/expected/package/*'), GLOB_ONLYDIR) ?: [];
        sort($dirs, SORT_STRING);
        $catalog = ImportCatalog::build(array_map(static fn (string $dir): array => ['handle' => basename($dir), 'category' => in_array(basename($dir), ['home-nav', 'home-footer'], true) ? 'globals' : 'modules', 'dir' => $dir], $dirs));
    }

    return $catalog;
}

// Pre:  none
// Post: returns a CP URL builder in the shape of UrlHelper::cpUrl() on a site whose CP is /admin
function fl_ln_cp_url(): Closure
{
    return static fn (string $path, array $params = []): string => '/admin/' . $path . ($params === [] ? '' : '?' . http_build_query($params));
}

// Pre:  $tables, when given, hold the line's rows; $channels, when given, the site's channels (the report alone by
//       default); $available says whether the line's tables exist; $devResources, when given, links a set on Ok;
//       $plans, when given, reads an import's plan (home-entries' fl_ln_plan() by default); $brandEdits, when given,
//       gives the Brand's edits of a Figma file, null for a file the Brand was not loaded from (none by default)
// Post: returns [LineApi, Line, MemoryTables] over the Home imports (fl_ln_catalog()): home-entries' workspace
//       holds its plan (the fixture's structure), every package its lock, and home-entries' manifest names its
//       nodes by the plan's labels; user 7 is Ada Lovelace
function fl_ln_api(?MemoryTables $tables = null, ?Channels $channels = null, bool $available = true, ?DevResourceLink $devResources = null, ?Closure $plans = null, ?Closure $onDisk = null, ?Closure $brandEdits = null, bool $importerQa = true): array
{
    $tables ??= new MemoryTables();
    $line = new Line($tables->store([7 => 'Ada Lovelace']), $importerQa);
    $structure = fl_ln_fixture()[0];
    $api = new LineApi(
        $line,
        fl_ln_catalog(),
        $channels ?? new Channels(new ReportChannel()),
        fl_ln_cp_url(),
        static function (string $handle) use ($structure): array {
            $lock = json_decode((string) file_get_contents(fl_fg_fixture("{$handle}/expected/package/{$handle}/figma.lock.json")), true);

            return [$handle === FL_LN_HANDLE ? $structure : null, $lock['nodes'] ?? []];
        },
        static fn (string $handle): array => $handle === FL_LN_HANDLE ? array_column($structure['nodes'], 'label', 'id') : [],
        $available,
        $devResources,
        $plans ?? static fn (string $handle): ?array => $handle === FL_LN_HANDLE ? fl_ln_plan() : null,
        $onDisk,
        $brandEdits,
    );

    return [$api, $line, $tables];
}

// Pre:  $line is fl_ln_api()'s
// Post: the line holds the check of the home-entries import over fl_ln_plan() and fl_ln_fidelity(): 14 problems,
//       open, 4 for Figma and 10 for the importer; returns the import's reference
function fl_ln_checked(Line $line): ItemRef
{
    $ref = ItemRef::ofImport(FL_LN_HANDLE, (array) fl_ln_catalog()->sourceOf(FL_LN_HANDLE));
    [$structure, $styles, $content] = fl_ln_plan();
    $line->check($ref, Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, fl_ln_fidelity()), Ingest::sources(fl_ln_fidelity()), null);

    return $ref;
}

// Pre:  none
// Post: returns a FigmaSource over a small version of the Home's file: the page «Components / Home» holds every
//       Home import but the hero (not marked, each subtree changed since its import), the section «Library / New»
//       with «Testimonials» (3000:1, Ready for dev), «Draft» (3000:2, not marked), «Tiles» (3000:4) and «Timeline»
//       (3000:5, both Ready for dev), and the frame «Board» with «Nested» (3000:3, not marked); the hero import (92:30)
//       is not in the file any more. The sets the line reads are more than FigmaSync::CHUNK, so it reads them in two
//       calls
function fl_ln_sync_source(): FlFgSource
{
    $set = static fn (string $id, string $name, array $extra = []): array => ['id' => $id, 'name' => $name, 'type' => 'COMPONENT_SET', 'children' => []] + $extra;
    $entry = static fn (string $id, string $name, int $gap): array => ['document' => ['id' => $id, 'name' => $name, 'type' => 'COMPONENT_SET', 'children' => [
        ['id' => "{$id}0", 'name' => 'Breakpoint=Mobile', 'type' => 'COMPONENT', 'layoutMode' => 'VERTICAL', 'itemSpacing' => $gap],
    ]], 'components' => [], 'componentSets' => [$id => ['name' => $name, 'description' => '']], 'styles' => []];
    $page = [];
    $entries = [];
    foreach (fl_ln_catalog()->import(FL_LN_FILE)['components'] as $component) {
        if ($component['handle'] !== 'home-hero') {
            $name = (string) fl_ln_catalog()->sourceOf($component['handle'])['rootName'];
            $page[] = $set($component['nodeId'], $name);
            $entries[$component['nodeId']] = $entry($component['nodeId'], $name, 24);
        }
    }
    $file = ['name' => 'Fields Library — Editor style guide', 'version' => '2413', 'lastModified' => '2026-10-23T09:00:00Z', 'document' => ['id' => '0:0', 'type' => 'DOCUMENT', 'children' => [
        ['id' => '0:1', 'name' => 'Components / Home', 'type' => 'CANVAS', 'children' => [
            ...$page,
            ['id' => '9:1', 'name' => 'Library / New', 'type' => 'SECTION', 'children' => [
                $set('3000:1', 'Testimonials', ['devStatus' => ['type' => 'READY_FOR_DEV']]),
                $set('3000:2', 'Draft'),
                $set('3000:4', 'Tiles', ['devStatus' => ['type' => 'READY_FOR_DEV']]),
                $set('3000:5', 'Timeline', ['devStatus' => ['type' => 'READY_FOR_DEV']]),
            ]],
            ['id' => '9:2', 'name' => 'Board', 'type' => 'FRAME', 'children' => [$set('3000:3', 'Nested')]],
        ]],
    ]]];

    return new FlFgSource($entries + ['3000:1' => $entry('3000:1', 'Testimonials', 16), '3000:2' => $entry('3000:2', 'Draft', 8), '3000:3' => $entry('3000:3', 'Nested', 8), '3000:4' => $entry('3000:4', 'Tiles', 16), '3000:5' => $entry('3000:5', 'Timeline', 16)], $file, FL_LN_FILE);
}

// Pre:  $outcome is a LineApi answer
// Post: returns [status, body] as the controller sends it, the body decoded as the page reads it
function fl_la_sent(Outcome $outcome): array
{
    $result = ApiEnvelope::fromOutcome($outcome);

    return [$result['status'], json_decode(ApiEnvelope::encode($result['body']), true)];
}

/**
 * A Figma that records the comments posted and lists the comments it is given, or refuses with $refusal.
 */
final class FlLfComments implements FigmaComments
{
    /** @var list<array{0: string, 1: string, 2: string}> [fileKey, nodeId, message] per post */
    public array $posts = [];

    // Pre:  $listed are the comments comments() lists; $refusal, when given, is thrown by every call
    // Post: the fake is ready
    public function __construct(public array $listed = [], public ?RuntimeException $refusal = null)
    {
    }

    // Pre:  none
    // Post: records the post and returns its id, 'c<n>' for the n-th; throws $refusal when given
    public function postComment(string $fileKey, string $nodeId, string $message): string
    {
        if ($this->refusal !== null) {
            throw $this->refusal;
        }
        $this->posts[] = [$fileKey, $nodeId, $message];

        return 'c' . count($this->posts);
    }

    // Pre:  none
    // Post: returns $listed; throws $refusal when given
    public function comments(string $fileKey): array
    {
        if ($this->refusal !== null) {
            throw $this->refusal;
        }

        return $this->listed;
    }
}

/**
 * A Figma that keeps a file's Dev resources in memory, records every call, and refuses with $refusal.
 */
final class FlLfDevResources implements FigmaDevResources
{
    /** @var list<string> each call, 'list <nodeId>', 'post <nodeId> <url>' or 'delete <id>' */
    public array $calls = [];

    // Pre:  $resources are the file's Dev resources [{id, name, url, file_key, node_id}]; $refusal, when given, is
    //       thrown by every call
    // Post: the fake is ready
    public function __construct(public array $resources = [], public ?RuntimeException $refusal = null)
    {
    }

    // Pre:  none
    // Post: returns the node's resources; throws $refusal when given
    public function devResources(string $fileKey, string $nodeId): array
    {
        $this->calls[] = "list {$nodeId}";
        if ($this->refusal !== null) {
            throw $this->refusal;
        }

        return array_values(array_filter($this->resources, static fn (array $r): bool => $r['file_key'] === $fileKey && $r['node_id'] === $nodeId));
    }

    // Pre:  none
    // Post: adds the resource, its id 'd<n>' for the n-th post, and returns it; throws $refusal when given
    public function postDevResource(string $fileKey, string $nodeId, string $name, string $url): string
    {
        $this->calls[] = "post {$nodeId} {$url}";
        if ($this->refusal !== null) {
            throw $this->refusal;
        }
        $id = 'd' . count(array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'post ')));
        $this->resources[] = ['id' => $id, 'name' => $name, 'url' => $url, 'file_key' => $fileKey, 'node_id' => $nodeId];

        return $id;
    }

    // Pre:  none
    // Post: removes resource $id; throws $refusal when given
    public function deleteDevResource(string $fileKey, string $id): void
    {
        $this->calls[] = "delete {$id}";
        if ($this->refusal !== null) {
            throw $this->refusal;
        }
        $this->resources = array_values(array_filter($this->resources, static fn (array $r): bool => $r['id'] !== $id));
    }
}

/**
 * The REST API as the CP's sync gets it: a Figma source that also reads comments.
 */
final class FlLfCommentingSource implements FigmaSource, FigmaComments
{
    // Pre:  none
    // Post: the source answers files from $source and comments from $comments
    public function __construct(private readonly FigmaSource $source, private readonly FlLfComments $comments)
    {
    }

    // Pre:  as FigmaSource::nodes()
    // Post: as the wrapped source's
    public function nodes(string $fileKey, array $ids): array
    {
        return $this->source->nodes($fileKey, $ids);
    }

    // Pre:  as FigmaSource::images()
    // Post: as the wrapped source's
    public function images(string $fileKey, array $ids, float $scale): array
    {
        return $this->source->images($fileKey, $ids, $scale);
    }

    // Pre:  as FigmaSource::svgs()
    // Post: as the wrapped source's
    public function svgs(string $fileKey, array $ids): array
    {
        return $this->source->svgs($fileKey, $ids);
    }

    // Pre:  as FigmaSource::fills()
    // Post: as the wrapped source's
    public function fills(string $fileKey, array $refs): array
    {
        return $this->source->fills($fileKey, $refs);
    }

    // Pre:  as FigmaSource::file()
    // Post: as the wrapped source's
    public function file(string $fileKey, int $depth): array
    {
        return $this->source->file($fileKey, $depth);
    }

    // Pre:  as FigmaComments::postComment()
    // Post: as the wrapped comments'
    public function postComment(string $fileKey, string $nodeId, string $message): string
    {
        return $this->comments->postComment($fileKey, $nodeId, $message);
    }

    // Pre:  as FigmaComments::comments()
    // Post: as the wrapped comments'
    public function comments(string $fileKey): array
    {
        return $this->comments->comments($fileKey);
    }
}

// Pre:  $figma is the Figma the site's channel posts to
// Post: returns fl_ln_api() over the site's registry with FIGMA_TOKEN set and $figma as its client, after a check of
//       home-entries (four problems to fix in Figma)
function fl_lf_api(FlLfComments $figma): array
{
    $channels = Channels::craft(static fn (string $name): ?string => $name === 'FIGMA_TOKEN' ? 'figd_test' : null, static fn (): FigmaComments => $figma);
    [$api, $line, $tables] = fl_ln_api(null, $channels);
    fl_ln_checked($line);

    return [$api, $line, $tables];
}
