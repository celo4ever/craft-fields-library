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
 * (C15: Build draws it in the template), a team library's drawn from an instance of it in the file (drawnFrom()).
 * The hover variant of each component an instance uses comes with it, with
 * its PNG (P10: a card's own hover).
 *
 * @internal
 */
final class Extractor
{
    // What an override may change on an icon's own layers while the instance still draws its component's drawing:
    // a layer's name and its colours, which the CMS paints in its element's colour (Icons::normalize()).
    private const COLOUR_OVERRIDES = ['name', 'fills', 'strokes', 'boundVariables'];

    // Pre:  none
    // Post: the extractor reads from $source
    public function __construct(private readonly FigmaSource $source)
    {
    }

    // Pre:  $fileKey and $nodeId address a Figma node; $iconNodes are the ids of the instances the import's
    //       overrides.json declares icons (role icon)
    // Post: the workspace holds snapshot.json, the variant PNGs and the icons' SVGs; returns the snapshot, with
    //       'icons' (icon component id => its SVG's path) and, for a team library's icon, 'iconInstances' (drawnFrom())
    public function extract(string $fileKey, string $nodeId, Workspace $workspace, array $iconNodes = []): array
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
        $components = [];
        foreach (self::drawnFrom($snapshot, $iconNodes) as $component => $from) {
            $components[$from['node']] = (string) $component;
            if ($from['node'] !== $component) {
                $snapshot['iconInstances'][$component] = $from;
            }
        }
        foreach ($this->source->svgs($fileKey, array_map('strval', array_keys($components))) as $id => $svg) {
            $component = $components[(string) $id] ?? null;
            if ($component === null) {
                continue;
            }
            $path = 'icons/' . preg_replace('/[^A-Za-z0-9_-]/', '-', $component) . '.svg';
            if (!is_dir(dirname($workspace->path($path)))) {
                mkdir(dirname($workspace->path($path)), 0775, true);
            }
            file_put_contents($workspace->path($path), $svg);
            $snapshot['icons'][$component] = $path;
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

    // Pre:  $snapshot is a figma-snapshot@1 document; $iconNodes as extract()'s
    // Post: returns the id of every component that declares itself an icon (C15), or whose instance $iconNodes
    //       names, and that an instance of its variants' layers uses, once, in order: a hidden one too, since a
    //       boolean property may show it in an entry
    public static function iconComponents(array $snapshot, array $iconNodes = []): array
    {
        $ids = [];
        $walk = static function (array $node) use (&$walk, &$ids, $snapshot, $iconNodes): void {
            $component = (string) ($node['componentId'] ?? '');
            if (($node['type'] ?? null) === 'INSTANCE' && (CmsDeclaration::componentDeclares($snapshot, $component, CmsDeclaration::ICON) || in_array($node['id'] ?? null, $iconNodes, true))) {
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

        return array_map('strval', array_keys($ids));
    }

    // Pre:  as iconComponents()
    // Post: returns icon component id => {node: the node Figma draws it from, changes} for every icon component
    //       (iconComponents()): a component of the file from itself, with no changes; a team library's (remote), which
    //       is no node of this file, from a visible instance of it here (Figma draws no hidden layer): one that draws
    //       it as its component does (no drawingChanges()), else the one with the fewest changes, the first of them.
    //       A team library's icon with no visible instance here is left out
    public static function drawnFrom(array $snapshot, array $iconNodes = []): array
    {
        $instances = [];
        $walk = static function (array $node) use (&$walk, &$instances): void {
            if (($node['visible'] ?? true) === false) {
                return;
            }
            if (($node['type'] ?? null) === 'INSTANCE') {
                $instances[(string) ($node['componentId'] ?? '')][] = $node;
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
        $drawn = [];
        foreach (self::iconComponents($snapshot, $iconNodes) as $component) {
            if (($snapshot['components'][$component]['remote'] ?? false) !== true) {
                $drawn[$component] = ['node' => $component, 'changes' => []];
                continue;
            }
            foreach ($instances[$component] ?? [] as $instance) {
                $changes = self::drawingChanges($instance);
                if (!isset($drawn[$component]) || count($changes) < count($drawn[$component]['changes'])) {
                    $drawn[$component] = ['node' => (string) $instance['id'], 'changes' => $changes];
                }
            }
        }

        return $drawn;
    }

    // Pre:  $instance is an instance node of a snapshot
    // Post: returns how Figma's drawing of $instance differs from its component's, each a phrase: 'is turned or
    //       flipped' (its relativeTransform), 'overrides <fields> on “<layer>”' for each of its own layers an override
    //       changes in more than its name and colours (COLOUR_OVERRIDES); its own size, place and name are its
    //       element's, not its drawing's
    public static function drawingChanges(array $instance): array
    {
        $changes = [];
        $t = $instance['relativeTransform'] ?? null;
        if (is_array($t) && (abs((float) ($t[0][0] ?? 1) - 1) > 0.001 || abs((float) ($t[0][1] ?? 0)) > 0.001 || abs((float) ($t[1][0] ?? 0)) > 0.001 || abs((float) ($t[1][1] ?? 1) - 1) > 0.001)) {
            $changes[] = 'is turned or flipped';
        }
        $names = [];
        $walk = static function (array $node) use (&$walk, &$names): void {
            $names[(string) ($node['id'] ?? '')] = (string) ($node['name'] ?? '');
            foreach ($node['children'] ?? [] as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        $walk($instance);
        foreach ($instance['overrides'] ?? [] as $override) {
            $id = (string) ($override['id'] ?? '');
            $fields = array_values(array_diff($override['overriddenFields'] ?? [], self::COLOUR_OVERRIDES));
            if ($id !== (string) $instance['id'] && $fields !== []) {
                $changes[] = sprintf('overrides %s on “%s”', implode(', ', $fields), $names[$id] ?? $id);
            }
        }

        return $changes;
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
