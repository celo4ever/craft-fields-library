<?php

namespace celo4ever\fieldslibrary\render;

use celo4ever\fieldslibrary\brand\BrandGrounds;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\helpers\Contrast;

/**
 * A Section's colours handed on from the Section before (#369 3A, docs/specs/MOTION.md). CSS cannot read another
 * element's colours, so the renderer carries each page block's band to the next block's root: a band is the root's
 * Background tone and its background colour at each breakpoint, and one that paints a picture, a video or a background
 * no colour names (a gradient) hands nothing. A root whose Color from the Section before is on takes data-fl-before (the
 * tone before, or none) and --fl-before-bg (with -sm, -md… where it changes by width), which resources/css/grounds.css
 * and motion.css read; and --fl-hand-switch, the point of the travel at which its texts switch from the tone before to
 * its own. That point is where the texts of both tones read best on the blended background: the one whose worst moment,
 * the least contrast of a text ink on it over what that ink needs, is the best. Pure: no Craft.
 *
 * @internal
 */
final class HandOff
{
    // The band of no block: the page, with no colour of its own and the page's tone.
    public const PAGE = ['tone' => 'page', 'colours' => ['base' => 'transparent']];

    // The text inks and the contrast each needs on its background (WCAG 2.2 SC 1.4.3): a title's 3:1 for the strong
    // ones, a text's 4.5:1 for the others.
    private const TEXT_INKS = ['ink-strong' => 3.0, 'ink' => 3.0, 'ink-body' => 4.5, 'ink-soft' => 4.5, 'ink-muted' => 4.5, 'ink-accent' => 4.5, 'ink-accent-strong' => 4.5];

    // The steps the travel is read in.
    private const STEPS = 100;

    // A background colour the registry compiles: a keyword, or a Brand colour's variable, at an alpha or not.
    private const CLASS_COLOUR = '/^bg-(?:(white|black|transparent)|\[(var\(--fl-[a-z0-9-]+\))\])(?:\/(\d{1,3}))?$/D';

    // A colour band() gives at an alpha.
    private const MIXED = '/^color-mix\(in srgb, (.+) (\d{1,3})%, transparent\)$/D';

    // Pre:  $style is a root node's style settings; $picture is whether its block paints a picture or a video behind it
    // Post: returns its band: {tone: its Background tone, page when it sets none; colours: breakpoint => the CSS colour
    //       of its background at the base state, at the first breakpoint and at each one where it changes, transparent
    //       where it sets none}; null when it paints a picture or a video, or a background no colour names at any width
    public static function band(array $style, bool $picture, Registry $registry): ?array
    {
        if ($picture) {
            return null;
        }
        $values = is_array($style['bgColor'] ?? null) ? $style['bgColor'] : (is_string($style['bgColor'] ?? null) ? ['base' => $style['bgColor']] : []);
        $colours = [];
        $last = null;
        foreach (array_column($registry->breakpoints(), 'key') as $breakpoint) {
            $colour = $last ?? 'transparent';
            if (is_string($values[$breakpoint] ?? null)) {
                $class = $registry->classFor('bgColor', $values[$breakpoint]);
                $colour = $class === null ? null : self::colour($class);
                if ($colour === null) {
                    return null;
                }
            }
            if ($colour !== $last) {
                $colours[$breakpoint] = $colour;
                $last = $colour;
            }
        }

        return ['tone' => is_string($style['ground'] ?? null) ? $style['ground'] : 'page', 'colours' => $colours];
    }

