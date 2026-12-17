<?php

namespace celo4ever\fieldslibrary\controls;

/**
 * A node's keyboard looks (the motion standard's focus and press, WCAG 2.4.7): each hover look takes its keyboard twin
 * with the hover's value, every element a visitor can focus whose look is its own draws the Brand's focus ring, with
 * the corners of the rounded box it fills, or the two-tone ring where it sits over media, a form option draws the ring
 * while its control has the focus, and a button style shrinks while pressed. A design draws none of
 * them (docs/figma/DESIGN-CONTRACT.md): the shipped presets and a Figma import take them from this one rule, so the two
 * never differ. It writes state keys, never variants, so what a key compiles to may change without touching a preset.
 * Pure.
 *
 * @internal
 */
final class KeyboardLooks
{
    // What a button style shrinks to while pressed.
    public const PRESSED_SCALE = '97';

    // Pre:  $registry gives each group's states; $style is a node's registry style (group => value or style map) and
    //       $stateRefs its stateRefs (state key => style preset uid); $node says what the node is, each key false when
    //       left out: 'focusable' (a visitor can focus it, Registry::takesControlState('focus', …)), 'holder' (it holds
    //       an element a visitor can focus), 'inside' (its ring is drawn just inside its box: within a scroller, which
    //       clips what is drawn outside it, on a scroller, or on a dialog, whose edges may be the screen's), 'styled' (a
    //       style preset dresses it, whose ring it shows), 'option' (a form option, Registry::takesControlState(
    //       'optionFocus', …)), 'press' (a button style's root), 'styleRoot' (a button or link style's root) and 'media'
    //       (a control over a photo, a video or a scene, whose manifest declares a media ring); and 'corners', the radius groups of the rounded box the node
    //       fills where its caller found one (group => value or style map), else none
    // Post: returns [style, stateRefs, added]:
    //       - every hover value, at its breakpoint, also under its twin where the group takes that state and the node
    //         sets none there: Focus on a node a visitor can focus, else Focus inside on a holder, and Item focus and
    //         Style focus for the item's and the style's hover (Registry::KEYBOARD_TWINS); a style preset an item's
    //         hover swaps in, also under Item focus;
    //       - on a focusable node no style preset dresses, Registry::FOCUS_RING under Focus ('inside' or 'outside'),
    //         Registry::MEDIA_RING on a media node, in place of a box shadow ring under Focus; on a style's root, also
    //         the outside Registry::MEDIA_RING under Focus over an image; on a form option that cannot be focused, the
    //         outside ring under Option focus;
    //       - on a button style's root, PRESSED_SCALE under Pressed;
    //       - on a focusable node no style preset dresses that sets no radius of its own (a borderRadius group other
    //         than none or 0), each group of 'corners' it lacks, at rest: an outline follows its element's radius, so
    //         its ring keeps the box's corners instead of drawing square ones past them or cut by them;
    //       added lists what it set, each [key, group ('stateRefs' for a style preset), value, rule]: rule
    //       keyboard.twin, keyboard.ring (a corner's under each breakpoint key it sets, 'base' at rest) or
    //       keyboard.press
    public static function apply(Registry $registry, array $style, array $stateRefs, array $node): array
    {
        $added = [];
        $twins = ['hover' => ($node['focusable'] ?? false) ? 'focus' : (($node['holder'] ?? false) ? Registry::FOCUS_INSIDE : null)] + Registry::KEYBOARD_TWINS;
        foreach ($style as $group => $value) {
            if (!is_array($value)) {
                continue;
            }
            $states = $registry->group((string) $group)['states'] ?? [];
            foreach ($value as $key => $hover) {
                [$bp, $state] = self::split((string) $key);
                $twin = $twins[$state] ?? null;
                if ($twin !== null && in_array($twin, $states, true) && !isset($value[$bp . $twin])) {
                    $value[$bp . $twin] = $hover;
                    $added[] = [$bp . $twin, (string) $group, $hover, 'keyboard.twin'];
                }
            }
            $style[$group] = $value;
        }
        foreach ($stateRefs as $key => $uid) {
            [$bp, $state] = self::split((string) $key);
            $twin = Registry::KEYBOARD_TWINS[$state] ?? null;
            if ($twin !== null && in_array($twin, Registry::REF_STATES, true) && !isset($stateRefs[$bp . $twin])) {
                $stateRefs[$bp . $twin] = $uid;
                $added[] = [$bp . $twin, 'stateRefs', $uid, 'keyboard.twin'];
            }
        }
        if (($node['focusable'] ?? false) && !($node['styled'] ?? false)) {
            $shadow = $style['boxShadow'] ?? null;
            if (is_array($shadow)) {
                // A box shadow ring is dropped in forced colours, where the outline stays.
                $kept = array_filter($shadow, static fn (string|int $key): bool => !str_ends_with((string) $key, 'focus'), ARRAY_FILTER_USE_KEY);
                if ($kept === []) {
                    unset($style['boxShadow']);
                } else {
                    $style['boxShadow'] = array_keys($kept) === ['base'] ? $kept['base'] : $kept;
                }
            }
            $rings = ($node['media'] ?? false) ? Registry::MEDIA_RING : Registry::FOCUS_RING;
            self::ring($style, $added, 'focus', $rings[($node['inside'] ?? false) ? 'inside' : 'outside']);
            if ($node['styleRoot'] ?? false) {
                // A button or a link may sit over a picture, where no single ink holds on every pixel.
                self::ring($style, $added, Registry::MEDIA_FOCUS, Registry::MEDIA_RING['outside']);
            }
        }
        if (!($node['focusable'] ?? false) && ($node['option'] ?? false)) {
            self::ring($style, $added, 'optionFocus', Registry::FOCUS_RING['outside']);
        }
        if ($node['press'] ?? false) {
            $style['scale'] = self::withState($style['scale'] ?? null, 'pressed', self::PRESSED_SCALE);
            $added[] = ['pressed', 'scale', self::PRESSED_SCALE, 'keyboard.press'];
        }
        if (($node['focusable'] ?? false) && !($node['styled'] ?? false) && !self::rounded($style)) {
            foreach (array_diff_key($node['corners'] ?? [], $style) as $group => $value) {
                $style[$group] = $value;
                foreach (is_array($value) ? $value : ['base' => $value] as $key => $at) {
                    $added[] = [(string) $key, (string) $group, (string) $at, 'keyboard.ring'];
                }
            }
        }

        return [$style, $stateRefs, $added];
    }

