<?php

namespace celo4ever\fieldslibrary\brand;

use celo4ever\fieldslibrary\helpers\Slug;
use celo4ever\fieldslibrary\helpers\StableUid;

/**
 * A Figma file's foundations poured into the Brand (docs/specs/BRAND-TOKENS.md §5): each token the file declares is
 * compared with the Brand's and with the file as it was last loaded (the Brand's source), one row per token or per
 * text style field, and the choices made are written into the Brand under the file's names. The file as loaded is
 * kept whole at source.foundations (a FigmaFoundations section): what the importer reads (baseline()) and what a later
 * load compares with. Pure.
 *
 * A token is written in the Brand's shape: a colour '<group>-<stop>' of a Brand colour group fills that stop, any other
 * is a named colour; the family of the file's body-md style (else the one most of its styles use) is the principal
 * font; white and black at their keyword's value and the radius none at 0 are the registry's keywords, not tokens.
 *
 * @internal
 */
final class FoundationsMerge
{
    public const NEW = 'new';

    public const CHANGED_FIGMA = 'figma';

    public const CHANGED_BRAND = 'brand';

    public const BOTH = 'both';

    public const REMOVED = 'removed';

    public const SAME = 'same';

    public const TAKE = 'take';

    public const KEEP = 'keep';

    public const REMOVE = 'remove';

    // Each status's choice when none is made; a row in both was changed on both sides and must be chosen.
    public const DEFAULTS = [self::NEW => self::TAKE, self::CHANGED_FIGMA => self::TAKE, self::CHANGED_BRAND => self::KEEP, self::BOTH => null, self::REMOVED => self::KEEP, self::SAME => self::KEEP];

    public const KINDS = ['font', 'color', 'textStyle', 'spacing', 'radius', 'layout', 'mark'];

    // The text style fields compared one by one.
    public const STYLE_FIELDS = ['font', 'weight', 'italic', 'case', 'lineHeightUnit', 'sizes', 'lineHeights', 'letterSpacings'];

    // The keywords a file may name with the registry's own value (BrandNames::RESERVED_VARIABLES).
    private const COLOR_KEYWORDS = ['white' => '#ffffff', 'black' => '#000000'];

    private const RADIUS_KEYWORDS = ['none' => '0px'];

