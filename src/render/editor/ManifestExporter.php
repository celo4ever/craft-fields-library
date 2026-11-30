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
    // Post: returns {version, registryHash, components: handle => manifest JSON value} with the components
    //       in library order and each manifest's keys in manifest order (map order is meaningful: props,
    //       toggles and options render in it)
    public static function export(ComponentLibrary $library): array
    {
        $components = new \stdClass();
        foreach ($library->handles() as $handle) {
            $definition = $library->get($handle);
            if ($definition !== null) {
                $components->{$handle} = $definition->toJsonValue();
            }
        }

        return ['version' => self::VERSION, 'registryHash' => $library->registry()->hash(), 'components' => $components];
    }

    // Pre:  as export()
    // Post: returns export() as pretty-printed JSON (ApiEnvelope::JSON_FLAGS) followed by "\n": the exact
    //       contents of schemas/manifests.json
    public static function json(ComponentLibrary $library): string
    {
        return json_encode(self::export($library), ApiEnvelope::JSON_FLAGS | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
    }
}
