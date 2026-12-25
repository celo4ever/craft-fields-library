<?php

namespace celo4ever\fieldslibrary\brand;

use celo4ever\fieldslibrary\figma\toolkit\Naming;
use celo4ever\fieldslibrary\helpers\Slug;
use celo4ever\fieldslibrary\helpers\StableUid;

/**
 * The Brand model, schema 2 (docs/specs/BRAND-TOKENS.md §2): the one place a site's tokens live. A model is a plain array:
 *   {schema: 2, uid,
 *    colorGroups [{slug, name, role, enabled}], colors [{slug, group, hex, name}] (every stop of a group written out;
 *      a named colour, of no group, with the name a person reads, '' for a stop),
 *    gradient {enabled, from, to} (colour slugs, or null),
 *    grounds {<tone>: {<ink>: colour}} (the Background tones, BrandGrounds),
 *    fonts [{slug, family, source, url, assetUid, fallback}],
 *    textStyles [{slug, name, font, weight, italic, case, lineHeightUnit, sizes {<bp>: px}, lineHeights {<bp>: ratio},
 *      letterSpacings {<bp>: em}}] (base required; case a CSS text-transform or font-variant-caps value, or null;
 *      lineHeightUnit 'percent' (the line height rounded to the pixel, as Figma lays it out), 'px', 'auto' (Figma's
 *      AUTO: the font's own, CSS normal, its ratio unused) or null),
 *    spacing [{slug, value, name}], radius [{slug, value, name}], layout {sectionPy, sectionPx, sectionMax},
 *    marks [] (BrandMarks), motions [] (BrandMotions: the library's, then the site's own),
 *    timing {fast, base, slow, page, easeOut, easeInOut, stagger, staggerSpan} (the motion timing, BrandTiming),
 *    pageTransition (bool: the site's pages crossfade into each other where the browser offers it, BrandCss),
 *    motionSystem {rhythm, navHover, buttonHover, titleEntrance, scrollIndicator, scrollPace, listHover, scrollReveal, viewTransition}
 *      (each an option or 'auto', BrandMotionSystem), motionValues {<value>: number or string} (only the values a site
 *      set, BrandMotionSystem::VALUES),
 *    source (the Figma file the Brand was last loaded from, FoundationsMerge: {fileKey, fileName, exportedAt,
 *      fingerprint, loadedAt, foundations (the FigmaFoundations section as loaded, without its source)}, or null)}.
 * Every list holds the library's names (BrandNames) and may hold more. Project Config stores each list keyed by slug,
 * its order as sortOrder; a schema-1 map is read through BrandUpgrade, and a map that still holds the Figma section of
 * plugin schemas below 2.16.0 (figma) has it loaded as a first load (FoundationsMerge::firstLoad()). Pure: no Craft.
 *
 * @internal
 */
final class BrandModel
{
    public const SCHEMA = 2;

    public const FONT_SOURCES = ['google', 'link', 'upload'];

    // A text style's line-height unit beside a plain ratio: Figma's percent (rounded to the pixel at the element's
    // size), px (the ratio as declared) and auto (the font's own, CSS normal).
    public const LINE_HEIGHT_UNITS = ['percent', 'px', 'auto'];

    // The breakpoints a text style may set a value at, base first (controls/breakpoints.php).
    public const BREAKPOINTS = ['base', 'sm', 'md', 'lg', 'xl'];

    // The default colour groups: slug => [name, role, on, the colour its scale is generated from]. Primary's 500 stop is
    // the default buttons' fill and the default links' text: 5.35:1 on white and 5.03:1 on neutral-50, above WCAG AA's
    // 4.5:1 (docs/specs/A11Y.md).
    private const DEFAULT_GROUPS = [
        'primary' => ['Primary', 'Primary action', true, '#5558e6'],
        'secondary' => ['Secondary', 'Secondary action', false, '#10b981'],
        'neutral' => ['Neutral', '', true, '#64748b'],
    ];

