<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The 2.18.0 marquee control (resources/runtime/HOOKS.md §14, WCAG 2.2.2): Brands › Scroll and the Testimonials scroll
 * and vertical variants gained a pause control, the marqueeControl fragment's 'marquee.pause', which a preset styles. A
 * stored preset of those variants that predates it takes the control's starting look (VALUES, frozen: the fragment's
 * initial look on 2026-11-24), so its button draws as a new preset's does.
 *
 * Only the 2.18.0 migration applies it, once, as 2.14.0's AddedNodesUpgrade: it acts on a node the settings do not
 * hold, and the canonical form drops a node a preset leaves with no value, so a later settings rewrite or import would
 * give back a look a site cleared.
 *
 * @internal
 */
final class MarqueeControlUpgrade
{
    /** component => the variants that gained the control */
    public const ADDED = ['brands' => ['scroll'], 'testimonials' => ['scroll', 'vertical']];

    public const NODE = 'marquee.pause';

    public const VALUES = ['style' => [
        'bgColor' => ['base' => 'ink-surface', 'hover' => 'ink-surface-accent'],
        'textColor' => 'ink-strong',
        'imageWidth' => '32px',
        'imageHeight' => '32px',
        'borderRadius' => 'full',
        'borderWidth' => 'thin',
        'borderColor' => 'ink-muted',
        'transition' => 'colors',
        'transitionDuration' => '200',
    ]];

    // Pre:  $settings is a preset settings object of $component's $variant
    // Post: returns the settings with NODE set to VALUES when the variant is one of ADDED's and its settings hold no
    //       NODE; null otherwise
    public static function upgradeSettings(string $component, string $variant, array $settings): ?array
    {
        $nodes = is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [];
        if (!in_array($variant, self::ADDED[$component] ?? [], true) || array_key_exists(self::NODE, $nodes)) {
            return null;
        }
        $nodes[self::NODE] = self::VALUES;
        $settings['nodes'] = $nodes;

        return $settings;
    }
}
