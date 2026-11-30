<?php

namespace celo4ever\fieldslibrary\services;

use Craft;
use craft\db\Query;
use craft\elements\User;
use craft\helpers\Db;
use craft\helpers\StringHelper;
use celo4ever\fieldslibrary\presets\Outcome;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\ValidationOutcome;

/**
 * The preset review flag (docs/specs/P4-CONTRACTS.md §0.2.3, §7.4). One row per preset in
 * fieldslibrary_preset_reviews holds its current review: status 'open' (needs a look) or 'resolved', a
 * note, the user who set it and the dates. It is environment-local workflow state, so it lives in the DB
 * only, never in Project Config, and it can be written while presets are read-only.
 *
 * The storage is a set of closures, so the logic runs against fakes; craft() wires the DB ones.
 *
 * @internal
 */
final class Reviews
{
    public const TABLE = '{{%fieldslibrary_preset_reviews}}';

    public const STATUS_OPEN = 'open';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUSES = [self::STATUS_OPEN, self::STATUS_RESOLVED];

    // Longest note accepted, in characters.
    public const NOTE_MAX = 5000;

    // Pre:  $find(?presetUid, ?status) returns the stored rows matching (null = any), newest dateUpdated
    //       first; $insert(row) stores a row and returns it with its id; $update(id, changes) stores the
    //       changes and returns the whole row; $delete(presetUid) removes that preset's rows; $now()
    //       returns the current UTC time as 'Y-m-d H:i:s'; $newUid() a fresh UUID; $userNames(ids)
    //       returns id => name for the users that exist
    // Post: the service is ready; nothing is read until a method is called
    public function __construct(
        private readonly \Closure $find,
        private readonly \Closure $insert,
        private readonly \Closure $update,
        private readonly \Closure $delete,
        private readonly \Closure $now,
        private readonly \Closure $newUid,
        private readonly ?\Closure $userNames = null,
    ) {
    }

    // Pre:  Craft is bootstrapped
    // Post: returns the service over the DB table, Craft's clock and its users. Until the table exists
    //       (the plugin's Install migration creates it), reads find nothing, removals do nothing and
    //       writes throw
    public static function craft(): self
    {
        $ready = Craft::$app->getDb()->tableExists(self::TABLE);
        $select = static function () use ($ready): Query {
            if (!$ready) {
                throw new \RuntimeException('The preset reviews table is missing: run the fields-library migrations.');
            }

            return (new Query())
                ->select(['id', 'presetUid', 'status', 'note', 'userId', 'dateCreated', 'dateUpdated', 'uid'])
                ->from([self::TABLE]);
        };

        return new self(
            static function (?string $presetUid, ?string $status) use ($select, $ready): array {
                if (!$ready) {
                    return [];
                }
                $query = $select()->orderBy(['dateUpdated' => SORT_DESC, 'id' => SORT_DESC]);
                if ($presetUid !== null) {
                    $query->andWhere(['presetUid' => $presetUid]);
                }
                if ($status !== null) {
                    $query->andWhere(['status' => $status]);
                }

                return $query->all();
            },
            static function (array $row) use ($select): array {
                Db::insert(self::TABLE, $row);
                $id = (int) Craft::$app->getDb()->getLastInsertID();

                return $select()->where(['id' => $id])->one() ?: $row + ['id' => $id];
            },
            static function (int $id, array $changes) use ($select): array {
                Db::update(self::TABLE, $changes, ['id' => $id], [], false);

                return $select()->where(['id' => $id])->one() ?: [];
            },
            static fn (string $presetUid): int => $ready ? Db::delete(self::TABLE, ['presetUid' => $presetUid]) : 0,
            static fn (): string => (string) Db::prepareDateForDb(new \DateTime('now', new \DateTimeZone('UTC'))),
            static fn (): string => StringHelper::UUID(),
            static function (array $ids): array {
                $names = [];
                foreach (User::find()->id($ids)->status(null)->all() as $user) {
                    $names[(int) $user->id] = (string) ($user->getFriendlyName() ?? $user->username);
                }

                return $names;
            },
        );
    }

