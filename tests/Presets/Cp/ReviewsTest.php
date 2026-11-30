<?php

use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\services\Reviews;

// The preset review flag (docs/specs/P4-CONTRACTS.md §0.2.3, §7.4): one DB row per preset with status
// open|resolved, a note, the user and dates; POST api/presets/<uid>/review works while read-only; GET
// api/reviews lists the reviews of existing presets, filtered by status.

// Pre:  none
// Post: returns Reviews over an in-memory table; $rows (by reference) is the table and $clock the time it reads
function fl_rv_stack(?array &$rows, ?string &$clock): Reviews
{
    $rows = [];
    $clock = '2026-10-15 10:00:00';
    $ids = 0;
    $uids = 0;

    return new Reviews(
        static function (?string $presetUid, ?string $status) use (&$rows): array {
            $found = array_values(array_filter($rows, static fn (array $r): bool => ($presetUid === null || $r['presetUid'] === $presetUid) && ($status === null || $r['status'] === $status)));
            usort($found, static fn (array $a, array $b): int => [$b['dateUpdated'], $b['id']] <=> [$a['dateUpdated'], $a['id']]);

            return $found;
        },
        static function (array $row) use (&$rows, &$ids): array {
            $row['id'] = ++$ids;
            $rows[$row['id']] = $row;

            return $row;
        },
        static function (int $id, array $changes) use (&$rows): array {
            $rows[$id] = array_replace($rows[$id], $changes);

            return $rows[$id];
        },
        static function (string $presetUid) use (&$rows): int {
            $before = count($rows);
            $rows = array_filter($rows, static fn (array $r): bool => $r['presetUid'] !== $presetUid);

            return $before - count($rows);
        },
        static function () use (&$clock): string {
            return $clock;
        },
        static function () use (&$uids): string {
            return sprintf('00000000-0000-4000-9000-%012d', ++$uids);
        },
        static fn (array $ids): array => array_intersect_key([1 => 'Admin', 2 => 'Editor'], array_flip($ids)),
    );
}

// Pre:  none
// Post: returns a preset of $component with $uid
function fl_rv_preset(string $uid, string $component = 'hero', string $handle = 'split', string $name = 'Split'): Preset
{
    return new Preset($uid, $component, 'default', $handle, $name, 1, []);
}

const FL_RV_A = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
const FL_RV_B = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
const FL_RV_GONE = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';

describe('Reviews::parseUpdate', function () {
    it('accepts {status, note} with a trimmed note, and knows whether the note was sent', function () {
        expect(Reviews::parseUpdate(['status' => 'open', 'note' => '  Check the CTA  ']))->toBe(['data' => ['status' => 'open', 'note' => 'Check the CTA', 'hasNote' => true], 'errors' => []])
            ->and(Reviews::parseUpdate(['status' => 'resolved'])['data'])->toBe(['status' => 'resolved', 'note' => null, 'hasNote' => false])
            ->and(Reviews::parseUpdate(['status' => 'resolved', 'note' => '   '])['data'])->toBe(['status' => 'resolved', 'note' => null, 'hasNote' => true])
            ->and(Reviews::parseUpdate(['status' => 'open', 'note' => null])['data'])->toBe(['status' => 'open', 'note' => null, 'hasNote' => true]);
    });

    it('rejects a missing or unknown status, a non-string note, a long note and a non-object body', function () {
        expect(Reviews::parseUpdate([])['errors'])->toBe([['path' => 'status', 'code' => 'required', 'message' => "'status' is required: open or resolved."]])
            ->and(Reviews::parseUpdate(['status' => 'revisar'])['errors'][0]['code'])->toBe('invalid_value')
            ->and(Reviews::parseUpdate(['status' => 'open', 'note' => 5])['errors'][0])->toBe(['path' => 'note', 'code' => 'invalid_type', 'message' => "'note' must be a string or null."])
            ->and(Reviews::parseUpdate(['status' => 'open', 'note' => str_repeat('x', Reviews::NOTE_MAX + 1)])['errors'][0]['path'])->toBe('note')
            ->and(Reviews::parseUpdate(['open'])['errors'][0]['code'])->toBe('invalid_type')
            ->and(Reviews::parseUpdate('open')['data'])->toBeNull();
    });
});

