<?php

namespace celo4ever\fieldslibrary\line;

use Craft;
use craft\db\Query;
use craft\elements\User;
use craft\helpers\Db;
use craft\helpers\StringHelper;
use celo4ever\fieldslibrary\figma\toolkit\Naming;

/**
 * The rows of the import assembly line (docs/figma/ASSEMBLY-LINE.md §5): its items, their problems and their
 * history, in three DB tables. Environment-local workflow state, like the preset reviews (services\Reviews):
 * DB only, never Project Config, so it is written where presets are read-only.
 *
 * The storage is a set of closures over a table, so the line's rules run against fakes; craft() wires the DB
 * ones. Rows are handed back as stored; Line reads them through the payloads.
 *
 * @internal
 */
final class LineStore
{
    public const ITEMS = '{{%fieldslibrary_import_items}}';

    public const PROBLEMS = '{{%fieldslibrary_import_problems}}';

    public const EVENTS = '{{%fieldslibrary_import_events}}';

    // Pre:  $find(table, where) returns the rows of that table matching $where (column => value, a list being
    //       any of its values, null being NULL), by id ascending; $insert(table, row) stores a row and returns it
    //       with its id; $update(table, id, changes) stores the changes and returns the whole row; $atomic(work)
    //       runs $work in one transaction and returns its result; $now() returns the current UTC time as
    //       'Y-m-d H:i:s'; $newUid() a fresh UUID; $userNames(ids) returns id => name for the users that exist;
    //       $delete(table, where) deletes the rows of that table matching $where (as $find's)
    // Post: the store is ready; nothing is read until a method is called
    public function __construct(
        private readonly \Closure $find,
        private readonly \Closure $insert,
        private readonly \Closure $update,
        private readonly \Closure $atomic,
        private readonly \Closure $now,
        private readonly \Closure $newUid,
        private readonly ?\Closure $userNames = null,
        private readonly ?\Closure $delete = null,
    ) {
    }

    // Pre:  Craft is bootstrapped
    // Post: returns whether the line's three tables exist (the plugin's migrations create them)
    public static function available(): bool
    {
        $db = Craft::$app->getDb();

        return $db->tableExists(self::ITEMS) && $db->tableExists(self::PROBLEMS) && $db->tableExists(self::EVENTS);
    }

    // Pre:  Craft is bootstrapped
    // Post: returns the store over the DB tables, Craft's clock and its users. Until the tables exist (the
    //       plugin's migrations create them), reads find nothing and writes throw
    public static function craft(): self
    {
        $db = Craft::$app->getDb();
        $ready = self::available();
        $missing = static fn (): \RuntimeException => new \RuntimeException('The import line tables are missing: run php craft up (the fields-library migrations).');

        return new self(
            static fn (string $table, array $where): array => $ready ? (new Query())->from([$table])->where($where)->orderBy(['id' => SORT_ASC])->all() : [],
            static function (string $table, array $row) use ($ready, $missing, $db): array {
                if (!$ready) {
                    throw $missing();
                }
                Db::insert($table, $row);
                $id = (int) $db->getLastInsertID();

                return (new Query())->from([$table])->where(['id' => $id])->one() ?: $row + ['id' => $id];
            },
            static function (string $table, int $id, array $changes) use ($ready, $missing): array {
                if (!$ready) {
                    throw $missing();
                }
                Db::update($table, $changes, ['id' => $id], [], false);

                return (new Query())->from([$table])->where(['id' => $id])->one() ?: [];
            },
            static fn (\Closure $work): mixed => $db->transaction(static fn (): mixed => $work()),
            static fn (): string => (string) Db::prepareDateForDb(new \DateTime('now', new \DateTimeZone('UTC'))),
            static fn (): string => StringHelper::UUID(),
            static function (array $ids): array {
                $names = [];
                foreach (User::find()->id($ids)->status(null)->all() as $user) {
                    $names[(int) $user->id] = (string) ($user->getFriendlyName() ?? $user->username);
                }

                return $names;
            },
            static function (string $table, array $where) use ($ready, $missing): int {
                if (!$ready) {
                    throw $missing();
                }

                return Db::delete($table, $where);
            },
        );
    }

    // Pre:  none
    // Post: returns the item row of Figma node $nodeId of file $fileKey, its key byte for byte, or null
    public function item(string $fileKey, string $nodeId): ?array
    {
        return self::sameKeys(($this->find)(self::ITEMS, ['fileKey' => $fileKey, 'nodeId' => $nodeId]), [$fileKey])[0] ?? null;
    }

    // Pre:  none
    // Post: returns the item rows of the files $fileKeys (null: every file), their keys byte for byte, by id
    public function items(?array $fileKeys = null): array
    {
        $rows = ($this->find)(self::ITEMS, $fileKeys === null ? [] : ['fileKey' => array_values($fileKeys)]);

        return $fileKeys === null ? $rows : self::sameKeys($rows, $fileKeys);
    }

    // Pre:  $rows are item rows; $fileKeys are Figma file keys
    // Post: returns the rows whose fileKey is one of $fileKeys byte for byte, in order. The import catalogue, its guards
    //       and the webhook throttle tell files apart byte for byte, while the column compares by the database's
    //       collation (case-insensitive by Craft's default on MySQL): one identity, one comparison
    private static function sameKeys(array $rows, array $fileKeys): array
    {
        $keys = array_flip(array_map('strval', $fileKeys));

        return array_values(array_filter($rows, static fn (array $row): bool => isset($keys[(string) ($row['fileKey'] ?? '')])));
    }

