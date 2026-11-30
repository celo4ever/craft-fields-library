<?php

namespace celo4ever\fieldslibrary\tests\Render\Support;

use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\render\PresetSource;

/**
 * PresetSource over presets held in memory: by default the plugin's shipped preset files
 * (src/components/<component>/presets/*.json, the 63 shipped v2 presets), each with its file's uid.
 * Counts lookups so tests can check the renderer's memoization.
 */
final class ShippedPresetSource implements PresetSource
{
    /** @var array<string, Preset> */
    private array $presets = [];

    public int $uidLookups = 0;

    public int $defaultLookups = 0;

    // Pre:  $presets lists the presets to serve
    // Post: the source serves exactly $presets
    public function __construct(array $presets)
    {
        foreach ($presets as $preset) {
            $this->presets[$preset->uid] = $preset;
        }
    }

    // Pre:  none
    // Post: returns a source over every shipped preset file of the plugin
    public static function shipped(): self
    {
        $presets = [];
        foreach (ShippedPresets::load(dirname(__DIR__, 3) . '/src/components') as $entry) {
            $presets[] = new Preset(
                (string) $entry['uid'],
                $entry['component'],
                $entry['variant'],
                $entry['handle'],
                $entry['name'],
                1,
                $entry['settings'],
                $entry['sortOrder'],
                Preset::SOURCE_DEFAULT,
                null,
                isDefault: (bool) $entry['isDefault'],
            );
        }

        return new self($presets);
    }

    // Pre:  none
    // Post: returns every preset served, in load order
    public function all(): array
    {
        return array_values($this->presets);
    }

    // Pre:  none
    // Post: returns the preset of $component with $handle, or null
    public function byHandle(string $component, string $handle): ?Preset
    {
        foreach ($this->presets as $preset) {
            if ($preset->component === $component && $preset->handle === $handle) {
                return $preset;
            }
        }

        return null;
    }

    // Pre:  none
    // Post: as PresetSource::byUid()
    public function byUid(string $uid): ?Preset
    {
        $this->uidLookups++;

        return $this->presets[$uid] ?? null;
    }

    // Pre:  none
    // Post: as PresetSource::defaultFor()
    public function defaultFor(string $component): ?Preset
    {
        $this->defaultLookups++;
        foreach ($this->presets as $preset) {
            if ($preset->component === $component && $preset->isDefault) {
                return $preset;
            }
        }

        return null;
    }
}
