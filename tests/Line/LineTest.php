<?php

use celo4ever\fieldslibrary\line\Ingest;
use celo4ever\fieldslibrary\line\ItemRef;
use celo4ever\fieldslibrary\line\Line;
use celo4ever\fieldslibrary\line\LineStore;
use celo4ever\fieldslibrary\line\Problem;
use celo4ever\fieldslibrary\line\channels\Channel;
use celo4ever\fieldslibrary\line\channels\Delivery;
use celo4ever\fieldslibrary\line\channels\Dossier;
use celo4ever\fieldslibrary\line\channels\Links;
use celo4ever\fieldslibrary\line\channels\ReportChannel;
use celo4ever\fieldslibrary\tests\Line\Support\MemoryTables;

require_once __DIR__ . '/support.php';

// The import line's rules over its tables (docs/figma/ASSEMBLY-LINE.md §1, §2, §3, §5): a check keeps, resolves and
// adds the automatic problems; a person's verdicts and problems; the history; the board; a channel's delivery.

// Pre:  $over replaces the reference's fields
// Post: returns the reference of the ilumnia-services import (imported, import fingerprint FL_FP_1)
function fl_li_ref(array $over = []): ItemRef
{
    $in = $over + ['fileKey' => FL_LN_FILE, 'nodeId' => FL_LN_NODE, 'name' => '03 / Services', 'handle' => FL_LN_HANDLE, 'imported' => true, 'importHash' => FL_FP_1];

    return new ItemRef($in['fileKey'], $in['nodeId'], $in['name'], $in['handle'], $in['imported'], $in['importHash']);
}

// Pre:  none
// Post: returns the drafts of the ilumnia-services plan with its added issues and, when $fidelity, the verify report
function fl_li_drafts(bool $fidelity = true): array
{
    [$structure, $styles, $content] = fl_ln_plan();

    return Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, $fidelity ? fl_ln_fidelity() : null);
}

// Pre:  $drafts are drafts
// Post: returns them without those whose code is one of $codes
function fl_li_without(array $drafts, string ...$codes): array
{
    return array_values(array_filter($drafts, static fn (array $d): bool => !in_array($d['code'], $codes, true)));
}

// Pre:  $line holds $ref's item
// Post: returns code => status of its problems (a manual one under 'manual #<id>')
function fl_li_statuses(Line $line, ItemRef $ref): array
{
    $out = [];
    foreach ($line->problems($line->item($ref)['id']) as $p) {
        $out[$p['code'] ?? "manual #{$p['id']}"] = $p['status'];
    }

    return $out;
}

$all = [...Line::PLAN_SOURCES, ...Line::VERIFY_SOURCES];

