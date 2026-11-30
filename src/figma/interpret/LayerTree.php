<?php

namespace celo4ever\fieldslibrary\figma\interpret;

/**
 * A component's versions aligned into one tree (docs/figma/CONTRACTS.md §3, Versions): each version's kept layers by
 * path, the union of their paths in the widest version's order, and the node id each path became. What Interpret
 * reads a look's differences against (a hover, a card's hover, the active tab). Immutable.
 *
 * @internal
 */
final class LayerTree
{
    // Pre:  $layers is breakpoint => (path => layer) in breakpoint order (Layers::of()); $order the union of their
    //       paths (Layers::union()); $ids path => node id for every path of $order
    // Post: the tree holds them
    public function __construct(public readonly array $layers, public readonly array $order, public readonly array $ids)
    {
    }

    // Pre:  none
    // Post: returns the widest version's breakpoint
    public function widest(): string
    {
        return (string) array_key_last($this->layers);
    }

    // Pre:  none
    // Post: returns the node id of the layer at $path, or null when no node stands for it
    public function id(string $path): ?string
    {
        return $this->ids[$path] ?? null;
    }
}
