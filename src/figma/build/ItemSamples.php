<?php

namespace celo4ever\fieldslibrary\figma\build;

use celo4ever\fieldslibrary\figma\toolkit\Naming;

/**
 * The sample images of a list's items (docs/figma/CONTRACTS.md §6): each item shows the image its own Figma layer
 * is filled with, so an image a later item shows that the template does not is a sample of its own, which that
 * item's preview and demo content name ({sample: <key>}). SampleImages ships the files and PackageBuilder declares
 * and names them from the same keys. Pure.
 *
 * @internal
 */
final class ItemSamples
{
    // Pre:  $structure is a figma-structure@1 document
    // Post: returns node id => imageRef => {key, item}: for every node of a list template's subtree (its nearest
    //       template) whose items record an image (Interpret's 'images'), every image they show, in document order
    //       (items()): the first, the template's own, keyed by the node id (its sample), and each other one
    //       <node>Item<n>, n the first item (1-based) that shows it, a name no node takes
    public static function keys(array $structure): array
    {
        $byId = array_column($structure['nodes'], null, 'id');
        $taken = array_keys($byId);
        $keys = [];
        foreach ($structure['nodes'] as $node) {
            if (!is_array($node['list'] ?? null)) {
                continue;
            }
            foreach (self::items($byId, $node['id']) as $n => $item) {
                foreach ($item['images'] ?? [] as $id => $ref) {
                    $id = (string) $id;
                    if (self::templateOf($byId, $id) !== $node['id'] || isset($keys[$id][$ref])) {
                        continue;
                    }
                    $key = isset($keys[$id]) ? Naming::unique("{$id}Item" . ($n + 1), $taken) : $id;
                    $taken[] = $key;
                    $keys[$id][$ref] = ['key' => $key, 'item' => $n + 1];
                }
            }
        }

        return $keys;
    }

    // Pre:  $byId maps a structure's node ids to its nodes; $templateId is a list template among them
    // Post: returns its items in document order: a list's own, or, inside the item of another list, the items of
    //       every outer item in turn (each outer item keeps its own under 'lists')
    public static function items(array $byId, string $templateId): array
    {
        $outer = null;
        for ($at = $byId[$templateId]['parent'] ?? null; $at !== null; $at = $byId[$at]['parent'] ?? null) {
            if (is_array($byId[$at]['list'] ?? null)) {
                $outer = $at;
                break;
            }
        }
        if ($outer === null) {
            return $byId[$templateId]['list']['items'];
        }

        return array_merge([], ...array_map(static fn (array $item): array => $item['lists'][$templateId] ?? [], self::items($byId, $outer)));
    }

    // Pre:  $byId as items(); $id one of its node ids
    // Post: returns the nearest list template at or above $id, or null
    private static function templateOf(array $byId, string $id): ?string
    {
        for ($at = $id; $at !== null; $at = $byId[$at]['parent'] ?? null) {
            if (is_array($byId[$at]['list'] ?? null)) {
                return $at;
            }
        }

        return null;
    }
}