describe('a check', function () use ($all) {
    it('creates the item, adds every finding open at its default target and records the check', function () use ($all) {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $result = $line->check(fl_li_ref(), fl_li_drafts(), $all, 7);
        $item = $tables->of(LineStore::ITEMS)[0];
        $event = $tables->of(LineStore::EVENTS)[0];

        expect([$result['added'], $result['kept'], $result['reopened'], $result['resolved']])->toBe([14, 0, 0, 0])
            ->and($result['station'])->toBe('check')
            ->and($result['item']['name'])->toBe('03 / Services')
            ->and([$item['fileKey'], $item['nodeId'], $item['figmaStatus'], $item['verdict'] ?? null])->toBe([FL_LN_FILE, FL_LN_NODE, 'unknown', null])
            ->and(array_unique(array_column($result['problems'], 'status')))->toBe(['open'])
            ->and(array_count_values(array_column($result['problems'], 'target')))->toBe(['figma' => 4, 'importer' => 10])
            ->and(array_unique(array_column($result['problems'], 'createdBy')))->toBe([7])
            ->and($event['type'])->toBe('checked')
            ->and(json_decode($event['data'], true))->toBe(['added' => 14, 'kept' => 0, 'reopened' => 0, 'resolved' => 0, 'importHash' => FL_FP_1, 'sources' => $all])
            ->and($event['userId'])->toBe(7);
    });

    it('keeps what it finds again with its status and target, resolves what it no longer finds and adds what is new', function () use ($all) {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $ref = fl_li_ref();
        $first = $line->check($ref, fl_li_drafts(), $all, null);
        $ids = array_column($first['problems'], 'id', 'code');
        // A person sets one aside, moves one to the preset editor and resolves one the design fixes.
        $line->closeProblem($ref, $ids['translate.grid.align'], 'dismissed', 3);
        $line->moveProblem($ref, $ids['model.list.empty'], 'preset', 3);
        $line->closeProblem($ref, $ids['contract.layout'], 'resolved', 3);
        $manual = $line->addProblem($ref, 'The hover is too slow.', 'importer', 'cardService', null, null, null, 3)->data;

        // The second plan: the contract tree fixed in Figma, a new warning, the verify report still read.
        [$structure, $styles, $content] = fl_ln_plan();
        $structure['issues'] = array_values(array_filter($structure['issues'], static fn (array $i): bool => $i['code'] !== 'contract.tree'));
        $styles['issues'][] = ['code' => 'translate.stroke.paint', 'severity' => 'warning', 'node' => 'title', 'message' => 'A gradient stroke is left out.', 'data' => ['breakpoint' => 'lg']];
        $tables->now = '2026-10-23 11:00:00';
        $second = $line->check($ref, Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, fl_ln_fidelity()), $all, null);
        $statuses = fl_li_statuses($line, $ref);
        $byCode = array_column(array_filter($second['problems'], static fn (array $problem): bool => $problem['code'] !== null), null, 'code');

        expect([$second['added'], $second['kept'], $second['reopened'], $second['resolved']])->toBe([1, 12, 1, 1])
            ->and($statuses['contract.tree'])->toBe('resolved')
            ->and($byCode['contract.tree']['resolvedAt'])->toBe('2026-10-23T11:00:00+00:00')
            ->and($statuses['translate.stroke.paint'])->toBe('open')
            ->and($statuses['translate.grid.align'])->toBe('dismissed')
            ->and($statuses['model.list.empty'])->toBe('open')
            ->and($byCode['model.list.empty']['target'])->toBe('preset')
            // A resolved problem the check finds again is back: the design did not fix it.
            ->and($statuses['contract.layout'])->toBe('open')
            ->and($byCode['contract.layout']['resolvedAt'])->toBeNull()
            ->and($statuses["manual #{$manual['id']}"])->toBe('open')
            ->and(count($second['problems']))->toBe(16)
            ->and(array_column($tables->of(LineStore::ITEMS), 'id'))->toHaveCount(1);
    });

    it('leaves resolved a problem fixed in the preset editor, which the plan cannot see, and dismissed a false positive', function () use ($all) {
        $line = new Line((new MemoryTables())->store());
        $ref = fl_li_ref();
        $ids = array_column($line->check($ref, fl_li_drafts(), $all, null)['problems'], 'id', 'code');
        $line->moveProblem($ref, $ids['contract.token'], 'preset', null);
        $line->closeProblem($ref, $ids['contract.token'], 'resolved', null);
        $line->closeProblem($ref, $ids['translate.text.fills'], 'dismissed', null);
        $again = $line->check($ref, fl_li_drafts(), $all, null);

        expect([$again['added'], $again['kept'], $again['reopened'], $again['resolved']])->toBe([0, 14, 0, 0])
            ->and(fl_li_statuses($line, $ref)['contract.token'])->toBe('resolved')
            ->and(fl_li_statuses($line, $ref)['translate.text.fills'])->toBe('dismissed');
    });

    it('resolves a sent problem it no longer finds, and keeps one it finds again sent', function () use ($all) {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $ref = fl_li_ref();
        $ids = array_column($line->check($ref, fl_li_drafts(), $all, null)['problems'], 'id', 'code');
        $tables->rows[LineStore::PROBLEMS][$ids['contract.tree']]['status'] = 'sent';
        $tables->rows[LineStore::PROBLEMS][$ids['contract.layout']]['status'] = 'sent';
        $line->check($ref, fl_li_without(fl_li_drafts(), 'contract.tree'), $all, null);

        expect(fl_li_statuses($line, $ref)['contract.tree'])->toBe('resolved')
            ->and(fl_li_statuses($line, $ref)['contract.layout'])->toBe('sent');
    });

    it('updates a kept problem\'s text and place to the latest finding, its target kept', function () use ($all) {
        $line = new Line((new MemoryTables())->store());
        $ref = fl_li_ref();
        $ids = array_column($line->check($ref, fl_li_drafts(), $all, null)['problems'], 'id', 'code');
        $line->moveProblem($ref, $ids['contract.layout'], 'importer', null);
        $drafts = fl_li_drafts();
        foreach ($drafts as $i => $draft) {
            if ($draft['code'] === 'contract.layout') {
                $drafts[$i]['message'] = 'C8 · S3: “Cards” still has a maximum width.';
            }
        }
        $after = array_column($line->check($ref, $drafts, $all, null)['problems'], null, 'code');

        expect($after['contract.layout']['message'])->toBe('C8 · S3: “Cards” still has a maximum width.')
            ->and($after['contract.layout']['target'])->toBe('importer')
            ->and($after['contract.layout']['id'])->toBe($ids['contract.layout']);
    });

    it('touches no problem of a source it did not read: without a verify report, the fidelity and range problems stay', function () {
        $line = new Line((new MemoryTables())->store());
        $ref = fl_li_ref();
        $line->check($ref, fl_li_drafts(), [...Line::PLAN_SOURCES, ...Line::VERIFY_SOURCES], null);
        $planOnly = $line->check($ref, fl_li_drafts(false), Line::PLAN_SOURCES, null);
        $statuses = fl_li_statuses($line, $ref);

        expect($planOnly['resolved'])->toBe(0)
            ->and($statuses['fidelity.box.off'])->toBe('open')
            ->and($statuses['range.overflow'])->toBe('open');
    });

    it('resolves only the problems its own subject measured: the built package\'s (figma/check) or the stored presets\' («Check automatically»)', function () use ($all) {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $ref = fl_li_ref();
        $measured = static fn (): array => array_filter($tables->of(LineStore::PROBLEMS), static fn (array $p): bool => in_array($p['source'], Line::VERIFY_SOURCES, true));
        $line->check($ref, fl_li_drafts(), $all, 7, true);
        $console = $line->check($ref, fl_li_drafts(false), $all, null);

        expect(array_unique(array_column($measured(), 'subject')))->toBe([Problem::SUBJECT_PRESETS])
            ->and($console['resolved'])->toBe(0)
            ->and(array_unique(array_column($measured(), 'status')))->toBe(['open'])
            ->and(array_column(array_filter($tables->of(LineStore::PROBLEMS), static fn (array $p): bool => !in_array($p['source'], Line::VERIFY_SOURCES, true)), 'subject'))->toBe([]);

        // The console measures the same findings on the built package, which then answers for them.
        $line->check($ref, fl_li_drafts(), $all, null);
        $cp = $line->check($ref, fl_li_drafts(false), $all, 7, true);
        $again = $line->check($ref, fl_li_drafts(false), $all, null);

        expect(array_unique(array_column($measured(), 'subject')))->toBe([Problem::SUBJECT_PACKAGE])
            ->and($cp['resolved'])->toBe(0)
            ->and($again['resolved'])->toBe(count($measured()))
            ->and(array_unique(array_column($measured(), 'status')))->toBe(['resolved']);
    });

    it('resolves a measured problem recorded before subjects by either check, as before', function () use ($all) {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $ref = fl_li_ref();
        $line->check($ref, fl_li_drafts(), $all, null);
        foreach ($tables->rows[LineStore::PROBLEMS] as $id => $row) {
            unset($tables->rows[LineStore::PROBLEMS][$id]['subject']);
        }
        $cp = $line->check($ref, fl_li_drafts(false), $all, 7, true);

        expect($cp['resolved'])->toBeGreaterThan(0)
            ->and(fl_li_statuses($line, $ref)['fidelity.box.off'])->toBe('resolved');
    });

    it('never touches a manual problem, found or not', function () use ($all) {
        $line = new Line((new MemoryTables())->store());
        $ref = fl_li_ref();
        $manual = $line->addProblem($ref, 'The cards need more air.', 'figma', null, null, null, null, null)->data;
        $result = $line->check($ref, [], $all, null);

        expect($result['resolved'])->toBe(0)
            ->and(fl_li_statuses($line, $ref))->toBe(["manual #{$manual['id']}" => 'open']);
    });

    it('checks an item not imported yet, which then waits for its import', function () use ($all) {
        $line = new Line((new MemoryTables())->store());
        $result = $line->check(fl_li_ref(['imported' => false, 'handle' => null, 'importHash' => null]), fl_li_drafts(false), $all, null);

        expect($result['station'])->toBe('design')
            ->and($result['added'])->toBe(8);
    });

    it('writes nothing when the check fails part-way', function () use ($all) {
        $tables = new MemoryTables();
        $tables->failAt = 5;
        $line = new Line($tables->store());
        $drafts = fl_li_drafts();

        expect(fn () => $line->check(fl_li_ref(), $drafts, $all, null))->toThrow(RuntimeException::class, 'The store refused insert 5.')
            ->and($tables->rows)->toBe([LineStore::ITEMS => [], LineStore::PROBLEMS => [], LineStore::EVENTS => []]);
    });
});