    // Pre:  $model is a Brand model; $section a FigmaFoundations section
    // Post: returns ['tokens' => kind => slug => value, 'errors' => [messages]]: the section's tokens in the Brand's
    //       shape (see the class comment): a colour {hex, group, name}, a font its family, a text style {name, font
    //       (a family), weight, italic, case, lineHeightUnit, sizes, lineHeights, letterSpacings}, a spacing or radius
    //       '<px>px', the layout's sectionMax, a mark {name, color?, fill?, font? (a family), weight?, italic?,
    //       letterSpacing?, size? (a text style slug), case?, decoration?}, 'errors' => [messages], 'notes' => [messages]];
    //       a keyword at another value, a colour, text style or spacing named as one of the controls' own values
    //       (BrandNames::RESERVED_COLORS, RESERVED_TEXT_STYLES, reservedSpacing()) or a spacing named base (the Brand's base
    //       unit) are errors and give no token; a colour with transparency
    //       gives none either, with a note: the Brand's colours are opaque, an opacity is set where a colour is used
    public static function figmaTokens(array $model, array $section): array
    {
        $errors = [];
        $notes = [];
        $groups = array_column($model['colorGroups'], 'slug');
        $colors = [];
        foreach ($section['colors'] as $color) {
            if (isset(self::COLOR_KEYWORDS[$color['slug']])) {
                if (strtolower($color['hex']) !== self::COLOR_KEYWORDS[$color['slug']]) {
                    $errors[] = "The colour “{$color['name']}” is {$color['hex']}, but “{$color['slug']}” is the colour {$color['slug']} itself (" . self::COLOR_KEYWORDS[$color['slug']] . '): rename it in Figma.';
                }
                continue;
            }
            if (in_array($color['slug'], BrandNames::RESERVED_COLORS, true)) {
                $errors[] = "The colour “{$color['name']}” is named as one of the colours the controls offer beside the Brand's (“{$color['slug']}”): rename it in Figma.";
                continue;
            }
            if (BrandModel::hex($color['hex']) === null) {
                $notes[] = "The colour “{$color['name']}” ({$color['hex']}) has transparency: the Brand's colours are opaque, so it is not loaded. Give the variable an opaque colour, and set the opacity where it is used.";
                continue;
            }
            $group = null;
            foreach ($groups as $g) {
                if (preg_match('/^' . preg_quote($g, '/') . '-(' . implode('|', BrandNames::STOPS) . ')$/D', $color['slug']) === 1) {
                    $group = $g;
                }
            }
            $colors[$color['slug']] = ['hex' => strtolower($color['hex']), 'group' => $group, 'name' => self::spaced($color['name'])];
        }

        $sizes = array_column($section['sizes'], 'values', 'slug');
        $owners = [];
        foreach ($section['textStyles'] as $style) {
            if ($style['size'] !== null) {
                $owners[$style['size']] ??= $style['slug'];
            }
        }
        $styles = [];
        foreach ($section['textStyles'] as $style) {
            if (in_array($style['slug'], BrandNames::RESERVED_TEXT_STYLES, true)) {
                $errors[] = "The text style “{$style['name']}” is named as one of the sizes the controls offer beside the Brand's styles (“{$style['slug']}”): rename it in Figma.";
                continue;
            }
            // Figma's AUTO line height is the font's own (CSS normal): the unit 'auto', its ratio unused.
            $auto = $style['lineHeight'] === null && !isset($style['lineHeights']);
            $styles[$style['slug']] = [
                'name' => self::spaced($style['name']),
                'font' => $style['family'],
                'weight' => $style['weight'],
                'italic' => $style['italic'],
                'case' => $style['case'] ?? null,
                'lineHeightUnit' => $auto ? 'auto' : ($style['lineHeightUnit'] ?? null),
                // A style with no Font Size variable declares no size: the Brand's stays.
                'sizes' => $style['size'] === null ? null : ($sizes[$style['size']] ?? null),
                'lineHeights' => $style['lineHeights'] ?? ['base' => $style['lineHeight'] ?? 1],
                'letterSpacings' => $style['letterSpacings'] ?? ['base' => $style['letterSpacing']],
            ];
        }

        $spacing = [];
        foreach ($section['spacing'] as $entry) {
            if ($entry['slug'] === 'base') {
                $errors[] = "The spacing “{$entry['name']}” is named as the Brand's base unit (“base”), which no padding or gap draws: rename it in Figma.";
                continue;
            }
            if (BrandNames::reservedSpacing($entry['slug'])) {
                $errors[] = "The spacing “{$entry['name']}” is named as one of the values the controls offer beside the Brand's spacing (“{$entry['slug']}”): rename it in Figma.";
                continue;
            }
            $spacing[$entry['slug']] = self::px($entry['px']);
        }
        $radius = [];
        foreach ($section['radii'] ?? [] as $entry) {
            if (isset(self::RADIUS_KEYWORDS[$entry['slug']])) {
                if (self::px($entry['px']) !== self::RADIUS_KEYWORDS[$entry['slug']]) {
                    $errors[] = "The radius “{$entry['name']}” is {$entry['px']} px, but “{$entry['slug']}” is the radius {$entry['slug']} itself (0): rename it in Figma.";
                }
                continue;
            }
            $radius[$entry['slug']] = self::px($entry['px']);
        }

        $marks = [];
        foreach ($section['marks'] ?? [] as $mark) {
            $fill = $mark['fill'] ?? null;
            $text = $mark['text'] ?? null;
            $plain = $fill !== null && !isset($fill['gradient']) && ($fill['opacity'] ?? 1) >= 1;
            $marks[$mark['slug']] = array_filter([
                'name' => $mark['name'],
                'color' => $plain ? $fill['color'] : null,
                'fill' => $fill !== null && !$plain ? $fill : null,
                'font' => $text === null || $text['family'] === '' ? null : $text['family'],
                'weight' => $text['weight'] ?? null,
                'italic' => $text['italic'] ?? null,
                'letterSpacing' => $text['letterSpacing'] ?? null,
                'size' => $text === null || $text['size'] === null ? null : ($owners[$text['size']] ?? null),
                'case' => $text['case'] ?? null,
                'decoration' => $text['decoration'] ?? null,
            ], static fn (mixed $v): bool => $v !== null);
            if ($text !== null && $text['size'] !== null && !isset($owners[$text['size']])) {
                $errors[] = "The text mark “{$mark['name']}” takes the size “{$text['size']}”, which no text style takes: give a text style that size in Figma.";
            }
        }

        $fonts = [];
        foreach (self::families($section) as $i => $family) {
            $fonts[$i === 0 ? BrandNames::PRINCIPAL_FONT : self::fontSlug($model, $family)] = $family;
        }

        return [
            'tokens' => [
                'font' => $fonts,
                'color' => $colors,
                'textStyle' => $styles,
                'spacing' => $spacing,
                'radius' => $radius,
                'layout' => isset($section['contentWidth']) ? ['sectionMax' => self::px($section['contentWidth']['px'])] : [],
                'mark' => $marks,
            ],
            'errors' => $errors,
            'notes' => $notes,
        ];
    }

