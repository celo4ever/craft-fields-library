<?php

namespace celo4ever\fieldslibrary\brand;

/**
 * A schema-1 Brand's Project Config map turned into schema 2 (docs/specs/BRAND-TOKENS.md §2), drawing the same: every
 * colour group's ten stops written out (ColorScale), the gradient's ends as their 500 stops, the fonts as a list (a
 * secondary font that was off is left out, since nothing drew with it, and the styles that named it take the
 * principal one, as they rendered), the type scale as text styles each with its font's letter spacing in em, the
 * spacing and radius as lists. The text marks and the Figma foundations are kept as they are. Its v1 defaults are
 * frozen here: a key missing from a stored schema-1 map took them. Pure.
 *
 * @internal
 */
final class BrandUpgrade
{
    // The schema-1 defaults of what a stored map could leave out (BrandModel::defaults() of plugin schema 2.14.0).
    private const V1_COLORS = ['primary' => ['#5558e6', 'Primary action'], 'secondary' => ['#10b981', 'Secondary action'], 'neutral' => ['#64748b', '']];

    private const V1_SLOTS = [
        'display' => [72, 700, 1.25], 'h1' => [48, 700, 1.25], 'h2' => [36, 700, 1.25], 'h3' => [24, 700, 1.25],
        'body-lg' => [18, 400, 1.6], 'body-md' => [16, 400, 1.6], 'body-sm' => [14, 400, 1.6], 'caption' => [12, 400, 1.6],
    ];

    private const V1_TRACKING = ['principal' => '-0.02em', 'secondary' => '0em'];

    private const V1_SPACING = ['base' => '4px', 'xs' => '4px', 'sm' => '8px', 'md' => '16px', 'lg' => '32px', 'xl' => '64px', '2xl' => '128px'];

    private const V1_RADIUS = ['sm' => '0px', 'md' => '0px', 'lg' => '0px', 'full' => '9999px'];

    private const V1_LAYOUT = ['sectionPy' => '80px', 'sectionPx' => '24px', 'sectionMax' => '1280px'];

    private const ROOT_PX = 16;

    // Pre:  $config is a fieldsLibrary.brand map of schema 1 (no 'schema' key), as Project Config or a Brand file
    //       fields-library-brand@1 holds it
    // Post: returns the same Brand as a schema-2 map (BrandModel::toConfig()'s shape), drawing the same CSS values
    public static function config(array $config): array
    {
        $colors = self::map($config['colors'] ?? null);
        $fonts = self::map($config['fonts'] ?? null);
        $secondaryFont = self::map($fonts['secondary'] ?? null);
        $secondaryOn = self::on($secondaryFont, 'enabled', false);

        $groups = [];
        $stops = [];
        $add = static function (string $slug, string $name, string $role, bool $enabled, mixed $hex) use (&$groups, &$stops): void {
            $groups[$slug] = ['enabled' => $enabled, 'name' => $name, 'role' => $role, 'sortOrder' => count($groups)];
            // A hex that is no colour drew no scale: its stops keep the text, which the CSS leaves out and the validator
            // refuses, as schema 1 did.
            $scale = ColorScale::generate(is_string($hex) ? $hex : '');
            foreach (BrandNames::STOPS as $stop) {
                $stops["{$slug}-{$stop}"] = ['group' => $slug, 'hex' => $scale[$stop] ?? (is_scalar($hex) ? (string) $hex : ''), 'sortOrder' => count($stops)];
            }
        };
        foreach (self::V1_COLORS as $slug => [$hex, $role]) {
            $stored = self::map($colors[$slug] ?? null);
            $enabled = $slug !== 'secondary' || self::on($stored, 'enabled', false);
            $add($slug, ucfirst($slug), is_string($stored['role'] ?? null) ? $stored['role'] : $role, $enabled, $stored['hex'] ?? $hex);
        }
        $extras = array_filter(self::map($colors['extra'] ?? null), 'is_array');
        uasort($extras, static fn (array $a, array $b): int => [(int) ($a['sortOrder'] ?? 0), (string) ($a['name'] ?? '')] <=> [(int) ($b['sortOrder'] ?? 0), (string) ($b['name'] ?? '')]);
        foreach ($extras as $extra) {
            $slug = (string) ($extra['slug'] ?? '');
            if ($slug !== '' && !isset($groups[$slug])) {
                $add($slug, (string) ($extra['name'] ?? $slug), '', true, $extra['hex'] ?? null);
            }
        }

        $gradient = self::map($config['gradient'] ?? null);
        // A gradient end was a colour role, drawn by its 500 stop; a stored null stays no end.
        $end = static function (string $key, string $default) use ($gradient): ?string {
            $role = array_key_exists($key, $gradient) ? $gradient[$key] : $default;

            return in_array($role, ['primary', 'secondary'], true) ? "{$role}-500" : null;
        };

        $fontList = ['principal' => self::font(self::map($fonts['principal'] ?? null), 0)];
        if ($secondaryOn) {
            $fontList['secondary'] = self::font($secondaryFont, 1);
        }
        $tracking = [
            'principal' => self::text(self::map($fonts['principal'] ?? null)['tracking'] ?? self::V1_TRACKING['principal']),
            'secondary' => self::text($secondaryFont['tracking'] ?? self::V1_TRACKING['secondary']),
        ];

        $typeScale = self::map($config['typeScale'] ?? null);
        $styles = [];
        foreach (self::V1_SLOTS as $slot => [$size, $weight, $lineHeight]) {
            $role = self::map($typeScale[$slot] ?? null);
            $font = ($role['family'] ?? null) === 'secondary' && $secondaryOn ? 'secondary' : 'principal';
            $px = self::number($role['size'] ?? null, $size);
            $styles[$slot] = [
                'font' => $font,
                'letterSpacings' => ['base' => self::em($tracking[$font], $px)],
                'lineHeights' => ['base' => self::number($role['lineHeight'] ?? null, $lineHeight)],
                'name' => BrandNames::TEXT_STYLE_NAMES[$slot],
                'sizes' => ['base' => $px],
                'sortOrder' => count($styles),
                'weight' => (int) self::number($role['weight'] ?? null, $weight),
            ];
        }

        $marks = self::map($config['marks'] ?? null);
        foreach ($marks as $uid => $mark) {
            if (is_array($mark) && ($mark['font'] ?? null) === 'secondary' && !$secondaryOn) {
                unset($marks[$uid]['font']);
            }
        }

        return array_filter([
            'colorGroups' => $groups,
            'colors' => $stops,
            'fonts' => $fontList,
            'gradient' => [
                'enabled' => self::on($gradient, 'enabled', false),
                'from' => $end('from', 'primary'),
                'to' => $end('to', 'secondary'),
            ],
            'layout' => self::lengths(self::map($config['layout'] ?? null), self::V1_LAYOUT),
            'marks' => $marks,
            'radius' => self::list(self::lengths(self::map($config['radius'] ?? null), self::V1_RADIUS)),
            'schema' => BrandModel::SCHEMA,
            'spacing' => self::list(self::lengths(self::map($config['spacing'] ?? null), self::V1_SPACING)),
            'textStyles' => $styles,
            'uid' => $config['uid'] ?? null,
        ], static fn (mixed $v): bool => $v !== null && $v !== []) + (isset($config['figma']) ? ['figma' => $config['figma']] : []);
    }

