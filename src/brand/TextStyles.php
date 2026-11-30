<?php

namespace celo4ever\fieldslibrary\brand;

/**
 * The CSS of the Brand's text styles (docs/specs/BRAND-TOKENS.md §3): each style's variables, at its base breakpoint on
 * :root and at another one in that breakpoint's media query; each value it sets at a breakpoint as a constant too
 * (--fl-text-<slug>--<bp>, and --fl-leading-/--fl-tracking-<slug>--<bp> for a style whose line height or letter
 * spacing varies), the overrides a preset's textSize, lineHeight and letterSpacing reference; and one Tailwind utility
 * per style, fl-text-<slug>, that applies its size, weight, line height, family, letter spacing, and its italic and case
 * when it sets them. A weight, line height or letter spacing the element sets itself (Tailwind's font-*, leading-* and
 * tracking-* utilities) sets the variable each declaration reads first, so it wins at every breakpoint; the property
 * rules that keep those variables from inheriting are in resources/css/type-scale.css. A size the element sets itself
 * ([font-size:…]) sorts after the utility at its breakpoint and wins there. A line height in Figma's percent unit is
 * rounded to the pixel at the element's own size, as Figma lays it out, in its variables: every utility is the same
 * whatever the Brand, since a page drawn under another Brand (a docs preview, rootCss()) changes only the variables.
 * Pure.
 *
 * @internal
 */
final class TextStyles
{
    // The min width of each breakpoint above base, Tailwind's defaults (controls/breakpoints.php names them).
    public const MIN_WIDTHS = ['sm' => '40rem', 'md' => '48rem', 'lg' => '64rem', 'xl' => '80rem'];

    // Pre:  $model is a Brand model
    // Post: returns bp => ('--fl-text-*' => value) for base and every breakpoint a style sets a value at, in
    //       BrandModel::BREAKPOINTS order: at base
    //       each style's size (px), weight, line height (leading()), family (its font's stack), letter spacing (em),
    //       and its italic (-style) and case (-case) when set; at another breakpoint only the size, line height and
    //       letter spacing it sets there. Throws \InvalidArgumentException for a slug that could leave its place in the
    //       CSS
    public static function declarations(array $model): array
    {
        $byBp = array_fill_keys(BrandModel::BREAKPOINTS, []);
        foreach ($model['textStyles'] as $style) {
            $s = self::slug($style['slug']);
            $font = BrandModel::styleFont($model, $style);
            foreach (BrandModel::BREAKPOINTS as $bp) {
                $vars = [];
                if (isset($style['sizes'][$bp])) {
                    $vars["--fl-text-{$s}"] = self::number($style['sizes'][$bp]) . 'px';
                }
                if ($bp === 'base') {
                    $vars["--fl-text-{$s}-weight"] = self::number($style['weight']);
                }
                if (isset($style['lineHeights'][$bp])) {
                    $vars["--fl-text-{$s}-leading"] = self::leading($style, $style['lineHeights'][$bp]);
                }
                if ($bp === 'base') {
                    $vars["--fl-text-{$s}-family"] = FontFallback::stack($font['family'] ?? '');
                }
                if (isset($style['letterSpacings'][$bp])) {
                    $vars["--fl-text-{$s}-tracking"] = self::number($style['letterSpacings'][$bp]) . 'em';
                }
                if ($bp === 'base' && $style['italic']) {
                    $vars["--fl-text-{$s}-style"] = 'italic';
                }
                if ($bp === 'base' && $style['case'] !== null) {
                    $vars["--fl-text-{$s}-case"] = self::textCase($style['case']);
                }
                $byBp[$bp] = [...$byBp[$bp], ...$vars];
            }
        }

        // Smallest first, so a wider breakpoint's media query comes later and wins.
        return ['base' => $byBp['base']] + array_filter($byBp);
    }

    // Pre:  $model is a Brand model
    // Post: returns ('--fl-*' => value) of every style's value at each breakpoint it sets one at, in its order: the
    //       size of each (--fl-text-<slug>--<bp>), and the line height and letter spacing of a style whose value varies
    //       per breakpoint (--fl-leading-<slug>--<bp>, --fl-tracking-<slug>--<bp>). Throws \InvalidArgumentException
    //       for a slug that could leave its place in the CSS
    public static function constants(array $model): array
    {
        $vars = [];
        foreach ($model['textStyles'] as $style) {
            $s = self::slug($style['slug']);
            foreach ($style['sizes'] as $bp => $px) {
                $vars["--fl-text-{$s}--{$bp}"] = self::number($px) . 'px';
            }
            foreach (count($style['lineHeights']) > 1 ? $style['lineHeights'] : [] as $bp => $ratio) {
                $vars["--fl-leading-{$s}--{$bp}"] = self::leading($style, $ratio);
            }
            foreach (count($style['letterSpacings']) > 1 ? $style['letterSpacings'] : [] as $bp => $em) {
                $vars["--fl-tracking-{$s}--{$bp}"] = self::number($em) . 'em';
            }
        }

        return $vars;
    }

