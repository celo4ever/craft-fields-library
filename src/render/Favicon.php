<?php

namespace celo4ever\fieldslibrary\render;

// The site's icons, from the Company global's Favicon (fl_company.fl_favicon), which fl.favicon() prints in the site
// layout's <head>; SEOmatic prints none. An SVG scales to every size, and an ICO holds its own sizes, so each is the tab
// icon alone. Another image is a 32 px PNG tab icon and the 180 px home-screen icon iOS asks for, each a square
// transform of it, so one upload of at least 180 px gives both.
/** @internal */
final class Favicon
{
    public const GLOBAL_SET = 'fl_company';

    public const FIELD = 'fl_favicon';

    // Images printed as they are, the tab icon alone: an SVG scales, an ICO holds its sizes (Craft transforms neither).
    private const AS_IS = ['image/svg+xml', 'image/x-icon', 'image/vnd.microsoft.icon'];

    // [size, rel, sizes attribute] of the raster icons, in the order they print.
    private const RASTER = [[32, 'icon', '32x32'], [180, 'apple-touch-icon', '180x180']];

    // Pre:  $mime and $url are the favicon asset's; $png(int $size) returns the URL of a square PNG transform of that size,
    //       or null when it has none
    // Post: returns the link tags, one per line: an SVG's or an ICO's tab icon, or another image's tab and home-screen
    //       icons (the file itself where a transform has no URL); '' without a URL
    public static function tags(string $mime, string $url, \Closure $png): string
    {
        if ($url === '') {
            return '';
        }
        if (in_array($mime, self::AS_IS, true)) {
            return '<link rel="icon" type="' . self::escape($mime) . '" href="' . self::escape($url) . '">';
        }
        $tags = [];
        foreach (self::RASTER as [$size, $rel, $sizes]) {
            $href = $png($size) ?? $url;
            $type = $rel === 'icon' ? ' type="' . ($href === $url ? self::escape($mime) : 'image/png') . '"' : '';
            $tags[] = '<link rel="' . $rel . '"' . $type . ' sizes="' . $sizes . '" href="' . self::escape($href) . '">';
        }

        return implode("\n", $tags);
    }

    // Pre:  none
    // Post: returns $value escaped for an HTML attribute
    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
