<?php

use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\ImportSteps;
use celo4ever\fieldslibrary\figma\sync\FigmaSync;
use celo4ever\fieldslibrary\line\ItemRef;
use celo4ever\fieldslibrary\line\Line;
use celo4ever\fieldslibrary\line\LineApi;
use celo4ever\fieldslibrary\line\LineStore;
use celo4ever\fieldslibrary\line\Places;
use celo4ever\fieldslibrary\line\Problem;
use celo4ever\fieldslibrary\line\channels\Channel;
use celo4ever\fieldslibrary\line\channels\Channels;
use celo4ever\fieldslibrary\line\channels\Delivery;
use celo4ever\fieldslibrary\line\channels\Dossier;
use celo4ever\fieldslibrary\line\channels\ReportChannel;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\Outcome;

require_once __DIR__ . '/support.php';

// The CP's API on the import line (docs/figma/ASSEMBLY-LINE.md §7, line\LineApi): the board of the Figma files, an
// item's view, a person's verdicts, problems and deliveries, and a sync over a fake Figma; each answer as the API
// controller sends it (ApiEnvelope::fromOutcome()), over the Home imports and the line's tables in memory.

// Pre:  $line holds the item of home-entries
// Post: returns the id of its first open problem whose code is $code
function fl_la_problem(Line $line, string $code): int
{
    $item = $line->item(fl_la_ref());
    foreach ($line->problems($item['id']) as $problem) {
        if ($problem['code'] === $code) {
            return $problem['id'];
        }
    }

    throw new RuntimeException("No problem {$code}.");
}

// Pre:  none
// Post: returns the reference of the home-entries import
function fl_la_ref(): ItemRef
{
    return ItemRef::ofImport(FL_LN_HANDLE, (array) fl_ln_catalog()->sourceOf(FL_LN_HANDLE));
}

/**
 * A channel that posts the open problems for Figma and says so, as the Figma comment channel will.
 */
final class FlLaFigmaChannel implements Channel
{
    // Pre:  none
    // Post: returns 'figma'
    public function key(): string
    {
        return 'figma';
    }

    // Pre:  none
    // Post: returns whether the problem is open and fixed in Figma
    public function takes(array $problem): bool
    {
        return $problem['status'] === Problem::STATUS_OPEN && $problem['target'] === Problem::TARGET_FIGMA;
    }

    // Pre:  none
    // Post: posts every problem of the dossier as one comment
    public function deliver(Dossier $dossier): Delivery
    {
        return new Delivery(null, array_fill_keys(array_column($dossier->problems, 'id'), 'comment-1'));
    }
}

describe('the board', function () {
    it('lists the Figma file of the imports with the count of each station and its items, the imports by handle', function () {
        [$api, $line] = fl_ln_api();
        fl_ln_checked($line);
        $files = $api->files();
        $file = $files[0];
        $entries = array_column($file['items'], null, 'handle')[FL_LN_HANDLE];

        expect($files)->toHaveCount(1)
            ->and(array_slice($file, 0, 3))->toBe(['fileKey' => FL_LN_FILE, 'name' => 'Fields Library — Editor style guide', 'imported' => true])
            ->and($file['counts'])->toBe(['design' => 0, 'ready' => 0, 'check' => 8, 'review' => 0, 'ok' => 0])
            ->and(array_column($file['items'], 'handle'))->toBe(['home-closing-cta', 'home-code', 'home-entries', 'home-footer', 'home-header', 'home-hero', 'home-nav', 'home-teaser'])
            ->and($entries)->toBe([
                'fileKey' => FL_LN_FILE,
                'nodeId' => FL_LN_NODE,
                'name' => 'Entries showcase',
                'handle' => FL_LN_HANDLE,
                'imported' => true,
                'station' => 'check',
                'openProblems' => 14,
                'figmaStatus' => null,
                'figmaSyncedAt' => null,
                'review' => '/admin/fields-library/imports/' . FL_LN_FILE . '/home-entries/review',
                'commands' => [],
            ]);
    });

    it('answers one file\'s board, and 404 for a file nothing of which is on the line', function () {
        [$api] = fl_ln_api();
        [$status, $body] = fl_la_sent($api->file(FL_LN_FILE));
        [$missingStatus, $missing] = fl_la_sent($api->file('NoSuchFile0'));

        expect($status)->toBe(200)
            ->and($body['data']['items'])->toHaveCount(8)
            ->and($missingStatus)->toBe(404)
            ->and($missing['errors'][0])->toMatchArray(['path' => 'fileKey', 'code' => 'not_found']);
    });

    it('lists a file only the line holds after the imported ones, named by none, its sets with the commands that import them', function () {
        [$api, $line] = fl_ln_api();
        $line->recordSync('OtherFile9', ['nodeId' => '5:1', 'name' => 'Kit / Feature split', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1], false);
        $files = $api->files();

        expect(array_column($files, 'fileKey'))->toBe([FL_LN_FILE, 'OtherFile9'])
            ->and($files[1]['name'])->toBeNull()
            ->and($files[1]['imported'])->toBeFalse()
            ->and($files[1]['counts'])->toBe(['design' => 0, 'ready' => 1, 'check' => 0, 'review' => 0, 'ok' => 0])
            ->and($files[1]['items'][0])->toMatchArray([
                'handle' => null,
                'imported' => false,
                'station' => 'ready',
                'figmaStatus' => 'ready',
                'review' => '/admin/fields-library/imports/OtherFile9/5-1/review',
                'commands' => ImportSteps::sequence('OtherFile9', '5:1', 'feature-split'),
            ])
            ->and(fl_la_sent($api->file('OtherFile9'))[0])->toBe(200);
    });
});

