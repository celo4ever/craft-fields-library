<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The 2.14.0 node removals: a stored or exported preset loses the settings of the nodes its variant no longer has,
 * so it validates again. The owner took the Entries pagination out (2026-11-16): its nav 'pages' and the buttons
 * 'previous' and 'next' left every Entries variant. The footer's form left its variant without form ('default'), for
 * the variant with form: 'form' and its parts ('form.*'). The table is frozen: a later removal adds its own rows.
 *
 * @internal
 */
final class RemovedNodesUpgrade
{
    // component => variant ('*': every variant) => the node ids removed from it ('<id>.*': the parts of fragment <id>)
    public const REMOVED = [
        'entries' => ['*' => ['pages', 'previous', 'next']],
        'footer' => ['default' => ['form', 'form.*']],
    ];

    // Pre:  $settings is a preset settings object of $component's $variant
    // Post: returns the settings without the nodes REMOVED names for that variant (other nodes and keys kept in
    //       place) when its nodes hold one; null otherwise
    public static function upgradeSettings(string $component, string $variant, array $settings): ?array
    {
        $removed = self::REMOVED[$component][$variant] ?? self::REMOVED[$component]['*'] ?? [];
        if (!is_array($settings['nodes'] ?? null)) {
            return null;
        }
        $kept = array_filter($settings['nodes'], static fn (string|int $id): bool => !self::matches((string) $id, $removed), ARRAY_FILTER_USE_KEY);
        if (count($kept) === count($settings['nodes'])) {
            return null;
        }
        $settings['nodes'] = $kept;

        return $settings;
    }

    // Pre:  $removed are REMOVED ids
    // Post: returns whether node $id is one of them, or a part of a fragment one names with '<id>.*'
    private static function matches(string $id, array $removed): bool
    {
        foreach ($removed as $spec) {
            if ($id === $spec || (str_ends_with($spec, '.*') && str_starts_with($id, substr($spec, 0, -1)))) {
                return true;
            }
        }

        return false;
    }
}