    // Pre:  $model is a Brand model
    // Post: returns its tokens in figmaTokens()' shape: fonts by family, a text style's and a mark's font by family
    public static function brandTokens(array $model): array
    {
        $family = static fn (?string $slug): ?string => $slug === null ? null : (BrandModel::entry($model, 'fonts', $slug)['family'] ?? null);
        $styles = [];
        foreach ($model['textStyles'] as $style) {
            $styles[$style['slug']] = [
                'name' => $style['name'],
                'font' => (string) $family($style['font']),
                'weight' => $style['weight'],
                'italic' => $style['italic'],
                'case' => $style['case'],
                'lineHeightUnit' => $style['lineHeightUnit'],
                'sizes' => $style['sizes'],
                'lineHeights' => $style['lineHeights'],
                'letterSpacings' => $style['letterSpacings'],
            ];
        }
        $marks = [];
        foreach ($model['marks'] as $mark) {
            $marks[$mark['slug']] = array_filter(['name' => $mark['name'], 'font' => $family($mark['font'])] + array_diff_key($mark, ['uid' => true, 'slug' => true, 'name' => true, 'font' => true]), static fn (mixed $v): bool => $v !== null);
        }

        return [
            'font' => array_column($model['fonts'], 'family', 'slug'),
            'color' => array_column(array_map(static fn (array $c): array => ['slug' => $c['slug'], 'value' => ['hex' => $c['hex'], 'group' => $c['group'], 'name' => $c['name']]], $model['colors']), 'value', 'slug'),
            'textStyle' => $styles,
            'spacing' => BrandModel::values($model, 'spacing'),
            'radius' => BrandModel::values($model, 'radius'),
            'layout' => ['sectionMax' => $model['layout']['sectionMax']],
            'mark' => $marks,
        ];
    }

    // Pre:  $model is a Brand model; $section a FigmaFoundations section
    // Post: returns one row per token the section or the Brand's source holds and the Brand has or lacks, in KINDS
    //       order then the file's: {key, kind, slug, field, figma, brand, base, status, default}, where key is
    //       '<kind>:<slug>' or, for a field of a text style both have, '<kind>:<slug>.<field>'; base is the source's
    //       value, or the Brand's for a token the source does not hold; rows of every status, same included
    public static function rows(array $model, array $section): array
    {
        $figma = self::figmaTokens($model, $section)['tokens'];
        $brand = self::brandTokens($model);
        $baseline = self::baseline($model);
        $copy = $baseline === null ? array_fill_keys(self::KINDS, []) : self::figmaTokens($model, $baseline)['tokens'];
        $rows = [];
        foreach (self::KINDS as $kind) {
            $slugs = array_keys($figma[$kind]);
            foreach (array_keys($copy[$kind]) as $slug) {
                if (isset($brand[$kind][$slug]) && !in_array($slug, $slugs, true)) {
                    $slugs[] = $slug;
                }
            }
            foreach (array_map('strval', $slugs) as $slug) {
                $f = $figma[$kind][$slug] ?? null;
                $b = $brand[$kind][$slug] ?? null;
                $c = $copy[$kind][$slug] ?? null;
                if ($kind === 'textStyle' && $f !== null && $b !== null) {
                    foreach (self::STYLE_FIELDS as $field) {
                        if ($f[$field] === null && $field === 'sizes') {
                            continue;
                        }
                        // Sizes the file did not declare last time (a style that had no Font Size variable) were the Brand's.
                        $base = $c === null || ($field === 'sizes' && $c[$field] === null) ? $b[$field] : $c[$field];
                        $rows[] = self::row("{$kind}:{$slug}.{$field}", $kind, $slug, $field, [$f[$field]], [$b[$field]], [$base], $c !== null);
                    }
                    continue;
                }
                // A colour compares by its hex: its group and name follow from its slug and Figma's name.
                $value = static fn (mixed $token): ?array => $token === null ? null : [$kind === 'color' ? $token['hex'] : $token];
                $rows[] = self::row("{$kind}:{$slug}", $kind, $slug, null, $value($f), $value($b), $value($c ?? $b), $c !== null);
            }
        }

        return $rows;
    }