describe('an item', function () {
    it('shows an import with its problems and their links, its counts, history, channels, links and nodes', function () {
        [$api, $line] = fl_ln_api();
        fl_ln_checked($line);
        [$status, $body] = fl_la_sent($api->item(FL_LN_FILE, FL_LN_NODE));
        $view = $body['data'];
        $title = array_values(array_filter($view['problems'], static fn (array $p): bool => $p['code'] === 'fidelity.box.off' && $p['cmsNode'] === 'title'))[0];

        expect($status)->toBe(200)
            ->and($view['ref'])->toBe(['fileKey' => FL_LN_FILE, 'nodeId' => FL_LN_NODE, 'name' => 'Entries showcase', 'handle' => FL_LN_HANDLE, 'imported' => true, 'importHash' => fl_ln_catalog()->sourceOf(FL_LN_HANDLE)['fingerprint'], 'buildHash' => fl_ln_build_hash()])
            ->and($view['station'])->toBe('check')
            ->and($view['counts'])->toBe(['open' => 14, 'sent' => 0, 'resolved' => 0, 'dismissed' => 0])
            ->and($view['problems'])->toHaveCount(14)
            ->and($title['nodeLabel'])->toBe('Title')
            ->and($title['figmaUrl'])->toBe('https://www.figma.com/design/' . FL_LN_FILE . '?node-id=' . rawurlencode(str_replace(':', '-', $title['figmaNodeId'])))
            ->and($title['editorUrl'])->toBe('/admin/fields-library/imports/' . FL_LN_FILE . '/home-entries/' . Places::defaultPresetUid(FL_LN_HANDLE) . '?node=title&breakpoint=' . $title['breakpoint'])
            ->and($title['breakpoint'])->toBe('lg')
            ->and(array_column($view['history'], 'type'))->toBe(['checked'])
            ->and($view['channels'])->toBe([['key' => 'report', 'takes' => 14, 'resends' => null]])
            ->and($view['links'])->toBe([
                'figma' => 'https://www.figma.com/design/' . FL_LN_FILE . '?node-id=93-38',
                'file' => '/admin/fields-library/imports/' . FL_LN_FILE,
                'grid' => '/admin/fields-library/imports/' . FL_LN_FILE . '/home-entries',
                'editor' => '/admin/fields-library/imports/' . FL_LN_FILE . '/home-entries/' . Places::defaultPresetUid(FL_LN_HANDLE),
                'review' => '/admin/fields-library/imports/' . FL_LN_FILE . '/home-entries/review',
            ])
            ->and(array_column($view['nodes'], 'id'))->toBe(['section', 'container', 'headingRow', 'heading', 'subtitle', 'demoPanel', 'productDemo', 'articles', 'article', 'title', 'paragraph'])
            ->and($view['nodes'][9])->toBe(['id' => 'title', 'label' => 'Title'])
            ->and($view['breakpoints'])->toBe(['base', 'sm', 'md', 'lg', 'xl'])
            ->and($view['commands'])->toBe([]);
    });

    it('lists the Brand\'s edits of the import\'s Figma file as notes, and none for an item of another file', function () {
        $edit = ['key' => 'color:primary-500', 'kind' => 'color', 'slug' => 'primary-500', 'field' => null, 'figma' => '#112233', 'brand' => '#445566'];
        [$api, $line] = fl_ln_api(null, null, true, null, null, null, static fn (string $fileKey): ?array => $fileKey === FL_LN_FILE ? [$edit] : null);
        $line->recordSync('OtherFile9', ['nodeId' => '5:1', 'name' => 'Kit / Feature split', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1], false);

        expect($api->item(FL_LN_FILE, FL_LN_NODE)->data['brandEdits'])->toBe([$edit])
            ->and($api->item('OtherFile9', '5:1')->data['brandEdits'])->toBe([])
            ->and(fl_ln_api()[0]->item(FL_LN_FILE, FL_LN_NODE)->data['brandEdits'])->toBe([]);
    });

    it('shows an import nobody touched yet, with no item row and nothing to fix', function () {
        [$api] = fl_ln_api();
        $view = $api->item(FL_LN_FILE, '92:30')->data;

        expect($view['ref']['handle'])->toBe('home-hero')
            ->and($view['item'])->toBeNull()
            ->and($view['station'])->toBe('check')
            ->and($view['problems'])->toBe([])
            ->and($view['history'])->toBe([])
            ->and($view['channels'])->toBe([['key' => 'report', 'takes' => 0, 'resends' => null]]);
    });

    it('shows a set the line holds that is not imported, with the commands that import it and no node to name', function () {
        [$api, $line] = fl_ln_api();
        $line->recordSync(FL_LN_FILE, ['nodeId' => '3000:1', 'name' => 'Testimonials', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1], false);
        $view = $api->item(FL_LN_FILE, '3000:1')->data;

        expect($view['ref'])->toBe(['fileKey' => FL_LN_FILE, 'nodeId' => '3000:1', 'name' => 'Testimonials', 'handle' => null, 'imported' => false, 'importHash' => null, 'buildHash' => null])
            ->and($view['station'])->toBe('ready')
            ->and($view['links']['grid'])->toBeNull()
            ->and($view['links']['editor'])->toBeNull()
            ->and($view['links']['review'])->toBe('/admin/fields-library/imports/' . FL_LN_FILE . '/3000-1/review')
            ->and($view['nodes'])->toBe([])
            ->and($view['commands'][1])->toBe('php craft fields-library/figma/import ' . FL_LN_FILE . '/3000:1 --handle=testimonials')
            ->and(array_column($view['history'], 'type'))->toBe(['synced']);
    });

    it('answers 404 for a node neither a package nor the line has, and for a component that does not import the node', function () {
        [$api] = fl_ln_api();

        expect(fl_la_sent($api->item(FL_LN_FILE, '9:9'))[0])->toBe(404)
            ->and(fl_la_sent($api->item(FL_LN_FILE, '9:9'))[1]['errors'][0]['path'])->toBe('node')
            ->and(fl_la_sent($api->item(FL_LN_FILE, FL_LN_NODE, 'home-hero'))[0])->toBe(404)
            ->and(fl_la_sent($api->item(FL_LN_FILE, FL_LN_NODE, FL_LN_HANDLE))[0])->toBe(200)
            ->and(fl_la_sent($api->item('OtherFile9', FL_LN_NODE))[0])->toBe(404);
    });
});

