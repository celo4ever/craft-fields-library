<?php

namespace celo4ever\fieldslibrary\render;

use celo4ever\fieldslibrary\presets\Preset;

// Per-request memo over a PresetSource: each uid and each component default is looked up once, misses
// included (fix N21: otherwise every button would query the default button style again).
/** @internal */
final class CachedPresets implements PresetSource
{
    /** @var array<string, ?Preset> */
    private array $byUid = [];

    /** @var array<string, ?Preset> */
    private array $defaults = [];

    // Pre:  none
    // Post: lookups go to $inner once per key
    public function __construct(private readonly PresetSource $inner)
    {
    }

    // Pre:  none
    // Post: as PresetSource::byUid(), memoized
    public function byUid(string $uid): ?Preset
    {
        if (!array_key_exists($uid, $this->byUid)) {
            $this->byUid[$uid] = $this->inner->byUid($uid);
        }

        return $this->byUid[$uid];
    }

    // Pre:  none
    // Post: as PresetSource::defaultFor(), memoized; the default is also cached under its uid
    public function defaultFor(string $component): ?Preset
    {
        if (!array_key_exists($component, $this->defaults)) {
            $default = $this->inner->defaultFor($component);
            $this->defaults[$component] = $default;
            if ($default !== null) {
                $this->byUid[$default->uid] ??= $default;
            }
        }

        return $this->defaults[$component];
    }
}
