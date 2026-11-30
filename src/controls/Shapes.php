<?php

namespace celo4ever\fieldslibrary\controls;

/**
 * The shapes a Section's divider cuts its background colour to (docs/specs/DIVIDERS.md), the plugin's own drawings. Each
 * is SVG markup in a 1200 × 120 box, filled toward its bottom edge, which stretches to the element (no aspect ratio), so
 * the element's height and the repeat set its proportions. The shape group's classes (groups/effects.php) are the
 * utilities css() writes, which the site's build gets through _fl-sources.css (css\SourceList); the editor draws each as
 * a swatch from url() (DisplayBuilder).
 *
 * @internal
 */
final class Shapes
{
    /** slug => [label, the SVG's inner markup, its attributes in single quotes] */
    public const SHAPES = [
        'slant' => ['label' => 'Slant', 'svg' => "<path d='M0 120L1200 0V120Z'/>"],
        'triangle' => ['label' => 'Triangle', 'svg' => "<path d='M0 0L600 120L1200 0V120H0Z'/>"],
        'triangle-offset' => ['label' => 'Off-centre triangle', 'svg' => "<path d='M0 0L840 120L1200 0V120H0Z'/>"],
        'arrow' => ['label' => 'Arrow', 'svg' => "<path d='M0 0H540L600 60L660 0H1200V120H0Z'/>"],
        'curve' => ['label' => 'Curve', 'svg' => "<path d='M0 0Q600 240 1200 0V120H0Z'/>"],
        'curve-offset' => ['label' => 'Off-centre curve', 'svg' => "<path d='M0 0Q900 240 1200 0V120H0Z'/>"],
        'wave' => ['label' => 'Wave', 'svg' => "<path d='M0 60C200 0 400 0 600 60S1000 120 1200 60V120H0Z'/>"],
        'waves' => ['label' => 'Layered waves', 'svg' => "<path opacity='.3' d='M0 35C200 5 400 5 600 35S1000 65 1200 35V120H0Z'/><path opacity='.6' d='M0 65C250 30 450 30 700 65S1050 100 1200 70V120H0Z'/><path d='M0 90C300 70 500 70 800 90S1100 105 1200 95V120H0Z'/>"],
        'mountains' => ['label' => 'Mountains', 'svg' => "<path d='M0 120V70L130 20L260 75L400 5L540 65L680 30L820 90L980 15L1110 60L1200 35V120Z'/>"],
        'zigzag' => ['label' => 'Zigzag', 'svg' => "<path d='M0 0L50 120L100 0L150 120L200 0L250 120L300 0L350 120L400 0L450 120L500 0L550 120L600 0L650 120L700 0L750 120L800 0L850 120L900 0L950 120L1000 0L1050 120L1100 0L1150 120L1200 0V120H0Z'/>"],
        'clouds' => ['label' => 'Clouds', 'svg' => "<rect y='75' width='1200' height='45'/><circle cx='0' cy='85' r='55'/><circle cx='100' cy='85' r='40'/><circle cx='200' cy='85' r='55'/><circle cx='300' cy='85' r='40'/><circle cx='400' cy='85' r='55'/><circle cx='500' cy='85' r='40'/><circle cx='600' cy='85' r='55'/><circle cx='700' cy='85' r='40'/><circle cx='800' cy='85' r='55'/><circle cx='900' cy='85' r='40'/><circle cx='1000' cy='85' r='55'/><circle cx='1100' cy='85' r='40'/><circle cx='1200' cy='85' r='55'/>"],
        'steps' => ['label' => 'Steps', 'svg' => "<path d='M0 0H200V24H400V48H600V72H800V96H1000V120H0Z'/>"],
    ];

    // Pre:  $slug is a key of SHAPES
    // Post: returns the shape as a data URI of an SVG stretched to its box, its markup's < and > escaped, so it holds no
    //       double quote and sits in a CSS url("…") or a style attribute as it is
    public static function url(string $slug): string
    {
        $svg = "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 1200 120' preserveAspectRatio='none'>" . self::SHAPES[$slug]['svg'] . '</svg>';

        return 'data:image/svg+xml,' . str_replace(['<', '>'], ['%3C', '%3E'], $svg);
    }

    // Pre:  none
    // Post: returns one Tailwind utility per shape, fl-shape-<slug>: the shape as the element's mask, as wide as its
    //       width over --fl-shape-repeat (the Repeat group) and repeated across; then the inline source that compiles
    //       them all, so the preview frame has every shape before a preset that uses it is saved
    public static function css(): string
    {
        $lines = [];
        foreach (array_keys(self::SHAPES) as $slug) {
            $lines[] = "@utility fl-shape-{$slug} {\n  mask-image: url(\"" . self::url($slug) . "\");\n  mask-size: calc(100% / var(--fl-shape-repeat, 1)) 100%;\n  mask-repeat: repeat-x;\n}";
        }
        $lines[] = '@source inline("fl-shape-{' . implode(',', array_keys(self::SHAPES)) . '}");';

        return implode("\n", $lines) . "\n";
    }
}
