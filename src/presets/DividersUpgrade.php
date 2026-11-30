<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The 2.21.0 shape dividers (docs/specs/DIVIDERS.md): the Section gained a divider at each edge, hidden until a preset shows
 * it. A stored Section preset that predates them takes their starting values (NODES, frozen: the manifest's on
 * 2026-11-25), hidden, so it draws as before and either divider draws as a new preset's does once an editor shows it.
 *
 * Only the 2.21.0 migration applies it, once, as 2.18.0's MarqueeControlUpgrade: it acts on a node the settings do not
 * hold, and the canonical form drops a node a preset leaves with no value, so a later settings rewrite or import would
 * give back a look a site cleared.
 *
 * @internal
 */
final class DividersUpgrade
{
    public const COMPONENT = 'section';

    public const VARIANT = 'default';

    private const LOOK = [
        'position' => 'absolute', 'insetX' => '0', 'zIndex' => '-10', 'pointerEvents' => 'none',
        'imageHeight' => ['base' => '10', 'md' => '16'], 'bgColor' => 'white', 'shape' => 'wave',
    ];

    /** node id => the settings a preset stored before 2.21.0 takes */
    public const NODES = [
        'dividerTop' => ['style' => self::LOOK + ['top' => '0', 'scaleY' => 'mirrored', 'visibility' => 'hidden']],
        'dividerBottom' => ['style' => self::LOOK + ['bottom' => '0', 'visibility' => 'hidden']],
    ];

    // Pre:  $settings is a preset settings object of $component's $variant
    // Post: returns the settings with each NODES node they do not hold set to its values, after their other nodes, when
    //       they are the Section's; null when they hold both, or are another component's
    public static function upgradeSettings(string $component, string $variant, array $settings): ?array
    {
        if ($component !== self::COMPONENT || $variant !== self::VARIANT) {
            return null;
        }
        $nodes = is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [];
        $missing = array_diff_key(self::NODES, $nodes);
        if ($missing === []) {
            return null;
        }
        $settings['nodes'] = $nodes + $missing;

        return $settings;
    }
}
