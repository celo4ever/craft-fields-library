<?php

use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandGrounds;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\brand\BrandTiming;
use celo4ever\fieldslibrary\brand\BrandUpgrade;
use celo4ever\fieldslibrary\brand\ColorScale;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

// A schema-1 Brand turned into schema 2 (docs/specs/BRAND-TOKENS.md §2, §7): the same Brand drawing the same CSS, its
// letter spacing moved from each font to each text style in em. tests/Brand/fixtures/schema1-brands.json holds
// schema-1 maps and the variables the schema-1 code (plugin 2.14.0) drew for them.

describe('letter spacing', function () {
    it('moves to each text style in em: an em as it is, px over the style\'s size, rem over the size in rem', function () {
        expect(BrandUpgrade::em('-0.02em', 48))->toBe(-0.02)
            ->and(BrandUpgrade::em('0.1em', 12))->toBe(0.1)
            ->and(BrandUpgrade::em('0.05rem', 40))->toBe(0.02)
            ->and(BrandUpgrade::em('-0.5px', 72))->toBe(-0.006944)
            ->and(BrandUpgrade::em('1px', 16))->toBe(0.0625)
            ->and(BrandUpgrade::em('.5px', 10))->toBe(0.05)
            ->and(BrandUpgrade::em(' 2px ', 16))->toBe(0.125)
            ->and(BrandUpgrade::em('16px', 16))->toBe(1);
    });

    it('is 0 for normal, 0 and an empty value, and for what it cannot read', function () {
        foreach (['normal', '0', '0em', '0px', '', '2', 'em', '-0.02 em', '1px; color: red', 'calc(1px)'] as $tracking) {
            expect(BrandUpgrade::em($tracking, 16))->toBe(0, $tracking);
        }
        expect(BrandUpgrade::em('1px', 0))->toBe(0);
    });

    it('gives each text style its own font\'s, at its own size', function () {
        $styles = BrandUpgrade::config([
            'fonts' => ['principal' => ['tracking' => '-1px'], 'secondary' => ['enabled' => true, 'family' => 'Lora', 'tracking' => '0.04em']],
            'typeScale' => ['h1' => ['family' => 'secondary', 'size' => 40], 'caption' => ['size' => 10]],
        ])['textStyles'];

        expect($styles['h1']['letterSpacings'])->toBe(['base' => 0.04])
            ->and($styles['h2']['letterSpacings'])->toBe(['base' => -0.027778])
            ->and($styles['caption']['letterSpacings'])->toBe(['base' => -0.1])
            ->and(array_column($styles, 'font'))->toBe(['principal', 'secondary', 'principal', 'principal', 'principal', 'principal', 'principal', 'principal']);
    });
});

