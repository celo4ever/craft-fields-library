<?php

use craft\helpers\ProjectConfig as ProjectConfigHelper;
use celo4ever\fieldslibrary\brand\BrandGrounds;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\brand\ColorScale;
use celo4ever\fieldslibrary\brand\FigmaFoundations;
use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandEdits;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;
use Symfony\Component\Yaml\Yaml;

// The Brand model and its Project Config shape, fieldsLibrary.brand of schema 2 (docs/specs/BRAND-TOKENS.md §2, §4):
// every list keyed by slug with its place as sortOrder, the library's names always present, a schema-1 map read
// through BrandUpgrade.

describe('reading fieldsLibrary.brand', function () {
    it('maps this site\'s stored map to the model', function () {
        $model = BrandModel::fromConfig(BrandHarness::siteConfig());

        expect($model['schema'])->toBe(2)
            ->and($model['uid'])->toBe(BrandHarness::SITE_UID)
            ->and($model['colorGroups'])->toBe([
                ['slug' => 'primary', 'name' => 'Primary', 'role' => 'Acento estructurals', 'enabled' => true],
                ['slug' => 'secondary', 'name' => 'Secondary', 'role' => 'Acento cálido — materiales', 'enabled' => true],
                ['slug' => 'neutral', 'name' => 'Neutral', 'role' => '', 'enabled' => true],
            ])
            ->and(array_column($model['colors'], 'slug'))->toBe(BrandNames::stops(BrandNames::COLOR_GROUPS))
            ->and(BrandModel::entry($model, 'colors', 'primary-500'))->toBe(['slug' => 'primary-500', 'group' => 'primary', 'hex' => '#4000ff', 'name' => ''])
            ->and(BrandEdits::hex($model, 'primary-300'))->toBe('#a98cff')
            ->and(BrandEdits::hex($model, 'secondary-500'))->toBe('#000000')
            ->and(BrandEdits::hex($model, 'neutral-500'))->toBe('#8a8478')
            ->and($model['gradient'])->toBe(['enabled' => false, 'from' => 'primary-500', 'to' => 'primary-500'])
            ->and($model['fonts'])->toBe([['slug' => 'principal', 'family' => 'Manrope', 'source' => 'link', 'url' => 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap', 'assetUid' => null, 'fallback' => null]])
            ->and(array_column($model['textStyles'], 'slug'))->toBe(BrandNames::TEXT_STYLES)
            // The site's secondary font was off, so its headings drew with the principal one, as they still do.
            ->and($model['textStyles'][0])->toBe(['slug' => 'display', 'name' => 'Display', 'font' => 'principal', 'weight' => 500, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 105], 'lineHeights' => ['base' => 1.1], 'letterSpacings' => ['base' => -0.01]])
            ->and($model['textStyles'][3])->toBe(['slug' => 'h3', 'name' => 'Heading 3', 'font' => 'principal', 'weight' => 600, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 24], 'lineHeights' => ['base' => 1.2], 'letterSpacings' => ['base' => -0.01]])
            ->and(BrandModel::values($model, 'spacing'))->toBe(['base' => '4px', 'xs' => '4px', 'sm' => '8px', 'md' => '16px', 'lg' => '32px', 'xl' => '80px', '2xl' => '160px'])
            ->and($model['layout'])->toBe(['sectionPy' => '120px', 'sectionPx' => '24px', 'sectionMax' => '1280px'])
            ->and(BrandModel::values($model, 'radius'))->toBe(['sm' => '0px', 'md' => '0px', 'lg' => '0px', 'full' => '9999px'])
            ->and($model['marks'])->toBe([])
            ->and($model['source'])->toBeNull();
    });

    it('matches the model fixture the TS twin is tested against', function () {
        expect(BrandModel::fromConfig(BrandHarness::siteConfig()))->toBe(BrandHarness::siteModel());
    });

    it('reads this site\'s map of schema 1, stored before 2.15.0, as the same model', function () {
        expect(BrandModel::fromConfig(BrandHarness::schema1('site')['config']))->toBe(BrandHarness::siteModel());
    });

    it('gives the defaults when nothing is stored, under the stable default uid', function () {
        $model = BrandModel::fromConfig(null);

        expect($model)->toBe(BrandModel::defaults())
            ->and(BrandModel::fromConfig([]))->toBe(BrandModel::defaults())
            ->and($model['uid'])->toBe(StableUid::forPreset('brand', 'default'))
            ->and($model['colorGroups'][0])->toBe(['slug' => 'primary', 'name' => 'Primary', 'role' => 'Primary action', 'enabled' => true])
            ->and(array_column($model['colors'], 'hex', 'slug'))->toMatchArray(['primary-500' => '#5558e6', 'secondary-500' => '#10b981', 'neutral-500' => '#64748b'])
            ->and($model['colorGroups'][1]['enabled'])->toBeFalse()
            ->and($model['gradient'])->toBe(['enabled' => false, 'from' => 'primary-500', 'to' => 'secondary-500'])
            ->and($model['fonts'])->toBe([['slug' => 'principal', 'family' => 'Inter', 'source' => 'google', 'url' => '', 'assetUid' => null, 'fallback' => null]])
            ->and(BrandModel::values($model, 'spacing')['xl'])->toBe('64px')
            ->and($model['layout'])->toBe(['sectionPy' => '80px', 'sectionPx' => '24px', 'sectionMax' => '1280px'])
            ->and($model['textStyles'][0])->toBe(['slug' => 'display', 'name' => 'Display', 'font' => 'principal', 'weight' => 700, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 72], 'lineHeights' => ['base' => 1], 'letterSpacings' => ['base' => -0.025]])
            ->and($model['textStyles'][5])->toBe(['slug' => 'body-md', 'name' => 'Body', 'font' => 'principal', 'weight' => 400, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 16], 'lineHeights' => ['base' => 1.6], 'letterSpacings' => ['base' => 0]])
            // The owner's proportion (2026-12-14): the larger the heading, the tighter its lines and letters; running
            // text at its natural spacing.
            ->and(array_map(static fn (array $style): array => [$style['slug'], $style['sizes']['base'], $style['weight'], $style['lineHeights']['base'], $style['letterSpacings']['base']], $model['textStyles']))->toBe([
                ['display', 72, 700, 1, -0.025], ['h1', 48, 700, 1.08, -0.02], ['h2', 36, 700, 1.1, -0.015], ['h3', 24, 700, 1.15, -0.01],
                ['body-lg', 18, 400, 1.6, 0], ['body-md', 16, 400, 1.6, 0], ['body-sm', 14, 400, 1.6, 0], ['caption', 12, 400, 1.6, 0],
            ]);
    });

    it('fills a schema-1 map\'s missing keys and slots with the defaults and normalizes what is stored', function () {
        $partial = BrandModel::fromConfig([
            'uid' => 'u',
            'colors' => ['primary' => ['hex' => 'ABCDEF']],
            'gradient' => ['from' => null, 'to' => 'neutral'],
            'fonts' => ['principal' => ['source' => 'ftp', 'assetUid' => ''], 'secondary' => ['enabled' => true]],
            'typeScale' => ['h2' => ['size' => '40', 'weight' => 700.0, 'family' => 'serif'], 'h3' => ['size' => 'big', 'lineHeight' => 1.25, 'family' => 'secondary']],
            'spacing' => ['md' => 12],
            // A layout stored before the content width (2026-11-10).
            'layout' => ['sectionPy' => '96px', 'sectionPx' => '16px'],
        ]);

        expect($partial['uid'])->toBe('u')
            ->and($partial['layout'])->toBe(['sectionPy' => '96px', 'sectionPx' => '16px', 'sectionMax' => '1280px'])
            ->and($partial['colorGroups'][0])->toBe(['slug' => 'primary', 'name' => 'Primary', 'role' => 'Primary action', 'enabled' => true])
            ->and(array_column(array_slice($partial['colors'], 0, 10), 'hex', 'slug'))->toBe(array_combine(BrandNames::stops(['primary']), ColorScale::generate('#abcdef')))
            ->and($partial['gradient'])->toBe(['enabled' => false, 'from' => null, 'to' => null])
            ->and($partial['fonts'][0]['source'])->toBe('google')
            ->and($partial['fonts'][0]['assetUid'])->toBeNull()
            // The secondary font takes its schema-1 default family.
            ->and($partial['fonts'][1])->toBe(['slug' => 'secondary', 'family' => 'Inter', 'source' => 'google', 'url' => '', 'assetUid' => null, 'fallback' => null])
            ->and($partial['textStyles'][2])->toBe(['slug' => 'h2', 'name' => 'Heading 2', 'font' => 'principal', 'weight' => 700, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 40], 'lineHeights' => ['base' => 1.25], 'letterSpacings' => ['base' => -0.02]])
            ->and($partial['textStyles'][3])->toBe(['slug' => 'h3', 'name' => 'Heading 3', 'font' => 'secondary', 'weight' => 700, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 24], 'lineHeights' => ['base' => 1.25], 'letterSpacings' => ['base' => 0]])
            ->and(BrandModel::values($partial, 'spacing')['md'])->toBe('12')
            ->and(BrandModel::values($partial, 'spacing')['xl'])->toBe('64px');
    });

    it('fills a schema-2 map\'s missing library names with the defaults, after what it stores, and normalizes what is stored', function () {
        $d = BrandModel::defaults();
        $model = BrandModel::fromConfig([
            'schema' => 2,
            'uid' => 'u',
            'colorGroups' => ['sand' => ['name' => 'Sand', 'sortOrder' => 0], 'primary' => ['name' => 'Brand', 'enabled' => false, 'sortOrder' => 1], 'junk' => 'not a group'],
            'colors' => ['sand-500' => ['group' => 'sand', 'hex' => 'D8C3A5', 'sortOrder' => 0], 'primary-500' => ['group' => 'primary', 'hex' => '#ABCDEF', 'sortOrder' => 1], 'ink' => ['hex' => 'not a colour', 'sortOrder' => 2]],
            'fonts' => ['principal' => ['family' => 'Lora', 'source' => 'ftp', 'assetUid' => '']],
            'textStyles' => [
                'h1' => ['font' => '', 'weight' => '600', 'sizes' => ['md' => '64', 'xxl' => 9], 'sortOrder' => 0],
                'lead' => ['name' => 'Lead', 'sizes' => ['base' => 20], 'sortOrder' => 1],
            ],
            'spacing' => ['md' => ['value' => 12, 'sortOrder' => 0]],
            'layout' => ['sectionPy' => '96px'],
        ]);
        $h1 = BrandModel::entry($d, 'textStyles', 'h1');
        $body = BrandModel::entry($d, 'textStyles', 'body-md');

        expect(array_column($model['colorGroups'], 'slug'))->toBe(['sand', 'primary', 'secondary', 'neutral'])
            ->and($model['colorGroups'][0])->toBe(['slug' => 'sand', 'name' => 'Sand', 'role' => '', 'enabled' => true])
            ->and($model['colorGroups'][1])->toBe(['slug' => 'primary', 'name' => 'Brand', 'role' => '', 'enabled' => false])
            ->and(array_slice($model['colors'], 0, 3))->toBe([
                ['slug' => 'sand-500', 'group' => 'sand', 'hex' => '#d8c3a5', 'name' => ''],
                ['slug' => 'primary-500', 'group' => 'primary', 'hex' => '#abcdef', 'name' => ''],
                ['slug' => 'ink', 'group' => null, 'hex' => 'not a colour', 'name' => ''],
            ])
            // Each library stop it lacks comes from the defaults, in the library's order.
            ->and(array_column(array_slice($model['colors'], 3), 'slug'))->toBe(array_values(array_diff(BrandNames::stops(BrandNames::COLOR_GROUPS), ['primary-500'])))
            ->and(BrandEdits::hex($model, 'primary-300'))->toBe(BrandEdits::hex($d, 'primary-300'))
            ->and($model['fonts'])->toBe([['slug' => 'principal', 'family' => 'Lora', 'source' => 'google', 'url' => '', 'assetUid' => null, 'fallback' => null]])
            ->and(array_column($model['textStyles'], 'slug'))->toBe(['h1', 'lead', 'display', 'h2', 'h3', 'body-lg', 'body-md', 'body-sm', 'caption'])
            ->and($model['textStyles'][0])->toBe(['slug' => 'h1', 'name' => '', 'font' => 'principal', 'weight' => 600, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => $h1['sizes']['base'], 'md' => 64], 'lineHeights' => $h1['lineHeights'], 'letterSpacings' => $h1['letterSpacings']])
            // A style of its own takes the body's values where it stores none.
            ->and($model['textStyles'][1])->toBe(['slug' => 'lead', 'name' => 'Lead', 'font' => 'principal', 'weight' => 400, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 20], 'lineHeights' => $body['lineHeights'], 'letterSpacings' => $body['letterSpacings']])
            ->and(BrandModel::values($model, 'spacing'))->toBe(['md' => '12'] + BrandModel::values($d, 'spacing'))
            ->and($model['radius'])->toBe($d['radius'])
            ->and($model['layout'])->toBe(['sectionPy' => '96px', 'sectionPx' => '24px', 'sectionMax' => '1280px'])
            ->and($model['gradient'])->toBe(['enabled' => false, 'from' => null, 'to' => null]);
    });

    it('orders each list by sortOrder, then slug, and draws the groups in that order', function () {
        $config = BrandHarness::siteConfig();
        $config['colorGroups'] += ['sky' => ['name' => 'Sky', 'enabled' => true, 'sortOrder' => 3], 'sand' => ['name' => 'Sand', 'enabled' => true, 'sortOrder' => 3], 'junk' => 'not a group'];
        $config['colors'] += ['sky-500' => ['group' => 'sky', 'hex' => '#87ceeb', 'sortOrder' => 30], 'sand-500' => ['group' => 'sand', 'hex' => 'D8C3A5', 'sortOrder' => 30]];
        $model = BrandModel::fromConfig($config);

        expect(array_column($model['colorGroups'], 'slug'))->toBe(['primary', 'secondary', 'neutral', 'sand', 'sky'])
            ->and(array_slice($model['colors'], 30))->toBe([
                ['slug' => 'sand-500', 'group' => 'sand', 'hex' => '#d8c3a5', 'name' => ''],
                ['slug' => 'sky-500', 'group' => 'sky', 'hex' => '#87ceeb', 'name' => ''],
            ])
            ->and(BrandModel::activeGroups($model))->toBe(['primary', 'secondary', 'neutral', 'sand', 'sky'])
            ->and(array_slice(BrandModel::activeColors($model), 30))->toBe(['sand-500' => '#d8c3a5', 'sky-500' => '#87ceeb']);
    });

    it('drops the secondary colours while the secondary group is off (Q27)', function () {
        $config = BrandHarness::siteConfig();
        $config['colorGroups']['secondary']['enabled'] = false;
        $model = BrandModel::fromConfig($config);

        expect(BrandModel::activeGroups($model))->toBe(['primary', 'neutral'])
            ->and(array_keys(BrandModel::activeColors($model)))->toBe(BrandNames::stops(['primary', 'neutral']));
    });

    it('draws a colour of no group, and never one whose hex is no colour', function () {
        $model = BrandHarness::siteModel();
        $model['colors'][] = ['slug' => 'accent', 'group' => null, 'hex' => '#123456'];
        $model['colors'][] = ['slug' => 'broken', 'group' => null, 'hex' => 'red'];

        expect(array_slice(BrandModel::activeColors($model), 30))->toBe(['accent' => '#123456']);
    });

    it('finds a font a text style draws with: its own, else the principal one, else the first', function () {
        $model = BrandEdits::font(BrandHarness::siteModel(), ['slug' => 'serif', 'family' => 'Lora']);
        $style = static fn (string $font): array => ['font' => $font] + $model['textStyles'][0];
        $noPrincipal = ['fonts' => [$model['fonts'][1]]] + $model;

        expect(BrandModel::styleFont($model, $style('serif'))['family'])->toBe('Lora')
            ->and(BrandModel::styleFont($model, $style('gone'))['family'])->toBe('Manrope')
            ->and(BrandModel::styleFont($noPrincipal, $style('gone'))['family'])->toBe('Lora')
            ->and(BrandModel::styleFont(['fonts' => []] + $model, $style('gone')))->toBeNull();
    });
});

