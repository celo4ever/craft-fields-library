<?php

namespace celo4ever\fieldslibrary\render\editor;

use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\presets\ApiEnvelope;

// The static export of every shipped manifest, schemas/manifests.json (P4-CONTRACTS §2, MAN4): the
// fixture the editor's Vitest and Playwright suites read, kept current like schemas/controls.json. Each
// manifest has the shape GET api/components/<c> (and the editor bootstrap) returns. The library is the
// plugin's own src/components over the registry built with the default token sets, so the file depends on
// the plugin alone and the same sources always give the same bytes.
/** @internal */
final class ManifestExporter
{
    public const FILE = 'schemas/manifests.json';

    public const VERSION = 1;

    // Pre:  $pluginRoot is the plugin root (holding src/controls and src/components)
    // Post: returns the library of the plugin's components over the default-token registry
    public static function library(string $pluginRoot): ComponentLibrary
    {
        $registry = RegistryBuilder::build(RegistryBuilder::loadSources($pluginRoot . '/src/controls'), TokenSets::defaults());

        return new ComponentLibrary($registry, ComponentLibrary::discover($pluginRoot . '/src/components'));
    }

    // Pre:  every manifest of $library loads
    // Post: returns {version, registryHash, groupSets, components: handle => manifest JSON value} with the components
    //       in library order, each manifest's keys in manifest order, and per-node allowedGroups deduplicated into
    //       groupSets (each node holds allowedGroupsSet pointing into groupSets)
    public static function export(ComponentLibrary $library): array
    {
        $sets = [];
        $setIndex = [];
        $compact = static function (array &$nodes) use (&$compact, &$sets, &$setIndex): void {
            foreach ($nodes as &$node) {
                $groups = $node['allowedGroups'] ?? null;
                if (is_array($groups)) {
                    $key = json_encode($groups, ApiEnvelope::JSON_FLAGS | JSON_THROW_ON_ERROR);
                    if (!isset($setIndex[$key])) {
                        $setIndex[$key] = count($sets);
                        $sets[] = $groups;
                    }
                    unset($node['allowedGroups']);
                    $node['allowedGroupsSet'] = $setIndex[$key];
                }
                if (isset($node['children']) && is_array($node['children']) && $node['children'] !== []) {
                    $compact($node['children']);
                }
            }
        };

        $components = new \stdClass();
        foreach ($library->handles() as $handle) {
            $definition = $library->get($handle);
            if ($definition !== null) {
                $value = $definition->toJsonValue();
                $variants = $value->variants;
                foreach ($variants as &$variant) {
                    if (isset($variant['nodes']) && is_array($variant['nodes'])) {
                        $compact($variant['nodes']);
                    }
                }
                unset($variant);
                $value->variants = $variants;
                $components->{$handle} = $value;
            }
        }

        return ['version' => self::VERSION, 'registryHash' => $library->registry()->hash(), 'groupSets' => $sets, 'components' => $components];
    }

    // Pre:  $data is a decoded schemas/manifests.json array (with optional groupSets table)
    // Post: returns $data with every node's allowedGroupsSet expanded back to allowedGroups (lossless round-trip)
    public static function hydrate(array $data): array
    {
        $sets = $data['groupSets'] ?? null;
        if (!is_array($sets)) {
            return $data;
        }
        $expand = static function (array &$nodes) use (&$expand, $sets): void {
            foreach ($nodes as &$node) {
                if (array_key_exists('allowedGroupsSet', $node)) {
                    $index = $node['allowedGroupsSet'];
                    unset($node['allowedGroupsSet']);
                    $rebuilt = [];
                    foreach ($node as $key => $val) {
                        if ($key === 'children') {
                            $rebuilt['allowedGroups'] = $sets[$index] ?? [];
                        }
                        $rebuilt[$key] = $val;
                    }
                    if (!array_key_exists('allowedGroups', $rebuilt)) {
                        $rebuilt['allowedGroups'] = $sets[$index] ?? [];
                    }
                    $node = $rebuilt;
                }
                if (isset($node['children']) && is_array($node['children']) && $node['children'] !== []) {
                    $expand($node['children']);
                }
            }
        };
        foreach ($data['components'] as &$component) {
            foreach ($component['variants'] as &$variant) {
                if (isset($variant['nodes']) && is_array($variant['nodes'])) {
                    $expand($variant['nodes']);
                }
            }
        }
        unset($data['groupSets']);

        return $data;
    }

    // Pre:  as export()
    // Post: returns export() as compact canonical JSON (ApiEnvelope::JSON_FLAGS) followed by "\n": the exact
    //       contents of schemas/manifests.json
    public static function json(ComponentLibrary $library): string
    {
        return json_encode(self::export($library), ApiEnvelope::JSON_FLAGS | JSON_THROW_ON_ERROR) . "\n";
    }
}
