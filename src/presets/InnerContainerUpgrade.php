<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The 2.11.0 container (docs/specs/LAYOUT.md, the inner rule). Until 2.11.0 the nav and the footer had no element inside
 * their root, so the root carried the Brand's gutter, the content width and the content's layout together with the
 * background, and a background stopped at the content width on a wider screen. Both now hold their content in a
 * Container: the root spans the screen and paints, the Container lays the content out. The groups that lay the content
 * out move from the root to the Container whole, every breakpoint and state with them, so each preset draws as before
 * up to the content width:
 * - every padding, so the Container's box is the root's former one, its height included;
 * - the display, the flex and grid groups and spaceY, which place its children;
 * - the content width and its centring, and the heights.
 * Everything else stays on the root: its paint (background, border, shadow, colour, text), its effects, its place among
 * its own siblings, its margins and its free tokens.
 *
 * A payload from 2.11.0 on has a Container node whenever it gives the Container a value, and the shipped presets always
 * do, so a preset that already has one is left as it is.
 *
 * @internal
 */
final class InnerContainerUpgrade
{
    public const NODE = 'container';

    /** Each component that has the Container, and its root node. */
    public const ROOTS = ['nav' => 'nav', 'footer' => 'footer'];

    /** The groups that lay the content out, which move to the Container. */
    public const GROUPS = [
        'paddingAll', 'paddingY', 'paddingX', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'spaceY',
        'containerDisplay', 'flexDirection', 'justifyContent', 'alignItems', 'gap', 'gapX', 'gapY', 'sharedBorders', 'flexWrap', 'gridCols',
        'maxWidth', 'centerX', 'imageHeight', 'minHeight', 'maxHeight',
    ];

    // Pre:  $settings is a preset settings object of $component
    // Post: returns the settings with the root's GROUPS moved, in their order, to a Container node placed right after
    //       the root, and the root left with its other groups (a root left with nothing is removed); null when
    //       $component has no Container, the settings already have a Container node, or the root sets none of GROUPS
    public static function upgradeSettings(string $component, array $settings): ?array
    {
        $root = self::ROOTS[$component] ?? null;
        $nodes = $settings['nodes'] ?? null;
        if ($root === null || !is_array($nodes) || array_key_exists(self::NODE, $nodes)) {
            return null;
        }
        $style = is_array($nodes[$root] ?? null) && is_array($nodes[$root]['style'] ?? null) ? $nodes[$root]['style'] : [];
        $moved = array_intersect_key($style, array_flip(self::GROUPS));
        if ($moved === []) {
            return null;
        }

        $next = [];
        foreach ($nodes as $id => $node) {
            if ($id !== $root) {
                $next[$id] = $node;
                continue;
            }
            $node['style'] = array_diff_key($style, $moved);
            if ($node['style'] === []) {
                unset($node['style']);
            }
            if ($node !== []) {
                $next[$id] = $node;
            }
            $next[self::NODE] = ['style' => $moved];
        }
        $settings['nodes'] = $next;

        return $settings;
    }
}
