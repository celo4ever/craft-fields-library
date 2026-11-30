<?php

namespace celo4ever\fieldslibrary\fields\presetfield;

use celo4ever\fieldslibrary\presets\Preset;

/**
 * What PresetField needs to know about presets: the presets and variant labels of a component for its
 * input, one preset by uid for validation and labels, and the component list for its settings.
 *
 * @internal
 */
interface PresetLookup
{
    // Pre:  none
    // Post: returns the stored presets of $component, ordered by sortOrder, name
    /** @return list<Preset> */
    public function presetsOf(string $component): array;

    // Pre:  none
    // Post: returns the stored preset with $uid, or null
    public function preset(string $uid): ?Preset;

    // Pre:  none
    // Post: returns variant name => label of $component in manifest order ([] for an unknown component)
    /** @return array<string, string> */
    public function variantLabels(string $component): array;

    // Pre:  none
    // Post: returns component handle => name for every discovered component
    /** @return array<string, string> */
    public function components(): array;

    // Pre:  none
    // Post: returns whether an empty value of a field of $component takes the choice of its block's preset rather than
    //       the component's default: a style component's (category styles), whose preset a block preset names
    public function inherits(string $component): bool;

    // Pre:  none
    // Post: returns the preset a field value draws: a linked page's slot value's slot preset uid (null when the slot is
    //       gone; templates\TemplateSlots), else the value itself
    public function slotPreset(mixed $value): mixed;
}