describe('a verdict', function () use ($all) {
    it('refuses Ok while a problem is open or sent, and records Needs changes on the current import', function () use ($all) {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $ref = fl_li_ref();
        $line->check($ref, fl_li_drafts(), $all, null);
        $refused = $line->verdict($ref, 'ok', null, 5);
        $changes = $line->verdict($ref, 'review', '  The cards are too tight.  ', 5);
        $item = $tables->of(LineStore::ITEMS)[0];

        expect($refused->ok)->toBeFalse()
            ->and($refused->errors[0]['code'])->toBe('unresolved_problems')
            ->and($refused->errors[0]['message'])->toBe('14 problem(s) of this import are open or sent: resolve or dismiss them before Ok.')
            ->and($refused->data['problems'])->toHaveCount(14)
            ->and($changes->ok)->toBeTrue()
            ->and($changes->data['station'])->toBe('review')
            ->and([$item['verdict'], $item['verdictHash'], $item['verdictBy'], $item['verdictAt'], $item['note']])->toBe(['review', FL_FP_1, 5, '2026-10-23 10:00:00', 'The cards are too tight.'])
            ->and(array_column($tables->of(LineStore::EVENTS), 'type'))->toBe(['checked', 'verdict'])
            ->and(json_decode($tables->of(LineStore::EVENTS)[1]['data'], true))->toBe(['verdict' => 'review', 'importHash' => FL_FP_1, 'note' => 'The cards are too tight.']);
    });

    it('gives Ok once every problem is resolved or dismissed, a manual one included, and a new open problem makes it review', function () use ($all) {
        $line = new Line((new MemoryTables())->store());
        $ref = fl_li_ref();
        $problems = $line->check($ref, fl_li_drafts(), $all, null)['problems'];
        foreach ($problems as $i => $problem) {
            $line->closeProblem($ref, $problem['id'], $i % 2 === 0 ? 'resolved' : 'dismissed', null);
        }
        $ok = $line->verdict($ref, 'ok', null, null);
        $manual = $line->addProblem($ref, 'The title wraps at 1100 px.', 'preset', 'title', null, null, 'lg', null);

        expect($ok->ok)->toBeTrue()
            ->and($ok->data['station'])->toBe('ok')
            ->and($ok->data['verdict'])->toBe('ok')
            ->and($ok->data['note'])->toBeNull()
            ->and(Line::station($ref, $line->item($ref), $line->problems($ok->data['id'])))->toBe('review')
            ->and($manual->data['status'])->toBe('open');
    });

    it('counts only on the import it was given on: a rebuild starts at check', function () {
        $line = new Line((new MemoryTables())->store());
        $line->verdict(fl_li_ref(), 'ok', null, null);
        $rebuilt = fl_li_ref(['importHash' => FL_FP_2]);
        $item = $line->item($rebuilt);

        expect(Line::station(fl_li_ref(), $item, []))->toBe('ok')
            ->and(Line::station($rebuilt, $item, []))->toBe('check')
            ->and($item['verdictHash'])->toBe(FL_FP_1);
    });

    it('records an unknown import fingerprint as unknown, the lock built before the line', function () {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $outcome = $line->verdict(fl_li_ref(['importHash' => null]), 'review', '', null);

        expect($outcome->data['verdictHash'])->toBeNull()
            ->and($outcome->data['note'])->toBeNull()
            ->and($outcome->data['station'])->toBe('review');
    });

    it('refuses a verdict on nothing imported, an unknown verdict and a note too long, writing nothing', function () {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $notImported = $line->verdict(fl_li_ref(['imported' => false, 'handle' => null, 'importHash' => null]), 'ok', null, null);
        $unknown = $line->verdict(fl_li_ref(), 'maybe', null, null);
        $long = $line->verdict(fl_li_ref(), 'review', str_repeat('x', 5001), null);

        expect([$notImported->errors[0]['path'], $notImported->errors[0]['code']])->toBe(['verdict', 'not_imported'])
            ->and($notImported->errors[0]['message'])->toBe('Figma node 2087:4348 of file aBO6tKTGKPyZFnKAWRG9Vn has no package to judge: build it first.')
            ->and([$unknown->errors[0]['path'], $unknown->errors[0]['code']])->toBe(['verdict', 'invalid_value'])
            ->and([$long->errors[0]['path'], $long->errors[0]['code']])->toBe(['note', 'invalid_value'])
            ->and($tables->rows)->toBe([LineStore::ITEMS => [], LineStore::PROBLEMS => [], LineStore::EVENTS => []]);
    });
});

