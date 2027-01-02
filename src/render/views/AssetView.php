<?php

namespace celo4ever\fieldslibrary\render\views;

use celo4ever\fieldslibrary\render\SlotWidths;

// A resolved 'asset' prop (docs/specs/P3-CONTRACTS.md §3.2). Site mode builds it from a Craft Asset (or a
// preset sample asset); preview mode may also build it from a placeholder map. 'alt' is the asset's alt,
// else its title. 'ownAlt' and 'title' are the two apart, for the templates that read one of them only
// (entries, feature). SVG assets carry a loader for their
// sanitized markup, so the image fragment can inline them with the node classes applied (fix K5).
// neutral() is the preview's stand-in for a sample asset that is not there (P4-CONTRACTS §0.2.11, MAN5).
//
// An image asset Craft transforms carries its transform (docs/specs/PERFORMANCE.md, Images): srcset() delivers it at
// the widths() of its own width, cut to its slot's when the <img> has one, src() at SRC_WIDTH, backgroundUrl() at its
// widest. SVGs (inlined), GIFs (they may be animated), videos and assets without a width keep their own file; a video
// also carries the renditions beside it as its sources (media\VideoSources, docs/specs/PERFORMANCE.md, Videos).
/** @internal */
final class AssetView
{
    public const SVG_MIME = 'image/svg+xml';

    public const GIF_MIME = 'image/gif';

    // The steps of an image's srcset, and the one its <img> src loads where the browser reads no srcset. 3840 is a
    // 1920 px slot on a 2x screen.
    public const WIDTHS = [480, 768, 1024, 1440, 1920, 2560, 2880, 3840];

    // A step above this share of an image's own width gives way to that width: a resample by a factor near 1 softens
    // every edge without saving much (docs/specs/PERFORMANCE.md §4).
    public const NEAR = 0.9;

    // The WebP quality of a JPEG, a photo, and of any other image: the lowest that keeps every image of its class over
    // SSIMULACRA2 85 with sharp YUV (SharpYuv), measured on the corpus of docs/specs/PERFORMANCE.md §4.
    public const QUALITY_PHOTO = 95;

    public const QUALITY = 98;

    public const SRC_WIDTH = 1024;

    public const NEUTRAL_WIDTH = 1200;

    public const NEUTRAL_HEIGHT = 800;

    // A flat grey 3:2 frame with a centred picture glyph, drawn on a 1200 × 800 canvas.
    private const NEUTRAL_SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="800" viewBox="0 0 1200 800">'
        . '<rect width="1200" height="800" fill="#e4e4e7"/>'
        . '<g fill="none" stroke="#a1a1aa" stroke-width="16" stroke-linejoin="round">'
        . '<rect x="500" y="320" width="200" height="160" rx="16"/>'
        . '<path d="M516 456l60-64 44 44 28-28 36 48"/>'
        . '</g>'
        . '<circle cx="652" cy="364" r="16" fill="#a1a1aa"/>'
        . '</svg>';

    // The plugin's own sample pictures, a landscape each (picture()): [sky top, sky bottom, sun, three hills from far
    // to near, sun x]. A palette and a sun of its own per scene, so the slides of a carousel read apart; 1 to 5 are
    // day scenes, 6 to 9 dusk ones, for an image with light text over it.
    private const PICTURES = [
        ['#c9daf4', '#eef3fb', '#ffffff', '#9db6e3', '#6f8fcd', '#4a6db3', 860],
        ['#cde9df', '#f0f8f4', '#ffffff', '#98ccb6', '#67ae92', '#3f8a6f', 320],
        ['#f6d9c4', '#fcf1e8', '#fff8ee', '#eab896', '#d48e66', '#b46b45', 640],
        ['#dcd5f2', '#f3f0fb', '#ffffff', '#b8abe3', '#8f7fd0', '#6a5ab4', 980],
        ['#d6dee7', '#f1f4f7', '#ffffff', '#aab7c6', '#7f8fa3', '#5a6a7f', 440],
        ['#1e2a4a', '#3b4f7d', '#f2e9d0', '#33497a', '#26385f', '#192744', 860],
        ['#16323a', '#2f5d63', '#e8f1ea', '#2b5157', '#1f3f45', '#132b30', 320],
        ['#2e1f3d', '#5a3f6e', '#f4e3d7', '#4b3560', '#38264a', '#241833', 640],
        ['#23272f', '#454d5c', '#eef1f5', '#3a414e', '#2b313c', '#1c2028', 980],
    ];

