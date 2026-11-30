<?php

namespace celo4ever\fieldslibrary\presets;

use craft\helpers\StringHelper;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\forms\FormProvider;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SettingsForm;

/**
 * Exports a component's preset settings (docs/specs/P2-CONTRACTS.md §2) as a JSON Schema 2020-12 document.
 * One schema per variant lives at '#/$defs/variant-<variant>' and the root accepts anyOf them, or, when
 * a single variant is asked for, '$ref's that variant's schema. Per node:
 * the node ids enum, the allowed groups with their value enums and the style-map keys the registry
 * allows ('base', breakpoints, states, 'bp:state'), plus 'ref' and 'stateRefs' only on styleRef nodes, 'bg'
 * (SettingsForm::BG_SLOTS) only on background nodes and 'tag' only on a text whose tag can be chosen (P12).
 * Toggles, options, refs and samples are closed objects. The schema describes the stored canonical form;
 * annotations use the 'x-fl-' prefix.
 *
 * @internal
 */
final class SchemaExporter
{
    public const DIALECT = 'https://json-schema.org/draft/2020-12/schema';

    // Pre:  $registry is the registry the component's allowed groups were computed against
    // Post: the exporter is ready
    public function __construct(private readonly Registry $registry)
    {
    }

    // Pre:  $only is null or one of $view's variants
    // Post: returns the schema document as PHP arrays, with every possibly-empty map as a \stdClass so it
    //       encodes as {}; '$defs' holds 'variant-<v>' per exported variant (all, or only $only) and
    //       'value-<g>'/'style-<g>' for each group those variants' nodes allow; the root is anyOf the
    //       variant schemas, or a '$ref' to $only's; throws \InvalidArgumentException for an unknown $only
    public function export(ComponentView $view, ?string $only = null): array
    {
        if ($only !== null && !$view->hasVariant($only)) {
            throw new \InvalidArgumentException("Component '{$view->handle}' has no variant '{$only}'.");
        }

        $defs = [];
        $pointers = [];
        $anyOf = [];
        foreach ($only !== null ? [$only] : $view->variantNames() as $variant) {
            $defs['variant-' . $variant] = $this->variantSchema($view, $variant, $defs);
            $pointers[$variant] = '#/$defs/variant-' . $variant;
            $anyOf[] = ['$ref' => '#/$defs/variant-' . $variant];
        }

        $suffix = $only !== null ? ':' . $only : '';
        $schema = [
            '$schema' => self::DIALECT,
            '$id' => 'urn:fields-library:component:' . $view->handle . $suffix . ':settings',
            'title' => $view->name . ' preset settings',
            'description' => $only !== null
                ? "Settings object of a '{$view->handle}' preset of variant '{$only}'."
                : "Settings object of a '{$view->handle}' preset. Pick the variant's schema from x-fl-variants.",
            'x-fl-component' => $view->handle,
            'x-fl-settingsVersion' => $view->settingsVersion,
            'x-fl-registryHash' => $this->registry->hash(),
            'x-fl-variants' => self::map($pointers),
        ];
        if ($only !== null) {
            $schema['$ref'] = $pointers[$only];
        } else {
            $schema['anyOf'] = $anyOf === [] ? [false] : $anyOf;
        }
        $schema['$defs'] = self::map($defs);

        return $schema;
    }