    // The library's text styles: slug => [size in px, weight, line height, letter spacing in em]. The headings are
    // bold, their lines and letters tighter the larger they are; running text keeps its natural spacing (the owner's
    // proportion, 2026-12-14). A whole number is written whole: fromConfig() reads it back as an int.
    private const DEFAULT_STYLES = [
        'display' => [72, 700, 1, -0.025], 'h1' => [48, 700, 1.08, -0.02], 'h2' => [36, 700, 1.1, -0.015], 'h3' => [24, 700, 1.15, -0.01],
        'body-lg' => [18, 400, 1.6, 0], 'body-md' => [16, 400, 1.6, 0], 'body-sm' => [14, 400, 1.6, 0], 'caption' => [12, 400, 1.6, 0],
    ];

    // The Google families the page offers before "Custom…".
    public const GOOGLE_FAMILIES = ['Inter', 'Geist', 'DM Sans', 'Playfair Display', 'Cal Sans', 'Source Serif 4'];

    // Pre:  none
    // Post: returns the uid of the Brand of a site that has none stored
    public static function defaultUid(): string
    {
        return StableUid::forPreset('brand', 'default');
    }

    // Pre:  none
    // Post: returns the Brand of a site with nothing stored at fieldsLibrary.brand (a fresh install): indigo, emerald
    //       (off) and slate (DEFAULT_GROUPS, each its ColorScale), Inter, the library's text styles with their line
    //       heights and letter spacings (DEFAULT_STYLES), a 4px spacing base, 80px/24px section padding, square corners, under defaultUid()
    public static function defaults(): array
    {
        $groups = [];
        $colors = [];
        foreach (self::DEFAULT_GROUPS as $slug => [$name, $role, $enabled, $hex]) {
            $groups[] = ['slug' => $slug, 'name' => $name, 'role' => $role, 'enabled' => $enabled];
            foreach (ColorScale::generate($hex) as $stop => $value) {
                $colors[] = ['slug' => "{$slug}-{$stop}", 'group' => $slug, 'hex' => $value, 'name' => ''];
            }
        }
        $styles = [];
        foreach (self::DEFAULT_STYLES as $slug => [$size, $weight, $lineHeight, $letterSpacing]) {
            $styles[] = [
                'slug' => $slug,
                'name' => BrandNames::TEXT_STYLE_NAMES[$slug],
                'font' => BrandNames::PRINCIPAL_FONT,
                'weight' => $weight,
                'italic' => false,
                'case' => null,
                'lineHeightUnit' => null,
                'sizes' => ['base' => $size],
                'lineHeights' => ['base' => $lineHeight],
                'letterSpacings' => ['base' => $letterSpacing],
            ];
        }
        $list = static fn (array $values): array => array_map(static fn (string $slug, string $value): array => ['slug' => $slug, 'value' => $value, 'name' => ''], array_map('strval', array_keys($values)), $values);

        return [
            'schema' => self::SCHEMA,
            'uid' => self::defaultUid(),
            'colorGroups' => $groups,
            'colors' => $colors,
            'gradient' => ['enabled' => false, 'from' => 'primary-500', 'to' => 'secondary-500'],
            'grounds' => BrandGrounds::DEFAULTS,
            'fonts' => [['slug' => BrandNames::PRINCIPAL_FONT, 'family' => 'Inter', 'source' => 'google', 'url' => '', 'assetUid' => null, 'fallback' => null]],
            'textStyles' => $styles,
            'spacing' => $list(['base' => '4px', 'xs' => '4px', 'sm' => '8px', 'md' => '16px', 'lg' => '32px', 'xl' => '64px', '2xl' => '128px']),
            // The presets' corners (docs/specs/LAYOUT.md § Surfaces and corners): fields md, cards, panels and pictures lg.
            'radius' => $list(['sm' => '4px', 'md' => '8px', 'lg' => '12px', 'full' => '9999px']),
            // The content width caps every block's content (docs/specs/LAYOUT.md); 1280 px was Tailwind's 7xl.
            'layout' => ['sectionPy' => '80px', 'sectionPx' => '24px', 'sectionMax' => '1280px'],
            'marks' => [],
            'motions' => BrandMotions::library(),
            'timing' => BrandTiming::DEFAULTS,
            // Off until a site turns it on: the motion standard's §10 turns page transitions on only once a project
            // has measured its phone's first paint with them.
            'pageTransition' => false,
            'motionSystem' => BrandMotionSystem::readChoices(null),
            'motionValues' => [],
            'source' => null,
        ];
    }

