<?php

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use celo4ever\fieldslibrary\console\controllers\FigmaController;
use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\extract\FigmaSource;
use celo4ever\fieldslibrary\figma\extract\RestFigmaSource;
use celo4ever\fieldslibrary\figma\sync\FigmaSync;
use celo4ever\fieldslibrary\figma\sync\NullSyncRecorder;
use celo4ever\fieldslibrary\line\Dates;
use celo4ever\fieldslibrary\line\Ingest;
use celo4ever\fieldslibrary\line\ItemRef;
use celo4ever\fieldslibrary\line\Line;
use celo4ever\fieldslibrary\line\LineStore;
use celo4ever\fieldslibrary\line\LineSyncRecorder;
use celo4ever\fieldslibrary\line\channels\FigmaCommentChannel;
use celo4ever\fieldslibrary\line\channels\Links;
use celo4ever\fieldslibrary\tests\Line\Support\MemoryTables;
use celo4ever\fieldslibrary\tests\Render\Support\Translations;

require_once __DIR__ . '/support.php';

// The Figma comments read back (docs/figma/ASSEMBLY-LINE.md §3, §9): a sync reads, once per file, the comments the line's
// Figma channel posted there, and a comment resolved in Figma resolves the problems it holds, in the item's history,
// without moving the item (the import still needs a rebuild). Figma answers from recorded responses only.

const FL_CS_TOKEN = 'figd_secret_sync';

// Pre:  $responses are the responses Figma gives, in order
// Post: returns [a RestFigmaSource with the token FL_CS_TOKEN answered by them, the list its requests are recorded in]
function fl_cs_rest(array $responses): array
{
    $history = new ArrayObject();
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    return [new RestFigmaSource(FL_CS_TOKEN, $stack), $history];
}

// Pre:  $comments are comment objects
// Post: returns Figma's answer to GET /v1/files/<key>/comments listing them
function fl_cs_listed(array $comments): Response
{
    return new Response(200, ['Content-Type' => 'application/json'], json_encode(['comments' => $comments], JSON_THROW_ON_ERROR));
}

// Pre:  none
// Post: returns a root comment $id pinned on the ilumnia-services set, resolved at $resolvedAt (null: open)
function fl_cs_comment(string $id, ?string $resolvedAt, string $parent = ''): array
{
    return ['id' => $id, 'file_key' => FL_LN_FILE, 'parent_id' => $parent, 'user' => ['handle' => 'Anna'], 'created_at' => '2026-10-23T08:30:00Z', 'resolved_at' => $resolvedAt, 'message' => 'CMS review…', 'client_meta' => ['node_id' => FL_LN_NODE, 'node_offset' => ['x' => 0, 'y' => 0]]];
}

// Pre:  $fileKey is a Figma file key
// Post: returns the links of the ilumnia-services item of that file
function fl_cs_links(string $fileKey = FL_LN_FILE): Links
{
    return new Links($fileKey, FL_LN_HANDLE, static fn (string $path, array $query): string => "https://site.test/admin/{$path}");
}

// Pre:  $fileKeys are Figma files; $comments maps each to the comment id its Figma problems are sent in
// Post: returns [the line over $tables, the references by file] after, in each file, a check of the ilumnia-services
//       plan (four problems to fix in Figma, #1 #2 #3 #5 in the first file) and their delivery to Figma
function fl_cs_sent(MemoryTables $tables, array $comments): array
{
    [$structure, $styles, $content] = fl_ln_plan();
    $line = new Line($tables->store());
    $refs = [];
    foreach ($comments as $fileKey => $id) {
        $refs[$fileKey] = new ItemRef($fileKey, FL_LN_NODE, '03 / Services', FL_LN_HANDLE, true, FL_FP_1);
        $line->check($refs[$fileKey], Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, null), Line::PLAN_SOURCES, null);
        [$figma] = fl_cs_rest([new Response(200, [], json_encode(['id' => $id], JSON_THROW_ON_ERROR))]);
        $line->deliver(new FigmaCommentChannel($figma), $refs[$fileKey], fl_cs_links($fileKey), null);
    }

    return [$line, $refs];
}

// Pre:  $line holds $ref's item
// Post: returns id => status of its problems whose target is Figma
function fl_cs_statuses(Line $line, ItemRef $ref): array
{
    $out = [];
    foreach ($line->problems($line->item($ref)['id']) as $p) {
        if ($p['target'] === 'figma') {
            $out[$p['id']] = $p['status'];
        }
    }

    return $out;
}

