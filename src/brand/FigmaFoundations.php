<?php

namespace celo4ever\fieldslibrary\brand;

use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\toolkit\Naming;
use celo4ever\fieldslibrary\figma\translate\GradientGeometry;
use celo4ever\fieldslibrary\helpers\Slug;

/**
 * A Figma file's foundations (docs/figma/J3-FOUNDATIONS.md, docs/specs/BRAND-TOKENS.md §5) under the designer's own
 * names, so the importer maps a bound variable or text style by name, never by the nearest value. Built from a
 * figma-foundations@1 export (exported through the Figma MCP: the REST variables API needs Enterprise); loaded into
 * the Brand by FoundationsMerge, which keeps the section as loaded at the Brand's source (fieldsLibrary.brand.source,
 * the importer's declarations). Plugin schemas below 2.16.0 stored it at fieldsLibrary.brand.figma. Pure.
 *
 * Section: {source {fileKey, fileName, exportedAt}, typeCollection (its id), defaultMode (its mode id),
 *   modes {<mode id>: {name, breakpoint}},
 *   colors [{slug, name, id, hex}], sizes [{slug, name, id, values {<breakpoint>: px}}],
 *   spacing [{slug, name, id, px}], radii? [{slug, name, id, px}], contentWidth? {name, id, px},
 *   textStyles [{slug, name, family, weight, italic, lineHeight, letterSpacing, size, lineHeightUnit?, case?,
 *   lineHeights? {<breakpoint>: ratio}, letterSpacings? {<breakpoint>: em}}],
 *   marks? [{slug, name, fill? ({color, opacity?} | {gradient {angle, stops [{color, opacity, position}]}}),
 *   text? {family, weight, italic, letterSpacing, size, case?, decoration?}}],
 *   ground? {collection (its id), modes {<mode id>: tone}, inks [{slug (the ink), name, id, hex}]}}
 * radii, the content width, a text style's line-height unit ('percent' or 'px', as Figma declares it), its case and its per-mode line
 * heights and letter spacings, the text marks (docs/figma/TEXT-MARKS.md) and the ground (DESIGN-CONTRACT C22: the
 * collection named GROUND, whose modes are the Brand's Background tones and whose colour variables are the inks a
 * tone takes, BrandGrounds) are written only when the file has them,
 * so a file without them keeps the section (and the Project Config) it had before they existed.
 *
 * @internal
 */
final class FigmaFoundations
{
    public const SCHEMA = 'figma-foundations@1';

    // A type collection's mode name (lower case) => the breakpoint it applies from (DESIGN-CONTRACT §5.1).
    public const MODE_BREAKPOINTS = ['mobile' => 'base', 'phone' => 'base', 'tablet' => 'md', 'laptop' => 'lg', 'desktop' => 'lg'];

    public const BREAKPOINTS = ['base', 'md', 'lg'];

    // A Figma line-height unit => the one a text style keeps: Figma lays a percent one out rounded to the pixel, a
    // pixel one as declared.
    private const LINE_HEIGHT_UNITS = ['PERCENT' => 'percent', 'PIXELS' => 'px'];

    // A text style's Figma case => the CSS it sets: text-transform, or font-variant-caps for small capitals.
    // ORIGINAL, or no case in an older export, sets none.
    public const CASES = ['UPPER' => 'uppercase', 'LOWER' => 'lowercase', 'TITLE' => 'capitalize', 'SMALL_CAPS' => 'small-caps', 'SMALL_CAPS_FORCED' => 'all-small-caps'];

    // A mark's Figma text decoration => the CSS line it draws; NONE, or none in an older export, draws none.
    public const DECORATIONS = ['UNDERLINE' => 'underline', 'STRIKETHROUGH' => 'line-through'];

    // The name of the variable collection whose modes are the Brand's Background tones (DESIGN-CONTRACT C22): a frame's
    // explicit mode of it declares the tone of what it paints, and its colour variables, named after the inks, are the
    // ink tokens, which follow the tone in force.
    public const GROUND = 'ground';

    // The variable scope of a corner radius: a number variable scoped to it alone is a radius, not a spacing.
    private const RADIUS_SCOPE = 'CORNER_RADIUS';

    // The slug of the number variable that is the Brand's content width (DESIGN-CONTRACT §7): the max width of
    // the frame that holds a section's content, named so, never found by its value.
    public const CONTENT_WIDTH = 'content-width';

    // A font style name's word (lower case, no spaces) => its CSS weight.
    private const WEIGHTS = [
        'thin' => 100, 'hairline' => 100, 'extralight' => 200, 'ultralight' => 200, 'light' => 300,
        'regular' => 400, 'normal' => 400, 'book' => 400, 'medium' => 500,
        'semibold' => 600, 'demibold' => 600, 'bold' => 700, 'extrabold' => 800, 'ultrabold' => 800,
        'black' => 900, 'heavy' => 900,
    ];