    // Pre:  $before is the band of the page block before (null when it hands nothing, PAGE when none precedes); $own the
    //       band of this block (null when it paints no solid colour); $model the Brand model; $breakpoints the registry's
    //       keys, narrowest first
    // Post: returns the attributes of this block's root: data-fl-before (the tone before, or none) and the style that
    //       gives --fl-before-bg and --fl-hand-switch at the first breakpoint and, as -<breakpoint>, at each one where
    //       they change; none and '' when either band is null: a change of colour under a picture that still shows, or
    //       from one, would leave texts in inks drawn for another background
    public static function attributes(?array $before, ?array $own, array $model, array $breakpoints): array
    {
        if ($before === null || $own === null) {
            return ['data-fl-before' => 'none', 'style' => ''];
        }
        $hex = BrandModel::activeColors($model) + ['white' => '#ffffff', 'black' => '#000000'];
        $inks = BrandGrounds::colours($model);
        $declarations = [];
        $last = ['bg' => null, 'switch' => null];
        foreach ($breakpoints as $index => $breakpoint) {
            $from = self::at($before['colours'], $breakpoint, $breakpoints);
            $at = self::switchAt($before['tone'], $from, $own['tone'], self::at($own['colours'], $breakpoint, $breakpoints), $hex, $inks);
            $suffix = $index === 0 ? '' : "-{$breakpoint}";
            foreach (['bg' => $from, 'switch' => sprintf('%.2f', $at)] as $name => $value) {
                if ($value !== $last[$name]) {
                    $declarations[] = ($name === 'bg' ? '--fl-before-bg' : '--fl-hand-switch') . "{$suffix}: {$value}";
                    $last[$name] = $value;
                }
            }
        }

        return ['data-fl-before' => $before['tone'], 'style' => implode('; ', $declarations)];
    }

    // Pre:  $beforeTone and $ownTone are Background tones; $before and $own colours band() gives; $hex the Brand's
    //       colours, slug => '#rrggbb', with white and black; $inks BrandGrounds::colours() of the Brand
    // Post: returns the point of the travel, 0.01 to 0.99, from which the texts take $ownTone's inks instead of
    //       $beforeTone's while the background blends from $before to $own as blend() draws it: the one whose worst step
    //       is the best, the nearer to the middle on a tie; 0.5 when a colour is none the Brand draws. The band at the
    //       switch carries both tones' inks, the own leaving the one before's there on the way down and the one before's
    //       coming back there on the way up.
    public static function switchAt(string $beforeTone, string $before, string $ownTone, string $own, array $hex, array $inks): float
    {
        $bands = self::blend($beforeTone, $before, $ownTone, $own, $hex, $inks);
        if ($bands === null) {
            return 0.5;
        }
        $beforeReads = [];
        $ownReads = [];
        foreach ($bands as $step => $band) {
            $beforeReads[$step] = self::reads($band, $inks[$beforeTone]);
            $ownReads[$step] = self::reads($band, $inks[$ownTone]);
        }
        $worstBefore = [];
        foreach ($beforeReads as $step => $read) {
            $worstBefore[$step] = min($read, $worstBefore[$step - 1] ?? INF);
        }
        $worstOwn = [];
        for ($step = self::STEPS; $step >= 0; $step--) {
            $worstOwn[$step] = min($ownReads[$step], $worstOwn[$step + 1] ?? INF);
        }
        $best = self::STEPS / 2;
        $bestWorst = -INF;
        for ($switch = 1; $switch < self::STEPS; $switch++) {
            $worst = min($worstBefore[$switch], $worstOwn[$switch]);
            if ($worst > $bestWorst + 1e-9 || (abs($worst - $bestWorst) <= 1e-9 && abs($switch - self::STEPS / 2) < abs($best - self::STEPS / 2))) {
                [$best, $bestWorst] = [$switch, $worst];
            }
        }

        return $best / self::STEPS;
    }

    // Pre:  as switchAt(); $switch a point of the travel, 0 to 1
    // Post: returns text ink => the least contrast it has on the blended background over the travel, both ways, the texts
    //       switching from $beforeTone's inks to $ownTone's at $switch, where the band carries both; [] when a colour is
    //       none the Brand draws
    public static function leastContrast(string $beforeTone, string $before, string $ownTone, string $own, array $hex, array $inks, float $switch): array
    {
        $bands = self::blend($beforeTone, $before, $ownTone, $own, $hex, $inks);
        if ($bands === null) {
            return [];
        }
        $at = (int) round($switch * self::STEPS);
        $least = [];
        foreach ($bands as $step => $band) {
            foreach ($step === $at ? [$beforeTone, $ownTone] : [$step < $at ? $beforeTone : $ownTone] as $tone) {
                foreach (array_keys(self::TEXT_INKS) as $ink) {
                    $ratio = self::contrast($band, $inks[$tone][$ink] ?? null);
                    if ($ratio !== null) {
                        $least[$ink] = min($least[$ink] ?? INF, $ratio);
                    }
                }
            }
        }

        return $least;
    }

