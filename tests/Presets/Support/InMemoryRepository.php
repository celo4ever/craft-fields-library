<?php

namespace celo4ever\fieldslibrary\tests\Presets\Support;

use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetRepository;

/**
 * PresetRepository in memory. Like MySQL's JSON column it does not keep object key order: settings are
 * stored with every map ksorted, so reads only come back canonical if the caller re-canonicalizes.
 * Every write is logged.
 */
final class InMemoryRepository implements PresetRepository
{
    /** @var array<string, Preset> uid => stored preset */
    public array $rows = [];

    /** @var list<array{0: string, 1: string}> [operation, uid] per write */
    public array $writes = [];

    private int $nextId = 1;

    // Pre:  none
    // Post: returns the stored preset with $uid, or null
    public function findByUid(string $uid): ?Preset
    {
        return $this->rows[$uid] ?? null;
    }

    // Pre:  none
    // Post: returns the first stored preset of $component with $handle (by id), or null
    public function findByHandle(string $component, string $handle): ?Preset
    {
        foreach ($this->sorted() as $preset) {
            if ($preset->component === $component && $preset->handle === $handle) {
                return $preset;
            }
        }

        return null;
    }

    // Pre:  none
    // Post: returns the presets of $component (all when null) ordered by component, sortOrder, name, id
    public function findAll(?string $component = null): array
    {
        $rows = array_values(array_filter($this->sorted(), static fn (Preset $p) => $component === null || $p->component === $component));
        usort($rows, static fn (Preset $a, Preset $b) => [$a->component, $a->sortOrder, $a->name, $a->id] <=> [$b->component, $b->sortOrder, $b->name, $b->id]);

        return $rows;
    }

    // Pre:  none
    // Post: returns the presets of $component flagged isDefault, ordered by sortOrder, name, id
    public function findDefaults(string $component): array
    {
        return array_values(array_filter($this->findAll($component), static fn (Preset $p) => $p->isDefault));
    }

    // Pre:  $preset->uid is non-empty
    // Post: the row for $preset->uid holds $preset with ksorted settings, keeping its id and dateCreated
    public function upsert(Preset $preset): void
    {
        $existing = $this->rows[$preset->uid] ?? null;
        $this->rows[$preset->uid] = $preset->with([
            'settings' => self::ksortDeep($preset->settings),
            'sortOrder' => $preset->sortOrder ?? 0,
            'id' => $existing?->id ?? $this->nextId++,
            'dateCreated' => $existing?->dateCreated ?? '2026-10-14 10:00:00',
            'dateUpdated' => '2026-10-14 10:00:00',
        ]);
        $this->writes[] = ['upsert', $preset->uid];
    }

    // Pre:  none
    // Post: no row with $uid exists
    public function deleteByUid(string $uid): void
    {
        unset($this->rows[$uid]);
        $this->writes[] = ['delete', $uid];
    }

    // Pre:  none
    // Post: returns the highest sortOrder among $component's presets, or -1
    public function maxSortOrder(string $component): int
    {
        $orders = array_map(static fn (Preset $p) => (int) $p->sortOrder, array_filter($this->rows, static fn (Preset $p) => $p->component === $component));

        return $orders === [] ? -1 : max($orders);
    }

    // Pre:  none
    // Post: returns the rows ordered by id
    private function sorted(): array
    {
        $rows = array_values($this->rows);
        usort($rows, static fn (Preset $a, Preset $b) => $a->id <=> $b->id);

        return $rows;
    }

    // Pre:  none
    // Post: returns $map with every nested map ksorted
    private static function ksortDeep(array $map): array
    {
        foreach ($map as $key => $value) {
            if (is_array($value)) {
                $map[$key] = self::ksortDeep($value);
            }
        }
        ksort($map, SORT_STRING);

        return $map;
    }
}
