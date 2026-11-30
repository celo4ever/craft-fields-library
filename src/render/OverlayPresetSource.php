<?php

namespace celo4ever\fieldslibrary\render;

use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetPayload;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;

/**
 * PresetSource over presets held in memory, in front of another source that serves the rest: Verify renders a
 * design system's imports with that system's own style presets (figma/render --presets, the bench's frozen
 * tests/fixtures/figma/presets-<system>.json), whatever the site stores under the same uids.
 *
 * @internal
 */
final class OverlayPresetSource implements PresetSource
{
    /** @var array<string, Preset> */
    private array $presets = [];

    // Pre:  $presets are Preset objects
    // Post: the source serves $presets by uid before $fallback, and $fallback for every other uid
    public function __construct(array $presets, private readonly PresetSource $fallback)
    {
        foreach ($presets as $preset) {
            $this->presets[$preset->uid] = $preset;
        }
    }

    // Pre:  $data is a decoded presets/import payload ({presets: [{component, variant, handle, name, uid, settings,
    //       sortOrder?, settingsVersion?, isDefault?}]}, PresetPayload)
    //       $brand is the Brand model they are rendered under, or null
    // Post: returns its presets, their settings upgraded as an import upgrades them (SettingsUpgrades, under $brand);
    //       throws \InvalidArgumentException naming the first entry that is malformed or has no uid, since an overlay
    //       serves presets by uid
    public static function presetsOf(mixed $data, ?array $brand = null): array
    {
        $parsed = PresetPayload::parse($data);
        if ($parsed['errors'] !== []) {
            throw new \InvalidArgumentException('Not a presets payload: ' . $parsed['errors'][0]['message']);
        }
        $presets = [];
        foreach ($parsed['entries'] as $entry) {
            $preset = $entry['data'];
            if ($entry['errors'] !== [] || !is_string($preset['uid'] ?? null)) {
                throw new \InvalidArgumentException("{$entry['path']}: " . ($entry['errors'][0]['message'] ?? 'a preset of the overlay needs its uid.'));
            }
            $settings = SettingsUpgrades::apply($preset['component'], $preset['variant'], $preset['settings'], $brand)['settings'];
            $presets[] = new Preset($preset['uid'], $preset['component'], $preset['variant'], $preset['handle'], $preset['name'], $preset['settingsVersion'] ?? 1, $settings, $preset['sortOrder'] ?? null, Preset::SOURCE_IMPORT, isDefault: (bool) ($preset['isDefault'] ?? false));
        }

        return $presets;
    }

    // Pre:  none
    // Post: returns the overlay's preset with $uid, else the fallback's
    public function byUid(string $uid): ?Preset
    {
        return $this->presets[$uid] ?? $this->fallback->byUid($uid);
    }

    // Pre:  none
    // Post: returns the overlay's default preset of $component, else the fallback's
    public function defaultFor(string $component): ?Preset
    {
        foreach ($this->presets as $preset) {
            if ($preset->component === $component && $preset->isDefault) {
                return $preset;
            }
        }

        return $this->fallback->defaultFor($component);
    }
}
