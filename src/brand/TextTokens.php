<?php

namespace celo4ever\fieldslibrary\brand;

/**
 * A text's style values in the Brand's tokens (docs/specs/BRAND-TOKENS.md §3, §7). Before plugin schema 2.16.0 a text
 * took its Figma text style (textStyle, a ts-<slug> utility with no size) and its size per breakpoint from the Figma
 * size variable of the version's mode (textSize '<size>-<mode>'), with per-mode line heights and letter spacings
 * ('<style>-<mode>'); a library text took its Brand text style in textSize. Now textStyle is the Brand text style,
 * which applies its own size, line height and letter spacing at each breakpoint, and textSize, lineHeight and
 * letterSpacing hold only the overrides a text needs: a style's value at one breakpoint ('<style>--<bp>').
 *
 * convert() works out, at every breakpoint and with the cascade the CSS has, what the old values drew, in the values
 * of the Figma file the Brand was loaded from (its source), and writes the fewest overrides that draw the same under
 * the new ones. The CSS it follows: within a breakpoint an override sorts after fl-text-*; a higher breakpoint's
 * fl-text-* sets the size again, while a line height or letter spacing override, set through --tw-leading and
 * --tw-tracking, holds at every breakpoint above it. The importer writes its texts through it too, so an import and
 * an upgraded preset are the same. Pure.
 *
 * @internal
 */
final class TextTokens
{
    // The breakpoints the cascade runs through, smallest first (controls/breakpoints.php).
    private const BREAKPOINTS = BrandModel::BREAKPOINTS;