// Pre:  none
// Post: returns a Figma source answering every file with one page holding the ilumnia-services set (no variant), so a
//       sync of several files reads each
function fl_cs_source(): FigmaSource
{
    return new class () implements FigmaSource {
        public function nodes(string $fileKey, array $ids): array
        {
            return ['name' => "File {$fileKey}", 'version' => '1', 'lastModified' => '2026-10-23T08:00:00Z', 'nodes' => array_combine($ids, array_map(static fn (string $id): array => [
                'document' => ['id' => $id, 'name' => '03 / Services', 'type' => 'COMPONENT_SET', 'children' => [['id' => "{$id}0", 'name' => 'Breakpoint=Mobile', 'type' => 'COMPONENT', 'children' => []]]],
                'components' => [], 'componentSets' => [], 'styles' => [],
            ], $ids))];
        }

        public function images(string $fileKey, array $ids, float $scale): array
        {
            return [];
        }

        public function fills(string $fileKey, array $refs): array
        {
            return [];
        }

        public function svgs(string $fileKey, array $ids): array
        {
            return [];
        }

        public function file(string $fileKey, int $depth): array
        {
            return ['name' => "File {$fileKey}", 'version' => '1', 'lastModified' => '2026-10-23T08:00:00Z', 'document' => ['id' => '0:0', 'type' => 'DOCUMENT', 'children' => [
                ['id' => '0:1', 'name' => 'Library', 'type' => 'CANVAS', 'children' => [['id' => FL_LN_NODE, 'name' => '03 / Services', 'type' => 'COMPONENT_SET', 'children' => []]]],
            ]]];
        }
    };
}

// Pre:  none
// Post: returns the translator the reports take, over the plugin's source-language catalogue
function fl_cs_t(): Closure
{
    return static fn (string $message, array $params = []): string => Translations::translate($message, 'fields-library', $params);
}