    // Pre:  $export is a decoded figma-foundations@1 document
    // Post: returns ['figma' => the section, or null when there are errors, 'errors' => [messages]]: colours
    //       from the COLOR variables (an alias followed to its value), sizes from the FLOAT variables of the
    //       type collection (the collection the text styles' sizes are in, its modes mapped to breakpoints by
    //       MODE_BREAKPOINTS), spacing from the FLOAT variables of single-mode collections and radii from those
    //       Figma scopes to the corner radius alone (a variable without scopes, from an older export, is spacing),
    //       the content width from the one of those named CONTENT_WIDTH (an error for two),
    //       text styles with a unitless line height, an em letter spacing and their case (CASES), and the line
    //       height and letter spacing a style binds to a variable of the type collection per breakpoint (rhythm():
    //       such a variable is no size), and the ground from the collection named GROUND (ground(): its variables are
    //       no colours of the Brand); slugs are unique per kind; the section passes check()
    public static function fromExport(array $export): array
    {
        $errors = [];
        if (($export['schema'] ?? null) !== self::SCHEMA) {
            return ['figma' => null, 'errors' => ['The foundations file is not ' . self::SCHEMA . '.']];
        }
        $export = self::oneLineExport($export);
        $collections = [];
        foreach (is_array($export['collections'] ?? null) ? $export['collections'] : [] as $collection) {
            if (is_array($collection) && is_string($collection['id'] ?? null)) {
                $collections[$collection['id']] = $collection;
            }
        }
        $variables = [];
        foreach (is_array($export['variables'] ?? null) ? $export['variables'] : [] as $variable) {
            if (is_array($variable) && is_string($variable['id'] ?? null) && is_string($variable['name'] ?? null)) {
                $variables[$variable['id']] = $variable;
            }
        }
        $allStyles = array_values(array_filter(is_array($export['textStyles'] ?? null) ? $export['textStyles'] : [], static fn (mixed $s): bool => is_array($s) && is_string($s['name'] ?? null)));
        // A text style named Marks/<name> is a text mark's font, not a text style of the Brand (TextMarks).
        $isMark = static fn (array $style): bool => TextMarks::name($style['name']) !== null;
        $styles = array_values(array_filter($allStyles, static fn (array $s): bool => !$isMark($s)));
        $markTexts = array_values(array_filter($allStyles, $isMark));
        $markPaints = array_values(array_filter(is_array($export['paintStyles'] ?? null) ? $export['paintStyles'] : [], static fn (mixed $s): bool => is_array($s) && is_string($s['name'] ?? null) && $isMark($s)));

        // The type collection: the one the text styles' size variables live in.
        $typeCollection = null;
        foreach ($styles as $style) {
            $collection = $variables[$style['sizeVariable'] ?? '']['collection'] ?? null;
            if (is_string($collection)) {
                $typeCollection = $collection;
                break;
            }
        }
        $grounds = array_keys(array_filter($collections, static fn (array $c): bool => strtolower(trim((string) ($c['name'] ?? ''))) === self::GROUND));
        if (count($grounds) > 1) {
            $errors[] = 'Two variable collections are named “Ground”: keep one, whose modes are the Background tones.';
        }
        $groundCollection = $grounds[0] ?? null;
        $modes = [];
        foreach ($typeCollection === null ? [] : ($collections[$typeCollection]['modes'] ?? []) as $mode) {
            $bp = self::MODE_BREAKPOINTS[strtolower(trim((string) ($mode['name'] ?? '')))] ?? null;
            if ($bp === null && count($collections[$typeCollection]['modes']) === 1) {
                $bp = 'base';
            }
            if ($bp === null) {
                $errors[] = "The type collection's mode “{$mode['name']}” names no breakpoint (Mobile, Tablet, Laptop or Desktop).";
                continue;
            }
            $modes[(string) $mode['id']] = ['name' => (string) $mode['name'], 'breakpoint' => $bp];
        }
        // Beside a Laptop mode, the Desktop one applies from 1280 (xl), as Interpret reads the versions (J2).
        $laptop = array_filter($modes, static fn (array $mode): bool => strtolower(trim($mode['name'])) === 'laptop') !== [];
        foreach ($modes as $id => $mode) {
            if ($laptop && strtolower(trim($mode['name'])) === 'desktop') {
                $modes[$id]['breakpoint'] = 'xl';
            }
        }
        if ($typeCollection !== null && !in_array('base', array_column($modes, 'breakpoint'), true)) {
            $errors[] = 'The type collection has no Mobile mode, so phones would have no sizes.';
        }

        // A style's line height or letter spacing bound to a variable of the type collection varies per mode as its
        // size does (DESIGN-CONTRACT C4); Figma gives such a variable in px, and it is the style's, not a size.
        $rhythm = array_flip(array_filter(array_merge(array_column($styles, 'lineHeightVariable'), array_column($styles, 'letterSpacingVariable')), 'is_string'));
        $colors = [];
        $sizes = [];
        $spacing = [];
        $radii = [];
        $contentWidths = [];
        foreach ($variables as $id => $variable) {
            $collection = $collections[$variable['collection'] ?? ''] ?? null;
            $values = is_array($variable['values'] ?? null) ? $variable['values'] : [];
            if ($groundCollection !== null && ($variable['collection'] ?? null) === $groundCollection) {
                continue;
            } elseif (($variable['type'] ?? null) === 'COLOR') {
                $hex = self::hexOf(self::resolve($values[$collection['defaultModeId'] ?? ''] ?? reset($values), $variables, $collections));
                if ($hex === null) {
                    $errors[] = "The colour “{$variable['name']}” has no #rrggbb value.";
                    continue;
                }
                $colors[] = ['slug' => self::slug($variable['name']), 'name' => $variable['name'], 'id' => $id, 'hex' => $hex];
            } elseif (($variable['type'] ?? null) === 'FLOAT' && ($variable['collection'] ?? null) === $typeCollection && !isset($rhythm[$id])) {
                $byBreakpoint = [];
                foreach ($modes as $modeId => $mode) {
                    $value = self::resolve($values[$modeId] ?? null, $variables, $collections);
                    if (is_int($value) || is_float($value)) {
                        $byBreakpoint[$mode['breakpoint']] = self::number((float) $value);
                    } else {
                        $errors[] = "The size “{$variable['name']}” has no value in the mode “{$mode['name']}”.";
                    }
                }
                $sizes[] = ['slug' => self::slug($variable['name']), 'name' => $variable['name'], 'id' => $id, 'values' => self::ordered($byBreakpoint)];
            } elseif (($variable['type'] ?? null) === 'FLOAT' && count($collection['modes'] ?? []) === 1) {
                $value = self::resolve(reset($values), $variables, $collections);
                if (is_int($value) || is_float($value)) {
                    $entry = ['slug' => self::slug($variable['name']), 'name' => $variable['name'], 'id' => $id, 'px' => self::number((float) $value)];
                    // The scopes say where Figma lets a designer bind the variable: one for corners only is a radius.
                    if ($entry['slug'] === self::CONTENT_WIDTH) {
                        $contentWidths[] = ['name' => $entry['name'], 'id' => $id, 'px' => $entry['px']];
                    } elseif (is_array($variable['scopes'] ?? null) && array_values(array_unique($variable['scopes'])) === [self::RADIUS_SCOPE]) {
                        $radii[] = $entry;
                    } else {
                        $spacing[] = $entry;
                    }
                }
            }
        }

        if (count($contentWidths) > 1) {
            $errors[] = 'Two number variables are named “' . self::CONTENT_WIDTH . '”: keep one, the content width.';
        }

        $sizeSlugs = array_column($sizes, 'slug', 'id');
        $sizeValues = array_column($sizes, 'values', 'id');
        $textStyles = [];
        foreach ($styles as $style) {
            $size = (float) ($style['size'] ?? 0);
            $textStyles[] = [
                'slug' => '',
                'name' => $style['name'],
                'family' => trim((string) ($style['family'] ?? '')),
                'weight' => self::weight((string) ($style['style'] ?? '')),
                'italic' => stripos((string) ($style['style'] ?? ''), 'italic') !== false,
                'lineHeight' => self::lineHeight($style['lineHeight'] ?? null, $size),
                'letterSpacing' => self::letterSpacing($style['letterSpacing'] ?? null, $size),
                'size' => $sizeSlugs[$style['sizeVariable'] ?? ''] ?? null,
            ] + (isset(self::LINE_HEIGHT_UNITS[$style['lineHeight']['unit'] ?? '']) ? ['lineHeightUnit' => self::LINE_HEIGHT_UNITS[$style['lineHeight']['unit']]] : [])
                + (isset(self::CASES[$style['textCase'] ?? '']) ? ['case' => self::CASES[$style['textCase']]] : [])
                + self::rhythm($style, $variables, $collections, (string) $typeCollection, $modes, $sizeValues[$style['sizeVariable'] ?? ''] ?? null, $errors);
        }
        foreach (self::styleSlugs(array_column($textStyles, 'name')) as $i => $slug) {
            $textStyles[$i]['slug'] = $slug;
        }
        $marks = self::marks($markPaints, $markTexts, array_column($colors, 'slug', 'id'), $sizeSlugs, $errors);
        $ground = $groundCollection === null ? null : self::ground($collections[$groundCollection], $variables, $collections, $errors);

        foreach (['colours' => $colors, 'sizes' => $sizes, 'spacing variables' => $spacing, 'radius variables' => $radii, 'text styles' => $textStyles, 'text marks' => $marks, 'Ground inks' => $ground['inks'] ?? []] as $kind => $list) {
            foreach (array_count_values(array_column($list, 'slug')) as $slug => $count) {
                if ($slug === '' || $count > 1) {
                    $errors[] = "Two {$kind} share the name “{$slug}” once written as a CSS name: rename one in Figma.";
                }
            }
        }
        if ($errors !== []) {
            return ['figma' => null, 'errors' => $errors];
        }

        $source = is_array($export['source'] ?? null) ? $export['source'] : [];
        $figma = [
            'source' => [
                'fileKey' => (string) ($source['fileKey'] ?? ''),
                'fileName' => (string) ($source['fileName'] ?? ''),
                'exportedAt' => (string) ($source['exportedAt'] ?? ''),
            ],
            'typeCollection' => (string) $typeCollection,
            'defaultMode' => (string) ($collections[$typeCollection]['defaultModeId'] ?? ''),
            'modes' => $modes,
            'colors' => $colors,
            'sizes' => $sizes,
            'spacing' => $spacing,
        ] + ($radii === [] ? [] : ['radii' => $radii]) + ($contentWidths === [] ? [] : ['contentWidth' => $contentWidths[0]]) + [
            'textStyles' => $textStyles,
        ] + ($marks === [] ? [] : ['marks' => $marks]) + ($ground === null ? [] : ['ground' => $ground]);
        // The export copies each text style's family as Figma names it, so its family is checked as a Brand
        // file's section is.
        $errors = self::check($figma);

        return $errors === [] ? ['figma' => $figma, 'errors' => []] : ['figma' => null, 'errors' => $errors];
    }

