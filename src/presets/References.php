<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * Every preset reference one preset's settings hold (docs/specs/P2-CONTRACTS.md §7.2, P10): a node's style
 * preset (nodes.<id>.ref), the presets it takes while its container is hovered (nodes.<id>.stateRefs.<key>)
 * and the manifest refs (refs.<name>). The one scan of them: RefChecker warns on each, services\Usage lists
 * the presets that name a uid.
 *
 * @internal
 */
final class References
{
    // A node's style preset or a stateRefs preset.
    public const VIA_REF = 'ref';

    // A manifest ref (refs.<name>).
    public const VIA_REFS = 'refs';

    // Pre:  $settings are preset settings (canonical or stored)
    // Post: returns one {path, via, node, ref, uid} per reference that names a uid (a non-empty string), in
    //       settings order: per node its ref, then its stateRefs in key order, then the refs in order. A node's
    //       reference has via 'ref' and node its id (ref null); a manifest ref has via 'refs' and ref its name
    //       (node null)
    public static function in(array $settings): array
    {
        $found = [];
        foreach (is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [] as $id => $node) {
            if (!is_array($node)) {
                continue;
            }
            $id = (string) $id;
            $refs = ["nodes.{$id}.ref" => $node['ref'] ?? null];
            foreach (is_array($node['stateRefs'] ?? null) ? $node['stateRefs'] : [] as $key => $uid) {
                $refs["nodes.{$id}.stateRefs.{$key}"] = $uid;
            }
            foreach ($refs as $path => $uid) {
                if (is_string($uid) && $uid !== '') {
                    $found[] = ['path' => $path, 'via' => self::VIA_REF, 'node' => $id, 'ref' => null, 'uid' => $uid];
                }
            }
        }
        foreach (is_array($settings['refs'] ?? null) ? $settings['refs'] : [] as $name => $uid) {
            if (is_string($uid) && $uid !== '') {
                $found[] = ['path' => "refs.{$name}", 'via' => self::VIA_REFS, 'node' => null, 'ref' => (string) $name, 'uid' => $uid];
            }
        }

        return $found;
    }
}