describe('a comment resolved in Figma', function () {
    it('resolves the problems sent in it, at its resolution time, with an event in the history', function () {
        $tables = new MemoryTables();
        [$line, $refs] = fl_cs_sent($tables, [FL_LN_FILE => '100']);
        $pending = $line->pendingComments(FL_LN_FILE);
        $tables->now = '2026-10-24 07:00:00';
        $resolutions = $line->figmaCommentsResolved(FL_LN_FILE, ['100' => '2026-10-23T09:12:44.512Z', '999' => '2026-10-23T09:00:00Z']);
        $problems = array_column($line->problems(1), null, 'id');
        $history = $line->history(1);

        expect($pending)->toBe(['100'])
            ->and($resolutions)->toHaveCount(1)
            ->and([$resolutions[0]['item']['nodeId'], $resolutions[0]['commentId'], $resolutions[0]['resolvedAt'], $resolutions[0]['problems']])->toBe([FL_LN_NODE, '100', '2026-10-23T09:12:44.512Z', [1, 2, 3, 5]])
            ->and(fl_cs_statuses($line, $refs[FL_LN_FILE]))->toBe([1 => 'resolved', 2 => 'resolved', 3 => 'resolved', 5 => 'resolved'])
            ->and([$problems[1]['resolvedAt'], $problems[1]['resolvedBy'], $problems[1]['channelRef']])->toBe(['2026-10-23T09:12:44+00:00', null, '100'])
            ->and(end($history))->toMatchArray(['type' => 'comment_resolved', 'userId' => null, 'data' => ['channel' => 'figma', 'commentId' => '100', 'resolvedAt' => '2026-10-23T09:12:44.512Z', 'problems' => [1, 2, 3, 5], 'note' => 'resolved in Figma']])
            ->and($line->pendingComments(FL_LN_FILE))->toBe([]);
    });

    it('closes only what is fixed in Figma: a sent problem moved to the preset editor reopens and its comment no longer closes it', function () {
        $tables = new MemoryTables();
        [$line, $refs] = fl_cs_sent($tables, [FL_LN_FILE => '100']);
        $ref = $refs[FL_LN_FILE];
        $moved = $line->moveProblem($ref, 3, 'preset', 7)->data;
        $pending = $line->pendingComments(FL_LN_FILE);
        $resolutions = $line->figmaCommentsResolved(FL_LN_FILE, ['100' => '2026-10-23T09:12:44.512Z']);
        $problems = array_column($line->problems($line->item($ref)['id']), null, 'id');

        expect([$moved['target'], $moved['status'], $moved['channelRef']])->toBe(['preset', 'open', null])
            ->and($pending)->toBe(['100'])
            ->and($resolutions[0]['problems'])->toBe([1, 2, 5])
            ->and([$problems[3]['status'], $problems[3]['target']])->toBe(['open', 'preset'])
            ->and($line->verdict($ref, 'ok', null, 7)->errors[0]['code'])->toBe(Line::E_UNRESOLVED);
    });

    it('counts once: a later sync, a problem a check reopened and another file\'s problems are left as they are', function () {
        $tables = new MemoryTables();
        [$line, $refs] = fl_cs_sent($tables, [FL_LN_FILE => '100', 'Other1' => '100']);
        $tables->rows[LineStore::PROBLEMS][3]['status'] = 'open';
        $line->figmaCommentsResolved(FL_LN_FILE, ['100' => '2026-10-23T09:12:44Z']);
        $before = $tables->rows;

        expect($line->figmaCommentsResolved(FL_LN_FILE, ['100' => '2026-10-23T09:12:44Z']))->toBe([])
            ->and($tables->rows)->toBe($before)
            ->and(fl_cs_statuses($line, $refs[FL_LN_FILE]))->toBe([1 => 'resolved', 2 => 'resolved', 3 => 'open', 5 => 'resolved'])
            ->and(array_unique(fl_cs_statuses($line, $refs['Other1'])))->toBe([9 => 'sent'])
            ->and(count(array_filter($tables->of(LineStore::EVENTS), static fn (array $e): bool => $e['type'] === 'comment_resolved')))->toBe(1);
    });

    it('does not override rule 2: the designer says it is fixed, and the import still needs a rebuild', function () {
        $tables = new MemoryTables();
        [$line, $refs] = fl_cs_sent($tables, [FL_LN_FILE => '100']);
        $ref = $refs[FL_LN_FILE];
        $station = static fn (ItemRef $r): string => Line::station($r, $line->item($r), $line->problems($line->item($r)['id']));
        $line->verdict($ref, 'review', 'Fix the tokens.', null);
        $before = $station($ref);
        $line->figmaCommentsResolved(FL_LN_FILE, ['100' => '2026-10-23T09:12:44Z']);
        $after = $station($ref);
        // The fix changes the set's fingerprint; marked Ready for dev again, the set is ready to import (rule 2).
        $tables->rows[LineStore::ITEMS][1] = ['figmaStatus' => 'ready', 'figmaHash' => FL_FP_2] + $tables->rows[LineStore::ITEMS][1];
        $ready = $station($ref);
        // Rebuilt from it, the import is checked again (rule 4).
        $rebuilt = $station(new ItemRef(FL_LN_FILE, FL_LN_NODE, '03 / Services', FL_LN_HANDLE, true, FL_FP_2));

        expect([$before, $after, $ready, $rebuilt])->toBe(['review', 'review', 'ready', 'check']);
    });

    it('takes Figma\'s dates to the DB\'s, in UTC', function () {
        expect(Dates::db('2026-10-23T09:12:44.512Z'))->toBe('2026-10-23 09:12:44')
            ->and(Dates::db('2026-10-23T11:12:44+02:00'))->toBe('2026-10-23 09:12:44')
            ->and(Dates::db('2026-10-23 09:12:44'))->toBe('2026-10-23 09:12:44')
            ->and(Dates::db('soon'))->toBeNull()
            ->and(Dates::db(null))->toBeNull();
    });
});

