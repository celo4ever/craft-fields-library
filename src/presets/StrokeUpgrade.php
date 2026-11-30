<?php

namespace celo4ever\fieldslibrary\presets;

use celo4ever\fieldslibrary\controls\Registry;

/**
 * The 2.9.0 stroke (docs/specs/P14-STROKE.md). Until 2.9.0 the Figma importer drew a stroke on some sides, or under a
 * pixel, as inset layers on top of the node's boxShadow value, which the editor could only show as «Custom shadow».
 * It is now the group stroke: one width per side and one colour, an inset shadow of its own that Tailwind composes
 * over the node's shadow. At each breakpoint or state of a boxShadow value, its leading stroke layers move to
 * stroke and the rest stays, each side with 'none' where the other has a value, so every node paints as before.
 * Those layers are the importer's: inset, no blur and no spread, an offset on one axis, one brand colour, each side
 * once, ahead of the node's own shadows.
 *
 * @internal
 */
final class StrokeUpgrade
{
    public const GROUP = 'stroke';

    public const SHADOW = 'boxShadow';

    // One shadow layer of a boxShadow value, with its parts captured: inset, x, y, blur, spread and colour.
    private const LAYER = '/(inset_)?(-?\d+(?:\.\d+)?)px_(-?\d+(?:\.\d+)?)px_(\d+(?:\.\d+)?)px_(-?\d+(?:\.\d+)?)px_(#[0-9a-f]{6}(?:[0-9a-f]{2})?|var\(--fl-[a-z0-9-]+\)|color-mix\(in_srgb,var\(--fl-[a-z0-9-]+\)_\d+(?:\.\d+)?%,transparent\))/';

    // Pre:  $settings is a preset settings object
    // Post: returns the settings with every node whose boxShadow holds stroke layers split into stroke, placed just
    //       before boxShadow, and boxShadow: per key, the stroke layers or 'none' and the other layers or 'none'; a
    //       group left with 'none' only is removed, and one with base only is a plain value; null when no node's
    //       boxShadow holds a stroke layer
    public static function upgradeSettings(array $settings): ?array
    {
        if (!is_array($settings['nodes'] ?? null)) {
            return null;
        }
        $changed = false;
        foreach ($settings['nodes'] as $id => $node) {
            $style = is_array($node) ? ($node['style'] ?? null) : null;
            if (!is_array($style) || !array_key_exists(self::SHADOW, $style) || array_key_exists(self::GROUP, $style)) {
                continue;
            }
            $shadows = is_array($style[self::SHADOW]) ? $style[self::SHADOW] : ['base' => $style[self::SHADOW]];
            $strokes = [];
            $rest = [];
            foreach ($shadows as $key => $value) {
                [$stroke, $others] = is_string($value) ? self::split($value) : [null, $value];
                $strokes[(string) $key] = $stroke ?? 'none';
                $rest[(string) $key] = $others ?? 'none';
            }
            if (array_filter($strokes, static fn (string $value): bool => $value !== 'none') === []) {
                continue;
            }
            $next = [];
            foreach ($style as $group => $value) {
                if ($group === self::SHADOW) {
                    $next[self::GROUP] = self::compact($strokes);
                    $shadow = self::compact($rest);
                    if ($shadow !== null) {
                        $next[self::SHADOW] = $shadow;
                    }
                    continue;
                }
                $next[$group] = $value;
            }
            $settings['nodes'][$id]['style'] = $next;
            $changed = true;
        }

        return $changed ? $settings : null;
    }

    // Pre:  $value is one boxShadow value of a key
    // Post: returns [its leading stroke layers as a canonical stroke value, the layers after them] (either null when
    //       there are none); [null, $value] for a value key ('md', 'none') or a value with no leading stroke layer
    private static function split(string $value): array
    {
        if (preg_match_all(self::LAYER, $value, $layers, PREG_SET_ORDER) === 0 || implode(',', array_column($layers, 0)) !== $value) {
            return [null, $value];
        }
        $sides = [];
        $count = 0;
        foreach ($layers as [, $inset, $x, $y, $blur, $spread, $colour]) {
            if ($inset === '' || $blur !== '0' || $spread !== '0' || str_starts_with($colour, '#') || ($x === '0') === ($y === '0')) {
                break;
            }
            if ($sides !== [] && $colour !== $layers[0][6]) {
                break;
            }
            $side = "{$x}px_{$y}px_0px_0px_{$colour}";
            $candidate = Registry::canonicalCustom('stroke', implode(',', [...$sides, $side]));
            if ($candidate === null) {
                break;
            }
            $sides[] = $side;
            $count++;
        }
        if ($count === 0) {
            return [null, $value];
        }
        $others = array_slice(array_column($layers, 0), $count);

        return [Registry::canonicalCustom('stroke', implode(',', $sides)), $others === [] ? null : implode(',', $others)];
    }

    // Pre:  $values is key => value, 'none' where the group draws nothing
    // Post: returns the group's value without its base 'none': a plain value for base alone, null when nothing but
    //       'none' is left
    private static function compact(array $values): string|array|null
    {
        if (($values['base'] ?? null) === 'none') {
            unset($values['base']);
        }
        if (array_filter($values, static fn (string $value): bool => $value !== 'none') === []) {
            return null;
        }

        return array_keys($values) === ['base'] ? $values['base'] : $values;
    }
}
