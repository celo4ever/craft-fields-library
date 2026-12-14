<?php

namespace celo4ever\fieldslibrary\figma\translate;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\interpret\Versions;
use celo4ever\fieldslibrary\figma\toolkit\Issues;

/**
 * A node's looks as state values (docs/figma/CONTRACTS.md §4, Hover, A card's hover, A prototype's timing; P7, P9,
 * P10, J6): a group a look changes, or no longer paints, takes its value under the look's state key; a layer a look
 * alone shows fades in under it; a button a container's look swaps to another variant takes that variant's style
 * preset there (stateRefs); and every change is timed by its prototype, else by the editor's default transition.
 * One per translation: it records into that translation's issues. Pure.
 *
 * @internal
 */
final class States
{
    // The groups a look can drop when its variant no longer paints them: back to Responsive::RESET, or to DROPS.
    private const DROPPABLE = [
        'bgColor', 'borderColor', 'outlineColor', 'stroke', 'boxShadow', 'opacity', 'blur', 'backdropBlur', 'textDecoration',
        'borderRadius', 'borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft',
    ];

    // What a dropped group takes under a look where Responsive::RESET has none, or one the look cannot draw: a
    // removed border or outline turns transparent (it keeps its width, which an inside stroke takes from the
    // padding, so nothing moves), a removed underline is none.
    private const DROPS = ['borderColor' => 'transparent', 'outlineColor' => 'transparent', 'textDecoration' => 'none'];

    // Figma's prototype easings => the transitionEase value closest in shape: a spring settles as an ease out.
    private const EASINGS = [
        'LINEAR' => 'linear', 'EASE_IN' => 'in', 'EASE_OUT' => 'out', 'EASE_IN_AND_OUT' => 'in-out',
        'EASE_IN_BACK' => 'in', 'EASE_OUT_BACK' => 'out', 'EASE_IN_AND_OUT_BACK' => 'in-out', 'CUSTOM_CUBIC_BEZIER' => 'in-out',
        'GENTLE' => 'out', 'QUICK' => 'out', 'BOUNCY' => 'out', 'SLOW' => 'out', 'CUSTOM_SPRING' => 'out',
    ];

    // Pre:  $registry is the registry of the values (its groups' states), $lengths decides a duration, $mapping is
    //       map.json (a button variant's style preset); $issues are the translation's
    // Post: the looks are decided against them, their issues recorded in $issues
    public function __construct(private readonly Registry $registry, private readonly Lengths $lengths, private readonly Mapping $mapping, private readonly Issues $issues)
    {
    }

    // Pre:  $instance is the button variant $look swaps node $id to (Interpret's instance, with its fill)
    // Post: under a container's look the button takes the style preset map.json maps the variant to (P10): $out's
    //       stateRefs under the look's state, with its decision (map.component) and the look's transition; unmapped,
    //       or under any other look (a button keeps one style preset), the change is the warning translate.hover.style
    public function button(string $id, array $instance, StateLook $look, NodeStyle $out): void
    {
        $what = Mapping::componentKey($instance) . ($instance['fill'] === null ? '' : ", fill {$instance['fill']}");
        $preset = $this->mapping->component($instance)['preset'] ?? null;
        if ($look->container() && is_string($preset)) {
            $out->stateRefs[$look->state] = $preset;
            $out->decide($look->state, 'stateRefs', $preset, 'map.component', Mapping::componentKey($instance));
            $this->transition($out, $look->timing, $look->bare());
        } elseif ($look->container()) {
            $this->issues->add('translate.hover.style', Issues::WARNING, $id, "On its container's hover the button becomes “{$what}”, which map.json does not map to a style preset (C5 · F2): import its set as style presets, or map it.", ['instance' => $instance]);
        } else {
            $this->issues->add('translate.hover.style', Issues::WARNING, $id, ucfirst($look->when()) . " the button becomes “{$what}”: a button keeps one style preset, so the change is left out.", ['instance' => $instance]);
        }
    }

