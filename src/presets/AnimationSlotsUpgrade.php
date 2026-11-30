<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The 2.24.0 animation slots (docs/specs/ANIMATIONS.md): the image slots of Hero, Content, CTA, Features, Tabs and
 * Timeline gained a capsule for a block's animation, '<slot>.animation', and its pause control, '<slot>.animation.pause'
 * with its icons. A stored preset of those variants that predates them takes their starting values (NODES, frozen: the
 * image and marqueeControl fragments' on 2026-11-26), and its slot's box a place for the control (position relative)
 * where it sets none, so it draws as before and an animation draws in it as in a new preset.
 *
 * Only the 2.24.0 migration applies it, once, as 2.21.0's DividersUpgrade: it acts on a node the settings do not hold,
 * and the canonical form drops a node a preset leaves with no value, so a later settings rewrite or import would give
 * back a look a site cleared.
 *
 * @internal
 */
final class AnimationSlotsUpgrade
{
    /** component => variant => its slots that take an animation */
    public const SLOTS = [
        'hero' => ['default' => ['image']],
        'content' => ['standard' => ['image']],
        'cta' => ['default' => ['image']],
        'feature' => ['grid' => ['image'], 'split' => ['image']],
        'tabs' => ['default' => ['media']],
        'timeline' => ['default' => ['media']],
    ];

    private const ICON = ['position' => 'absolute', 'top' => '1/4', 'left' => '1/4', 'size' => '1/2', 'svgFill' => 'current'];

    /** node id under the slot => the settings a preset stored before 2.24.0 takes */
    public const NODES = [
        'animation' => ['style' => ['containerDisplay' => 'flex', 'flexDirection' => 'column', 'justifyContent' => 'center', 'size' => 'full', 'borderRadius' => 'inherit']],
        'animation.pause' => ['style' => [
            'position' => 'absolute', 'zIndex' => '10', 'cursor' => 'pointer',
            'bgColor' => ['base' => 'ink-surface', 'hover' => 'ink-surface-accent'], 'textColor' => 'ink-strong',
            'imageWidth' => '32px', 'imageHeight' => '32px', 'borderRadius' => 'full', 'borderWidth' => 'thin', 'borderColor' => 'ink-muted',
            'boxShadow' => ['focus' => '0px_0px_0px_3px_#1199ff'], 'outlineStyle' => ['focus' => 'none'],
            'transition' => 'colors', 'transitionDuration' => '200', 'bottom' => '3', 'right' => '3',
        ]],
        'animation.pauseIcon' => ['style' => self::ICON + ['containerDisplay' => ['inPaused' => 'none']]],
        'animation.playIcon' => ['style' => self::ICON + ['containerDisplay' => ['base' => 'none', 'inPaused' => 'block']]],
    ];

    // Pre:  $settings is a preset settings object of $component's $variant
    // Post: returns the settings with each slot's NODES node they do not hold set to its values, after their other
    //       nodes, and the slot's box placed (position relative) where it sets no position, when the variant is one of
    //       SLOTS'; null when they hold them all, or the variant has no slot
    public static function upgradeSettings(string $component, string $variant, array $settings): ?array
    {
        $nodes = is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [];
        $before = $nodes;
        foreach (self::SLOTS[$component][$variant] ?? [] as $slot) {
            $missing = [];
            foreach (self::NODES as $suffix => $values) {
                if (!array_key_exists("{$slot}.{$suffix}", $nodes)) {
                    $missing["{$slot}.{$suffix}"] = $values;
                }
            }
            if ($missing === []) {
                continue;
            }
            $box = is_array($nodes[$slot] ?? null) ? $nodes[$slot] : [];
            if (!isset($box['style']['position'])) {
                $box['style'] = ['position' => 'relative'] + (is_array($box['style'] ?? null) ? $box['style'] : []);
                $nodes[$slot] = $box;
            }
            $nodes += $missing;
        }
        if ($nodes === $before) {
            return null;
        }
        $settings['nodes'] = $nodes;

        return $settings;
    }
}
