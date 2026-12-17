<?php

namespace celo4ever\fieldslibrary\brand;

use celo4ever\fieldslibrary\controls\TokenSets;

/**
 * The Background tones (P15, docs/specs/P15-EVERY-VALUE.md; docs/specs/LAYOUT.md «Texts that follow the background»): the
 * colour each ink token takes on each tone. A model's `grounds` is {<tone>: {<ink>: <colour>}}, every tone of TONES with
 * every ink of INKS, a colour the slug of one the Brand draws, white or black, at an alpha below full as
 * '<colour>/<1–99>'. The CSS writes each as --fl-ground-<tone>-<ink> in :root; resources/css/grounds.css reads those
 * variables: the page's tone gives the ink tokens of :root, and fl-ground-<tone> gives them to all an element holds.
 * Pure: no Craft.
 *
 * @internal
 */
final class BrandGrounds
{
    public const TONES = ['page', 'tinted', 'dark', 'brand'];

    public const INKS = [...TokenSets::INK, ...TokenSets::INK_SURFACES];

    // The colours the library's presets were designed on: the page's are the stops the presets used before the ink
    // tokens (so nothing moved), a tint's softer texts and accent one stop darker so they keep WCAG AA on it, and the
    // dark and brand bands' light texts and translucent surfaces.
    public const DEFAULTS = [
        'page' => [
            'ink-strong' => 'neutral-900', 'ink' => 'neutral-800', 'ink-body' => 'neutral-700', 'ink-soft' => 'neutral-600',
            'ink-muted' => 'neutral-500', 'ink-accent' => 'primary-500', 'ink-accent-strong' => 'primary-600',
            'ink-surface' => 'neutral-50', 'ink-surface-accent' => 'primary-50',
        ],
        'tinted' => [
            'ink-strong' => 'neutral-900', 'ink' => 'neutral-800', 'ink-body' => 'neutral-800', 'ink-soft' => 'neutral-700',
            'ink-muted' => 'neutral-600', 'ink-accent' => 'primary-600', 'ink-accent-strong' => 'primary-700',
            'ink-surface' => 'neutral-200', 'ink-surface-accent' => 'primary-100',
        ],
        'dark' => [
            'ink-strong' => 'white', 'ink' => 'neutral-50', 'ink-body' => 'neutral-100', 'ink-soft' => 'neutral-200',
            'ink-muted' => 'neutral-300', 'ink-accent' => 'primary-300', 'ink-accent-strong' => 'primary-200',
            'ink-surface' => 'white/10', 'ink-surface-accent' => 'primary-300/20',
        ],
        'brand' => [
            'ink-strong' => 'white', 'ink' => 'white', 'ink-body' => 'primary-50', 'ink-soft' => 'primary-50',
            'ink-muted' => 'primary-100', 'ink-accent' => 'white', 'ink-accent-strong' => 'primary-50',
            'ink-surface' => 'white/12', 'ink-surface-accent' => 'white/20',
        ],
    ];

    // The keyword colours every Brand draws (BrandCss 'keywords').
    private const KEYWORDS = ['white', 'black'];

    // A colour, then an alpha below full.
    private const PATTERN = '/^([a-z0-9]+(?:-[a-z0-9]+)*)(?:\/([1-9][0-9]?))?$/D';

    // Pre:  $stored is a stored grounds map, or anything else when none is stored
    // Post: returns every tone with every ink: the stored value where it is a non-empty string, else its default
    public static function read(mixed $stored): array
    {
        $grounds = [];
        foreach (self::DEFAULTS as $tone => $inks) {
            $map = is_array($stored) && is_array($stored[$tone] ?? null) ? $stored[$tone] : [];
            foreach ($inks as $ink => $default) {
                $value = $map[$ink] ?? null;
                $grounds[$tone][$ink] = is_string($value) && $value !== '' ? $value : $default;
            }
        }

        return $grounds;
    }

