<?php

namespace celo4ever\fieldslibrary\packages\structure;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ManifestLoader;

/**
 * A structure package's default preset, presets/default.json (docs/specs/STRUCTURE-MODE.md §4.2): the starting looks its
 * manifest gives its nodes, fragments' parts included, which is what a new preset of the component starts with.
 * Pure but for loading the manifest over $registry.
 *
 * @internal
 */
final class PresetWriter
{
    // Pre:  $document is StructureDocument::read()'s; $registry the controls registry the manifest loads over
    // Post: returns the preset file: handle and name «default»/«Default», the default variant, first and the
    //       component's default, its settings the definition's initial settings and empty toggles, options, refs and
    //       samples
    public static function preset(array $document, Registry $registry): array
    {
        $definition = (new ManifestLoader())->fromArray(ManifestWriter::manifest($document), $registry);

        return [
            'handle' => 'default',
            'name' => 'Default',
            'variant' => 'default',
            'sortOrder' => 1,
            'isDefault' => true,
            'settings' => $definition->initialSettings('default') + ['toggles' => [], 'options' => [], 'refs' => [], 'samples' => []],
        ];
    }
}