    // Pre:  $config is a section as Project Config reads it back (toConfig()'s shape: the Brand's source.foundations, or
    //       the figma section of plugin schemas below 2.16.0), or null
    // Post: returns the section with each map as a list ordered by sortOrder then slug, or null when nothing
    //       is stored
    public static function fromConfig(mixed $config): ?array
    {
        if (!is_array($config) || $config === []) {
            return null;
        }
        $list = static function (mixed $map, \Closure $entry): array {
            $out = [];
            foreach (is_array($map) ? $map : [] as $slug => $value) {
                if (is_array($value)) {
                    $out[] = ['slug' => (string) $slug, 'order' => (int) ($value['sortOrder'] ?? 0)] + $entry($value);
                }
            }
            usort($out, static fn (array $a, array $b): int => [$a['order'], $a['slug']] <=> [$b['order'], $b['slug']]);

            return array_map(static function (array $e): array {
                unset($e['order']);

                return $e;
            }, $out);
        };
        $source = is_array($config['source'] ?? null) ? $config['source'] : [];
        $number = static fn (array $v): array => ['name' => (string) ($v['name'] ?? ''), 'id' => (string) ($v['id'] ?? ''), 'px' => self::number((float) ($v['px'] ?? 0))];
        $radii = $list($config['radii'] ?? null, $number);

        return self::oneLineSection([
            'source' => ['fileKey' => (string) ($source['fileKey'] ?? ''), 'fileName' => (string) ($source['fileName'] ?? ''), 'exportedAt' => (string) ($source['exportedAt'] ?? '')],
            'typeCollection' => (string) ($config['typeCollection'] ?? ''),
            'defaultMode' => (string) ($config['defaultMode'] ?? ''),
            'modes' => array_map(static fn (mixed $m): array => ['name' => (string) ($m['name'] ?? ''), 'breakpoint' => (string) ($m['breakpoint'] ?? 'base')], array_filter(is_array($config['modes'] ?? null) ? $config['modes'] : [], 'is_array')),
            'colors' => $list($config['colors'] ?? null, static fn (array $v): array => ['name' => (string) ($v['name'] ?? ''), 'id' => (string) ($v['id'] ?? ''), 'hex' => (string) ($v['hex'] ?? '')]),
            'sizes' => $list($config['sizes'] ?? null, static fn (array $v): array => ['name' => (string) ($v['name'] ?? ''), 'id' => (string) ($v['id'] ?? ''), 'values' => self::ordered(array_map(static fn (mixed $px): int|float => self::number((float) $px), is_array($v['values'] ?? null) ? $v['values'] : []))]),
            'spacing' => $list($config['spacing'] ?? null, $number),
        ] + ($radii === [] ? [] : ['radii' => $radii]) + (is_array($config['contentWidth'] ?? null) ? ['contentWidth' => $number($config['contentWidth'])] : []) + [
            'textStyles' => $list($config['textStyles'] ?? null, static fn (array $v): array => [
                'name' => (string) ($v['name'] ?? ''),
                'family' => (string) ($v['family'] ?? ''),
                'weight' => (int) ($v['weight'] ?? 400),
                'italic' => (bool) ($v['italic'] ?? false),
                'lineHeight' => isset($v['lineHeight']) && is_numeric($v['lineHeight']) ? self::number((float) $v['lineHeight']) : null,
                'letterSpacing' => self::number((float) ($v['letterSpacing'] ?? 0)),
                'size' => is_string($v['size'] ?? null) && $v['size'] !== '' ? $v['size'] : null,
            ] + (in_array($v['lineHeightUnit'] ?? null, self::LINE_HEIGHT_UNITS, true) ? ['lineHeightUnit' => $v['lineHeightUnit']] : [])
                + (in_array($v['case'] ?? null, self::CASES, true) ? ['case' => $v['case']] : []) + array_filter([
                'lineHeights' => self::perBreakpoint($v['lineHeights'] ?? null),
                'letterSpacings' => self::perBreakpoint($v['letterSpacings'] ?? null),
            ])),
        ] + (is_array($config['marks'] ?? null) && $config['marks'] !== [] ? ['marks' => $list($config['marks'], static fn (array $v): array => [
            'name' => (string) ($v['name'] ?? ''),
        ] + (is_array($v['fill'] ?? null) ? ['fill' => self::markFillFromConfig($v['fill'])] : [])
            + (is_array($v['text'] ?? null) ? ['text' => [
                'family' => (string) ($v['text']['family'] ?? ''),
                'weight' => (int) ($v['text']['weight'] ?? 400),
                'italic' => (bool) ($v['text']['italic'] ?? false),
                'letterSpacing' => self::number((float) ($v['text']['letterSpacing'] ?? 0)),
                'size' => is_string($v['text']['size'] ?? null) && $v['text']['size'] !== '' ? $v['text']['size'] : null,
            ] + (in_array($v['text']['case'] ?? null, self::CASES, true) ? ['case' => $v['text']['case']] : [])
                + (in_array($v['text']['decoration'] ?? null, self::DECORATIONS, true) ? ['decoration' => $v['text']['decoration']] : [])] : []))] : [])
            + (is_array($config['ground'] ?? null) ? ['ground' => [
                'collection' => (string) ($config['ground']['collection'] ?? ''),
                'modes' => array_map('strval', array_filter(is_array($config['ground']['modes'] ?? null) ? $config['ground']['modes'] : [], 'is_scalar')),
                'inks' => $list($config['ground']['inks'] ?? null, static fn (array $v): array => ['name' => (string) ($v['name'] ?? ''), 'id' => (string) ($v['id'] ?? ''), 'hex' => (string) ($v['hex'] ?? '')]),
            ]] : []));
    }

