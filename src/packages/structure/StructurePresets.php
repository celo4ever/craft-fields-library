<?php

namespace celo4ever\fieldslibrary\packages\structure;

use celo4ever\fieldslibrary\manifest\ComponentDefinition;

/**
 * A structure component's stored presets after an Apply (docs/specs/STRUCTURE-MODE.md §4.5 step 5; the owner's decision
 * 2): the structure is shared by every preset, so each loses the settings of the nodes the new structure lacks and
 * gains each new node's starting look, its manifest 'initial'. A node that stays keeps its own look. Pure.
 *
 * @internal
 */
final class StructurePresets
{
    // Pre:  $settings are a stored preset's settings for the default variant of $old
    // Post: returns them for $new: every node $new lacks dropped (a fragment's parts are nodes of their own), every
    //       node $new adds given its initialSettings() entry unless the settings hold it already, the rest unchanged
    public static function upgrade(array $settings, ComponentDefinition $old, ComponentDefinition $new): array
    {
        $now = $new->nodeIds('default');
        $before = $old->nodeIds('default');
        $initial = $new->initialSettings('default')['nodes'] ?? [];
        $nodes = array_filter($settings['nodes'] ?? [], static fn (string $id): bool => in_array($id, $now, true), ARRAY_FILTER_USE_KEY);
        foreach ($now as $id) {
            if (!in_array($id, $before, true) && isset($initial[$id]) && !isset($nodes[$id])) {
                $nodes[$id] = $initial[$id];
            }
        }
        if (!isset($settings['nodes']) && $nodes === []) {
            return $settings;
        }

        return ['nodes' => $nodes] + $settings;
    }
}
