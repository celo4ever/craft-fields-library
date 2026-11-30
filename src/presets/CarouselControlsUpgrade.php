<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The 2.12.0 carousel controls (docs/specs/CAROUSEL.md). Until 2.12.0 a carousel's rotation control, arrows and dots drew
 * the look their template gave them, and its toggles «Page dots» and «Prev/Next buttons» showed or hid them. They are
 * now the elements of the carouselControls fragment, which a preset styles and shows or hides as any other (P8):
 * - each control's node takes the values that draw the look its template drew (VALUES, frozen);
 * - a toggle that was off becomes the visibility 'hidden' (every breakpoint) of its node, which renders the same HTML,
 *   since the template leaves out a node hidden on every breakpoint as it left out a control whose toggle was off;
 * - the two toggles are dropped.
 *
 * A payload from 2.12.0 on has neither toggle, so a preset with no toggle to turn is left as it is.
 *
 * From 2.19.0 (P15) each arrow is a node of its own, at its own side: the arrows' shared node of 2.12.0 to 2.18.0,
 * 'controls.arrow', gives its settings to 'controls.prev' and 'controls.next', where they hold none, and is dropped,
 * whatever the payload's schema, so every rewrite and import applies it, as RemovedNodesUpgrade.
 *
 * @internal
 */
final class CarouselControlsUpgrade
{
    /** The components with carousel controls. */
    public const COMPONENTS = ['carousel', 'hero-carousel'];

    /** Each toggle that showed a control, and the control's node. */
    public const TOGGLES = ['dots' => 'controls.dots', 'arrows' => self::ARROW];

    /** The arrows' shared node until 2.19.0, and the node of each arrow since. */
    public const ARROW = 'controls.arrow';
    public const ARROWS = ['controls.prev', 'controls.next'];

    /** The values that draw the look the template drew before 2.12.0, per control node. */
    public const VALUES = [
        'controls.rotation' => ['style' => ['bgColor' => ['base' => 'white/75', 'hover' => 'white'], 'textColor' => 'neutral-900', 'imageWidth' => '44px', 'imageHeight' => '44px', 'borderRadius' => 'full']],
        'controls.arrow' => ['style' => ['bgColor' => ['base' => 'white/75', 'hover' => 'white'], 'textColor' => 'neutral-900', 'imageWidth' => '44px', 'imageHeight' => '44px', 'borderRadius' => 'full']],
        'controls.dots' => ['style' => ['gap' => '0.5']],
        'controls.dot' => ['style' => ['bgColor' => 'neutral-900', 'opacity' => ['base' => '25', 'currentSlide' => '100'], 'imageWidth' => '10px', 'imageHeight' => '10px', 'borderRadius' => 'full']],
    ];

    // Pre:  $settings is a preset settings object of $component
    // Post: returns the settings with each control node missing from them given its VALUES, the node of each toggle
    //       that was false hidden on every breakpoint, and the toggles dots and arrows dropped, then the arrows' shared
    //       node given to each arrow and dropped; null when $component has no carousel controls or the settings hold
    //       neither toggle nor the shared node
    public static function upgradeSettings(string $component, array $settings): ?array
    {
        $toggles = is_array($settings['toggles'] ?? null) ? $settings['toggles'] : [];
        $nodes = is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [];
        $turns = array_intersect_key($toggles, self::TOGGLES) !== [];
        if (!in_array($component, self::COMPONENTS, true) || (!$turns && !array_key_exists(self::ARROW, $nodes))) {
            return null;
        }
        if ($turns) {
            foreach (self::VALUES as $id => $values) {
                $nodes[$id] ??= $values;
            }
            foreach (self::TOGGLES as $toggle => $id) {
                if (($toggles[$toggle] ?? true) === false) {
                    $nodes[$id]['style']['visibility'] = 'hidden';
                }
                unset($toggles[$toggle]);
            }
        }
        foreach (self::ARROWS as $id) {
            $nodes[$id] ??= $nodes[self::ARROW];
        }
        unset($nodes[self::ARROW]);
        $settings['nodes'] = $nodes;
        $settings['toggles'] = $toggles;

        return $settings;
    }
}
