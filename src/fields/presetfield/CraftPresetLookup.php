<?php

namespace celo4ever\fieldslibrary\fields\presetfield;

use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\services\Components;
use celo4ever\fieldslibrary\services\Presets;
use celo4ever\fieldslibrary\templates\TemplateSlots;

/**
 * PresetLookup over the installed plugin: services\Presets for presets and services\Components for
 * manifests. Results are memoized for the lifetime of the instance, which PresetField keeps per field
 * object, i.e. per request.
 *
 * @internal
 */
final class CraftPresetLookup implements PresetLookup
{
    /** @var array<string, list<Preset>> component => presets */
    private array $presets = [];

    /** @var array<string, Preset|null> uid => preset */
    private array $byUid = [];

    private ?TemplateSlots $slots = null;

    // Pre:  the plugin is installed
    // Post: returns the presets of $component from services\Presets (read once)
    public function presetsOf(string $component): array
    {
        return $this->presets[$component] ??= array_values($this->presetsService()->getAll($component));
    }

    // Pre:  the plugin is installed
    // Post: returns the preset with $uid from services\Presets, or null (memoized)
    public function preset(string $uid): ?Preset
    {
        if (!array_key_exists($uid, $this->byUid)) {
            $this->byUid[$uid] = $this->presetsService()->getByUid($uid);
        }

        return $this->byUid[$uid];
    }

    // Pre:  the plugin is installed
    // Post: returns variant => label of $component's manifest, or [] when it is unknown or invalid
    public function variantLabels(string $component): array
    {
        try {
            $definition = $this->componentsService()->get($component);
        } catch (\Throwable) {
            return [];
        }

        $labels = [];
        foreach ($definition?->variants() ?? [] as $name => $variant) {
            $labels[$name] = (string) ($variant['label'] ?? ucfirst((string) $name));
        }

        return $labels;
    }

    // Pre:  the plugin is installed
    // Post: as PresetLookup::slotPreset(), over the stored templates (each read once per lookup)
    public function slotPreset(mixed $value): mixed
    {
        if (TemplateSlots::parse($value) === null) {
            return $value;
        }
        $this->slots ??= BaseFields::templatesService()->slots();

        return $this->slots->presetOf($value);
    }

    // Pre:  the plugin is installed
    // Post: as PresetLookup::inherits(); false for an unknown or invalid component
    public function inherits(string $component): bool
    {
        try {
            return $this->componentsService()->get($component)?->category() === 'styles';
        } catch (\Throwable) {
            return false;
        }
    }

    // Pre:  the plugin is installed
    // Post: returns handle => name of every discovered component whose manifest loads, in discovery order
    public function components(): array
    {
        $components = [];
        foreach ($this->componentsService()->getLibrary()->loadable() as $handle => $definition) {
            $components[$handle] = $definition->name();
        }

        return $components;
    }

    // Pre:  the plugin is installed
    // Post: returns the plugin's preset service
    private function presetsService(): Presets
    {
        return BaseFields::presetsService();
    }

    // Pre:  the plugin is installed
    // Post: returns the plugin's manifest engine service
    private function componentsService(): Components
    {
        return BaseFields::componentsService();
    }
}
