<?php

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use celo4ever\fieldslibrary\console\controllers\FigmaController;
use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\build\PackageBuilder;
use celo4ever\fieldslibrary\figma\extract\RestFigmaSource;
use celo4ever\fieldslibrary\figma\extract\SetFingerprint;
use celo4ever\fieldslibrary\figma\extract\SnapshotBuilder;
use celo4ever\fieldslibrary\figma\sync\FigmaSync;
use celo4ever\fieldslibrary\figma\sync\FileSets;
use celo4ever\fieldslibrary\figma\sync\SyncRecorder;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;

require_once __DIR__ . '/support.php';

// The sync of the import assembly line (docs/figma/ASSEMBLY-LINE.md §4, §6): a file's component sets with their Dev
// Mode status, read from GET /v1/files at FileSets::DEPTH, and the fingerprints of the sets the line keeps, from a
// nodes call per FigmaSync::CHUNK of them.

// Pre:  $marks maps a node id of the recorded file to the devStatus to give it (null removes it)
// Post: returns the prepared Ilumnia copy's GET /v1/files?depth=3 payload, recorded on 2026-10-22 and trimmed to the
//       keys the sync reads (tests/fixtures/figma/sync/file-depth3.json: the pages «Components / Ilumnia» and «Kit /
//       Contract cases»), with $marks applied: the recording marks no set, only the frame «Library / Pricing»
function fl_fgs_file(array $marks = []): array
{
    $file = json_decode((string) file_get_contents(fl_fg_fixture('sync/file-depth3.json')), true, 512, JSON_THROW_ON_ERROR);
    $apply = static function (array $node) use (&$apply, $marks): array {
        if (array_key_exists($node['id'] ?? '', $marks)) {
            $node['devStatus'] = $marks[$node['id']];
            if ($node['devStatus'] === null) {
                unset($node['devStatus']);
            }
        }
        foreach ($node['children'] ?? [] as $i => $child) {
            $node['children'][$i] = $apply($child);
        }

        return $node;
    };
    $file['document'] = $apply($file['document']);

    return $file;
}

// Pre:  $responses are the responses Figma gives, in order
// Post: returns [a RestFigmaSource with the token 'figd_secret' answered by them, the list its requests are recorded in]
function fl_fgs_rest(array $responses): array
{
    $history = new ArrayObject();
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    return [new RestFigmaSource('figd_secret', $stack), $history];
}

// Pre:  none
// Post: returns the REST nodes entry of a one-variant component set $id named $name
function fl_fgs_entry(string $id, string $name, int $gap = 16): array
{
    return ['document' => ['id' => $id, 'name' => $name, 'type' => 'COMPONENT_SET', 'children' => [
        ['id' => "{$id}0", 'name' => 'Breakpoint=Mobile', 'type' => 'COMPONENT', 'layoutMode' => 'VERTICAL', 'itemSpacing' => $gap],
    ]], 'components' => [], 'componentSets' => [$id => ['name' => $name, 'description' => '']], 'styles' => []];
}

// Pre:  none
// Post: returns a small file to sync: «Library» holds the section «Sections» with Hero (10:1, Ready for dev), the set
//       Card (20:1) on the page, and the frame «Board» with Banner (30:1); Deep (40:1) sits below the depth read; and
//       a source over it whose nodes entries are those four sets' (50:1, an import, is gone from the file)
function fl_fgs_small(): array
{
    $file = ['name' => 'Kit', 'version' => '42', 'lastModified' => '2026-10-23T08:00:00Z', 'document' => ['id' => '0:0', 'type' => 'DOCUMENT', 'children' => [
        ['id' => '0:1', 'name' => 'Library', 'type' => 'CANVAS', 'children' => [
            ['id' => '1:1', 'name' => 'Sections', 'type' => 'SECTION', 'children' => [
                ['id' => '10:1', 'name' => 'Hero', 'type' => 'COMPONENT_SET', 'devStatus' => ['type' => 'READY_FOR_DEV'], 'children' => []],
            ]],
            ['id' => '20:1', 'name' => 'Card', 'type' => 'COMPONENT_SET', 'children' => [['id' => '20:10', 'name' => 'Breakpoint=Mobile', 'type' => 'COMPONENT', 'children' => []]]],
            ['id' => '1:2', 'name' => 'Board', 'type' => 'FRAME', 'children' => [
                ['id' => '30:1', 'name' => 'Banner', 'type' => 'COMPONENT_SET', 'children' => []],
                ['id' => '1:3', 'name' => 'Group', 'type' => 'FRAME', 'children' => []],
            ]],
        ]],
    ]]];
    $entries = ['10:1' => fl_fgs_entry('10:1', 'Hero'), '20:1' => fl_fgs_entry('20:1', 'Card'), '30:1' => fl_fgs_entry('30:1', 'Banner'), '40:1' => fl_fgs_entry('40:1', 'Deep')];

    return [$file, new FlFgSource($entries, $file)];
}

// Pre:  $entry is a REST nodes entry of node $id
// Post: returns the fingerprint a pull of it alone writes
function fl_fgs_pulled(string $id, array $entry): string
{
    return SnapshotBuilder::build(['nodes' => [$id => $entry]], 'k', $id)['source']['fingerprint'];
}

