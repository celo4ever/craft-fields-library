<?php

namespace celo4ever\fieldslibrary\figma\extract;

use celo4ever\fieldslibrary\figma\interpret\Versions;
use celo4ever\fieldslibrary\figma\toolkit\Naming;

/**
 * Extract's pure half (docs/figma/CONTRACTS.md §2): a REST nodes payload → a figma-snapshot@1 document. It
 * takes the node as Figma has it and interprets nothing: it keeps the REST property names and values of
 * the properties the later modules read, every name as one line (Naming::line()), drops the rest (render bounds,
 * export settings, plugin data),
 * and lists the variants of a component set with the properties their names encode, and where each lies in its
 * PNG (a variant's render bounds reach past its box when it casts a shadow).
 *
 * @internal
 */
final class SnapshotBuilder
{
    public const SCHEMA = 'figma-snapshot@1';

    // The REST node properties a snapshot keeps.
    public const KEYS = [
        'id', 'name', 'type', 'visible',
        'layoutMode', 'layoutWrap', 'itemSpacing', 'counterAxisSpacing', 'paddingLeft', 'paddingRight', 'paddingTop', 'paddingBottom',
        'primaryAxisAlignItems', 'counterAxisAlignItems', 'counterAxisAlignContent', 'primaryAxisSizingMode', 'counterAxisSizingMode',
        'layoutSizingHorizontal', 'layoutSizingVertical', 'layoutAlign', 'layoutGrow', 'layoutPositioning',
        'minWidth', 'maxWidth', 'minHeight', 'maxHeight',
        'gridRowCount', 'gridColumnCount', 'gridRowGap', 'gridColumnGap',
        'absoluteBoundingBox', 'constraints', 'clipsContent',
        'fills', 'strokes', 'strokeWeight', 'strokeAlign', 'individualStrokeWeights', 'strokeDashes', 'cornerRadius', 'rectangleCornerRadii',
        'effects', 'opacity', 'blendMode', 'isMask',
        'characters', 'style', 'styles', 'characterStyleOverrides', 'styleOverrideTable', 'lineTypes',
        'boundVariables', 'componentId', 'componentProperties',
        // The declarations of the design contract (D11, docs/figma/DESIGN-CONTRACT.md §3): the layers'
        // property connections and instance overrides, a version's variable modes, scrolling, aspect ratios,
        // strokes in the layout, and the grid's tracks and placements.
        'componentPropertyReferences', 'overrides', 'explicitVariableModes', 'overflowDirection', 'targetAspectRatio',
        'strokesIncludedInLayout', 'gridColumnsSizing', 'gridRowsSizing', 'gridRowAnchorIndex', 'gridColumnAnchorIndex',
        'gridRowSpan', 'gridColumnSpan', 'gridChildHorizontalAlign', 'gridChildVerticalAlign',
        // A layer's transform relative to its parent: a flip (the Footer wordmark is mirrored vertically, J8).
        'relativeTransform',
        // The prototype: how a tabs component's trigger changes the tab (J6 T7), and with what transition.
        'interactions',
    ];