    // Pre:  $variant is one of $view's variants; $defs collects shared definitions
    // Post: returns the closed object schema of $variant's settings and adds a 'value-<g>' and 'style-<g>'
    //       definition to $defs for every group its nodes allow
    private function variantSchema(ComponentView $view, string $variant, array &$defs): array
    {
        $nodeIds = $view->nodeIds($variant);
        $nodes = [];
        foreach ($view->nodes($variant) as $node) {
            $nodes[$node['id']] = $this->nodeSchema($node, $defs, $view->tagChoices($variant, $node['id']) !== []);
        }

        $nodesSchema = ['type' => 'object', 'additionalProperties' => false, 'properties' => self::map($nodes)];
        if ($nodeIds === []) {
            $nodesSchema['maxProperties'] = 0;
        } else {
            $nodesSchema['propertyNames'] = ['enum' => $nodeIds];
        }

        return [
            'title' => $view->name . ' · ' . ($view->variants[$variant]['label'] ?? $variant),
            'x-fl-variant' => $variant,
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'nodes' => $nodesSchema,
                'toggles' => self::closed(array_map(self::toggleSchema(...), $view->toggles)),
                'options' => self::closed(array_map(self::optionSchema(...), $view->options)),
                'refs' => self::closed(array_map(self::refSchema(...), $view->refs)),
                'samples' => self::closed(array_map(self::sampleSchema(...), $view->samples)),
            ],
        ];
    }

    // Pre:  $node is a ComponentView node array; $tagged when it is a text whose tag can be chosen (P12)
    // Post: returns the closed object schema of one node: style (allowed groups only), extra, and ref/bg/tag
    //       when the node accepts them; adds the group definitions it references to $defs
    private function nodeSchema(array $node, array &$defs, bool $tagged = false): array
    {
        $groups = [];
        foreach ($node['allowedGroups'] as $group) {
            if ($this->registry->group($group) === null) {
                continue;
            }
            $this->addGroupDefs($group, $defs);
            $groups[$group] = ['$ref' => '#/$defs/style-' . $group];
        }

        $style = ['type' => 'object', 'additionalProperties' => false, 'properties' => self::map($groups)];
        if ($groups === []) {
            $style['maxProperties'] = 0;
        } else {
            $style['propertyNames'] = ['enum' => array_keys($groups)];
        }

        $properties = ['style' => $style, 'extra' => ['type' => 'string']];
        if (!empty($node['styleRef'])) {
            $properties['ref'] = self::uidOrNull() + ['x-fl-components' => array_values((array) $node['styleRef'])];
            // The presets it takes while its container is hovered (P10), by state key.
            $properties['stateRefs'] = ['type' => 'object', 'additionalProperties' => self::uidOrNull() + ['x-fl-components' => array_values((array) $node['styleRef'])]];
        }
        if (!empty($node['background'])) {
            $properties['bg'] = [
                'type' => 'object',
                'additionalProperties' => false,
                'properties' => array_fill_keys(SettingsForm::BG_SLOTS, self::uidOrNull()),
            ];
        }

        if ($tagged) {
            $properties['tag'] = ['type' => 'string', 'enum' => ComponentDefinition::TEXT_TAGS];
        }

        $schema = ['title' => (string) $node['label'], 'type' => 'object', 'additionalProperties' => false, 'properties' => $properties];
        if (($node['tag'] ?? null) !== null) {
            $schema['x-fl-tag'] = $node['tag'];
        }

        return $schema;
    }

    // Pre:  $group is a registry group
    // Post: $defs holds 'value-<group>' (the value-key enum, or for a group taking custom values that enum or
    //       the pattern of its custom kind) and 'style-<group>' (a value key, or a map from the group's allowed
    //       style-map keys to value keys)
    private function addGroupDefs(string $group, array &$defs): void
    {
        $def = $this->registry->group($group);
        if (isset($defs['style-' . $group]) || $def === null) {
            return;
        }

        $values = array_map(static fn (array $entry) => (string) $entry['value'], $def['values']);
        $defs['value-' . $group] = $def['custom'] === null
            ? ['type' => 'string', 'enum' => $values]
            : ['type' => 'string', 'anyOf' => [['enum' => $values], ['pattern' => Registry::customPattern($def['custom']['kind'])]], 'x-fl-custom' => $def['custom']['kind']];

        $style = [
            'title' => $def['label'],
            'x-fl-section' => $def['section'],
            'x-fl-widget' => $def['widget'],
            'x-fl-appearance' => $def['appearance'],
            'oneOf' => [
                ['$ref' => '#/$defs/value-' . $group],
                [
                    'type' => 'object',
                    'minProperties' => 1,
                    'propertyNames' => ['enum' => $this->registry->styleKeys($group)],
                    'additionalProperties' => ['$ref' => '#/$defs/value-' . $group],
                ],
            ],
        ];
        $defs['style-' . $group] = $style;
    }

    // Pre:  $toggle is a manifest toggle definition
    // Post: returns a boolean schema with its label and default
    private static function toggleSchema(array $toggle): array
    {
        $schema = ['type' => 'boolean', 'title' => (string) ($toggle['label'] ?? '')];
        if (array_key_exists('default', $toggle)) {
            $schema['default'] = (bool) $toggle['default'];
        }

        return $schema;
    }

    // Pre:  $option is a manifest option definition with 'values' => [['value', 'label'], ...]
    // Post: returns an enum schema of its values with its label and default
    private static function optionSchema(array $option): array
    {
        $schema = ['title' => (string) ($option['label'] ?? ''), 'enum' => array_column($option['values'] ?? [], 'value')];
        if (array_key_exists('default', $option)) {
            $schema['default'] = $option['default'];
        }

        return $schema;
    }

    // Pre:  $ref is a manifest ref definition with 'component'
    // Post: returns a preset-uid-or-null schema annotated with the referenced component
    private static function refSchema(array $ref): array
    {
        return ['title' => (string) ($ref['label'] ?? '')] + self::uidOrNull() + ['x-fl-component' => $ref['component'] ?? null];
    }

    // Pre:  $sample is a manifest sample definition
    // Post: returns an asset-uid-or-null schema, or for a form sample a form-handle-or-null one
    private static function sampleSchema(array $sample): array
    {
        $value = ($sample['kind'] ?? null) === ManifestLoader::SAMPLE_FORM
            ? ['type' => ['string', 'null'], 'pattern' => '^' . FormProvider::HANDLE_PATTERN . '$']
            : self::uidOrNull();

        return ['title' => (string) ($sample['label'] ?? '')] + $value;
    }

    // Pre:  none
    // Post: returns the schema of a Craft UUID or null
    private static function uidOrNull(): array
    {
        return ['type' => ['string', 'null'], 'pattern' => '^' . StringHelper::UUID_PATTERN . '$'];
    }

    // Pre:  $properties maps names to schemas
    // Post: returns a closed object schema with those properties
    private static function closed(array $properties): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => self::map($properties)];
    }

    // Pre:  $map is a name => value map
    // Post: returns $map, or an empty \stdClass when it is empty so it encodes as {}
    private static function map(array $map): array|\stdClass
    {
        return $map === [] ? new \stdClass() : $map;
    }
}