describe('the file\'s sets (FileSets)', function () {
    it('reads the recorded file\'s sets on a page, in a section and in a frame, each with its own status', function () {
        $read = FileSets::read(fl_fgs_file());
        $sets = array_column($read['sets'], null, 'nodeId');

        expect([$read['fileName'], $read['version'], $read['lastModified']])->toBe(['Ilumnia Duplicate claude code', '2413297520401038498', '2026-10-22T21:58:17Z'])
            ->and(count($read['sets']))->toBe(21)
            ->and(array_unique(array_column($read['sets'], 'figmaStatus')))->toBe(['none'])
            // On a page, in a section, in a frame.
            ->and($sets['291:1214'])->toBe(['nodeId' => '291:1214', 'name' => 'Steps', 'figmaStatus' => 'none', 'page' => 'Components / Ilumnia', 'parent' => null, 'warnings' => []])
            ->and($sets['2197:3466']['parent'])->toBeNull()
            ->and($sets['2085:4007']['parent'])->toBe(['id' => '2225:4367', 'name' => 'Library / Home sections', 'type' => 'SECTION'])
            ->and($sets['2085:4007']['warnings'])->toBe([])
            ->and($sets['220:4217']['parent'])->toBe(['id' => '215:4014', 'name' => 'Library / Services', 'type' => 'FRAME'])
            ->and($sets['220:4217']['warnings'])->toBe([['code' => 'sync.set.nested', 'message' => 'It is inside «Library / Services» (frame), where Figma cannot mark it Ready for dev: move it onto its page or into a section.']])
            // The marked frame «Library / Pricing» holds no set: nothing comes of it.
            ->and(array_keys(array_filter($sets, static fn (array $s): bool => $s['warnings'] !== [])))->toBe(['235:1545', '220:4217']);
    });

    it('reads Ready for dev, Completed, an explicit none and an unknown status, and warns only a set Figma cannot mark', function () {
        $read = FileSets::read(fl_fgs_file([
            '2085:4007' => ['type' => 'READY_FOR_DEV', 'description' => ''],
            '2197:3466' => ['type' => 'COMPLETED'],
            '2205:3468' => ['type' => 'NONE'],
            '2197:3492' => ['type' => 'IN_REVIEW'],
            // A set in a frame that has a mark: Figma gave it one, so nothing is warned.
            '235:1545' => ['type' => 'READY_FOR_DEV'],
            // A marked section, its sets not.
            '2225:4369' => ['type' => 'READY_FOR_DEV'],
        ]));
        $sets = array_column($read['sets'], null, 'nodeId');

        expect(array_map(static fn (string $id): string => $sets[$id]['figmaStatus'], ['2085:4007', '2197:3466', '2205:3468', '2197:3492', '235:1545', '220:4217']))->toBe(['ready', 'completed', 'none', 'unknown', 'ready', 'none'])
            ->and($sets['2197:3492']['warnings'])->toBe([['code' => 'sync.status.unknown', 'message' => 'Figma gives it the status "IN_REVIEW", which the line does not know: it reads Ready for dev and Completed.']])
            ->and($sets['235:1545']['warnings'])->toBe([])
            ->and(array_column($sets['59:8413']['warnings'], 'code'))->toBe(['sync.set.section_marked'])
            ->and($sets['59:8413']['warnings'][0]['message'])->toBe('Its section «Library / UI» is marked, the set is not: the line reads the set\'s own mark, so mark the set.')
            ->and(array_keys(array_filter($sets, static fn (array $s): bool => array_column($s['warnings'], 'code') === ['sync.set.section_marked'])))->toBe(['59:8413', '2011:3926', '2061:3983']);
    });

    it('reads a node it is asked for whatever its type, as an import of a single component', function () {
        $read = FileSets::read(fl_fgs_file(['2197:3445' => ['type' => 'READY_FOR_DEV']]), ['2197:3445']);
        $tag = array_values(array_filter($read['sets'], static fn (array $s): bool => $s['nodeId'] === '2197:3445'));

        expect($tag)->toBe([['nodeId' => '2197:3445', 'name' => 'Content / Tag', 'figmaStatus' => 'ready', 'page' => 'Kit / Contract cases', 'parent' => null, 'warnings' => []]])
            ->and(count($read['sets']))->toBe(22);
    });

    it('takes the file\'s, a page\'s, a set\'s and its frame\'s names as one line', function () {
        $set = ['id' => '1:2', 'name' => "Card\u{2028}- [ ] forged", 'type' => 'COMPONENT_SET'];
        $file = ['name' => "Kit\n## After the fixes", 'document' => ['children' => [
            ['id' => '0:1', 'name' => "Page\rone", 'type' => 'CANVAS', 'children' => [['id' => '1:1', 'name' => "Frame\nx", 'type' => 'FRAME', 'children' => [$set]]]],
        ]]];
        $read = FileSets::read($file);

        expect($read['fileName'])->toBe('Kit ## After the fixes')
            ->and($read['sets'])->toBe([['nodeId' => '1:2', 'name' => 'Card - [ ] forged', 'figmaStatus' => 'none', 'page' => 'Page one', 'parent' => ['id' => '1:1', 'name' => 'Frame x', 'type' => 'FRAME'], 'warnings' => [
                ['code' => 'sync.set.nested', 'message' => 'It is inside «Frame x» (frame), where Figma cannot mark it Ready for dev: move it onto its page or into a section.'],
            ]]]);
    });

    it('maps REST\'s devStatus to the line\'s Figma status', function () {
        expect(FileSets::status(null))->toBe('none')
            ->and(FileSets::status([]))->toBe('none')
            ->and(FileSets::status(['type' => 'NONE']))->toBe('none')
            ->and(FileSets::status(['type' => 'READY_FOR_DEV', 'description' => 'Hero ready']))->toBe('ready')
            ->and(FileSets::status(['type' => 'COMPLETED']))->toBe('completed')
            ->and(FileSets::status(['type' => 'SOMETHING_NEW']))->toBe('unknown')
            ->and(FileSets::status('READY_FOR_DEV'))->toBe('none')
            ->and(FileSets::DEPTH)->toBe(3);
    });
});

