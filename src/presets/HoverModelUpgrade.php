<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The P7 hover model upgrade of a node style (docs/specs/P7-EDITOR-UX.md). The hover animations that a
 * property change can express (none, smooth, scale, lift, fade) and the element transition the
 * remaining animations carried moved to the property groups and the transition groups:
 * - every REPLACED value is removed from its group (an animation P7 kept stays where it is) and its
 *   additions are merged in;
 * - an addition never overrides a value the node already sets: for transition and transitionDuration the
 *   node's own value is kept, for a scoped map (scale on hover) every key the node sets is kept;
 * - each addition set compiles to the same tokens as the bundle it replaces, so a node that set no
 *   transition of its own renders the same classes.
 * Pure: no Craft, no registry.
 *
 * @internal
 */
final class HoverModelUpgrade
{
    private const TRANSITION = ['transition' => 'all', 'transitionDuration' => '200'];

    // old group => old value key => style additions (group => value key, or style-map key => value key)
    public const REPLACED = [
        'hoverEffect' => [
            'none' => ['transition' => 'none'],
            'smooth' => self::TRANSITION,
            'scale' => ['scale' => ['hover' => '105'], ...self::TRANSITION],
            'lift' => ['translateY' => ['hover' => '-0.5'], 'boxShadow' => ['hover' => 'lg'], ...self::TRANSITION],
            'fade' => ['opacity' => ['hover' => '80'], ...self::TRANSITION],
            'fill-slide' => ['hoverEffect' => 'fill-slide', ...self::TRANSITION],
            'icon-slide' => ['hoverEffect' => 'icon-slide', ...self::TRANSITION],
        ],
        'imageHoverEffect' => [
            'none' => ['transition' => 'none'],
            'smooth' => self::TRANSITION,
            'scale' => ['scale' => ['hover' => '105'], ...self::TRANSITION],
            'lift' => ['translateY' => ['hover' => '-0.5'], 'boxShadow' => ['hover' => 'lg'], ...self::TRANSITION],
            'fade' => ['opacity' => ['hover' => '80'], ...self::TRANSITION],
        ],
        'linkHoverEffect' => [
            'none' => ['transition' => 'none'],
            'smooth' => self::TRANSITION,
            'fade' => ['opacity' => ['hover' => '80'], ...self::TRANSITION],
            'icon-slide' => ['linkHoverEffect' => 'icon-slide', ...self::TRANSITION],
        ],
    ];

    // Groups whose own value always wins over an addition.
    private const KEEP_OWN = ['transition', 'transitionDuration'];

    // Pre:  $style is a node style map (group => value key, or style-map key => value key)
    // Post: returns $style upgraded as the class comment describes: REPLACED entries removed unless their
    //       additions set the same group again, additions merged (new groups at the end, in REPLACED order),
    //       every other group unchanged and in place; upgrading the result again returns it unchanged;
    //       returns $style itself when it holds no REPLACED value
    public static function upgradeStyle(array $style): array
    {
        $additions = [];
        foreach (self::REPLACED as $group => $values) {
            $value = self::baseValue($style[$group] ?? null);
            if ($value === null || !array_key_exists($value, $values)) {
                continue;
            }
            if (!array_key_exists($group, $values[$value])) {
                unset($style[$group]);
            }
            $additions[] = $values[$value];
        }
        if ($additions === []) {
            return $style;
        }

        $own = $style;
        foreach ($additions as $set) {
            foreach ($set as $group => $value) {
                $style[$group] = self::merge($style[$group] ?? null, $value, in_array($group, self::KEEP_OWN, true) && array_key_exists($group, $own));
            }
        }

        return $style;
    }

    // Pre:  $settings is a preset settings object
    // Post: returns the settings with every node style that holds a REPLACED value upgraded by upgradeStyle(),
    //       the other nodes and sections unchanged; null when no node needs it
    public static function upgradeSettings(array $settings): ?array
    {
        $changed = false;
        foreach (is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [] as $id => $node) {
            $style = is_array($node) && is_array($node['style'] ?? null) ? $node['style'] : [];
            if (!self::needsUpgrade($style)) {
                continue;
            }
            $settings['nodes'][$id]['style'] = self::upgradeStyle($style);
            $changed = true;
        }

        return $changed ? $settings : null;
    }

    // Pre:  $style is a node style map
    // Post: returns true when upgradeStyle() would change it
    public static function needsUpgrade(array $style): bool
    {
        foreach (self::REPLACED as $group => $values) {
            $value = self::baseValue($style[$group] ?? null);
            if ($value !== null && array_key_exists($value, $values)) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $stored is a style group value or null
    // Post: returns its base value key (a scalar, or the 'base' key of a map), or null
    private static function baseValue(mixed $stored): ?string
    {
        if (is_string($stored) && $stored !== '') {
            return $stored;
        }
        if (is_array($stored) && is_string($stored['base'] ?? null) && $stored['base'] !== '') {
            return $stored['base'];
        }

        return null;
    }

    // Pre:  $current is the group's value so far (null when unset); $addition is a value key or a
    //       style-map key => value key map; $keep is true when the node's own value must win
    // Post: returns the merged value: $current when $keep and it is set; the addition when $current is
    //       unset; for a map addition, $current (as a map) with the addition's keys it does not set yet
    private static function merge(mixed $current, string|array $addition, bool $keep): string|array
    {
        if ($current === null || $current === '' || $current === []) {
            return $addition;
        }
        if ($keep) {
            return $current;
        }
        $currentMap = is_array($current) ? $current : ['base' => $current];
        $additionMap = is_array($addition) ? $addition : ['base' => $addition];
        $merged = $currentMap + $additionMap;

        return array_keys($merged) === ['base'] ? $merged['base'] : $merged;
    }
}
