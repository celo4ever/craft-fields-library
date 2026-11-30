<?php

namespace celo4ever\fieldslibrary\packages\structure;

use celo4ever\fieldslibrary\presets\Preset;

/**
 * What the Structure mode API asks of the site (docs/specs/STRUCTURE-MODE.md §7): the gate's facts and the site's
 * components, so StructureApi runs without Craft in its tests. CraftStructureSite is Craft's.
 *
 * @internal
 */
interface StructureSite
{
    // Pre:  none
    // Post: returns true once the named lock is held (waiting a few seconds for another holder), false when it is not
    public function lock(string $name): bool;

    // Pre:  lock($name) returned true
    // Post: the lock is released
    public function unlock(string $name): void;

    // Pre:  none
    // Post: returns whether the current user is an admin
    public function isAdmin(): bool;

    // Pre:  none
    // Post: returns whether Craft runs in devMode
    public function devMode(): bool;

    // Pre:  none
    // Post: returns whether the current user's session is elevated (the password confirmed lately)
    public function elevated(): bool;

    // Pre:  none
    // Post: returns whether a component of the site's library holds $handle
    public function has(string $handle): bool;

    // Pre:  $model is PackageModel::complete()'s
    // Post: returns a message per Craft object the model creates whose handle another uid holds; [] when none does
    public function conflicts(array $model): array;

    // Pre:  $layoutUids are field layout element uids, $listFieldUids Matrix field uids, $entryTypeUids the item entry
    //       types of those lists
    // Post: returns the places, {elementId, kind, title, cpUrl}, where removing those fields or lists would lose content
    //       (Usage::contentHolders()); [] when none holds any
    public function holders(array $layoutUids, array $listFieldUids, array $entryTypeUids = []): array;

    // Pre:  $model is PackageModel::complete()'s for an entry type
    // Post: returns the places where content is held under layout elements Craft has installed for the package and
    //       $model no longer keeps (ContentModelApplier::removedHolders()); [] when none
    public function removedHolders(array $model): array;

    // Pre:  none
    // Post: returns the stored presets of $component
    public function presets(string $component): array;

    // Pre:  $preset is a stored preset with new settings
    // Post: saves it, validated against the component's current files; returns its errors, [] when saved
    public function savePreset(Preset $preset): array;

    // Pre:  none
    // Post: the site reads its components' files again, so presets validate against files written in this request
    public function reload(): void;

    // Pre:  the package $handle was just written
    // Post: installs its shipped presets (a Project Config write, as a preset save; no migration runs); returns their
    //       errors, [] when installed
    public function installPresets(string $handle): array;

    // Pre:  $dir holds a component package
    // Post: returns the package validator's problems ({code, file, place, message}), its presets rendered; [] when
    //       none
    public function check(string $dir): array;
}
