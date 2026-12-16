<?php

namespace celo4ever\fieldslibrary\brand;

/**
 * The brand fonts a page loads (docs/specs/P4-BRAND.md §6, BR4): the list the editor bootstrap sends
 * (brand.fonts) and the <link> tags fl.brandFonts() prints, both from a Brand model: one stylesheet per 'link'
 * role, then one combined Google Fonts request; an uploaded font needs none, its @font-face is in the brand
 * CSS. Pure.
 *
 * @internal
 */
final class BrandFonts
{
    public const GOOGLE_FONTS = 'https://fonts.googleapis.com/css2';

    // The weights the site layout loads for a Google font.
    public const GOOGLE_WEIGHTS = '400;500;600;700';

    // The optical size axis of every Google family that has one (scripts/build-font-axes.mjs).
    public const AXES_FILE = __DIR__ . '/font-axes.json';

    // Pre:  $model is a Brand model
    // Post: returns {slug, family, source, href} for each font with a family: href is the font's own Google css2
    //       URL, its stylesheet URL ('link'; null when empty) or null ('upload')
    public static function list(array $model): array
    {
        $fonts = [];
        foreach ($model['fonts'] as $font) {
            $family = trim($font['family']);
            if ($family === '') {
                continue;
            }
            $href = match ($font['source']) {
                'link' => trim($font['url']) === '' ? null : trim($font['url']),
                'upload' => null,
                default => self::GOOGLE_FONTS . '?' . self::googleFamily($family) . '&display=swap',
            };
            $fonts[] = ['slug' => $font['slug'], 'family' => $family, 'source' => $font['source'], 'href' => $href];
        }

        return $fonts;
    }

    // Pre:  $model is a Brand model
    // Post: returns the fonts the Brand draws with, in its order: each text style's (BrandModel::styleFont()) and each
    //       mark's
    public static function used(array $model): array
    {
        $slugs = [];
        foreach ($model['textStyles'] as $style) {
            $slugs[BrandModel::styleFont($model, $style)['slug'] ?? ''] = true;
        }
        foreach ($model['marks'] ?? [] as $mark) {
            $slugs[(string) $mark['font']] = true;
        }

        return array_values(array_filter($model['fonts'], static fn (array $font): bool => isset($slugs[$font['slug']])));
    }

    // Pre:  $model is a Brand model
    // Post: returns the family of each font the Brand draws with (used()) that loads from a URL, once each, in order: a
    //       Google family, a stylesheet's ('link' with a URL) or an uploaded file's ('upload' with an asset). A family
    //       set without either is a system one or none, which no page loads and no face declares
    public static function families(array $model): array
    {
        $families = [];
        foreach (self::used($model) as $font) {
            $loads = match ($font['source']) {
                'link' => trim($font['url']) !== '',
                'upload' => $font['assetUid'] !== null,
                default => true,
            };
            if ($loads && trim($font['family']) !== '') {
                $families[trim($font['family'])] = true;
            }
        }

        return array_keys($families);
    }