describe('a letter-case variant of a file key (SECURITY-REVIEW-2026-11.md F19)', function () {
    it('is another file to the line: forget answers not_found and deletes nothing, and sync calls no Figma, over tables that compare letter case aside', function () {
        $tables = new \celo4ever\fieldslibrary\tests\Line\Support\MemoryTables(true);
        [$api, $line] = fl_ln_api($tables);
        fl_ln_checked($line);
        $rows = [count($tables->of(LineStore::ITEMS)), count($tables->of(LineStore::PROBLEMS)), count($tables->of(LineStore::EVENTS))];
        $variant = strtolower(FL_LN_FILE);
        $flipped = (string) preg_replace_callback('/[A-Za-z]/', static fn (array $m): string => ctype_upper($m[0]) ? strtolower($m[0]) : strtoupper($m[0]), FL_LN_FILE, 1);
        $called = false;

        expect(fl_la_sent($api->forget($variant, true))[0])->toBe(404)
            ->and(fl_la_sent($api->forget($flipped, true))[0])->toBe(404)
            ->and(fl_la_sent($api->sync($variant, static function () use (&$called) {
                $called = true;

                return fl_ln_sync_source();
            }, 7))[0])->toBe(404)
            ->and($called)->toBeFalse()
            ->and([count($tables->of(LineStore::ITEMS)), count($tables->of(LineStore::PROBLEMS)), count($tables->of(LineStore::EVENTS))])->toBe($rows)
            ->and(fl_la_sent($api->forget(FL_LN_FILE, true))[1]['errors'][0]['code'])->toBe(LineApi::E_IMPORTED);
    });
});

describe('a verdict', function () {
    it('judges the import the page reviewed: a stale or missing fingerprint answers 409, recording nothing and linking nothing in Figma (SECURITY-REVIEW-2026-11.md F10)', function () {
        $figma = new FlLfDevResources();
        [$api, $line, $tables] = fl_ln_api(null, null, true, new \celo4ever\fieldslibrary\line\channels\DevResourceLink($figma));
        $events = count($tables->of(LineStore::EVENTS));
        [$stale, $staleBody] = fl_la_sent($api->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => FL_FP_9, 'verdict' => 'ok'], 7));
        [$missing] = fl_la_sent($api->verdict(FL_LN_FILE, FL_LN_NODE, null, ['verdict' => 'ok'], 7));

        expect([$stale, $missing])->toBe([409, 409])
            ->and($staleBody['errors'][0]['path'])->toBe('buildHash')
            ->and($tables->of(LineStore::ITEMS)[0]['verdict'] ?? null)->toBeNull()
            ->and($tables->of(LineStore::EVENTS))->toHaveCount($events)
            ->and($figma->calls)->toBe([]);

        [$current] = fl_la_sent($api->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'ok'], 7));

        expect($current)->toBe(200)
            ->and(array_filter($figma->calls, static fn (string $call): bool => str_starts_with($call, 'post ')))->not->toBe([]);
    });

    it('refuses Ok while a problem is open or sent, 409 with those problems, writing nothing', function () {
        [$api, $line, $tables] = fl_ln_api();
        fl_ln_checked($line);
        $events = count($tables->of(LineStore::EVENTS));
        [$status, $body] = fl_la_sent($api->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'ok'], 7));

        expect($status)->toBe(409)
            ->and($body['errors'][0])->toMatchArray(['path' => 'verdict', 'code' => Line::E_UNRESOLVED])
            ->and($body['data']['problems'])->toHaveCount(14)
            ->and($tables->of(LineStore::EVENTS))->toHaveCount($events)
            ->and($tables->of(LineStore::ITEMS)[0]['verdict'] ?? null)->toBeNull();
    });

    it('gives Needs changes with a note, by the CP user, and answers the item now at Review', function () {
        [$api, $line] = fl_ln_api();
        fl_ln_checked($line);
        [$status, $body] = fl_la_sent($api->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'review', 'note' => '  The cards overlap at lg.  '], 7));
        $view = $body['data']['view'];
        $event = end($view['history']);

        expect($status)->toBe(200)
            ->and($body['data']['result'])->toMatchArray(['verdict' => 'review', 'note' => 'The cards overlap at lg.', 'verdictBy' => 7, 'station' => 'review'])
            ->and($view['station'])->toBe('review')
            ->and($view['item']['verdict'])->toBe('review')
            ->and($event)->toMatchArray(['type' => 'verdict', 'userId' => 7, 'userName' => 'Ada Lovelace'])
            ->and($event['data']['note'])->toBe('The cards overlap at lg.');
    });

    it('gives Ok once every problem is resolved or dismissed', function () {
        [$api, $line] = fl_ln_api();
        fl_ln_checked($line);
        foreach ($line->problems($line->item(fl_la_ref())['id']) as $i => $problem) {
            $api->closeProblem(FL_LN_FILE, FL_LN_NODE, null, $problem['id'], ['status' => $i % 2 === 0 ? 'resolved' : 'dismissed'], 7);
        }
        [$status, $body] = fl_la_sent($api->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'ok'], 7));

        expect($status)->toBe(200)
            ->and($body['data']['view']['station'])->toBe('ok')
            ->and($body['data']['view']['counts'])->toBe(['open' => 0, 'sent' => 0, 'resolved' => 7, 'dismissed' => 7]);
    });

    it('refuses a verdict on a set not imported (409), an unknown verdict, a note too long or a body that is no object (400)', function () {
        [$api, $line] = fl_ln_api();
        $line->recordSync(FL_LN_FILE, ['nodeId' => '3000:1', 'name' => 'Testimonials', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1], false);

        expect(fl_la_sent($api->verdict(FL_LN_FILE, '3000:1', null, ['verdict' => 'ok'], 7))[0])->toBe(409)
            ->and(fl_la_sent($api->verdict(FL_LN_FILE, '3000:1', null, ['verdict' => 'ok'], 7))[1]['errors'][0]['code'])->toBe(Line::E_NOT_IMPORTED)
            ->and(fl_la_sent($api->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'maybe'], 7))[0])->toBe(400)
            ->and(fl_la_sent($api->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'review', 'note' => str_repeat('x', Problem::MESSAGE_MAX + 1)], 7))[1]['errors'][0]['path'])->toBe('note')
            ->and(fl_la_sent($api->verdict(FL_LN_FILE, FL_LN_NODE, null, 'ok', 7))[0])->toBe(400)
            ->and(fl_la_sent($api->verdict(FL_LN_FILE, '9:9', null, ['verdict' => 'ok'], 7))[0])->toBe(404);
    });
});