    // Pre:  $export is a foundations export
    // Post: returns it with the names Figma's editors write (variables', text and paint styles', modes' and the file's)
    //       one line (Naming::oneLine(), uncapped, so their slugs stay as they were): a name prepare.md, figma/doctor
    //       or a message prints never adds a line of its own
    private static function oneLineExport(array $export): array
    {
        foreach (['variables', 'textStyles', 'paintStyles'] as $list) {
            foreach (is_array($export[$list] ?? null) ? $export[$list] : [] as $i => $entry) {
                if (is_array($entry) && is_string($entry['name'] ?? null)) {
                    $export[$list][$i]['name'] = Naming::oneLine($entry['name']);
                }
            }
        }
        foreach (is_array($export['collections'] ?? null) ? $export['collections'] : [] as $i => $collection) {
            foreach (is_array($collection['modes'] ?? null) ? $collection['modes'] : [] as $j => $mode) {
                if (is_array($mode) && is_string($mode['name'] ?? null)) {
                    $export['collections'][$i]['modes'][$j]['name'] = Naming::oneLine($mode['name']);
                }
            }
        }
        foreach (['fileName', 'exportedAt'] as $key) {
            if (is_string($export['source'][$key] ?? null)) {
                $export['source'][$key] = Naming::oneLine($export['source'][$key]);
            }
        }

        return $export;
    }

    // Pre:  $section is fromConfig()'s shape
    // Post: returns it with every name, the file name and the export time one line, as oneLineExport() keeps a load's
    private static function oneLineSection(array $section): array
    {
        foreach (['fileName', 'exportedAt'] as $key) {
            $section['source'][$key] = Naming::oneLine($section['source'][$key]);
        }
        foreach (['modes', 'colors', 'sizes', 'spacing', 'radii', 'textStyles', 'marks'] as $list) {
            foreach ($section[$list] ?? [] as $i => $entry) {
                $section[$list][$i]['name'] = Naming::oneLine($entry['name']);
            }
        }
        if (isset($section['contentWidth'])) {
            $section['contentWidth']['name'] = Naming::oneLine($section['contentWidth']['name']);
        }
        foreach ($section['ground']['inks'] ?? [] as $i => $ink) {
            $section['ground']['inks'][$i]['name'] = Naming::oneLine($ink['name']);
        }

        return $section;
    }

