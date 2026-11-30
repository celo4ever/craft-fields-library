<?php

namespace celo4ever\fieldslibrary\line;

use celo4ever\fieldslibrary\figma\build\ImportCatalog;

/**
 * An item of the import assembly line as the caller knows it (docs/figma/ASSEMBLY-LINE.md §1, §5): its Figma
 * component set (file and node, the item's key), its name, and the package built from it, when one is. The
 * package link is never stored: an item is imported when a package's lock names its file and node
 * (figma\build\ImportCatalog), and the lock holds the import fingerprint.
 *
 * @internal
 */
final class ItemRef
{
    // Pre:  $fileKey and $nodeId address a Figma node; $handle is the imported component's handle, or null; $imported
    //       says whether a package's lock names this node; $importHash is that lock's import fingerprint, null when
    //       unknown (a lock built before the line) or not imported; $buildHash names the build a verdict is given on
    //       (ofImport()), null to take $importHash
    // Post: the reference holds the given values
    public function __construct(
        public readonly string $fileKey,
        public readonly string $nodeId,
        public readonly ?string $name = null,
        public readonly ?string $handle = null,
        public readonly bool $imported = false,
        public readonly ?string $importHash = null,
        public readonly ?string $buildHash = null,
    ) {
    }

    // Pre:  $source is an ImportCatalog source of component $handle {fileKey, nodeId, rootName, fingerprint, build, …}
    // Post: returns the reference of that import: its set's name the lock's rootName ('' read as none), imported,
    //       its import fingerprint the lock's (null without one), and its build hash the sha1 of that fingerprint and the
    //       package's build (ImportCatalog::buildOf()), so a verdict holds for one build of one design
    public static function ofImport(string $handle, array $source): self
    {
        $name = is_string($source['rootName'] ?? null) && $source['rootName'] !== '' ? $source['rootName'] : null;
        $hash = is_string($source['fingerprint'] ?? null) && $source['fingerprint'] !== '' ? $source['fingerprint'] : null;
        $build = is_string($source['build'] ?? null) && $source['build'] !== '' ? $source['build'] : null;

        return new self((string) $source['fileKey'], (string) $source['nodeId'], $name, $handle, true, $hash, $hash !== null && $build !== null ? sha1("{$hash}:{$build}") : $hash);
    }

    // Pre:  $catalog is the site's import catalogue
    // Post: returns the reference of every imported component (ofImport()), in the catalogue's order: by Figma file,
    //       then handle
    public static function allOf(ImportCatalog $catalog): array
    {
        $refs = [];
        foreach ($catalog->imports() as $import) {
            foreach ($import['components'] as $component) {
                $refs[] = self::ofImport($component['handle'], (array) $catalog->sourceOf($component['handle']));
            }
        }

        return $refs;
    }

    // Pre:  $item is an item payload (Line::itemPayload())
    // Post: returns the reference of a stored item no package names: not imported
    public static function ofItem(array $item): self
    {
        return new self((string) $item['fileKey'], (string) $item['nodeId'], $item['name'] ?? null);
    }

    // Pre:  none
    // Post: returns the item's key, '<fileKey>|<nodeId>'
    public function key(): string
    {
        return self::keyOf($this->fileKey, $this->nodeId);
    }

    // Pre:  none
    // Post: returns the key of Figma node $nodeId of file $fileKey, as key() gives it
    public static function keyOf(string $fileKey, string $nodeId): string
    {
        return $fileKey . '|' . $nodeId;
    }
}