    // The plugin's own line icons (glyph()), drawn on a 24-unit grid; the viewBox leaves a margin around them, so a
    // round background keeps air around the icon.
    private const GLYPHS = [
        'bolt' => '<path d="M13 2L4 14h7l-1 8 9-12h-7l1-8z"/>',
        'shield' => '<path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6l7-3z"/><path d="M9 12l2 2 4-4"/>',
        'chart' => '<path d="M4 20h16"/><path d="M7 16v-4"/><path d="M12 16V8"/><path d="M17 16V5"/>',
        'chat' => '<path d="M5 5h14a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1h-8l-4 3v-3H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z"/>',
        'link' => '<path d="M10 14a4 4 0 0 0 5.66 0l3-3a4 4 0 0 0-5.66-5.66l-1 1"/><path d="M14 10a4 4 0 0 0-5.66 0l-3 3a4 4 0 0 0 5.66 5.66l1-1"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'sparkle' => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3z"/><path d="M19 15l.7 2.3L22 18l-2.3.7L19 21l-.7-2.3L16 18l2.3-.7L19 15z"/>',
    ];

    private ?string $svg = null;

    /** @var array<int, ?string> width => the URL of the asset's transform at that width (null when it has none) */
    private array $transformed = [];

    // Pre:  $svgLoader, when given, returns the asset's inline SVG markup ('' when unavailable); $alt is
    //       $ownAlt ?? $title for an asset; $transform, when given, maps a width to the URL of the asset's
    //       transform at that width, or to null when it has none; $sources is a video's, as VideoSources::of() gives them
    // Post: the view holds the values unchanged
    public function __construct(
        public readonly string $url,
        public readonly ?string $alt = null,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly string $kind = 'image',
        public readonly bool $isSvg = false,
        public readonly ?object $element = null,
        private readonly ?\Closure $svgLoader = null,
        public readonly ?string $uid = null,
        public readonly ?string $ownAlt = null,
        public readonly ?string $title = null,
        private readonly ?\Closure $transform = null,
        public readonly array $sources = [],
    ) {
    }

