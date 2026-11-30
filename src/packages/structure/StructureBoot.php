<?php

namespace celo4ever\fieldslibrary\packages\structure;

use celo4ever\fieldslibrary\figma\model\Modeler;

/**
 * What the editor's Structure mode starts from (docs/specs/STRUCTURE-MODE.md §4.6): the applied document and its hash, and
 * the rules the editor would otherwise copy from PHP (the palette, Craft's reserved handles, the importer's renames,
 * the limits). The server validates every draft again on preview and apply. Pure but for reading the package.
 *
 * @internal
 */
final class StructureBoot
{
    // The palette's names, as the editor lists its kinds.
    private const LABELS = [
        'box' => 'Box', 'title' => 'Title', 'text' => 'Text', 'longText' => 'Long text', 'richText' => 'Rich text',
        'inlineText' => 'Inline text', 'image' => 'Image or video', 'button' => 'Link or button', 'list' => 'List',
    ];

    // Pre:  $dir is a component's folder; $allowed when the editor may offer Structure mode (an admin, devMode, admin
    //       changes allowed); $migrationsUrl is the CP's Utilities → Migrations, where the person applies what Apply writes
    // Post: returns {document, hash, palette: kind => {label, tags}, reserved, renames, limits, migrationsUrl} for a
    //       package Structure mode made (its structure.json reads); null when not allowed, for another package, or when
    //       the document does not read
    public static function of(string $dir, bool $allowed, string $migrationsUrl = ''): ?array
    {
        $path = rtrim($dir, '/') . '/structure.json';
        if (!$allowed || !is_file($path)) {
            return null;
        }
        $bytes = (string) file_get_contents($path);
        try {
            $document = StructureDocument::read(json_decode($bytes, true, 512, JSON_THROW_ON_ERROR));
        } catch (StructureException | \JsonException | \TypeError) {
            return null;
        }

        return [
            'document' => $document,
            'hash' => sha1($bytes),
            'palette' => array_map(static fn (string $kind): array => ['label' => self::LABELS[$kind], 'tags' => StructureDocument::KINDS[$kind]], array_combine(array_keys(StructureDocument::KINDS), array_keys(StructureDocument::KINDS))),
            'reserved' => StructureDocument::reservedHandles(),
            'renames' => Modeler::RENAMES,
            'limits' => [
                'elements' => StructureDocument::MAX_ELEMENTS,
                'depth' => StructureDocument::MAX_DEPTH,
                'label' => StructureDocument::MAX_LABEL,
                'previewMin' => StructureDocument::PREVIEW_MIN,
                'previewMax' => StructureDocument::PREVIEW_MAX,
                'labelPattern' => StructureDocument::LABEL_SOURCE,
                'handle' => StructureDocument::MAX_HANDLE,
                'id' => StructureDocument::MAX_ID,
            ],
            'migrationsUrl' => $migrationsUrl,
        ];
    }
}
