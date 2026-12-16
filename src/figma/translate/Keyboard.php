<?php

namespace celo4ever\fieldslibrary\figma\translate;

use celo4ever\fieldslibrary\controls\KeyboardLooks;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\toolkit\Box;
use celo4ever\fieldslibrary\figma\toolkit\Focusable;

/**
 * A translation's keyboard looks (docs/figma/CONTRACTS.md §4, DESIGN-CONTRACT.md): a design draws no keyboard-focus
 * look, so every node takes the library's, the shipped presets' rule (KeyboardLooks). Each node is described from the
 * structure and its translation:
 * - focusable: an element a visitor can focus, by its profile or its element (a button, a video's controls), or one
 *   Build renders as such (Focusable: a text's hyperlink, a link box, a play control, a menu toggle, a tab, a scroll area);
 * - holder: a box that holds one;
 * - inside: within or on a scroller, or reaching an edge of a box that clips, either of which would cut a ring drawn
 *   outside it, or a dialog;
 * - styled: a button a style preset dresses, whose ring is the preset's;
 * - corners: the radius of the rounded box a focusable node fills, where at rest it draws no pixel (corners()), so the
 *   ring follows the box's corners.
 * Each value it adds is a decision of its rule (keyboard.twin, keyboard.ring), so the import's review shows what the
 * library added. Pure.
 *
 * @internal
 */
final class Keyboard
{
    // Pre:  $registry gives each group's states; $nodes are a translation's nodes {<id>: {profile, style, ref, controls,
    //       decisions, stateRefs?}}, a part (an icon's drawing, a video's controls) carrying its own parent and tag, or
    //       named '<node>.<part>' after its owner; $byId is the structure's nodes by id
    // Post: returns $nodes with each node's keyboard looks in its style and stateRefs, and each value added as a
    //       decision after its others ({breakpoint: the state key, group, value, rule})
    public static function apply(Registry $registry, array $nodes, array $byId): array
    {
        // A part a fragment declares (the image fragment's video nodes) carries no parent: its owner is the node its
        // name extends, '<node>.<part>' (CONTRACTS §4).
        $parent = static fn (string $id): ?string => $nodes[$id]['parent'] ?? $byId[$id]['parent'] ?? (str_contains($id, '.') ? substr($id, 0, (int) strrpos($id, '.')) : null);
        $tag = static fn (string $id): string => (string) ($nodes[$id]['tag'] ?? $byId[$id]['tag'] ?? '');
        $order = array_column($registry->breakpoints(), 'key');
        $focusable = [];
        $holders = [];
        $scrollers = [];
        foreach ($nodes as $id => $node) {
            $id = (string) $id;
            if (Registry::takesControlState('focus', (string) $node['profile'], $tag($id), isset($byId[$id]) && Focusable::declared($byId[$id]))) {
                $focusable[$id] = true;
                for ($up = $parent($id); $up !== null; $up = $parent($up)) {
                    $holders[$up] = true;
                }
            }
            if (self::scrolls($node['style'])) {
                $scrollers[$id] = true;
            }
        }
        foreach ($nodes as $id => $node) {
            $id = (string) $id;
            $inside = isset($scrollers[$id]) || $tag($id) === 'dialog';
            for ($up = $parent($id); $up !== null && !$inside; $up = $parent($up)) {
                $inside = isset($scrollers[$up]);
            }
            $inside = $inside || (isset($focusable[$id]) && self::cut($id, $nodes, $byId, $parent, $order));
            [$style, $refs, $added] = KeyboardLooks::apply($registry, $node['style'], $node['stateRefs'] ?? [], [
                'focusable' => isset($focusable[$id]),
                'holder' => isset($holders[$id]),
                'inside' => $inside,
                'styled' => ($byId[$id]['role'] ?? null) === 'button',
                'corners' => isset($focusable[$id]) ? self::corners($id, $nodes, $byId, $parent, $order) : [],
            ]);
            $nodes[$id]['style'] = $style;
            if ($refs !== []) {
                $nodes[$id]['stateRefs'] = $refs;
            }
            foreach ($added as [$key, $group, $value, $rule]) {
                $nodes[$id]['decisions'][] = ['breakpoint' => $key, 'group' => $group, 'value' => $value, 'rule' => $rule, 'figma' => null, 'measure' => null, 'delta' => null];
            }
        }

        return $nodes;
    }