    // Pre:  $fill is a mark's fill as Project Config reads it back
    // Post: returns it with its numbers cast: {color, opacity?} or {gradient {angle, stops [{color, opacity, position}]}}
    private static function markFillFromConfig(array $fill): array
    {
        if (!is_array($fill['gradient'] ?? null)) {
            return ['color' => (string) ($fill['color'] ?? '')] + (isset($fill['opacity']) ? ['opacity' => self::number((float) $fill['opacity'])] : []);
        }
        $stops = array_values(array_filter(is_array($fill['gradient']['stops'] ?? null) ? $fill['gradient']['stops'] : [], 'is_array'));

        return ['gradient' => [
            'angle' => self::number((float) ($fill['gradient']['angle'] ?? 0)),
            'stops' => array_map(static fn (array $stop): array => [
                'color' => is_string($stop['color'] ?? null) && $stop['color'] !== '' ? $stop['color'] : null,
                'opacity' => self::number((float) ($stop['opacity'] ?? 1)),
                'position' => self::number((float) ($stop['position'] ?? 0)),
            ], $stops),
        ]];
    }

    // Pre:  $figma is a section (fromExport() or fromConfig())
    // Post: returns its Project Config value: each list as a map keyed by slug, each entry with its sortOrder
    public static function toConfig(array $figma): array
    {
        $map = static function (array $list): array {
            $out = [];
            foreach (array_values($list) as $i => $entry) {
                $slug = $entry['slug'];
                unset($entry['slug']);
                $out[$slug] = $entry + ['sortOrder' => $i];
            }

            return $out;
        };

        return [
            'source' => $figma['source'],
            'typeCollection' => $figma['typeCollection'],
            'defaultMode' => $figma['defaultMode'],
            'modes' => $figma['modes'],
            'colors' => $map($figma['colors']),
            'sizes' => $map($figma['sizes']),
            'spacing' => $map($figma['spacing']),
        ] + (($figma['radii'] ?? []) === [] ? [] : ['radii' => $map($figma['radii'])]) + (isset($figma['contentWidth']) ? ['contentWidth' => $figma['contentWidth']] : []) + [
            'textStyles' => $map($figma['textStyles']),
        ] + (($figma['marks'] ?? []) === [] ? [] : ['marks' => $map($figma['marks'])])
            + (isset($figma['ground']) ? ['ground' => ['collection' => $figma['ground']['collection'], 'modes' => $figma['ground']['modes'], 'inks' => $map($figma['ground']['inks'])]] : []);
    }

