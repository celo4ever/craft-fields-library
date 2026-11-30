<?php

namespace celo4ever\fieldslibrary\controls;

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandMotions;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\brand\TextStyles;

// Named token lists that `@tokens` value entries in src/controls/groups/*.php expand against: the library's
// (defaults()), and a Brand's (fromBrand()). Pure: no Craft or DB access.
/** @internal */
final class TokenSets
{
    private const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    // A text style's value at one breakpoint: '<style>--<bp>' (brand\TextStyles::constants()).
    private const OVERRIDE_PATTERN = '/^([a-z0-9]+(?:-[a-z0-9]+)*)--(base|sm|md|lg|xl)$/D';

    // The colours that follow the background (resources/css/grounds.css): text, border and underline colours, a mark
    // painted on the background (a carousel's dot), and the surfaces a hover paints.
    public const INK = ['ink-strong', 'ink', 'ink-body', 'ink-soft', 'ink-muted', 'ink-accent', 'ink-accent-strong'];
    public const INK_SURFACES = ['ink-surface', 'ink-surface-accent'];

    // Pre:  none
    // Post: returns ['text' => [...], 'spacing' => [...], 'radius' => [...], 'textColors' => [...], 'bgColors' => [...],
    //       'textStyles' => [...], 'leading' => [], 'tracking' => [], 'motions' => [...]], each a list of token strings in
    //       display order (the motions the library's, brand\BrandMotions::LIBRARY):
    //       the library's text styles (textStyles) and their sizes at base ('<style>--base', the text size overrides,
    //       brand\TextStyles::tokens() of the default Brand), each palette's stops then the colours a text and a surface
    //       take on the page's background (INK, INK_SURFACES), and the library's spacing and radius names.
    //       The colour sets hold every stop of every core palette: the curated subset of owner decision R1
    //       (docs/internal/records/P1-RESIDUE-DECISIONS.md) was opened so a Figma import finds the shade a design uses
    //       (docs/internal/figma/PLAN.md D6); it keeps every token R1 had, so no stored preset changes
    public static function defaults(): array
    {
        $stops = BrandNames::stops(BrandNames::COLOR_GROUPS);

        return [
            'text'       => TextStyles::tokens(BrandModel::defaults())['sizes'],
            'spacing'    => BrandNames::SPACING_TOKENS,
            'radius'     => ['sm', 'md', 'lg'],
            'textColors' => [...$stops, ...self::INK],
            'bgColors'   => [...$stops, ...self::INK, ...self::INK_SURFACES],
            'namedColors' => [],
            'textStyles' => BrandNames::TEXT_STYLES,
            'leading'    => [],
            'tracking'   => [],
            'motions'    => array_keys(BrandMotions::LIBRARY),
        ];
    }

    // Pre:  none
    // Post: returns ['style' => slug, 'breakpoint' => bp] of a token that is a text style's value at one breakpoint (the
    //       overrides of the 'text', 'leading' and 'tracking' sets), or null for any other token
    public static function override(string $token): ?array
    {
        return preg_match(self::OVERRIDE_PATTERN, $token, $m) === 1 ? ['style' => $m[1], 'breakpoint' => $m[2]] : null;
    }

    // Pre:  $model is a Brand model (brand\BrandModel)
    // Post: returns defaults() with the Brand's own: every colour the CSS draws (BrandModel::activeColors()) appended, a
    //       group's stop to the colour sets and a named colour (of no group, variable --fl-c-<slug>) to 'namedColors',
    //       every text style slug to 'textStyles', every motion slug to 'motions', every spacing slug but `base` to 'spacing' and every radius slug but
    //       `full` to 'radius', in the Brand's order, and the overrides its text
    //       styles' values give (TextStyles::tokens(): 'text', 'leading', 'tracking'); throws \InvalidArgumentException
    //       naming a token that is not CSS-variable safe
    public static function fromBrand(array $model): array
    {
        $sets = self::defaults();
        $add = static function (array $tokens, array $targets, string $pattern) use (&$sets): void {
            foreach ($tokens as $token) {
                if (!is_string($token) || preg_match($pattern, $token) !== 1) {
                    throw new \InvalidArgumentException('Invalid brand token: ' . var_export($token, true));
                }
                foreach ($targets as $set) {
                    if (!in_array($token, $sets[$set], true)) {
                        $sets[$set][] = $token;
                    }
                }
            }
        };
        $active = BrandModel::activeColors($model + ['colorGroups' => [], 'colors' => []]);
        $named = array_column(array_filter($model['colors'] ?? [], static fn (array $c): bool => $c['group'] === null), 'slug');
        $add(array_values(array_diff(array_keys($active), $named)), ['textColors', 'bgColors'], self::SLUG_PATTERN);
        $add(array_values(array_intersect(array_keys($active), $named)), ['namedColors'], self::SLUG_PATTERN);
        $add(array_column($model['textStyles'] ?? [], 'slug'), ['textStyles'], self::SLUG_PATTERN);
        $add(array_values(array_filter(array_map('strval', array_column($model['motions'] ?? [], 'slug')), static fn (string $slug): bool => !BrandNames::reservedMotion($slug))), ['motions'], self::SLUG_PATTERN);
        // The base unit writes no variable, the pill is the registry's own `full`, and a name the controls use for a value
        // of their own, which a Brand stored before the validator refused it may hold, would repeat that value's key
        // (BRAND-TOKENS.md phase 6).
        $spacing = array_filter(array_map('strval', array_column($model['spacing'] ?? [], 'slug')), static fn (string $slug): bool => $slug !== 'base' && !BrandNames::reservedSpacing($slug));
        $radius = array_filter(array_map('strval', array_column($model['radius'] ?? [], 'slug')), static fn (string $slug): bool => $slug !== 'full' && !in_array($slug, BrandNames::RESERVED_RADIUS, true));
        $add(array_values($spacing), ['spacing'], self::SLUG_PATTERN);
        $add(array_values($radius), ['radius'], self::SLUG_PATTERN);
        $overrides = TextStyles::tokens($model + ['textStyles' => []]);
        $sets['text'] = [];
        $add($overrides['sizes'], ['text'], self::OVERRIDE_PATTERN);
        $add($overrides['leading'], ['leading'], self::OVERRIDE_PATTERN);
        $add($overrides['tracking'], ['tracking'], self::OVERRIDE_PATTERN);

        return $sets;
    }
}