describe('writing fieldsLibrary.brand', function () {
    it('writes back exactly the stored map, so an unchanged save writes nothing', function () {
        $config = BrandHarness::siteConfig();

        expect(BrandModel::toConfig(BrandModel::fromConfig($config)))->toBe($config)
            ->and(BrandModel::toConfig(BrandHarness::siteModel()))->toBe($config);
    });

    it('stores the map as Project Config does: key-sorted, empty maps left out, unchanged by a YAML round trip', function () {
        $config = BrandModel::toConfig(BrandHarness::siteModel());
        $yaml = Yaml::parse(Yaml::dump($config, 20, 2));

        expect(ProjectConfigHelper::cleanupConfig($config))->toBe($config)
            ->and(array_keys($config))->toBe(['colorGroups', 'colors', 'fonts', 'gradient', 'layout', 'radius', 'schema', 'spacing', 'textStyles', 'uid'])
            ->and($config['schema'])->toBe(2)
            ->and(array_keys($config['textStyles']))->toBe(['body-lg', 'body-md', 'body-sm', 'caption', 'display', 'h1', 'h2', 'h3'])
            ->and($config['textStyles']['h1'])->toBe(['font' => 'principal', 'letterSpacings' => ['base' => -0.01], 'lineHeights' => ['base' => 1.1], 'name' => 'Heading 1', 'sizes' => ['base' => 56], 'sortOrder' => 1, 'weight' => 500])
            ->and($config['colors']['primary-500'])->toBe(['group' => 'primary', 'hex' => '#4000ff', 'sortOrder' => 5])
            ->and($config['spacing']['2xl'])->toBe(['sortOrder' => 6, 'value' => '160px'])
            ->and($yaml)->toBe($config)
            ->and(BrandModel::fromConfig($yaml))->toBe(BrandHarness::siteModel());
    });

    it('keys each list by slug with its position as sortOrder, and reads it back in order', function () {
        $model = BrandEdits::group(BrandEdits::group(BrandHarness::siteModel(), 'sky', 'Sky', '#87ceeb'), 'sand', 'Sand', '#d8c3a5');
        $model['colors'][] = ['slug' => 'accent', 'group' => null, 'hex' => '#123456', 'name' => 'Accent'];
        $config = BrandModel::toConfig($model);

        expect(array_map(static fn (array $g): int => $g['sortOrder'], $config['colorGroups']))->toBe(['neutral' => 2, 'primary' => 0, 'sand' => 4, 'secondary' => 1, 'sky' => 3])
            ->and($config['colorGroups']['sky'])->toBe(['enabled' => true, 'name' => 'Sky', 'role' => '', 'sortOrder' => 3])
            ->and($config['colors']['sky-50'])->toBe(['group' => 'sky', 'hex' => ColorScale::generate('#87ceeb')['50'], 'sortOrder' => 30])
            ->and($config['colors']['sand-900']['sortOrder'])->toBe(49)
            // A colour of no group stores no group, and its name.
            ->and($config['colors']['accent'])->toBe(['hex' => '#123456', 'name' => 'Accent', 'sortOrder' => 50])
            ->and(BrandModel::fromConfig($config))->toBe($model);
    });

    it('keeps a style\'s own font, its values at other breakpoints and a null gradient end through a round trip', function () {
        $model = BrandEdits::styleFont(BrandEdits::font(BrandModel::defaults(), ['slug' => 'secondary', 'family' => 'Playfair Display']), ['h1'], 'secondary');
        $model = BrandEdits::set($model, 'textStyles', 'h1', ['sizes' => ['base' => 48, 'md' => 64], 'letterSpacings' => ['base' => -0.02, 'lg' => 0]]);
        $model['gradient']['to'] = null;
        $config = BrandModel::toConfig($model);

        expect($config['textStyles']['h1'])->toBe(['font' => 'secondary', 'letterSpacings' => ['base' => -0.02, 'lg' => 0], 'lineHeights' => ['base' => 1.08], 'name' => 'Heading 1', 'sizes' => ['base' => 48, 'md' => 64], 'sortOrder' => 1, 'weight' => 700])
            ->and($config['fonts']['secondary'])->toBe(['assetUid' => null, 'fallback' => null, 'family' => 'Playfair Display', 'sortOrder' => 1, 'source' => 'google', 'url' => ''])
            ->and($config['gradient'])->toBe(['enabled' => false, 'from' => 'primary-500', 'to' => null])
            ->and(BrandModel::fromConfig($config))->toBe($model);
    });
});