    // Pre:  $model is a Brand model; $section a FigmaFoundations section; $choices maps a row key to TAKE, KEEP or
    //       REMOVE; $meta is {fingerprint, loadedAt} (strings or null)
    // Post: returns ['model' => the Brand with each row's choice (its default when none is given) written and its
    //       source the section, 'rows' => rows(), 'errors' => [messages]]; on an error (the section's figmaTokens()
    //       errors, a both row without a choice, a choice a row does not take, removing a library name) the model is
    //       $model unchanged
    public static function apply(array $model, array $section, array $choices, array $meta = []): array
    {
        $read = self::figmaTokens($model, $section);
        $rows = self::rows($model, $section);
        $errors = $read['errors'];
        $chosen = [];
        foreach ($rows as $row) {
            $choice = $choices[$row['key']] ?? $row['default'];
            if ($choice === null) {
                $errors[] = "{$row['key']} changed both in Figma and in the Brand: choose take or keep.";
                continue;
            }
            if ($choice === self::REMOVE && $row['status'] === self::REMOVED && self::library($row['kind'], $row['slug'])) {
                $errors[] = "{$row['key']} is one of the library's names, which every Brand keeps.";
                continue;
            }
            if (!in_array($choice, self::choicesFor($row), true)) {
                $errors[] = "{$row['key']} ({$row['status']}) cannot be “{$choice}”.";
                continue;
            }
            $chosen[$row['key']] = $choice;
        }
        foreach (array_diff(array_keys($choices), array_column($rows, 'key')) as $key) {
            $errors[] = "{$key} is no row of this load.";
        }
        if ($errors !== []) {
            return ['model' => $model, 'rows' => $rows, 'errors' => $errors];
        }

        return ['model' => self::write($model, $section, $read['tokens'], $rows, $chosen, $meta), 'rows' => $rows, 'errors' => []];
    }

    // Pre:  $row is one of rows()'
    // Post: returns the choices it takes: keep; take when the file has the token; remove when the file removed it and
    //       it is no library name
    public static function choicesFor(array $row): array
    {
        return [
            self::KEEP,
            ...($row['figmaHas'] ? [self::TAKE] : []),
            ...($row['status'] === self::REMOVED && !self::library($row['kind'], $row['slug']) ? [self::REMOVE] : []),
        ];
    }

    // Pre:  $model is a Brand model; $section a FigmaFoundations section
    // Post: returns $model with the section loaded with every row's default (BrandModel::fromConfig() reads a stored
    //       Brand that still has a figma section so); a token the section cannot give (figmaTokens()' errors) is left
    public static function firstLoad(array $model, array $section): array
    {
        $read = self::figmaTokens($model, $section);
        $rows = self::rows($model, $section);
        $chosen = [];
        foreach ($rows as $row) {
            $chosen[$row['key']] = $row['default'] ?? self::KEEP;
        }

        return self::write($model, $section, $read['tokens'], $rows, $chosen, []);
    }

    // Pre:  $model is a Brand model
    // Post: returns the FigmaFoundations section the Brand was last loaded from (its source), with its source
    //       {fileKey, fileName, exportedAt}; null when it was never loaded
    public static function baseline(array $model): ?array
    {
        $source = $model['source'] ?? null;

        return $source === null ? null : ['source' => ['fileKey' => $source['fileKey'], 'fileName' => $source['fileName'], 'exportedAt' => $source['exportedAt']]] + $source['foundations'];
    }

