<?php

namespace celo4ever\fieldslibrary\figma\interpret;

use celo4ever\fieldslibrary\figma\toolkit\Issues;

/**
 * The component's own hover (docs/figma/CONTRACTS.md §3, Hover; DESIGN-CONTRACT C9): each version's hover variant
 * (a State at its Hover option, Versions) shows the whole component under the pointer, so what it changes is the
 * component's hover, not a node's. It may show a layer the version hides, and its prototype times the change.
 * Pure.
 *
 * @internal
 */
final class ComponentHover
{
    // Pre:  $layers and $hoverLayers are breakpoint => (path => layer) in pre-order (Layers::of()), a version's and
    //       its hover variant's
    // Post: returns [the layers, the paths of the layers only a hover variant shows => true]: every layer a
    //       version's hover variant has and the version lacks, under a parent the version has, joins that version
    //       where the hover variant has it (a layer shown only on the component's hover, P9)
    public static function reveal(array $layers, array $hoverLayers): array
    {
        $only = [];
        foreach ($hoverLayers as $bp => $hover) {
            if (!isset($layers[$bp]) || array_diff_key($hover, $layers[$bp]) === []) {
                continue;
            }
            $merged = [];
            foreach (Layers::union(['hover' => $hover, $bp => $layers[$bp]], $bp) as $path) {
                $layer = $layers[$bp][$path] ?? $hover[$path];
                if (!isset($layers[$bp][$path]) && !isset($merged[(string) $layer['parent']])) {
                    continue;
                }
                $merged[$path] = $layer;
                if (!isset($layers[$bp][$path])) {
                    $only[$path] = true;
                }
            }
            $layers[$bp] = $merged;
        }

        return [$layers, $only];
    }

    // Pre:  $nodes are the structure's nodes by id over $tree; $hoverLayers the hover variants' layers (reveal());
    //       $snapshot their snapshot
    // Post: returns $nodes where, in the widest version with a hover variant, every node whose layer differs there
    //       has 'hover' {breakpoint, figmaId, paint?, text?, instance?} (Looks::diff()) and a node the hover variant
    //       lacks 'hover' {breakpoint, figmaId: null, gone: true}; a layer only the hover variant has, under a layer
    //       the component lacks, is the warning interpret.hover.appears (reveal() took the others)
    public static function mark(array $nodes, LayerTree $tree, array $hoverLayers, array $snapshot, Issues $issues): array
    {
        if ($hoverLayers === []) {
            return $nodes;
        }
        $bp = (string) array_key_last($hoverLayers);
        $hover = $hoverLayers[$bp];
        $geometry = [];
        foreach ($tree->order as $path) {
            $default = $tree->layers[$bp][$path] ?? null;
            if ($default === null) {
                continue;
            }
            $id = $tree->ids[$path];
            $changed = $hover[$path] ?? null;
            if ($changed === null) {
                $nodes[$id]['hover'] = ['breakpoint' => $bp, 'figmaId' => null, 'gone' => true];
                continue;
            }
            $diff = Looks::diff($nodes[$id], $default, $changed, $snapshot);
            if ($diff !== []) {
                $nodes[$id]['hover'] = ['breakpoint' => $bp, 'figmaId' => $changed['figmaId']] + $diff;
            }
            if (($what = Looks::geometry($default, $changed)) !== []) {
                $geometry[$id] = ['label' => $nodes[$id]['label'], 'what' => $what];
            }
        }
        Looks::reportGeometry($issues, $geometry, 'hover', 'on hover', $bp);
        foreach ($hover as $path => $layer) {
            if (!isset($tree->layers[$bp][$path])) {
                $issues->add('interpret.hover.appears', Issues::WARNING, null, '“' . LayerPaths::clean((string) $layer['node']['name']) . '” shows only on hover, inside a layer the component lacks: it is left out.', ['figmaId' => $layer['figmaId'], 'breakpoint' => $bp]);
            }
        }

        return $nodes;
    }

    // Pre:  $versions and $hovers are breakpoint => variant (Versions::choose())
    // Post: returns the animation of the widest hover's change from its version, its prototype's (C9: While
    //       hovering or Mouse enter → Change to the hover variant, Looks::prototype()), or null without one
    public static function transition(array $versions, array $hovers): ?array
    {
        $bp = $hovers === [] ? null : array_key_last($hovers);

        return $bp === null || !isset($versions[$bp]) ? null : Looks::prototype($versions[$bp]['tree']['interactions'] ?? [], (string) $hovers[$bp]['nodeId']);
    }
}
