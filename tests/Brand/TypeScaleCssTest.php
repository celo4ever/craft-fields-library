<?php

use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\brand\TextStyles;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandEdits;

// The Brand's text styles in CSS (docs/specs/BRAND-TOKENS.md §3): each style's variables on :root, its values at other
// breakpoints in their media queries, and one utility per style applying its size, weight, line height, family and
// letter spacing, a weight, line height or letter spacing of the element's own winning through Tailwind's --tw-*
// variables, as Tailwind's text-* does; every breakpoint exists in the build. brand\TextStyles writes them into the
// Brand's CSS; resources/css/type-scale.css keeps what they need beside them.

// Pre:  none
// Post: returns resources/css/type-scale.css
function fl_tsc_css(): string
{
    return (string) file_get_contents(dirname(__DIR__, 2) . '/resources/css/type-scale.css');
}

// Pre:  none
// Post: returns the default Brand with a style of its own, «Lead», after the library's
function fl_tsc_lead(): array
{
    $model = BrandModel::defaults();
    $model['textStyles'][] = ['slug' => 'lead', 'name' => 'Lead', 'font' => 'principal', 'weight' => 500, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 20], 'lineHeights' => ['base' => 1.4], 'letterSpacings' => ['base' => 0]];

    return $model;
}

describe('the utilities', function () {
    it('declares one utility per text style, each reading its style\'s variables, a style of the Brand\'s own too', function () {
        $css = TextStyles::utilities(fl_tsc_lead());
        preg_match_all('/@utility fl-text-([a-z0-9-]+) \{/', $css, $declared);

        expect($declared[1])->toBe([...BrandNames::TEXT_STYLES, 'lead']);
        foreach ($declared[1] as $slug) {
            expect($css)->toContain("@utility fl-text-{$slug} {\n"
                . "  font-size: var(--fl-text-{$slug});\n"
                . "  font-weight: var(--tw-font-weight, var(--fl-text-{$slug}-weight));\n"
                . "  line-height: var(--tw-leading, var(--fl-text-{$slug}-leading));\n"
                . "  font-family: var(--fl-text-{$slug}-family);\n"
                . "  letter-spacing: var(--tw-tracking, var(--fl-text-{$slug}-tracking));\n"
                . "}\n");
        }
    });

    it('puts every style at every breakpoint of the registry in the build', function () {
        $prefixes = array_column(require dirname(__DIR__, 2) . '/src/controls/breakpoints.php', 'prefix');

        expect(TextStyles::utilities(BrandModel::defaults()))->toEndWith('@source inline("{' . implode(',', $prefixes) . '}fl-text-{' . implode(',', BrandNames::TEXT_STYLES) . '}");')
            ->and(TextStyles::utilities(fl_tsc_lead()))->toEndWith('fl-text-{' . implode(',', [...BrandNames::TEXT_STYLES, 'lead']) . '}");');
    });

    it('comes in the Brand\'s CSS for the build, after the text styles\' values; resources/css/type-scale.css has none', function () {
        $css = BrandCss::build(BrandModel::defaults());

        expect($css)->toContain("\n/* brand text styles: one utility each, its values per breakpoint above */\n" . TextStyles::utilities(BrandModel::defaults()) . "\n")
            ->and(strpos($css, '@utility fl-text-display'))->toBeGreaterThan(strpos($css, "\n}\n"))
            ->and(fl_tsc_css())->not->toContain('@utility')
            ->and(fl_tsc_css())->not->toContain('@source');
    });

    it('refuses a style slug that could leave its place in the CSS', function () {
        $model = BrandModel::defaults();
        $model['textStyles'][0]['slug'] = 'display { } .x';

        expect(fn () => TextStyles::utilities($model))->toThrow(\InvalidArgumentException::class, 'text style')
            ->and(fn () => TextStyles::declarations($model))->toThrow(\InvalidArgumentException::class, 'text style')
            ->and(fn () => BrandCss::rootCss($model))->toThrow(\InvalidArgumentException::class, 'text style');
    });
});