describe('a person\'s problems', function () {
    it('adds one on a node at a breakpoint: its Figma layer the node\'s there, its preset the default, by the CP user', function () {
        [$api] = fl_ln_api();
        [$status, $body] = fl_la_sent($api->addProblem(FL_LN_FILE, FL_LN_NODE, null, ['message' => ' The title wraps too early. ', 'target' => 'preset', 'node' => 'title', 'breakpoint' => 'lg'], 7));
        $problem = $body['data']['result'];
        $structure = fl_ln_fixture()[0];
        $title = array_column($structure['nodes'], null, 'id')['title'];

        expect($status)->toBe(200)
            ->and($problem)->toMatchArray([
                'source' => 'manual',
                'message' => 'The title wraps too early.',
                'target' => 'preset',
                'cmsNode' => 'title',
                'breakpoint' => 'lg',
                'figmaNodeId' => Places::pick($title['figmaId'], 'lg'),
                'presetUid' => Places::defaultPresetUid(FL_LN_HANDLE),
                'status' => 'open',
                'createdBy' => 7,
            ])
            ->and($body['data']['view']['problems'][0]['nodeLabel'])->toBe('Title')
            ->and(end($body['data']['view']['history'])['data'])->toBe(['action' => 'added', 'problem' => $problem['id'], 'target' => 'preset']);
    });

    it('adds one on the whole component, and on a set not imported only without a node', function () {
        [$api, $line] = fl_ln_api();
        $line->recordSync(FL_LN_FILE, ['nodeId' => '3000:1', 'name' => 'Testimonials', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1], false);
        $whole = $api->addProblem(FL_LN_FILE, FL_LN_NODE, null, ['message' => 'Too dark overall.', 'target' => 'figma', 'node' => ''], 7);
        $set = $api->addProblem(FL_LN_FILE, '3000:1', null, ['message' => 'The quotes need a Mobile version.', 'target' => 'figma'], 7);
        [$status, $body] = fl_la_sent($api->addProblem(FL_LN_FILE, '3000:1', null, ['message' => 'x', 'target' => 'figma', 'node' => 'title'], 7));

        expect($whole->data['result'])->toMatchArray(['cmsNode' => null, 'figmaNodeId' => null, 'presetUid' => null])
            ->and($set->data['result'])->toMatchArray(['cmsNode' => null, 'presetUid' => null, 'target' => 'figma'])
            ->and($set->data['view']['station'])->toBe('ready')
            ->and($status)->toBe(400)
            ->and($body['errors'][0])->toMatchArray(['path' => 'node', 'code' => 'invalid_value']);
    });

    it('refuses an empty message, an unknown target, node or breakpoint, writing nothing', function () {
        [$api, , $tables] = fl_ln_api();
        $cases = [
            ['message' => '  ', 'target' => 'figma'],
            ['message' => 'x', 'target' => 'designer'],
            ['message' => 'x', 'target' => 'figma', 'node' => 'ghost'],
            ['message' => 'x', 'target' => 'figma', 'node' => 5],
            ['message' => 'x', 'target' => 'figma', 'breakpoint' => '2xl'],
            ['message' => 'x', 'target' => 'figma', 'breakpoint' => 3],
        ];
        $answers = array_map(static fn (array $body): array => fl_la_sent($api->addProblem(FL_LN_FILE, FL_LN_NODE, null, $body, 7)), $cases);

        expect(array_column($answers, 0))->toBe([400, 400, 400, 400, 400, 400])
            ->and(array_map(static fn (array $a): string => $a[1]['errors'][0]['path'], $answers))->toBe(['message', 'target', 'node', 'node', 'breakpoint', 'breakpoint'])
            ->and($tables->of(LineStore::PROBLEMS))->toBe([]);
    });

    it('moves one to another target and records it; refuses an unknown target or problem', function () {
        [$api, $line] = fl_ln_api();
        fl_ln_checked($line);
        $id = fl_la_problem($line, 'fidelity.box.off');
        [$status, $body] = fl_la_sent($api->moveProblem(FL_LN_FILE, FL_LN_NODE, null, $id, ['target' => 'preset'], 7));

        expect($status)->toBe(200)
            ->and($body['data']['result']['target'])->toBe('preset')
            ->and(end($body['data']['view']['history']))->toMatchArray(['type' => 'problem', 'userId' => 7, 'data' => ['action' => 'moved', 'problem' => $id, 'from' => 'importer', 'to' => 'preset']])
            ->and(fl_la_sent($api->moveProblem(FL_LN_FILE, FL_LN_NODE, null, $id, ['target' => 'nowhere'], 7))[0])->toBe(400)
            ->and(fl_la_sent($api->moveProblem(FL_LN_FILE, FL_LN_NODE, null, 999, ['target' => 'figma'], 7))[0])->toBe(404)
            ->and(fl_la_sent($api->moveProblem(FL_LN_FILE, FL_LN_NODE, null, $id, null, 7))[0])->toBe(400);
    });

    it('resolves and dismisses one, by the CP user; refuses another status or a problem of another item', function () {
        [$api, $line] = fl_ln_api();
        fl_ln_checked($line);
        $off = fl_la_problem($line, 'fidelity.box.off');
        $range = fl_la_problem($line, 'range.overflow');
        $resolved = $api->closeProblem(FL_LN_FILE, FL_LN_NODE, null, $off, ['status' => 'resolved'], 7);
        $dismissed = $api->closeProblem(FL_LN_FILE, FL_LN_NODE, null, $range, ['status' => 'dismissed'], 7);
        $hero = $api->addProblem(FL_LN_FILE, '92:30', null, ['message' => 'Hero', 'target' => 'figma'], 7)->data['result']['id'];

        expect($resolved->data['result'])->toMatchArray(['status' => 'resolved', 'resolvedBy' => 7])
            ->and($dismissed->data['result']['status'])->toBe('dismissed')
            ->and($dismissed->data['view']['counts'])->toBe(['open' => 12, 'sent' => 0, 'resolved' => 1, 'dismissed' => 1])
            ->and(fl_la_sent($api->closeProblem(FL_LN_FILE, FL_LN_NODE, null, $off, ['status' => 'open'], 7))[0])->toBe(400)
            ->and(fl_la_sent($api->closeProblem(FL_LN_FILE, FL_LN_NODE, null, $hero, ['status' => 'resolved'], 7))[0])->toBe(404);
    });
});