describe('a person\'s problems', function () use ($all) {
    it('adds a manual problem at the target chosen, placed as given, and records it', function () {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $added = $line->addProblem(fl_li_ref(), '  The button is the wrong blue.  ', 'figma', 'serviceButton', 'I220:4229;2021:4274;303:218', 'p-uid', 'lg', 4);
        $event = $tables->of(LineStore::EVENTS)[0];

        expect($added->ok)->toBeTrue()
            ->and(array_intersect_key($added->data, array_flip(['source', 'code', 'severity', 'message', 'target', 'cmsNode', 'figmaNodeId', 'presetUid', 'breakpoint', 'key', 'status', 'createdBy'])))->toBe([
                'source' => 'manual', 'code' => null, 'severity' => null, 'message' => 'The button is the wrong blue.', 'target' => 'figma',
                'figmaNodeId' => 'I220:4229;2021:4274;303:218', 'cmsNode' => 'serviceButton', 'presetUid' => 'p-uid', 'breakpoint' => 'lg', 'key' => null, 'status' => 'open', 'createdBy' => 4,
            ])
            ->and($added->data['dateCreated'])->toBe('2026-10-23T10:00:00+00:00')
            ->and([$event['type'], json_decode($event['data'], true), $event['userId']])->toBe(['problem', ['action' => 'added', 'problem' => $added->data['id'], 'target' => 'figma'], 4]);
    });

    it('refuses an empty or long message, an unknown target and an unknown breakpoint', function () {
        $line = new Line((new MemoryTables())->store());
        $refused = $line->addProblem(fl_li_ref(), '   ', 'designer', null, null, null, '2xl', null);
        $long = $line->addProblem(fl_li_ref(), str_repeat('x', 5001), 'figma', null, null, null, null, null);

        expect(array_map(static fn (array $e): string => "{$e['path']} {$e['code']}", $refused->errors))->toBe(['message required', 'target invalid_value', 'breakpoint invalid_value'])
            ->and($long->errors[0]['code'])->toBe('invalid_value');
    });

    it('moves a problem to another target and closes it, recording each change once', function () use ($all) {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $ref = fl_li_ref();
        $id = $line->check($ref, fl_li_drafts(false), Line::PLAN_SOURCES, null)['problems'][0]['id'];
        $moved = $line->moveProblem($ref, $id, 'preset', 2);
        $same = $line->moveProblem($ref, $id, 'preset', 2);
        $tables->now = '2026-10-23 12:00:00';
        $resolved = $line->closeProblem($ref, $id, 'resolved', 2);
        $again = $line->closeProblem($ref, $id, 'resolved', 2);
        $events = array_map(static fn (array $e): array => json_decode($e['data'], true), array_slice($tables->of(LineStore::EVENTS), 1));

        expect($moved->data['target'])->toBe('preset')
            ->and($same->ok)->toBeTrue()
            ->and([$resolved->data['status'], $resolved->data['resolvedBy'], $resolved->data['resolvedAt']])->toBe(['resolved', 2, '2026-10-23T12:00:00+00:00'])
            ->and($again->ok)->toBeTrue()
            ->and($events)->toBe([
                ['action' => 'moved', 'problem' => $id, 'from' => 'figma', 'to' => 'preset'],
                ['action' => 'resolved', 'problem' => $id, 'from' => 'open'],
            ]);
    });

    it('keeps the note of what resolved a problem in its event, trimmed, and refuses a note too long', function () use ($all) {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $ref = fl_li_ref();
        $id = $line->check($ref, fl_li_drafts(false), Line::PLAN_SOURCES, null)['problems'][0]['id'];
        $long = $line->closeProblem($ref, $id, 'resolved', 2, str_repeat('x', Problem::MESSAGE_MAX + 1));
        $resolved = $line->closeProblem($ref, $id, 'resolved', 2, "  Bound the card's gap to spacing/24.  ");
        $events = $tables->of(LineStore::EVENTS);

        expect($long->errors[0])->toBe(['path' => 'note', 'code' => 'invalid_value', 'message' => 'The note is longer than 5000 characters.'])
            ->and($resolved->data['status'])->toBe('resolved')
            ->and(json_decode(end($events)['data'], true))->toBe(['action' => 'resolved', 'problem' => $id, 'from' => 'open', 'note' => "Bound the card's gap to spacing/24."]);
    });

    it('records on every event the client a person acted through, and nothing on the CP\'s', function () use ($all) {
        $tables = new MemoryTables();
        $ref = fl_li_ref();
        (new Line($tables->store(), true, 'Claude Code'))->requestCheck($ref, 'Fixed.', 7);
        (new Line($tables->store()))->requestCheck($ref, 'Checked.', 7);

        expect(array_map(static fn (array $e): array => json_decode($e['data'], true), $tables->of(LineStore::EVENTS)))->toBe([['note' => 'Fixed.', 'via' => 'Claude Code'], ['note' => 'Checked.']]);
    });

    it('records a request to check an import with its note, and refuses one for a set no package imports', function () use ($all) {
        $tables = new MemoryTables();
        $line = new Line($tables->store([3 => 'Grace Hopper']));
        $ref = fl_li_ref();
        $requested = $line->requestCheck($ref, ' Fixed the gap in the preset. ', 3);
        $unimported = $line->requestCheck(fl_li_ref(['imported' => false, 'handle' => null]), 'Fixed.', 3);
        $history = $line->history((int) $line->item($ref)['id']);

        expect($requested->ok)->toBeTrue()
            ->and($requested->data['station'])->toBe('check')
            ->and(array_map(static fn (array $e): array => [$e['type'], $e['data'], $e['userName']], $history))->toBe([['check_requested', ['note' => 'Fixed the gap in the preset.'], 'Grace Hopper']])
            ->and($unimported->errors[0]['code'])->toBe('not_imported');
    });

    it('refuses a problem of another item, an unknown one, a status a person does not set and an unknown target', function () use ($all) {
        $line = new Line((new MemoryTables())->store());
        $ref = fl_li_ref();
        $id = $line->check($ref, fl_li_drafts(false), Line::PLAN_SOURCES, null)['problems'][0]['id'];
        $other = fl_li_ref(['nodeId' => '1:1']);
        $line->addProblem($other, 'Elsewhere.', 'figma', null, null, null, null, null);

        expect($line->closeProblem($other, $id, 'resolved', null)->errors[0]['code'])->toBe('not_found')
            ->and($line->closeProblem($ref, 999, 'dismissed', null)->errors[0])->toBe(['path' => 'problem', 'code' => 'not_found', 'message' => 'Figma node 2087:4348 of file aBO6tKTGKPyZFnKAWRG9Vn has no problem #999.'])
            ->and($line->closeProblem($ref, $id, 'open', null)->errors[0]['path'])->toBe('status')
            ->and($line->closeProblem($ref, $id, 'sent', null)->errors[0]['path'])->toBe('status')
            ->and($line->moveProblem($ref, $id, 'somewhere', null)->errors[0]['path'])->toBe('target')
            ->and($line->moveProblem($other, $id, 'preset', null)->errors[0]['code'])->toBe('not_found');
    });
});

