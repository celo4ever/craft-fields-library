<?php

namespace celo4ever\fieldslibrary\figma\interpret;

use celo4ever\fieldslibrary\figma\toolkit\TagMark;

/**
 * How a layer is keyed across a component's variants (docs/figma/CONTRACTS.md §3, Versions · Alignment): by the path
 * of its cleaned names from the variant's root, a repeated sibling name told apart by its rank ('Card', 'Card#1').
 * Versions, hover variants, a card's hover and a tabs component's options are aligned by these keys, so every walk of
 * a tree names its layers through children(). Pure.
 *
 * @internal
 */
final class LayerPaths
{
    // Separates the layer names of a path: Figma layer names may hold '/'.
    public const SEP = "\x1F";

    // Pre:  $children are a REST node's children; $path is the node's own path ('' for a variant's root)
    // Post: returns, for each child that is a node, keeping its index, [its path, the child]: the path is $path, SEP,
    //       its clean() name and, from the second sibling of that name on, '#<rank>' (1 for the second)
    public static function children(array $children, string $path): array
    {
        $out = [];
        $seen = [];
        foreach ($children as $i => $child) {
            if (!is_array($child)) {
                continue;
            }
            $clean = self::clean((string) $child['name']);
            $rank = $seen[$clean] = ($seen[$clean] ?? -1) + 1;
            $out[$i] = [$path . self::SEP . $clean . ($rank > 0 ? "#{$rank}" : ''), $child];
        }

        return $out;
    }

    // Pre:  none
    // Post: returns a layer name without its tag mark (TagMark), trimmed
    public static function clean(string $name): string
    {
        return TagMark::strip($name);
    }

    // Pre:  $path is a layer path other than a root's
    // Post: returns its parent's path
    public static function parent(string $path): string
    {
        return substr($path, 0, (int) strrpos($path, self::SEP));
    }

    // Pre:  none
    // Post: returns whether $path is $ancestor or a layer inside it
    public static function within(string $path, string $ancestor): bool
    {
        return $path === $ancestor || str_starts_with($path, $ancestor . self::SEP);
    }
}
