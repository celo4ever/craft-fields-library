<?php

namespace celo4ever\fieldslibrary\figma\interpret;

use celo4ever\fieldslibrary\figma\toolkit\CmsDeclaration;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\translate\Mapping;

/**
 * The layers of a variant that become nodes (docs/figma/CONTRACTS.md §3, Roles and Versions): a walk of its tree
 * that keys each kept layer by its path (LayerPaths), gives it a role and leaves out what will be no node (a hidden
 * layer, an override's drop, a vector), and the union of several variants' layers in one order. A variant that only
 * stands for another look (a hover, another tab, a hovered card) is walked quietly: what it leaves out is reported
 * by the version it is a look of. Pure.
 *
 * @internal
 */
final class Layers
{
    public const ROLES = ['container', 'text', 'button', 'image', 'shape', 'icon'];

    private const SHAPE_TYPES = ['RECTANGLE', 'ELLIPSE'];

    private const CONTAINER_TYPES = ['FRAME', 'GROUP', 'COMPONENT', 'COMPONENT_SET', 'INSTANCE', 'SECTION'];

    // The roles an override gives an instance only: a button draws its set's style preset and an icon its
    // component's drawing, which a frame or a shape has neither of.
    private const INSTANCE_ROLES = ['button', 'icon'];

    // Pre:  $mapping is map.json, which declares the instances that are buttons and links (C5)
    // Post: the walk takes as buttons the instances it or their set's description declares
    public function __construct(private readonly Mapping $mapping)
    {
    }

    // Pre:  $variant is a snapshot variant (its tree) of version $bp of $snapshot; $overrides is overrides.json's
    //       'interpret.nodes'; $versioned when the component has several versions (the issues name the version);
    //       $issues records what the walk leaves out, or null for a quiet walk
    // Post: returns its kept layers, path => layer in pre-order (walk()), its root at path ''
    public function of(array $variant, array $snapshot, array $overrides, string $bp, bool $versioned, ?Issues $issues): array
    {
        $tree = $variant['tree'];
        $origin = is_array($tree['absoluteBoundingBox'] ?? null) ? $tree['absoluteBoundingBox'] : ['x' => 0, 'y' => 0];

        return $this->walk($tree, '', null, $origin, $snapshot, $overrides, $bp, $versioned, $issues);
    }

    // Pre:  $node is a REST node of version $bp at $path, under the layer at $parent (null for a variant's root);
    //       $origin the version root's bounding box; the rest as of()
    // Post: returns the node, unless it is left out, and its kept descendants as path => {node, parent, role,
    //       figmaId, origin, override, instance, shown}, in pre-order: an override's 'drop', a hidden layer (infos)
    //       and a layer of no role (classify(), a warning) are left out with their subtrees, reported to $issues,
    //       and an override's button or icon role on a layer that is no instance is refused (a warning) and the
    //       layer classified; a hidden layer a BOOLEAN property shows (C3: an entry's switch may show it) is kept,
    //       shown false, and so is every layer inside it whatever its own visibility, since Figma shows none of them
    //       and the switch shows the layer whole ($shown: whether the parent shows); a layer that is no container
    //       keeps its subtree inside it
    public function walk(array $node, string $path, ?string $parent, array $origin, array $snapshot, array $overrides, string $bp, bool $versioned, ?Issues $issues, bool $shown = true, ?string $parentMode = null): array
    {
        $issues ??= new Issues();
        $out = [];
        $figmaId = (string) $node['id'];
        $override = is_array($overrides[$figmaId] ?? null) ? $overrides[$figmaId] : [];
        $layer = (string) $node['name'];
        $where = $versioned ? " ({$bp})" : '';
        if ($parent !== null && ($override['role'] ?? null) === 'drop') {
            $issues->add('interpret.layer.dropped', Issues::INFO, null, "Layer “{$layer}”{$where} left out by an override.", ['figmaId' => $figmaId]);

            return $out;
        }
        $switched = is_string($node['componentPropertyReferences']['visible'] ?? null);
        if ($parent !== null && ($node['visible'] ?? true) === false && !$switched && $shown) {
            $issues->add('interpret.layer.hidden', Issues::INFO, null, "Hidden layer “{$layer}”{$where} left out.", ['figmaId' => $figmaId]);

            return $out;
        }
        $role = $parent === null ? 'container' : ($override['role'] ?? $this->classify($node, $snapshot));
        if ($parent !== null && in_array($override['role'] ?? null, self::INSTANCE_ROLES, true) && ($node['type'] ?? null) !== 'INSTANCE') {
            $role = $this->classify($node, $snapshot);
            $issues->add('interpret.override.role', Issues::WARNING, null, "The override gives “{$layer}”{$where} ({$node['type']}) the role {$override['role']}, which only an instance of a component takes: it is read as " . ($role === null ? 'a layer the CMS draws none of' : "a {$role}") . '.', ['figmaId' => $figmaId, 'role' => $override['role']]);
        }
        if ($role === null || !in_array($role, self::ROLES, true)) {
            $issues->add('interpret.layer.unsupported', Issues::WARNING, null, "Layer “{$layer}”{$where} ({$node['type']}) is left out: the CMS draws no vector, line, star, polygon or boolean shape. Draw an icon as an icon component (CMS: icon), a divider as a rectangle, or remove it.", ['figmaId' => $figmaId, 'type' => $node['type']]);

            return $out;
        }
        $out[$path] = ['node' => $node, 'parent' => $parent, 'role' => $role, 'figmaId' => $figmaId, 'origin' => $origin, 'override' => $override, 'instance' => ($node['type'] ?? null) === 'INSTANCE' ? self::instance($node, $snapshot) : null, 'shown' => $shown && ($node['visible'] ?? true) !== false, 'parentMode' => $parentMode];
        if ($role !== 'container') {
            return $out;
        }
        foreach (LayerPaths::children($node['children'] ?? [], $path) as [$childPath, $child]) {
            // A name that reads as another layer's rank («Card#1» beside two «Card») gives a path already taken.
            if (isset($out[$childPath])) {
                $issues->add('interpret.layer.collision', Issues::WARNING, null, "Layer “{$child['name']}”{$where} has the path of another layer of “{$layer}” (" . LayerPaths::clean((string) $child['name']) . "): it is left out. Rename it.", ['figmaId' => (string) ($child['id'] ?? ''), 'path' => $childPath]);
                continue;
            }
            $out += $this->walk($child, $childPath, $path, $origin, $snapshot, $overrides, $bp, $versioned, $issues, $out[$path]['shown'], is_string($node['layoutMode'] ?? null) ? $node['layoutMode'] : null);
        }

        return $out;
    }