    // Pre:  $changed is group => {value, rule, figma, measure, delta}, the values node $id's look decides at its
    //       breakpoint, where its own values are $before; $gone when the look's variant lacks the node
    // Post: every group whose value the look changes, or no longer paints (DROPPABLE, back to Responsive::RESET;
    //       none for a node that is gone), takes that value under the look's state in $out's style, with its
    //       decision (the reset's rule '<look>.reset'); a group with no such state is the warning
    //       translate.hover.unsupported, naming when the look shows. A node with a look's value gets the look's
    //       transition (transition())
    public function apply(string $id, StateLook $look, array $changed, array $before, bool $gone, NodeStyle $out): void
    {
        $groups = array_keys($changed + ($gone ? [] : array_intersect_key($before, array_flip(self::DROPPABLE))));
        $kept = 0;
        foreach ($groups as $group) {
            $value = $changed[$group]['value'] ?? self::DROPS[$group] ?? Responsive::RESET[$group] ?? null;
            if ($value === null || $value === ($before[$group] ?? null)) {
                continue;
            }
            if (!in_array($look->bare(), $this->registry->group($group)['states'] ?? [], true)) {
                $this->issues->add('translate.hover.unsupported', Issues::WARNING, $id, "{$group} changes to {$value} " . $look->when() . ", but the registry gives {$group} no {$look->bare()} state: it is left out.", ['group' => $group, 'value' => $value, 'state' => $look->state]);
                continue;
            }
            $out->style[$group] = self::withState($out->style[$group] ?? null, $look->state, $value);
            $decision = $changed[$group] ?? ['rule' => "{$look->key}.reset", 'figma' => null, 'measure' => null, 'delta' => null];
            $out->decisions[] = ['breakpoint' => $look->state, 'group' => $group, 'value' => $value] + array_diff_key($decision, ['value' => true]);
            $kept++;
        }
        if ($kept > 0) {
            $this->transition($out, $look->timing, $look->bare());
        }
    }

    // Pre:  $out is a scrolling header's root (Interpret's 'scroll', C19); $hide whether the set declares CMS:
    //       hide-on-scroll
    // Post: the root stays at the top of the page as the library's nav does (sticky, top 0, above the page at z 50);
    //       with $hide it also slides up out of view under Hidden on scroll (translateY -full) and its looks change
    //       with Only what changes at the Brand's base duration, easing out (the motion standard's Header)
    public function scrolling(NodeStyle $out, bool $hide): void
    {
        foreach (['position' => 'sticky', 'top' => '0', 'zIndex' => '50'] as $group => $value) {
            $out->style[$group] = $value;
            $out->decide(null, $group, $value, 'scroll.sticky');
        }
        if (!$hide) {
            return;
        }
        $out->style['translateY'] = self::withState($out->style['translateY'] ?? null, 'scrollHidden', '-full');
        $out->decide('scrollHidden', 'translateY', '-full', 'scroll.hide');
        foreach (['transition' => 'auto', 'transitionDuration' => 'base', 'transitionEase' => 'brand-out'] as $group => $value) {
            $out->style[$group] = $value;
            $out->decide(null, $group, $value, 'scroll.hide');
        }
    }

    // Pre:  $padding is a header's own padding {from, to} at the top and once scrolled at $bp, each [top, right, bottom,
    //       left] in px (Interpret's scrolled padding, C19)
    // Post: a header that sheds only space above it once scrolled (a lower top padding, C21's space above the bar)
    //       moves up by the difference in its Scrolled look at $bp (translateY, scroll.shed), the bar keeping its height
    //       on screen as the Scrolled variant draws it, since padding takes no Scrolled state; any other change of its
    //       padding is the warning translate.scroll.padding, and stays as at the top
    public function shed(string $id, NodeStyle $out, string $bp, array $padding): void
    {
        [$from, $to] = [$padding['from'], $padding['to']];
        $lower = $from[0] - $to[0];
        $kept = abs($from[1] - $to[1]) < 0.5 && abs($from[2] - $to[2]) < 0.5 && abs($from[3] - $to[3]) < 0.5;
        if ($lower >= 0.5 && $kept) {
            $key = StateLook::at($bp, 'scrolled');
            $value = '-' . rtrim(rtrim(number_format($lower, 2, '.', ''), '0'), '.') . 'px';
            $out->style['translateY'] = self::withState($out->style['translateY'] ?? null, $key, $value);
            $out->decide($key, 'translateY', $value, 'scroll.shed', $padding, $lower);

            return;
        }
        $this->issues->add('translate.scroll.padding', Issues::WARNING, $id, 'Once the page has scrolled, the header\'s padding changes other than a smaller top: only space shed above the bar is drawn (a move up), so the rest stays as at the top.', ['breakpoint' => $bp, 'from' => $from, 'to' => $to]);
    }