    // Pre:  $style is a node's style map; $model the Brand model it is read under (its text styles and source)
    // Post: returns ['style' => $style with textSize, textScale, textStyle, lineHeight and letterSpacing in the new
    //       tokens (each a map in breakpoint order, a map of base alone its plain value, or left out when empty),
    //       'unmapped' => a message per old value the Brand cannot give, left out of the style (its text style's value
    //       applies there)], or null when $style holds no old text value. A library style in textSize of a text with no
    //       textStyle moves to textStyle (the same utility); beside a textStyle it was that style's size, and becomes
    //       its value at each breakpoint; Figma size, line-height and letter-spacing tokens become the overrides the
    //       cascade needs
    public static function convert(array $style, array $model): ?array
    {
        $styles = array_column($model['textStyles'], null, 'slug');
        $sizes = self::map($style['textSize'] ?? null);
        $textStyles = self::map($style['textStyle'] ?? null);
        $isStyle = static fn (mixed $value): bool => is_string($value) && isset($styles[$value]) && !str_contains($value, '--') && !in_array($value, BrandNames::RESERVED_TEXT_STYLES, true);
        $moved = false;
        if ($textStyles === [] && $sizes !== [] && array_filter($sizes, $isStyle) !== []) {
            // The style takes the size's place, so the groups keep their order.
            $next = [];
            foreach ($style as $group => $value) {
                if ($group === 'textSize') {
                    $next['textStyle'] = array_filter($sizes, $isStyle);
                    $next['textSize'] = array_filter($sizes, static fn (mixed $v): bool => !$isStyle($v));
                } else {
                    $next[$group] = $value;
                }
            }
            $style = $next;
            $sizes = $next['textSize'];
            $textStyles = $next['textStyle'];
            $moved = true;
        }
        $copy = FoundationsMerge::baseline($model);
        $tokens = $copy === null ? ['textSize' => [], 'lineHeight' => [], 'letterSpacing' => []] : self::figmaTokens($copy);
        $old = static fn (string $group): bool => array_filter(self::map($style[$group] ?? null), static fn (mixed $value): bool => is_string($value) && isset($tokens[$group][$value])) !== [];
        $mixed = $textStyles !== [] && array_filter($sizes, $isStyle) !== [];
        if (!$mixed && !$old('textSize') && !$old('lineHeight') && !$old('letterSpacing')) {
            return $moved ? ['style' => self::tidy($style), 'unmapped' => []] : null;
        }
        $copy ??= ['textStyles' => [], 'sizes' => []];
        $unmapped = [];
        $owners = [];
        foreach ($copy['textStyles'] as $figmaStyle) {
            if ($figmaStyle['size'] !== null) {
                $owners[$figmaStyle['size']] ??= $figmaStyle['slug'];
            }
        }
        $copyStyles = array_column($copy['textStyles'], null, 'slug');
        $copySizes = array_column($copy['sizes'], 'values', 'slug');
        $styleAt = self::cascade($textStyles);

        // Size: what each breakpoint drew before, then the overrides the new cascade needs.
        $scale = self::map($style['textScale'] ?? null);
        $source = [];
        foreach (self::BREAKPOINTS as $bp) {
            $value = $sizes[$bp] ?? null;
            if (isset($scale[$bp])) {
                $source[$bp] = ['textScale', $scale[$bp], $scale[$bp]];
            } elseif ($isStyle($value)) {
                // Beside a text style, a library style in textSize was that style's size, at every breakpoint.
                $source[$bp] = ['style', $value, null];
            } elseif (is_string($value) && isset($tokens['textSize'][$value])) {
                [$size, $mode] = $tokens['textSize'][$value];
                $owner = $owners[$size] ?? null;
                if ($owner === null || !isset($styles[$owner]['sizes'][$mode])) {
                    $unmapped[] = "textSize {$value}: no text style of the Brand takes the size {$size} at {$mode}";
                    continue;
                }
                $source[$bp] = ['textSize', "{$owner}--{$mode}", $copySizes[$size][$mode]];
            } elseif ($value !== null) {
                $source[$bp] = ['textSize', $value, $value];
            }
        }
        $was = self::cascade($source);
        $styleSize = static function (?string $slug, string $bp) use ($copyStyles, $copySizes, $styles): mixed {
            if ($slug === null) {
                return null;
            }
            $values = isset($copyStyles[$slug]['size']) ? ($copySizes[$copyStyles[$slug]['size']] ?? []) : ($styles[$slug]['sizes'] ?? []);

            return self::at($values, $bp);
        };
        $chosen = [];
        foreach (self::BREAKPOINTS as $bp) {
            $want = $was[$bp] ?? null;
            if ($want === null) {
                continue;
            }
            if ($want[0] === 'style') {
                $values = isset($copyStyles[$want[1]]['size']) ? ($copySizes[$copyStyles[$want[1]]['size']] ?? []) : ($styles[$want[1]]['sizes'] ?? []);
                $key = array_key_last(array_filter(array_intersect_key($values, array_flip(array_slice(self::BREAKPOINTS, 0, (int) array_search($bp, self::BREAKPOINTS, true) + 1)))));
                $want = ['textSize', "{$want[1]}--{$key}", $values[$key] ?? null];
            }
            $draws = self::sizeAt($bp, $chosen, $textStyles, $styleAt, $styleSize);
            if ($draws === null || !self::same($draws, $want[2])) {
                $chosen[$bp] = $want;
            }
        }
        $style['textSize'] = array_map(static fn (array $c): mixed => $c[1], array_filter($chosen, static fn (array $c): bool => $c[0] === 'textSize'));
        $style['textScale'] = array_map(static fn (array $c): mixed => $c[1], array_filter($chosen, static fn (array $c): bool => $c[0] === 'textScale'));

        foreach (['lineHeight' => 'lineHeights', 'letterSpacing' => 'letterSpacings'] as $group => $field) {
            $converted = self::rhythm(self::map($style[$group] ?? null), $group, $field, $tokens[$group], $textStyles, $styleAt, $copyStyles, $styles, $unmapped);
            if ($converted !== null) {
                $style[$group] = $converted;
            }
        }

        return ['style' => self::tidy($style), 'unmapped' => $unmapped];
    }

    // Pre:  $section is a FigmaFoundations section
    // Post: returns the Brand a load of it gives the default Brand (FoundationsMerge::firstLoad()): what convert() reads
    //       a translation of that file's texts under, before any Brand edit
    public static function sectionModel(array $section): array
    {
        return FoundationsMerge::firstLoad(BrandModel::defaults(), $section);
    }

