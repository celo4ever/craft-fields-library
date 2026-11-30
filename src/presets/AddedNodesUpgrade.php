<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The 2.14.0 added nodes: a stored preset that predates a node its variant gained hides it, as a new preset starts
 * (the manifest marks it hidden), so it draws as before. The footer without form gained an image panel and a contact
 * (2026-11-16), which its presets show on purpose. Only the 2.14.0 migration applies it, once: it acts on a node the
 * settings do not hold, and the canonical form drops a node a preset shows with no other value, so a later settings
 * rewrite or import would hide what a site chose to show. The table is frozen: a later addition adds its own rows.
 *
 * @internal
 */
final class AddedNodesUpgrade
{
    // component => variant => the node ids added to it
    public const ADDED = [
        'footer' => ['default' => ['imagePanel', 'contact']],
    ];

    // Pre:  $settings is a preset settings object of $component's $variant
    // Post: returns the settings with each ADDED node it does not set hidden at every breakpoint, after its other nodes;
    //       null when it sets them all, or ADDED names none for that variant
    public static function upgradeSettings(string $component, string $variant, array $settings): ?array
    {
        $nodes = is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [];
        $missing = array_diff(self::ADDED[$component][$variant] ?? [], array_keys($nodes));
        if ($missing === []) {
            return null;
        }
        foreach ($missing as $id) {
            $nodes[$id] = ['style' => ['visibility' => 'hidden']];
        }
        $settings['nodes'] = $nodes;

        return $settings;
    }
}
