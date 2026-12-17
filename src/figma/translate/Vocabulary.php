<?php

namespace celo4ever\fieldslibrary\figma\translate;

use celo4ever\fieldslibrary\brand\BrandGrounds;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\controls\Registry;

/**
 * What each registry value measures, so Translate can check a declared token, find the value that measures a
 * Figma value exactly where the contract asks for none (sizes, blurs; any other takes its exact value) and the
 * nearest of a closed scale (a shadow). The measure is read from the value's class (Registry::classFor()) with the
 * brand variables (BrandCss::vars()) and Tailwind 4's defaults, for the groups Translate asks about: a length in px
 * (sizes, heights too: h-<n>, h-[<n>px]; spacing; border widths per side; radii; blur radii), a colour token as
 * '#rrggbb' (a text, background or border colour variable), a ratio (a width fraction, an aspect ratio) or a shadow
 * {inset, x, y, blur}. A value whose class measures nothing here (a type value, a gradient, a viewport unit) is left
 * out. Pure.
 *
 * @internal
 */
final class Vocabulary
{
    // Tailwind 4 defaults the registry's non-brand classes use.
    private const SPACING_UNIT = 4.0;

    // Tailwind 4.3 theme.css: the first (main) layer of each --shadow-* and --inset-shadow-*, and
    // --shadow-inner, in px. A shadow is measured by its offsets and blur radius; spread and colour are not.
    private const SHADOWS = [
        '2xs' => [false, 1.0, 0.0], 'xs' => [false, 1.0, 2.0], 'sm' => [false, 1.0, 3.0], 'md' => [false, 4.0, 6.0],
        'lg' => [false, 10.0, 15.0], 'xl' => [false, 20.0, 25.0], '2xl' => [false, 25.0, 50.0], 'inner' => [true, 2.0, 4.0],
    ];

    // Tailwind 4.3 theme.css --blur-*: the CSS blur() radius in px (blur-none draws none).
    private const BLURS = ['none' => 0.0, 'xs' => 4.0, 'sm' => 8.0, 'md' => 12.0, 'lg' => 16.0, 'xl' => 24.0, '2xl' => 40.0, '3xl' => 64.0];

    private const RADIUS = ['none' => 0.0, 'xs' => 2.0, 'sm' => 4.0, 'md' => 6.0, 'lg' => 8.0, 'xl' => 12.0, '2xl' => 16.0, '3xl' => 24.0, '4xl' => 32.0, 'full' => 9999.0];

    private const CONTAINERS = ['3xs' => 256.0, '2xs' => 288.0, 'xs' => 320.0, 'sm' => 384.0, 'md' => 448.0, 'lg' => 512.0, 'xl' => 576.0, '2xl' => 672.0, '3xl' => 768.0, '4xl' => 896.0, '5xl' => 1024.0, '6xl' => 1152.0, '7xl' => 1280.0];

    /** @var array<string, list<array{value: string, measure: float|string|array, token: bool}>> group => measurable values */
    private array $values = [];

    // Pre:  $brandVars are BrandCss::vars() of the brand the import renders with
    // Post: the vocabulary measures every value of every registry group whose class it can read
    public function __construct(private readonly Registry $registry, private readonly array $brandVars)
    {
        foreach ($registry->order() as $group) {
            $definition = $registry->group($group);
            foreach ($definition['values'] ?? [] as $entry) {
                $value = (string) $entry['value'];
                $class = (string) ($registry->classFor($group, $value) ?? '');
                $measure = $this->measure($class);
                if ($measure !== null) {
                    // A Brand token reads its variable: measured, so its length can be checked, but never a nearest
                    // value (D11: a binding decides a token, a length never deduces one). Nor is a fixed radius a Brand
                    // radius of its name would take the place of: the length would follow that Brand radius.
                    $follows = str_contains($class, 'var(--fl-') || (str_starts_with($class, 'rounded') && in_array($value, BrandNames::YIELDING_RADIUS, true));
                    $this->values[$group][] = ['value' => $value, 'measure' => $measure, 'token' => $follows];
                }
            }
        }
    }