    // Pre:  $node shows only on the component's hover (Interpret's hoverOnly, P9); $timing is the component's hover
    //       prototype, or null
    // Post: the node is transparent until its component is hovered: opacity 0, and its own opacity (else 100) under
    //       the component hover at each breakpoint it has one (hover.appears), with the transition
    public function hoverOnly(array $node, NodeStyle $out, ?array $timing): void
    {
        // Its own opacity may differ per breakpoint: each value applies under the component hover there.
        $own = $out->style['opacity'] ?? '100';
        $own = is_array($own) ? $own : ['base' => $own];
        $opacity = ['base' => '0', Registry::COMPONENT_HOVER => $own['base'] ?? '100'];
        foreach (array_diff_key($own, ['base' => true]) as $bp => $value) {
            $opacity["{$bp}:" . Registry::COMPONENT_HOVER] = $value;
        }
        $out->style['opacity'] = $opacity;
        $out->decide(Registry::COMPONENT_HOVER, 'opacity', $opacity[Registry::COMPONENT_HOVER], 'hover.appears', $node['figmaId']);
        $this->transition($out, $timing, Registry::COMPONENT_HOVER);
    }

    // Pre:  $node shows only on its item's hover (Interpret's itemHoverOnly, P10); $state is the item hover's style
    //       key; $timing the item's prototype animation, or null
    // Post: the node is transparent until its item is hovered: opacity 0, and its own opacity (else 100) under
    //       $state (hover.appears), with the transition
    public function itemHoverOnly(array $node, NodeStyle $out, string $state, ?array $timing): void
    {
        // Its own opacity may differ per breakpoint, as a component hover's layer's: each applies under the item
        // hover there.
        $own = $out->style['opacity'] ?? '100';
        $own = is_array($own) ? $own : ['base' => $own];
        [$from, $bare] = str_contains($state, ':') ? explode(':', $state, 2) : ['base', $state];
        $opacity = ['base' => '0', $state => $own[$from] ?? $own['base'] ?? '100'];
        $order = array_flip(Versions::BREAKPOINT_ORDER);
        foreach ($own as $bp => $value) {
            if (($order[$bp] ?? -1) > $order[$from]) {
                $opacity["{$bp}:{$bare}"] = $value;
            }
        }
        $out->style['opacity'] = $opacity;
        $out->decide($state, 'opacity', $opacity[$state], 'hover.appears', $node['figmaId']);
        $this->transition($out, $timing, $bare);
    }

    // Pre:  $out's style has a look's value under $state, a bare state key; $declared is a prototype animation
    //       {ms, easing} or null
    // Post: when the node sets no transition, it gets Only what changes (the properties its looks change): with
    //       $declared, its duration exactly (the step that is that many ms, else the exact ms) and its easing (EASINGS),
    //       rule prototype.transition, the design's timing; else the timing of $state's role
    //       (Registry::defaultTransition()), as the editor gives a first value (hover.transition)
    public function transition(NodeStyle $out, ?array $declared, string $state): void
    {
        if (isset($out->style['transition'])) {
            return;
        }
        if ($declared === null) {
            foreach (Registry::defaultTransition($state) as $group => $value) {
                $out->style[$group] = $value;
                $out->decide(null, $group, $value, 'hover.transition');
            }

            return;
        }
        $ms = (int) $declared['ms'];
        $values = ['transition' => ['auto', null, null]];
        $duration = $this->lengths->stepOrExact('transitionDuration', (string) $ms, $ms);
        if ($duration !== null) {
            $values['transitionDuration'] = [$duration, $ms, 0.0];
        }
        $ease = self::EASINGS[$declared['easing']] ?? null;
        if ($ease !== null) {
            $values['transitionEase'] = [$ease, $declared['easing'], null];
        }
        foreach ($values as $group => [$value, $figma, $delta]) {
            $out->style[$group] = $value;
            $out->decide(null, $group, $value, 'prototype.transition', $figma, null, $delta);
        }
    }

    // Pre:  $current is a group's style value (a key, a style map or null); $state a state key
    // Post: returns it as a style map with $value under $state (a plain key becomes its base)
    private static function withState(string|array|null $current, string $state, string $value): array
    {
        return (is_array($current) ? $current : ($current === null ? [] : ['base' => $current])) + [$state => $value];
    }
}