describe('the fields and the source a Figma file fills (plugin schema 2.16.0)', function () {
    // Pre:  none
    // Post: returns a small FigmaFoundations section of file K: a colour, a Font Size variable and one text style
    $section = static fn (): array => FigmaFoundations::fromExport([
        'schema' => 'figma-foundations@1',
        'source' => ['fileKey' => 'K', 'fileName' => 'Kit', 'exportedAt' => '2026-11-18'],
        'collections' => [
            ['id' => 'C:color', 'name' => 'Colors', 'defaultModeId' => 'c0', 'modes' => [['id' => 'c0', 'name' => 'Default']]],
            ['id' => 'C:type', 'name' => 'Font Size', 'defaultModeId' => 'd', 'modes' => [['id' => 'd', 'name' => 'Desktop'], ['id' => 'm', 'name' => 'Mobile']]],
        ],
        'variables' => [
            ['id' => 'V:ink', 'name' => 'navy/bg', 'type' => 'COLOR', 'collection' => 'C:color', 'values' => ['c0' => '#0A1F44']],
            ['id' => 'V:h1', 'name' => 'heading/h1', 'type' => 'FLOAT', 'collection' => 'C:type', 'values' => ['d' => 56, 'm' => 36]],
        ],
        'textStyles' => [['name' => 'Typography/Lead', 'family' => 'Inter', 'style' => 'Italic', 'size' => 56, 'sizeVariable' => 'V:h1', 'lineHeight' => ['unit' => 'PERCENT', 'value' => 120], 'letterSpacing' => ['unit' => 'PERCENT', 'value' => 0], 'textCase' => 'UPPER']],
    ])['figma'];

    it('stores a text style\'s italic, case and line-height unit only when set, and a colour\'s, a spacing\'s and a radius\'s name only when it has one', function () {
        $model = BrandEdits::set(BrandModel::defaults(), 'textStyles', 'h1', ['italic' => true, 'case' => 'uppercase', 'lineHeightUnit' => 'percent']);
        $model = BrandEdits::set($model, 'spacing', 'md', ['name' => 'space / 16']);
        $model = BrandEdits::set($model, 'radius', 'sm', ['name' => 'radius / 4']);
        $model['colors'][] = ['slug' => 'navy-bg', 'group' => null, 'hex' => '#0a1f44', 'name' => 'navy / bg'];
        $config = BrandModel::toConfig($model);

        expect($config['textStyles']['h1'])->toMatchArray(['italic' => true, 'case' => 'uppercase', 'lineHeightUnit' => 'percent'])
            ->and($config['textStyles']['h2'])->not->toHaveKeys(['italic', 'case', 'lineHeightUnit'])
            ->and($config['spacing']['md'])->toBe(['name' => 'space / 16', 'sortOrder' => 3, 'value' => '16px'])
            ->and($config['spacing']['lg'])->toBe(['sortOrder' => 4, 'value' => '32px'])
            ->and($config['radius']['sm'])->toBe(['name' => 'radius / 4', 'sortOrder' => 0, 'value' => '4px'])
            ->and($config['colors']['navy-bg'])->toBe(['hex' => '#0a1f44', 'name' => 'navy / bg', 'sortOrder' => 30])
            ->and($config['colors']['primary-500'])->not->toHaveKey('name')
            ->and(BrandModel::fromConfig($config))->toBe($model);
    });

    it('reads a line-height unit other than percent or px, and an empty case, as none', function () {
        $config = BrandModel::toConfig(BrandModel::defaults());
        $config['textStyles']['h1'] += ['lineHeightUnit' => 'em', 'case' => ''];

        expect(BrandModel::entry(BrandModel::fromConfig($config), 'textStyles', 'h1'))->toMatchArray(['lineHeightUnit' => null, 'case' => null]);
    });

    it('keeps the file it was loaded from as its source, through a round trip, and its baseline is that section', function () use ($section) {
        $model = FoundationsMerge::apply(BrandModel::defaults(), $section(), [], ['fingerprint' => 'abc', 'loadedAt' => '2026-11-18T09:00:00Z'])['model'];
        $config = BrandModel::toConfig($model);

        expect($config['source'])->toMatchArray(['fileKey' => 'K', 'fileName' => 'Kit', 'exportedAt' => '2026-11-18', 'fingerprint' => 'abc', 'loadedAt' => '2026-11-18T09:00:00Z'])
            ->and($config['source']['foundations'])->not->toHaveKey('source')
            ->and(array_keys($config['source']['foundations']['colors']))->toBe(['navy-bg'])
            ->and(BrandModel::fromConfig($config))->toBe($model)
            ->and(FoundationsMerge::baseline($model))->toBe($section())
            ->and(BrandModel::toConfig(BrandModel::defaults()))->not->toHaveKey('source');
    });

    it('loads a stored map that still holds the Figma section of a plugin before 2.16.0 as a first load of it', function () use ($section) {
        $config = BrandModel::toConfig(BrandHarness::siteModel()) + ['figma' => FigmaFoundations::toConfig($section())];
        $model = BrandModel::fromConfig($config);

        expect($model)->toBe(FoundationsMerge::firstLoad(BrandHarness::siteModel(), $section()))
            ->and($model)->not->toHaveKey('figma')
            ->and($model['source']['fileKey'])->toBe('K')
            ->and(BrandModel::entry($model, 'colors', 'navy-bg'))->toBe(['slug' => 'navy-bg', 'group' => null, 'hex' => '#0a1f44', 'name' => 'navy / bg'])
            ->and(BrandModel::entry($model, 'textStyles', 'lead'))->toMatchArray(['name' => 'Typography / Lead', 'italic' => true, 'case' => 'uppercase', 'lineHeightUnit' => 'percent', 'sizes' => ['base' => 36, 'lg' => 56]]);
    });

    it('reads its source and leaves a figma section beside it unread, so a load is never made twice', function () use ($section) {
        $loaded = FoundationsMerge::firstLoad(BrandHarness::siteModel(), $section());
        $other = FigmaFoundations::toConfig(['source' => ['fileKey' => 'OTHER', 'fileName' => 'Other', 'exportedAt' => '']] + array_diff_key($section(), ['source' => true]));

        expect(BrandModel::fromConfig(BrandModel::toConfig($loaded) + ['figma' => $other]))->toBe($loaded);
    });

    it('gives a named colour its own variable, --fl-c-<slug>, and a group\'s stop or a colour it lacks --fl-<slug>', function () {
        $model = BrandModel::defaults();
        $model['colors'][] = ['slug' => 'navy-bg', 'group' => null, 'hex' => '#0a1f44', 'name' => 'navy / bg'];

        expect([BrandModel::colorVar($model, 'navy-bg'), BrandModel::colorVar($model, 'primary-500'), BrandModel::colorVar($model, 'gone')])->toBe(['--fl-c-navy-bg', '--fl-primary-500', '--fl-gone']);
    });
});