    // Pre:  $payload is a FigmaSource::nodes() payload that holds $nodeId
    // Post: returns the snapshot of $nodeId, its source.fingerprint the set's (SetFingerprint::of()); throws
    //       \InvalidArgumentException when the payload lacks it
    public static function build(array $payload, string $fileKey, string $nodeId): array
    {
        $entry = $payload['nodes'][$nodeId] ?? null;
        $document = is_array($entry) ? ($entry['document'] ?? null) : null;
        if (!is_array($document)) {
            throw new \InvalidArgumentException("The Figma payload holds no node {$nodeId}.");
        }

        $snapshot = [
            'schema' => self::SCHEMA,
            'source' => [
                'fileKey' => $fileKey,
                'fileName' => Naming::line((string) ($payload['name'] ?? '')),
                'nodeId' => $nodeId,
                'version' => (string) ($payload['version'] ?? ''),
                'lastModified' => (string) ($payload['lastModified'] ?? ''),
            ],
            'root' => [
                'id' => (string) $document['id'],
                'name' => Naming::line((string) $document['name']),
                'type' => (string) $document['type'],
                'properties' => self::propertyOptions($document),
                'definitions' => self::definitions($document),
                // The component's description, where a section declares what it is to the CMS ('CMS: global').
                'description' => (string) ($entry['componentSets'][$document['id']]['description'] ?? $entry['components'][$document['id']]['description'] ?? $document['description'] ?? ''),
            ],
            'variants' => self::variants($document),
            'styles' => self::styles($entry['styles'] ?? []),
            'components' => self::components($entry['components'] ?? []),
            'componentSets' => self::componentSets($entry['componentSets'] ?? []),
        ];
        $snapshot['source']['fingerprint'] = SetFingerprint::of($snapshot);

        return $snapshot;
    }

    // Pre:  $nodeId is a Figma node id
    // Post: returns the snapshot-relative path of its PNG ('images/220-4212.png')
    public static function imagePath(string $nodeId): string
    {
        return 'images/' . str_replace(':', '-', $nodeId) . '.png';
    }

    // Pre:  $node is a REST node
    // Post: returns the node with only KEYS, its name one line (Naming::line()), its children trimmed the same way,
    //       in order
    public static function trim(array $node): array
    {
        $out = array_intersect_key($node, array_flip(self::KEYS));
        if (is_string($out['name'] ?? null)) {
            $out['name'] = Naming::line($out['name']);
        }
        if (isset($node['children']) && is_array($node['children'])) {
            $out['children'] = array_values(array_map(self::trim(...), array_filter($node['children'], 'is_array')));
        }

        return $out;
    }

    // Pre:  $name is a variant component name ('State=Default, Size=L')
    // Post: returns property => value for every 'key=value' part, in order; [] when the name has none
    public static function variantProperties(string $name): array
    {
        $properties = [];
        foreach (explode(',', $name) as $part) {
            $pair = explode('=', $part, 2);
            if (count($pair) === 2 && trim($pair[0]) !== '') {
                $properties[trim($pair[0])] = trim($pair[1]);
            }
        }

        return $properties;
    }

    // Pre:  $document is the REST root node
    // Post: returns property => options of its VARIANT component properties (a component set), else []
    private static function propertyOptions(array $document): array
    {
        $options = [];
        foreach (is_array($document['componentPropertyDefinitions'] ?? null) ? $document['componentPropertyDefinitions'] : [] as $name => $definition) {
            if (is_array($definition) && ($definition['type'] ?? null) === 'VARIANT') {
                $options[(string) $name] = array_values(array_map('strval', $definition['variantOptions'] ?? []));
            }
        }

        return $options;
    }

    // Pre:  $document is the REST root node
    // Post: returns name => {type, default} of every component property of a component set or component
    //       (TEXT, BOOLEAN, INSTANCE_SWAP, VARIANT; a VARIANT adds its options), keyed by Figma's property key
    //       ('Title#2035:5'); [] for any other node
    private static function definitions(array $document): array
    {
        $out = [];
        foreach (is_array($document['componentPropertyDefinitions'] ?? null) ? $document['componentPropertyDefinitions'] : [] as $name => $definition) {
            if (!is_array($definition)) {
                continue;
            }
            $entry = ['type' => (string) ($definition['type'] ?? ''), 'default' => $definition['defaultValue'] ?? null];
            if ($entry['type'] === 'VARIANT') {
                $entry['options'] = array_values(array_map('strval', $definition['variantOptions'] ?? []));
            }
            $out[(string) $name] = $entry;
        }

        return $out;
    }

