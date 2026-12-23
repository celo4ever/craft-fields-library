<?php

namespace celo4ever\fieldslibrary\figma\build;

/**
 * Which build each node of an import came in (docs/figma/CONTRACTS.md §6, figma.lock.json's version and since). A node
 * is a Figma node of the structure or a part Translate and Build add under one (a drawing, a background video and its
 * pause control), which the lock keeps as parts: a preset styles both. The lock's version climbs by one with every build
 * that adds a node, and since names the version of each node added after the first build. The manifest's settingsVersion is the lock's version, and a stored preset's settingsVersion is the
 * one its last save stamped, so a node whose version is above it came after the preset was saved
 * (presets\ImportNewParts). The version is kept rather than derived from since: a build that takes the newest nodes
 * out must not lower it, or a preset saved before would read a later node as one it has seen.
 *
 * @internal
 */
final class NodeHistory
{
    // Pre:  $structure is a structure document and $styles its styles document
    // Post: returns the package's parts: the ids of the nodes $styles' presets style that are no node of $structure,
    //       sorted
    public static function parts(array $structure, array $styles): array
    {
        $ids = array_keys($styles['nodes'] ?? []);
        foreach ($styles['presets'] ?? [] as $preset) {
            $ids = [...$ids, ...array_keys($preset['nodes'] ?? [])];
        }
        $parts = array_values(array_diff(array_unique(array_map('strval', $ids)), array_map('strval', array_column($structure['nodes'], 'id'))));
        sort($parts, SORT_STRING);

        return $parts;
    }

    // Pre:  $before is the previous build's lock (its nodes, and its parts, version and since when it has them), or
    //       null when the package has none; $ids are this build's node ids and parts
    // Post: returns ['version' => int, 'since' => node id => version, sorted by id]: version 1 and no since for a first
    //       build; a lock without a version counts as version 1; when $ids hold a node the lock's nodes and parts lack,
    //       each such node comes in at the lock's version + 1, which is the new version; since keeps only $ids' nodes,
    //       so a node taken out and brought back comes in again
    public static function next(?array $before, array $ids): array
    {
        if ($before === null) {
            return ['version' => 1, 'since' => []];
        }
        $ids = array_map('strval', $ids);
        $version = is_int($before['version'] ?? null) ? $before['version'] : 1;
        $since = [];
        foreach (is_array($before['since'] ?? null) ? $before['since'] : [] as $id => $at) {
            if (in_array((string) $id, $ids, true) && is_int($at)) {
                $since[(string) $id] = $at;
            }
        }
        $known = array_map('strval', [...array_keys(is_array($before['nodes'] ?? null) ? $before['nodes'] : []), ...(is_array($before['parts'] ?? null) ? $before['parts'] : [])]);
        $added = array_diff($ids, $known);
        if ($added !== []) {
            $version++;
            foreach ($added as $id) {
                $since[$id] = $version;
            }
        }
        ksort($since, SORT_STRING);

        return ['version' => $version, 'since' => $since];
    }

    // Pre:  $history is next()'s
    // Post: returns what the lock keeps of it: {version, since} once a build added a node, else nothing, so a package
    //       whose nodes never changed keeps the lock it had
    public static function lock(array $history): array
    {
        if ($history['version'] <= 1) {
            return [];
        }

        return ['version' => $history['version']] + ($history['since'] === [] ? [] : ['since' => $history['since']]);
    }
}
