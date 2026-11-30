<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * 2.25.0: a scrolling strip's speed and way are its preset's values. Until then Effects › Animation chose one of seven
 * marquees whose speed, way, easing and repeats resources/css/animations.css fixed; two of them per keyframes, they
 * differed only in duration and direction. They are now two loops, `marquee-x` and `marquee-y`, with the strip's Loop
 * duration and Direction. A preset that still holds a retired value takes the loop with the duration and direction it
 * drew with, frozen here as the stylesheet drew them until 2.25.0, at each breakpoint it holds one; a duration or a
 * direction the node sets itself at that breakpoint stays, as it already won over the stylesheet.
 *
 * It acts only on a preset that holds a retired value, so every rewrite and import applies it (SettingsUpgrades), after
 * FreeTokensUpgrade, which still writes them from free classes.
 *
 * @internal
 */
final class MarqueeLoopUpgrade
{
    // retired animation value => [the loop, its duration, its direction (null: normal)]
    public const RETIRED = [
        'logos' => ['marquee-x', '25s', null],
        'logos-right' => ['marquee-x', '25s', 'reverse'],
        'testimonials' => ['marquee-x', '30s', null],
        'testimonials-reverse' => ['marquee-x', '30s', 'reverse'],
        'scroll-up-1' => ['marquee-y', '24s', null],
        'scroll-up-2' => ['marquee-y', '32s', null],
        'scroll-up-3' => ['marquee-y', '28s', null],
    ];

    // Pre:  $settings is a preset settings object
    // Post: returns the settings with each node's retired animation values as their loop, duration and direction (RETIRED),
    //       at the breakpoints that hold them; null when no node holds one
    public static function upgradeSettings(array $settings): ?array
    {
        $nodes = is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [];
        $changed = false;
        foreach ($nodes as $id => $node) {
            $animation = is_array($node) && is_array($node['style'] ?? null) ? ($node['style']['animation'] ?? null) : null;
            $loops = $durations = $directions = [];
            foreach (is_array($animation) ? $animation : ($animation === null ? [] : ['base' => $animation]) as $key => $value) {
                $retired = is_string($value) ? (self::RETIRED[$value] ?? null) : null;
                if ($retired === null) {
                    continue;
                }
                [$loops[$key], $durations[$key], $direction] = $retired;
                if ($direction !== null) {
                    $directions[$key] = $direction;
                }
            }
            if ($loops === []) {
                continue;
            }
            $node = NodeValues::with($node, ['animation' => $loops], true);
            $nodes[$id] = NodeValues::with($node, ['animationDuration' => $durations] + ($directions === [] ? [] : ['animationDirection' => $directions]), false);
            $changed = true;
        }
        if (!$changed) {
            return null;
        }
        $settings['nodes'] = $nodes;

        return $settings;
    }
}