describe('the map', function () {
    it('writes every part of schema 2 in the library\'s order, keeping the uid, the marks and the Figma foundations', function () {
        $marks = ['bbbbbbbb-0000-4000-8000-000000000001' => ['name' => 'Accent', 'slug' => 'accent', 'sortOrder' => 0, 'color' => 'primary-600']];
        $figma = ['source' => ['fileKey' => 'K', 'fileName' => 'K', 'exportedAt' => '']];
        $config = BrandUpgrade::config(['uid' => 'u', 'marks' => $marks, 'figma' => $figma]);

        expect(array_keys($config))->toBe(['colorGroups', 'colors', 'fonts', 'gradient', 'layout', 'marks', 'radius', 'schema', 'spacing', 'textStyles', 'uid', 'figma'])
            ->and($config['schema'])->toBe(BrandModel::SCHEMA)
            ->and($config['uid'])->toBe('u')
            ->and($config['marks'])->toBe($marks)
            ->and($config['figma'])->toBe($figma)
            ->and($config['spacing'])->toBe(['base' => ['sortOrder' => 0, 'value' => '4px'], 'xs' => ['sortOrder' => 1, 'value' => '4px'], 'sm' => ['sortOrder' => 2, 'value' => '8px'], 'md' => ['sortOrder' => 3, 'value' => '16px'], 'lg' => ['sortOrder' => 4, 'value' => '32px'], 'xl' => ['sortOrder' => 5, 'value' => '64px'], '2xl' => ['sortOrder' => 6, 'value' => '128px']])
            ->and(array_keys($config['radius']))->toBe(BrandNames::RADIUS)
            ->and($config['layout'])->toBe(['sectionPy' => '80px', 'sectionPx' => '24px', 'sectionMax' => '1280px'])
            ->and(array_keys($config['textStyles']))->toBe(BrandNames::TEXT_STYLES)
            ->and($config['textStyles']['h3'])->toBe(['font' => 'principal', 'letterSpacings' => ['base' => -0.02], 'lineHeights' => ['base' => 1.25], 'name' => 'Heading 3', 'sizes' => ['base' => 24], 'sortOrder' => 3, 'weight' => 700])
            // A map without a uid, marks or foundations writes none.
            ->and(BrandUpgrade::config([]))->not->toHaveKeys(['uid', 'marks', 'figma']);
    });

    it('writes every library colour group\'s ten stops, secondary off unless it was on', function () {
        $config = BrandUpgrade::config(['colors' => ['primary' => ['hex' => '#4000FF', 'role' => 'Brand'], 'neutral' => ['hex' => '#8a8478']]]);

        expect($config['colorGroups'])->toBe([
            'primary' => ['enabled' => true, 'name' => 'Primary', 'role' => 'Brand', 'sortOrder' => 0],
            'secondary' => ['enabled' => false, 'name' => 'Secondary', 'role' => 'Secondary action', 'sortOrder' => 1],
            'neutral' => ['enabled' => true, 'name' => 'Neutral', 'role' => '', 'sortOrder' => 2],
        ])
            ->and(array_keys($config['colors']))->toBe(BrandNames::stops(BrandNames::COLOR_GROUPS))
            ->and(array_column(array_slice($config['colors'], 0, 10), 'hex'))->toBe(array_values(ColorScale::generate('#4000ff')))
            ->and($config['colors']['primary-500'])->toBe(['group' => 'primary', 'hex' => '#4000ff', 'sortOrder' => 5])
            ->and($config['colors']['secondary-500']['hex'])->toBe('#10b981')
            ->and($config['colors']['neutral-900'])->toBe(['group' => 'neutral', 'hex' => '#3e3b36', 'sortOrder' => 29]);
    });

    it('makes each extra colour a group of ten stops after neutral, in sortOrder then name order', function () {
        $config = BrandUpgrade::config(['colors' => ['extra' => [
            'b' => ['name' => 'Sky', 'slug' => 'sky', 'hex' => '#87ceeb', 'sortOrder' => 1],
            'c' => ['name' => 'Dune', 'slug' => 'dune', 'hex' => '#c2b280', 'sortOrder' => 0],
            'a' => ['name' => 'Sand', 'slug' => 'sand', 'hex' => 'D8C3A5', 'sortOrder' => 0],
            // A slug the library has, an empty one and a value that is no colour map draw nothing.
            'd' => ['name' => 'Primary', 'slug' => 'primary', 'hex' => '#000000', 'sortOrder' => 2],
            'e' => ['name' => 'Blank', 'slug' => '', 'hex' => '#000000', 'sortOrder' => 3],
            'f' => 'not a colour',
        ]]]);

        expect(array_keys($config['colorGroups']))->toBe(['primary', 'secondary', 'neutral', 'dune', 'sand', 'sky'])
            ->and($config['colorGroups']['sand'])->toBe(['enabled' => true, 'name' => 'Sand', 'role' => '', 'sortOrder' => 4])
            ->and(array_slice(array_keys($config['colors']), 30))->toBe(BrandNames::stops(['dune', 'sand', 'sky']))
            ->and(array_column(array_filter($config['colors'], static fn (array $c): bool => $c['group'] === 'sand'), 'hex'))->toBe(array_values(ColorScale::generate('#d8c3a5')))
            ->and($config['colors']['sky-900']['sortOrder'])->toBe(59)
            ->and($config['colors']['primary-500']['hex'])->toBe('#5558e6');
    });

    it('turns the gradient\'s ends into their 500 stops, a stored null or another colour into no end', function () {
        $ends = static fn (array $gradient): array => BrandUpgrade::config(['gradient' => $gradient])['gradient'];

        expect($ends([]))->toBe(['enabled' => false, 'from' => 'primary-500', 'to' => 'secondary-500'])
            ->and($ends(['enabled' => true, 'from' => 'secondary', 'to' => 'primary']))->toBe(['enabled' => true, 'from' => 'secondary-500', 'to' => 'primary-500'])
            ->and($ends(['from' => null, 'to' => 'neutral']))->toBe(['enabled' => false, 'from' => null, 'to' => null]);
    });

    it('keeps a secondary font that was on as the second font, its family, file and fallback with it', function () {
        $fallback = ['local' => 'Arial', 'sizeAdjust' => 101.2, 'ascent' => 95.1, 'descent' => 25.4, 'lineGap' => 0.0];
        $config = BrandUpgrade::config(['fonts' => [
            'principal' => ['family' => 'Manrope', 'source' => 'link', 'url' => 'https://fonts.example/manrope.css', 'tracking' => '-0.01em', 'fallback' => $fallback],
            'secondary' => ['enabled' => true, 'family' => 'Brand Serif', 'source' => 'upload', 'assetUid' => '11111111-2222-4333-8444-555555555555', 'tracking' => '0em'],
        ]]);

        expect($config['fonts'])->toBe([
            'principal' => ['assetUid' => null, 'fallback' => $fallback, 'family' => 'Manrope', 'sortOrder' => 0, 'source' => 'link', 'url' => 'https://fonts.example/manrope.css'],
            'secondary' => ['assetUid' => '11111111-2222-4333-8444-555555555555', 'fallback' => null, 'family' => 'Brand Serif', 'sortOrder' => 1, 'source' => 'upload', 'url' => ''],
        ]);
    });

    it('leaves out a secondary font that was off, its styles and marks taking the principal one, as they drew', function () {
        $config = BrandUpgrade::config([
            'fonts' => ['principal' => ['family' => 'Manrope', 'tracking' => '-0.01em'], 'secondary' => ['enabled' => false, 'family' => 'Lora', 'tracking' => '1px']],
            'typeScale' => ['display' => ['family' => 'secondary'], 'h1' => ['family' => 'secondary']],
            'marks' => ['m' => ['name' => 'Serif', 'slug' => 'serif', 'sortOrder' => 0, 'italic' => true, 'font' => 'secondary'], 'n' => ['name' => 'Bold', 'slug' => 'bold', 'sortOrder' => 1, 'font' => 'principal']],
        ]);

        expect(array_keys($config['fonts']))->toBe(['principal'])
            ->and($config['textStyles']['display']['font'])->toBe('principal')
            ->and($config['textStyles']['h1'])->toMatchArray(['font' => 'principal', 'letterSpacings' => ['base' => -0.01]])
            ->and($config['marks'])->toBe(['m' => ['name' => 'Serif', 'slug' => 'serif', 'sortOrder' => 0, 'italic' => true], 'n' => ['name' => 'Bold', 'slug' => 'bold', 'sortOrder' => 1, 'font' => 'principal']]);
    });

    it('reads a toggle stored as 1 or 0 as schema 1 did, as a v1 entry gives it (P6)', function () {
        $on = BrandUpgrade::config(['colors' => ['secondary' => ['enabled' => 1]], 'gradient' => ['enabled' => 1], 'fonts' => ['secondary' => ['enabled' => 1]]]);
        $off = BrandUpgrade::config(['colors' => ['secondary' => ['enabled' => 0]], 'gradient' => ['enabled' => 0], 'fonts' => ['secondary' => ['enabled' => 0]]]);

        expect([$on['colorGroups']['secondary']['enabled'], $on['gradient']['enabled'], array_keys($on['fonts'])])->toBe([true, true, ['principal', 'secondary']])
            ->and([$off['colorGroups']['secondary']['enabled'], $off['gradient']['enabled'], array_keys($off['fonts'])])->toBe([false, false, ['principal']]);
    });
});