describe('figma/sync reading the comments back', function () {
    it('reads a file\'s comments once, resolves the problems of a resolved one and says so', function () {
        $tables = new MemoryTables();
        [$line] = fl_cs_sent($tables, [FL_LN_FILE => '100']);
        [$figma, $history] = fl_cs_rest([fl_cs_listed([fl_cs_comment('100', '2026-10-23T09:12:44Z'), fl_cs_comment('101', null, '100'), fl_cs_comment('50', '2026-10-01T09:00:00Z')])]);
        $catalog = ImportCatalog::build([]);
        $report = FigmaController::syncReport(new FigmaSync(fl_cs_source()), $catalog, [FL_LN_FILE], new LineSyncRecorder($line, $catalog), $figma, fl_cs_t());

        expect(end($report['lines']))->toBe('  comment 100 resolved in Figma (2026-10-23T09:12:44Z): 4 problem(s) of “03 / Services”, node 2087:4348, resolved; pull and build it again to check the fixes.')
            ->and([$report['errors'], $report['warnings']])->toBe([[], []])
            ->and(count($history))->toBe(1)
            ->and([$history[0]['request']->getMethod(), (string) $history[0]['request']->getUri()])->toBe(['GET', 'https://api.figma.com/v1/files/aBO6tKTGKPyZFnKAWRG9Vn/comments'])
            ->and($line->pendingComments(FL_LN_FILE))->toBe([])
            ->and(implode("\n", $report['lines']))->not->toContain(FL_CS_TOKEN);
    });

    it('reads no comment of a file where nothing was sent to Figma, so a site that sends none needs no comment scope', function () {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        [$figma, $history] = fl_cs_rest([]);
        $catalog = ImportCatalog::build([]);
        $report = FigmaController::syncReport(new FigmaSync(fl_cs_source()), $catalog, [FL_LN_FILE], new LineSyncRecorder($line, $catalog), $figma, fl_cs_t());
        $nothing = FigmaController::syncReport(new FigmaSync(fl_cs_source()), $catalog, [FL_LN_FILE], new NullSyncRecorder(), $figma, fl_cs_t());

        expect(count($history))->toBe(0)
            ->and([$report['errors'], $report['warnings'], $nothing['warnings']])->toBe([[], [], []]);
    });

    it('warns once when the token cannot read comments, and reads no other file\'s', function () {
        $tables = new MemoryTables();
        [$line] = fl_cs_sent($tables, [FL_LN_FILE => '100', 'Other1' => '200']);
        [$figma, $history] = fl_cs_rest([new Response(403, [], '{"status":403,"err":"Invalid scope"}')]);
        $catalog = ImportCatalog::build([]);
        $report = FigmaController::syncReport(new FigmaSync(fl_cs_source()), $catalog, [FL_LN_FILE, 'Other1'], new LineSyncRecorder($line, $catalog), $figma, fl_cs_t());

        expect($report['warnings'])->toBe(["The Figma comments are not read back, so a comment resolved in Figma resolves none of its problems: Figma refused the file aBO6tKTGKPyZFnKAWRG9Vn (403: Invalid scope): FIGMA_TOKEN needs the scope file_comments:read and an account that can open the file. A personal access token's scopes are set when it is created, and it lasts 90 days at most: create a new one with the scope if it lacks it or expired."])
            ->and($report['errors'])->toBe([])
            ->and(count($history))->toBe(1)
            // Both files' sets are synced all the same.
            ->and(count(array_filter($report['lines'], static fn (string $l): bool => str_starts_with($l, 'File '))))->toBe(2)
            ->and($line->pendingComments(FL_LN_FILE))->toBe(['100']);
    });

    it('warns of a file whose comments it could not read and goes on, and of a sent comment Figma no longer has', function () {
        $tables = new MemoryTables();
        [$line] = fl_cs_sent($tables, [FL_LN_FILE => '100', 'Other1' => '200']);
        [$figma, $history] = fl_cs_rest([new Response(429, ['Retry-After' => '20'], ''), fl_cs_listed([fl_cs_comment('7', null)])]);
        $catalog = ImportCatalog::build([]);
        $report = FigmaController::syncReport(new FigmaSync(fl_cs_source()), $catalog, [FL_LN_FILE, 'Other1'], new LineSyncRecorder($line, $catalog), $figma, fl_cs_t());

        expect($report['warnings'])->toBe([
            "The Figma comments of the file aBO6tKTGKPyZFnKAWRG9Vn were not read: Figma's rate limit stopped the request on the file aBO6tKTGKPyZFnKAWRG9Vn (429): wait 20 seconds (Retry-After) and run it again.",
            'The Figma comment 200 of the file Other1, where problems were sent, is no longer in Figma (its author deleted it): send them again with php craft fields-library/figma/review <handle> --send=figma --resend.',
        ])
            ->and(count($history))->toBe(2)
            ->and($line->pendingComments('Other1'))->toBe(['200']);
    });
});