    // Pre:  $tracking is a schema-1 font letter spacing (normal, 0, or a number with em, rem or px; '' is normal);
    //       $size the text style's size in px
    // Post: returns it in em: normal and 0 as 0, px divided by the size, rem by the size over 16; an unreadable one 0
    public static function em(string $tracking, int|float $size): int|float
    {
        if (preg_match('/^(-?(?:\d+(?:\.\d+)?|\.\d+))(em|rem|px)$/D', trim($tracking), $m) !== 1 || $size <= 0) {
            return 0;
        }
        $n = (float) $m[1];
        $em = match ($m[2]) {
            'em' => $n,
            'rem' => $n * self::ROOT_PX / $size,
            default => $n / $size,
        };
        $em = round($em, 6);

        return floor($em) === $em ? (int) $em : $em;
    }

    // Pre:  $stored is a schema-1 font map; $order its place
    // Post: returns its schema-2 map: family, source, url, assetUid, fallback and sortOrder, no letter spacing
    private static function font(array $stored, int $order): array
    {
        return [
            'assetUid' => $stored['assetUid'] ?? null,
            'fallback' => $stored['fallback'] ?? null,
            'family' => self::text($stored['family'] ?? 'Inter'),
            'sortOrder' => $order,
            'source' => self::text($stored['source'] ?? 'google'),
            'url' => self::text($stored['url'] ?? ''),
        ];
    }

    // Pre:  $defaults maps key => length
    // Post: returns key => the stored length, or its default, in $defaults' order
    private static function lengths(array $stored, array $defaults): array
    {
        $lengths = [];
        foreach ($defaults as $key => $default) {
            $lengths[$key] = array_key_exists($key, $stored) ? self::text($stored[$key]) : $default;
        }

        return $lengths;
    }

    // Pre:  $values maps slug => length
    // Post: returns slug => {value, sortOrder}, in order
    private static function list(array $values): array
    {
        $list = [];
        foreach ($values as $slug => $value) {
            $list[(string) $slug] = ['sortOrder' => count($list), 'value' => $value];
        }

        return $list;
    }

    // Pre:  none
    // Post: returns $value as an int when integral, a float otherwise; $fallback when not numeric
    private static function number(mixed $value, int|float $fallback): int|float
    {
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
            return $fallback;
        }
        $n = (float) $value;

        return floor($n) === $n ? (int) $n : $n;
    }

    // Pre:  none
    // Post: returns the toggle at $key as schema 1 read it (any stored value cast to a bool, a 1 or 0 included), or
    //       $default when the key is missing
    private static function on(array $map, string $key, bool $default): bool
    {
        return array_key_exists($key, $map) ? (bool) $map[$key] : $default;
    }

    // Pre:  none
    // Post: returns $value when it is an array, else []
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    // Pre:  none
    // Post: returns $value as a string ('' for null or a non-scalar)
    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
