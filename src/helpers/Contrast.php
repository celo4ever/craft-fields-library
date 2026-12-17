<?php

namespace celo4ever\fieldslibrary\helpers;

/**
 * The WCAG 2.2 contrast ratio of two opaque sRGB colours (SC 1.4.3, 1.4.11): what a focus ring needs on what it sits on
 * (figma\translate\Keyboard) and what a Section's texts keep while its colours hand off (render\HandOff). Pure: no Craft.
 *
 * @internal
 */
final class Contrast
{
    // Pre:  $a and $b are '#rrggbb'
    // Post: returns their contrast ratio, 1 to 21
    public static function ratio(string $a, string $b): float
    {
        return self::ofRgb(self::rgb($a), self::rgb($b));
    }

    // Pre:  $a and $b are [r, g, b], each 0 to 1, gamma-encoded sRGB
    // Post: returns their contrast ratio, 1 to 21
    public static function ofRgb(array $a, array $b): float
    {
        [$x, $y] = [self::luminance($a), self::luminance($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    // Pre:  $hex is '#rrggbb'
    // Post: returns [r, g, b], each 0 to 1
    public static function rgb(string $hex): array
    {
        return array_map(static fn (string $pair): float => hexdec($pair) / 255, [substr($hex, 1, 2), substr($hex, 3, 2), substr($hex, 5, 2)]);
    }

    // Pre:  $rgb is [r, g, b], each 0 to 1
    // Post: returns its relative luminance, 0 to 1
    private static function luminance(array $rgb): float
    {
        $linear = array_map(static fn (float $c): float => $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $rgb);

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }
}