describe('the CSS', function () {
    it('draws what schema 1 drew: every variable but the fonts\' letter spacing, each style\'s in em, beside the constants 2.16.0 added', function (string $case, array $changed) {
        ['config' => $config, 'vars' => $v1] = BrandHarness::schema1($case);
        $fontTracking = preg_grep('/^--fl-font-[a-z0-9-]+-tracking$/', array_keys($v1));
        $expected = array_replace(array_diff_key($v1, array_flip($fontTracking)), $changed);
        $model = BrandModel::fromConfig($config);
        // The keywords and each style's value at a breakpoint are constants the overrides and custom values name; the
        // Background tones are the colours the ink tokens took from a stylesheet until 2.19.0 (BrandGrounds); the timing is
        // the motion tokens schema 1 had none of (BrandTiming).
        $added = array_merge(...array_column(array_filter(BrandCss::sections($model), static fn (array $s): bool => in_array($s[0], ['keywords', 'background tones', 'timing', 'text style values'], true)), 1));

        expect($fontTracking)->not->toBe([])
            ->and(array_diff_key(BrandCss::vars($model), $added))->toBe($expected)
            ->and(array_keys($added))->toBe(['--fl-white', '--fl-black', ...BrandGrounds::variables(), ...BrandTiming::variables(), ...array_map(static fn (string $s): string => "--fl-text-{$s}--base", BrandNames::TEXT_STYLES)]);
    })->with([
        // The defaults' and the site's letter spacing was in em already. Nothing stored draws today's defaults, whose
        // corners are the presets' since 2026-11-29 (docs/specs/LAYOUT.md § Surfaces and corners), and whose headings'
        // line heights and every style's letter spacing the owner's proportion since 2026-12-14.
        'the defaults' => ['default', [
            '--fl-radius-sm' => '4px', '--fl-radius-md' => '8px', '--fl-radius-lg' => '12px',
            '--fl-text-display-leading' => '1', '--fl-text-display-tracking' => '-0.025em', '--fl-text-h1-leading' => '1.08',
            '--fl-text-h2-leading' => '1.1', '--fl-text-h2-tracking' => '-0.015em', '--fl-text-h3-leading' => '1.15', '--fl-text-h3-tracking' => '-0.01em',
            '--fl-text-body-lg-tracking' => '0em', '--fl-text-body-md-tracking' => '0em', '--fl-text-body-sm-tracking' => '0em', '--fl-text-caption-tracking' => '0em',
        ]],
        'this site' => ['site', []],
        // -0.5px and 0.05rem at each style's size (h1 40px, h2 36px, caption 10px).
        'px and rem, a secondary font, extra colours, a gradient' => ['wide', [
            '--fl-text-display-tracking' => '-0.006944em',
            '--fl-text-h1-tracking' => '0.02em',
            '--fl-text-h2-tracking' => '0.022222em',
            '--fl-text-h3-tracking' => '-0.020833em',
            '--fl-text-body-lg-tracking' => '-0.027778em',
            '--fl-text-body-md-tracking' => '-0.03125em',
            '--fl-text-body-sm-tracking' => '-0.035714em',
            '--fl-text-caption-tracking' => '-0.05em',
        ]],
        // normal is no extra spacing; the secondary font and colours that were off still draw nothing.
        'normal, a secondary font and colours that were off' => ['off', array_fill_keys(array_map(static fn (string $s): string => "--fl-text-{$s}-tracking", BrandNames::TEXT_STYLES), '0em')],
    ]);

    it('gives the default Brand\'s primary every stop and h1 its font\'s -0.02em', function () {
        $vars = BrandCss::vars(BrandModel::defaults());

        expect(array_intersect_key($vars, array_flip(array_map(static fn (string $s): string => "--fl-{$s}", BrandNames::stops(['primary'])))))->toBe(array_combine(array_map(static fn (string $s): string => "--fl-{$s}", BrandNames::stops(['primary'])), ColorScale::generate('#5558e6')))
            ->and($vars['--fl-text-h1-tracking'])->toBe('-0.02em')
            ->and($vars)->not->toHaveKey('--fl-font-principal-tracking');
    });
});

