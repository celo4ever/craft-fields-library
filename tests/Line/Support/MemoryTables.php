<?php

namespace celo4ever\fieldslibrary\tests\Line\Support;

use celo4ever\fieldslibrary\line\LineStore;

/**
 * The import line's three tables in memory, behind the closures LineStore takes, so the line's rules run without
 * a database: rows keyed by id, a where map of equalities (a list for any of its values, null for NULL) as the
 * DB's hash condition, a transaction that puts every table back when its work throws, and a clock a test moves.
 * A JSON column stores what the DB layer gives the database and reads back its JSON text, as Query does: the value
 * encoded once, so a value the caller encoded itself comes back as a JSON string, as it would from MySQL.
 */
final class MemoryTables
{
    /** @var array<string, list<string>> table => its JSON columns (the migrations' json()) */
    public const JSON_COLUMNS = [LineStore::EVENTS => ['data']];

    /** @var array<string, array<int, array>> table => id => row */
    public array $rows = [LineStore::ITEMS => [], LineStore::PROBLEMS => [], LineStore::EVENTS => []];

    public string $now = '2026-10-23 10:00:00';

    // The insert that throws, counting from 1 (null: none), so a test sees a write fail part-way.
    public ?int $failAt = null;

    private int $inserts = 0;

    /** @var array<string, int> table => its last id */
    private array $ids = [];

    private int $uids = 0;

    // Pre:  $caseInsensitive compares strings as MySQL's default collation does (utf8mb4_0900_ai_ci), letter case aside
    // Post: the tables are empty
    public function __construct(private readonly bool $caseInsensitive = false)
    {
    }

    // Pre:  $names maps user id => name for the users that exist
    // Post: returns a LineStore over these tables
    public function store(array $names = []): LineStore
    {
        return new LineStore(
            fn (string $table, array $where): array => array_values(array_filter($this->rows[$table], fn (array $row): bool => $this->matches($row, $where))),
            function (string $table, array $row): array {
                if (++$this->inserts === $this->failAt) {
                    throw new \RuntimeException("The store refused insert {$this->inserts}.");
                }
                $row['id'] = $this->ids[$table] = ($this->ids[$table] ?? 0) + 1;
                foreach (self::JSON_COLUMNS[$table] ?? [] as $column) {
                    if (array_key_exists($column, $row) && $row[$column] !== null) {
                        $row[$column] = json_encode($row[$column], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    }
                }
                $this->rows[$table][$row['id']] = $row;

                return $row;
            },
            function (string $table, int $id, array $changes): array {
                $this->rows[$table][$id] = array_replace($this->rows[$table][$id], $changes);

                return $this->rows[$table][$id];
            },
            function (\Closure $work): mixed {
                $before = $this->rows;
                try {
                    return $work();
                } catch (\Throwable $e) {
                    $this->rows = $before;

                    throw $e;
                }
            },
            fn (): string => $this->now,
            fn (): string => sprintf('00000000-0000-4000-9000-%012d', ++$this->uids),
            static fn (array $ids): array => array_intersect_key($names, array_flip($ids)),
            function (string $table, array $where): int {
                $before = count($this->rows[$table]);
                $this->rows[$table] = array_filter($this->rows[$table], fn (array $row): bool => !$this->matches($row, $where));

                return $before - count($this->rows[$table]);
            },
        );
    }

    // Pre:  $where maps column => value (a list for any of its values, null for NULL)
    // Post: returns whether $row matches every equality, as the DB's hash condition (letter case aside in the
    //       case-insensitive mode)
    private function matches(array $row, array $where): bool
    {
        $equal = fn (mixed $a, mixed $b): bool => $this->caseInsensitive && is_string($a) && is_string($b) ? strcasecmp($a, $b) === 0 : (string) $a === (string) $b;
        foreach ($where as $column => $value) {
            $stored = $row[$column] ?? null;
            $match = is_array($value)
                ? array_filter($value, static fn (mixed $v): bool => $equal($stored, $v)) !== []
                : ($value === null ? $stored === null : $equal($stored, $value));
            if (!$match) {
                return false;
            }
        }

        return true;
    }

    // Pre:  none
    // Post: returns the rows of $table, by id
    public function of(string $table): array
    {
        return array_values($this->rows[$table]);
    }
}