describe('a delivery', function () {
    it('gives the report\'s Markdown and sends nothing', function () {
        [$api, $line] = fl_ln_api();
        fl_ln_checked($line);
        [$status, $body] = fl_la_sent($api->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'report'], 7));
        $result = $body['data']['result'];

        expect($status)->toBe(200)
            ->and($result['channel'])->toBe('report')
            ->and($result['posted'])->toBe([])
            ->and($result['output'])->toStartWith("# Import review: “Entries showcase” (home-entries)\n")
            ->and($result['output'])->toContain('- Problems to fix: 14 (14 open, 0 sent)')
            ->and($body['data']['view']['counts']['sent'])->toBe(0);
    });

    it('sends through a channel the registry holds, which makes what it posted sent; refuses one it lacks', function () {
        [$api, $line] = fl_ln_api(null, (new Channels(new ReportChannel()))->with(new FlLaFigmaChannel()));
        fl_ln_checked($line);
        $before = $api->item(FL_LN_FILE, FL_LN_NODE)->data;
        [$status, $body] = fl_la_sent($api->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'figma'], 7));
        [$refused, $refusal] = fl_la_sent(fl_ln_api()[0]->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'figma'], 7));

        expect($before['channels'])->toBe([['key' => 'report', 'takes' => 14, 'resends' => null], ['key' => 'figma', 'takes' => 4, 'resends' => null]])
            ->and($status)->toBe(200)
            ->and($body['data']['result'])->toMatchArray(['channel' => 'figma', 'output' => null])
            ->and($body['data']['result']['posted'])->toHaveCount(4)
            ->and($body['data']['view']['counts'])->toBe(['open' => 10, 'sent' => 4, 'resolved' => 0, 'dismissed' => 0])
            ->and($body['data']['view']['channels'][1])->toBe(['key' => 'figma', 'takes' => 0, 'resends' => null])
            ->and(end($body['data']['view']['history']))->toMatchArray(['type' => 'sent', 'userId' => 7])
            ->and($refused)->toBe(404)
            ->and($refusal['errors'][0])->toBe(['path' => 'channel', 'code' => 'not_found', 'message' => 'No channel "figma" delivers on this site: the available ones are report.']);
    });
});