    // Pre:  $model is a Brand model
    // Post: returns where each token the file the Brand was loaded from holds stands, in rows() order:
    //       '<kind>:<slug>' => 'figma' (the Brand draws it as the file gave it) or 'edited' (any field of it is one of
    //       edits(), a stop of a colour group the Brand turned off included), for the colours, text styles, spacing,
    //       radius, the layout's sectionMax, the marks and the principal font (another font's key follows its family,
    //       which an edit moves). A token the Brand dropped or holds of its own is absent: the page reads both as the
    //       Brand's. [] when it was never loaded. The page's badges, computed rather than stored (BRAND-TOKENS.md §2)
    public static function provenance(array $model): array
    {
        $baseline = self::baseline($model);
        if ($baseline === null) {
            return [];
        }
        $rows = self::rows($model, $baseline);
        $edited = [];
        foreach (self::editsOf($model, self::figmaTokens($model, $baseline)['tokens'], $rows) as $edit) {
            $edited[$edit['kind'] === 'colorGroup' ? "group:{$edit['slug']}" : "{$edit['kind']}:{$edit['slug']}"] = true;
        }
        $groupOf = array_column($model['colors'], 'group', 'slug');
        $provenance = [];
        foreach ($rows as $row) {
            if ($row['brand'] === null || ($row['kind'] === 'font' && $row['slug'] !== 'principal')) {
                continue;
            }
            $key = "{$row['kind']}:{$row['slug']}";
            $group = $row['kind'] === 'color' ? ($groupOf[$row['slug']] ?? null) : null;
            $provenance[$key] = isset($edited[$key]) || ($group !== null && isset($edited["group:{$group}"])) ? 'edited' : 'figma';
        }

        return $provenance;
    }

    // Pre:  $model is a Brand model
    // Post: returns the tokens of the file the Brand was loaded from that the Brand draws otherwise (its edits since,
    //       and the choices of the load that kept its own value), in rows() order: {key, kind, slug, field, figma,
    //       brand}, brand null for a token it no longer has; then each colour group the file fills that the Brand
    //       turned off, {key 'colorGroup:<slug>', field 'enabled', figma 'on', brand 'off'}, since its stops then draw
    //       nothing; [] when it was never loaded
    public static function edits(array $model): array
    {
        $baseline = self::baseline($model);

        return $baseline === null ? [] : self::editsOf($model, self::figmaTokens($model, $baseline)['tokens'], self::rows($model, $baseline));
    }

    // Pre:  $model is a Brand model
    // Post: returns $model with every edit (edits()) taken back to the file's value, its colour groups the file fills
    //       turned on, its source and its own tokens as they are: the Brand an import of that file is measured under,
    //       since what the Brand edits after a load is the site's choice, not the import's (docs/specs/BRAND-TOKENS.md
    //       §6); $model itself when there is none
    public static function figmaValues(array $model): array
    {
        $baseline = self::baseline($model);
        if ($baseline === null) {
            return $model;
        }
        $tokens = self::figmaTokens($model, $baseline)['tokens'];
        $rows = self::rows($model, $baseline);
        $edits = self::editsOf($model, $tokens, $rows);
        if ($edits === []) {
            return $model;
        }
        $source = $model['source'];
        $model = self::write($model, $baseline, $tokens, $rows, array_fill_keys(array_column($edits, 'key'), self::TAKE), ['fingerprint' => $source['fingerprint'] ?? null, 'loadedAt' => $source['loadedAt'] ?? null]);
        foreach ($edits as $edit) {
            if ($edit['kind'] === 'colorGroup') {
                $model = self::groupOn($model, $edit['slug']);
            }
        }

        return $model;
    }

    // Pre:  $tokens are figmaTokens() and $rows rows() of $model against its baseline
    // Post: returns edits() of $model
    private static function editsOf(array $model, array $tokens, array $rows): array
    {
        $edits = [];
        foreach ($rows as $row) {
            if ($row['status'] !== self::SAME) {
                $edits[] = ['key' => $row['key'], 'kind' => $row['kind'], 'slug' => $row['slug'], 'field' => $row['field'], 'figma' => $row['figma'], 'brand' => $row['brand']];
            }
        }
        $filled = array_column($tokens['color'], 'group');
        foreach ($model['colorGroups'] as $group) {
            if (!$group['enabled'] && in_array($group['slug'], $filled, true)) {
                $edits[] = ['key' => "colorGroup:{$group['slug']}", 'kind' => 'colorGroup', 'slug' => $group['slug'], 'field' => 'enabled', 'figma' => 'on', 'brand' => 'off'];
            }
        }

        return $edits;
    }

    // Pre:  $model is a Brand model
    // Post: returns $model with its colour group $slug on (unchanged when it has none)
    private static function groupOn(array $model, string $slug): array
    {
        foreach ($model['colorGroups'] as $i => $group) {
            if ($group['slug'] === $slug) {
                $model['colorGroups'][$i]['enabled'] = true;
            }
        }

        return $model;
    }