    // Pre:  $model is a Brand model
    // Post: returns the registry tokens of the overrides constants() writes: 'sizes' (every style's '<slug>--<bp>'),
    //       'leading' and 'tracking' (those of a style whose value varies), each in the styles' order
    public static function tokens(array $model): array
    {
        $tokens = ['sizes' => [], 'leading' => [], 'tracking' => []];
        foreach ($model['textStyles'] as $style) {
            foreach (['sizes' => 'sizes', 'leading' => 'lineHeights', 'tracking' => 'letterSpacings'] as $set => $field) {
                foreach ($set === 'sizes' || count($style[$field]) > 1 ? array_keys($style[$field]) : [] as $bp) {
                    $tokens[$set][] = "{$style['slug']}--{$bp}";
                }
            }
        }

        return $tokens;
    }

    // Pre:  $model is a Brand model
    // Post: returns the lines of one media query per breakpoint above base that declarations() gives values at:
    //       '@media (width >= <min>) {', ':root {' with each value, closed
    public static function media(array $model): array
    {
        $lines = [];
        foreach (self::declarations($model) as $bp => $vars) {
            if ($bp === 'base') {
                continue;
            }
            array_push($lines, '', "@media (width >= " . self::MIN_WIDTHS[$bp] . ') {', '  :root {');
            foreach ($vars as $name => $value) {
                $lines[] = "    {$name}: {$value};";
            }
            array_push($lines, '  }', '}');
        }

        return $lines;
    }

    // Pre:  $model is a Brand model
    // Post: returns one Tailwind utility per text style, '@utility fl-text-<slug> {…}', then the @source line that
    //       compiles each at every breakpoint, so the editor's preview draws a new choice before the site builds again
    public static function utilities(array $model): string
    {
        $blocks = [];
        $slugs = [];
        foreach ($model['textStyles'] as $style) {
            $s = self::slug($style['slug']);
            $slugs[] = $s;
            $blocks[] = implode("\n", [
                "@utility fl-text-{$s} {",
                "  font-size: var(--fl-text-{$s});",
                "  font-weight: var(--tw-font-weight, var(--fl-text-{$s}-weight));",
                "  line-height: var(--tw-leading, var(--fl-text-{$s}-leading));",
                "  font-family: var(--fl-text-{$s}-family);",
                "  letter-spacing: var(--tw-tracking, var(--fl-text-{$s}-tracking));",
                ...($style['italic'] ? ["  font-style: var(--fl-text-{$s}-style);"] : []),
                ...($style['case'] === null ? [] : ['  ' . (str_ends_with($style['case'], 'small-caps') ? 'font-variant-caps' : 'text-transform') . ": var(--fl-text-{$s}-case);"]),
                '}',
            ]);
        }
        $prefixes = implode(',', array_map(static fn (string $bp): string => $bp === 'base' ? '' : "{$bp}:", BrandModel::BREAKPOINTS));
        $blocks[] = "@source inline(\"{{$prefixes}}fl-text-{" . implode(',', $slugs) . '}");';

        return implode("\n\n", $blocks);
    }

    // Pre:  $style is a text style; $ratio one of its line heights
    // Post: returns it as the value of its variable: unitless, rounded to the pixel at the element's size
    //       ('round(<ratio>em, 1px)', resolved where it is used) for Figma's percent unit, or normal (the font's own,
    //       Figma's AUTO) for the unit auto
    private static function leading(array $style, int|float $ratio): string
    {
        return match ($style['lineHeightUnit']) {
            'percent' => 'round(' . self::number($ratio) . 'em, 1px)',
            'auto' => 'normal',
            default => self::number($ratio),
        };
    }

    // Pre:  none
    // Post: returns $case when it is one of FigmaFoundations::CASES; throws \InvalidArgumentException otherwise
    private static function textCase(string $case): string
    {
        if (!in_array($case, FigmaFoundations::CASES, true)) {
            throw new \InvalidArgumentException('The brand CSS would hold the case ' . json_encode($case) . '.');
        }

        return $case;
    }

    // Pre:  none
    // Post: returns $slug when it is kebab-case; throws \InvalidArgumentException otherwise
    private static function slug(string $slug): string
    {
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) !== 1) {
            throw new \InvalidArgumentException('The brand CSS would hold the text style ' . json_encode($slug) . '.');
        }

        return $slug;
    }

    // Pre:  none
    // Post: returns the number as CSS text: integral values without a fraction, others in decimals to the millionth,
    //       never in exponent form (6.9E-5 is 0.000069), as the page's twin writes them (css.ts)
    private static function number(int|float $n): string
    {
        if (is_int($n) || floor($n) === $n) {
            return (string) (int) $n;
        }
        $text = rtrim(rtrim(sprintf('%.6F', $n), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }
}
