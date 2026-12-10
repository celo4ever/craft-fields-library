<?php
// Encodes one image of a corpus as Craft transforms an asset to a width (helpers/ImageTransforms::generateTransform():
// loadImage(), setQuality(), scaleAndCrop() with no height, setInterlace(), Raster::saveAs()), at each width of the
// ladder not above it, so measure.mjs can score which WebP quality keeps it indistinguishable from its source.
//
// For each width it writes a WebP at each quality, with libwebp's sharp RGB to YUV conversion off and on
// (webp:use-sharp-yuv, which Craft cannot set: Imagine passes WebP only its quality and lossless). At quality 100
// ImageMagick writes lossless WebP (VP8L), which converts no colour to YUV, so it is encoded once and stands for both,
// and it is the reference: the pixels Craft delivers when nothing is lost. A PNG written from the scaled image by
// another path differs from them in nearly transparent pixels, by one level once composited, which SSIMULACRA2,
// sensitive near 100, scores up to 8 points down. It also writes:
// - its own format through Craft's path, where lossy WebP falls short: a graphic as PNG; a photo as JPEG, at the
//   qualities around which ImageMagick stops subsampling its colour (4:4:4 from 90). Near-lossless WebP is out of
//   reach: ImageMagick's WebP coder reads no define for it.
// It prints one JSON line per file. With --cost it scales one image to one width in this process and prints its peak
// memory, since ImageMagick allocates outside PHP's memory_limit, and the time of each step.
//
// From the root of a Craft site, in its container:
//   php encode.php <corpus> <image> <out>
//   php encode.php --cost <corpus> <image> <width> <out>

declare(strict_types=1);

use craft\image\Raster;

require getcwd() . '/bootstrap.php';
require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';

const LADDER = [480, 768, 1024, 1440, 1920, 2560, 2880, 3840];
const QUALITIES = [60, 65, 70, 75, 80, 82, 85, 88, 90, 92, 95, 98, 100];
const JPEG_QUALITIES = [85, 90, 92, 95];

// Pre:  $width > 0
// Post: every width AssetView::widths() may deliver an image $width px wide at, and the steps near its width that
//       AssetView gives way to besides: the steps narrower than it, then its own width capped at the widest step
function widths(int $width): array
{
    $top = min($width, max(LADDER));

    return [...array_values(array_filter(LADDER, static fn (int $step): bool => $step < $top)), $top];
}

// Pre:  $path is an image Craft manipulates, at least $width px wide
// Post: [the image as Craft's transform to $width leaves it before saving, ms loading it took, ms scaling it took]
function scaled(string $path, int $width): array
{
    $start = hrtime(true);
    $image = Craft::$app->getImages()->loadImage($path);
    $loaded = hrtime(true);
    $image->setQuality(Craft::$app->getConfig()->getGeneral()->defaultImageQuality);
    $image->scaleAndCrop($width, null, Craft::$app->getConfig()->getGeneral()->upscaleImages, 'center-center');
    $image->setInterlace('none');

    return [$image, ($loaded - $start) / 1e6, (hrtime(true) - $loaded) / 1e6];
}

// Pre:  $image is a Raster
// Post: its Imagick object, as an EVENT_TRANSFORM_IMAGE handler reaches it
function wand(Raster $image): Imagick
{
    return $image->getImagineImage()->getImagick();
}

// Pre:  $image is a scaled Raster; $path ends in .webp
// Post: $image is saved to $path at $quality, with sharp YUV as $sharp, through Raster::saveAs(); returns the ms it took
function webp(Raster $image, int $quality, bool $sharp, string $path): float
{
    $image->setQuality($quality);
    wand($image)->setOption('webp:use-sharp-yuv', $sharp ? 'true' : 'false');
    $start = hrtime(true);
    $image->saveAs($path);

    return (hrtime(true) - $start) / 1e6;
}

// Pre:  $path is a WebP file
// Post: whether it carries an ICC profile (its VP8X header's ICC flag), and whether its image is lossless (a VP8L
//       chunk rather than VP8), read from its first 64 KB, which hold any profile before the image chunk
function webpHead(string $path): array
{
    $head = (string) file_get_contents($path, false, null, 0, 65536);

    return [
        'icc' => substr($head, 12, 4) === 'VP8X' && (ord($head[20] ?? "\0") & 0x20) !== 0,
        'lossless' => str_contains($head, 'VP8L'),
    ];
}