describe('the defaults', function () {
    it('are what an empty schema-1 map upgrades to, but for the corners, which a site upgraded from schema 1 keeps square, and the text styles\' line heights and letter spacings, which it keeps as schema 1 drew them', function () {
        $upgraded = BrandModel::fromConfig(BrandUpgrade::config(['uid' => BrandModel::defaultUid()]));

        expect(array_diff_key(BrandHarness::schema1Defaults(), ['radius' => true]))->toBe(array_diff_key($upgraded, ['radius' => true]))
            ->and(array_diff_key(BrandHarness::schema1Defaults(), ['textStyles' => true]))->toBe(array_diff_key(BrandModel::defaults(), ['textStyles' => true]))
            ->and(BrandModel::values($upgraded, 'radius'))->toBe(['sm' => '0px', 'md' => '0px', 'lg' => '0px', 'full' => '9999px'])
            ->and(BrandModel::values(BrandModel::defaults(), 'radius'))->toBe(['sm' => '4px', 'md' => '8px', 'lg' => '12px', 'full' => '9999px']);
    });
});

describe('a colour that is no hex', function () {
    it('draws no scale, as schema 1 drew none, and its stops keep the text so the validator refuses them', function (string $group, mixed $hex) {
        $v1 = ['colors' => [$group => ['hex' => $hex] + ($group === 'secondary' ? ['enabled' => true] : [])]];
        $model = BrandModel::fromConfig($v1);
        $vars = BrandCss::vars($model);

        expect(array_filter(array_keys($vars), static fn (string $name): bool => str_starts_with($name, "--fl-{$group}-")))->toBe([])
            ->and(array_column(array_filter($model['colors'], static fn (array $c): bool => $c['group'] === $group), 'slug'))->toBe(BrandNames::stops([$group]));
    })->with([
        'a word' => ['primary', 'red'],
        'empty' => ['primary', ''],
        'five digits' => ['neutral', '#12345'],
        'secondary on' => ['secondary', 'zzz'],
    ]);
});