    // Pre:  $model is a Brand model
    // Post: returns the <meta name="fl-fonts"> of the pages Verify measures, its content families() as a JSON array: a
    //       page cannot tell a cross-origin font stylesheet that failed from one that loaded, so it is told which
    //       families must have a face (fidelity.js unloadedIn())
    public static function declaration(array $model): string
    {
        return '<meta name="fl-fonts" content="' . self::attr(json_encode(self::families($model), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) . '">';
    }

    // Pre:  $model is a Brand model
    // Post: returns family => the weights its text styles and marks draw a Google family at that GOOGLE_WEIGHTS lacks
    //       (a 200 lead, a 900 display), ascending, for the families that have any
    public static function extraWeights(array $model): array
    {
        $base = array_map('intval', explode(';', self::GOOGLE_WEIGHTS));
        $google = [];
        foreach ($model['fonts'] as $font) {
            if (($font['source'] ?? 'google') === 'google' && trim($font['family']) !== '') {
                $google[$font['slug']] = trim($font['family']);
            }
        }
        $extra = [];
        $add = static function (?string $slug, mixed $weight) use ($google, $base, &$extra): void {
            if ($slug !== null && isset($google[$slug]) && is_numeric($weight) && !in_array((int) $weight, $base, true)) {
                $extra[$google[$slug]][(int) $weight] = true;
            }
        };
        foreach ($model['textStyles'] as $style) {
            $add(BrandModel::styleFont($model, $style)['slug'] ?? null, $style['weight'] ?? null);
        }
        foreach ($model['marks'] ?? [] as $mark) {
            $add(is_string($mark['font'] ?? null) ? $mark['font'] : null, $mark['weight'] ?? null);
        }

        return array_map(static function (array $weights): array {
            $list = array_keys($weights);
            sort($list);

            return $list;
        }, $extra);
    }

    // Pre:  $model is a Brand model
    // Post: returns the HTML of the tags of the fonts the Brand draws with (used()), one per line: a stylesheet <link>
    //       per 'link' font with a URL, in order, then, when any loads from Google, the two preconnects, one stylesheet
    //       for every distinct Google family at GOOGLE_WEIGHTS, and one more per family its styles draw at another
    //       weight (extraWeights()), on its own, since Google refuses a whole request that asks a family for a weight
    //       it lacks; '' when nothing loads; attribute values are HTML-escaped
    public static function tags(array $model): string
    {
        $tags = [];
        $google = [];
        foreach (self::list(['fonts' => self::used($model)]) as $font) {
            if ($font['source'] === 'link' && $font['href'] !== null) {
                $tags[] = '<link rel="stylesheet" href="' . self::attr($font['href']) . '">';
            } elseif ($font['source'] === 'google') {
                $google[] = $font['family'];
            }
        }
        if ($google !== []) {
            $query = implode('&', array_map(self::googleFamily(...), array_values(array_unique($google))));
            $tags[] = '<link rel="preconnect" href="https://fonts.googleapis.com">';
            $tags[] = '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
            $tags[] = '<link rel="stylesheet" href="' . self::attr(self::GOOGLE_FONTS . '?' . $query . '&display=swap') . '">';
            foreach (self::extraWeights($model) as $family => $weights) {
                if (in_array($family, $google, true)) {
                    $tags[] = '<link rel="stylesheet" href="' . self::attr(self::GOOGLE_FONTS . '?' . self::googleFamily($family, implode(';', $weights)) . '&display=swap') . '">';
                }
            }
        }

        return implode("\n", $tags);
    }

    // Pre:  $family is a font family name; $weights ';'-separated ascending weights
    // Post: returns its css2 'family=' query part with $weights, spaces as '+'; a family with an optical size
    //       axis (font-axes.json) asks for its whole range with each weight, so the browser sizes it optically as
    //       Figma draws it, where Google would serve the static instance at the axis's default
    private static function googleFamily(string $family, string $weights = self::GOOGLE_WEIGHTS): string
    {
        $name = 'family=' . str_replace(' ', '+', $family);
        $opsz = self::axes()[$family] ?? null;
        if (!is_array($opsz) || count($opsz) !== 2) {
            return "{$name}:wght@" . $weights;
        }
        $range = self::number($opsz[0]) . '..' . self::number($opsz[1]);

        return "{$name}:opsz,wght@" . implode(';', array_map(static fn (string $weight): string => "{$range},{$weight}", explode(';', $weights)));
    }

    // Pre:  none
    // Post: returns font-axes.json's fonts, family => [min, max] of its opsz axis, read once; [] when the file is
    //       missing or unreadable
    private static function axes(): array
    {
        static $axes = null;
        if ($axes === null) {
            $decoded = is_file(self::AXES_FILE) ? json_decode((string) file_get_contents(self::AXES_FILE), true) : null;
            $axes = is_array($decoded) && is_array($decoded['fonts'] ?? null) ? $decoded['fonts'] : [];
        }

        return $axes;
    }

    // Pre:  $value is an axis bound
    // Post: returns it as css2 writes it: 9, 7.5
    private static function number(int|float $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    // Pre:  none
    // Post: returns $value escaped for a double-quoted HTML attribute
    private static function attr(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