    // Pre:  $figma is a section (fromExport()'s, or fromConfig()'s, as a Brand file holds it)
    // Post: returns a message, in order, for each name or value that fromExport() could not have produced; [] when
    //       the brand CSS can write all of them: kebab slugs, unique per kind; #rrggbb(aa) colours; breakpoints of
    //       BREAKPOINTS or xl; families of BrandValidator::FAMILY; each style's size naming a size; a content width
    //       above 0; the ground's modes naming tones and its inks naming inks (BrandGrounds); an alphanumeric file key. fromConfig() only casts, so a Brand file's section is checked before it is stored
    public static function check(array $figma): array
    {
        $errors = [];
        $quoted = static fn (mixed $value): string => (string) json_encode(mb_substr(is_scalar($value) ? (string) $value : gettype($value), 0, 60));
        $breakpoints = [...self::BREAKPOINTS, 'xl'];
        $badBreakpoints = static fn (mixed $map): array => array_values(array_diff(array_keys(is_array($map) ? $map : []), $breakpoints));
        foreach (['colors' => 'colour', 'sizes' => 'size', 'spacing' => 'spacing variable', 'radii' => 'radius variable', 'textStyles' => 'text style', 'marks' => 'text mark', 'ground' => 'Ground ink'] as $kind => $label) {
            $slugs = array_column($kind === 'ground' ? $figma['ground']['inks'] ?? [] : $figma[$kind] ?? [], 'slug');
            foreach ($slugs as $slug) {
                if (!is_string($slug) || $slug === '' || Slug::kebab($slug) !== $slug) {
                    $errors[] = "The {$label} {$quoted($slug)} is no CSS name: lower-case letters, digits and single hyphens only.";
                }
            }
            if (count($slugs) !== count(array_unique($slugs))) {
                $errors[] = "Two {$label}s share a CSS name.";
            }
        }
        foreach ([...$figma['colors'] ?? [], ...$figma['ground']['inks'] ?? []] as $color) {
            if (self::hexOf($color['hex'] ?? null) !== ($color['hex'] ?? null)) {
                $errors[] = "The colour {$quoted($color['slug'] ?? '')} has no #rrggbb value: {$quoted($color['hex'] ?? null)}.";
            }
        }
        foreach ($figma['ground']['modes'] ?? [] as $tone) {
            if (!in_array($tone, BrandGrounds::TONES, true)) {
                $errors[] = "The Ground mode {$quoted($tone)} names no Background tone (" . implode(', ', BrandGrounds::TONES) . ').';
            }
        }
        foreach ($figma['ground']['inks'] ?? [] as $ink) {
            if (!in_array($ink['slug'] ?? null, BrandGrounds::INKS, true)) {
                $errors[] = "The Ground variable {$quoted($ink['slug'] ?? '')} names no ink (" . implode(', ', BrandGrounds::INKS) . ').';
            }
        }
        foreach ($figma['modes'] ?? [] as $mode) {
            if (!in_array($mode['breakpoint'] ?? null, $breakpoints, true)) {
                $errors[] = "The mode {$quoted($mode['name'] ?? '')} names no breakpoint (" . implode(', ', $breakpoints) . ').';
            }
        }
        foreach ($figma['sizes'] ?? [] as $size) {
            foreach ($badBreakpoints($size['values'] ?? null) as $bp) {
                $errors[] = "The size {$quoted($size['slug'] ?? '')} has a value for {$quoted($bp)}, which is no breakpoint.";
            }
        }
        $sizes = array_column($figma['sizes'] ?? [], 'slug');
        foreach ($figma['textStyles'] ?? [] as $style) {
            $family = $style['family'] ?? '';
            if (!is_string($family) || ($family !== '' && preg_match(BrandValidator::FAMILY, $family) !== 1)) {
                $errors[] = "The text style {$quoted($style['slug'] ?? '')} has the family {$quoted($family)}: letters, digits, spaces, dots, underscores and hyphens only.";
            }
            if (($style['size'] ?? null) !== null && !in_array($style['size'], $sizes, true)) {
                $errors[] = "The text style {$quoted($style['slug'] ?? '')} takes the size {$quoted($style['size'])}, which the section does not have.";
            }
            foreach ([...$badBreakpoints($style['lineHeights'] ?? null), ...$badBreakpoints($style['letterSpacings'] ?? null)] as $bp) {
                $errors[] = "The text style {$quoted($style['slug'] ?? '')} varies at {$quoted($bp)}, which is no breakpoint.";
            }
        }
        $colors = array_column($figma['colors'] ?? [], 'slug');
        foreach ($figma['marks'] ?? [] as $mark) {
            $name = $quoted($mark['slug'] ?? '');
            if (!isset($mark['fill']) && !isset($mark['text'])) {
                $errors[] = "The text mark {$name} has neither a fill nor a font.";
            }
            $fill = $mark['fill'] ?? [];
            $used = isset($fill['gradient']) ? array_column($fill['gradient']['stops'] ?? [], 'color') : (isset($mark['fill']) ? [$fill['color'] ?? ''] : []);
            foreach ($used as $color) {
                if ($color !== null && !in_array($color, $colors, true)) {
                    $errors[] = "The text mark {$name} takes the colour {$quoted($color)}, which the section does not have.";
                }
            }
            foreach (isset($fill['gradient']) ? [$fill['gradient']['angle'] ?? null, ...array_column($fill['gradient']['stops'] ?? [], 'opacity'), ...array_column($fill['gradient']['stops'] ?? [], 'position')] : [$fill['opacity'] ?? 1] as $n) {
                if (!is_int($n) && !is_float($n)) {
                    $errors[] = "The text mark {$name} has a fill value that is no number: {$quoted($n)}.";
                }
            }
            if (isset($fill['gradient']) && count($fill['gradient']['stops'] ?? []) < 2) {
                $errors[] = "The text mark {$name}'s gradient has fewer than two stops.";
            }
            $text = $mark['text'] ?? null;
            if ($text !== null) {
                if (!is_string($text['family'] ?? null) || ($text['family'] !== '' && preg_match(BrandValidator::FAMILY, $text['family']) !== 1)) {
                    $errors[] = "The text mark {$name} has the family {$quoted($text['family'] ?? null)}: letters, digits, spaces, dots, underscores and hyphens only.";
                }
                if (($text['size'] ?? null) !== null && !in_array($text['size'], $sizes, true)) {
                    $errors[] = "The text mark {$name} takes the size {$quoted($text['size'])}, which the section does not have.";
                }
            }
        }
        if (isset($figma['contentWidth']) && (!is_numeric($figma['contentWidth']['px'] ?? null) || (float) $figma['contentWidth']['px'] <= 0)) {
            $errors[] = "The content width {$quoted($figma['contentWidth']['name'] ?? '')} is no width above 0: {$quoted($figma['contentWidth']['px'] ?? null)}.";
        }
        $fileKey = $figma['source']['fileKey'] ?? '';
        if (!is_string($fileKey) || preg_match('/^(?:' . ImportCatalog::FILE_KEY_PATTERN . ')?$/D', $fileKey) !== 1) {
            $errors[] = "The foundations' file key {$quoted($fileKey)} is no Figma file key.";
        }

        return $errors;
    }

    // Pre:  $figma is a section; $modes is a layer's explicitVariableModes ({collection id: mode id}), or null
    // Post: returns the breakpoint of the type collection's mode in $modes, else (no mode, or one the section
    //       does not know) of its default mode; 'lg' when the section names neither
    public static function modeBreakpoint(array $figma, ?array $modes): string
    {
        $mode = $modes[$figma['typeCollection']] ?? $figma['defaultMode'];

        return $figma['modes'][$mode]['breakpoint'] ?? $figma['modes'][$figma['defaultMode']]['breakpoint'] ?? 'lg';
    }

    // Pre:  $collection is the export's collection named GROUND; $variables and $collections the export's, by id
    // Post: returns {collection, modes {<mode id>: tone}, inks [{slug, name, id, hex}]}: each mode's tone its name in
    //       lower case, each colour variable of the collection an ink named so (its slug one of BrandGrounds::INKS),
    //       its hex its value in the collection's default mode (an alias followed); a mode naming no tone, a variable
    //       naming no ink, of another type or without a colour value adds its message to $errors
    private static function ground(array $collection, array $variables, array $collections, array &$errors): array
    {
        $modes = [];
        foreach (is_array($collection['modes'] ?? null) ? $collection['modes'] : [] as $mode) {
            $tone = strtolower(trim((string) ($mode['name'] ?? '')));
            if (!in_array($tone, BrandGrounds::TONES, true)) {
                $errors[] = "The Ground collection's mode “{$mode['name']}” names no Background tone (Page, Tinted, Dark or Brand).";
                continue;
            }
            $modes[(string) $mode['id']] = $tone;
        }
        $inks = [];
        foreach ($variables as $id => $variable) {
            if (($variable['collection'] ?? null) !== $collection['id']) {
                continue;
            }
            $slug = self::slug($variable['name']);
            $values = is_array($variable['values'] ?? null) ? $variable['values'] : [];
            $hex = self::hexOf(self::resolve($values[$collection['defaultModeId'] ?? ''] ?? reset($values), $variables, $collections));
            if (($variable['type'] ?? null) !== 'COLOR' || !in_array($slug, BrandGrounds::INKS, true)) {
                $errors[] = "The Ground collection's variable “{$variable['name']}” is no ink: name each of its colour variables after one (" . implode(', ', BrandGrounds::INKS) . ').';
            } elseif ($hex === null) {
                $errors[] = "The Ground ink “{$variable['name']}” has no #rrggbb value.";
            } else {
                $inks[] = ['slug' => $slug, 'name' => $variable['name'], 'id' => (string) $id, 'hex' => $hex];
            }
        }

        return ['collection' => (string) $collection['id'], 'modes' => $modes, 'inks' => $inks];
    }