    // Pre:  $id is a node of $nodes; $byId the structure's nodes by id; $parent gives a node's parent; $order the
    //       breakpoint keys, narrowest first
    // Post: returns whether, at a breakpoint it shows, its structure box reaches within Box::SLACK of an edge of an
    //       ancestor that clips along that edge's axis there (clipsAt()): that box would cut a ring drawn outside it. A
    //       part has no structure box and keeps the side its fragment declares
    private static function cut(string $id, array $nodes, array $byId, \Closure $parent, array $order): bool
    {
        foreach ($byId[$id]['size'] ?? [] as $bp => $size) {
            $box = $size['box'] ?? null;
            for ($up = $parent($id); $box !== null && $up !== null; $up = $parent($up)) {
                $frame = $byId[$up]['size'][$bp]['box'] ?? null;
                if ($frame === null || !isset($nodes[$up])) {
                    continue;
                }
                [$top, $right, $bottom, $left] = Box::gaps($box, $frame);
                if ((self::clipsAt($nodes[$up]['style'], 'overflowX', (string) $bp, $order) && min($left, $right) <= Box::SLACK)
                    || (self::clipsAt($nodes[$up]['style'], 'overflowY', (string) $bp, $order) && min($top, $bottom) <= Box::SLACK)) {
                    return true;
                }
            }
        }

        return false;
    }

    // Pre:  as cut()'s
    // Post: returns the radius groups of the nearest ancestor that sets one (a borderRadius group other than none or
    //       0), when at every breakpoint both show, at least one, $id's structure box equals that ancestor's within
    //       Box::SLACK on every side, and it clips along no axis the ancestor does not; and $id paints nothing
    //       (paints()). Its radius then draws no pixel at rest, and its ring follows the box's corners instead of
    //       drawing square ones past them or cut by them. Else [], and always for a part, which has no structure box
    private static function corners(string $id, array $nodes, array $byId, \Closure $parent, array $order): array
    {
        if (!isset($byId[$id]['size']) || self::paints($byId[$id])) {
            return [];
        }
        for ($up = $parent($id); $up !== null; $up = $parent($up)) {
            $around = $nodes[$up]['style'] ?? [];
            $radius = array_filter($around, static fn (mixed $value, string|int $group): bool => str_starts_with((string) $group, 'borderRadius') && array_diff((array) $value, ['none', '0']) !== [], ARRAY_FILTER_USE_BOTH);
            if ($radius === []) {
                continue;
            }
            $compared = false;
            foreach ($byId[$id]['size'] as $bp => $size) {
                $box = $size['box'] ?? null;
                $frame = $byId[$up]['size'][$bp]['box'] ?? null;
                if ($box === null || $frame === null) {
                    continue;
                }
                [$top, $right, $bottom, $left] = Box::gaps($box, $frame);
                if (max(abs($top), abs($right), abs($bottom), abs($left)) > Box::SLACK) {
                    return [];
                }
                foreach (['overflowX', 'overflowY'] as $axis) {
                    if (self::clipsAt($nodes[$id]['style'], $axis, (string) $bp, $order) && !self::clipsAt($around, $axis, (string) $bp, $order)) {
                        return [];
                    }
                }
                $compared = true;
            }

            return $compared ? $radius : [];
        }

        return [];
    }

    // Pre:  $node is a structure node
    // Post: returns whether it paints at some breakpoint, where a radius would show: a fill or a stroke that is not
    //       transparent, an effect, or an image, as Verify reads a node that paints (fidelity.js edgeChecks())
    private static function paints(array $node): bool
    {
        if (($node['role'] ?? null) === 'image') {
            return true;
        }
        $shown = static fn (array $paint): bool => (float) ($paint['opacity'] ?? 1) > 0;
        foreach ($node['paint'] ?? [] as $paint) {
            if (array_filter($paint['fills'] ?? [], $shown) !== [] || array_filter($paint['strokes'] ?? [], $shown) !== [] || ($paint['effects'] ?? []) !== []) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $style is a node's style; $axis is overflowX or overflowY; $bp one of $order, the breakpoint keys narrowest
    //       first
    // Post: returns whether it clips along that axis at $bp (hidden or clip): the axis's own group where it sets one
    //       there, else overflow, as the axis's class overrides the shorthand's
    private static function clipsAt(array $style, string $axis, string $bp, array $order): bool
    {
        return in_array(self::valueAt($style[$axis] ?? null, $bp, $order) ?? self::valueAt($style['overflow'] ?? null, $bp, $order), ['hidden', 'clip'], true);
    }

    // Pre:  $value is a group's value (a value, a responsive map or null); $bp one of $order
    // Post: returns its value at $bp, mobile-first: a map's at the widest of its breakpoints up to $bp, null if none
    private static function valueAt(string|array|null $value, string $bp, array $order): ?string
    {
        if (!is_array($value)) {
            return $value;
        }
        $at = null;
        foreach ($order as $key) {
            $at = isset($value[$key]) ? (string) $value[$key] : $at;
            if ($key === $bp) {
                break;
            }
        }

        return $at;
    }

    // Pre:  $style is a node's style
    // Post: returns whether it scrolls at some breakpoint (overflow, overflowX or overflowY auto or scroll)
    private static function scrolls(array $style): bool
    {
        foreach (['overflow', 'overflowX', 'overflowY'] as $group) {
            if (array_intersect((array) ($style[$group] ?? []), ['auto', 'scroll']) !== []) {
                return true;
            }
        }

        return false;
    }
}
