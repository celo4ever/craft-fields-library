<?php

namespace celo4ever\fieldslibrary\brand;

/**
 * The brand colour scale (docs/specs/P4-BRAND.md §4): ten stops per colour, tints toward white below 500 and
 * shades toward black above it. The seven original stops keep their factors, so their values never change;
 * 300, 700 and 900 fill the gaps the registry token sets need (REG9). resources/editor/src/brand/scale.ts is
 * the TS twin.
 *
 * @internal
 */
final class ColorScale
{
    // stop => [mode, factor]
    public const STOPS = [
        '50' => ['tint', 0.95],
        '100' => ['tint', 0.88],
        '200' => ['tint', 0.75],
        '300' => ['tint', 0.55],
        '400' => ['tint', 0.35],
        '500' => ['base', 0.0],
        '600' => ['shade', 0.15],
        '700' => ['shade', 0.275],
        '800' => ['shade', 0.40],
        '900' => ['shade', 0.55],
    ];

    // Pre:  none
    // Post: returns stop => '#rrggbb' (lowercase) for every STOPS entry, in stop order, when $hex is a
    //       6-digit hex colour with or without '#'; [] otherwise
    public static function generate(string $hex): array
    {
        $hex = strtolower(ltrim(trim($hex), '#'));
        if (preg_match('/^[0-9a-f]{6}$/', $hex) !== 1) {
            return [];
        }
        $r = (int) hexdec(substr($hex, 0, 2));
        $g = (int) hexdec(substr($hex, 2, 2));
        $b = (int) hexdec(substr($hex, 4, 2));

        $scale = [];
        foreach (self::STOPS as $stop => [$mode, $factor]) {
            $scale[(string) $stop] = match ($mode) {
                'tint' => self::hex($r + (255 - $r) * $factor, $g + (255 - $g) * $factor, $b + (255 - $b) * $factor),
                'shade' => self::hex($r * (1 - $factor), $g * (1 - $factor), $b * (1 - $factor)),
                default => '#' . $hex,
            };
        }

        return $scale;
    }

    // Pre:  each channel is within 0..255 before rounding
    // Post: returns '#rrggbb' with each channel rounded consistently across PHP 8.3–8.5 (matching PHP 8.4+ round())
    private static function hex(float $r, float $g, float $b): string
    {
        return sprintf('#%02x%02x%02x', (int) floor($r + 0.5), (int) floor($g + 0.5), (int) floor($b + 0.5));
    }
}