    // Pre:  $ring is one of Registry::FOCUS_RING or Registry::MEDIA_RING; $key the state key it is drawn under
    // Post: $style takes each of its groups' values under $key, recorded in $added (keyboard.ring)
    private static function ring(array &$style, array &$added, string $key, array $ring): void
    {
        foreach ($ring as $group => $value) {
            $style[$group] = self::withState($style[$group] ?? null, $key, $value);
            $added[] = [$key, $group, $value, 'keyboard.ring'];
        }
    }

    // Pre:  $style is a node's registry style
    // Post: returns whether it sets a radius of its own: a borderRadius group with a value other than none or 0
    private static function rounded(array $style): bool
    {
        foreach ($style as $group => $value) {
            if (str_starts_with((string) $group, 'borderRadius') && array_diff((array) $value, ['none', '0']) !== []) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $key is a style key ('hover', 'lg:itemHover')
    // Post: returns [its breakpoint with its colon, or '', its state]
    private static function split(string $key): array
    {
        $at = strpos($key, ':');

        return $at === false ? ['', $key] : [substr($key, 0, $at + 1), substr($key, $at + 1)];
    }

    // Pre:  $current is a group's value (a key, a style map or null); $key a state key
    // Post: returns it as a style map (a plain value under 'base') with $value under $key
    private static function withState(string|array|null $current, string $key, string $value): array
    {
        $map = is_array($current) ? $current : ($current === null ? [] : ['base' => $current]);
        $map[$key] = $value;

        return $map;
    }
}
