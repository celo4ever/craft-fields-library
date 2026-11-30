<?php

namespace celo4ever\fieldslibrary\tests\Presets\Support;

use celo4ever\fieldslibrary\fields\presetfield\PresetLookup;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\templates\TemplateSlots;

/**
 * PresetLookup over plain data, for PresetField tests: the given presets, variant labels and component
 * names; shipped() serves the plugin's shipped preset files, the presets this site holds.
 */
final class ArrayPresetLookup implements PresetLookup
{
    /** @var array<string, Preset> */
    private array $byUid = [];

    // Pre:  $presets are Preset objects, each component's in sortOrder, name order; $labels maps component
    //       => (variant => label); $components maps handle => name; $styles lists the style components; $slots maps a
    //       slot value => the preset uid it draws
    // Post: the lookup serves exactly this data
    public function __construct(
        array $presets,
        private readonly array $labels = [],
        private readonly array $components = [],
        private readonly array $styles = [],
        private readonly array $slots = [],
    ) {
        foreach ($presets as $preset) {
            $this->byUid[$preset->uid] = $preset;
        }
    }

    // Pre:  none
    // Post: returns a lookup over every shipped preset file (src/components/*/presets/*.json), ordered by
    //       component, sortOrder, name; every component named after its handle, its manifest's category telling the
    //       style components; $labels and $slots (slot value => preset uid) as given
    public static function shipped(array $labels = [], array $slots = []): self
    {
        $entries = ShippedPresets::load(dirname(__DIR__, 3) . '/src/components');
        usort($entries, static fn (array $a, array $b): int => [$a['component'], $a['sortOrder'], $a['name']] <=> [$b['component'], $b['sortOrder'], $b['name']]);

        $presets = [];
        $components = [];
        foreach ($entries as $entry) {
            $presets[] = new Preset((string) $entry['uid'], $entry['component'], $entry['variant'], $entry['handle'], $entry['name'], 1, [], $entry['sortOrder'], Preset::SOURCE_DEFAULT, null, isDefault: (bool) $entry['isDefault']);
            $components[$entry['component']] = ucfirst($entry['component']);
        }
        $root = dirname(__DIR__, 3) . '/src/components';
        $styles = array_values(array_filter(array_keys($components), static fn (string $handle): bool => ((require "{$root}/{$handle}/component.php")['category'] ?? null) === 'styles'));

        return new self($presets, $labels, $components, $styles, $slots);
    }

    // Pre:  a preset of $component with $handle is served
    // Post: returns its uid; throws InvalidArgumentException when there is none
    public function uid(string $component, string $handle): string
    {
        foreach ($this->byUid as $preset) {
            if ($preset->component === $component && $preset->handle === $handle) {
                return $preset->uid;
            }
        }

        throw new \InvalidArgumentException("No preset {$component}/{$handle}.");
    }

    // Pre:  none
    // Post: returns the presets of $component in construction order
    public function presetsOf(string $component): array
    {
        return array_values(array_filter($this->byUid, static fn (Preset $p) => $p->component === $component));
    }

    // Pre:  none
    // Post: returns the preset with $uid, or null
    public function preset(string $uid): ?Preset
    {
        return $this->byUid[$uid] ?? null;
    }

    // Pre:  none
    // Post: returns the labels given for $component, or []
    public function variantLabels(string $component): array
    {
        return $this->labels[$component] ?? [];
    }

    // Pre:  none
    // Post: returns the component names given
    public function components(): array
    {
        return $this->components;
    }

    // Pre:  none
    // Post: returns whether $component is one of the style components given
    public function inherits(string $component): bool
    {
        return in_array($component, $this->styles, true);
    }

    // Pre:  none
    // Post: returns the preset uid the slot value $value maps to (null for a slot value it does not map), else $value
    public function slotPreset(mixed $value): mixed
    {
        return TemplateSlots::parse($value) === null ? $value : ($this->slots[$value] ?? null);
    }
}