    // Pre:  $document is the REST root node
    // Post: returns one {nodeId, name, properties, image, imageOrigin?, tree} per variant component of a component
    //       set, in order; for any other node, itself as the one variant with no properties
    private static function variants(array $document): array
    {
        $nodes = ($document['type'] ?? null) === 'COMPONENT_SET'
            ? array_values(array_filter($document['children'] ?? [], static fn (mixed $child): bool => is_array($child) && ($child['type'] ?? null) === 'COMPONENT'))
            : [$document];

        return array_map(static fn (array $node): array => [
            'nodeId' => (string) $node['id'],
            'name' => Naming::line((string) $node['name']),
            'properties' => ($document['type'] ?? null) === 'COMPONENT_SET' ? self::variantProperties(Naming::line((string) $node['name'])) : [],
            'image' => self::imagePath((string) $node['id']),
        ] + self::imageOrigin($node) + [
            'tree' => self::trim($node),
        ], $nodes);
    }

    // Pre:  $node is a REST node whose PNG the pull exports
    // Post: returns ['imageOrigin' => {x, y}], where the node's top-left lies in its PNG, when the PNG reaches past
    //       the node's box above or to the left (Figma exports a node with its render bounds: a shadow, a layer
    //       overflowing it); else []. Kept beside the tree, so the set's fingerprint is unchanged
    private static function imageOrigin(array $node): array
    {
        $box = $node['absoluteBoundingBox'] ?? null;
        $render = $node['absoluteRenderBounds'] ?? null;
        if (!is_array($box) || !is_array($render) || !isset($box['x'], $box['y'], $render['x'], $render['y'])) {
            return [];
        }
        $x = max(0, (int) round((float) $box['x'] - (float) $render['x']));
        $y = max(0, (int) round((float) $box['y'] - (float) $render['y']));

        return $x === 0 && $y === 0 ? [] : ['imageOrigin' => ['x' => $x, 'y' => $y]];
    }

    // Pre:  $styles is the payload entry's styles map
    // Post: returns id => {name, type} (type: TEXT, FILL, EFFECT, GRID)
    private static function styles(mixed $styles): array
    {
        $out = [];
        foreach (is_array($styles) ? $styles : [] as $id => $style) {
            if (is_array($style)) {
                $out[(string) $id] = ['name' => Naming::line((string) ($style['name'] ?? '')), 'type' => (string) ($style['styleType'] ?? '')];
            }
        }

        return $out;
    }