describe('the history', function () use ($all) {
    it('lists the item\'s events oldest first, decoded, with who did them', function () use ($all) {
        $tables = new MemoryTables();
        $line = new Line($tables->store([5 => 'Alex']));
        $ref = fl_li_ref();
        $line->check($ref, fl_li_drafts(false), Line::PLAN_SOURCES, null);
        $line->verdict($ref, 'review', 'Tighter.', 5);
        $history = $line->history($line->item($ref)['id']);

        expect(array_column($history, 'type'))->toBe(['checked', 'verdict'])
            ->and($history[1]['data'])->toBe(['verdict' => 'review', 'importHash' => FL_FP_1, 'note' => 'Tighter.'])
            ->and([$history[0]['userName'], $history[1]['userId'], $history[1]['userName']])->toBe([null, 5, 'Alex'])
            ->and($history[1]['dateCreated'])->toBe('2026-10-23T10:00:00+00:00')
            ->and(Line::EVENTS)->toBe(['synced', 'checked', 'verdict', 'problem', 'sent', 'comment_resolved', 'check_requested']);
    });
});

describe('the board', function () use ($all) {
    it('gives every import its station and unresolved count, then the stored items no package names', function () use ($all) {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $services = fl_li_ref();
        $hero = fl_li_ref(['nodeId' => '251:917', 'name' => '01', 'handle' => 'ilumnia-hero']);
        $other = fl_li_ref(['fileKey' => 'K2', 'nodeId' => '9:9', 'name' => 'Card', 'handle' => 'kit-card']);
        $line->check($services, fl_li_drafts(false), Line::PLAN_SOURCES, null);
        $line->verdict($hero, 'ok', null, null);
        $line->addProblem(fl_li_ref(['nodeId' => '77:1', 'name' => 'Next', 'imported' => false, 'handle' => null, 'importHash' => null]), 'Ready soon.', 'figma', null, null, null, null, null);
        $board = $line->board([$hero, $services, $other]);
        $row = static fn (array $r): string => ($r['ref']->handle ?? $r['ref']->nodeId) . " {$r['station']} {$r['unresolved']}";

        expect(array_map($row, $board))->toBe(['ilumnia-hero ok 0', 'ilumnia-services check 8', 'kit-card check 0', '77:1 design 1'])
            ->and($board[3]['ref']->imported)->toBeFalse()
            ->and($board[3]['ref']->name)->toBe('Next')
            ->and(array_map($row, $line->board([$hero, $services, $other], 'K2')))->toBe(['kit-card check 0'])
            ->and($line->stations([$hero, $services, $other]))->toBe([
                'ilumnia-hero' => ['station' => 'ok', 'openProblems' => 0],
                'ilumnia-services' => ['station' => 'check', 'openProblems' => 8],
                'kit-card' => ['station' => 'check', 'openProblems' => 0],
            ]);
    });

    it('reads a sync\'s Figma status and fingerprint: a moved design is ready or in design again', function () {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $ref = fl_li_ref();
        $line->verdict($ref, 'ok', null, null);
        $tables->rows[LineStore::ITEMS][1] = ['figmaStatus' => 'ready', 'figmaHash' => FL_FP_9] + $tables->rows[LineStore::ITEMS][1];
        $ready = $line->stations([$ref]);
        $tables->rows[LineStore::ITEMS][1]['figmaStatus'] = 'none';

        expect($ready[FL_LN_HANDLE]['station'])->toBe('ready')
            ->and($line->stations([$ref])[FL_LN_HANDLE]['station'])->toBe('design');
    });
});

