<?php

namespace celo4ever\fieldslibrary\figma\translate;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\interpret\Versions;

/**
 * One look of a node the design declares beside its versions (docs/figma/CONTRACTS.md §4, Hover, A card's hover, A
 * prototype's timing): which structure key holds it (Interpret's 'hover', 'active' or 'itemHover'), the style key
 * its values take, and the prototype animation that times it. Immutable.
 *
 * @internal
 */
final class StateLook
{
    // Pre:  $key is the structure node's key of the look; $state the style key its values take ('hover',
    //       'groupHover', 'active', 'activeTab', 'lg:itemHover'); $timing the animation that times the change, or
    //       null for the editor's default transition
    // Post: the look holds them
    private function __construct(public readonly string $key, public readonly string $state, public readonly ?array $timing)
    {
    }

    // Pre:  $node has 'hover' (the component's hover variant changes it); $timing is the component's own hover
    //       prototype (Interpret's 'hover.transition'), or null
    // Post: returns its look: the root's own hover, any other node's the component hover (P9), since the variant is
    //       the whole component under the pointer
    public static function componentHover(array $node, ?array $timing): self
    {
        return new self('hover', $node['parent'] === null ? 'hover' : Registry::COMPONENT_HOVER, $timing);
    }

    // Pre:  $node has 'active' (its tab changes it, J6 T4); $timing is the tabs' prototype (Interpret's
    //       'tabs.transition'), or null
    // Post: returns its look: a trigger's own active state (data-active:), its descendants' inside the active
    //       trigger (in-data-active:)
    public static function activeTab(array $node, ?array $timing): self
    {
        return new self('active', isset($node['tab']['trigger']) ? 'active' : 'activeTab', $timing);
    }

    // Pre:  $node has 'itemHover' (its card's hover changes it, P10); $item is the card's root node
    // Post: returns its look from the breakpoint of the card's hover variant: the card root's own hover, the others'
    //       the item hover, timed by the card's prototype
    public static function itemHover(array $node, array $item): self
    {
        return new self('itemHover', self::at($node['itemHover']['breakpoint'], isset($node['item']) ? 'hover' : Registry::ITEM_HOVER), $item['item']['transition'] ?? null);
    }

    // Pre:  $bp is a breakpoint key at which a header's Scrolled variant changes its root (Interpret's 'scrolled', C19)
    // Post: returns its look there: the root's Scrolled state, which the runtime marks past «Scrolled after»; the
    //       node takes the entry under 'scrolledAt'
    public static function scrolled(string $bp): self
    {
        return new self('scrolledAt', self::at($bp, 'scrolled'), null);
    }

    // Pre:  $bp is a breakpoint key at which a language switcher link carries its active pill look
    // Post: returns its look under the 'current' state (aria-[current=true]:)
    public static function current(string $bp): self
    {
        return new self('current', self::at($bp, 'current'), null);
    }

    // Pre:  $bp is a breakpoint key; $state a registry state
    // Post: returns the style key of $state at $bp: the state alone at base, else '<bp>:<state>'
    public static function at(string $bp, string $state): string
    {
        return $bp === Versions::BREAKPOINT_ORDER[0] ? $state : "{$bp}:{$state}";
    }

    // Pre:  none
    // Post: returns the registry state of the look, without its breakpoint ('lg:itemHover' → 'itemHover')
    public function bare(): string
    {
        return str_contains($this->state, ':') ? substr($this->state, (int) strpos($this->state, ':') + 1) : $this->state;
    }

    // Pre:  none
    // Post: returns whether the look is a container's state (the item or the component hovered), under which a
    //       styled node may take another style preset (stateRefs)
    public function container(): bool
    {
        return in_array($this->bare(), Registry::CONTAINER_STATES, true);
    }

    // Pre:  none
    // Post: returns when the look shows, as a message says it: in the active tab, on the item's hover, on the
    //       component's hover, or on hover (the root's own)
    public function when(): string
    {
        return match (true) {
            $this->key === 'active' => 'in the active tab',
            $this->key === 'itemHover' => 'on the item\'s hover',
            $this->key === 'scrolledAt' => 'once the page has scrolled',
            $this->key === 'current' => 'for the current language',
            $this->bare() === Registry::COMPONENT_HOVER => 'on the component\'s hover',
            default => 'on hover',
        };
    }
}