    // Pre:  $grounds is a model's grounds, or null
    // Post: returns {<tone>: {<ink>: colour}} of only the inks whose colour is not their default's, as Project Config
    //       stores them, so an unchanged Brand writes nothing new and a default the library improves reaches every site
    //       that kept it
    public static function changed(mixed $grounds): array
    {
        $changed = [];
        foreach (self::read($grounds) as $tone => $inks) {
            foreach ($inks as $ink => $color) {
                if ($color !== self::DEFAULTS[$tone][$ink]) {
                    $changed[$tone][$ink] = $color;
                }
            }
        }

        return $changed;
    }

    // Pre:  $value is any posted value; $drawn are colour slugs (the Brand's, or those its CSS draws)
    // Post: returns [colour, alpha or null] when $value names white, black or one of $drawn, at an alpha of 1–99 or none;
    //       null otherwise
    public static function parse(mixed $value, array $drawn): ?array
    {
        if (!is_string($value) || preg_match(self::PATTERN, $value, $m) !== 1) {
            return null;
        }
        if (!in_array($m[1], self::KEYWORDS, true) && !in_array($m[1], $drawn, true)) {
            return null;
        }

        return [$m[1], isset($m[2]) ? (int) $m[2] : null];
    }

    // Pre:  $model is a model (BrandValidator output, fromConfig() or defaults())
    // Post: returns '--fl-ground-<tone>-<ink>' => its CSS value, every tone and ink in order: the colour's variable, in a
    //       color-mix() with transparent at its alpha; a value whose colour the CSS does not draw (its group off) takes
    //       its default's, whose colours are the library's
    public static function declarations(array $model): array
    {
        $css = [];
        foreach (self::resolved($model) as $tone => $inks) {
            foreach ($inks as $ink => [$color, $alpha]) {
                $var = 'var(' . (in_array($color, self::KEYWORDS, true) ? "--fl-{$color}" : BrandModel::colorVar($model, $color)) . ')';
                $css["--fl-ground-{$tone}-{$ink}"] = $alpha === null ? $var : "color-mix(in srgb, {$var} {$alpha}%, transparent)";
            }
        }

        return $css;
    }

    // Pre:  $model is a model
    // Post: returns {<tone>: {<ink>: '#rrggbb', or '#rrggbbaa' at an alpha below full}}, every tone and ink in order: the
    //       colour declarations() gives --fl-ground-<tone>-<ink>, for a tool that needs the colour itself (figma-prepare's
    //       Ground collection, brand/grounds). Every colour is drawn: a stored one only when the CSS draws it, and the
    //       defaults' are white and the stops of primary and neutral, which are always on
    public static function colours(array $model): array
    {
        $hex = BrandModel::activeColors($model) + ['white' => '#ffffff', 'black' => '#000000'];
        $colours = [];
        foreach (self::resolved($model) as $tone => $inks) {
            foreach ($inks as $ink => [$color, $alpha]) {
                $colours[$tone][$ink] = strtolower($hex[$color]) . ($alpha === null ? '' : sprintf('%02x', (int) round($alpha * 255 / 100)));
            }
        }

        return $colours;
    }

    // Pre:  none
    // Post: returns the CSS variables the tones write, which no other token may write
    public static function variables(): array
    {
        $names = [];
        foreach (self::TONES as $tone) {
            foreach (self::INKS as $ink) {
                $names[] = "--fl-ground-{$tone}-{$ink}";
            }
        }

        return $names;
    }

    // Pre:  $model is a model
    // Post: returns {<tone>: {<ink>: [colour, alpha or null]}}, every tone and ink in order: the stored colour where the
    //       CSS draws it, else its default's, whose colours are the library's
    private static function resolved(array $model): array
    {
        $drawn = array_keys(BrandModel::activeColors($model));
        $grounds = self::read($model['grounds'] ?? null);
        $resolved = [];
        foreach (self::TONES as $tone) {
            foreach (self::INKS as $ink) {
                $resolved[$tone][$ink] = self::parse($grounds[$tone][$ink], $drawn) ?? self::split(self::DEFAULTS[$tone][$ink]);
            }
        }

        return $resolved;
    }

    // Pre:  $value is one of DEFAULTS' colours
    // Post: returns [colour, alpha or null]
    private static function split(string $value): array
    {
        $parts = explode('/', $value, 2);

        return [$parts[0], isset($parts[1]) ? (int) $parts[1] : null];
    }
}