    // Pre:  $asset exposes Craft Asset's API: getUrl(), alt, title, getWidth()/width, getHeight()/height,
    //       kind, getMimeType()/mimeType, uid; $svgLoader maps the asset to its inline SVG markup; $transforms
    //       maps the asset and a width to the URL of its transform at that width, or to null when it has none;
    //       $videos maps a video asset to its size and sources (VideoSources::of())
    // Post: returns the view of $asset; an asset without a URL still yields a view (its url is ''), so an
    //       inline SVG from a volume without public URLs keeps rendering; only an image (kind 'image') with a
    //       width that is neither an SVG nor a GIF takes the transform; a video (kind 'video') takes its sources, and
    //       its size from its file where Craft records none (it never does for an uploaded video)
    public static function fromElement(object $asset, ?\Closure $svgLoader = null, ?\Closure $transforms = null, ?\Closure $videos = null): self
    {
        $url = (string) (method_exists($asset, 'getUrl') ? $asset->getUrl() : '');
        $ownAlt = self::read($asset, 'alt');
        $title = self::read($asset, 'title');
        $filename = self::read($asset, 'filename');
        $fallbackTitle = self::isFilenameTitle(
            $title === null ? null : (string) $title,
            $filename === null ? null : (string) $filename,
            $url,
        ) ? null : $title;
        $alt = ($ownAlt !== null && trim((string) $ownAlt) !== '') ? $ownAlt : $fallbackTitle;
        $mime = self::read($asset, 'mimeType');
        $isSvg = $mime === self::SVG_MIME;
        $kind = (string) (self::read($asset, 'kind') ?? 'image');
        $width = self::int(self::read($asset, 'width'));
        $transformed = $transforms !== null && $kind === 'image' && !$isSvg && $mime !== self::GIF_MIME && $width !== null;
        $video = $videos !== null && $kind === 'video' ? $videos($asset) : null;

        return new self(
            $url,
            $alt === null ? null : (string) $alt,
            $width ?? $video['width'] ?? null,
            self::int(self::read($asset, 'height')) ?? $video['height'] ?? null,
            $kind,
            $isSvg,
            $asset,
            $isSvg && $svgLoader !== null ? static fn (): string => (string) $svgLoader($asset) : null,
            self::read($asset, 'uid') === null ? null : (string) self::read($asset, 'uid'),
            $ownAlt === null ? null : (string) $ownAlt,
            $title === null ? null : (string) $title,
            $transformed ? static fn (int $width): ?string => $transforms($asset, $width) : null,
            $video['sources'] ?? [],
        );
    }

    // Pre:  $title is Craft's asset title, $filename the stored filename (if exposed), $url the asset URL
    // Post: returns true when $title is merely the humanized filename stem (e.g. "What youll get service Image Item2"
    //       for "what-youll-get-serviceImageItem2.webp"), so raw filenames never leak into public alt attributes
    public static function isFilenameTitle(?string $title, ?string $filename, string $url = ''): bool
    {
        if ($title === null || trim($title) === '') {
            return false;
        }
        $norm = static fn (string $s): string => (string) preg_replace('/[^a-z0-9]+/', '', strtolower($s));
        $normalizedTitle = $norm($title);
        if ($normalizedTitle === '') {
            return false;
        }
        $source = $filename !== null && trim($filename) !== ''
            ? $filename
            : (string) basename((string) parse_url($url, PHP_URL_PATH));
        $stem = pathinfo(rawurldecode($source), PATHINFO_FILENAME);

        return $stem !== '' && $norm($stem) === $normalizedTitle;
    }

    // Pre:  none
    // Post: returns the plugin's own line icon $name (a key of GLYPHS: bolt, shield, chart, chat, link, clock, sparkle) as an SVG drawn
    //       inline (isSvg, its markup from svgMarkup()) in currentColor, so it takes its element's text colour; its
    //       url the same drawing as a data URI; with $alt (also as ownAlt); null for an unknown name
    public static function glyph(string $name, ?string $alt = null): ?self
    {
        $paths = self::GLYPHS[$name] ?? null;
        if ($paths === null) {
            return null;
        }
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="-5 -5 34 34" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">' . $paths . '</svg>';

        return new self('data:image/svg+xml,' . rawurlencode($svg), $alt, 34, 34, isSvg: true, svgLoader: static fn (): string => $svg, ownAlt: $alt);
    }

    // Pre:  none
    // Post: returns the preview view of a placeholder: a map ['url', 'alt'?, 'width'?, 'height'?] or a URL
    //       string, a map ['picture' => n, 'alt'?], the plugin's own picture n (picture()), or ['glyph' => name,
    //       'alt'?], its own icon (glyph()); its 'alt' also as ownAlt; null for anything else, an empty URL or an
    //       unknown glyph
    public static function fromPlaceholder(mixed $value): ?self
    {
        if (is_string($value) && $value !== '') {
            return new self($value);
        }
        if (is_array($value) && is_int($value['picture'] ?? null)) {
            return self::picture($value['picture'], is_string($value['alt'] ?? null) ? $value['alt'] : null);
        }
        if (is_array($value) && is_string($value['glyph'] ?? null)) {
            return self::glyph($value['glyph'], is_string($value['alt'] ?? null) ? $value['alt'] : null);
        }
        if (!is_array($value) || !is_string($value['url'] ?? null) || $value['url'] === '') {
            return null;
        }

        $alt = is_string($value['alt'] ?? null) ? $value['alt'] : null;

        return new self(
            $value['url'],
            $alt,
            self::int($value['width'] ?? null),
            self::int($value['height'] ?? null),
            ownAlt: $alt,
        );
    }

