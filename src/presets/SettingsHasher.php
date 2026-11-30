<?php

namespace celo4ever\fieldslibrary\presets;

use celo4ever\fieldslibrary\controls\Registry;

/**
 * Content hash of preset settings, used for shippedHash and the "modified since install" test
 * (docs/specs/P2-CONTRACTS.md §3). The hash is sha1 over the P1 canonical JSON (keys sorted recursively,
 * unescaped slashes and unicode, no whitespace) of the settings after pruning null, '' and empty maps.
 * Pruning and key sorting make the hash survive a Project Config round trip, which ksorts every map and
 * drops empty arrays, so settings read back from YAML hash the same as the settings that were written.
 *
 * @internal
 */
final class SettingsHasher
{
    // Pre:  $settings is a settings object (maps and scalars only, no lists)
    // Post: returns the 40-char lowercase hex sha1 of the canonical JSON of prune($settings)
    public static function hash(array $settings): string
    {
        return sha1(Registry::canonicalJson(self::prune($settings)));
    }

    // Pre:  $map is a map of scalars and nested maps
    // Post: returns $map without entries whose value is null or '' and without nested maps that are empty
    //       after pruning, recursively; false, 0 and '0' are kept
    public static function prune(array $map): array
    {
        $pruned = [];
        foreach ($map as $key => $value) {
            if (is_array($value)) {
                $value = self::prune($value);
                if ($value === []) {
                    continue;
                }
            } elseif ($value === null || $value === '') {
                continue;
            }
            $pruned[$key] = $value;
        }

        return $pruned;
    }
}