    // Pre:  $config is a fieldsLibrary.brand value (toConfig()'s shape as Project Config reads it back, or a schema-1
    //       map, which BrandUpgrade turns into it), or null or [] when nothing is stored
    // Post: returns defaults() when nothing is stored, else the model: each list ordered by sortOrder, then slug; a library name the map lacks takes its
    //       defaults() entry (a library colour group with its stops); hex lowercased with '#' (other text kept), numbers
    //       as ints when integral, toggles as bools, an unknown font source as 'google', an empty asset uid as null, a
    //       text style without a base value at a breakpoint map taking its default's; a map with a figma section and no
    //       source has the section loaded as a first load (FoundationsMerge::firstLoad())
    public static function fromConfig(?array $config): array
    {
        if ($config === null || $config === []) {
            return self::defaults();
        }
        $c = $config;
        $c = ($c['schema'] ?? null) === self::SCHEMA ? $c : BrandUpgrade::config($c);
        $model = self::withLibrary(self::read($c), self::libraryDefaults());
        $legacy = FigmaFoundations::fromConfig($c['figma'] ?? null);

        return $legacy !== null && $model['source'] === null ? FoundationsMerge::firstLoad($model, $legacy) : $model;
    }

    // Pre:  $c is a schema-2 map
    // Post: returns its model as fromConfig() describes, without filling in the library names it lacks
    private static function read(array $c): array
    {
        $uid = $c['uid'] ?? null;

        $groups = self::ordered($c['colorGroups'] ?? null, static fn (string $slug, array $g): array => [
            'slug' => $slug,
            'name' => self::str($g['name'] ?? ''),
            'role' => self::str($g['role'] ?? ''),
            'enabled' => (bool) ($g['enabled'] ?? true),
        ]);
        $colors = self::ordered($c['colors'] ?? null, static fn (string $slug, array $color): array => [
            'slug' => $slug,
            'group' => is_string($color['group'] ?? null) && $color['group'] !== '' ? $color['group'] : null,
            'hex' => self::hexOr($color['hex'] ?? null),
            'name' => self::str($color['name'] ?? ''),
        ]);
        $fonts = self::ordered($c['fonts'] ?? null, static function (string $slug, array $font): array {
            $asset = $font['assetUid'] ?? null;

            return [
                'slug' => $slug,
                'family' => self::str($font['family'] ?? ''),
                'source' => in_array($font['source'] ?? null, self::FONT_SOURCES, true) ? $font['source'] : 'google',
                'url' => self::str($font['url'] ?? ''),
                'assetUid' => is_string($asset) && $asset !== '' ? $asset : null,
                'fallback' => FontFallback::normalize($font['fallback'] ?? null),
            ];
        });
        $styles = self::ordered($c['textStyles'] ?? null, static fn (string $slug, array $style): array => [
            'slug' => $slug,
            'name' => self::str($style['name'] ?? ''),
            'font' => is_string($style['font'] ?? null) && $style['font'] !== '' ? $style['font'] : BrandNames::PRINCIPAL_FONT,
            'weight' => (int) self::number($style['weight'] ?? null, 400),
            'italic' => (bool) ($style['italic'] ?? false),
            'case' => self::slugOrNull($style['case'] ?? null),
            'lineHeightUnit' => in_array($style['lineHeightUnit'] ?? null, self::LINE_HEIGHT_UNITS, true) ? $style['lineHeightUnit'] : null,
            'sizes' => self::perBreakpoint($style['sizes'] ?? null),
            'lineHeights' => self::perBreakpoint($style['lineHeights'] ?? null),
            'letterSpacings' => self::perBreakpoint($style['letterSpacings'] ?? null),
        ]);
        $lengths = static fn (string $slug, array $entry): array => ['slug' => $slug, 'value' => self::str($entry['value'] ?? ''), 'name' => self::str($entry['name'] ?? '')];
        $gradient = self::map($c['gradient'] ?? null);
        $layout = self::map($c['layout'] ?? null);

        $model = [
            'schema' => self::SCHEMA,
            'uid' => is_string($uid) && $uid !== '' ? $uid : self::defaultUid(),
            'colorGroups' => $groups,
            'colors' => $colors,
            'gradient' => [
                'enabled' => (bool) ($gradient['enabled'] ?? false),
                'from' => self::slugOrNull($gradient['from'] ?? null),
                'to' => self::slugOrNull($gradient['to'] ?? null),
            ],
            'grounds' => BrandGrounds::read($c['grounds'] ?? null),
            'fonts' => $fonts,
            'textStyles' => $styles,
            'spacing' => self::ordered($c['spacing'] ?? null, $lengths),
            'radius' => self::ordered($c['radius'] ?? null, $lengths),
            'layout' => [
                'sectionPy' => self::str($layout['sectionPy'] ?? ''),
                'sectionPx' => self::str($layout['sectionPx'] ?? ''),
                'sectionMax' => self::str($layout['sectionMax'] ?? ''),
            ],
            'marks' => BrandMarks::fromConfig($c['marks'] ?? null),
            'motions' => BrandMotions::fromConfig($c['motions'] ?? null),
            'timing' => BrandTiming::read($c['timing'] ?? null),
            'pageTransition' => ($c['pageTransition'] ?? false) === true,
            'motionSystem' => BrandMotionSystem::readChoices($c['motionSystem'] ?? null),
            'motionValues' => BrandMotionSystem::readValues($c['motionValues'] ?? null),
            'source' => self::source($c['source'] ?? null),
        ];

        return $model;
    }

