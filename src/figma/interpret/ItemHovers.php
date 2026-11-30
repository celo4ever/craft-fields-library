<?php

namespace celo4ever\fieldslibrary\figma\interpret;

use celo4ever\fieldslibrary\figma\extract\SnapshotBuilder;
use celo4ever\fieldslibrary\figma\toolkit\Issues;

/**
 * A card's own hover (docs/figma/CONTRACTS.md §3; docs/specs/P10-ITEM-HOVER.md; DESIGN-CONTRACT C9): an instance whose
 * component has a State=Hover sibling (the snapshot's itemHovers) reacts on its own under the pointer. The layers it
 * shows only then are kept, with the instance's content and the hover variant's look, and every node of the card
 * records what that variant changes. A button's hover is its style preset's, never a card's. Pure.
 *
 * @internal
 */
final class ItemHovers
{
    // The marks show() leaves on the REST nodes of an item: the instance's component id, and a layer shown only on
    // the item's hover.
    private const ITEM = '__flItem';

    private const ITEM_ONLY = '__flItemOnly';

    // The REST properties of a layer's look, which a layer shown only on its item's hover takes from the hover
    // variant (an instance may override a hidden layer's look, which then never shows).
    private const LOOK_KEYS = ['fills', 'strokes', 'strokeWeight', 'individualStrokeWeights', 'strokeAlign', 'strokeDashes', 'cornerRadius', 'rectangleCornerRadii', 'effects', 'opacity', 'blendMode', 'boundVariables'];

    // Pre:  $layers is the walk the structure's layers come from (its buttons are map.json's and the descriptions')
    // Post: the item hovers are read through it
    public function __construct(private readonly Layers $layers)
    {
    }

    // Pre:  $snapshot is a figma-snapshot@1 document
    // Post: returns it with, inside every instance (not a button) whose component has a hover variant (snapshot
    //       itemHovers), each hidden layer that the hover variant shows made visible, marked ITEM_ONLY and given the
    //       hover variant's look (LOOK_KEYS; an image keeps its own fills, its content), and the instance marked ITEM
    //       with its component id, so the layers a card shows only on its own hover are kept, with its content
    public function show(array $snapshot): array
    {
        $hovers = is_array($snapshot['itemHovers'] ?? null) ? $snapshot['itemHovers'] : [];
        if ($hovers === []) {
            return $snapshot;
        }
        $shown = array_map(static fn (array $hover): array => Layers::visible($hover['tree']), $hovers);
        $mark = function (array $node) use (&$mark, $hovers, $shown, $snapshot): array {
            $id = (string) ($node['componentId'] ?? '');
            if (($node['type'] ?? null) === 'INSTANCE' && isset($hovers[$id]) && $this->layers->classify($node, $snapshot) !== 'button') {
                $node[self::ITEM] = $id;
                $node['children'] = self::reveal($node['children'] ?? [], '', $shown[$id]);
            }
            foreach ($node['children'] ?? [] as $i => $child) {
                if (is_array($child)) {
                    $node['children'][$i] = $mark($child);
                }
            }

            return $node;
        };
        foreach ($snapshot['variants'] as $i => $variant) {
            $snapshot['variants'][$i]['tree'] = $mark($variant['tree']);
        }

        return $snapshot;
    }