    // Pre:  none
    // Post: returns how many of the items $itemIds there are, and of their problems and history, ['items', 'problems',
    //       'events']
    public function countItems(array $itemIds): array
    {
        $itemIds = array_values($itemIds);

        return $itemIds === [] ? ['items' => 0, 'problems' => 0, 'events' => 0] : [
            'items' => count(($this->find)(self::ITEMS, ['id' => $itemIds])),
            'problems' => count(($this->find)(self::PROBLEMS, ['itemId' => $itemIds])),
            'events' => count(($this->find)(self::EVENTS, ['itemId' => $itemIds])),
        ];
    }

    // Pre:  the store was given $delete
    // Post: deletes the items $itemIds with their problems and history, in one transaction; returns how many of each went
    //       (countItems())
    public function deleteItems(array $itemIds): array
    {
        $itemIds = array_values($itemIds);
        if ($itemIds === []) {
            return $this->countItems([]);
        }
        $delete = $this->delete ?? throw new \LogicException('This line store deletes nothing.');

        return ($this->atomic)(function () use ($itemIds, $delete): array {
            $counts = $this->countItems($itemIds);
            $delete(self::EVENTS, ['itemId' => $itemIds]);
            $delete(self::PROBLEMS, ['itemId' => $itemIds]);
            $delete(self::ITEMS, ['id' => $itemIds]);

            return $counts;
        });
    }

    // Pre:  $row holds an item's columns but its dates and uid
    // Post: stores it with dateCreated and dateUpdated now and a new uid; returns the stored row
    public function insertItem(array $row): array
    {
        $now = ($this->now)();

        return ($this->insert)(self::ITEMS, $row + ['dateCreated' => $now, 'dateUpdated' => $now, 'uid' => ($this->newUid)()]);
    }

    // Pre:  item $id exists
    // Post: stores $changes and dateUpdated now; returns the stored row
    public function updateItem(int $id, array $changes): array
    {
        return ($this->update)(self::ITEMS, $id, $changes + ['dateUpdated' => ($this->now)()]);
    }

    // Pre:  none
    // Post: returns the problem rows of the items $itemIds whose status is one of $statuses (null: any), by id
    public function problems(array $itemIds, ?array $statuses = null): array
    {
        if ($itemIds === []) {
            return [];
        }
        $where = ['itemId' => array_values($itemIds)];
        if ($statuses !== null) {
            $where['status'] = array_values($statuses);
        }

        return ($this->find)(self::PROBLEMS, $where);
    }

    // Pre:  none
    // Post: returns problem row $id, or null
    public function problem(int $id): ?array
    {
        return ($this->find)(self::PROBLEMS, ['id' => $id])[0] ?? null;
    }

    // Pre:  $row holds a problem's columns but its dates and uid
    // Post: stores it with dateCreated and dateUpdated now and a new uid; returns the stored row
    public function insertProblem(array $row): array
    {
        $now = ($this->now)();

        return ($this->insert)(self::PROBLEMS, $row + ['dateCreated' => $now, 'dateUpdated' => $now, 'uid' => ($this->newUid)()]);
    }

    // Pre:  problem $id exists
    // Post: stores $changes and dateUpdated now; returns the stored row
    public function updateProblem(int $id, array $changes): array
    {
        return ($this->update)(self::PROBLEMS, $id, $changes + ['dateUpdated' => ($this->now)()]);
    }

    // Pre:  item $itemId exists; $type is one of Line::EVENTS
    // Post: stores the event, its data in the JSON column, dated now; returns the stored row
    public function insertEvent(int $itemId, string $type, array $data, ?int $userId): array
    {
        return ($this->insert)(self::EVENTS, [
            'itemId' => $itemId,
            'type' => $type,
            // The array itself: the DB layer encodes a JSON column's value, so an encoded string would be stored
            // as a JSON string.
            'data' => $data,
            'userId' => $userId,
            'dateCreated' => ($this->now)(),
            'uid' => ($this->newUid)(),
        ]);
    }

    // Pre:  none
    // Post: returns the event rows of item $itemId, oldest first
    public function events(int $itemId): array
    {
        return ($this->find)(self::EVENTS, ['itemId' => $itemId]);
    }

    // Pre:  $work only uses this store
    // Post: runs $work in one transaction (every write of it stored, or none) and returns its result
    public function atomic(\Closure $work): mixed
    {
        return ($this->atomic)($work);
    }

    // Pre:  none
    // Post: returns the current UTC time as 'Y-m-d H:i:s'
    public function now(): string
    {
        return ($this->now)();
    }

    // Pre:  none
    // Post: returns id => name for the non-null ids, through the userNames closure ([] without one), each name one
    //       line (Naming::oneLine()): a person names themselves, and the history prints one event per line
    public function userNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn (mixed $id): int => (int) $id, $ids))));
        if ($ids === [] || $this->userNames === null) {
            return [];
        }

        return array_map(static fn (mixed $name): string => Naming::oneLine((string) $name), ($this->userNames)($ids));
    }
}
