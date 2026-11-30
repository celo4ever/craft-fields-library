<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\brand\TextStyles;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandEdits;

// What the Brand's text styles give a preset beside their utilities (docs/specs/BRAND-TOKENS.md §2, §3): each value a
// style sets at a breakpoint as a constant (--fl-text-<s>--<bp>, and --fl-leading-/--fl-tracking-<s>--<bp> for a value
// that varies), the overrides textSize, lineHeight and letterSpacing name, and the italic, case and percent line height
// a Figma text style brings.

// Pre:  $values replaces some of h1's values in the default Brand
// Post: returns the default Brand with h1 so
function fl_ts_h1(array $values): array
{
    return BrandEdits::set(BrandModel::defaults(), 'textStyles', 'h1', $values);
}

describe('the constants', function () {
    it('give every style\'s size at each breakpoint it sets one at, style by style', function () {
        $vars = TextStyles::constants(fl_ts_h1(['sizes' => ['base' => 36, 'md' => 44, 'lg' => 56]]));

        expect(array_keys(array_filter($vars, static fn (string $name): bool => str_starts_with($name, '--fl-text-'), ARRAY_FILTER_USE_KEY)))->toBe([
            '--fl-text-display--base', '--fl-text-h1--base', '--fl-text-h1--md', '--fl-text-h1--lg', '--fl-text-h2--base', '--fl-text-h3--base',
            '--fl-text-body-lg--base', '--fl-text-body-md--base', '--fl-text-body-sm--base', '--fl-text-caption--base',
        ])
            ->and(array_intersect_key($vars, array_flip(['--fl-text-h1--base', '--fl-text-h1--md', '--fl-text-h1--lg'])))->toBe(['--fl-text-h1--base' => '36px', '--fl-text-h1--md' => '44px', '--fl-text-h1--lg' => '56px']);
    });

    it('give a line height or a letter spacing only for a style whose value varies per breakpoint', function () {
        $vars = TextStyles::constants(fl_ts_h1(['lineHeights' => ['base' => 1.2, 'lg' => 1.1], 'letterSpacings' => ['base' => -0.01, 'md' => -0.01, 'xl' => -0.02]]));

        expect(array_values(preg_grep('/^--fl-(leading|tracking)-/', array_keys($vars))))->toBe([
            '--fl-leading-h1--base', '--fl-leading-h1--lg', '--fl-tracking-h1--base', '--fl-tracking-h1--md', '--fl-tracking-h1--xl',
        ])
            ->and(array_intersect_key($vars, array_flip(['--fl-leading-h1--lg', '--fl-tracking-h1--xl', '--fl-tracking-h1--md'])))->toBe(['--fl-leading-h1--lg' => '1.1', '--fl-tracking-h1--md' => '-0.01em', '--fl-tracking-h1--xl' => '-0.02em'])
            ->and(preg_grep('/^--fl-(leading|tracking)-/', array_keys(TextStyles::constants(BrandModel::defaults()))))->toBe([]);
    });

    it('write a percent line height rounded to the pixel at the element\'s size', function () {
        $vars = TextStyles::constants(fl_ts_h1(['lineHeightUnit' => 'percent', 'lineHeights' => ['base' => 1.2, 'lg' => 1.1]]));

        expect($vars['--fl-leading-h1--base'])->toBe('round(1.2em, 1px)')
            ->and($vars['--fl-leading-h1--lg'])->toBe('round(1.1em, 1px)');
    });

    it('refuse a style slug that could leave its place in the CSS', function () {
        expect(fn () => TextStyles::constants(fl_ts_h1(['slug' => 'h1; } body {'])))->toThrow(InvalidArgumentException::class, 'text style');
    });
});

describe('the override tokens', function () {
    it('are every style\'s size at each breakpoint it sets, and the line heights and letter spacings of a style whose value varies, in the styles\' order', function () {
        $model = fl_ts_h1(['sizes' => ['base' => 36, 'lg' => 56], 'lineHeights' => ['base' => 1.2, 'lg' => 1.1]]);
        $model['textStyles'][] = ['slug' => 'lead', 'name' => 'Lead', 'font' => 'principal', 'weight' => 500, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 18, 'md' => 20], 'lineHeights' => ['base' => 1.4], 'letterSpacings' => ['base' => 0, 'md' => -0.01]];

        expect(TextStyles::tokens($model))->toBe([
            'sizes' => ['display--base', 'h1--base', 'h1--lg', 'h2--base', 'h3--base', 'body-lg--base', 'body-md--base', 'body-sm--base', 'caption--base', 'lead--base', 'lead--md'],
            'leading' => ['h1--base', 'h1--lg'],
            'tracking' => ['lead--base', 'lead--md'],
        ]);
    });

    it('name exactly the constants the CSS writes', function () {
        $model = fl_ts_h1(['sizes' => ['base' => 36, 'md' => 44], 'lineHeights' => ['base' => 1.2, 'md' => 1.1], 'letterSpacings' => ['base' => 0, 'xl' => 0.01]]);
        $tokens = TextStyles::tokens($model);
        $named = [
            ...array_map(static fn (string $t): string => '--fl-text-' . $t, $tokens['sizes']),
            ...array_map(static fn (string $t): string => '--fl-leading-' . $t, $tokens['leading']),
            ...array_map(static fn (string $t): string => '--fl-tracking-' . $t, $tokens['tracking']),
        ];

        expect($named)->toEqualCanonicalizing(array_keys(TextStyles::constants($model)))
            ->and(TextStyles::tokens(BrandModel::defaults())['sizes'])->toBe(array_map(static fn (string $s): string => "{$s}--base", BrandNames::TEXT_STYLES));
    });
});