    // Pre:  $paintStyles and $textStyles are the export's styles named Marks/<name> (TextMarks::name()); $colors the
    //       section's colour slugs by variable id; $sizes its size slugs by variable id
    // Post: returns the text marks, one per name in first-use order (paint styles first): its fill from its paint
    //       style (markFill()), its font from its text style ({family, weight, italic, letterSpacing, size, case?,
    //       decoration?}, no line height, since a mark lies within a line); records in $errors a paint style that is no
    //       colour or linear gradient bound to the section's colours
    private static function marks(array $paintStyles, array $textStyles, array $colors, array $sizes, array &$errors): array
    {
        $marks = [];
        $mark = static function (string $style) use (&$marks): string {
            $name = (string) TextMarks::name($style);
            $marks[$name] ??= ['slug' => TextMarks::slug($name), 'name' => $name];

            return $name;
        };
        foreach ($paintStyles as $style) {
            $name = $mark($style['name']);
            $paints = array_values(array_filter(is_array($style['paints'] ?? null) ? $style['paints'] : [], 'is_array'));
            $fill = count($paints) === 1 ? self::markFill($paints[0], $colors) : null;
            if ($fill === null) {
                $errors[] = "The text mark “{$name}” paints " . (count($paints) === 1 ? 'something other than one colour or one linear gradient bound to colour variables' : count($paints) . ' fills') . ': give its paint style one colour, or one linear gradient, each colour bound to a colour variable.';
                continue;
            }
            $marks[$name]['fill'] = $fill;
        }
        foreach ($textStyles as $style) {
            $name = $mark($style['name']);
            $size = (float) ($style['size'] ?? 0);
            $marks[$name]['text'] = [
                'family' => trim((string) ($style['family'] ?? '')),
                'weight' => self::weight((string) ($style['style'] ?? '')),
                'italic' => stripos((string) ($style['style'] ?? ''), 'italic') !== false,
                'letterSpacing' => self::letterSpacing($style['letterSpacing'] ?? null, $size),
                'size' => $sizes[$style['sizeVariable'] ?? ''] ?? null,
            ] + (isset(self::CASES[$style['textCase'] ?? '']) ? ['case' => self::CASES[$style['textCase']]] : [])
                + (isset(self::DECORATIONS[$style['textDecoration'] ?? '']) ? ['decoration' => self::DECORATIONS[$style['textDecoration']]] : []);
        }

        return array_values($marks);
    }

    // Pre:  $paint is a paint style's paint as the export writes it: {type 'SOLID', opacity?, variable} or {type
    //       'GRADIENT_LINEAR', opacity?, handles [[x, y] × 3, in the normalized box], stops [{position, opacity,
    //       variable?}]}; $colors the colour slugs by variable id
    // Post: returns the mark's fill: {color, opacity?} for a solid, {gradient {angle, stops [{color, opacity,
    //       position}]}} for a linear gradient (its direction in a square box, each stop's opacity times the paint's, a
    //       stop at 0 opacity transparent, its color null, and its position in % on CSS's line); null for another
    //       paint, a colour bound to no colour of the section, or handles that draw no direction
    private static function markFill(array $paint, array $colors): ?array
    {
        $opacity = (float) ($paint['opacity'] ?? 1);
        if (($paint['type'] ?? null) === 'SOLID') {
            $color = $colors[$paint['variable'] ?? ''] ?? null;

            return $color === null ? null : ['color' => $color] + ($opacity < 1 ? ['opacity' => self::number($opacity)] : []);
        }
        $stops = array_values(array_filter(is_array($paint['stops'] ?? null) ? $paint['stops'] : [], 'is_array'));
        if (($paint['type'] ?? null) !== 'GRADIENT_LINEAR' || !is_array($paint['handles'] ?? null) || count($paint['handles']) !== 3 || count($stops) < 2) {
            return null;
        }
        usort($stops, static fn (array $a, array $b): int => (float) ($a['position'] ?? 0) <=> (float) ($b['position'] ?? 0));
        $geometry = GradientGeometry::linear(array_values($paint['handles']), 1.0, 1.0, array_map(static fn (array $stop): float => (float) ($stop['position'] ?? 0), $stops));
        if ($geometry === null) {
            return null;
        }
        $out = [];
        foreach ($stops as $i => $stop) {
            $alpha = self::number((float) ($stop['opacity'] ?? 1) * $opacity);
            $color = $alpha <= 0 ? null : ($colors[$stop['variable'] ?? ''] ?? false);
            if ($color === false) {
                return null;
            }
            $out[] = ['color' => $color, 'opacity' => $alpha, 'position' => self::number($geometry['positions'][$i])];
        }

        return ['gradient' => ['angle' => self::number($geometry['angle']), 'stops' => $out]];
    }

    // Pre:  none
    // Post: returns $name as a CSS-safe slug, Slug::kebab() ('black/Light gray' → 'black-light-gray')
    public static function slug(string $name): string
    {
        return Slug::kebab($name);
    }

    // Pre:  $names are text style names ('Typography/Headings/Heading 1')
    // Post: returns their slugs in order: the last path segment's slug, or, when two would share it, the path
    //       without the segments every name shares
    private static function styleSlugs(array $names): array
    {
        $last = array_map(static fn (string $n): string => self::slug((string) preg_replace('#^.*/#', '', $n)), $names);
        $counts = array_count_values($last);
        $parts = array_map(static fn (string $n): array => explode('/', $n), $names);
        $common = 0;
        $keep = $parts === [] ? 0 : min(array_map('count', $parts)) - 1;
        while ($common < $keep && count(array_unique(array_column($parts, $common))) === 1) {
            $common++;
        }

        return array_map(static fn (string $slug, array $p): string => $counts[$slug] > 1 ? self::slug(implode('/', array_slice($p, $common))) : $slug, $last, $parts);
    }

