<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * P15 (docs/specs/P15-EVERY-VALUE.md): the toggles and options that only chose a look the template or the runtime drew
 * are gone, the look being the preset's values. A preset that still holds one takes the values it chose, frozen here as
 * they rendered on 2026-11-24:
 * - the nav's Sticky nav, Hide on scroll down and Background on scroll: its root's position, its transition and its
 *   Hidden on scroll and Scrolled looks (where the template's sticky z-50 and transition won over the preset's);
 * - its Open animation's Fade + Slide: the dropdown panel's Closed move;
 * - the Section's Vertical spacing (2.22.0), which drew nothing: the CP listing grouped presets by it, and now groups
 *   them by the Space above their root draws, so it is dropped with no value to write.
 *
 * It acts only on a preset that holds a retired choice, which it then drops, so every rewrite and import applies it, as
 * RemovedNodesUpgrade: a validated preset holds none.
 *
 * @internal
 */
final class RetiredChoicesUpgrade
{
    // component => the toggles and options that became values
    public const RETIRED = [
        'nav' => ['toggles' => ['sticky', 'hideOnScroll', 'bgOnScroll'], 'options' => ['dropdownAnimation']],
        'section' => ['toggles' => [], 'options' => ['spacing']],
    ];

    // Pre:  $settings is a preset settings object of $component
    // Post: returns the settings with each retired choice of $component as the values it chose, and dropped; null when
    //       they hold none
    public static function upgradeSettings(string $component, array $settings): ?array
    {
        $retired = self::RETIRED[$component] ?? null;
        $toggles = is_array($settings['toggles'] ?? null) ? $settings['toggles'] : [];
        $options = is_array($settings['options'] ?? null) ? $settings['options'] : [];
        if ($retired === null || (array_intersect_key($toggles, array_flip($retired['toggles'])) === [] && array_intersect_key($options, array_flip($retired['options'])) === [])) {
            return null;
        }
        if ($component === 'nav') {
            $settings['nodes'] = self::navValues(is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [], $toggles, $options);
        }
        $settings['toggles'] = array_diff_key($toggles, array_flip($retired['toggles']));
        $settings['options'] = array_diff_key($options, array_flip($retired['options']));

        return $settings;
    }

    // Pre:  $nodes, $toggles and $options are a nav preset's
    // Post: returns $nodes with the values its retired choices chose
    private static function navValues(array $nodes, array $toggles, array $options): array
    {
        $hides = ($toggles['hideOnScroll'] ?? false) === true;
        $paints = ($toggles['bgOnScroll'] ?? false) === true;
        $pinned = $hides || $paints || ($toggles['sticky'] ?? false) === true;
        $root = $pinned ? ['position' => 'sticky', 'top' => '0', 'zIndex' => '50'] : ['position' => 'relative'];
        if ($hides || $paints) {
            $root += ['transition' => 'transform', 'transitionDuration' => '300'];
        }
        $nodes['nav'] = NodeValues::with($nodes['nav'] ?? [], $root, true);
        if ($hides) {
            $nodes['nav'] = NodeValues::with($nodes['nav'], ['translateY' => ['scrollHidden' => '-full']], false);
        }
        if ($paints) {
            $nodes['nav'] = NodeValues::with($nodes['nav'], ['bgColor' => ['scrolled' => 'white/90'], 'backdropBlur' => ['scrolled' => 'sm'], 'boxShadow' => ['scrolled' => 'sm']], false);
        }
        if (($options['dropdownAnimation'] ?? null) === 'fade-slide') {
            $nodes['dropdownPanel'] = NodeValues::with($nodes['dropdownPanel'] ?? [], ['translateY' => ['closed' => '-1']], false);
        }

        return $nodes;
    }
}