    // Pre:  none
    // Post: returns the stored source as a model's (fileKey, fileName and exportedAt strings, fingerprint and
    //       loadedAt strings or null, foundations a FigmaFoundations section without its source), or null when $stored
    //       holds no foundations
    private static function source(mixed $stored): ?array
    {
        if (!is_array($stored) || !is_array($stored['foundations'] ?? null) || $stored['foundations'] === []) {
            return null;
        }
        $head = ['fileKey' => self::str($stored['fileKey'] ?? ''), 'fileName' => Naming::oneLine(self::str($stored['fileName'] ?? '')), 'exportedAt' => Naming::oneLine(self::str($stored['exportedAt'] ?? ''))];

        return $head + [
            'fingerprint' => self::slugOrNull($stored['fingerprint'] ?? null),
            'loadedAt' => self::slugOrNull($stored['loadedAt'] ?? null),
            'foundations' => array_diff_key((array) FigmaFoundations::fromConfig(['source' => $head] + $stored['foundations']), ['source' => true]),
        ];
    }

    // Pre:  $model is a model (fromConfig(), defaults() or BrandValidator output)
    // Post: returns the fieldsLibrary.brand value, as Project Config stores it (ProjectConfigHelper::cleanupConfig():
    //       maps key-sorted naturally, empty maps left out): schema, uid, each list keyed by slug with its place as
    //       sortOrder (a property at its default left out: a colour's or length's empty name, a style's italic off, its
    //       case and line-height unit unset), the gradient, the Background tones' inks that differ from their defaults
    //       (BrandGrounds::changed(), none on a site that never edited them), the layout, the marks keyed by uid
    //       (BrandMarks::toConfig()), the timing tokens that differ from their defaults (BrandTiming::changed()),
    //       pageTransition only when it is on, the motion choices that are not auto and the motion values that differ
    //       from the rhythm's (BrandMotionSystem::changedChoices(), changedValues()),
    //       and the source when the Brand was loaded from Figma (its foundations as FigmaFoundations::toConfig() writes
    //       them)
    public static function toConfig(array $model): array
    {
        $keyed = static function (array $list, \Closure $entry): array {
            $map = [];
            foreach (array_values($list) as $i => $item) {
                $map[$item['slug']] = ['sortOrder' => $i] + $entry($item);
            }

            return $map;
        };
        $without = static fn (array $keys): \Closure => static fn (array $item): array => array_diff_key($item, array_flip($keys));
        $set = static fn (array $item): array => array_filter($item, static fn (mixed $v): bool => $v !== null && $v !== false && $v !== '');
        $source = $model['source'] ?? null;

        return self::clean([
            'schema' => self::SCHEMA,
            'uid' => $model['uid'],
            'colorGroups' => $keyed($model['colorGroups'], $without(['slug'])),
            'colors' => $keyed($model['colors'], static fn (array $color): array => $set(['group' => $color['group'], 'hex' => $color['hex'], 'name' => $color['name']])),
            'gradient' => $model['gradient'],
            'grounds' => BrandGrounds::changed($model['grounds'] ?? null),
            'fonts' => $keyed($model['fonts'], $without(['slug'])),
            'textStyles' => $keyed($model['textStyles'], static fn (array $style): array => array_diff_key($style, ['slug' => true, 'italic' => true, 'case' => true, 'lineHeightUnit' => true]) + $set(['italic' => $style['italic'], 'case' => $style['case'], 'lineHeightUnit' => $style['lineHeightUnit']])),
            'spacing' => $keyed($model['spacing'], static fn (array $entry): array => ['value' => $entry['value']] + $set(['name' => $entry['name']])),
            'radius' => $keyed($model['radius'], static fn (array $entry): array => ['value' => $entry['value']] + $set(['name' => $entry['name']])),
            'layout' => $model['layout'],
            'marks' => BrandMarks::toConfig($model['marks'] ?? []),
            'timing' => BrandTiming::changed($model['timing'] ?? null),
            'motionSystem' => BrandMotionSystem::changedChoices($model['motionSystem'] ?? null),
            'motionValues' => BrandMotionSystem::changedValues($model),
        ] + (($model['pageTransition'] ?? false) === true ? ['pageTransition' => true] : []) + (($motions = BrandMotions::toConfig($model['motions'] ?? BrandMotions::library())) === [] ? [] : ['motions' => $motions]) + ($source === null ? [] : ['source' => array_filter(array_diff_key($source, ['foundations' => true]), static fn (mixed $v): bool => $v !== null) + [
            'foundations' => array_diff_key(FigmaFoundations::toConfig(['source' => ['fileKey' => $source['fileKey'], 'fileName' => $source['fileName'], 'exportedAt' => $source['exportedAt']]] + $source['foundations']), ['source' => true]),
        ]]));
    }