    // Pre:  $section is a FigmaFoundations section
    // Post: returns the library names it does not fill, as row keys ('color:secondary-500', 'textStyle:h3',
    //       'radius:full'…), in BrandNames order; secondary's stops only when it fills one of them
    public static function unfilled(array $model, array $section): array
    {
        $tokens = self::figmaTokens($model, $section)['tokens'];
        $groups = array_filter(BrandNames::COLOR_GROUPS, static fn (string $g): bool => $g !== 'secondary' || preg_grep('/^secondary-/', array_keys($tokens['color'])) !== []);
        $names = [
            'color' => BrandNames::stops($groups),
            'textStyle' => BrandNames::TEXT_STYLES,
            'spacing' => BrandNames::SPACING_TOKENS,
            'radius' => BrandNames::RADIUS,
        ];
        $missing = [];
        foreach ($names as $kind => $slugs) {
            foreach ($slugs as $slug) {
                if (!isset($tokens[$kind][$slug])) {
                    $missing[] = "{$kind}:{$slug}";
                }
            }
        }

        return $missing;
    }

    // Pre:  as rows()'s; $f, $b and $base hold the value in a one-item list, or are null where there is no token;
    //       $bound is whether the source holds the token
    // Post: returns the row with its status and default, its values unwrapped
    private static function row(string $key, string $kind, string $slug, ?string $field, ?array $f, ?array $b, ?array $base, bool $bound): array
    {
        $same = static fn (mixed $x, mixed $y): bool => self::canonical($x) === self::canonical($y);
        $status = match (true) {
            $f !== null && $b === null => $bound && $same($f, $base) ? self::CHANGED_BRAND : ($bound ? self::BOTH : self::NEW),
            $f === null => self::REMOVED,
            $same($f, $b) => self::SAME,
            // A token of the Brand's own that a file names too is the person's to choose; a library name is the file's.
            !$bound && !self::library($kind, $slug) => self::BOTH,
            $same($b, $base) => self::CHANGED_FIGMA,
            $same($f, $base) => self::CHANGED_BRAND,
            default => self::BOTH,
        };

        return ['key' => $key, 'kind' => $kind, 'slug' => $slug, 'field' => $field, 'figma' => $f[0] ?? null, 'brand' => $b[0] ?? null, 'base' => $base[0] ?? null, 'status' => $status, 'default' => self::DEFAULTS[$status], 'figmaHas' => $f !== null, 'bound' => $bound];
    }

    // Pre:  $tokens are figmaTokens() of $section for $model; $chosen maps each row key of $rows to its choice
    // Post: returns $model with the choices written (fonts first, so a style or mark names a font by its slug) and its
    //       source the section
    private static function write(array $model, array $section, array $tokens, array $rows, array $chosen, array $meta): array
    {
        $byKind = [];
        foreach ($rows as $row) {
            $byKind[$row['kind']][] = $row;
        }
        foreach (self::KINDS as $kind) {
            foreach ($byKind[$kind] ?? [] as $row) {
                $choice = $chosen[$row['key']] ?? self::KEEP;
                if ($kind === 'color' && $row['status'] === self::SAME && !$row['bound'] && $tokens['color'][$row['slug']]['group'] !== null) {
                    // A stop the file fills for the first time, at the value the Brand has, still turns its group on (a
                    // group the person turned off after a load stays off).
                    $model = self::take($model, $kind, $row['slug'], null, $tokens['color'][$row['slug']]);
                }
                if ($choice === self::REMOVE) {
                    $model = self::remove($model, $kind, $row['slug']);
                } elseif ($choice === self::TAKE && $row['status'] !== self::SAME) {
                    $model = self::take($model, $kind, $row['slug'], $row['field'], $tokens[$kind][$row['slug']]);
                }
            }
        }
        $model = self::pinFonts($model, $rows, $chosen);
        $model['source'] = [
            'fileKey' => $section['source']['fileKey'],
            'fileName' => $section['source']['fileName'],
            'exportedAt' => $section['source']['exportedAt'],
            'fingerprint' => $meta['fingerprint'] ?? null,
            'loadedAt' => $meta['loadedAt'] ?? null,
            'foundations' => array_diff_key($section, ['source' => true]),
        ];

        return $model;
    }

