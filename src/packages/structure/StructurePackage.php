<?php

namespace celo4ever\fieldslibrary\packages\structure;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\presets\ApiEnvelope;

/**
 * The files of a structure package (docs/specs/STRUCTURE-MODE.md §4.3), assembled from its writers in one place: what
 * Apply writes into the package and the draft preview into its scratch folder. The same document gives the same bytes.
 *
 * @internal
 */
final class StructurePackage
{
    private const JSON = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    // Pre:  $document is StructureDocument::read()'s; $registry the controls registry its manifest loads over
    // Post: returns relative path => bytes: component.php, templates/default.twig, content-model.json,
    //       presets/default.json (its settings' empty maps as objects, as a package's presets are written) and
    //       structure.json, the source
    public static function files(array $document, Registry $registry): array
    {
        $preset = PresetWriter::preset($document, $registry);
        $preset['settings'] = ApiEnvelope::settingsValue($preset['settings']);

        return [
            'component.php' => ManifestWriter::source($document),
            'templates/default.twig' => TemplateWriter::template($document),
            'content-model.json' => json_encode(ContentModelWriter::model($document), self::JSON) . "\n",
            'presets/default.json' => json_encode($preset, self::JSON) . "\n",
            'structure.json' => json_encode($document, self::JSON) . "\n",
        ];
    }
}