    // Pre:  none
    // Post: returns the registry the vocabulary reads
    public function registry(): Registry
    {
        return $this->registry;
    }

    // Pre:  none
    // Post: returns the measurable values of $group in registry order ([] for an unknown group)
    private function values(string $group): array
    {
        return $this->values[$group] ?? [];
    }

    // Pre:  $group measures lengths or ratios
    // Post: returns the value whose measure is nearest $target as {value, measure, delta}, ties going to the
    //       first in registry order, a Brand token never among them; null when the group measures no number
    public function nearest(string $group, float $target): ?array
    {
        $best = null;
        foreach ($this->values($group) as $entry) {
            if (!is_float($entry['measure']) || $entry['token']) {
                continue;
            }
            $delta = abs((float) $entry['measure'] - $target);
            if ($best === null || $delta < $best['delta'] - 1e-9) {
                $best = ['value' => $entry['value'], 'measure' => (float) $entry['measure'], 'delta' => round($delta, 3)];
            }
        }

        return $best;
    }

    // Pre:  $value is a colour token of $group
    // Post: returns the CSS variable its class reads (--fl-<slug> for a group's stop, --fl-c-<slug> for a named
    //       colour, --fl-white and --fl-black for the keywords), for a colour inside a custom value; null when $group
    //       has no such token
    public function colorVar(string $group, string $value): ?string
    {
        $class = $this->registry->classFor($group, $value);

        if ($class !== null && preg_match('/\[var\((--fl-[a-z0-9-]+)\)\]$/D', $class, $m) === 1) {
            return $m[1];
        }

        // White and black are keywords, whose constants the Brand CSS writes (BrandCss 'keywords').
        return $class !== null && in_array($value, ['white', 'black'], true) ? "--fl-{$value}" : null;
    }

    // Pre:  $group measures colors
    // Post: returns the color $value of $group measures ('#rrggbb'), or null
    public function colorOf(string $group, string $value): ?string
    {
        foreach ($this->values($group) as $entry) {
            if ($entry['value'] === $value && is_string($entry['measure'])) {
                return $entry['measure'];
            }
        }

        return null;
    }

    // Pre:  $kind is 'spacing' or 'radius'
    // Post: returns whether $value is a Brand $kind token of $group: a value whose class reads --fl-<kind>-<value>
    public function lengthToken(string $group, string $value, string $kind): bool
    {
        return str_contains((string) ($this->registry->classFor($group, $value) ?? ''), "[var(--fl-{$kind}-{$value})]");
    }

    // Pre:  $group measures lengths
    // Post: returns the px $value of $group measures, or null
    public function lengthOf(string $group, string $value): ?float
    {
        foreach ($this->values($group) as $entry) {
            if ($entry['value'] === $value && is_float($entry['measure'])) {
                return (float) $entry['measure'];
            }
        }

        return null;
    }

    // Pre:  $group measures shadows
    // Post: returns the value whose shadow is nearest a shadow of offsets ($x, $y) and blur radius $blur,
    //       among the inset ones when $inset and the others otherwise, as {value, measure {inset, x, y, blur},
    //       delta}, delta the px distance between the two (x, y, blur), ties going to the first in registry
    //       order; null when the group has no such shadow
    public function nearestShadow(string $group, bool $inset, float $x, float $y, float $blur): ?array
    {
        $best = null;
        foreach ($this->values($group) as $entry) {
            if (!is_array($entry['measure']) || !isset($entry['measure']['inset']) || $entry['measure']['inset'] !== $inset) {
                continue;
            }
            $m = $entry['measure'];
            $delta = sqrt(($m['x'] - $x) ** 2 + ($m['y'] - $y) ** 2 + ($m['blur'] - $blur) ** 2);
            if ($best === null || $delta < $best['delta'] - 1e-9) {
                $best = ['value' => $entry['value'], 'measure' => $m, 'delta' => round($delta, 2)];
            }
        }

        return $best;
    }