    // Pre:  $token is the section's token of $kind and $slug (figmaTokens()); $field a text style's field, or null for
    //       the whole token
    // Post: returns $model with it written: replaced in place, or appended; a colour of a group turns the group on
    private static function take(array $model, string $kind, string $slug, ?string $field, mixed $token): array
    {
        $font = self::fontFor(...);
        switch ($kind) {
            case 'font':
                $entry = ['slug' => $slug, 'family' => $token, 'source' => 'google', 'url' => '', 'assetUid' => null, 'fallback' => null];

                return self::upsert($model, 'fonts', $slug, $entry);
            case 'color':
                if ($token['group'] !== null) {
                    $model = self::groupOn($model, $token['group']);
                }

                return self::upsert($model, 'colors', $slug, ['slug' => $slug, 'group' => $token['group'], 'hex' => $token['hex'], 'name' => $token['group'] === null ? $token['name'] : '']);
            case 'textStyle':
                $existing = BrandModel::entry($model, 'textStyles', $slug);
                $value = $field === null ? $token : [$field => $token[$field]];
                if (isset($value['font'])) {
                    [$model, $value['font']] = $font($model, $value['font']);
                }
                if ($existing === null) {
                    $body = BrandModel::entry($model, 'textStyles', 'body-md');
                    $style = ['slug' => $slug] + $value;
                    $style['sizes'] ??= $body['sizes'] ?? ['base' => 16];
                    $model['textStyles'][] = $style;

                    return $model;
                }

                $value = array_filter($value, static fn (mixed $v, string $key): bool => $key !== 'sizes' || $v !== null, ARRAY_FILTER_USE_BOTH);

                return self::upsert($model, 'textStyles', $slug, array_merge($existing, array_diff_key($value, $field === null ? ['name' => true] : [])));
            case 'spacing':
            case 'radius':
                $existing = BrandModel::entry($model, $kind, $slug);

                return self::upsert($model, $kind, $slug, ['slug' => $slug, 'value' => $token, 'name' => $existing['name'] ?? '']);
            case 'layout':
                $model['layout']['sectionMax'] = $token;

                return $model;
            case 'mark':
                $existing = BrandModel::entry($model, 'marks', $slug);
                $mark = ['uid' => $existing['uid'] ?? StableUid::forPreset('brand-mark', $slug), 'slug' => $slug] + array_merge(BrandMarks::blank(), $token);
                if ($mark['font'] !== null) {
                    [$model, $mark['font']] = $font($model, $mark['font']);
                }

                return self::upsert($model, 'marks', $slug, $mark);
        }

        return $model;
    }

    // Pre:  $rows are the load's rows and $chosen their choices, written into $model
    // Post: returns $model with each text style and mark the file names drawing the family its rows chose: Figma's
    //       where it took or kept the same, the Brand's where it kept its own, whatever slug that family has once the
    //       load changed the fonts (the principal one's family, for one); a family the Brand lacks becomes a font
    private static function pinFonts(array $model, array $rows, array $chosen): array
    {
        $families = [];
        foreach ($rows as $row) {
            $value = ($chosen[$row['key']] ?? self::KEEP) === self::KEEP && $row['status'] !== self::SAME ? $row['brand'] : $row['figma'];
            if ($row['kind'] === 'textStyle' && $row['field'] === 'font') {
                $families['textStyles'][$row['slug']] = $value;
            } elseif (in_array($row['kind'], ['textStyle', 'mark'], true) && $row['field'] === null && is_array($value)) {
                $families[$row['kind'] === 'mark' ? 'marks' : 'textStyles'][$row['slug']] = $value['font'] ?? null;
            }
        }
        foreach (['textStyles', 'marks'] as $list) {
            foreach ($model[$list] as $i => $entry) {
                $family = $families[$list][$entry['slug']] ?? null;
                if (!is_string($family) || (BrandModel::entry($model, 'fonts', $entry['font'])['family'] ?? null) === $family) {
                    continue;
                }
                [$model, $slug] = self::fontFor($model, $family);
                $model[$list][$i]['font'] = $slug;
            }
        }

        return $model;
    }

    // Pre:  $model is a Brand model
    // Post: returns [$model, the slug of its font of $family]: an existing one, else a new Google font appended
    private static function fontFor(array $model, string $family): array
    {
        foreach ($model['fonts'] as $f) {
            if ($f['family'] === $family) {
                return [$model, $f['slug']];
            }
        }
        $slug = self::fontSlug($model, $family);
        $model['fonts'][] = ['slug' => $slug, 'family' => $family, 'source' => 'google', 'url' => '', 'assetUid' => null, 'fallback' => null];

        return [$model, $slug];
    }

