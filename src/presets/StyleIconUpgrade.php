<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The 2.8.0 style icon (docs/specs/P13-STYLE-ICON.md): a button or link style's icon became an element of the style,
 * its «Icon» node, as Figma's auto layout holds a label and an icon. Its drawing stays the option «Icon», whose
 * 'none' left; where it sits is the node's order, which replaced the option «Icon position»; the space between the
 * label and the icon is the button's or link's gap, which replaced its iconGap group. So:
 * - a style with no icon ('none') hides its icon node, and its option takes the new default drawing;
 * - a style with an icon shows it, first in the row when it was on the left; its iconGap becomes its gap, the
 *   old default (0.5em) the gap '2' (0.5rem), unless the root already sets a gap.
 * A style the new manifests wrote never holds the option iconPosition, the drawing 'none' or the group iconGap, so
 * the upgrade is idempotent.
 *
 * @internal
 */
final class StyleIconUpgrade
{
    // The style components whose icon became an element, by their root node.
    public const ROOTS = ['button-style' => 'button', 'link-style' => 'link'];

    // The icon element's node, and the option that names its drawing.
    public const NODE = 'icon';

    // The option and the group the element replaced, and the old option's value for no icon.
    public const POSITION = 'iconPosition';

    public const GAP = 'iconGap';

    public const NONE = 'none';

    // An iconGap value key => the root's gap value key; an exact iconGap (a px length) is the gap's own exact value.
    public const GAPS = ['none' => '0', 'small' => '1', 'medium' => '2', 'large' => '3'];

    // The gap of a style whose icon had no iconGap: the old 0.5em at a 16 px label.
    public const DEFAULT_GAP = '2';

    // Pre:  $settings is a preset settings object of $component
    // Post: returns the settings with the icon as an element (above), or null when $component is no button or
    //       link style or the settings hold none of iconPosition, the drawing 'none' and iconGap
    public static function upgradeSettings(string $component, array $settings): ?array
    {
        $root = self::ROOTS[$component] ?? null;
        if ($root === null) {
            return null;
        }
        $options = is_array($settings['options'] ?? null) ? $settings['options'] : [];
        $style = is_array($settings['nodes'][$root]['style'] ?? null) ? $settings['nodes'][$root]['style'] : [];
        $drawing = $options[self::NODE] ?? self::NONE;
        if (!array_key_exists(self::POSITION, $options) && $drawing !== self::NONE && !array_key_exists(self::GAP, $style)) {
            return null;
        }
        $icon = is_array($settings['nodes'][self::NODE] ?? null) ? $settings['nodes'][self::NODE] : [];
        $iconStyle = is_array($icon['style'] ?? null) ? $icon['style'] : [];
        if ($drawing === self::NONE) {
            unset($options[self::NODE]);
            $iconStyle['visibility'] = 'hidden';
        } else {
            if (($options[self::POSITION] ?? null) === 'left' && !array_key_exists('order', $iconStyle)) {
                $iconStyle['order'] = 'first';
            }
            if (!array_key_exists('gap', $style)) {
                $gap = $style[self::GAP] ?? null;
                $style['gap'] = is_string($gap) ? (self::GAPS[$gap] ?? $gap) : self::DEFAULT_GAP;
            }
        }
        unset($options[self::POSITION], $style[self::GAP]);
        $settings['options'] = $options;
        if ($style !== []) {
            $settings['nodes'][$root]['style'] = $style;
        } elseif (is_array($settings['nodes'][$root] ?? null)) {
            unset($settings['nodes'][$root]['style']);
        }
        if ($iconStyle !== []) {
            $settings['nodes'][self::NODE] = ['style' => $iconStyle] + $icon;
        }

        return $settings;
    }
}
