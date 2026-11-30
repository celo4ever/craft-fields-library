<?php

namespace celo4ever\fieldslibrary\presets;

use celo4ever\fieldslibrary\manifest\ComponentDefinition;

/**
 * The read model of one component that preset storage, the API and the schema exporter use
 * (docs/specs/P2-CONTRACTS.md §1.4), built from its loaded manifest\ComponentDefinition: identity,
 * settingsVersion, the variants with their nodes flattened in tree pre-order (allowed groups resolved,
 * 'parent' naming the enclosing node id), and the toggles/options/refs/samples maps. Every rule (the initial
 * settings, the tag choices, the node lookups, the JSON form) is the definition's; the view only gives the
 * presets package one object to read them from.
 *
 * @internal
 */
final class ComponentView
{
    public readonly string $handle;

    public readonly string $name;

    public readonly string $category;

    public readonly string $icon;

    public readonly int $settingsVersion;

    /** @var array<string, array{label: string, nodes: list<array>}> variant => label and flat nodes */
    public readonly array $variants;

    public readonly array $toggles;

    public readonly array $options;

    public readonly array $refs;

    public readonly array $samples;

    // Pre:  $definition is a loaded component
    // Post: the view exposes $definition's identity, maps and variants (nodes as ComponentDefinition::nodes())
    public function __construct(private readonly ComponentDefinition $definition)
    {
        $this->handle = $definition->handle();
        $this->name = $definition->name();
        $this->category = $definition->category();
        $this->icon = $definition->icon();
        $this->settingsVersion = $definition->settingsVersion();
        $variants = [];
        foreach ($definition->variants() as $variant => $def) {
            $variants[(string) $variant] = ['label' => (string) $def['label'], 'nodes' => $definition->nodes((string) $variant)];
        }
        $this->variants = $variants;
        $this->toggles = $definition->toggles();
        $this->options = $definition->options();
        $this->refs = $definition->refs();
        $this->samples = $definition->samples();
    }

    // Pre:  none
    // Post: returns the definition the view is built from
    public function definition(): ComponentDefinition
    {
        return $this->definition;
    }

    // Pre:  none
    // Post: returns the normalized manifest as a JSON value (ComponentDefinition::toJsonValue()): GET
    //       api/components/<c>, the editor bootstrap's manifest and schemas/manifests.json
    public function manifestJson(): \stdClass
    {
        return $this->definition->toJsonValue();
    }

    // Pre:  none
    // Post: returns the variant names in manifest order
    public function variantNames(): array
    {
        return $this->definition->variantNames();
    }

    // Pre:  none
    // Post: returns true if $variant is one of this component's variants
    public function hasVariant(string $variant): bool
    {
        return $this->definition->hasVariant($variant);
    }

    // Pre:  none
    // Post: returns true if $variant is drawn on a layer above the page (a popup, ComponentDefinition::isLayer())
    public function isLayer(string $variant): bool
    {
        return $this->definition->isLayer($variant);
    }

    // Pre:  none
    // Post: returns the node arrays of $variant in tree pre-order, or [] for an unknown variant
    public function nodes(string $variant): array
    {
        return $this->definition->nodes($variant);
    }

    // Pre:  none
    // Post: returns the node ids of $variant in tree pre-order, or [] for an unknown variant
    public function nodeIds(string $variant): array
    {
        return $this->definition->nodeIds($variant);
    }

    // Pre:  none
    // Post: returns the node array with id $id in $variant, or null
    public function node(string $variant, string $id): ?array
    {
        return $this->definition->node($variant, $id);
    }

    // Pre:  none
    // Post: returns the tags node $id of $variant may take instead of its manifest's
    //       (ComponentDefinition::tagChoices()), [] when its tag is fixed
    public function tagChoices(string $variant, string $id): array
    {
        return $this->definition->tagChoices($variant, $id);
    }

    // Pre:  none
    // Post: returns the raw settings a new preset of $variant starts from (ComponentDefinition::initialSettings())
    public function initialSettings(string $variant): array
    {
        return $this->definition->initialSettings($variant);
    }

    // Pre:  none
    // Post: returns the list summary used by GET api/components: handle, name, category, icon,
    //       settingsVersion and the variants as [{name, label}]
    public function summary(): array
    {
        $variants = [];
        foreach ($this->variants as $variant => $def) {
            $variants[] = ['name' => (string) $variant, 'label' => $def['label']];
        }

        return [
            'handle' => $this->handle,
            'name' => $this->name,
            'category' => $this->category,
            'icon' => $this->icon,
            'settingsVersion' => $this->settingsVersion,
            'variants' => $variants,
        ];
    }
}