describe('a sync', function () {
    it('reads the file\'s marks and fingerprints over Figma, records them by the CP user and answers the board', function () {
        [$api, , $tables] = fl_ln_api();
        $source = fl_ln_sync_source();
        [$status, $body] = fl_la_sent($api->sync(FL_LN_FILE, static fn () => $source, 7));
        $sync = $body['data']['sync'];
        $file = $body['data']['file'];
        $rows = array_column($file['items'], null, 'nodeId');

        expect($status)->toBe(200)
            ->and(array_column($source->calls, 0))->toBe(['file', 'nodes', 'nodes'])
            ->and(max(array_map('count', array_column(array_slice($source->calls, 1), 2))))->toBeLessThanOrEqual(FigmaSync::CHUNK)
            ->and($sync)->toMatchArray(['fileKey' => FL_LN_FILE, 'fileName' => 'Fields Library — Editor style guide', 'version' => '2413', 'lastModified' => '2026-10-23T09:00:00Z', 'sets' => 13, 'calls' => 3])
            ->and($sync['warnings'])->toBe([['nodeId' => '92:30', 'name' => 'Hero', 'code' => 'sync.set.missing', 'message' => 'The file has no node 92:30: it was deleted, or moved to another file.']])
            ->and($file['counts'])->toBe(['design' => 7, 'ready' => 3, 'check' => 1, 'review' => 0, 'ok' => 0])
            ->and(array_keys($rows))->not->toContain('3000:2', '3000:3')
            ->and($rows['3000:1'])->toMatchArray(['name' => 'Testimonials', 'imported' => false, 'station' => 'ready', 'figmaStatus' => 'ready'])
            ->and($rows[FL_LN_NODE])->toMatchArray(['station' => 'design', 'figmaStatus' => 'none'])
            ->and(array_unique(array_column($tables->of(LineStore::EVENTS), 'userId')))->toBe([7])
            ->and(array_unique(array_column($tables->of(LineStore::EVENTS), 'type')))->toBe(['synced']);
    });

    it('reads the fingerprint of a set the line holds though nothing imports or marks it, and of no set it does not keep (SECURITY-REVIEW-2026-11.md F20)', function () {
        [$api, , $tables] = fl_ln_api();
        $tables->store()->insertItem(['fileKey' => FL_LN_FILE, 'nodeId' => '3000:2', 'name' => 'Draft', 'figmaStatus' => 'ready', 'figmaHash' => null, 'verdict' => null, 'verdictHash' => null, 'note' => null]);
        $source = fl_ln_sync_source();
        [$status] = fl_la_sent($api->sync(FL_LN_FILE, static fn () => $source, 7));
        $asked = array_merge(...array_column(array_values(array_filter($source->calls, static fn (array $call): bool => $call[0] === 'nodes')), 2));
        $draft = array_values(array_filter($tables->of(LineStore::ITEMS), static fn (array $row): bool => $row['nodeId'] === '3000:2'))[0];

        expect($status)->toBe(200)
            ->and($asked)->toContain('3000:1', '3000:2', FL_LN_NODE)
            ->and($asked)->not->toContain('3000:3')
            ->and($draft['figmaStatus'])->toBe('none')
            ->and($draft['figmaHash'])->toBeString();
    });

    it('refuses a key that is no file key (400), a site with no Figma token (503) and a file Figma refuses (502), writing nothing', function () {
        [$api, , $tables] = fl_ln_api();
        $noToken = static fn () => throw new RuntimeException('FIGMA_TOKEN is not set: add a Figma personal access token (File content: Read) to the site .env.');
        [$bad, $badBody] = fl_la_sent($api->sync('not/a key', static fn () => fl_ln_sync_source(), 7));
        [$token, $tokenBody] = fl_la_sent($api->sync(FL_LN_FILE, $noToken, 7));
        [$refused, $refusedBody] = fl_la_sent($api->sync(FL_LN_FILE, static fn () => new FlFgSource([], [], 'Elsewhere1'), 7));

        expect([$bad, $token, $refused])->toBe([400, 503, 502])
            ->and($badBody['errors'][0]['path'])->toBe('fileKey')
            ->and($tokenBody['errors'][0])->toMatchArray(['code' => LineApi::E_FIGMA_UNAVAILABLE, 'message' => 'FIGMA_TOKEN is not set: add a Figma personal access token (File content: Read) to the site .env.'])
            ->and($refusedBody['errors'][0])->toBe(['path' => 'fileKey', 'code' => LineApi::E_FIGMA_REFUSED, 'message' => 'Figma has no file ' . FL_LN_FILE . ' (404).'])
            ->and($tables->of(LineStore::ITEMS))->toBe([]);
    });

    it('says whether a sync Figma failed is worth trying again: its Retry-After, or 0, for a failure that passes (a 429, a 5xx, no answer), none for one that stays (F17)', function () {
        [$api] = fl_ln_api();
        $failing = static fn (\RuntimeException $failure): \celo4ever\fieldslibrary\figma\extract\FigmaSource => new class ($failure) implements \celo4ever\fieldslibrary\figma\extract\FigmaSource {
            // Pre:  none
            // Post: every read throws $failure
            public function __construct(private readonly \RuntimeException $failure)
            {
            }

            public function nodes(string $fileKey, array $ids): array
            {
                throw $this->failure;
            }

            public function images(string $fileKey, array $ids, float $scale): array
            {
                throw $this->failure;
            }

            public function svgs(string $fileKey, array $ids): array
            {
                throw $this->failure;
            }

            public function fills(string $fileKey, array $refs): array
            {
                throw $this->failure;
            }

            public function file(string $fileKey, int $depth): array
            {
                throw $this->failure;
            }
        };
        $refusal = static fn (int $status, ?int $retryAfter = null): \celo4ever\fieldslibrary\figma\extract\FigmaRefusal => new \celo4ever\fieldslibrary\figma\extract\FigmaRefusal("Figma answered {$status}.", $status, 'file_content:read', $retryAfter);
        $said = static fn (\celo4ever\fieldslibrary\presets\Outcome $outcome): mixed => is_array($outcome->data) && array_key_exists('retry', $outcome->data) ? $outcome->data['retry'] : 'absent';
        $retry = static fn (\RuntimeException $failure): mixed => $said($api->sync(FL_LN_FILE, static fn () => $failing($failure), 7));
        $noAnswer = new \RuntimeException('Figma API request on the file ' . FL_LN_FILE . ' failed: cURL error 28.', 0, new \GuzzleHttp\Exception\ConnectException('cURL error 28', new \GuzzleHttp\Psr7\Request('GET', 'https://api.figma.com/v1/files/' . FL_LN_FILE)));

        expect([$retry($refusal(429, 30)), $retry($refusal(429)), $retry($refusal(503)), $retry($noAnswer)])->toBe([30, 0, 0, 0])
            ->and([$retry($refusal(403)), $retry($refusal(404)), $retry(new \celo4ever\fieldslibrary\figma\extract\FigmaTooLarge('Too large.')), $retry(new \RuntimeException('Figma answered the file without its document.'))])->toBe([null, null, null, null])
            ->and($said($api->sync(FL_LN_FILE, static fn () => throw new \RuntimeException('FIGMA_TOKEN is not set.'), 7)))->toBeNull();
    });

    it('reads only the site\'s files: one no import comes from and the line holds nothing of is refused (404), Figma not asked', function () {
        [$api, , $tables] = fl_ln_api();
        $source = fl_ln_sync_source();
        [$unknown, $unknownBody] = fl_la_sent($api->sync('ForeignTeamFile9', static fn () => $source, 7));
        $tables->store()->insertItem(['fileKey' => 'Held1', 'nodeId' => '1:2', 'name' => 'Card', 'figmaStatus' => 'ready', 'figmaHash' => null, 'verdict' => null, 'verdictHash' => null, 'note' => null]);
        [$held] = fl_la_sent($api->sync('Held1', static fn () => new FlFgSource([], [], 'Held1'), 7));

        expect($unknown)->toBe(404)
            ->and($unknownBody['errors'][0])->toBe(['path' => 'fileKey', 'code' => 'not_found', 'message' => 'No import comes from the Figma file ForeignTeamFile9 and the line holds nothing of it: start watching it from the console, php craft fields-library/figma/sync ForeignTeamFile9.'])
            ->and($source->calls)->toBe([])
            ->and($held)->toBe(200)
            ->and(count($tables->of(LineStore::ITEMS)))->toBe(1);
    });
});