describe('a channel\'s delivery', function () use ($all) {
    it('hands the channel the problems it takes and marks what it posted sent, with its reference', function () use ($all) {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $ref = fl_li_ref();
        $line->check($ref, fl_li_drafts(false), Line::PLAN_SOURCES, null);
        $poster = new class () implements Channel {
            public ?Dossier $seen = null;

            public function key(): string
            {
                return 'figma';
            }

            public function takes(array $problem): bool
            {
                return $problem['target'] === 'figma' && $problem['status'] === 'open';
            }

            public function deliver(Dossier $dossier): Delivery
            {
                $this->seen = $dossier;

                return new Delivery(null, array_fill_keys(array_column($dossier->problems, 'id'), 'comment-42'));
            }
        };
        $delivery = $line->deliver($poster, $ref, new Links(FL_LN_FILE, FL_LN_HANDLE, static fn (string $p, array $q): string => "/admin/{$p}"), 9);
        $statuses = fl_li_statuses($line, $ref);
        $sent = $tables->of(LineStore::EVENTS)[1];

        expect(array_column($poster->seen->problems, 'code'))->toBe(['contract.tree', 'interpret.layer.unsupported', 'contract.layout', 'contract.token'])
            ->and($poster->seen->station)->toBe('check')
            ->and($poster->seen->counts)->toBe(['open' => 8, 'sent' => 0, 'resolved' => 0, 'dismissed' => 0])
            ->and($delivery->refs)->toHaveCount(4)
            ->and([$statuses['contract.tree'], $statuses['contract.token'], $statuses['translate.grid.align']])->toBe(['sent', 'sent', 'open'])
            ->and(array_unique(array_column(array_filter($line->problems(1), static fn (array $p): bool => $p['status'] === 'sent'), 'channelRef')))->toBe(['comment-42'])
            ->and([$sent['type'], json_decode($sent['data'], true)['channel'], $sent['userId']])->toBe(['sent', 'figma', 9]);
    });

    it('changes nothing for the report, which posts nothing', function () use ($all) {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $ref = fl_li_ref();
        $line->check($ref, fl_li_drafts(false), Line::PLAN_SOURCES, null);
        $before = $tables->rows;
        $delivery = $line->deliver(new ReportChannel(), $ref, new Links(FL_LN_FILE, FL_LN_HANDLE, static fn (string $p, array $q): string => "/admin/{$p}"), null);

        expect($tables->rows)->toBe($before)
            ->and($delivery->refs)->toBe([])
            ->and($delivery->output)->toStartWith('# Import review: “03 / Services” (ilumnia-services)');
    });

    it('reports an item the line has no row of yet, with no problem', function () {
        $line = new Line((new MemoryTables())->store());
        $delivery = $line->deliver(new ReportChannel(), fl_li_ref(), new Links(FL_LN_FILE, FL_LN_HANDLE, static fn (string $p, array $q): string => "/admin/{$p}"), null);

        expect($delivery->output)->toContain('- Station: To check')
            ->and($delivery->output)->toContain('- Problems to fix: none; not listed: 0 resolved, 0 dismissed.');
    });
});