describe('the values', function () {
    it('writes the default Brand at base only: the headings tighter as they grow, running text at no letter spacing', function () {
        $declarations = TextStyles::declarations(BrandModel::defaults());

        expect(array_keys($declarations))->toBe(['base'])
            ->and(array_intersect_key($declarations['base'], array_flip(['--fl-text-display-leading', '--fl-text-h1-leading', '--fl-text-h2-leading', '--fl-text-h3-leading', '--fl-text-display-tracking', '--fl-text-h3-tracking', '--fl-text-body-md-tracking', '--fl-text-caption-tracking'])))->toBe([
                '--fl-text-display-leading' => '1',
                '--fl-text-display-tracking' => '-0.025em',
                '--fl-text-h1-leading' => '1.08',
                '--fl-text-h2-leading' => '1.1',
                '--fl-text-h3-leading' => '1.15',
                '--fl-text-h3-tracking' => '-0.01em',
                '--fl-text-body-md-tracking' => '0em',
                '--fl-text-caption-tracking' => '0em',
            ]);
    });

    it('gives each style its size, weight, line height, family and letter spacing at base', function () {
        $model = BrandEdits::styleFont(BrandEdits::font(fl_tsc_lead(), ['slug' => 'serif', 'family' => 'Lora']), ['lead'], 'serif');
        $base = TextStyles::declarations($model)['base'];

        expect(array_slice($base, 0, 5))->toBe([
            '--fl-text-display' => '72px',
            '--fl-text-display-weight' => '700',
            '--fl-text-display-leading' => '1',
            '--fl-text-display-family' => "'Inter', 'Inter Fallback', sans-serif",
            '--fl-text-display-tracking' => '-0.025em',
        ])
            ->and(array_slice($base, -5))->toBe([
                '--fl-text-lead' => '20px',
                '--fl-text-lead-weight' => '500',
                '--fl-text-lead-leading' => '1.4',
                '--fl-text-lead-family' => "'Lora', 'Lora Fallback', sans-serif",
                '--fl-text-lead-tracking' => '0em',
            ])
            ->and(count($base))->toBe(45)
            ->and(TextStyles::declarations($model))->toHaveKeys(['base'])
            ->and(TextStyles::media($model))->toBe([]);
    });

    it('writes a style\'s size, line height and letter spacing at another breakpoint in that breakpoint\'s media query, in breakpoint order', function () {
        // Display's lg comes before h1's md in the styles' order; mobile first, h1's lg must still win from 64rem.
        $model = BrandEdits::set(BrandModel::defaults(), 'textStyles', 'display', ['sizes' => ['base' => 72, 'lg' => 96]]);
        $model = BrandEdits::set($model, 'textStyles', 'h1', ['sizes' => ['base' => 36, 'md' => 48, 'lg' => 56, 'xl' => 64], 'lineHeights' => ['base' => 1.2, 'md' => 1.1], 'letterSpacings' => ['base' => -0.01, 'lg' => -0.02]]);
        $model = BrandEdits::set($model, 'textStyles', 'caption', ['sizes' => ['base' => 12, 'sm' => 13]]);
        $css = BrandCss::rootCss($model);

        expect(array_keys(TextStyles::declarations($model)))->toBe(['base', 'sm', 'md', 'lg', 'xl'])
            ->and(TextStyles::declarations($model)['md'])->toBe(['--fl-text-h1' => '48px', '--fl-text-h1-leading' => '1.1'])
            ->and(strpos($css, '@media (width >= 48rem)'))->toBeLessThan(strpos($css, '@media (width >= 64rem)'))
            ->and(implode("\n", TextStyles::media($model)))->toBe(implode("\n", [
                '',
                '@media (width >= 40rem) {',
                '  :root {',
                '    --fl-text-caption: 13px;',
                '  }',
                '}',
                '',
                '@media (width >= 48rem) {',
                '  :root {',
                '    --fl-text-h1: 48px;',
                '    --fl-text-h1-leading: 1.1;',
                '  }',
                '}',
                '',
                '@media (width >= 64rem) {',
                '  :root {',
                '    --fl-text-display: 96px;',
                '    --fl-text-h1: 56px;',
                '    --fl-text-h1-tracking: -0.02em;',
                '  }',
                '}',
                '',
                '@media (width >= 80rem) {',
                '  :root {',
                '    --fl-text-h1: 64px;',
                '  }',
                '}',
            ]));
    });

    it('writes no media query for a Brand whose styles set values at base only, and each value at most once per breakpoint', function () {
        $model = BrandEdits::set(BrandModel::defaults(), 'textStyles', 'h2', ['sizes' => ['base' => 30, 'md' => 36], 'lineHeights' => ['base' => 1.2, 'md' => 1.2]]);
        $media = implode("\n", TextStyles::media($model));

        expect(TextStyles::media(BrandModel::defaults()))->toBe([])
            ->and(substr_count($media, '@media'))->toBe(1)
            ->and(substr_count($media, '--fl-text-h2-leading: 1.2;'))->toBe(1)
            ->and($media)->not->toContain('-weight')
            ->and($media)->not->toContain('-family');
    });

    it('puts the media queries right after :root, in the build and in the plain CSS', function () {
        $model = BrandEdits::set(BrandModel::defaults(), 'textStyles', 'h1', ['sizes' => ['base' => 36, 'md' => 48]]);
        $media = "\n}\n\n@media (width >= 48rem) {\n  :root {\n    --fl-text-h1: 48px;\n  }\n}\n";

        expect(BrandCss::build($model))->toContain($media . "\n/* brand text styles")
            ->and(BrandCss::rootCss($model))->toContain($media)
            ->and(BrandCss::vars($model)['--fl-text-h1'])->toBe('36px');
    });

    it('takes each breakpoint\'s min width from Tailwind\'s defaults for the registry\'s breakpoints', function () {
        $keys = array_column(require dirname(__DIR__, 2) . '/src/controls/breakpoints.php', 'key');

        expect(array_keys(TextStyles::MIN_WIDTHS))->toBe(array_slice($keys, 1))
            ->and(BrandModel::BREAKPOINTS)->toBe($keys)
            ->and(TextStyles::MIN_WIDTHS)->toBe(['sm' => '40rem', 'md' => '48rem', 'lg' => '64rem', 'xl' => '80rem']);
    });
});

describe('resources/css/type-scale.css', function () {
    it('registers the variables the utilities read as not inherited, so a parent\'s own value never reaches a child\'s style', function () {
        foreach (['--tw-font-weight', '--tw-leading', '--tw-tracking'] as $property) {
            expect(fl_tsc_css())->toContain("@property {$property} {\n  syntax: \"*\";\n  inherits: false;\n}");
        }
    });

    it('registers no --fl-text-family, which no utility reads since the ts-* utilities of plugin schemas below 2.16.0 went', function () {
        expect(fl_tsc_css())->not->toContain('--fl-text-family')
            ->and(TextStyles::utilities(BrandModel::defaults()))->not->toContain('--fl-text-family');
    });

    it('leaves the line height of an element a plugin draws to that plugin, unless the element sets one of its own', function () {
        expect(fl_tsc_css())->toContain("@layer utilities {\n  .fl-plugin-leading:not([class*=\"leading-\"]) {\n    line-height: revert-layer;\n  }\n}");
    });
});