describe('without the line\'s tables', function () {
    it('refuses every write 503, writing nothing, and still reads the board', function () {
        [$api, , $tables] = fl_ln_api(null, null, false);
        $answers = [
            $api->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'review'], 7),
            $api->addProblem(FL_LN_FILE, FL_LN_NODE, null, ['message' => 'x', 'target' => 'figma'], 7),
            $api->moveProblem(FL_LN_FILE, FL_LN_NODE, null, 1, ['target' => 'figma'], 7),
            $api->closeProblem(FL_LN_FILE, FL_LN_NODE, null, 1, ['status' => 'resolved'], 7),
            $api->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'report'], 7),
            $api->sync(FL_LN_FILE, static fn () => fl_ln_sync_source(), 7),
        ];

        expect(array_map(static fn ($o): int => fl_la_sent($o)[0], $answers))->toBe([503, 503, 503, 503, 503, 503])
            ->and(array_unique(array_map(static fn ($o): string => $o->errors[0]['code'], $answers)))->toBe([LineApi::E_UNAVAILABLE])
            ->and($tables->of(LineStore::ITEMS))->toBe([])
            ->and($api->files()[0]['counts']['check'])->toBe(8);
    });
});

describe('the gate', function () {
    it('lets the line\'s actions run while read-only, its writes only on POST, and none without the plugin permission', function () {
        foreach (['line-sync', 'line-verdict', 'line-problem', 'line-move', 'line-close', 'line-deliver'] as $action) {
            expect(ApiEnvelope::gate($action, true, true, false))->toBeNull()
                ->and(ApiEnvelope::gate($action, false, true, true)['status'])->toBe(405)
                ->and(ApiEnvelope::gate($action, true, false, true)['status'])->toBe(403);
        }
        foreach (['line-files', 'line-file', 'line-item'] as $action) {
            expect(ApiEnvelope::gate($action, false, true, false))->toBeNull();
        }
    });
});

describe('the channel registry', function () {
    it('holds the report on this site, in order, and takes a channel more or one replaced', function () {
        $figma = new FlLaFigmaChannel();
        $site = Channels::craft(static fn (): ?string => null);
        $more = $site->with($figma);

        expect($site->keys())->toBe(['report'])
            ->and($site->has('figma'))->toBeFalse()
            ->and($site->get('figma'))->toBeNull()
            ->and($site->get('report'))->toBeInstanceOf(ReportChannel::class)
            ->and($more->keys())->toBe(['report', 'figma'])
            ->and($more->get('figma'))->toBe($figma)
            ->and($more->with(new ReportChannel())->keys())->toBe(['report', 'figma'])
            ->and(array_map(static fn (Channel $c): string => $c->key(), $more->all()))->toBe(['report', 'figma']);
    });
});

describe('the board rows\' commands', function () {
    it('check the project, import the set by the handle a pull gives it by default, then install it', function () {
        expect(LineApi::importCommands('Kit2File', '12:34', 'Kit / Feature split'))->toBe([
            'php craft fields-library/figma/doctor Kit2File/12:34',
            'php craft fields-library/figma/import Kit2File/12:34 --handle=feature-split',
            'php craft db/backup',
            'php craft up',
            'php craft project-config/diff',
            'php craft fields-library/css/export',
            "npm run build   # the site's front-end build",
            'php craft fields-library/css/verify',
        ])
            ->and(LineApi::importCommands('Kit2File', '12:34', null)[1])->toBe('php craft fields-library/figma/import Kit2File/12:34 --handle=component')
            ->and(LineApi::filesOf([], ImportCatalog::build([]), fl_ln_cp_url()))->toBe([]);
    });
});