describe('a style\'s italic and case', function () {
    it('write an italic style\'s -style variable at base and its font-style in its utility, and nothing for an upright one', function () {
        $model = fl_ts_h1(['italic' => true, 'sizes' => ['base' => 36, 'lg' => 56]]);
        $declarations = TextStyles::declarations($model);
        $utilities = TextStyles::utilities($model);

        expect($declarations['base']['--fl-text-h1-style'])->toBe('italic')
            ->and($declarations['lg'])->toBe(['--fl-text-h1' => '56px'])
            ->and($utilities)->toContain("  letter-spacing: var(--tw-tracking, var(--fl-text-h1-tracking));\n  font-style: var(--fl-text-h1-style);\n}")
            ->and($declarations['base'])->not->toHaveKey('--fl-text-h2-style')
            ->and(substr_count($utilities, 'font-style:'))->toBe(1);
    });

    it('write a case\'s -case variable at base, as text-transform, or as font-variant-caps for small capitals', function (string $case, string $property) {
        $model = fl_ts_h1(['case' => $case]);

        expect(TextStyles::declarations($model)['base']['--fl-text-h1-case'])->toBe($case)
            ->and(TextStyles::utilities($model))->toContain("  letter-spacing: var(--tw-tracking, var(--fl-text-h1-tracking));\n  {$property}: var(--fl-text-h1-case);\n}")
            ->and(TextStyles::declarations(BrandModel::defaults())['base'])->not->toHaveKey('--fl-text-h1-case');
    })->with([
        'uppercase' => ['uppercase', 'text-transform'],
        'lowercase' => ['lowercase', 'text-transform'],
        'capitalize' => ['capitalize', 'text-transform'],
        'small-caps' => ['small-caps', 'font-variant-caps'],
        'all-small-caps' => ['all-small-caps', 'font-variant-caps'],
    ]);

    it('write an italic and a case together, italic first', function () {
        expect(TextStyles::utilities(fl_ts_h1(['italic' => true, 'case' => 'uppercase'])))->toContain("  font-style: var(--fl-text-h1-style);\n  text-transform: var(--fl-text-h1-case);\n}");
    });

    it('refuse a case the CSS cannot draw', function () {
        expect(fn () => TextStyles::declarations(fl_ts_h1(['case' => 'shout'])))->toThrow(InvalidArgumentException::class, 'case');
    });
});

describe('a percent line height', function () {
    it('is rounded to the pixel at the element\'s size at base and at each other breakpoint, and a px one stays a ratio', function () {
        $percent = TextStyles::declarations(fl_ts_h1(['lineHeightUnit' => 'percent', 'lineHeights' => ['base' => 1.2, 'md' => 1.15]]));
        $px = TextStyles::declarations(fl_ts_h1(['lineHeightUnit' => 'px', 'lineHeights' => ['base' => 1.2]]));

        expect($percent['base']['--fl-text-h1-leading'])->toBe('round(1.2em, 1px)')
            ->and($percent['md']['--fl-text-h1-leading'])->toBe('round(1.15em, 1px)')
            ->and($px['base']['--fl-text-h1-leading'])->toBe('1.2');
    });

    it('leaves the utility the same whatever the unit, so a page under another Brand changes only the variables', function () {
        expect(TextStyles::utilities(fl_ts_h1(['lineHeightUnit' => 'percent'])))->toBe(TextStyles::utilities(fl_ts_h1(['lineHeightUnit' => 'px'])))
            ->and(TextStyles::utilities(fl_ts_h1(['lineHeightUnit' => 'auto'])))->toContain('line-height: var(--tw-leading, var(--fl-text-h1-leading));');
    });
});

describe('a line height of Figma\'s auto', function () {
    it('draws normal, the font\'s own, wherever the style sets a line height, its ratio unused', function () {
        $model = fl_ts_h1(['lineHeightUnit' => 'auto', 'lineHeights' => ['base' => 1, 'lg' => 1]]);

        expect(TextStyles::declarations($model)['base']['--fl-text-h1-leading'])->toBe('normal')
            ->and(TextStyles::declarations($model)['lg']['--fl-text-h1-leading'])->toBe('normal')
            ->and(TextStyles::constants($model)['--fl-leading-h1--lg'])->toBe('normal');
    });

    it('is kept through Project Config', function () {
        $model = fl_ts_h1(['lineHeightUnit' => 'auto']);

        expect(BrandModel::entry(BrandModel::fromConfig(BrandModel::toConfig($model)), 'textStyles', 'h1')['lineHeightUnit'])->toBe('auto');
    });
});
