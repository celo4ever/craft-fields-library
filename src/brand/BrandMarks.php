<?php

namespace celo4ever\fieldslibrary\brand;

use celo4ever\fieldslibrary\helpers\Slug;

/**
 * The Brand's text marks (docs/figma/TEXT-MARKS.md): the marks a site defines on the Brand page and the ones a Figma
 * file's foundations declare (Marks/<name>, poured in by FoundationsMerge), in one list. A mark is {uid, name, slug,
 * color, fill, font, weight, italic, letterSpacing, size, case, decoration}:
 * - color null, 'gradient' (the Brand's gradient), the slug of a colour the CSS draws (BrandModel::activeColors()) or
 *   a keyword, white or black;
 * - fill a Figma fill the colour cannot say: {color, opacity} below full opacity, or {gradient {angle, stops [{color
 *   (a colour slug, or null for none), opacity, position}]}}; a mark has a color or a fill;
 * - font the slug of one of the Brand's fonts; weight 100 to 900; italic true, false (upright) or null;
 *   letterSpacing in em; size the slug of a text style whose size it takes; decoration and case as a Figma mark's.
 * A property left null is the text's own. Its class is fl-mark-<slug>, the slug fixed when the mark is made, since
 * content stores the class. Pure: no Craft.
 *
 * @internal
 */
final class BrandMarks
{
    public const GRADIENT = 'gradient';

    // The keywords a mark may paint with beside the Brand's colours (a Figma file's white and black), and their hex.
    public const KEYWORDS = ['white' => '#ffffff', 'black' => '#000000'];

    // A gradient paints the text through its background: the background clipped to the glyphs, which are clear.
    private const CLIP = ['-webkit-background-clip: text;', 'background-clip: text;', '-webkit-text-fill-color: transparent;', 'color: transparent;'];

    // Pre:  none
    // Post: returns a mark's properties, each unset ('' for the name)
    public static function blank(): array
    {
        return ['name' => '', 'color' => null, 'fill' => null, 'font' => null, 'weight' => null, 'italic' => null, 'letterSpacing' => null, 'size' => null, 'case' => null, 'decoration' => null];
    }

    // Pre:  $stored is a stored marks map, uid => {name, slug, sortOrder, and each property it sets}, or anything else
    //       for none
    // Post: returns the marks as a list ordered by sortOrder, then name, then uid, each with every property (null when
    //       unset); entries that are not maps are left out
    public static function fromConfig(mixed $stored): array
    {
        $marks = [];
        foreach (is_array($stored) ? $stored : [] as $uid => $mark) {
            if (!is_array($mark)) {
                continue;
            }
            $marks[] = ['order' => (int) ($mark['sortOrder'] ?? 0)] + self::mark((string) $uid, $mark);
        }
        usort($marks, static fn (array $a, array $b): int => [$a['order'], $a['name'], $a['uid']] <=> [$b['order'], $b['name'], $b['uid']]);

        return array_map(static fn (array $mark): array => array_diff_key($mark, ['order' => true]), $marks);
    }

    // Pre:  $marks are a model's marks
    // Post: returns them as Project Config stores them: uid => {name, slug, sortOrder (the list position), and each
    //       property the mark sets}
    public static function toConfig(array $marks): array
    {
        $config = [];
        foreach (array_values($marks) as $i => $mark) {
            $config[$mark['uid']] = ['name' => $mark['name'], 'slug' => $mark['slug'], 'sortOrder' => $i]
                + array_filter(array_diff_key($mark, ['uid' => true, 'name' => true, 'slug' => true]), static fn (mixed $value): bool => $value !== null);
        }

        return $config;
    }

    // Pre:  $model is a Brand model
    // Post: returns one rule per mark ('.fl-mark-<slug> {…}') through the Brand's variables: its colour, fill or
    //       gradient, its font and its size; '' without marks. Throws \InvalidArgumentException for a mark the
    //       validator refuses, which could leave its place in the CSS
    public static function css(array $model): string
    {
        $blocks = [];
        foreach ($model['marks'] ?? [] as $mark) {
            $declarations = self::declarations($mark, $model, static fn (string $slug): string => 'var(' . BrandModel::colorVar($model, $slug) . ')', 'var(--fl-gradient)', static fn (string $font): string => "var(--fl-font-{$font})", true);
            $blocks[] = '.' . TextMarks::className($mark['slug']) . " {\n" . implode("\n", array_map(static fn (string $line): string => "  {$line}", $declarations)) . "\n}";
        }

        return implode("\n\n", $blocks);
    }

