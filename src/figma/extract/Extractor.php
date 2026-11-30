<?php

namespace celo4ever\fieldslibrary\figma\extract;

use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use celo4ever\fieldslibrary\figma\toolkit\CmsDeclaration;
use celo4ever\fieldslibrary\figma\toolkit\Workspace;

/**
 * Extract (docs/internal/figma/PLAN.md §2): the one module that talks to Figma. It reads a node with its variants
 * from a FigmaSource and writes the workspace's snapshot.json and one PNG per variant, at one pixel per CSS
 * pixel so Verify compares like with like. The images a variant's layers are filled with are kept too, in
 * fills/, for the package's sample images (I4h), and the SVG of every icon component an instance uses, in icons/
 * (C15: Build draws it in the template). The hover variant of each component an instance uses comes with it, with
 * its PNG (P10: a card's own hover).
 *
 * @internal
 */
final class Extractor
{
    // Pre:  none
    // Post: the extractor reads from $source
    public function __construct(private readonly FigmaSource $source)
    {
    }

    // Pre:  $fileKey and $nodeId address a Figma node
    // Post: the workspace holds snapshot.json and the variant PNGs; returns the snapshot
    public function extract(string $fileKey, string $nodeId, Workspace $workspace): array
    {
        $snapshot = SnapshotBuilder::build($this->source->nodes($fileKey, [$nodeId]), $fileKey, $nodeId);
        // The hover variants of the components the section uses (P10): a card's own hover.
        $sets = array_values(array_unique(array_filter(array_column($snapshot['components'], 'set'))));
        $setsPayload = $sets === [] ? ['nodes' => []] : $this->source->nodes($fileKey, $sets);
        $itemHovers = SnapshotBuilder::itemHovers($snapshot, $setsPayload);
        if ($itemHovers !== []) {
            $snapshot['itemHovers'] = $itemHovers;
            // The components the hover variants use (a button in another style) are named like the section's.
            $snapshot = SnapshotBuilder::withComponents($snapshot, $setsPayload);
        }
        $ids = [...array_column($snapshot['variants'], 'nodeId'), ...array_column($itemHovers, 'nodeId')];
        $images = $this->source->images($fileKey, $ids, 1);
        foreach ([...$snapshot['variants'], ...array_values($itemHovers)] as $variant) {
            if (isset($images[$variant['nodeId']])) {
                $path = $workspace->path($variant['image']);
                if (!is_dir(dirname($path))) {
                    mkdir(dirname($path), 0775, true);
                }
                file_put_contents($path, $images[$variant['nodeId']]);
            }
        }
        $fills = $this->source->fills($fileKey, self::imageRefs($snapshot));
        foreach ($fills as $ref => $bytes) {
            $path = 'fills/' . preg_replace('/[^A-Za-z0-9_-]/', '', $ref) . '.' . self::extension($bytes);
            if (!is_dir(dirname($workspace->path($path)))) {
                mkdir(dirname($workspace->path($path)), 0775, true);
            }
            file_put_contents($workspace->path($path), $bytes);
            $snapshot['fills'][$ref] = $path;
        }
        foreach ($this->source->svgs($fileKey, self::iconComponents($snapshot)) as $id => $svg) {
            $path = 'icons/' . preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $id) . '.svg';
            if (!is_dir(dirname($workspace->path($path)))) {
                mkdir(dirname($workspace->path($path)), 0775, true);
            }
            file_put_contents($workspace->path($path), $svg);
            $snapshot['icons'][(string) $id] = $path;
        }
        Artifact::write($workspace->path(Workspace::SNAPSHOT), $snapshot);

        return $snapshot;
    }

    // Pre:  $snapshot is a figma-snapshot@1 document
    // Post: returns the imageRef of every visible image fill of its variants' layers, once, in order
    public static function imageRefs(array $snapshot): array
    {
        $refs = [];
        $walk = static function (array $node) use (&$walk, &$refs): void {
            foreach ($node['fills'] ?? [] as $fill) {
                if (is_array($fill) && ($fill['type'] ?? null) === 'IMAGE' && ($fill['visible'] ?? true) !== false && is_string($fill['imageRef'] ?? null)) {
                    $refs[$fill['imageRef']] = true;
                }
            }
            foreach ($node['children'] ?? [] as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        foreach ([...$snapshot['variants'], ...array_values($snapshot['itemHovers'] ?? [])] as $variant) {
            $walk($variant['tree']);
        }

        return array_keys($refs);
    }

    // Pre:  $snapshot is a figma-snapshot@1 document
    // Post: returns the id of every component that declares itself an icon (C15) and that an instance of its
    //       variants' layers uses, once, in order: a hidden one too, since a boolean property may show it in an entry
    public static function iconComponents(array $snapshot): array
    {
        $ids = [];
        $walk = static function (array $node) use (&$walk, &$ids, $snapshot): void {
            $component = (string) ($node['componentId'] ?? '');
            if (($node['type'] ?? null) === 'INSTANCE' && CmsDeclaration::componentDeclares($snapshot, $component, CmsDeclaration::ICON)) {
                $ids[$component] = true;

                return;
            }
            foreach ($node['children'] ?? [] as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        foreach ([...$snapshot['variants'], ...array_values($snapshot['itemHovers'] ?? [])] as $variant) {
            $walk($variant['tree']);
        }

        return array_keys($ids);
    }

    // Pre:  $bytes are an image file's
    // Post: returns its extension from its signature: png, jpg, gif or webp (png when it is none of them)
    public static function extension(string $bytes): string
    {
        return match (true) {
            str_starts_with($bytes, "\xFF\xD8\xFF") => 'jpg',
            str_starts_with($bytes, 'GIF8') => 'gif',
            str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' => 'webp',
            default => 'png',
        };
    }
}
