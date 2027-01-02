<?php

namespace celo4ever\fieldslibrary\figma\build;

use celo4ever\fieldslibrary\figma\interpret\Versions;
use celo4ever\fieldslibrary\figma\model\Modeler;

/**
 * The sample images a package ships (I4h, docs/figma/CONTRACTS.md §6): which Figma image each image node and each
 * container with background media previews with, and that image at the size a package carries. Build's: the
 * package is under git and portable, so it holds a preview's sample, not the original upload. Pure but for GD.
 *
 * @internal
 */
final class SampleImages
{
    // The widest sample image a package carries: the editor's widest preview.
    public const WIDTH = 1440;

    // Pre:  $structure and $snapshot are one import's; $read returns a workspace file's bytes, or null; $styles is
    //       the import's figma-styles@1 document (for variant-specific image fills)
    // Post: returns originals()' images, each scaled down to WIDTH (scale())
    public static function of(array $structure, array $snapshot, \Closure $read, array $styles = []): array
    {
        return array_map(static fn (array $image): array => ['ext' => $image['ext'], 'bytes' => self::scale($image['bytes'], $image['ext'])], self::originals($structure, $snapshot, $read, $styles));
    }

    // Pre:  as of()
    // Post: returns image node id => {ext, bytes}: the image of the node's first image fill in its widest
    //       version, for every image node, and every container with background media (J6), whose fill Extract
    //       kept (snapshot 'fills'), as Figma gave it; under its ItemSamples key, every other image a list's
    //       items show in such a node; and under '<nodeId>--<presetHandle>', every image fill a style variant
    //       overrides from the default variant (StylePresets). figma/demo uploads these (#313), the package
    //       carries them scaled (of())
    public static function originals(array $structure, array $snapshot, \Closure $read, array $styles = []): array
    {
        $originals = [];
        foreach ($structure['nodes'] as $node) {
            if ($node['role'] !== 'image' && Modeler::backgroundOf($node) === null) {
                continue;
            }
            $paint = [];
            foreach (Versions::BREAKPOINT_ORDER as $bp) {
                $paint = $node['paint'][$bp] ?? $paint;
            }
            foreach ($paint['fills'] ?? [] as $fill) {
                $path = $fill['type'] === 'image' ? ($snapshot['fills'][$fill['imageRef']] ?? null) : null;
                $bytes = is_string($path) ? $read($path) : null;
                if ($bytes !== null) {
                    $originals[$node['id']] = ['ext' => pathinfo($path, PATHINFO_EXTENSION), 'bytes' => $bytes];
                    break;
                }
            }
        }
        foreach (ItemSamples::keys($structure) as $id => $images) {
            foreach ($images as $ref => $image) {
                $path = isset($originals[$id]) && $image['key'] !== $id ? ($snapshot['fills'][$ref] ?? null) : null;
                $bytes = is_string($path) ? $read($path) : null;
                if ($bytes !== null) {
                    $originals[$image['key']] = ['ext' => pathinfo($path, PATHINFO_EXTENSION), 'bytes' => $bytes];
                }
            }
        }
        foreach ($styles['presets'] ?? [] as $presetHandle => $spec) {
            foreach ($spec['images'] ?? [] as $nodeId => $ref) {
                $path = $snapshot['fills'][$ref] ?? null;
                $bytes = is_string($path) ? $read($path) : null;
                if ($bytes !== null) {
                    $originals["{$nodeId}--{$presetHandle}"] = ['ext' => pathinfo($path, PATHINFO_EXTENSION), 'bytes' => $bytes];
                }
            }
        }

        return $originals;
    }

    // Pre:  $bytes are an image file's, of type $ext (png, jpg, gif or webp)
    // Post: returns them scaled down to WIDTH when the image is wider, in the same format (JPEG and WebP at
    //       quality 75); a PNG or WebP with a pixel that is not opaque keeps its transparency (transparent(),
    //       resampleTransparent()), any other image is scaled by imagescale(); the bytes as they are without GD,
    //       for another type, or for an image it cannot read
    public static function scale(string $bytes, string $ext): string
    {
        $image = function_exists('imagecreatefromstring') ? @imagecreatefromstring($bytes) : false;
        if ($image === false || imagesx($image) <= self::WIDTH) {
            return $bytes;
        }
        // imagescale() and GD's default PNG save flatten an image's alpha. An opaque image keeps that scaling,
        // which loses nothing, so its sample's bytes stay the ones every package already carries.
        $scaled = in_array($ext, ['png', 'webp'], true) && self::transparent($image) ? self::resampleTransparent($image) : imagescale($image, self::WIDTH);
        if ($scaled === false) {
            return $bytes;
        }
        ob_start();
        $written = match ($ext) {
            'jpg' => imagejpeg($scaled, null, 75),
            'png' => imagepng($scaled, null, 9),
            'webp' => function_exists('imagewebp') && imagewebp($scaled, null, 75),
            default => false,
        };
        $out = (string) ob_get_clean();

        return $written && $out !== '' ? $out : $bytes;
    }

    // Pre:  $image is a GD image
    // Post: returns whether one of its pixels is not fully opaque: a truecolor pixel with alpha or of the
    //       image's transparent colour (a PNG's tRNS key), a palette pixel whose entry is the transparent one or
    //       has alpha
    private static function transparent(\GdImage $image): bool
    {
        $key = imagecolortransparent($image);
        $clear = [];
        if (!imageistruecolor($image)) {
            for ($i = 0, $n = imagecolorstotal($image); $i < $n; $i++) {
                if ($i === $key || imagecolorsforindex($image, $i)['alpha'] > 0) {
                    $clear[$i] = true;
                }
            }
            if ($clear === []) {
                return false;
            }
        }
        for ($y = 0, $h = imagesy($image), $w = imagesx($image); $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($image, $x, $y);
                if ($clear !== [] ? isset($clear[$c]) : (($c & 0x7F000000) !== 0 || $c === $key)) {
                    return true;
                }
            }
        }

        return false;
    }

    // Pre:  $image is a GD image wider than WIDTH with a pixel that is not opaque (transparent())
    // Post: returns it resampled to WIDTH, at the height imagescale() gives, on a truecolor canvas that keeps and
    //       saves every pixel's alpha (a palette's transparent entries and a transparent colour become transparent
    //       pixels), or false when GD fails; $image may be converted to truecolor
    private static function resampleTransparent(\GdImage $image): \GdImage|false
    {
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        } elseif (($key = imagecolortransparent($image)) >= 0) {
            imagealphablending($image, false);
            for ($y = 0, $h = imagesy($image), $w = imagesx($image); $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    if (imagecolorat($image, $x, $y) === $key) {
                        imagesetpixel($image, $x, $y, $key | 0x7F000000);
                    }
                }
            }
            imagecolortransparent($image, -1);
        }
        $w = imagesx($image);
        $h = imagesy($image);
        $height = max(1, intdiv(self::WIDTH * $h, $w));
        $canvas = imagecreatetruecolor(self::WIDTH, $height);
        if ($canvas === false) {
            return false;
        }
        // Without blending the resampled pixels replace the canvas's, alpha included; imagescale() would round a
        // transparent pixel to alpha 126 and lose a palette's transparent entries.
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);

        return imagecopyresampled($canvas, $image, 0, 0, 0, 0, self::WIDTH, $height, $w, $h) ? $canvas : false;
    }
}