    // Pre:  $a and $b are '#rrggbb'
    // Post: returns their OKLab distance ×100
    public static function colorDistance(string $a, string $b): float
    {
        [$x, $y] = [self::oklab($a), self::oklab($b)];

        return round(100 * sqrt(($x[0] - $y[0]) ** 2 + ($x[1] - $y[1]) ** 2 + ($x[2] - $y[2]) ** 2), 2);
    }

    // Pre:  none
    // Post: returns the groups a node of $profile ('button', 'tag:div', …) may set: the profile's groups and
    //       the universal ones; [] for an unknown profile
    public function allowed(string $profile): array
    {
        $groups = $this->registry->profile($profile);

        return $groups === null ? [] : array_values(array_unique([...$groups, ...$this->registry->universalGroups()]));
    }

    // Pre:  $class is a registry class string
    // Post: returns what it measures (px float, '#rrggbb', ratio float, shadow {inset, x, y, blur}), or null
    private function measure(string $class): float|string|array|null
    {
        if ($class === '' || str_contains($class, ' ')) {
            return null;
        }
        if (preg_match('/^border(?:-[trblxy])?(?:-(0|2|4|8))?$/D', $class, $m) === 1) {
            return ($m[1] ?? '') !== '' ? (float) $m[1] : 1.0;
        }
        // An outline's width, and how far inside the box it is drawn.
        if (preg_match('/^-?outline(?:-offset)?-(0|1|2|4|8)$/D', $class, $m) === 1) {
            return (float) $m[1];
        }
        if (preg_match('/^shadow-(2xs|xs|sm|md|lg|xl|2xl|inner)$/D', $class, $m) === 1) {
            [$inset, $y, $blur] = self::SHADOWS[$m[1]];

            return ['inset' => $inset, 'x' => 0.0, 'y' => $y, 'blur' => $blur];
        }
        if (preg_match('/^(?:backdrop-)?blur-(none|xs|sm|md|lg|xl|2xl|3xl)$/D', $class, $m) === 1) {
            return self::BLURS[$m[1]];
        }
        // A colour of the Brand (its slug, the variable's of a Figma file's foundations), the one kind of colour
        // Translate decides (D11, C4), and the keywords white and black a file's variables may name. An ink follows
        // the tone in force, and reads the page's where none is set, as :root does (resources/css/grounds.css).
        if (preg_match('/^(?:text|bg|border|outline)-\[var\(--fl-([a-z0-9]+(?:-[a-z0-9]+)*)\)\]$/D', $class, $m) === 1) {
            return in_array($m[1], BrandGrounds::INKS, true) ? $this->groundInk('page', $m[1]) : $this->varHex("--fl-{$m[1]}");
        }
        if (preg_match('/^(?:text|bg|border|outline)-(white|black)$/D', $class, $m) === 1) {
            return $m[1] === 'white' ? '#ffffff' : '#000000';
        }
        if (preg_match('/^rounded(?:-[a-z]{1,2})?-(none|xs|sm|md|lg|xl|2xl|3xl|4xl|full)$/D', $class, $m) === 1) {
            return self::RADIUS[$m[1]];
        }
        // A Brand radius, measured through its variable; nearest() never offers it (a binding decides it).
        if (preg_match('/^rounded(?:-[a-z]{1,2})?-\[var\(--fl-(radius-[a-z0-9]+(?:-[a-z0-9]+)*)\)\]$/D', $class, $m) === 1) {
            return $this->varPx("--fl-{$m[1]}");
        }
        if (preg_match('/^max-w-(\d+(?:\.\d+)?|3xs|2xs|xs|sm|md|lg|xl|2xl|3xl|4xl|5xl|6xl|7xl)$/D', $class, $m) === 1) {
            return is_numeric($m[1]) ? (float) $m[1] * self::SPACING_UNIT : self::CONTAINERS[$m[1]];
        }
        if (preg_match('/^min-w-(\d+(?:\.\d+)?)$/D', $class, $m) === 1) {
            return (float) $m[1] * self::SPACING_UNIT;
        }
        if (preg_match('/^aspect-(?:(square)|(video)|\[(\d+)\/(\d+)\])$/D', $class, $m) === 1) {
            return $m[1] !== '' ? 1.0 : ($m[2] !== '' ? round(16 / 9, 4) : round((int) $m[3] / (int) $m[4], 4));
        }
        if (preg_match('/^w-(\d+)\/(\d+)$/D', $class, $m) === 1) {
            return round((int) $m[1] / (int) $m[2], 4);
        }
        if (preg_match('/^w-\[(\d+(?:\.\d+)?)%\]$/D', $class, $m) === 1) {
            return round((float) $m[1] / 100, 4);
        }
        if ($class === 'w-full') {
            return 1.0;
        }
        if (preg_match('/^(?:min-h|max-h|h)-(?:(\d+(?:\.\d+)?)|\[(\d+(?:\.\d+)?)px\]|(px))$/D', $class, $m) === 1) {
            return ($m[3] ?? '') === 'px' ? 1.0 : (($m[2] ?? '') !== '' ? (float) $m[2] : (float) $m[1] * self::SPACING_UNIT);
        }
        if (preg_match('/^(?:-?[a-z]+(?:-[a-z]+)*)-(?:(\d+(?:\.\d+)?)|(px)|\[var\(--fl-(spacing-[a-z0-9]+(?:-[a-z0-9]+)*)\)\])$/D', $class, $m) === 1 && preg_match('/^(p|px|py|pt|pr|pb|pl|gap|gap-x|gap-y)-/', $class) === 1) {
            if (($m[3] ?? '') !== '') {
                return $this->varPx("--fl-{$m[3]}");
            }

            return ($m[2] ?? '') === 'px' ? 1.0 : (float) $m[1] * self::SPACING_UNIT;
        }

        return null;
    }