describe('slugs', function () {
    it('slugs colour names and never reuses a library colour group\'s or a taken slug', function () {
        expect(BrandModel::slugify('  Warm Sand!  '))->toBe('warm-sand')
            ->and(BrandModel::slugify('***'))->toBe('color')
            ->and(BrandModel::uniqueSlug('primary', []))->toBe('primary-2')
            ->and(BrandModel::uniqueSlug('neutral', []))->toBe('neutral-2')
            ->and(BrandModel::uniqueSlug('sand', ['sand', 'sand-2']))->toBe('sand-3')
            ->and(BrandModel::uniqueSlug('sand', []))->toBe('sand');
    });
});

describe('the Background tones (P15)', function () {
    it('stores only the inks a Brand changed, reads the others at their defaults, and stores none for a Brand that kept them', function () {
        $model = BrandModel::defaults();
        $model['grounds']['dark']['ink'] = 'neutral-100';
        $model['grounds']['brand']['ink-surface'] = 'black/30';
        $config = ProjectConfigHelper::cleanupConfig(BrandModel::toConfig($model));
        $read = BrandModel::fromConfig($config);

        expect($config['grounds'])->toBe(['brand' => ['ink-surface' => 'black/30'], 'dark' => ['ink' => 'neutral-100']])
            ->and($read['grounds'])->toBe($model['grounds'])
            ->and(array_keys($read['grounds']['dark']))->toBe(BrandGrounds::INKS)
            ->and(BrandModel::toConfig(BrandModel::defaults()))->not->toHaveKey('grounds')
            ->and(BrandModel::fromConfig(BrandHarness::siteConfig())['grounds'])->toBe(BrandGrounds::DEFAULTS);
    });
});
