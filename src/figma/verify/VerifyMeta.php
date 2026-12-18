<?php

namespace celo4ever\fieldslibrary\figma\verify;

use celo4ever\fieldslibrary\figma\build\ItemSamples;
use celo4ever\fieldslibrary\figma\model\Modeler;

/**
 * What Verify's browser half measures a render against (docs/figma/CONTRACTS.md §8, figma-verify@1): the width of
 * each version, the Figma image of each version, hover, tab and hovered item, and each style variant's preset page
 * with its variants' images, and the page that draws each image and loop a site may fill with a looping video as one.
 * `figma/render` writes it as verify/meta.json beside the pages it names; shoot.mjs reads it. Pure.
 *
 * @internal
 */
final class VerifyMeta
{
    public const SCHEMA = 'figma-verify@1';

    // The video page's file: no preset handle holds a dot (PresetHandle::PATTERN), so no preset's page takes it.
    public const VIDEO_PAGE = 'render.video.html';

    // Pre:  $preset is a preset handle of the package, or null for its default preset
    // Post: returns the file name of the page that renders it, in the workspace's verify/
    public static function page(?string $preset = null): string
    {
        return $preset === null ? 'render.html' : "render-{$preset}.html";
    }

    // Pre:  $snapshot is a button or link set's figma-snapshot@1; $result its StylePresetBuilder::build() result
    // Post: returns the figma-verify@1 document of a style set, {schema, kind 'styles', set, component, specimens
    //       [{preset, name, variant, image, figma {width, height}, sizing (the variant's horizontal sizing: HUG, FIXED
    //       or FILL), label {text, fontSize, color} (its «Label»), background (its root's solid fill, or null)}]}: each
    //       preset rendered alone is measured against the variant it was read from; one whose variant is not in the
    //       snapshot has variant null and nothing to measure against
    public static function styles(array $snapshot, array $result): array
    {
        $variants = array_column($snapshot['variants'], null, 'nodeId');
        $names = array_column($result['presets'], 'name', 'handle');
        $specimens = [];
        foreach ($result['specimens'] as $specimen) {
            $variant = $variants[$specimen['variant']] ?? null;
            if ($variant === null) {
                // Measured as missing (specimen.js), never dropped, so a set never holds by losing a preset.
                $specimens[] = ['preset' => $specimen['preset'], 'name' => $names[$specimen['preset']] ?? $specimen['preset'], 'variant' => null, 'image' => null, 'figma' => null, 'sizing' => null, 'label' => null, 'background' => null];

                continue;
            }
            $root = $variant['tree'];
            $label = self::labelOf($root);
            $specimens[] = [
                'preset' => $specimen['preset'],
                'name' => $names[$specimen['preset']] ?? $specimen['preset'],
                'variant' => (string) $variant['nodeId'],
                'image' => $variant['image'],
                'figma' => ['width' => (float) $root['absoluteBoundingBox']['width'], 'height' => (float) $root['absoluteBoundingBox']['height']],
                'sizing' => (string) ($root['layoutSizingHorizontal'] ?? 'FIXED'),
                'label' => $label === null ? null : ['text' => (string) ($label['characters'] ?? ''), 'fontSize' => (float) ($label['style']['fontSize'] ?? 0), 'color' => self::solid($label['fills'] ?? [])],
                'background' => self::solid($root['fills'] ?? []),
            ];
        }

        return ['schema' => self::SCHEMA, 'kind' => 'styles', 'set' => $result['set'], 'component' => $result['component'], 'specimens' => $specimens];
    }

    // Pre:  $node is a snapshot tree node
    // Post: returns its first TEXT layer named «Label» (DESIGN-CONTRACT F2), depth first, or null
    private static function labelOf(array $node): ?array
    {
        foreach ($node['children'] ?? [] as $child) {
            if (($child['type'] ?? null) === 'TEXT' && trim((string) ($child['name'] ?? '')) === 'Label') {
                return $child;
            }
            if (($found = self::labelOf($child)) !== null) {
                return $found;
            }
        }

        return null;
    }