    // Pre:  $kind is one of KINDS but layout; $slug a slug of that list of $model
    // Post: returns $model without that entry
    private static function remove(array $model, string $kind, string $slug): array
    {
        $list = ['font' => 'fonts', 'color' => 'colors', 'textStyle' => 'textStyles', 'spacing' => 'spacing', 'radius' => 'radius', 'mark' => 'marks'][$kind];
        $model[$list] = array_values(array_filter($model[$list], static fn (array $e): bool => $e['slug'] !== $slug));

        return $model;
    }

    // Pre:  $list is a list of $model whose entries have a slug
    // Post: returns $model with the entry of $slug replaced by $entry in place, or $entry appended
    private static function upsert(array $model, string $list, string $slug, array $entry): array
    {
        foreach ($model[$list] as $i => $e) {
            if ($e['slug'] === $slug) {
                $model[$list][$i] = $entry;

                return $model;
            }
        }
        $model[$list][] = $entry;

        return $model;
    }

    // Pre:  none
    // Post: returns whether $slug of $kind is a name every Brand keeps (BrandNames)
    private static function library(string $kind, string $slug): bool
    {
        return match ($kind) {
            'font' => $slug === BrandNames::PRINCIPAL_FONT,
            'color' => in_array($slug, BrandNames::stops(BrandNames::COLOR_GROUPS), true),
            'textStyle' => in_array($slug, BrandNames::TEXT_STYLES, true),
            'spacing' => in_array($slug, BrandNames::SPACING, true),
            'radius' => in_array($slug, BrandNames::RADIUS, true),
            'layout' => true,
            default => false,
        };
    }

    // Pre:  $section is a FigmaFoundations section
    // Post: returns its families, the principal first: its body-md style's, else the one most of its styles use
    //       (the first of them on a tie), then the others in first-use order (styles, then marks)
    private static function families(array $section): array
    {
        $used = [];
        foreach ([...array_column($section['textStyles'], 'family'), ...array_map(static fn (array $m): string => $m['text']['family'] ?? '', $section['marks'] ?? [])] as $family) {
            if ($family !== '') {
                $used[$family] = ($used[$family] ?? 0) + 1;
            }
        }
        if ($used === []) {
            return [];
        }
        $body = array_column($section['textStyles'], 'family', 'slug')['body-md'] ?? '';
        $principal = $body !== '' ? $body : array_keys($used, max($used), true)[0];

        return [$principal, ...array_values(array_diff(array_keys($used), [$principal]))];
    }

    // Pre:  $model is a Brand model
    // Post: returns the slug of the Brand's font of $family, else a new one from the family's name, unique
    private static function fontSlug(array $model, string $family): string
    {
        foreach ($model['fonts'] as $font) {
            if ($font['family'] === $family && $font['slug'] !== BrandNames::PRINCIPAL_FONT) {
                return $font['slug'];
            }
        }
        $base = Slug::kebab($family) !== '' ? Slug::kebab($family) : 'font';
        $taken = array_column($model['fonts'], 'slug');
        $slug = $base;
        for ($i = 2; in_array($slug, $taken, true) || $slug === BrandNames::PRINCIPAL_FONT; $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    // Pre:  none
    // Post: returns a Figma variable or style name with its path spaced ('navy/bg' → 'navy / bg')
    private static function spaced(string $name): string
    {
        return implode(' / ', array_map('trim', explode('/', $name)));
    }

    // Pre:  none
    // Post: returns a px length as the Brand writes it ('12px', '49.128px')
    private static function px(int|float $px): string
    {
        return rtrim(rtrim(sprintf('%.4F', $px), '0'), '.') . 'px';
    }

    // Pre:  none
    // Post: returns $value as comparable text: maps key-sorted, numbers to the millionth
    private static function canonical(mixed $value): string
    {
        $normal = static function (mixed $v) use (&$normal): mixed {
            if (is_array($v)) {
                if (!array_is_list($v)) {
                    ksort($v);
                }

                return array_map($normal, $v);
            }

            return is_int($v) || is_float($v) ? round((float) $v, 6) : $v;
        };

        return (string) json_encode($normal($value));
    }
}