    // Pre:  $model is a Brand model
    // Post: returns the CSS that draws each mark in a CKEditor field of the control panel, which holds no Brand
    //       variable: '.ck-content .fl-mark-<slug> {…}' with each colour's hex, each font's family and no size, so a
    //       marked word keeps the editor's size; '' without marks
    public static function editorCss(array $model): string
    {
        $rules = [];
        foreach ($model['marks'] ?? [] as $mark) {
            $rules[] = '.ck-content .' . TextMarks::className($mark['slug']) . ' { ' . implode(' ', self::inline($mark, $model, false)) . ' }';
        }

        return implode("\n", $rules);
    }

    // Pre:  $model is a Brand model
    // Post: returns each mark's slug => {name, css}: its declarations with each colour's hex, each font's family and its
    //       size at base in px, for a page that holds no Brand variable (the Brand page's specimens)
    public static function specimens(array $model): array
    {
        $specimens = [];
        foreach ($model['marks'] ?? [] as $mark) {
            $specimens[$mark['slug']] = ['name' => $mark['name'], 'css' => implode(' ', self::inline($mark, $model, true))];
        }

        return $specimens;
    }

    // Pre:  none
    // Post: returns whether $weight is 100 to 900 in steps of 100
    public static function weight(mixed $weight): bool
    {
        return is_int($weight) && $weight >= 100 && $weight <= 900 && $weight % 100 === 0;
    }

    // Pre:  $model is a Brand model
    // Post: returns whether the Brand's gradient is drawn: on, with both ends colours the CSS draws (BrandCss)
    public static function gradientActive(array $model): bool
    {
        $colors = BrandModel::activeColors($model);
        $gradient = $model['gradient'];

        return $gradient['enabled'] && isset($colors[(string) $gradient['from']], $colors[(string) $gradient['to']]);
    }

    // Pre:  $mark is a mark of $model
    // Post: returns its declarations with hex colours and font families; its size at base in px when $size
    private static function inline(array $mark, array $model, bool $size): array
    {
        $colors = BrandModel::activeColors($model) + self::KEYWORDS;
        $hex = static fn (string $slug): string => $colors[$slug];
        $gradient = self::gradientActive($model) ? "linear-gradient(90deg, {$hex((string) $model['gradient']['from'])}, {$hex((string) $model['gradient']['to'])})" : '';
        $lines = self::declarations($mark, $model, $hex, $gradient, static fn (string $font): string => FontFallback::stack(BrandModel::entry($model, 'fonts', $font)['family'] ?? ''), false);
        $base = $mark['size'] === null ? null : (BrandModel::entry($model, 'textStyles', $mark['size'])['sizes']['base'] ?? null);
        if ($size && $base !== null) {
            $lines[] = 'font-size: ' . self::number($base) . 'px;';
        }

        return $lines;
    }