    // Pre:  $fills is a snapshot node's fills
    // Post: returns its first visible solid paint as #rrggbb (#rrggbbaa below full alpha), or null
    private static function solid(array $fills): ?string
    {
        foreach ($fills as $fill) {
            if (($fill['type'] ?? null) === 'SOLID' && ($fill['visible'] ?? true) !== false && isset($fill['color'])) {
                $c = $fill['color'];
                $alpha = (float) ($c['a'] ?? 1) * (float) ($fill['opacity'] ?? 1);
                $hex = sprintf('#%02x%02x%02x', (int) round($c['r'] * 255), (int) round($c['g'] * 255), (int) round($c['b'] * 255));

                return $alpha < 1 ? $hex . sprintf('%02x', (int) round($alpha * 255)) : $hex;
            }
        }

        return null;
    }

    // Pre:  $structure and $styles are the plan of component $handle, $snapshot its snapshot
    // Post: returns the figma-verify@1 document: {schema, handle, widths {<bp>: px}, images {<bp>: path},
    //       hoverImages, tabImages, itemHoverImages, menuImages (a menu's Open variant, C16), origins {<image>:
    //       {x, y}} (where its node lies in an image that reaches past it, a variant's imageOrigin), presets {<preset>:
    //       {html, images {<bp>: path}}}, video {html} (only where loops() lists a sample), root}: each
    //       version's width is its root's box width in Figma, a preset of a style variant (I4i) renders on its own
    //       page (page()) and is measured against the images of its own variants, and the video page (VIDEO_PAGE) is
    //       walked by the keyboard for the pause controls of its loops
    public static function of(string $handle, array $structure, array $styles, array $snapshot): array
    {
        $root = array_values(array_filter($structure['nodes'], static fn (array $n): bool => $n['parent'] === null))[0];
        $images = array_column($snapshot['variants'], 'image', 'nodeId');
        $origins = [];
        foreach ([...$snapshot['variants'], ...array_values($snapshot['itemHovers'] ?? [])] as $variant) {
            if (isset($variant['imageOrigin'])) {
                $origins[$variant['image']] = $variant['imageOrigin'];
            }
        }
        $presets = [];
        foreach ($styles['presets'] ?? [] as $preset => $spec) {
            $presets[$preset] = ['html' => self::page((string) $preset), 'images' => array_map(static fn (string $nodeId): string => $images[$nodeId], $spec['versions'])];
        }

        return [
            'schema' => self::SCHEMA,
            'handle' => $handle,
            'widths' => array_map(static fn (array $size): int => (int) round($size['box']['w']), $root['size']),
            'images' => $structure['source']['images'],
            'hoverImages' => $structure['source']['hoverImages'] ?? [],
            'tabImages' => $structure['source']['tabImages'] ?? [],
            'itemHoverImages' => $structure['source']['itemHoverImages'] ?? [],
            'menuImages' => $structure['source']['menuImages'] ?? [],
            'origins' => $origins,
            'presets' => $presets,
        ] + (self::loops($structure) === [] ? [] : ['video' => ['html' => self::VIDEO_PAGE]]) + [
            'root' => PreviewRenderer::ROOT_ID,
        ];
    }

    // Pre:  $structure is a figma-structure@1 document
    // Post: returns the sample keys a site may fill with a looping video, in document order: every image node's (its
    //       field takes a video, which the image fragment plays as a loop with its pause control), every slot's that
    //       plays as a loop and every box's own image fill's (J6, which the video fragment plays as a loop behind the
    //       box's content), each followed by its list items' own (ItemSamples::keys()). A player slot's is none, its
    //       play control being the design's
    public static function loops(array $structure): array
    {
        $items = ItemSamples::keys($structure);
        $keys = [];
        foreach ($structure['nodes'] as $node) {
            if (($node['role'] ?? null) === 'image' || ($node['video']['mode'] ?? null) === 'loop' || (!isset($node['video']) && Modeler::backgroundOf($node) !== null)) {
                $keys = [...$keys, (string) $node['id'], ...array_column($items[$node['id']] ?? [], 'key')];
            }
        }

        return array_values(array_unique($keys));
    }
}