    // Pre:  $snapshot is a figma-snapshot@1 document; $sets is a FigmaSource::nodes() payload of component sets
    // Post: returns, for every component an instance of the variants uses whose set has a hover sibling of it
    //       (the same variant properties but the state one, at a hover option: P10, DESIGN-CONTRACT C9), its
    //       id => {nodeId, name, image, imageOrigin?, tree, interactions}: the sibling's id, name, PNG path (and
    //       where it lies in it, imageOrigin()) and trimmed tree,
    //       and the component's own prototype interactions (the change to the sibling and its animation)
    public static function itemHovers(array $snapshot, array $sets): array
    {
        $used = [];
        $walk = static function (array $node) use (&$walk, &$used): void {
            if (($node['type'] ?? null) === 'INSTANCE' && is_string($node['componentId'] ?? null)) {
                $used[$node['componentId']] = true;
            }
            foreach ($node['children'] ?? [] as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        foreach ($snapshot['variants'] as $variant) {
            $walk($variant['tree']);
        }
        $out = [];
        foreach (array_keys($used) as $id) {
            $set = $snapshot['components'][$id]['set'] ?? null;
            $document = $set === null ? null : ($sets['nodes'][$set]['document'] ?? null);
            if (!is_array($document)) {
                continue;
            }
            $children = array_values(array_filter($document['children'] ?? [], static fn (mixed $c): bool => is_array($c) && ($c['type'] ?? null) === 'COMPONENT'));
            $own = array_values(array_filter($children, static fn (array $c): bool => (string) $c['id'] === (string) $id))[0] ?? null;
            if ($own === null) {
                continue;
            }
            [$state, $rest] = self::splitState(self::variantProperties((string) $own['name']));
            if ($state === null || Versions::isHover($state)) {
                continue;
            }
            foreach ($children as $child) {
                [$childState, $childRest] = self::splitState(self::variantProperties((string) $child['name']));
                if ($childState !== null && Versions::isHover($childState) && $childRest == $rest) {
                    $out[(string) $id] = [
                        'nodeId' => (string) $child['id'],
                        'name' => Naming::line((string) $child['name']),
                        'image' => self::imagePath((string) $child['id']),
                    ] + self::imageOrigin($child) + [
                        'tree' => self::trim($child),
                        'interactions' => is_array($own['interactions'] ?? null) ? $own['interactions'] : [],
                    ];
                    break;
                }
            }
        }

        return $out;
    }

    // Pre:  $snapshot is a figma-snapshot@1 document; $payload a FigmaSource::nodes() payload
    // Post: returns $snapshot with the components and component sets of every node entry of $payload added
    //       to its own, which keep their entries
    public static function withComponents(array $snapshot, array $payload): array
    {
        foreach ($payload['nodes'] ?? [] as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $snapshot['components'] += self::components($entry['components'] ?? []);
            $snapshot['componentSets'] += self::componentSets($entry['componentSets'] ?? []);
        }

        return $snapshot;
    }

    // Pre:  $properties are a variant's properties (variantProperties())
    // Post: returns [the state property's value or null, the other properties], the state property as Interpret
    //       reads it (Versions::roles())
    private static function splitState(array $properties): array
    {
        $state = Versions::roles(array_map(static fn (string $value): array => [$value], $properties))['state'];
        if ($state === null) {
            return [null, $properties];
        }
        $value = $properties[$state];
        unset($properties[$state]);

        return [$value, $properties];
    }

    // Pre:  $components is the payload entry's components map (the file's own components and the libraries' it
    //       uses, which REST lists alike)
    // Post: returns id => {name, set, description?, remote?} (set: the component set id, or null), the description
    //       when it is not empty: where a standalone component declares itself to the CMS (CMS: button,
    //       CmsDeclaration); remote true for a library's, which is no node of this file (absent for the file's own,
    //       so a file without one keeps its snapshot)
    private static function components(mixed $components): array
    {
        $out = [];
        foreach (is_array($components) ? $components : [] as $id => $component) {
            if (is_array($component)) {
                $set = $component['componentSetId'] ?? null;
                $out[(string) $id] = ['name' => Naming::line((string) ($component['name'] ?? '')), 'set' => is_string($set) && $set !== '' ? $set : null] + self::description($component) + self::remote($component);
            }
        }

        return $out;
    }

    // Pre:  $sets is the payload entry's componentSets map
    // Post: returns id => {name, description?, remote?}, the description when it is not empty: where a set declares
    //       its variants to the CMS (CMS: button, CMS: link); remote as components()'
    private static function componentSets(mixed $sets): array
    {
        $out = [];
        foreach (is_array($sets) ? $sets : [] as $id => $set) {
            if (is_array($set)) {
                $out[(string) $id] = ['name' => Naming::line((string) ($set['name'] ?? ''))] + self::description($set) + self::remote($set);
            }
        }

        return $out;
    }

    // Pre:  $entry is a components or componentSets entry of a REST payload
    // Post: returns ['description' => its description] when it has one that is not empty, else []
    private static function description(array $entry): array
    {
        $description = $entry['description'] ?? null;

        return is_string($description) && trim($description) !== '' ? ['description' => $description] : [];
    }

    // Pre:  $entry is a components or componentSets entry of a REST payload
    // Post: returns ['remote' => true] when it lives in a team library, not in this file, else []
    private static function remote(array $entry): array
    {
        return ($entry['remote'] ?? false) === true ? ['remote' => true] : [];
    }
}
