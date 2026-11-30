<?php

namespace celo4ever\fieldslibrary\figma\translate;

/**
 * A node's translation while its looks are decided (docs/figma/CONTRACTS.md §4): its style in canonical form, the
 * decision behind each value, in order, and the style presets it takes under its container's states (stateRefs).
 * Translate fills it once per node; States adds the looks to it.
 *
 * @internal
 */
final class NodeStyle
{
    // Pre:  $style is the node's merged style, $decisions the decisions behind it so far
    // Post: the node's translation holds them, with no stateRefs yet
    public function __construct(public array $style, public array $decisions = [], public array $stateRefs = [])
    {
    }

    // Pre:  $breakpoint is the decision's breakpoint or state key, or null for one of the whole node
    // Post: the decision {breakpoint, group, value, rule, figma, measure, delta} is added, after the others
    public function decide(?string $breakpoint, string $group, string $value, string $rule, mixed $figma = null, mixed $measure = null, ?float $delta = null): void
    {
        $this->decisions[] = ['breakpoint' => $breakpoint, 'group' => $group, 'value' => $value, 'rule' => $rule, 'figma' => $figma, 'measure' => $measure, 'delta' => $delta];
    }
}