    // Pre:  as switchAt()
    // Post: returns the background at each step of the travel, 0 to STEPS, as [r, g, b], each 0 to 1: $before blending
    //       into $own as a transition blends them, drawn on white (the page); null when a colour is none the Brand draws
    //       or a tone has no inks
    private static function blend(string $beforeTone, string $before, string $ownTone, string $own, array $hex, array $inks): ?array
    {
        $from = self::rgba($before, $beforeTone, $hex, $inks);
        $to = self::rgba($own, $ownTone, $hex, $inks);
        if ($from === null || $to === null || !isset($inks[$beforeTone], $inks[$ownTone])) {
            return null;
        }
        // A colour at an alpha is a color-mix(), not a legacy colour, and a transition between colours not all legacy
        // interpolates in Oklab (CSS Color 4); between legacy colours, in sRGB.
        $oklab = preg_match(self::MIXED, $before) === 1 || preg_match(self::MIXED, $own) === 1;
        $bands = [];
        for ($step = 0; $step <= self::STEPS; $step++) {
            $bands[$step] = self::over([1.0, 1.0, 1.0], self::mix($from, $to, $step / self::STEPS, $oklab));
        }

        return $bands;
    }

    // Pre:  $band is [r, g, b], each 0 to 1; $inks a tone's inks, ink => '#rrggbb' or '#rrggbbaa'
    // Post: returns the least contrast of a text ink on $band, over what that ink needs
    private static function reads(array $band, array $inks): float
    {
        $least = INF;
        foreach (self::TEXT_INKS as $ink => $needs) {
            $ratio = self::contrast($band, $inks[$ink] ?? null);
            if ($ratio !== null) {
                $least = min($least, $ratio / $needs);
            }
        }

        return $least;
    }

    // Pre:  $band is [r, g, b], each 0 to 1; $ink '#rrggbb', '#rrggbbaa' or null
    // Post: returns the contrast of $ink drawn on $band with $band, null without an ink
    private static function contrast(array $band, mixed $ink): ?float
    {
        if (!is_string($ink)) {
            return null;
        }
        $alpha = strlen($ink) === 9 ? hexdec(substr($ink, 7, 2)) / 255 : 1.0;

        return Contrast::ofRgb(self::over($band, [...Contrast::rgb($ink), $alpha]), $band);
    }

    // Pre:  $class is a background colour class the registry compiles
    // Post: returns its CSS colour: a keyword or a Brand colour's variable, in a color-mix() with transparent at its
    //       alpha; null for one no colour names (a gradient, an arbitrary value)
    private static function colour(string $class): ?string
    {
        if (preg_match(self::CLASS_COLOUR, $class, $m) !== 1) {
            return null;
        }
        $colour = ($m[1] ?? '') !== '' ? $m[1] : ($m[2] ?? '');
        $alpha = isset($m[3]) ? (int) $m[3] : 100;

        return $alpha >= 100 || $colour === 'transparent' ? $colour : "color-mix(in srgb, {$colour} {$alpha}%, transparent)";
    }

    // Pre:  $colours are a band's colours; $breakpoint one of $breakpoints, narrowest first
    // Post: returns the band's colour at $breakpoint: the one it gives there or at the nearest narrower breakpoint
    private static function at(array $colours, string $breakpoint, array $breakpoints): string
    {
        $colour = 'transparent';
        foreach ($breakpoints as $key) {
            $colour = $colours[$key] ?? $colour;
            if ($key === $breakpoint) {
                break;
            }
        }

        return $colour;
    }