describe('recordSync', function () {
    it('keeps the imported and the marked sets of a sync, and leaves a file\'s other sets out', function () {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $part = ['nodeId' => '9:1', 'name' => 'Card / Step', 'figmaStatus' => 'none', 'figmaHash' => FL_FP_1];
        $marked = ['nodeId' => '9:2', 'name' => 'Testimonials', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_2];
        $imported = ['nodeId' => FL_LN_NODE, 'name' => '03 / Services', 'figmaStatus' => 'none', 'figmaHash' => FL_FP_1];

        expect($line->recordSync(FL_LN_FILE, $part, false))->toBeNull()
            ->and($line->recordSync(FL_LN_FILE, $marked, false)['figmaStatus'])->toBe('ready')
            ->and($line->recordSync(FL_LN_FILE, $imported, true)['figmaHash'])->toBe(FL_FP_1)
            ->and(array_column($tables->of(LineStore::ITEMS), 'nodeId'))->toBe(['9:2', FL_LN_NODE])
            ->and(array_column($tables->of(LineStore::EVENTS), 'type'))->toBe(['synced', 'synced']);
    });

    it('logs a sync only when the Figma status or the fingerprint changed, and keeps a set the line already holds', function () {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $set = ['nodeId' => '9:2', 'name' => 'Testimonials', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1];
        $line->recordSync(FL_LN_FILE, $set, false);
        $line->recordSync(FL_LN_FILE, $set, false);
        $line->recordSync(FL_LN_FILE, ['figmaStatus' => 'none'] + $set, false);
        $line->recordSync(FL_LN_FILE, ['figmaStatus' => 'none', 'figmaHash' => FL_FP_2] + $set, false);

        expect(array_map(static fn (array $e): array => json_decode($e['data'], true), $tables->of(LineStore::EVENTS)))->toBe([
            ['figmaStatus' => 'ready', 'figmaHash' => FL_FP_1],
            ['figmaStatus' => 'none', 'figmaHash' => FL_FP_1],
            ['figmaStatus' => 'none', 'figmaHash' => FL_FP_2],
        ])
            ->and($tables->of(LineStore::ITEMS)[0]['figmaHash'] ?? array_values($tables->of(LineStore::ITEMS))[0]['figmaHash'])->toBe(FL_FP_2);
    });

    it('keeps the fingerprint of a set whose answer was not read, so a too large answer hides no design change (SECURITY-REVIEW-2026-11.md F20)', function () {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $set = ['nodeId' => FL_LN_NODE, 'name' => '03 / Services', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1, 'read' => true];
        $line->recordSync(FL_LN_FILE, $set, true);
        $line->recordSync(FL_LN_FILE, ['figmaHash' => null, 'read' => false] + $set, true);
        $line->recordSync(FL_LN_FILE, ['figmaStatus' => 'none', 'figmaHash' => null, 'read' => false] + $set, true);

        expect(array_values($tables->of(LineStore::ITEMS))[0]['figmaHash'])->toBe(FL_FP_1)
            ->and(array_map(static fn (array $e): array => json_decode($e['data'], true), $tables->of(LineStore::EVENTS)))->toBe([
                ['figmaStatus' => 'ready', 'figmaHash' => FL_FP_1],
                ['figmaStatus' => 'none', 'figmaHash' => FL_FP_1],
            ]);
    });
});