    // Pre:  $tone is one of BrandGrounds::TONES and $ink one of BrandGrounds::INKS
    // Post: returns the colour the Brand gives $ink on $tone ('#rrggbb', its variable followed), or null when that is
    //       translucent (a color-mix()) or not written
    public function groundInk(string $tone, string $ink): ?string
    {
        $value = trim((string) ($this->brandVars["--fl-ground-{$tone}-{$ink}"] ?? ''));

        return preg_match('/^var\((--fl-[a-z0-9-]+)\)$/D', $value, $m) === 1 ? $this->varHex($m[1]) : null;
    }

    // Pre:  none
    // Post: returns the brand variable $name as px, or null when it is missing or not a px length
    private function varPx(string $name): ?float
    {
        $value = $this->brandVars[$name] ?? null;

        return is_string($value) && preg_match('/^(-?\d+(?:\.\d+)?)px$/D', trim($value), $m) === 1 ? (float) $m[1] : null;
    }

    // Pre:  none
    // Post: returns the brand variable $name as lower-case '#rrggbb', or null when it is not one
    private function varHex(string $name): ?string
    {
        $value = $this->brandVars[$name] ?? null;

        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/D', trim($value)) === 1 ? strtolower(trim($value)) : null;
    }

    // Pre:  $hex is '#rrggbb'
    // Post: returns its OKLab [L, a, b] (Björn Ottosson's sRGB → OKLab)
    private static function oklab(string $hex): array
    {
        $linear = array_map(static function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, [substr($hex, 1, 2), substr($hex, 3, 2), substr($hex, 5, 2)]);
        [$r, $g, $b] = $linear;
        $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
        $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
        $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);

        return [
            0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
            1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s,
            0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s,
        ];
    }
}