    // Pre:  $node is a REST node that is not a variant's root
    // Post: returns its role, or null for a layer the importer draws no node for (a vector, a line, a star, a
    //       polygon, a boolean shape): an instance is an icon when its component declares it (C15), a button when
    //       its description or map.json declares it (C5, Mapping::declaresButton()), else a container; a layer
    //       with an image fill is an image; a rectangle or an ellipse is a shape whatever it paints (its strokes
    //       and shadows are drawn, and one that paints nothing keeps its box in the flow)
    public function classify(array $node, array $snapshot): ?string
    {
        $type = (string) $node['type'];
        if ($type === 'TEXT') {
            return 'text';
        }
        if ($type === 'INSTANCE') {
            if (CmsDeclaration::componentDeclares($snapshot, (string) ($node['componentId'] ?? ''), CmsDeclaration::ICON)) {
                return 'icon';
            }

            return $this->mapping->declaresButton(self::instance($node, $snapshot)) ? 'button' : 'container';
        }
        if (in_array($type, self::CONTAINER_TYPES, true)) {
            return 'container';
        }
        $paints = Normalize::paints($node['fills'] ?? []);
        foreach ($paints as $paint) {
            if ($paint['type'] === 'image') {
                return 'image';
            }
        }

        return in_array($type, self::SHAPE_TYPES, true) ? 'shape' : null;
    }

    // Pre:  $node is a REST INSTANCE node of $snapshot
    // Post: returns {componentId, component, set} from the snapshot's components and component sets, the shape
    //       map.json is read with (Mapping), and 'cms', the role its set's description declares (a standalone
    //       component's own: CmsDeclaration::BUTTON or LINK, C5), when it declares one
    public static function instance(array $node, array $snapshot): array
    {
        $componentId = (string) ($node['componentId'] ?? '');
        $component = $snapshot['components'][$componentId] ?? null;
        $setId = is_array($component) ? $component['set'] : null;
        $role = CmsDeclaration::buttonRole($setId !== null ? ($snapshot['componentSets'][$setId]['description'] ?? null) : (is_array($component) ? ($component['description'] ?? null) : null));

        return [
            'componentId' => $componentId,
            'component' => is_array($component) ? $component['name'] : null,
            'set' => $setId !== null ? ($snapshot['componentSets'][$setId]['name'] ?? null) : null,
        ] + ($role === null ? [] : ['cms' => $role]);
    }

    // Pre:  $layers is key => (path => layer) in pre-order, each layer with its 'parent' path; $reference one of the
    //       keys (the widest version)
    // Post: returns every path of every key once, in pre-order: the reference's order, and a path only the others
    //       have placed where they have it, right after its previous sibling's subtree (first under its parent
    //       when it comes first); the keys are read from the last to the first
    public static function union(array $layers, string $reference): array
    {
        $order = array_map('strval', array_keys($layers[$reference]));
        foreach (array_reverse(array_keys($layers)) as $key) {
            $previous = null;
            foreach ($layers[$key] as $path => $layer) {
                $path = (string) $path;
                if (!in_array($path, $order, true)) {
                    $parent = (string) $layer['parent'];
                    if ($previous === null || $previous === $parent) {
                        $at = array_search($parent, $order, true) + 1;
                    } else {
                        $sibling = $previous;
                        while (LayerPaths::parent($sibling) !== $parent) {
                            $sibling = LayerPaths::parent($sibling);
                        }
                        $at = array_search($sibling, $order, true) + 1;
                        while ($at < count($order) && LayerPaths::within($order[$at], $sibling)) {
                            $at++;
                        }
                    }
                    array_splice($order, $at, 0, [$path]);
                }
                $previous = $path;
            }
        }

        return $order;
    }

    // Pre:  $node is a REST node at $path, under the layer at $parent
    // Post: returns it and every descendant, hidden ones included, as path => {parent, figmaId}, in pre-order and
    //       keyed as walk() keys them
    public static function tree(array $node, string $path = '', ?string $parent = null): array
    {
        $out = [$path => ['parent' => $parent, 'figmaId' => (string) $node['id']]];
        foreach (LayerPaths::children($node['children'] ?? [], $path) as [$childPath, $child]) {
            $out += self::tree($child, $childPath, $path);
        }

        return $out;
    }

    // Pre:  $node is a REST node at $path, shown when $visible (its ancestors show)
    // Post: returns it, when it shows, and every descendant that shows, as path => node, keyed as walk() keys them
    public static function visible(array $node, string $path = '', bool $visible = true): array
    {
        $visible = $visible && ($node['visible'] ?? true) !== false;
        $out = $visible ? [$path => $node] : [];
        foreach (LayerPaths::children($node['children'] ?? [], $path) as [$childPath, $child]) {
            $out += self::visible($child, $childPath, $visible);
        }

        return $out;
    }
}