    // Pre:  none
    // Post: returns ['data' => ['status' => string, 'note' => ?string, 'hasNote' => bool], 'errors' => list]
    //       for a POST api/presets/<uid>/review body: status is required and one of STATUSES; note, when
    //       the key is present, is null or a string (trimmed, '' read as null) of at most NOTE_MAX
    //       characters; hasNote says whether the body set the note at all
    public static function parseUpdate(mixed $body): array
    {
        $errors = [];
        if (!is_array($body) || ($body !== [] && array_is_list($body))) {
            return ['data' => null, 'errors' => [ValidationOutcome::error('', PresetManager::E_INVALID_TYPE, 'The body must be an object {status, note}.')]];
        }

        $status = $body['status'] ?? null;
        if ($status === null) {
            $errors[] = ValidationOutcome::error('status', PresetManager::E_REQUIRED, "'status' is required: " . implode(' or ', self::STATUSES) . '.');
        } elseif (!is_string($status) || !in_array($status, self::STATUSES, true)) {
            $errors[] = ValidationOutcome::error('status', PresetManager::E_INVALID, "'status' must be " . implode(' or ', self::STATUSES) . '.');
        }

        $hasNote = array_key_exists('note', $body);
        $note = $hasNote ? $body['note'] : null;
        if ($note !== null && !is_string($note)) {
            $errors[] = ValidationOutcome::error('note', PresetManager::E_INVALID_TYPE, "'note' must be a string or null.");
            $note = null;
        } elseif (is_string($note)) {
            $note = trim($note);
            if (mb_strlen($note) > self::NOTE_MAX) {
                $errors[] = ValidationOutcome::error('note', PresetManager::E_INVALID, "'note' is longer than " . self::NOTE_MAX . ' characters.');
            }
            $note = $note === '' ? null : $note;
        }

        return [
            'data' => $errors === [] ? ['status' => $status, 'note' => $note, 'hasNote' => $hasNote] : null,
            'errors' => $errors,
        ];
    }

    // Pre:  none
    // Post: returns true for null or one of STATUSES
    public static function isStatusFilter(?string $status): bool
    {
        return $status === null || in_array($status, self::STATUSES, true);
    }

    // Pre:  none
    // Post: returns the stored review row of $presetUid (the newest when several exist), or null
    public function rowFor(string $presetUid): ?array
    {
        return ($this->find)($presetUid, null)[0] ?? null;
    }

    // Pre:  $status is in STATUSES; $note is null or at most NOTE_MAX characters
    // Post: preset $presetUid's review row holds $status, the note ($note when $setNote, else the stored
    //       one), $userId and dateUpdated = now; a row is created (dateCreated = now, a new uid) when the
    //       preset had none; returns the stored row
    public function set(string $presetUid, string $status, ?string $note, bool $setNote, ?int $userId): array
    {
        $now = ($this->now)();
        $existing = $this->rowFor($presetUid);
        if ($existing === null) {
            return ($this->insert)([
                'presetUid' => $presetUid,
                'status' => $status,
                'note' => $note,
                'userId' => $userId,
                'dateCreated' => $now,
                'dateUpdated' => $now,
                'uid' => ($this->newUid)(),
            ]);
        }

        $changes = ['status' => $status, 'userId' => $userId, 'dateUpdated' => $now];
        if ($setNote) {
            $changes['note'] = $note;
        }

        return ($this->update)((int) $existing['id'], $changes);
    }

    // Pre:  none
    // Post: preset $presetUid has no review row
    public function removeFor(string $presetUid): void
    {
        ($this->delete)($presetUid);
    }

    // Pre:  $presets are the stored presets (any order)
    // Post: returns the review payloads of the stored presets, filtered by $status and $component (null =
    //       any), newest first, one per preset; rows of presets that no longer exist are left out
    public function listing(array $presets, ?string $status = null, ?string $component = null): array
    {
        $byUid = [];
        foreach ($presets as $preset) {
            if ($component === null || $preset->component === $component) {
                $byUid[$preset->uid] = $preset;
            }
        }

        $rows = [];
        foreach (($this->find)(null, $status) as $row) {
            $uid = (string) $row['presetUid'];
            if (isset($byUid[$uid]) && !isset($rows[$uid])) {
                $rows[$uid] = $row;
            }
        }

        $names = $this->userNames(array_column($rows, 'userId'));

        return array_values(array_map(fn (array $row): array => self::payload($row, $byUid[(string) $row['presetUid']], $names[(int) ($row['userId'] ?? 0)] ?? null), $rows));
    }