describe('storing a review', function () {
    it('creates one row per preset, then updates it; an absent note keeps the stored one', function () {
        $reviews = fl_rv_stack($rows, $clock);
        $first = $reviews->set(FL_RV_A, 'open', 'Spacing is off', true, 1);
        $clock = '2026-10-15 11:00:00';
        $second = $reviews->set(FL_RV_A, 'resolved', null, false, 2);
        $clock = '2026-10-15 12:00:00';
        $third = $reviews->set(FL_RV_A, 'open', null, true, 2);

        expect(count($rows))->toBe(1)
            ->and($first)->toMatchArray(['id' => 1, 'presetUid' => FL_RV_A, 'status' => 'open', 'note' => 'Spacing is off', 'userId' => 1, 'dateCreated' => '2026-10-15 10:00:00', 'dateUpdated' => '2026-10-15 10:00:00', 'uid' => '00000000-0000-4000-9000-000000000001'])
            ->and($second)->toMatchArray(['id' => 1, 'status' => 'resolved', 'note' => 'Spacing is off', 'userId' => 2, 'dateCreated' => '2026-10-15 10:00:00', 'dateUpdated' => '2026-10-15 11:00:00'])
            ->and($third)->toMatchArray(['status' => 'open', 'note' => null, 'dateUpdated' => '2026-10-15 12:00:00'])
            ->and($reviews->rowFor(FL_RV_A)['id'])->toBe(1)
            ->and($reviews->rowFor(FL_RV_B))->toBeNull();

        $reviews->removeFor(FL_RV_A);
        expect($rows)->toBe([]);
    });

    it('answers POST api/presets/<uid>/review: 404, 400 or 200 with the payload', function () {
        $reviews = fl_rv_stack($rows, $clock);
        $preset = fl_rv_preset(FL_RV_A);

        expect(ApiEnvelope::fromOutcome($reviews->submit(null, FL_RV_GONE, ['status' => 'open'], 1)))->toBe(['status' => 404, 'body' => ['ok' => false, 'errors' => [['path' => 'uid', 'code' => 'not_found', 'message' => 'No preset with uid ' . FL_RV_GONE . '.']]]])
            ->and(ApiEnvelope::fromOutcome($reviews->submit($preset, FL_RV_A, ['status' => 'maybe'], 1))['status'])->toBe(400)
            ->and($rows)->toBe([]);

        $ok = ApiEnvelope::fromOutcome($reviews->submit($preset, FL_RV_A, ['status' => 'open', 'note' => 'Check'], 1));
        expect($ok['status'])->toBe(200)
            ->and($ok['body']['data'])->toBe([
                'id' => 1,
                'uid' => '00000000-0000-4000-9000-000000000001',
                'presetUid' => FL_RV_A,
                'status' => 'open',
                'note' => 'Check',
                'userId' => 1,
                'userName' => 'Admin',
                'dateCreated' => '2026-10-15T10:00:00+00:00',
                'dateUpdated' => '2026-10-15T10:00:00+00:00',
                'component' => 'hero',
                'handle' => 'split',
                'presetName' => 'Split',
            ]);
    });

    it('is not a write the read-only gate refuses (review is DB-only)', function () {
        expect(ApiEnvelope::gate('review', true, true, false))->toBeNull()
            ->and(ApiEnvelope::gate('reviews', false, true, false))->toBeNull()
            ->and(ApiEnvelope::gate('usage', false, true, false))->toBeNull()
            ->and(ApiEnvelope::gate('review', true, false, true)['status'])->toBe(403);
    });
});

describe('GET api/reviews', function () {
    it('lists the reviews of existing presets, newest first, filtered by status and component', function () {
        $reviews = fl_rv_stack($rows, $clock);
        $a = fl_rv_preset(FL_RV_A);
        $b = fl_rv_preset(FL_RV_B, 'nav', 'links-left', 'Links left');
        $reviews->set(FL_RV_A, 'open', 'A', true, 1);
        $clock = '2026-10-15 11:00:00';
        $reviews->set(FL_RV_B, 'resolved', 'B', true, null);
        $clock = '2026-10-15 12:00:00';
        $reviews->set(FL_RV_GONE, 'open', 'deleted preset', true, 1);
        $presets = [$a, $b];

        expect(array_column($reviews->listing($presets), 'presetUid'))->toBe([FL_RV_B, FL_RV_A])
            ->and(array_column($reviews->listing($presets, 'open'), 'presetUid'))->toBe([FL_RV_A])
            ->and(array_column($reviews->listing($presets, null, 'nav'), 'presetUid'))->toBe([FL_RV_B])
            ->and($reviews->listing($presets, 'resolved')[0]['userName'])->toBeNull()
            ->and($reviews->openCounts($presets))->toBe(['hero' => 1])
            ->and(ApiEnvelope::fromOutcome($reviews->search($presets, 'open', null))['body']['data'][0]['presetName'])->toBe('Split')
            ->and(ApiEnvelope::fromOutcome($reviews->search($presets, 'pending', null)))->toBe(['status' => 400, 'body' => ['ok' => false, 'errors' => [['path' => 'status', 'code' => 'invalid_value', 'message' => "'status' must be open or resolved."]]]]);
    });
});

describe('the install migration', function () {
    it('creates the §7.4 columns', function () {
        $source = file_get_contents(dirname(__DIR__, 3) . '/src/migrations/Install.php');

        expect($source)->toContain("'presetUid' => \$this->char(36)->notNull()")
            ->and($source)->toContain("'status' => \$this->string(16)->notNull()->defaultValue('open')")
            ->and($source)->toContain("'note' => \$this->text()->null()")
            ->and($source)->toContain("'userId' => \$this->integer()->null()")
            ->and($source)->toContain("\$this->createIndex(null, self::REVIEWS, ['presetUid'], false)")
            ->and($source)->toContain("\$this->addForeignKey(null, self::REVIEWS, ['userId'], Table::USERS, ['id'], 'SET NULL', null)")
            ->and(Reviews::TABLE)->toBe('{{%fieldslibrary_preset_reviews}}');
    });
});