describe('forgetting a Figma file', function () {
    it('takes off the line a file no import comes from, its items with their problems and history, and leaves the others', function () {
        [$api, $line, $tables] = fl_ln_api();
        $line->verdict(fl_la_ref(), 'ok', null, null);
        $line->addProblem(fl_la_ref(), 'The kept one.', 'preset', null, null, null, null, 7);
        $line->recordSync('OtherFile9', ['nodeId' => '5:1', 'name' => 'Kit / Feature split', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1], false);
        $line->recordSync('OtherFile9', ['nodeId' => '5:2', 'name' => 'Kit / Tags', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1], false);
        $other = array_column(array_filter($tables->of(LineStore::ITEMS), static fn (array $item): bool => $item['fileKey'] === 'OtherFile9'), 'id');
        $line->addProblem(new ItemRef('OtherFile9', '5:1', 'Kit / Feature split'), 'The gap is off.', 'figma', null, null, null, null, 7);
        $events = count(array_filter($tables->of(LineStore::EVENTS), static fn (array $event): bool => in_array($event['itemId'], $other, true)));
        $rows = $tables->rows;
        [, $dry] = fl_la_sent($api->forget('OtherFile9', true, true));
        $untouched = $tables->rows === $rows;
        [$status, $body] = fl_la_sent($api->forget('OtherFile9', true));

        expect([$dry['data'], $untouched])->toBe([['fileKey' => 'OtherFile9', 'items' => 2, 'problems' => 1, 'events' => $events], true])
            ->and($status)->toBe(200)
            ->and($body['data'])->toBe(['fileKey' => 'OtherFile9', 'items' => 2, 'problems' => 1, 'events' => $events])
            ->and(array_unique(array_column($tables->of(LineStore::ITEMS), 'fileKey')))->toBe([FL_LN_FILE])
            ->and(array_filter($tables->of(LineStore::PROBLEMS), static fn (array $p): bool => in_array($p['itemId'], $other, true)))->toBe([])
            ->and(array_filter($tables->of(LineStore::EVENTS), static fn (array $e): bool => in_array($e['itemId'], $other, true)))->toBe([])
            ->and(array_column($tables->of(LineStore::PROBLEMS), 'message'))->toBe(['The kept one.'])
            ->and($tables->of(LineStore::EVENTS))->not->toBe([])
            ->and(array_column($api->files(), 'fileKey'))->toBe([FL_LN_FILE]);
    });

    it('refuses a file a component is still imported from, one the line holds nothing of, and a user who is not an admin', function () {
        [$api, $line, $tables] = fl_ln_api();
        $line->recordSync('OtherFile9', ['nodeId' => '5:1', 'name' => 'Kit / Feature split', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1], false);
        $line->verdict(fl_la_ref(), 'ok', null, null);
        $items = $tables->of(LineStore::ITEMS);
        [$importedStatus, $imported] = fl_la_sent($api->forget(FL_LN_FILE, true));
        [$unknownStatus, $unknown] = fl_la_sent($api->forget('NoSuchFile0', true));
        [$editorStatus] = fl_la_sent($api->forget('OtherFile9', false));
        [$badStatus] = fl_la_sent($api->forget('not a key!', true));

        expect([$importedStatus, $imported['errors'][0]['code']])->toBe([409, 'imported'])
            ->and($imported['errors'][0]['message'])->toContain('figma/remove')
            ->and([$unknownStatus, $unknown['errors'][0]['code']])->toBe([404, 'not_found'])
            ->and($editorStatus)->toBe(403)
            ->and($badStatus)->toBe(400)
            ->and($tables->of(LineStore::ITEMS))->toBe($items);
    });

    it('refuses a file a package on disk still imports from, though its manifest left the catalogue, and while a lock cannot be read', function () {
        $root = fl_fg_temp();
        mkdir("{$root}/kit-hero", 0775, true);
        file_put_contents("{$root}/kit-hero/" . ImportCatalog::LOCK, json_encode(['schema' => \celo4ever\fieldslibrary\figma\build\PackageBuilder::LOCK_SCHEMA, 'handle' => 'kit-hero', 'source' => ['fileKey' => 'OtherFile9', 'fileName' => 'Kit', 'nodeId' => '5:1', 'lastModified' => '', 'rootName' => 'X', 'variant' => 'v', 'version' => '1'], 'snapshot' => 'x', 'nodes' => []]));
        $broken = fl_fg_temp();
        mkdir("{$broken}/odd", 0775, true);
        file_put_contents("{$broken}/odd/" . ImportCatalog::LOCK, '{ not json');
        [$api, $line, $tables] = fl_ln_api(onDisk: static fn (): ImportCatalog => ImportCatalog::onDisk($root));
        [$unsure] = fl_ln_api(tables: $tables, onDisk: static fn (): ImportCatalog => ImportCatalog::onDisk($broken));
        $line->recordSync('OtherFile9', ['nodeId' => '5:1', 'name' => 'Kit / Feature split', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1], false);
        [$status, $body] = fl_la_sent($api->forget('OtherFile9', true));
        [$unsureStatus, $unsureBody] = fl_la_sent($unsure->forget('OtherFile9', true));

        expect([$status, $body['errors'][0]['code']])->toBe([409, 'imported'])
            ->and($body['errors'][0]['message'])->toContain('kit-hero')
            ->and([$unsureStatus, $unsureBody['errors'][0]['code']])->toBe([409, 'imported'])
            ->and($unsureBody['errors'][0]['message'])->toContain('cannot be read')
            ->and($tables->of(LineStore::ITEMS))->toHaveCount(1);
    });

    it('forgets one item, as figma/remove does for the set of the package it removes', function () {
        [, $line, $tables] = fl_ln_api();
        $line->verdict(fl_la_ref(), 'ok', null, null);
        $line->recordSync('OtherFile9', ['nodeId' => '5:1', 'name' => 'Kit / Feature split', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1], false);

        expect($line->forgetItem(fl_la_ref()))->toMatchArray(['items' => 1, 'problems' => 0])
            ->and(array_column($tables->of(LineStore::ITEMS), 'fileKey'))->toBe(['OtherFile9'])
            ->and($line->forgetItem(fl_la_ref()))->toBe(['items' => 0, 'problems' => 0, 'events' => 0]);
    });
});
