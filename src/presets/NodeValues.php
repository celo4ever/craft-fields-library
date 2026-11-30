<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * Writes style values into a node's settings for the settings upgrades that give a preset the looks it used to get
 * elsewhere (TemplateLooksUpgrade, RetiredChoicesUpgrade).
 *
 * @internal
 */
final class NodeValues
{
    // Pre:  $node is a node's settings; $values maps a group to a base value or to a value per breakpoint and state key
    // Post: returns $node with each value set at its key, where the node holds none there unless $override; a group
    //       left with only its base value holds it bare
    public static function with(array $node, array $values, bool $override): array
    {
        $style = is_array($node['style'] ?? null) ? $node['style'] : [];
        foreach ($values as $group => $value) {
            $current = $style[$group] ?? null;
            $byKey = is_array($current) ? $current : ($current === null ? [] : ['base' => $current]);
            foreach (is_array($value) ? $value : ['base' => $value] as $key => $set) {
                if ($override || !array_key_exists($key, $byKey)) {
                    $byKey[$key] = $set;
                }
            }
            $style[$group] = array_keys($byKey) === ['base'] ? $byKey['base'] : $byKey;
        }
        $node['style'] = $style;

        return $node;
    }
}