    // Pre:  none
    // Post: returns a variable value with aliases followed (at most 8 steps) to a value in its own collection's
    //       default mode
    private static function resolve(mixed $value, array $variables, array $collections): mixed
    {
        for ($i = 0; $i < 8 && is_array($value) && is_string($value['alias'] ?? null); $i++) {
            $target = $variables[$value['alias']] ?? null;
            if ($target === null) {
                return null;
            }
            $values = is_array($target['values'] ?? null) ? $target['values'] : [];
            $value = $values[$collections[$target['collection'] ?? '']['defaultModeId'] ?? ''] ?? reset($values);
        }

        return $value;
    }

    // Pre:  none
    // Post: returns '#rrggbb' for a 6-digit hex (an 8-digit one keeps its alpha), else null
    private static function hexOf(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i', $value) === 1 ? strtolower($value) : null;
    }

    // Pre:  none
    // Post: returns the CSS weight of a font style name ('Semi Bold Italic' → 600): its words without spaces,
    //       hyphens, 'italic' or 'oblique', exactly or as the longest weight name they contain; 400 when none
    private static function weight(string $style): int
    {
        $compact = str_replace(['italic', 'oblique'], '', (string) preg_replace('/[\s_-]+/', '', strtolower($style)));
        if (isset(self::WEIGHTS[$compact])) {
            return self::WEIGHTS[$compact];
        }
        $best = null;
        foreach (self::WEIGHTS as $name => $weight) {
            if (str_contains($compact, $name) && ($best === null || strlen($name) > strlen($best[0]))) {
                $best = [$name, $weight];
            }
        }

        return $best[1] ?? 400;
    }

    // Pre:  $lineHeight is a Figma {unit, value}; $size the style's size in px
    // Post: returns the unitless ratio (PERCENT / 100, PIXELS / size), or null for AUTO
    private static function lineHeight(mixed $lineHeight, float $size): int|float|null
    {
        $unit = is_array($lineHeight) ? ($lineHeight['unit'] ?? 'AUTO') : 'AUTO';
        $value = is_array($lineHeight) ? (float) ($lineHeight['value'] ?? 0) : 0.0;

        return match ($unit) {
            'PERCENT' => self::number(round($value / 100, 4)),
            'PIXELS' => $size > 0 ? self::number(round($value / $size, 4)) : null,
            default => null,
        };
    }

    // Pre:  $letterSpacing is a Figma {unit, value}; $size the style's size in px
    // Post: returns em (PERCENT / 100, PIXELS / size), 0 when absent
    private static function letterSpacing(mixed $letterSpacing, float $size): int|float
    {
        $unit = is_array($letterSpacing) ? ($letterSpacing['unit'] ?? 'PERCENT') : 'PERCENT';
        $value = is_array($letterSpacing) ? (float) ($letterSpacing['value'] ?? 0) : 0.0;

        return self::number(round($unit === 'PIXELS' ? ($size > 0 ? $value / $size : 0) : $value / 100, 4));
    }

    // Pre:  $style is an exported text style; $sizes the values {<breakpoint>: px} of its size variable, or null when
    //       it binds none; $modes the type collection's
    // Post: returns {lineHeights {<breakpoint>: ratio}, letterSpacings {<breakpoint>: em}} for what the style binds
    //       to a variable of the type collection: each mode's px over the size of the same mode (lineHeight(),
    //       letterSpacing()), only what it binds; a variable of another collection, a mode without its value, or a
    //       style that binds no size adds its error
    private static function rhythm(array $style, array $variables, array $collections, string $typeCollection, array $modes, ?array $sizes, array &$errors): array
    {
        $out = [];
        foreach (['lineHeightVariable' => ['lineHeights', 'line height'], 'letterSpacingVariable' => ['letterSpacings', 'letter spacing']] as $key => [$field, $what]) {
            $variable = $variables[$style[$key] ?? ''] ?? null;
            if ($variable === null) {
                continue;
            }
            if (($variable['collection'] ?? null) !== $typeCollection || $sizes === null) {
                $errors[] = $sizes === null
                    ? "The text style “{$style['name']}” binds its {$what} to a variable but not its size: bind its size to a variable of the type collection too."
                    : "The {$what} of the text style “{$style['name']}” is bound to “{$variable['name']}”, which is not in the type collection: give it a variable of the collection its size is in.";
                continue;
            }
            $values = [];
            foreach ($modes as $modeId => $mode) {
                $px = self::resolve($variable['values'][$modeId] ?? null, $variables, $collections);
                if (!is_int($px) && !is_float($px)) {
                    $errors[] = "The {$what} “{$variable['name']}” has no value in the mode “{$mode['name']}”.";
                    continue;
                }
                $pixels = ['unit' => 'PIXELS', 'value' => $px];
                $size = (float) ($sizes[$mode['breakpoint']] ?? 0);
                $values[$mode['breakpoint']] = $field === 'lineHeights' ? self::lineHeight($pixels, $size) : self::letterSpacing($pixels, $size);
            }
            $out[$field] = self::ordered($values);
        }

        return $out;
    }

    // Pre:  $values is a stored {<breakpoint>: number} map, or anything else
    // Post: returns it with numeric values, in BREAKPOINTS order; [] for anything else
    private static function perBreakpoint(mixed $values): array
    {
        return is_array($values) ? self::ordered(array_map(static fn (mixed $n): int|float => self::number((float) $n), array_filter($values, 'is_numeric'))) : [];
    }

    // Pre:  $values maps breakpoint => px
    // Post: returns them in BREAKPOINTS order
    private static function ordered(array $values): array
    {
        return array_intersect_key(array_merge(array_fill_keys(self::BREAKPOINTS, null), $values), $values);
    }

    // Pre:  none
    // Post: returns $n as an int when integral, else rounded to 3 decimals
    private static function number(float $n): int|float
    {
        $r = round($n, 3);

        return floor($r) === $r ? (int) $r : $r;
    }
}
