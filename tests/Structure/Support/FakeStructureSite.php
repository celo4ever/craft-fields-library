<?php

namespace celo4ever\fieldslibrary\tests\Structure\Support;

use celo4ever\fieldslibrary\packages\structure\StructureSite;
use celo4ever\fieldslibrary\presets\Preset;

/**
 * StructureSite for the tests: the gate's answers and the site's components as given.
 */
final class FakeStructureSite implements StructureSite
{
    // Pre:  $taken are the handles the site's components hold; $conflicts the messages conflicts() answers
    // Post: the site answers as given
    public function __construct(
        public bool $admin = true,
        public bool $dev = true,
        public bool $elevatedSession = true,
        public array $taken = [],
        public array $conflictMessages = [],
        public array $places = [],
        public ?\Closure $check = null,
    ) {
    }

    /** @var list<Preset> the component's stored presets */
    public array $stored = [];

    /** @var list<Preset> the presets savePreset() was given */
    public array $saved = [];

    public int $reloads = 0;

    public bool $lockFree = true;

    /** @var list<string> each lock() and unlock(), as "lock <name>" and "unlock <name>" */
    public array $locks = [];

    public function lock(string $name): bool
    {
        if (!$this->lockFree) {
            return false;
        }
        $this->locks[] = "lock {$name}";

        return true;
    }

    public function unlock(string $name): void
    {
        $this->locks[] = "unlock {$name}";
    }

    public function presets(string $component): array
    {
        return array_values(array_filter($this->stored, static fn (Preset $preset): bool => $preset->component === $component));
    }

    public function savePreset(Preset $preset): array
    {
        $this->saved[] = $preset;

        return [];
    }

    public function reload(): void
    {
        $this->reloads++;
    }

    /** @var list<string> the handles installPresets() was given */
    public array $installed = [];

    public function installPresets(string $handle): array
    {
        $this->installed[] = $handle;

        return [];
    }

    public function check(string $dir): array
    {
        return $this->check === null ? [] : ($this->check)($dir);
    }

    public function isAdmin(): bool
    {
        return $this->admin;
    }

    public function devMode(): bool
    {
        return $this->dev;
    }

    public function elevated(): bool
    {
        return $this->elevatedSession;
    }

    public function has(string $handle): bool
    {
        return in_array($handle, $this->taken, true);
    }

    public function conflicts(array $model): array
    {
        return $this->conflictMessages;
    }

    /** @var list<array<string, mixed>> the places removedHolders() answers: what the installed layouts lose */
    public array $removedPlaces = [];

    public function removedHolders(array $model): array
    {
        return $this->removedPlaces;
    }

    /** @var list<array{0: array, 1: array, 2: array}> the uids each holders() call asked about */
    public array $asked = [];

    public function holders(array $layoutUids, array $listFieldUids, array $entryTypeUids = []): array
    {
        $this->asked[] = [$layoutUids, $listFieldUids, $entryTypeUids];

        return $layoutUids === [] && $listFieldUids === [] && $entryTypeUids === [] ? [] : $this->places;
    }
}