describe('recordPull', function () {
    it('takes the fingerprint a pull read, so a sync older than the pull does not send its fresh import back to Ready to import', function () {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $line->recordSync(FL_LN_FILE, ['nodeId' => FL_LN_NODE, 'name' => '03 / Services', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1], true);
        $fresh = fl_li_ref(['importHash' => FL_FP_2]);
        $stale = Line::station($fresh, $line->item($fresh), []);
        $row = $line->recordPull(FL_LN_FILE, FL_LN_NODE, '03 / Services', FL_FP_2);

        expect($stale)->toBe('ready')
            ->and($row['figmaHash'])->toBe(FL_FP_2)
            ->and($row['figmaStatus'])->toBe('ready')
            ->and(Line::station($fresh, $line->item($fresh), []))->toBe('check')
            ->and(array_map(static fn (array $e): array => json_decode($e['data'], true), $tables->of(LineStore::EVENTS)))->toBe([
                ['figmaStatus' => 'ready', 'figmaHash' => FL_FP_1],
                ['figmaStatus' => 'ready', 'figmaHash' => FL_FP_2],
            ])
            ->and($line->recordPull(FL_LN_FILE, FL_LN_NODE, '03 / Services', FL_FP_2))->toMatchArray(['figmaHash' => FL_FP_2])
            ->and($tables->of(LineStore::EVENTS))->toHaveCount(2);
    });

    it('adds no item for a set the line does not hold: the sync adds it', function () {
        $tables = new MemoryTables();
        $line = new Line($tables->store());

        expect($line->recordPull(FL_LN_FILE, '9:9', 'Hero', FL_FP_1))->toBeNull()
            ->and($tables->of(LineStore::ITEMS))->toBe([]);
    });
});

describe('a site without the plugin makers\' QA (Settings::$importerQa off, docs/figma/ASSEMBLY-LINE.md §2)', function () use ($all) {
    it('offers Figma and the preset editor only, and starts what would go to the importer in the preset editor', function () use ($all) {
        $tables = new MemoryTables();
        $line = new Line($tables->store(), false);
        $result = $line->check(fl_li_ref(), fl_li_drafts(), $all, null);

        expect($line->targets())->toBe([Problem::TARGET_FIGMA => 'In Figma', Problem::TARGET_PRESET => 'In the preset editor'])
            ->and(array_count_values(array_column($result['problems'], 'target')))->toBe(['figma' => 4, 'preset' => 10])
            ->and(Problem::targets(true))->toBe(Problem::TARGETS)
            ->and(Problem::defaultTarget(Problem::SOURCE_FIDELITY, false))->toBe(Problem::TARGET_PRESET)
            ->and(Problem::defaultTarget(Problem::SOURCE_FIDELITY))->toBe(Problem::TARGET_IMPORTER)
            ->and(Problem::defaultTarget(Problem::SOURCE_CONTRACT, false))->toBe(Problem::TARGET_FIGMA);
    });

    it('is the default: the setting is off unless a site\'s config/fields-library.php turns it on', function () {
        expect((new \celo4ever\fieldslibrary\models\Settings())->importerQa)->toBeFalse()
            ->and(\celo4ever\fieldslibrary\BaseFields::importerQa())->toBeFalse();
    });

    it('refuses a problem added or moved to the importer, naming the targets it offers', function () use ($all) {
        $tables = new MemoryTables();
        $line = new Line($tables->store(), false);
        $ref = fl_li_ref();
        $result = $line->check($ref, fl_li_drafts(), $all, null);
        $added = $line->addProblem($ref, 'The arrow is missing.', Problem::TARGET_IMPORTER, null, null, null, null, null);
        $moved = $line->moveProblem($ref, (int) $result['problems'][0]['id'], Problem::TARGET_IMPORTER, null);

        expect($added->ok)->toBeFalse()
            ->and($added->errors[0])->toMatchArray(['path' => 'target', 'message' => 'The target must be one of: figma, preset.'])
            ->and($moved->ok)->toBeFalse()
            ->and($moved->errors[0]['path'])->toBe('target')
            ->and($line->addProblem($ref, 'The arrow is missing.', Problem::TARGET_PRESET, null, null, null, null, null)->ok)->toBeTrue();
    });
});

describe('the build a verdict is given on (launch decision 14)', function () {
    it('records the reference\'s build hash, and an import carries its fingerprint and its build', function () {
        $tables = new MemoryTables();
        $line = new Line($tables->store());
        $ref = new ItemRef(FL_LN_FILE, FL_LN_NODE, '03 / Services', FL_LN_HANDLE, true, FL_FP_1, 'build-1');
        $line->check($ref, fl_li_without(fl_li_drafts(false), ...array_column(fl_li_drafts(false), 'code')), [], null);
        $line->verdict($ref, 'review', null, 5);

        $import = ItemRef::ofImport(FL_LN_HANDLE, ['fileKey' => FL_LN_FILE, 'nodeId' => FL_LN_NODE, 'fingerprint' => FL_FP_1, 'build' => 'abc']);

        expect($tables->of(LineStore::ITEMS)[0]['verdictHash'])->toBe('build-1')
            ->and($import->importHash)->toBe(FL_FP_1)
            ->and($import->buildHash)->toBe(sha1(FL_FP_1 . ':abc'))
            ->and(ItemRef::ofImport(FL_LN_HANDLE, ['fileKey' => FL_LN_FILE, 'nodeId' => FL_LN_NODE, 'fingerprint' => FL_FP_1])->buildHash)->toBe(FL_FP_1);
    });
});