    // Pre:  $nodes are the structure's nodes by id over $tree, whose layers come from show()'s snapshot $snapshot;
    //       $overrides is overrides.json's 'interpret.nodes'
    // Post: returns $nodes where every node of an item (an instance marked ITEM) has, from the widest version where
    //       its item has a hover variant, its look there: the item root 'item' {breakpoint, figmaId, transition?}
    //       (the component's prototype animation into its hover, Looks::prototype()); a node the item shows only on
    //       hover 'itemHoverOnly' {breakpoint}; a node the hover changes 'itemHover' {breakpoint, figmaId,
    //       …Looks::diff()}, the item root's own change included; a node the hover lacks 'itemHover' {breakpoint,
    //       figmaId: null, gone: true}. What a hover changes that a look does not draw is the warning
    //       interpret.look.geometry, and a layer only the hover variant has (no hidden copy in the item) the warning
    //       interpret.hover.appears, once per item component
    public function mark(array $nodes, LayerTree $tree, array $snapshot, array $overrides, Issues $issues): array
    {
        $reported = [];
        foreach (array_reverse(array_keys($tree->layers)) as $bp) {
            foreach ($tree->layers[$bp] as $path => $layer) {
                $path = (string) $path;
                $component = $layer['node'][self::ITEM] ?? null;
                $id = $tree->id($path);
                if (!is_string($component) || $id === null || isset($nodes[$id]['item'])) {
                    continue;
                }
                $variant = $snapshot['itemHovers'][$component];
                $hover = $this->layers->walk($variant['tree'], $path, (string) $layer['parent'], $layer['origin'], $snapshot, $overrides, (string) $bp, false, null);
                $nodes[$id]['item'] = ['breakpoint' => $bp, 'figmaId' => $variant['nodeId']] + (($t = Looks::prototype($variant['interactions'], $variant['nodeId'])) === null ? [] : ['transition' => $t]);
                $geometry = [];
                foreach ($tree->layers[$bp] as $sub => $subLayer) {
                    $sub = (string) $sub;
                    $subId = $tree->id($sub);
                    if ($subId === null || !LayerPaths::within($sub, $path)) {
                        continue;
                    }
                    if ($subLayer['node'][self::ITEM_ONLY] ?? false) {
                        $nodes[$subId]['itemHoverOnly'] = ['breakpoint' => $bp];
                        continue;
                    }
                    $changed = $hover[$sub] ?? null;
                    if ($changed === null) {
                        $nodes[$subId]['itemHover'] = ['breakpoint' => $bp, 'figmaId' => null, 'gone' => true];
                        continue;
                    }
                    $diff = Looks::diff($nodes[$subId], $subLayer, $changed, $snapshot);
                    if ($diff !== []) {
                        $nodes[$subId]['itemHover'] = ['breakpoint' => $bp, 'figmaId' => $changed['figmaId']] + $diff;
                    }
                    if (($what = Looks::geometry($subLayer, $changed)) !== []) {
                        $geometry[$subId] = ['label' => $nodes[$subId]['label'], 'what' => $what];
                    }
                }
                if (!isset($reported[$component])) {
                    $reported[$component] = true;
                    Looks::reportGeometry($issues, $geometry, 'itemHover', "on its item's hover", (string) $bp);
                    foreach ($hover as $sub => $hoverLayer) {
                        if (!isset($tree->layers[$bp][(string) $sub])) {
                            $issues->add('interpret.hover.appears', Issues::WARNING, null, '“' . LayerPaths::clean((string) $hoverLayer['node']['name']) . '” shows only on its item\'s hover, and the item has no hidden copy of it: it is left out.', ['figmaId' => $hoverLayer['figmaId'], 'breakpoint' => (string) $bp]);
                        }
                    }
                }
            }
        }

        return $nodes;
    }

    // Pre:  $nodes are the structure's nodes
    // Post: returns item node id => {bp: its hover variant's image} for every item, which Verify shoots
    public static function images(array $nodes): array
    {
        $out = [];
        foreach ($nodes as $id => $node) {
            if (is_array($node['item'] ?? null)) {
                $out[(string) $id] = [$node['item']['breakpoint'] => SnapshotBuilder::imagePath((string) $node['item']['figmaId'])];
            }
        }

        return $out;
    }

    // Pre:  $children are an instance's REST children under $path (relative to the instance); $shown the layers its
    //       component's hover variant shows, by path (Layers::visible())
    // Post: returns them with every hidden one whose path the hover variant shows made visible, marked ITEM_ONLY and
    //       given the hover layer's look, recursively
    private static function reveal(array $children, string $path, array $shown): array
    {
        foreach (LayerPaths::children($children, $path) as $i => [$at, $child]) {
            if (($child['visible'] ?? true) === false && isset($shown[$at])) {
                $image = array_filter($child['fills'] ?? [], static fn (mixed $f): bool => is_array($f) && ($f['type'] ?? null) === 'IMAGE') !== [];
                foreach (self::LOOK_KEYS as $key) {
                    if ($key === 'fills' && $image) {
                        continue;
                    }
                    if (array_key_exists($key, $shown[$at])) {
                        $child[$key] = $shown[$at][$key];
                    } else {
                        unset($child[$key]);
                    }
                }
                $child['visible'] = true;
                $child[self::ITEM_ONLY] = true;
            }
            $child['children'] = self::reveal($child['children'] ?? [], $at, $shown);
            $children[$i] = $child;
        }

        return $children;
    }
}