    // Pre:  $values is a line height or letter spacing map (old tokens '<style>-<mode>', literals, exact values);
    //       $tokens the old tokens of $group; $styleAt the text style at each breakpoint
    // Post: returns the map in the new tokens: what each breakpoint drew before (its token's value, else its text
    //       style's single value, as the ts-* utility applied it), with the fewest overrides the new cascade needs (an
    //       override holds at every breakpoint above it); null when $values holds no old token and no text style
    //       changes what it draws
    private static function rhythm(array $values, string $group, string $field, array $tokens, array $textStyles, array $styleAt, array $copyStyles, array $styles, array &$unmapped): ?array
    {
        $single = $field === 'lineHeights' ? 'lineHeight' : 'letterSpacing';
        $drawn = static function (string $slug, string $mode) use ($copyStyles, $field): mixed {
            return self::rhythmValue($copyStyles[$slug] ?? [], $copyStyles[$slug][$field][$mode] ?? null, $field);
        };
        $wanted = [];
        foreach (self::BREAKPOINTS as $bp) {
            $value = $values[$bp] ?? null;
            $slug = $styleAt[$bp] ?? null;
            if (is_string($value) && isset($tokens[$value])) {
                [$token, $mode] = $tokens[$value];
                if (!isset($styles[$token][$field][$mode])) {
                    $unmapped[] = "{$group} {$value}: the Brand's text style {$token} has no value of its own at {$mode}";
                } else {
                    // A style with one value gives no override token: the cascade below decides whether one is needed.
                    $wanted[$bp] = [count($styles[$token][$field]) > 1 ? "{$token}--{$mode}" : null, $drawn($token, $mode)];
                }
            } elseif ($value !== null) {
                $wanted[$bp] = [$value, $value];
            } elseif (isset($textStyles[$bp]) && $slug !== null && isset($copyStyles[$slug])) {
                // The old utility applied its style's single value at every breakpoint it was set at.
                $wanted[$bp] = [null, self::rhythmValue($copyStyles[$slug], $copyStyles[$slug][$single], $field)];
            }
        }
        $was = self::cascade($wanted);
        $next = [];
        $override = null;
        foreach (self::BREAKPOINTS as $bp) {
            $want = $was[$bp] ?? null;
            if ($want === null) {
                continue;
            }
            $slug = $styleAt[$bp] ?? null;
            $draws = $override ?? ($slug === null ? null : self::rhythmValue($copyStyles[$slug] ?? $styles[$slug] ?? [], self::at(self::copyRhythm($copyStyles[$slug] ?? null, $field) ?? ($styles[$slug][$field] ?? []), $bp), $field));
            if ($draws !== null && self::same($draws, $want[1])) {
                continue;
            }
            $key = $want[0] ?? self::keyFor($slug, $want[1], $field, $copyStyles, $styles);
            if ($key === null) {
                $unmapped[] = "{$group} at {$bp}: no token of the Brand draws " . json_encode($want[1]);
                continue;
            }
            $next[$bp] = $key;
            $override = $want[1];
        }

        return $next === $values ? null : $next;
    }

    // Pre:  $slug is a text style; $value the value it should draw
    // Post: returns the key of the style's value at a breakpoint ('<slug>--<bp>') that draws $value, or null
    private static function keyFor(?string $slug, mixed $value, string $field, array $copyStyles, array $styles): ?string
    {
        if ($slug === null || count($styles[$slug][$field] ?? []) < 2) {
            return null;
        }
        foreach (self::copyRhythm($copyStyles[$slug] ?? null, $field) ?? $styles[$slug][$field] as $bp => $raw) {
            if (self::same(self::rhythmValue($copyStyles[$slug] ?? $styles[$slug], $raw, $field), $value)) {
                return "{$slug}--{$bp}";
            }
        }

        return null;
    }

    // Pre:  $figmaStyle is a source text style, or null
    // Post: returns its values per breakpoint of $field ('lineHeights' or 'letterSpacings') as the Brand holds them
    //       (FoundationsMerge::figmaTokens()), or null for no style
    private static function copyRhythm(?array $figmaStyle, string $field): ?array
    {
        if ($figmaStyle === null) {
            return null;
        }

        return $figmaStyle[$field] ?? ['base' => $figmaStyle[$field === 'lineHeights' ? 'lineHeight' : 'letterSpacing']];
    }

    // Pre:  $style is a text style (source or Brand); $raw one of its line heights or letter spacings
    // Post: returns the value as drawn, comparable: a line height with its unit ([ratio, 'percent'|'ratio'], or
    //       'normal' for Figma's AUTO), a letter spacing as is; null for none
    private static function rhythmValue(array $style, mixed $raw, string $field): mixed
    {
        // Figma's AUTO line height (none in the file's style, unit auto in the Brand's) is CSS normal.
        if ($field === 'lineHeights' && (($style['lineHeightUnit'] ?? null) === 'auto' || ($raw === null && array_key_exists('lineHeight', $style) && $style['lineHeight'] === null))) {
            return 'normal';
        }
        if ($raw === null) {
            return null;
        }

        return $field === 'lineHeights' ? [$raw, ($style['lineHeightUnit'] ?? null) === 'percent' ? 'percent' : 'ratio'] : $raw;
    }