    // Pre:  $model is a model
    // Post: returns the colours the CSS draws, slug => '#rrggbb', in order: those of an enabled group and those of no
    //       group; colours with an invalid hex are left out
    public static function activeColors(array $model): array
    {
        $enabled = array_column(array_filter($model['colorGroups'], static fn (array $g): bool => $g['enabled']), 'slug', 'slug');
        $colors = [];
        foreach ($model['colors'] as $color) {
            if (($color['group'] === null || isset($enabled[$color['group']])) && self::hex($color['hex']) !== null) {
                $colors[$color['slug']] = $color['hex'];
            }
        }

        return $colors;
    }

    // Pre:  $model is a model
    // Post: returns the CSS variable of the colour $slug: --fl-<slug> for a group's stop (or a colour it does not
    //       have), --fl-c-<slug> for a named colour, so a named colour's variable is never another token's (a colour
    //       «text/paragraph» beside the text style «paragraph»)
    public static function colorVar(array $model, string $slug): string
    {
        $color = self::entry($model, 'colors', $slug);

        return $color !== null && $color['group'] === null ? "--fl-c-{$slug}" : "--fl-{$slug}";
    }

    // Pre:  $model is a model
    // Post: returns the slugs of the colour groups that are on, in order
    public static function activeGroups(array $model): array
    {
        return array_column(array_values(array_filter($model['colorGroups'], static fn (array $g): bool => $g['enabled'])), 'slug');
    }