    // Pre:  none
    // Post: returns the neutral placeholder: a grey picture as a data-URI SVG, NEUTRAL_WIDTH × NEUTRAL_HEIGHT,
    //       rendered through <img> (isSvg false, never inlined), with $alt (also as ownAlt: a placeholder's, so a
    //       link it fills is named) and no element or uid
    public static function neutral(?string $alt = null): self
    {
        return new self('data:image/svg+xml,' . rawurlencode(self::NEUTRAL_SVG), $alt, self::NEUTRAL_WIDTH, self::NEUTRAL_HEIGHT, ownAlt: $alt);
    }

    // Pre:  none
    // Post: returns the plugin's own sample picture $n (1 to 9, cycling, so 10 is 1 and 0 is 9; 6 to 9 at dusk): a landscape as a
    //       data-URI SVG, NEUTRAL_WIDTH × NEUTRAL_HEIGHT, rendered through <img> (isSvg false, never inlined), with
    //       $alt (also as ownAlt) and no element or uid; a preview's photographic image, drawn by the plugin so it
    //       needs no other host
    public static function picture(int $n, ?string $alt = null): self
    {
        $count = count(self::PICTURES);
        [$top, $bottom, $sun, $far, $mid, $near, $sunX] = self::PICTURES[(($n - 1) % $count + $count) % $count];
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="800" viewBox="0 0 1200 800">'
            . '<defs><linearGradient id="sky" x1="0" y1="0" x2="0" y2="1">'
            . "<stop offset=\"0\" stop-color=\"{$top}\"/><stop offset=\"1\" stop-color=\"{$bottom}\"/></linearGradient></defs>"
            . '<rect width="1200" height="800" fill="url(#sky)"/>'
            . "<circle cx=\"{$sunX}\" cy=\"250\" r=\"92\" fill=\"{$sun}\"/>"
            . "<path d=\"M0 560C200 470 380 470 560 540S920 600 1200 500V800H0Z\" fill=\"{$far}\"/>"
            . "<path d=\"M0 640C240 560 460 600 700 650S1020 690 1200 620V800H0Z\" fill=\"{$mid}\"/>"
            . "<path d=\"M0 720C300 670 600 700 900 740S1100 760 1200 730V800H0Z\" fill=\"{$near}\"/>"
            . '</svg>';

        return new self('data:image/svg+xml,' . rawurlencode($svg), $alt, self::NEUTRAL_WIDTH, self::NEUTRAL_HEIGHT, ownAlt: $alt);
    }

    // Pre:  none
    // Post: returns true when the asset is a video (Craft's asset kind 'video'): the image fragment renders it
    //       as <video>, a background as a video layer
    public function isVideo(): bool
    {
        return $this->kind === 'video';
    }

    // Pre:  none
    // Post: returns the asset's inline SVG markup (loaded once), or '' when the asset is not an SVG or its
    //       contents are unavailable
    public function svgMarkup(): string
    {
        if ($this->svgLoader === null) {
            return '';
        }

        return $this->svg ??= ($this->svgLoader)();
    }