    // Pre:  $css is a colour band() gives; $tone its band's tone; $hex and $inks as switchAt()
    // Post: returns it as [r, g, b, alpha], each 0 to 1; null for a colour the Brand does not draw
    private static function rgba(string $css, string $tone, array $hex, array $inks): ?array
    {
        if (preg_match(self::MIXED, $css, $m) === 1) {
            $colour = self::rgba($m[1], $tone, $hex, $inks);

            return $colour === null ? null : [$colour[0], $colour[1], $colour[2], $colour[3] * (int) $m[2] / 100];
        }
        if ($css === 'transparent') {
            return [1.0, 1.0, 1.0, 0.0];
        }
        $slug = preg_match('/^var\(--fl-(c-)?([a-z0-9-]+)\)$/D', $css, $m) === 1 ? $m[2] : $css;
        $ink = ($m[1] ?? '') === '' ? ($inks[$tone][$slug] ?? null) : null;
        $colour = is_string($ink) ? $ink : ($hex[$slug] ?? null);
        if (!is_string($colour) || preg_match('/^#[0-9a-fA-F]{6}(?:[0-9a-fA-F]{2})?$/D', $colour) !== 1) {
            return null;
        }

        return [...Contrast::rgb(strtolower($colour)), strlen($colour) === 9 ? hexdec(substr($colour, 7, 2)) / 255 : 1.0];
    }

    // Pre:  $from and $to are [r, g, b, alpha], each 0 to 1, gamma-encoded sRGB; $t 0 to 1
    // Post: returns the colour $t of the way from $from to $to as a transition draws it, as [r, g, b, alpha]: each
    //       premultiplied by its alpha, interpolated in Oklab when $oklab, else in sRGB
    private static function mix(array $from, array $to, float $t, bool $oklab): array
    {
        [$start, $end] = $oklab ? [[...self::oklab($from), $from[3]], [...self::oklab($to), $to[3]]] : [$from, $to];
        $alpha = $start[3] + ($end[3] - $start[3]) * $t;
        if ($alpha <= 0.0) {
            return [0.0, 0.0, 0.0, 0.0];
        }
        $mixed = array_map(static fn (int $i): float => ($start[$i] * $start[3] + ($end[$i] * $end[3] - $start[$i] * $start[3]) * $t) / $alpha, [0, 1, 2]);

        return [...($oklab ? self::fromOklab($mixed) : $mixed), $alpha];
    }

    // Pre:  $rgb is [r, g, b, ...], each 0 to 1, gamma-encoded sRGB
    // Post: returns it as Oklab [L, a, b]
    private static function oklab(array $rgb): array
    {
        [$r, $g, $b] = array_map(static fn (float $c): float => $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, array_slice($rgb, 0, 3));
        [$l, $m, $s] = array_map(static fn (float $v): float => $v <= 0.0 ? 0.0 : $v ** (1 / 3), [
            0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b,
            0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b,
            0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b,
        ]);

        return [
            0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
            1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s,
            0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s,
        ];
    }

    // Pre:  $lab is Oklab [L, a, b]
    // Post: returns it as [r, g, b], each 0 to 1, gamma-encoded sRGB, clipped to its gamut
    private static function fromOklab(array $lab): array
    {
        [$L, $a, $b] = $lab;
        [$l, $m, $s] = array_map(static fn (float $v): float => $v ** 3, [
            $L + 0.3963377774 * $a + 0.2158037573 * $b,
            $L - 0.1055613458 * $a - 0.0638541728 * $b,
            $L - 0.0894841775 * $a - 1.2914855480 * $b,
        ]);

        return array_map(static fn (float $c): float => max(0.0, min(1.0, $c <= 0.0031308 ? 12.92 * $c : 1.055 * $c ** (1 / 2.4) - 0.055)), [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ]);
    }

    // Pre:  $under is [r, g, b]; $over [r, g, b, alpha], each 0 to 1
    // Post: returns $over drawn on $under
    private static function over(array $under, array $over): array
    {
        return [
            $over[0] * $over[3] + $under[0] * (1 - $over[3]),
            $over[1] * $over[3] + $under[1] * (1 - $over[3]),
            $over[2] * $over[3] + $under[2] * (1 - $over[3]),
        ];
    }
}