// Pre:  $row is a result
// Post: it is printed as one JSON line
function emit(array $row): void
{
    echo json_encode($row, JSON_UNESCAPED_SLASHES), "\n";
}

$args = array_slice($argv, 1);
$cost = ($args[0] ?? '') === '--cost';
if ($cost) {
    array_shift($args);
}
[$corpus, $name] = $args;
$path = rtrim($corpus, '/') . '/' . $name;
$out = (string) end($args);
if (!is_dir($out) && !mkdir($out, 0777, true) && !is_dir($out)) {
    throw new RuntimeException("Cannot create {$out}");
}
$size = getimagesize($path);
if ($size === false) {
    throw new RuntimeException("Not an image: {$path}");
}
$class = preg_match('/\.jpe?g$/i', $name) ? 'photo' : 'graphic';
$base = ['image' => $name, 'class' => $class];

if ($cost) {
    $width = (int) $args[2];
    $idle = getrusage()['ru_maxrss'];
    [$image, $loadMs, $scaleMs] = scaled($path, $width);
    $encodeMs = webp($image, 82, false, "{$out}/cost.webp");
    $sharpMs = webp($image, 82, true, "{$out}/cost-sharp.webp");
    $losslessMs = webp($image, 100, false, "{$out}/cost-lossless.webp");
    emit($base + ['width' => $width, 'idleKb' => $idle, 'peakKb' => getrusage()['ru_maxrss'], 'loadMs' => $loadMs, 'scaleMs' => $scaleMs, 'encodeMs' => $encodeMs, 'sharpMs' => $sharpMs, 'losslessMs' => $losslessMs]);
    exit(0);
}

$source = Craft::$app->getImages()->loadImage($path);
$versions = Imagick::getVersion()['versionString'];
preg_match('/WEBP.*?\(libwebp ([\d.]+)/', (string) shell_exec('magick -list format 2>/dev/null'), $libwebp);
emit($base + ['kind' => 'source', 'width' => $size[0], 'height' => $size[1], 'icc' => wand($source)->getImageProfiles('icc', false) !== [], 'imagemagick' => $versions, 'libwebp' => $libwebp[1] ?? null, 'craft' => Craft::$app->getVersion()]);

foreach (widths($size[0]) as $width) {
    [$image] = scaled($path, $width);
    $stem = pathinfo($name, PATHINFO_FILENAME) . "-{$width}";

    foreach (QUALITIES as $quality) {
        $row = null;
        foreach ([false, true] as $sharp) {
            if ($row === null || !$row['lossless']) {
                $file = "{$stem}-q{$quality}" . ($sharp ? '-sharp' : '') . '.webp';
                $ms = webp($image, $quality, $sharp, "{$out}/{$file}");
                $row = ['file' => $file, 'bytes' => filesize("{$out}/{$file}"), 'ms' => $ms] + webpHead("{$out}/{$file}");
            }
            emit($base + ['kind' => 'webp', 'width' => $width, 'q' => $quality, 'sharp' => $sharp] + $row);
        }
        if ($quality === 100) {
            emit($base + ['kind' => 'reference', 'width' => $width, 'height' => $image->getHeight(), 'file' => $row['file']]);
        }
    }

    if ($class === 'graphic') {
        $file = "{$stem}-own." . strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $image->saveAs("{$out}/{$file}");
        emit($base + ['kind' => 'own', 'width' => $width, 'format' => 'PNG', 'file' => $file, 'bytes' => filesize("{$out}/{$file}")]);
    } else {
        foreach (JPEG_QUALITIES as $quality) {
            $file = "{$stem}-own-q{$quality}.jpg";
            $image->setQuality($quality);
            $image->saveAs("{$out}/{$file}");
            emit($base + ['kind' => 'own', 'width' => $width, 'format' => "JPEG q{$quality}", 'file' => $file, 'bytes' => filesize("{$out}/{$file}")]);
        }
    }
}