    // Pre:  $overrides maps a breakpoint to a size override chosen so far ([group, key, the value it draws]);
    //       $textStyles the node's textStyle map; $styleSize gives a style's size at a breakpoint
    // Post: returns what the new CSS draws at $bp: the override or text style of the highest breakpoint up to $bp that
    //       sets either (the override when both), as a comparable value; null when neither is set
    private static function sizeAt(string $bp, array $overrides, array $textStyles, array $styleAt, \Closure $styleSize): mixed
    {
        foreach (array_reverse(array_slice(self::BREAKPOINTS, 0, (int) array_search($bp, self::BREAKPOINTS, true) + 1)) as $at) {
            if (isset($overrides[$at])) {
                return $overrides[$at][2];
            }
            if (isset($textStyles[$at])) {
                return $styleSize($styleAt[$bp] ?? null, $bp);
            }
        }

        return null;
    }

    // Pre:  $copy is a source section
    // Post: returns the old tokens it gave: 'textSize' token => [size, mode], 'lineHeight' and 'letterSpacing' token
    //       => [style, mode]
    private static function figmaTokens(array $copy): array
    {
        $tokens = ['textSize' => [], 'lineHeight' => [], 'letterSpacing' => []];
        foreach ($copy['sizes'] as $size) {
            foreach (array_keys($size['values']) as $mode) {
                $tokens['textSize']["{$size['slug']}-{$mode}"] = [$size['slug'], $mode];
            }
        }
        foreach ($copy['textStyles'] as $style) {
            foreach (['lineHeight' => 'lineHeights', 'letterSpacing' => 'letterSpacings'] as $group => $field) {
                foreach (array_keys($style[$field] ?? []) as $mode) {
                    $tokens[$group]["{$style['slug']}-{$mode}"] = [$style['slug'], $mode];
                }
            }
        }

        return $tokens;
    }

    // Pre:  $values maps some breakpoints to a value
    // Post: returns each breakpoint of BREAKPOINTS => the value of the highest breakpoint up to it that has one
    private static function cascade(array $values): array
    {
        $out = [];
        $current = null;
        foreach (self::BREAKPOINTS as $bp) {
            if (array_key_exists($bp, $values)) {
                $current = $values[$bp];
            }
            if ($current !== null) {
                $out[$bp] = $current;
            }
        }

        return $out;
    }

    // Pre:  $values maps some breakpoints to a value
    // Post: returns the value at the highest of them up to $bp, or null
    private static function at(array $values, string $bp): mixed
    {
        return self::cascade($values)[$bp] ?? null;
    }

    // Pre:  none
    // Post: returns whether two drawn values are the same (numbers to the thousandth)
    private static function same(mixed $a, mixed $b): bool
    {
        $norm = static fn (mixed $v): mixed => is_int($v) || is_float($v) ? round((float) $v, 3) : (is_array($v) ? array_map(static fn (mixed $x): mixed => is_int($x) || is_float($x) ? round((float) $x, 3) : $x, $v) : $v);

        return $norm($a) === $norm($b);
    }

    // Pre:  none
    // Post: returns a style value as a breakpoint map: a plain value is base's; [] for none
    private static function map(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        return $value === null || $value === '' ? [] : ['base' => $value];
    }

    // Pre:  $style is a node style map
    // Post: returns it with each text group's map in breakpoint order, a map of base alone as its plain value, and an
    //       empty one left out
    private static function tidy(array $style): array
    {
        foreach (['textStyle', 'textSize', 'textScale', 'lineHeight', 'letterSpacing'] as $group) {
            if (!array_key_exists($group, $style)) {
                continue;
            }
            $map = self::map($style[$group]);
            $ordered = array_intersect_key(array_replace(array_fill_keys(self::BREAKPOINTS, null), $map), $map);
            if ($ordered === []) {
                unset($style[$group]);
            } else {
                $style[$group] = array_keys($ordered) === ['base'] ? $ordered['base'] : $ordered;
            }
        }

        return $style;
    }
}
