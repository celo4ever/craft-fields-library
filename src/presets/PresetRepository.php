<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * Access to the fieldslibrary_presets cache. upsert() and deleteByUid() are called only from the Project
 * Config handlers (PresetManager::applyConfig()/removeConfig()), which makes them the only DB writers.
 *
 * @internal
 */
interface PresetRepository
{
    // Pre:  none
    // Post: returns the stored preset with uid $uid, or null
    public function findByUid(string $uid): ?Preset;

    // Pre:  none
    // Post: returns the stored preset of $component with handle $handle, or null
    public function findByHandle(string $component, string $handle): ?Preset;

    // Pre:  none
    // Post: returns the stored presets of $component (every component when null), ordered by component,
    //       sortOrder, name, id
    public function findAll(?string $component = null): array;

    // Pre:  none
    // Post: returns the stored presets of $component flagged isDefault, ordered by sortOrder, name, id
    //       (at most one unless Project Config arrived with several)
    public function findDefaults(string $component): array;

    // Pre:  $preset->uid is non-empty and $preset->sortOrder is resolved
    // Post: the row with $preset->uid holds $preset's values, inserted if it did not exist
    public function upsert(Preset $preset): void;

    // Pre:  none
    // Post: no row with uid $uid exists
    public function deleteByUid(string $uid): void;

    // Pre:  none
    // Post: returns the highest sortOrder among $component's presets, or -1 when it has none
    public function maxSortOrder(string $component): int;
}