    // Pre:  $row is a stored row; $preset the preset it belongs to, when known
    // Post: returns the API shape {id, uid, presetUid, status, note, userId, userName, dateCreated,
    //       dateUpdated} plus component, handle and presetName when $preset is given; dates are ISO 8601
    //       UTC strings
    public static function payload(array $row, ?Preset $preset = null, ?string $userName = null): array
    {
        $payload = [
            'id' => isset($row['id']) ? (int) $row['id'] : null,
            'uid' => isset($row['uid']) ? (string) $row['uid'] : null,
            'presetUid' => (string) $row['presetUid'],
            'status' => (string) $row['status'],
            'note' => isset($row['note']) && $row['note'] !== '' ? (string) $row['note'] : null,
            'userId' => isset($row['userId']) ? (int) $row['userId'] : null,
            'userName' => $userName,
            'dateCreated' => self::isoDate($row['dateCreated'] ?? null),
            'dateUpdated' => self::isoDate($row['dateUpdated'] ?? null),
        ];
        if ($preset !== null) {
            $payload += ['component' => $preset->component, 'handle' => $preset->handle, 'presetName' => $preset->name];
        }

        return $payload;
    }

    // Pre:  $preset is the stored preset with uid $uid, or null when there is none; $userId is the current user
    // Post: POST api/presets/<uid>/review: 'not_found' at 'uid' without a preset, the body errors
    //       (parseUpdate()), else the stored review payload with its user's name, after set(); never refused
    //       for read-only (the review is DB-only)
    public function submit(?Preset $preset, string $uid, mixed $body, ?int $userId): Outcome
    {
        if ($preset === null) {
            return Outcome::failure([ValidationOutcome::error('uid', PresetManager::E_NOT_FOUND, "No preset with uid {$uid}.")]);
        }
        $parsed = self::parseUpdate($body);
        if ($parsed['errors'] !== []) {
            return Outcome::failure($parsed['errors']);
        }
        $data = $parsed['data'];
        $row = $this->set($preset->uid, $data['status'], $data['note'], $data['hasNote'], $userId);
        $names = $this->userNames([$row['userId'] ?? null]);

        return Outcome::success(self::payload($row, $preset, $names[(int) ($row['userId'] ?? 0)] ?? null));
    }

    // Pre:  $presets are the stored presets
    // Post: GET api/reviews[?status=&component=]: listing(), or 'invalid_value' at 'status' for a status that
    //       is not one of STATUSES
    public function search(array $presets, ?string $status, ?string $component): Outcome
    {
        if (!self::isStatusFilter($status)) {
            return Outcome::failure([ValidationOutcome::error('status', PresetManager::E_INVALID, "'status' must be " . implode(' or ', self::STATUSES) . '.')]);
        }

        return Outcome::success($this->listing($presets, $status, $component));
    }

    // Pre:  $presets are the stored presets
    // Post: returns component => number of presets with an open review
    public function openCounts(array $presets): array
    {
        $counts = [];
        foreach ($this->listing($presets, self::STATUS_OPEN) as $review) {
            $counts[$review['component']] = ($counts[$review['component']] ?? 0) + 1;
        }

        return $counts;
    }

    // Pre:  none
    // Post: returns id => name for the non-null ids, through the userNames closure ([] without one)
    private function userNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn (mixed $id): int => (int) $id, $ids))));
        if ($ids === [] || $this->userNames === null) {
            return [];
        }

        return ($this->userNames)($ids);
    }

    // Pre:  none
    // Post: returns a DB datetime (UTC) as 'Y-m-d\TH:i:sP' in UTC, or null for an empty or unreadable value
    private static function isoDate(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM);
        } catch (\Exception) {
            return null;
        }
    }
}