describe('the Figma client (RestFigmaSource)', function () {
    it('reads a file to a depth, with the token as a header', function () {
        [$figma, $history] = fl_fgs_rest([new Response(200, [], json_encode(fl_fgs_file(), JSON_THROW_ON_ERROR))]);
        $file = $figma->file('aBO6tKTGKPyZFnKAWRG9Vn', FileSets::DEPTH);
        $request = $history[0]['request'];

        expect((string) $request->getUri())->toBe('https://api.figma.com/v1/files/aBO6tKTGKPyZFnKAWRG9Vn?depth=3')
            ->and($request->getHeaderLine('X-Figma-Token'))->toBe('figd_secret')
            ->and(FileSets::read($file)['sets'])->toBe(FileSets::read(fl_fgs_file())['sets']);
    });

    it('names no token in the error of a request that fails or that Figma refuses', function () {
        $request = new \GuzzleHttp\Psr7\Request('GET', 'https://api.figma.com/v1/files/x');
        [$figma] = fl_fgs_rest([
            new \GuzzleHttp\Exception\ConnectException('cURL error 7: Failed to connect to api.figma.com', $request),
            new Response(403, [], '{"status":403,"err":"Invalid token"}'),
        ]);
        $messages = [];
        foreach ([1, 2] as $attempt) {
            try {
                $figma->file('aBO6tKTGKPyZFnKAWRG9Vn', FileSets::DEPTH);
            } catch (RuntimeException $e) {
                $messages[] = $e->getMessage();
            }
        }

        expect($messages)->toHaveCount(2)
            ->and($messages[0])->toContain('Failed to connect')
            ->and(implode(' ', $messages))->not->toContain('figd_secret');
    });

    it('follows no redirect, so the token never leaves for another host', function () {
        [$figma, $history] = fl_fgs_rest([
            new Response(302, ['Location' => 'https://elsewhere.test/v1/files/x']),
            new Response(200, [], json_encode(fl_fgs_file(), JSON_THROW_ON_ERROR)),
        ]);

        expect(fn () => $figma->file('aBO6tKTGKPyZFnKAWRG9Vn', FileSets::DEPTH))->toThrow(RuntimeException::class)
            ->and(array_map(static fn (array $entry): string => $entry['request']->getUri()->getHost(), $history->getArrayCopy()))->toBe(['api.figma.com']);
    });

    it('asks for several nodes in one call, with their geometry', function () {
        [$figma, $history] = fl_fgs_rest([new Response(200, [], '{"name":"F","nodes":{"1:2":null,"3:4":null}}')]);
        $figma->nodes('KEY', ['1:2', '3:4']);

        expect((string) $history[0]['request']->getUri())->toBe('https://api.figma.com/v1/files/KEY/nodes?ids=1%3A2%2C3%3A4&geometry=paths');
    });

    it('names the file and the token scope on a 403, and never the token', function () {
        [$figma] = fl_fgs_rest([new Response(403, [], '{"status":403,"err":"Invalid token"}'), new Response(403, [], '')]);

        expect(fn () => $figma->file('aBO6tKTGKPyZFnKAWRG9Vn', 3))->toThrow(\RuntimeException::class, 'Figma refused the file aBO6tKTGKPyZFnKAWRG9Vn (403: Invalid token): FIGMA_TOKEN needs the scope file_content:read and an account that can open the file. A personal access token\'s scopes are set when it is created, and it lasts 90 days at most: create a new one with the scope if it lacks it or expired.');
        try {
            $figma->nodes('aBO6tKTGKPyZFnKAWRG9Vn', ['1:2']);
        } catch (\RuntimeException $e) {
            expect($e->getMessage())->toStartWith('Figma refused the file aBO6tKTGKPyZFnKAWRG9Vn (403):')
                ->and($e->getMessage())->not->toContain('figd_secret');
        }
    });

    it('names the file on a 404, and says what to check', function () {
        [$figma] = fl_fgs_rest([new Response(404, [], '{"status":404,"err":"Not found"}')]);

        expect(fn () => $figma->file('NoSuchFile', 3))->toThrow(\RuntimeException::class, "Figma has no file NoSuchFile (404: Not found): check the key, the part of the file's URL after /design/, and that FIGMA_TOKEN's account can open the file.");
    });

    it('says what a rate limit or another status means, naming the scope a call needs', function () {
        expect(RestFigmaSource::refusal('K', 429, ''))->toBe("Figma's rate limit stopped the request on the file K (429): wait a minute and run it again.")
            ->and(RestFigmaSource::refusal('K', 500, 'Internal error'))->toBe('Figma answered 500: Internal error on the file K.')
            ->and(RestFigmaSource::refusal('K', 403, '', 'file_comments:write'))->toContain('the scope file_comments:write');
    });
});

