<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The 2.5.0 border sides (docs/figma/J8-STYLES.md S4): the border width became a box-model domain, borderWidth
 * and one group per axis and side, and the borderSide group, which drew a 1 px border on one side or axis,
 * left the registry. A node's borderSide value becomes the thin width of that side's or axis's group, at the
 * same breakpoints, which compiles to the same classes (border-t, md:border-b), so the HTML is unchanged.
 *
 * @internal
 */
final class BorderSidesUpgrade
{
    public const GROUP = 'borderSide';

    // A borderSide value => the width group that draws that side or axis.
    public const GROUPS = [
        'top' => 'borderWidthTop',
        'right' => 'borderWidthRight',
        'bottom' => 'borderWidthBottom',
        'left' => 'borderWidthLeft',
        'x' => 'borderWidthX',
        'y' => 'borderWidthY',
    ];

    // Pre:  $settings is a preset settings object
    // Post: returns the settings with every node's borderSide replaced, in its place among the node's groups,
    //       by the thin width of each side's group at the breakpoints it held (a value only at base as a
    //       plain value), a group the node already sets keeping its own value; null when no node has
    //       borderSide
    public static function upgradeSettings(array $settings): ?array
    {
        if (!is_array($settings['nodes'] ?? null)) {
            return null;
        }
        $changed = false;
        foreach ($settings['nodes'] as $id => $node) {
            $style = is_array($node) ? ($node['style'] ?? null) : null;
            if (!is_array($style) || !array_key_exists(self::GROUP, $style)) {
                continue;
            }
            $widths = [];
            foreach (is_array($style[self::GROUP]) ? $style[self::GROUP] : ['base' => $style[self::GROUP]] as $key => $side) {
                $group = self::GROUPS[$side] ?? null;
                if ($group !== null && !array_key_exists($group, $style)) {
                    $widths[$group][(string) $key] = 'thin';
                }
            }
            $next = [];
            foreach ($style as $group => $value) {
                if ($group !== self::GROUP) {
                    $next[$group] = $value;
                    continue;
                }
                foreach ($widths as $width => $keys) {
                    $next[$width] = array_keys($keys) === ['base'] ? 'thin' : $keys;
                }
            }
            $settings['nodes'][$id]['style'] = $next;
            $changed = true;
        }

        return $changed ? $settings : null;
    }
}