    // Pre:  $model is a model; $slug a slug of one of its lists' entries
    // Post: returns the entry of $list ('fonts', 'textStyles', 'colorGroups'…) with that slug, or null
    public static function entry(array $model, string $list, ?string $slug): ?array
    {
        foreach ($model[$list] ?? [] as $item) {
            if ($item['slug'] === $slug) {
                return $item;
            }
        }

        return null;
    }

    // Pre:  $model is a model
    // Post: returns $list's entries as slug => value ('spacing' or 'radius')
    public static function values(array $model, string $list): array
    {
        return array_column($model[$list], 'value', 'slug');
    }

    // Pre:  $model is a model; $style one of its text styles
    // Post: returns the font that style draws with: its own, else the principal one, else the first
    public static function styleFont(array $model, array $style): ?array
    {
        return self::entry($model, 'fonts', $style['font']) ?? self::entry($model, 'fonts', BrandNames::PRINCIPAL_FONT) ?? ($model['fonts'][0] ?? null);
    }

    // Pre:  none
    // Post: returns '#rrggbb' (lowercase) for a 6-digit hex with or without '#', else null
    public static function hex(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $hex = strtolower(ltrim(trim($value), '#'));

        return preg_match('/^[0-9a-f]{6}$/', $hex) === 1 ? '#' . $hex : null;
    }

    // Pre:  none
    // Post: returns the CSS-variable-safe slug of $name (Slug::kebab()), 'color' when nothing is left
    public static function slugify(string $name): string
    {
        $slug = Slug::kebab($name);

        return $slug !== '' ? $slug : 'color';
    }

    // Pre:  $taken lists slugs already in use
    // Post: returns $candidate, or $candidate-2, -3… the first that is neither a library colour group nor in $taken
    public static function uniqueSlug(string $candidate, array $taken): string
    {
        $slug = $candidate;
        for ($i = 2; in_array($slug, BrandNames::COLOR_GROUPS, true) || in_array($slug, $taken, true); $i++) {
            $slug = "{$candidate}-{$i}";
        }

        return $slug;
    }

    // Pre:  none
    // Post: returns the library part of defaults(), each list keyed by slug, to fill what a stored map lacks
    private static function libraryDefaults(): array
    {
        static $library = null;
        if ($library !== null) {
            return $library;
        }
        $d = self::defaults();
        $keyed = static fn (array $list): array => array_column($list, null, 'slug');

        return $library = [
            'colorGroups' => $keyed($d['colorGroups']),
            'colors' => $keyed($d['colors']),
            'fonts' => $keyed($d['fonts']),
            'textStyles' => $keyed($d['textStyles']),
            'spacing' => $keyed($d['spacing']),
            'radius' => $keyed($d['radius']),
            'layout' => $d['layout'],
        ];
    }