describe('the sync (FigmaSync)', function () {
    it('reads a file\'s sets, its imports among them wherever they sit, and the fingerprints of those the line keeps, in two calls', function () {
        [, $source] = fl_fgs_small();
        $synced = (new FigmaSync($source))->file('k', ['10:1' => 'Hero', '40:1' => 'Deep (at import)', '50:1' => 'Gone'], ['20:1', '30:1']);
        $sets = array_column($synced['sets'], null, 'nodeId');

        expect(array_column($source->calls, 0))->toBe(['file', 'nodes'])
            ->and($source->calls[0][2])->toBe(FileSets::DEPTH)
            ->and($source->calls[1][2])->toBe(['10:1', '20:1', '30:1', '40:1', '50:1'])
            ->and([$synced['fileKey'], $synced['fileName'], $synced['version'], $synced['lastModified']])->toBe(['k', 'Kit', '42', '2026-10-23T08:00:00Z'])
            ->and(array_keys($sets))->toBe(['10:1', '20:1', '30:1', '40:1', '50:1'])
            ->and($sets['10:1'])->toBe(['nodeId' => '10:1', 'name' => 'Hero', 'figmaStatus' => 'ready', 'figmaHash' => fl_fgs_pulled('10:1', fl_fgs_entry('10:1', 'Hero')), 'read' => true, 'page' => 'Library', 'warnings' => []])
            ->and([$sets['20:1']['figmaStatus'], $sets['20:1']['figmaHash']])->toBe(['none', fl_fgs_pulled('20:1', fl_fgs_entry('20:1', 'Card'))])
            ->and(array_column($sets['30:1']['warnings'], 'code'))->toBe(['sync.set.nested'])
            ->and($sets['30:1']['figmaHash'])->toBe(fl_fgs_pulled('30:1', fl_fgs_entry('30:1', 'Banner')))
            // Below the depth read: found through its lock, its name the file's, its status unknown.
            ->and($sets['40:1'])->toMatchArray(['name' => 'Deep', 'figmaStatus' => 'unknown', 'figmaHash' => fl_fgs_pulled('40:1', fl_fgs_entry('40:1', 'Deep')), 'page' => null])
            ->and(array_column($sets['40:1']['warnings'], 'code'))->toBe(['sync.set.unlisted'])
            // Gone from the file.
            ->and($sets['50:1'])->toBe(['nodeId' => '50:1', 'name' => 'Gone', 'figmaStatus' => 'unknown', 'figmaHash' => null, 'read' => true, 'page' => null, 'warnings' => [['code' => 'sync.set.missing', 'message' => 'The file has no node 50:1: it was deleted, or moved to another file.']]]);
    });

    it('moves a set\'s fingerprint only when the set changes', function () {
        [$file] = fl_fgs_small();
        $entries = ['10:1' => fl_fgs_entry('10:1', 'Hero'), '20:1' => fl_fgs_entry('20:1', 'Card', 99), '30:1' => fl_fgs_entry('30:1', 'Banner')];
        $before = array_column((new FigmaSync(fl_fgs_small()[1]))->file('k', [], ['20:1', '30:1'])['sets'], 'figmaHash', 'nodeId');
        $after = array_column((new FigmaSync(new FlFgSource($entries, ['version' => '43'] + $file)))->file('k', [], ['20:1', '30:1'])['sets'], 'figmaHash', 'nodeId');

        expect($after['10:1'])->toBe($before['10:1'])
            ->and($after['30:1'])->toBe($before['30:1'])
            ->and($after['20:1'])->not->toBe($before['20:1']);
    });

    it('makes no nodes call for a file without sets, and lets a refusal through', function () {
        $source = new FlFgSource([], ['name' => 'Empty', 'document' => ['children' => [['id' => '0:1', 'name' => 'Page', 'type' => 'CANVAS', 'children' => []]]]]);

        expect((new FigmaSync($source))->file('k', [], [])['sets'])->toBe([])
            ->and(array_column($source->calls, 0))->toBe(['file'])
            ->and(fn () => (new FigmaSync($source))->file('other', [], []))->toThrow(\RuntimeException::class, 'Figma has no file other (404).');
    });

    it('lists every set of the recorded file and reads the fingerprint only of those the line keeps: the imported, the held and the marked (SECURITY-REVIEW-2026-11.md F20)', function () {
        $file = fl_fgs_file(['2085:4007' => ['type' => 'READY_FOR_DEV']]);
        $entries = [];
        foreach (FileSets::read($file)['sets'] as $set) {
            $entries[$set['nodeId']] = fl_fgs_entry($set['nodeId'], $set['name']);
        }
        $held = array_values(array_diff(array_keys($entries), ['251:917', '2085:4007']))[0];
        $source = new FlFgSource($entries, $file);
        $synced = (new FigmaSync($source))->file('k', ['251:917' => '01'], [$held]);
        $asked = array_merge(...array_column(array_filter($source->calls, static fn (array $call): bool => $call[0] === 'nodes'), 2));

        expect(count($synced['sets']))->toBe(21)
            ->and(count($source->calls))->toBe(2)
            ->and($asked)->toEqualCanonicalizing(['251:917', '2085:4007', $held])
            ->and(array_keys(array_filter(array_column($synced['sets'], 'figmaHash', 'nodeId'), 'is_string')))->toEqualCanonicalizing(['251:917', '2085:4007', $held])
            ->and(array_column($synced['sets'], 'warnings', 'nodeId')[array_values(array_diff(array_keys($entries), $asked))[0]])->toBe([])
            ->and(array_keys(array_filter(array_column($synced['sets'], 'read', 'nodeId'))))->toEqualCanonicalizing(['251:917', '2085:4007', $held])
            ->and(array_column($synced['sets'], 'figmaStatus', 'nodeId')['2085:4007'])->toBe('ready');
    });

    it('reads no fingerprint when the answer for the kept sets is larger than the source reads, in its two calls, each kept set warned and its status still listed', function () {
        $file = fl_fgs_file(['2085:4007' => ['type' => 'READY_FOR_DEV']]);
        $entries = [];
        foreach (FileSets::read($file)['sets'] as $set) {
            $entries[$set['nodeId']] = fl_fgs_entry($set['nodeId'], $set['name']);
        }
        $source = new FlFgsRefusingSource(new FlFgSource($entries, $file), static fn (array $ids, int $call): \Throwable => new \celo4ever\fieldslibrary\figma\extract\FigmaTooLarge('Too large.'));
        $synced = array_column((new FigmaSync($source))->file('k', ['251:917' => '01'], [])['sets'], null, 'nodeId');

        expect($source->asked)->toHaveCount(1)
            ->and($source->asked[0])->toEqualCanonicalizing(['251:917', '2085:4007'])
            ->and(array_filter(array_column($synced, 'figmaHash')))->toBe([])
            ->and(array_filter(array_column($synced, 'read')))->toBe([])
            ->and($synced['2085:4007']['figmaStatus'])->toBe('ready')
            ->and(array_column($synced['2085:4007']['warnings'], 'code'))->toBe(['sync.set.too_large'])
            ->and(array_column($synced['251:917']['warnings'], 'code'))->toBe(['sync.set.too_large'])
            ->and(array_sum(array_map(static fn (array $set): int => count($set['warnings']), array_diff_key($synced, ['251:917' => 1, '2085:4007' => 1]))))->toBe(array_sum(array_map(static fn (array $set): int => count($set['warnings']), array_diff_key(array_column(FileSets::read($file)['sets'], null, 'nodeId'), ['251:917' => 1, '2085:4007' => 1]))));
    });

    it('asks for at most FigmaSync::CHUNK sets a call, each fingerprint as a pull of the set alone writes it, and warns only of the sets of a call whose answer is too large', function () {
        $file = fl_fgs_file();
        $entries = [];
        foreach (FileSets::read($file)['sets'] as $set) {
            $entries[$set['nodeId']] = fl_fgs_entry($set['nodeId'], $set['name']);
        }
        $ids = array_map('strval', array_keys($entries));
        $big = $ids[count($ids) - 1];
        $source = new FlFgsRefusingSource(new FlFgSource($entries, $file), static fn (array $asked, int $call): ?\Throwable => in_array($big, $asked, true) ? new \celo4ever\fieldslibrary\figma\extract\FigmaTooLarge('Too large.') : null);
        $synced = (new FigmaSync($source))->file('k', array_fill_keys($ids, ''), []);
        $sets = array_column($synced['sets'], null, 'nodeId');
        $last = end($source->asked);
        $read = array_values(array_diff($ids, $last));

        expect($source->asked)->toHaveCount((int) ceil(count($ids) / FigmaSync::CHUNK))
            ->and(max(array_map('count', $source->asked)))->toBe(FigmaSync::CHUNK)
            ->and(array_merge(...$source->asked))->toBe($ids)
            ->and($synced['calls'])->toBe(1 + count($source->asked))
            ->and(array_map(static fn (string $id): ?string => $sets[$id]['figmaHash'], $read))->toBe(array_map(static fn (string $id): string => fl_fgs_pulled($id, $entries[$id]), $read))
            ->and(array_unique(array_map(static fn (string $id): string => implode(',', array_column($sets[$id]['warnings'], 'code')) . '|' . json_encode($sets[$id]['read']), $last)))->toBe(['sync.set.too_large|false']);
    });

    it('lets a refusal of the nodes call through, so nothing is recorded', function () {
        $file = fl_fgs_file();
        $entries = [];
        foreach (FileSets::read($file)['sets'] as $set) {
            $entries[$set['nodeId']] = fl_fgs_entry($set['nodeId'], $set['name']);
        }
        $source = new FlFgsRefusingSource(new FlFgSource($entries, $file), static fn (array $ids, int $call): \Throwable => new \RuntimeException("Figma's rate limit stopped the request on the file k (429): wait a minute and run it again."));

        expect(fn () => (new FigmaSync($source))->file('k', array_fill_keys(array_keys($entries), ''), []))->toThrow(\RuntimeException::class, "Figma's rate limit stopped the request");
    });

    it('keeps the sets by the line\'s own statuses: Ready for dev and Completed are the same words in both', function () {
        expect([FileSets::READY, FileSets::COMPLETED])->toBe([\celo4ever\fieldslibrary\line\Station::FIGMA_READY, \celo4ever\fieldslibrary\line\Station::FIGMA_COMPLETED])
            ->and([FigmaSync::keeps(false, false, 'ready'), FigmaSync::keeps(false, false, 'completed'), FigmaSync::keeps(true, false, 'none'), FigmaSync::keeps(false, true, 'unknown'), FigmaSync::keeps(false, false, 'none'), FigmaSync::keeps(false, false, 'unknown')])
            ->toBe([true, true, true, true, false, false]);
    });

    it('refuses an answer longer than RestFigmaSource::MAX_BODY_BYTES before decoding it', function () {
        $json = '{"nodes":{}}';
        [$over] = fl_fgs_rest([new Response(200, ['Content-Type' => 'application/json'], str_repeat(' ', RestFigmaSource::MAX_BODY_BYTES - strlen($json) + 1) . $json)]);
        [$at] = fl_fgs_rest([new Response(200, ['Content-Type' => 'application/json'], str_repeat(' ', RestFigmaSource::MAX_BODY_BYTES - strlen($json)) . $json)]);
        [$unseekable] = fl_fgs_rest([new Response(200, ['Content-Type' => 'application/json'], new \GuzzleHttp\Psr7\NoSeekStream(\GuzzleHttp\Psr7\Utils::streamFor($json)))]);

        expect(fn () => $over->nodes('k', ['1:1']))->toThrow(\celo4ever\fieldslibrary\figma\extract\FigmaTooLarge::class, "Figma's answer to /v1/files/k/nodes is larger than 16 MiB, the most the plugin reads from Figma at once there: nothing of it was read for the file k.")
            ->and($at->nodes('k', ['1:1']))->toBe(['nodes' => []])
            ->and($unseekable->nodes('k', ['1:1']))->toBe(['nodes' => []]);
    });

    it('caps a sync\'s nodes answer lower, its other answers, the listing among them, as every other', function () {
        $json = '{"nodes":{}}';
        $sync = static fn (array $responses): RestFigmaSource => RestFigmaSource::forSync('figd_secret', HandlerStack::create(new MockHandler($responses)));

        expect(fn () => $sync([new Response(200, [], str_repeat(' ', RestFigmaSource::SYNC_NODES_BYTES - strlen($json) + 1) . $json)])->nodes('k', ['1:1']))
            ->toThrow(\celo4ever\fieldslibrary\figma\extract\FigmaTooLarge::class, 'is larger than 8 MiB')
            ->and($sync([new Response(200, [], str_repeat(' ', RestFigmaSource::SYNC_NODES_BYTES - strlen($json)) . $json)])->nodes('k', ['1:1']))->toBe(['nodes' => []])
            ->and($sync([new Response(200, [], str_repeat(' ', RestFigmaSource::SYNC_NODES_BYTES) . '{"name":"Kit"}')])->file('k', 3))->toBe(['name' => 'Kit']);
    });

    it('reads an error answer\'s message only within its own cap, still refusing with its status', function () {
        $refused = static function (string $body): \celo4ever\fieldslibrary\figma\extract\FigmaRefusal {
            [$rest] = fl_fgs_rest([new Response(403, ['Content-Type' => 'application/json'], $body)]);
            try {
                $rest->nodes('k', ['1:1']);
            } catch (\celo4ever\fieldslibrary\figma\extract\FigmaRefusal $e) {
                return $e;
            }

            throw new \RuntimeException('The call was not refused.');
        };
        $big = $refused('{"status":403,"err":"' . str_repeat('x', 200 * 1024) . '"}');

        expect($big->status)->toBe(403)
            ->and($big->getMessage())->toStartWith('Figma refused the file k (403): FIGMA_TOKEN needs')
            ->and($refused('{"status":403,"err":"Invalid token"}')->getMessage())->toStartWith('Figma refused the file k (403: Invalid token):');
    });

    it('allows only HTTPS Figma download hosts, follows no redirects and caps downloaded bytes', function () {
        expect(RestFigmaSource::isAllowedDownloadUrl('https://figma-alpha-api.s3.us-west-2.amazonaws.com/images/a.png'))->toBeTrue()
            ->and(RestFigmaSource::isAllowedDownloadUrl('https://s3-alpha-sig.figma.com/img/a.png'))->toBeTrue()
            ->and(RestFigmaSource::isAllowedDownloadUrl('http://s3-alpha-sig.figma.com/img/a.png'))->toBeFalse()
            ->and(RestFigmaSource::isAllowedDownloadUrl('https://evil.test/img/a.png'))->toBeFalse()
            ->and(RestFigmaSource::isAllowedDownloadUrl('https://169.254.169.254/latest/meta-data/'))->toBeFalse()
            ->and(RestFigmaSource::isAllowedDownloadUrl('https://figma.com@evil.test/img/a.png'))->toBeFalse()
            ->and(RestFigmaSource::isAllowedDownloadUrl('https://s3-alpha-sig.figma.com:8443/img/a.png'))->toBeFalse();

        [$disallowed] = fl_fgs_rest([
            new Response(200, [], '{"images":{"1:1":"https://evil.test/a.png"}}'),
        ]);
        expect(fn () => $disallowed->images('k', ['1:1'], 1))->toThrow(\RuntimeException::class, 'only HTTPS Figma download hosts are allowed');

        [$redirect, $redirectHistory] = fl_fgs_rest([
            new Response(200, [], '{"images":{"1:1":"https://s3-alpha-sig.figma.com/img/a.svg"}}'),
            new Response(302, ['Location' => 'https://evil.test/secret']),
            new Response(200, [], '<svg/>'),
        ]);
        expect(fn () => $redirect->svgs('k', ['1:1']))->toThrow(\RuntimeException::class, 'HTTP 302')
            ->and(array_map(static fn (array $entry): string => $entry['request']->getUri()->getHost(), $redirectHistory->getArrayCopy()))
            ->toBe(['api.figma.com', 's3-alpha-sig.figma.com']);

        [$oversized] = fl_fgs_rest([
            new Response(200, [], '{"meta":{"images":{"ref1":"https://figma-alpha-api.s3.us-west-2.amazonaws.com/f.png"}}}'),
            new Response(200, [], str_repeat('a', RestFigmaSource::MAX_DOWNLOAD_BYTES + 1)),
        ]);
        expect(fn () => $oversized->fills('k', ['ref1']))->toThrow(\celo4ever\fieldslibrary\figma\extract\FigmaTooLarge::class, 'asset download');
    });
});