    // Pre:  $mark is a mark of $model; $color gives the CSS of a colour slug, $gradient the Brand gradient's and $font
    //       a font's family; $size whether to write its size (through its text style's variable)
    // Post: returns its declarations ('property: value;'), only for what it sets. Throws \InvalidArgumentException for
    //       a slug, colour, gradient, font, weight, size, decoration or case the validator refuses
    private static function declarations(array $mark, array $model, \Closure $color, string $gradient, \Closure $font, bool $size): array
    {
        $refuse = static fn (string $what, mixed $value): \InvalidArgumentException => new \InvalidArgumentException("The brand CSS would hold the text mark {$what} " . json_encode($value) . '.');
        if (Slug::kebab((string) $mark['slug']) !== $mark['slug']) {
            throw $refuse('slug', $mark['slug']);
        }
        $active = BrandModel::activeColors($model);
        $paint = static function (?string $slug, int|float $opacity) use ($color, $active, $refuse): string {
            if ($slug === null || $opacity <= 0) {
                return 'transparent';
            }
            if (!isset($active[$slug]) && !isset(self::KEYWORDS[$slug])) {
                throw $refuse('colour', $slug);
            }

            return $opacity >= 1 ? $color($slug) : 'color-mix(in srgb, ' . $color($slug) . ' ' . self::number($opacity * 100) . '%, transparent)';
        };
        $lines = [];
        $fill = $mark['fill'];
        if ($mark['color'] === self::GRADIENT) {
            if (!self::gradientActive($model)) {
                throw $refuse('gradient', $mark['color']);
            }
            array_push($lines, "background-image: {$gradient};", ...self::CLIP);
        } elseif ($mark['color'] !== null) {
            $lines[] = 'color: ' . $paint($mark['color'], 1) . ';';
        } elseif (isset($fill['gradient'])) {
            $stops = array_map(static fn (array $stop): string => $paint($stop['color'], $stop['opacity']) . ' ' . self::number($stop['position']) . '%', $fill['gradient']['stops']);
            array_push($lines, 'background-image: linear-gradient(' . self::number($fill['gradient']['angle']) . 'deg, ' . implode(', ', $stops) . ');', ...self::CLIP);
        } elseif ($fill !== null) {
            $lines[] = 'color: ' . $paint($fill['color'] ?? null, $fill['opacity'] ?? 1) . ';';
        }
        if ($mark['font'] !== null) {
            if (BrandModel::entry($model, 'fonts', $mark['font']) === null) {
                throw $refuse('font', $mark['font']);
            }
            $lines[] = 'font-family: ' . $font($mark['font']) . ';';
        }
        if ($mark['weight'] !== null) {
            if (!self::weight($mark['weight'])) {
                throw $refuse('weight', $mark['weight']);
            }
            $lines[] = "font-weight: {$mark['weight']};";
        }
        if ($mark['italic'] !== null) {
            $lines[] = 'font-style: ' . ($mark['italic'] ? 'italic' : 'normal') . ';';
        }
        if ($mark['letterSpacing'] !== null) {
            $lines[] = 'letter-spacing: ' . self::number($mark['letterSpacing']) . 'em;';
        }
        if ($mark['case'] !== null) {
            if (!in_array($mark['case'], FigmaFoundations::CASES, true)) {
                throw $refuse('case', $mark['case']);
            }
            $lines[] = (str_ends_with($mark['case'], 'small-caps') ? 'font-variant-caps: ' : 'text-transform: ') . $mark['case'] . ';';
        }
        if ($mark['decoration'] !== null) {
            if (!in_array($mark['decoration'], FigmaFoundations::DECORATIONS, true)) {
                throw $refuse('decoration', $mark['decoration']);
            }
            $lines[] = "text-decoration-line: {$mark['decoration']};";
        }
        if ($mark['size'] !== null) {
            if (BrandModel::entry($model, 'textStyles', $mark['size']) === null || Slug::kebab($mark['size']) !== $mark['size']) {
                throw $refuse('size', $mark['size']);
            }
            if ($size) {
                $lines[] = "font-size: var(--fl-text-{$mark['size']});";
            }
        }

        return $lines;
    }

    // Pre:  $uid is the mark's uid; $stored its stored map
    // Post: returns the mark with every property, each unset or invalid one null
    private static function mark(string $uid, array $stored): array
    {
        $text = static fn (string $key): ?string => is_string($stored[$key] ?? null) && $stored[$key] !== '' ? $stored[$key] : null;
        $number = static fn (mixed $value): int|float|null => is_numeric($value) ? self::cast($value) : null;
        $fill = is_array($stored['fill'] ?? null) ? $stored['fill'] : null;

        return [
            'uid' => $uid,
            'name' => (string) ($stored['name'] ?? ''),
            'slug' => (string) ($stored['slug'] ?? ''),
            'color' => $text('color'),
            'fill' => $fill === null ? null : (is_array($fill['gradient'] ?? null) ? ['gradient' => [
                'angle' => self::cast($fill['gradient']['angle'] ?? 0),
                'stops' => array_map(static fn (array $stop): array => [
                    'color' => is_string($stop['color'] ?? null) && $stop['color'] !== '' ? $stop['color'] : null,
                    'opacity' => self::cast($stop['opacity'] ?? 1),
                    'position' => self::cast($stop['position'] ?? 0),
                ], array_values(array_filter(is_array($fill['gradient']['stops'] ?? null) ? $fill['gradient']['stops'] : [], 'is_array'))),
            ]] : ['color' => is_string($fill['color'] ?? null) && $fill['color'] !== '' ? $fill['color'] : null, 'opacity' => self::cast($fill['opacity'] ?? 1)]),
            'font' => $text('font'),
            'weight' => is_numeric($stored['weight'] ?? null) ? (int) $stored['weight'] : null,
            'italic' => is_bool($stored['italic'] ?? null) ? $stored['italic'] : null,
            'letterSpacing' => $number($stored['letterSpacing'] ?? null),
            'size' => $text('size'),
            'case' => $text('case'),
            'decoration' => $text('decoration'),
        ];
    }

    // Pre:  $value is numeric
    // Post: returns it as an int when integral, a float otherwise
    private static function cast(mixed $value): int|float
    {
        $n = (float) $value;

        return floor($n) === $n ? (int) $n : $n;
    }

    // Pre:  none
    // Post: returns the number as CSS text, to the ten-thousandth, never in exponent form
    private static function number(int|float $n): string
    {
        if (is_int($n) || floor($n) === $n) {
            return (string) (int) $n;
        }

        return rtrim(rtrim(sprintf('%.4F', $n), '0'), '.');
    }
}
