<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * P15 (docs/specs/P15-EVERY-VALUE.md): the values that drew several properties at once, with their internals fixed, are
 * the values of the groups they drew, so each property is editable on its own: a button's variant (its colours and
 * border) and size (its paddings), the shared borders (the space between children on both axes), and the two named
 * gradients of the background colour. A preset that still holds one
 * takes the values it drew, each where the node holds none at that key, and drops it; the editor offers the variants
 * and sizes as quick picks that write the same values.
 *
 * A value becomes the values that draw it, so a preset draws the same whoever made it: every rewrite and import applies
 * it, as RemovedNodesUpgrade (SettingsUpgrades::apply()).
 *
 * @internal
 */
final class BundlesUpgrade
{
    // The two named gradients, as Tailwind drew them: in oklab, to a side or a corner, each stop at its own place.
    public const GRADIENTS = [
        'gradient-neutral' => 'linear-gradient(to_bottom_right_in_oklab,var(--fl-neutral-600)_0%,var(--fl-neutral-800)_100%)',
        'gradient-overlay' => 'linear-gradient(to_top_in_oklab,color-mix(in_oklab,var(--fl-black)_80%,transparent)_0%,color-mix(in_oklab,var(--fl-black)_20%,transparent)_50%,transparent_100%)',
    ];

    // group => value => the values it drew
    public const BUNDLES = [
        'buttonVariant' => [
            'primary' => ['bgColor' => 'primary-500', 'textColor' => 'white'],
            'secondary' => ['bgColor' => 'transparent', 'textColor' => 'primary-500', 'borderWidth' => 'thin', 'borderColor' => 'primary-500'],
            'ghost' => ['bgColor' => 'transparent', 'textColor' => 'neutral-800', 'borderWidth' => 'thin', 'borderColor' => 'neutral-400'],
            'gradient' => ['bgColor' => 'linear-gradient(to_right_in_oklab,var(--fl-primary-500)_0%,var(--fl-secondary-500)_100%)', 'textColor' => 'white'],
        ],
        // Figma's −1 gap (J4b): the children's 1 px overlap along a row or down a column, the other axis reset.
        'sharedBorders' => [
            'none' => ['spaceX' => '0', 'spaceY' => '0'],
            'row' => ['spaceX' => '-px', 'spaceY' => '0'],
            'column' => ['spaceX' => '0', 'spaceY' => '-px'],
        ],
        'buttonSize' => [
            'sm' => ['paddingX' => 'sm', 'paddingY' => 'xs'],
            'md' => ['paddingX' => 'md', 'paddingY' => 'sm'],
            'lg' => ['paddingX' => 'lg', 'paddingY' => 'md'],
            'nav' => ['paddingX' => 'section', 'paddingY' => 'sm'],
            'library' => ['paddingX' => '5', 'paddingY' => '2.5'],
            'compact' => ['paddingX' => '4', 'paddingY' => '1.5'],
            'cozy' => ['paddingX' => '5', 'paddingY' => '2'],
            'tight' => ['paddingX' => '3.5', 'paddingY' => '2'],
        ],
    ];

    // Pre:  $settings is a preset settings object
    // Post: returns the settings with each node's bundle value as the values it drew (at its own breakpoint and state)
    //       and its group dropped, and each named gradient of bgColor as its exact value; null when they hold none
    public static function upgradeSettings(array $settings): ?array
    {
        if (!is_array($settings['nodes'] ?? null)) {
            return null;
        }
        $changed = false;
        foreach ($settings['nodes'] as $id => $node) {
            if (!is_array($node) || !is_array($node['style'] ?? null)) {
                continue;
            }
            $style = $node['style'];
            foreach (self::BUNDLES as $group => $bundles) {
                if (!array_key_exists($group, $style)) {
                    continue;
                }
                $value = $style[$group];
                unset($node['style'][$group]);
                foreach (is_array($value) ? $value : ['base' => $value] as $key => $chosen) {
                    $drawn = $bundles[$chosen] ?? [];
                    $node = NodeValues::with($node, array_map(static fn (string $v): array => [$key => $v], $drawn), false);
                }
                $changed = true;
            }
            $color = $node['style']['bgColor'] ?? null;
            foreach (is_array($color) ? $color : ['base' => $color] as $key => $value) {
                if (is_string($value) && isset(self::GRADIENTS[$value])) {
                    $node['style']['bgColor'] = is_array($color) ? [...$node['style']['bgColor'], $key => self::GRADIENTS[$value]] : self::GRADIENTS[$value];
                    $changed = true;
                }
            }
            $settings['nodes'][$id] = $node;
        }

        return $changed ? $settings : null;
    }
}