// Pre:  $packages maps a handle to its lock's source fields over the defaults (file 'k', «Kit»)
// Post: returns the catalogue of a new site components directory holding those packages' locks
function fl_fgs_catalog(array $packages): ImportCatalog
{
    $root = fl_fg_temp();
    $dirs = [];
    foreach ($packages as $handle => $source) {
        $dir = "{$root}/{$handle}";
        mkdir($dir, 0775, true);
        file_put_contents("{$dir}/" . ImportCatalog::LOCK, Artifact::encode(['schema' => PackageBuilder::LOCK_SCHEMA, 'handle' => $handle, 'source' => $source + ['fileKey' => 'k', 'fileName' => 'Kit', 'lastModified' => '2026-10-22T08:00:00Z'], 'snapshot' => 'x', 'nodes' => []]));
        $dirs[] = ['handle' => $handle, 'category' => 'modules', 'dir' => $dir];
    }

    return ImportCatalog::build($dirs);
}

describe('figma/sync', function () {
    it('warns of a set nested in a frame only when it is imported: the others are a file\'s parts and drafts', function () {
        $catalog = fl_fgs_catalog(['hero' => ['nodeId' => '10:1', 'rootName' => 'Hero', 'fingerprint' => null]]);
        $nested = ['code' => 'sync.set.nested', 'message' => 'It is inside «Board» (frame).'];
        $file = ['fileKey' => 'k', 'fileName' => 'Kit', 'version' => '1', 'lastModified' => 'now', 'sets' => [
            ['nodeId' => '10:1', 'name' => 'Hero', 'figmaStatus' => 'none', 'figmaHash' => null, 'warnings' => [$nested]],
            ['nodeId' => '20:1', 'name' => 'Card / Part', 'figmaStatus' => 'none', 'figmaHash' => null, 'warnings' => [$nested]],
        ]];

        expect(array_values(array_filter(FigmaController::syncLines($file, $catalog), static fn (string $line): bool => str_contains($line, 'sync.set.nested'))))
            ->toBe(['    warning sync.set.nested: It is inside «Board» (frame).']);
    });

    it('prints each set\'s Figma status and fingerprint, its package and whether its import moved, and records every set', function () {
        [, $source] = fl_fgs_small();
        $hero = fl_fgs_pulled('10:1', fl_fgs_entry('10:1', 'Hero'));
        $catalog = fl_fgs_catalog([
            'hero' => ['nodeId' => '10:1', 'rootName' => 'Hero', 'fingerprint' => $hero],
            'card' => ['nodeId' => '20:1', 'rootName' => 'Card', 'fingerprint' => SetFingerprint::scheme() . ':' . str_repeat('0', 40)],
            'deep' => ['nodeId' => '40:1', 'rootName' => 'Deep'],
            'gone' => ['nodeId' => '50:1', 'rootName' => 'Gone', 'fingerprint' => $hero],
            'banner-old' => ['nodeId' => '30:1', 'rootName' => 'Banner', 'fingerprint' => '00000000:' . str_repeat('0', 40)],
            'remote' => ['fileKey' => 'Other1', 'fileName' => 'Other', 'nodeId' => '1:1', 'rootName' => 'Elsewhere'],
        ]);
        $recorder = new class () implements SyncRecorder {
            public array $records = [];

            public function held(string $fileKey): array
            {
                return [];
            }

            public function record(string $fileKey, array $set): void
            {
                $this->records[] = [$fileKey, $set['nodeId'], $set['figmaStatus'], $set['figmaHash']];
            }

            public function pendingComments(string $fileKey): array
            {
                return [];
            }

            public function recordComments(string $fileKey, array $comments): array
            {
                return [];
            }
        };
        $report = FigmaController::syncReport(new FigmaSync($source), $catalog, array_column($catalog->imports(), 'fileKey'), $recorder);
        $short = static fn (string $id, string $name): string => SetFingerprint::short(fl_fgs_pulled($id, fl_fgs_entry($id, $name)));

        expect($report['lines'])->toBe([
            'Kit (k), version 42 of 2026-10-23T08:00:00Z: 5 sets',
            '  Hero · node 10:1 · Figma Ready for dev · fingerprint ' . $short('10:1', 'Hero') . ' · hero, import fingerprint the same',
            '  Card · node 20:1 · Figma not marked · fingerprint ' . $short('20:1', 'Card') . ' · card, import fingerprint differs',
            '  Banner · node 30:1 · Figma not marked · fingerprint ' . $short('30:1', 'Banner') . ' · banner-old, import fingerprint unknown (taken under another trimming: pull and build it again)',
            '    warning sync.set.nested: It is inside «Board» (frame), where Figma cannot mark it Ready for dev: move it onto its page or into a section.',
            '  Deep · node 40:1 · Figma unknown · fingerprint ' . $short('40:1', 'Deep') . ' · deep, import fingerprint unknown (built before the line: build it again)',
            '    warning sync.set.unlisted: It is not on a page or directly in a section, where the sync reads Figma\'s marks: it sits deeper (inside a frame or a nested section), so its status is unknown. Move it onto its page or into a section.',
            '  Gone · node 50:1 · Figma unknown · fingerprint none · gone, import fingerprint not compared (no Figma fingerprint)',
            '    warning sync.set.missing: The file has no node 50:1: it was deleted, or moved to another file.',
        ])
            ->and($report['errors'])->toBe(['Figma has no file Other1 (404).'])
            ->and($recorder->records)->toBe([
                ['k', '10:1', 'ready', $hero],
                ['k', '20:1', 'none', fl_fgs_pulled('20:1', fl_fgs_entry('20:1', 'Card'))],
                ['k', '30:1', 'none', fl_fgs_pulled('30:1', fl_fgs_entry('30:1', 'Banner'))],
                ['k', '40:1', 'unknown', fl_fgs_pulled('40:1', fl_fgs_entry('40:1', 'Deep'))],
                ['k', '50:1', 'unknown', null],
            ]);
    });

    it('syncs a file nothing is imported from, and says when there is no file to sync', function () {
        [, $source] = fl_fgs_small();
        $none = fl_fgs_catalog([]);
        $report = FigmaController::syncReport(new FigmaSync($source), $none, ['k'], new \celo4ever\fieldslibrary\figma\sync\NullSyncRecorder());

        expect($report['lines'][0])->toBe('Kit (k), version 42 of 2026-10-23T08:00:00Z: 3 sets')
            ->and(array_filter($report['lines'], static fn (string $l): bool => str_contains($l, ' · node ') && !str_ends_with($l, ' · not imported')))->toBe([])
            ->and($report['lines'])->toContain('  Card · node 20:1 · Figma not marked · fingerprint not read · not imported')
            ->and(FigmaController::syncReport(new FigmaSync($source), $none, [], new \celo4ever\fieldslibrary\figma\sync\NullSyncRecorder()))
            ->toBe(['lines' => ['No component imported from Figma yet: pass a file key (php craft fields-library/figma/sync <fileKey>).'], 'errors' => [], 'warnings' => []]);
    });
});

