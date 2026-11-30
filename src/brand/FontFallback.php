<?php

namespace celo4ever\fieldslibrary\brand;

/**
 * A Brand font's fallback (docs/specs/P4-BRAND.md §6): a system font sized to the Brand font's metrics with
 * size-adjust and the ascent, descent and line gap overrides, so a text drawn in it before the Brand font arrives
 * takes the room the Brand font will, and nothing moves when it swaps in. The method web.dev recommends and next/font
 * and Fontaine apply. A Google family's metrics come from font-metrics.json (scripts/build-font-metrics.mjs); an
 * uploaded or linked font's are measured by the Brand page and stored with its role. Pure but forFamily(), which
 * reads that file.
 *
 * @internal
 */
final class FontFallback
{
    public const METRICS_FILE = __DIR__ . '/font-metrics.json';

    // The system font a fallback is built on, by the Brand font's category; Arial for the others (sans-serif,
    // display, handwriting).
    public const LOCALS = ['serif' => 'Times New Roman', 'monospace' => 'Courier New'];

    public const DEFAULT_LOCAL = 'Arial';

    // The percentages a fallback may hold, min and max: what a font's metrics give, with room.
    private const RANGES = ['sizeAdjust' => [25, 400], 'ascent' => [0, 300], 'descent' => [0, 200], 'lineGap' => [0, 200]];

    /** @var array<string, array{0: string, 1: int, 2: int, 3: int, 4: int, 5: int}>|null family => metrics */
    private static ?array $fonts = null;

    // Pre:  none
    // Post: returns the name of $family's fallback face
    public static function name(string $family): string
    {
        return "{$family} Fallback";
    }

    // Pre:  $family is a validated family name
    // Post: returns the font-family stack of $family: itself, its fallback face (which a browser skips when the Brand
    //       has no such face), then sans-serif
    public static function stack(string $family): string
    {
        return "'{$family}', '" . self::name($family) . "', sans-serif";
    }

    // Pre:  none
    // Post: returns the fallback of $family from font-metrics.json (forMetrics() over the system font of its
    //       category), or null when the file has no such family
    public static function forFamily(string $family): ?array
    {
        self::$fonts ??= self::read();
        $font = self::$fonts[$family] ?? null;
        if ($font === null) {
            return null;
        }
        $local = self::LOCALS[$font[0]] ?? self::DEFAULT_LOCAL;
        $system = self::$fonts[$local] ?? null;

        return $system === null ? null : ['local' => $local] + self::forMetrics(array_slice($font, 1), array_slice($system, 1));
    }

    // Pre:  $font and $local are [unitsPerEm, ascent, descent, lineGap, xWidthAvg] of the Brand font and of the
    //       system font its fallback is built on, unitsPerEm > 0
    // Post: returns {sizeAdjust, ascent, descent, lineGap}, percentages to 2 decimals: size-adjust is the ratio of the
    //       two fonts' average widths per em, and each override the Brand font's metric over its em once adjusted
    public static function forMetrics(array $font, array $local): array
    {
        [$em, $ascent, $descent, $lineGap, $width] = array_map('floatval', $font);
        $localRatio = (float) $local[4] / (float) $local[0];
        $sizeAdjust = $localRatio > 0 && $width > 0 ? ($width / $em) / $localRatio : 1.0;
        $adjusted = $em * $sizeAdjust;

        return [
            'sizeAdjust' => round($sizeAdjust * 100, 2),
            'ascent' => round($ascent / $adjusted * 100, 2),
            'descent' => round(abs($descent) / $adjusted * 100, 2),
            'lineGap' => round($lineGap / $adjusted * 100, 2),
        ];
    }

    // Pre:  none
    // Post: returns $value as a fallback {local, sizeAdjust, ascent, descent, lineGap} when it is one: local one of
    //       the system fonts, each percentage a number within its range; null otherwise (a fallback is measured, not
    //       typed, so a wrong one is dropped rather than refused)
    public static function normalize(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        $local = $value['local'] ?? null;
        if (!in_array($local, [self::DEFAULT_LOCAL, ...array_values(self::LOCALS)], true)) {
            return null;
        }
        $out = ['local' => $local];
        foreach (self::RANGES as $key => [$min, $max]) {
            $number = $value[$key] ?? null;
            if ((!is_int($number) && !is_float($number)) || $number < $min || $number > $max) {
                return null;
            }
            $out[$key] = round((float) $number, 2);
        }

        return $out;
    }

    // Pre:  $family is a validated family name; $fallback is normalize()'s
    // Post: returns the lines of its @font-face rule: the fallback face, the system font sized to the Brand font
    public static function face(string $family, array $fallback): array
    {
        return [
            '@font-face {',
            "  font-family: '" . self::name($family) . "';",
            "  src: local('{$fallback['local']}');",
            '  size-adjust: ' . self::percent($fallback['sizeAdjust']) . ';',
            '  ascent-override: ' . self::percent($fallback['ascent']) . ';',
            '  descent-override: ' . self::percent($fallback['descent']) . ';',
            '  line-gap-override: ' . self::percent($fallback['lineGap']) . ';',
            '}',
        ];
    }

    // Pre:  none
    // Post: returns $value as a CSS percentage with at most 2 decimals, without trailing zeros
    private static function percent(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') . '%';
    }

    // Pre:  none
    // Post: returns font-metrics.json's fonts; [] when the file is missing or unreadable
    private static function read(): array
    {
        $decoded = is_file(self::METRICS_FILE) ? json_decode((string) file_get_contents(self::METRICS_FILE), true) : null;

        return is_array($decoded) && is_array($decoded['fonts'] ?? null) ? $decoded['fonts'] : [];
    }
}