    // Pre:  $model is fromConfig()'s model; $d is libraryDefaults()
    // Post: returns $model with every library name it lacks taken from $d, appended in the library's order (a library
    //       group's stops with it), a text style missing its base size, line height or letter spacing taking its
    //       default's, and an empty layout value its default
    private static function withLibrary(array $model, array $d): array
    {
        $have = static fn (string $list): array => array_column($model[$list], null, 'slug');
        foreach (['colorGroups' => BrandNames::COLOR_GROUPS, 'fonts' => [BrandNames::PRINCIPAL_FONT], 'textStyles' => BrandNames::TEXT_STYLES, 'spacing' => BrandNames::SPACING, 'radius' => BrandNames::RADIUS] as $list => $names) {
            $present = $have($list);
            foreach ($names as $slug) {
                if (!isset($present[$slug])) {
                    $model[$list][] = $d[$list][$slug];
                }
            }
        }
        $colors = $have('colors');
        foreach (BrandNames::stops(BrandNames::COLOR_GROUPS) as $slug) {
            if (!isset($colors[$slug])) {
                $model['colors'][] = $d['colors'][$slug];
            }
        }
        foreach ($model['textStyles'] as $i => $style) {
            $default = $d['textStyles'][$style['slug']] ?? $d['textStyles']['body-md'];
            foreach (['sizes', 'lineHeights', 'letterSpacings'] as $key) {
                if (!isset($style[$key]['base'])) {
                    $model['textStyles'][$i][$key] = ['base' => $default[$key]['base']] + $style[$key];
                }
            }
        }
        foreach ($model['layout'] as $key => $value) {
            if ($value === '') {
                $model['layout'][$key] = $d['layout'][$key];
            }
        }

        return $model;
    }

    // Pre:  $stored maps slug => entry map (with sortOrder); $entry builds a model entry from a slug and its map
    // Post: returns the entries ordered by sortOrder, then slug; entries that are not maps are left out
    private static function ordered(mixed $stored, \Closure $entry): array
    {
        $rows = [];
        foreach (is_array($stored) ? $stored : [] as $slug => $item) {
            if (is_array($item) && (string) $slug !== '') {
                $rows[] = [(int) ($item['sortOrder'] ?? 0), (string) $slug, $item];
            }
        }
        usort($rows, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_map(static fn (array $row): array => $entry($row[1], $row[2]), $rows);
    }

    // Pre:  none
    // Post: returns bp => number for each breakpoint of BREAKPOINTS $value holds a number at, in BREAKPOINTS order
    private static function perBreakpoint(mixed $value): array
    {
        $values = [];
        foreach (self::BREAKPOINTS as $bp) {
            $n = is_array($value) ? ($value[$bp] ?? null) : null;
            if (is_int($n) || is_float($n) || (is_string($n) && is_numeric($n))) {
                $values[$bp] = self::number($n, 0);
            }
        }

        return $values;
    }

    // Pre:  none
    // Post: returns $value when it is a non-empty string, else null
    private static function slugOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    // Pre:  none
    // Post: returns $value when it is an array, else []
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    // Pre:  none
    // Post: returns $value with every nested map key-sorted naturally and every empty array left out, as
    //       ProjectConfigHelper::cleanupConfig() stores it
    private static function clean(array $value): array
    {
        $clean = [];
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $item = self::clean($item);
                if ($item === []) {
                    continue;
                }
            }
            $clean[$key] = $item;
        }
        ksort($clean, SORT_NATURAL);

        return $clean;
    }

    // Pre:  none
    // Post: returns $value as an int when it is integral, a float otherwise; $fallback when not numeric
    private static function number(mixed $value, int|float $fallback): int|float
    {
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
            return $fallback;
        }
        $n = (float) $value;

        return floor($n) === $n && abs($n) < PHP_INT_MAX ? (int) $n : $n;
    }

    // Pre:  none
    // Post: returns the normalized hex of $value, or $value as a string when it is not a hex colour
    private static function hexOr(mixed $value): string
    {
        return self::hex($value) ?? self::str($value);
    }

    // Pre:  none
    // Post: returns $value as a string ('' for null)
    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