    // Pre:  $width > 0 is an image's own width; $slot, when given, the widest slot it is drawn in, in px
    // Post: returns the widths its srcset delivers it at, ascending: the WIDTHS steps not above NEAR × the top, then
    //       the top, $width capped at the widest step; an image is never delivered wider than it is, and its widest
    //       entry is as wide as it is up to that cap. With $slot they end at the first width that fills it on a 2x
    //       screen (SlotWidths::DENSITY)
    public static function widths(int $width, ?float $slot = null): array
    {
        $top = min($width, max(self::WIDTHS));
        $widths = [...array_values(array_filter(self::WIDTHS, static fn (int $step): bool => $step <= $top * self::NEAR)), $top];
        foreach ($widths as $i => $step) {
            if ($slot !== null && $step >= $slot * SlotWidths::DENSITY) {
                return array_slice($widths, 0, $i + 1);
            }
        }

        return $widths;
    }

    // Pre:  $mime is an image's MIME type, null when unknown
    // Post: returns the quality its transforms are encoded at: QUALITY_PHOTO for a JPEG, else QUALITY
    public static function quality(?string $mime): int
    {
        return $mime === 'image/jpeg' ? self::QUALITY_PHOTO : self::QUALITY;
    }

    // Pre:  $slot, when given, is the widest slot the image is drawn in, in px
    // Post: returns the srcset of a transformed image, '<url> <width>w' for each of widths() joined by ', '; null when
    //       the asset has no transform or one of its widths has no URL (it is then delivered as it is)
    public function srcset(?float $slot = null): ?string
    {
        $urls = $this->ladder($slot);

        return $urls === [] ? null : implode(', ', array_map(static fn (int $width, string $url): string => "{$url} {$width}w", array_keys($urls), $urls));
    }

    // Pre:  $slot as srcset()'s
    // Post: returns the URL an <img> src loads: the srcset's widest entry not above SRC_WIDTH when srcset() has one,
    //       else the asset's own URL
    public function src(?float $slot = null): string
    {
        $urls = $this->ladder($slot);
        $widths = array_filter(array_keys($urls), static fn (int $width): bool => $width <= self::SRC_WIDTH);

        return $widths === [] ? $this->url : $urls[max($widths)];
    }

    // Pre:  none
    // Post: returns the one URL a CSS background takes: the transform at the widest of widths() when the asset has
    //       one, else the asset's own URL
    public function backgroundUrl(): string
    {
        if ($this->transform === null || $this->width === null) {
            return $this->url;
        }
        $widths = self::widths($this->width);

        return $this->transformUrl($widths[array_key_last($widths)]) ?? $this->url;
    }

    // Pre:  $slot as srcset()'s
    // Post: returns width => transform URL for every width of widths(), ascending; [] when the asset has no transform
    //       or one of them has no URL
    private function ladder(?float $slot): array
    {
        if ($this->transform === null || $this->width === null) {
            return [];
        }
        $urls = [];
        foreach (self::widths($this->width, $slot) as $width) {
            $url = $this->transformUrl($width);
            if ($url === null) {
                return [];
            }
            $urls[$width] = $url;
        }

        return $urls;
    }

    // Pre:  $this->transform is set
    // Post: returns the URL of the asset's transform at $width (asked once per width), null when it has none
    private function transformUrl(int $width): ?string
    {
        if (!array_key_exists($width, $this->transformed)) {
            $url = $this->transform === null ? null : ($this->transform)($width);
            $this->transformed[$width] = is_string($url) && $url !== '' ? $url : null;
        }

        return $this->transformed[$width];
    }

    // Pre:  none
    // Post: returns the value of $name on $asset: the public (or magic) property when there is one, else
    //       the get<Name>() getter; null when neither exists
    private static function read(object $asset, string $name): mixed
    {
        if (isset($asset->$name) || array_key_exists($name, get_object_vars($asset))) {
            return $asset->$name;
        }
        $getter = 'get' . ucfirst($name);

        return method_exists($asset, $getter) ? $asset->$getter() : null;
    }

    // Pre:  none
    // Post: returns $value as a positive int, or null when it is not a positive number
    private static function int(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