/**
 * A source that answers as $inner does, but refuses the nodes calls $refuse names: it gets each call's ids and its
 * number, from 1, and returns what to throw, or null to answer.
 */
final class FlFgsRefusingSource implements \celo4ever\fieldslibrary\figma\extract\FigmaSource
{
    /** @var list<list<string>> the ids of every nodes call, in order */
    public array $asked = [];

    // Pre:  none
    // Post: the source answers as $inner, refusing as $refuse says
    public function __construct(private readonly FlFgSource $inner, private readonly Closure $refuse)
    {
    }

    // Pre:  as FigmaSource::nodes()
    // Post: records the call; throws what $refuse returns for it, else answers as $inner
    public function nodes(string $fileKey, array $ids): array
    {
        $this->asked[] = $ids;
        $refusal = ($this->refuse)($ids, count($this->asked));
        if ($refusal !== null) {
            throw $refusal;
        }

        return $this->inner->nodes($fileKey, $ids);
    }

    // Pre:  as FigmaSource::images()
    // Post: as $inner
    public function images(string $fileKey, array $ids, float $scale): array
    {
        return $this->inner->images($fileKey, $ids, $scale);
    }

    // Pre:  as FigmaSource::svgs()
    // Post: as $inner
    public function svgs(string $fileKey, array $ids): array
    {
        return $this->inner->svgs($fileKey, $ids);
    }

    // Pre:  as FigmaSource::fills()
    // Post: as $inner
    public function fills(string $fileKey, array $refs): array
    {
        return $this->inner->fills($fileKey, $refs);
    }

    // Pre:  as FigmaSource::file()
    // Post: as $inner
    public function file(string $fileKey, int $depth): array
    {
        return $this->inner->file($fileKey, $depth);
    }
}
