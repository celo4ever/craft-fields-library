<?php

use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandFonts;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandMarks;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\brand\BrandGrounds;
use celo4ever\fieldslibrary\brand\FigmaFoundations;
use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\controls\CraftTokenSets;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

require_once dirname(__DIR__) . '/Figma/support.php';

// A Figma file's foundations (docs/figma/J3-FOUNDATIONS.md, docs/specs/BRAND-TOKENS.md §2, §5): a figma-foundations@1
// export is read into a FigmaFoundations section, which a load pours into the Brand's own lists, so its colours, text
// styles and marks draw through the Brand's CSS variables, utilities and registry tokens.

// Pre:  $extra adds or replaces top-level keys of the export
// Post: returns a small figma-foundations@1 export: a colour (and an alias of it), a type collection with
//       Desktop, Mobile and Tablet modes, a spacing variable and three text styles
function fl_ff_export(array $extra = []): array
{
    return $extra + [
        'schema' => 'figma-foundations@1',
        'source' => ['fileKey' => 'K', 'fileName' => 'Kit', 'exportedAt' => '2026-10-20'],
        'collections' => [
            ['id' => 'C:color', 'name' => 'Colors', 'defaultModeId' => 'c0', 'modes' => [['id' => 'c0', 'name' => 'Default']]],
            ['id' => 'C:type', 'name' => 'Font Size', 'defaultModeId' => 'd', 'modes' => [['id' => 'd', 'name' => 'Desktop'], ['id' => 'm', 'name' => 'Mobile'], ['id' => 't', 'name' => 'Tablet']]],
            ['id' => 'C:space', 'name' => 'Spacing', 'defaultModeId' => 's0', 'modes' => [['id' => 's0', 'name' => 'Mode 1']]],
        ],
        'variables' => [
            ['id' => 'V:ink', 'name' => 'black/Ink 1', 'type' => 'COLOR', 'collection' => 'C:color', 'values' => ['c0' => '#051B1D']],
            ['id' => 'V:text', 'name' => 'text/default', 'type' => 'COLOR', 'collection' => 'C:color', 'values' => ['c0' => ['alias' => 'V:ink']]],
            ['id' => 'V:h1', 'name' => 'heading/h1', 'type' => 'FLOAT', 'collection' => 'C:type', 'values' => ['d' => 56, 'm' => 36, 't' => 44]],
            ['id' => 'V:body', 'name' => 'body/normal', 'type' => 'FLOAT', 'collection' => 'C:type', 'values' => ['d' => 16, 'm' => 16, 't' => 16]],
            ['id' => 'V:s16', 'name' => 'space/16', 'type' => 'FLOAT', 'collection' => 'C:space', 'values' => ['s0' => 16]],
        ],
        'textStyles' => [
            ['name' => 'Typography/Headings/Heading 1', 'family' => 'Manrope', 'style' => 'Bold', 'size' => 56, 'sizeVariable' => 'V:h1', 'lineHeight' => ['unit' => 'PERCENT', 'value' => 110.00000238], 'letterSpacing' => ['unit' => 'PERCENT', 'value' => 0]],
            ['name' => 'Typography/Body/Intro', 'family' => 'Inter', 'style' => 'Semi Bold Italic', 'size' => 40, 'sizeVariable' => 'V:body', 'lineHeight' => ['unit' => 'PIXELS', 'value' => 60], 'letterSpacing' => ['unit' => 'PIXELS', 'value' => -0.8]],
            ['name' => 'Typography/Brand/Intro', 'family' => 'Manrope', 'style' => 'Regular', 'size' => 16, 'sizeVariable' => null, 'lineHeight' => ['unit' => 'AUTO'], 'letterSpacing' => ['unit' => 'PERCENT', 'value' => -2.2]],
        ],
    ];
}

// Pre:  $export is a figma-foundations@1 export that reads
// Post: returns the default Brand loaded from it with every row's default (FoundationsMerge::firstLoad())
function fl_ff_loaded(array $export): array
{
    return FoundationsMerge::firstLoad(BrandModel::defaults(), FigmaFoundations::fromExport($export)['figma']);
}

describe('reading an export', function () {
    it('keeps the designer\'s names and gives each kind CSS-safe slugs, sizes per breakpoint and unitless units', function () {
        $r = FigmaFoundations::fromExport(fl_ff_export());
        $f = $r['figma'];

        expect($r['errors'])->toBe([])
            ->and($f['modes'])->toBe(['d' => ['name' => 'Desktop', 'breakpoint' => 'lg'], 'm' => ['name' => 'Mobile', 'breakpoint' => 'base'], 't' => ['name' => 'Tablet', 'breakpoint' => 'md']])
            ->and([$f['typeCollection'], $f['defaultMode']])->toBe(['C:type', 'd'])
            ->and([FigmaFoundations::modeBreakpoint($f, ['C:type' => 'm']), FigmaFoundations::modeBreakpoint($f, ['C:other' => 'x']), FigmaFoundations::modeBreakpoint($f, null)])->toBe(['base', 'lg', 'lg'])
            ->and($f['colors'])->toBe([
                ['slug' => 'black-ink-1', 'name' => 'black/Ink 1', 'id' => 'V:ink', 'hex' => '#051b1d'],
                ['slug' => 'text-default', 'name' => 'text/default', 'id' => 'V:text', 'hex' => '#051b1d'],
            ])
            ->and($f['sizes'][0])->toBe(['slug' => 'heading-h1', 'name' => 'heading/h1', 'id' => 'V:h1', 'values' => ['base' => 36, 'md' => 44, 'lg' => 56]])
            ->and($f['spacing'])->toBe([['slug' => 'space-16', 'name' => 'space/16', 'id' => 'V:s16', 'px' => 16]])
            ->and(array_column($f['textStyles'], 'slug'))->toBe(['heading-1', 'body-intro', 'brand-intro'])
            ->and($f['textStyles'][0])->toMatchArray(['family' => 'Manrope', 'weight' => 700, 'italic' => false, 'lineHeight' => 1.1, 'letterSpacing' => 0, 'size' => 'heading-h1', 'lineHeightUnit' => 'percent'])
            ->and($f['textStyles'][1])->toMatchArray(['family' => 'Inter', 'weight' => 600, 'italic' => true, 'lineHeight' => 1.5, 'letterSpacing' => -0.02, 'size' => 'body-normal', 'lineHeightUnit' => 'px'])
            ->and($f['textStyles'][2])->toMatchArray(['weight' => 400, 'lineHeight' => null, 'letterSpacing' => -0.022, 'size' => null])
            ->and($f['textStyles'][2])->not->toHaveKey('lineHeightUnit');
    });

    it('falls back to the default mode, moves Desktop to xl beside a Laptop, and refuses a size missing a mode', function () {
        $f = FigmaFoundations::fromExport(fl_ff_export())['figma'];
        $laptop = fl_ff_export();
        $laptop['collections'][1]['modes'][] = ['id' => 'l', 'name' => 'Laptop'];
        foreach ($laptop['variables'] as $i => $variable) {
            if ($variable['collection'] === 'C:type') {
                $laptop['variables'][$i]['values']['l'] = $variable['values']['d'];
            }
        }
        $missing = fl_ff_export();
        unset($missing['variables'][2]['values']['t']);

        expect(FigmaFoundations::modeBreakpoint($f, ['C:type' => 'gone']))->toBe('lg')
            ->and(FigmaFoundations::fromExport($laptop)['figma']['modes'])->toMatchArray(['d' => ['name' => 'Desktop', 'breakpoint' => 'xl'], 'l' => ['name' => 'Laptop', 'breakpoint' => 'lg']])
            ->and(implode(' ', FigmaFoundations::fromExport($missing)['errors']))->toContain('The size “heading/h1” has no value in the mode “Tablet”.');
    });

    it('refuses what it cannot translate: another schema, an unknown mode, no Mobile, a bad colour, a slug twice', function () {
        $modes = fl_ff_export();
        $modes['collections'][1]['modes'] = [['id' => 'd', 'name' => 'Desktop'], ['id' => 'w', 'name' => 'Watch']];
        $colour = fl_ff_export();
        $colour['variables'][0]['values'] = ['c0' => 'red'];
        $twice = fl_ff_export();
        $twice['variables'][] = ['id' => 'V:ink2', 'name' => 'black / ink 1', 'type' => 'COLOR', 'collection' => 'C:color', 'values' => ['c0' => '#000000']];

        expect(FigmaFoundations::fromExport(['schema' => 'x'])['errors'])->toBe(['The foundations file is not figma-foundations@1.'])
            ->and(implode(' ', FigmaFoundations::fromExport($modes)['errors']))->toContain('“Watch” names no breakpoint')->toContain('no Mobile mode')
            ->and(implode(' ', FigmaFoundations::fromExport($colour)['errors']))->toContain('“black/Ink 1” has no #rrggbb value')
            ->and(implode(' ', FigmaFoundations::fromExport($twice)['errors']))->toContain('share the name “black-ink-1”')
            ->and(FigmaFoundations::fromExport($twice)['figma'])->toBeNull();
    });

    it('refuses a text style family that could leave its place in the brand CSS, as a Brand file\'s section is checked', function () {
        $markup = fl_ff_export();
        $markup['textStyles'][0]['family'] = 'Manrope</style><script>window.FL=1</script><style>';
        $quote = fl_ff_export();
        $quote['textStyles'][1]['family'] = "a\\'} .fl-probe{color:red} .fl-tail{--fl-x:\\'";

        expect(FigmaFoundations::fromExport($markup))->toBe(['figma' => null, 'errors' => ['The text style "heading-1" has the family "Manrope<\/style><script>window.FL=1<\/script><style>": letters, digits, spaces, dots, underscores and hyphens only.']])
            ->and(FigmaFoundations::fromExport($quote)['errors'][0])->toStartWith('The text style "body-intro" has the family')
            ->and(FigmaFoundations::check(FigmaFoundations::fromExport(fl_ff_export())['figma']))->toBe([]);
    });

    it('reads the prepared Ilumnia file: 20 colours, 18 sizes, 40 spacing and 2 radius variables, 29 text styles', function () {
        $export = json_decode((string) file_get_contents(fl_fg_fixture('foundations-ilumnia.json')), true);
        $r = FigmaFoundations::fromExport($export);
        // The same export as one from before scopes and cases: no radius and no case is written.
        $older = $export;
        $older['variables'] = array_map(static fn (array $v): array => array_diff_key($v, ['scopes' => true]), array_values(array_filter($export['variables'], static fn (array $v): bool => !str_starts_with($v['name'], 'radius/'))));
        $older['textStyles'] = array_map(static fn (array $s): array => array_diff_key($s, ['textCase' => true]), $export['textStyles']);
        $o = FigmaFoundations::fromExport($older);

        expect($r['errors'])->toBe([])
            ->and(array_map('count', array_intersect_key($r['figma'], array_flip(['colors', 'sizes', 'spacing', 'radii', 'textStyles']))))->toBe(['colors' => 20, 'sizes' => 18, 'spacing' => 40, 'radii' => 2, 'textStyles' => 29])
            ->and(array_column($r['figma']['radii'], 'px', 'slug'))->toBe(['radius-8' => 8, 'radius-full' => 9999])
            ->and(array_column($r['figma']['textStyles'], 'size', 'slug'))->toMatchArray(['heading-1' => 'heading-h1', 'intro' => 'body-intro', 'wordmark' => 'brand-wordmark'])
            ->and(array_column(array_filter($r['figma']['textStyles'], static fn (array $s): bool => isset($s['case'])), 'case', 'slug'))->toBe(['eyebrow' => 'uppercase'])
            ->and($o['figma'])->not->toHaveKey('radii')
            ->and(array_filter($o['figma']['textStyles'], static fn (array $s): bool => isset($s['case'])))->toBe([]);
    });

    it('keeps a number variable scoped to corners alone as a radius, and one scoped to gaps, to everything or to nothing as spacing', function () {
        $export = fl_ff_export();
        $export['collections'][] = ['id' => 'C:radius', 'name' => 'Radius', 'defaultModeId' => 'r0', 'modes' => [['id' => 'r0', 'name' => 'Default']]];
        $export['variables'][4]['scopes'] = ['GAP'];
        array_push($export['variables'],
            ['id' => 'V:r8', 'name' => 'radius/8', 'type' => 'FLOAT', 'collection' => 'C:radius', 'scopes' => ['CORNER_RADIUS'], 'values' => ['r0' => 8]],
            ['id' => 'V:rfull', 'name' => 'radius/full', 'type' => 'FLOAT', 'collection' => 'C:radius', 'scopes' => ['CORNER_RADIUS'], 'values' => ['r0' => 9999]],
            ['id' => 'V:any', 'name' => 'size/any', 'type' => 'FLOAT', 'collection' => 'C:radius', 'scopes' => ['ALL_SCOPES'], 'values' => ['r0' => 12]],
            ['id' => 'V:both', 'name' => 'size/both', 'type' => 'FLOAT', 'collection' => 'C:radius', 'scopes' => ['CORNER_RADIUS', 'GAP'], 'values' => ['r0' => 20]],
        );
        $f = FigmaFoundations::fromExport($export)['figma'];

        expect($f['radii'])->toBe([
            ['slug' => 'radius-8', 'name' => 'radius/8', 'id' => 'V:r8', 'px' => 8],
            ['slug' => 'radius-full', 'name' => 'radius/full', 'id' => 'V:rfull', 'px' => 9999],
        ])
            ->and(array_column($f['spacing'], 'id'))->toBe(['V:s16', 'V:any', 'V:both'])
            ->and(array_keys($f))->toBe(['source', 'typeCollection', 'defaultMode', 'modes', 'colors', 'sizes', 'spacing', 'radii', 'textStyles'])
            ->and(FigmaFoundations::fromConfig(FigmaFoundations::toConfig($f)))->toBe($f)
            ->and(array_keys(FigmaFoundations::toConfig($f)['radii']))->toBe(['radius-8', 'radius-full']);
    });

    it('keeps the number variable named content-width as the content width, not a spacing, and refuses two or a width of 0', function () {
        $export = fl_ff_export();
        $export['variables'][] = ['id' => 'V:cw', 'name' => 'Content width', 'type' => 'FLOAT', 'collection' => 'C:space', 'scopes' => ['WIDTH_HEIGHT'], 'values' => ['s0' => 1280]];
        $f = FigmaFoundations::fromExport($export)['figma'];
        $two = $export;
        $two['variables'][] = ['id' => 'V:cw2', 'name' => 'content-width', 'type' => 'FLOAT', 'collection' => 'C:space', 'values' => ['s0' => 1200]];
        $zero = $export;
        $zero['variables'][5]['values']['s0'] = 0;

        expect($f['contentWidth'])->toBe(['name' => 'Content width', 'id' => 'V:cw', 'px' => 1280])
            ->and(array_column($f['spacing'], 'id'))->toBe(['V:s16'])
            ->and(array_keys($f))->toBe(['source', 'typeCollection', 'defaultMode', 'modes', 'colors', 'sizes', 'spacing', 'contentWidth', 'textStyles'])
            ->and(FigmaFoundations::fromConfig(FigmaFoundations::toConfig($f)))->toBe($f)
            ->and(FigmaFoundations::fromExport(fl_ff_export())['figma'])->not->toHaveKey('contentWidth')
            ->and(FigmaFoundations::fromExport($two)['errors'])->toBe(['Two number variables are named “content-width”: keep one, the content width.'])
            ->and(FigmaFoundations::fromExport($zero)['errors'])->toBe(['The content width "Content width" is no width above 0: "0".']);
    });

    it('keeps a text style\'s case, and none for Original or an export without it', function () {
        $export = fl_ff_export();
        $export['textStyles'][0]['textCase'] = 'UPPER';
        $export['textStyles'][1]['textCase'] = 'TITLE';
        $export['textStyles'][2]['textCase'] = 'ORIGINAL';
        $export['textStyles'][] = ['name' => 'Typography/Body/Quiet', 'family' => 'Manrope', 'style' => 'Regular', 'size' => 16, 'sizeVariable' => 'V:body', 'textCase' => 'LOWER'];
        $export['textStyles'][] = ['name' => 'Typography/Body/Caps', 'family' => 'Manrope', 'style' => 'Regular', 'size' => 16, 'sizeVariable' => 'V:body', 'textCase' => 'SMALL_CAPS'];
        $f = FigmaFoundations::fromExport($export)['figma'];

        expect(array_column($f['textStyles'], 'case', 'slug'))->toBe(['heading-1' => 'uppercase', 'body-intro' => 'capitalize', 'quiet' => 'lowercase', 'caps' => 'small-caps'])
            ->and($f['textStyles'][2])->not->toHaveKey('case')
            ->and(FigmaFoundations::fromConfig(FigmaFoundations::toConfig($f)))->toBe($f);
    });
});

describe('storing, CSS and tokens', function () {
    it('stores as maps keyed by slug and reads back the same section', function () {
        $f = FigmaFoundations::fromExport(fl_ff_export())['figma'];
        $config = FigmaFoundations::toConfig($f);

        expect(array_keys($config['colors']))->toBe(['black-ink-1', 'text-default'])
            ->and($config['textStyles']['body-intro']['sortOrder'])->toBe(1)
            ->and(FigmaFoundations::fromConfig($config))->toBe($f)
            ->and(FigmaFoundations::fromConfig(null))->toBeNull();
    });

    it('writes a loaded file\'s colours and its text styles\' sizes per breakpoint into :root, and one utility per text style after it', function () {
        $model = fl_ff_loaded(fl_ff_export());
        $css = BrandCss::build($model);
        $vars = BrandCss::vars($model);

        expect($vars)->toMatchArray(['--fl-c-black-ink-1' => '#051b1d', '--fl-c-text-default' => '#051b1d', '--fl-text-heading-1' => '36px', '--fl-text-heading-1--base' => '36px', '--fl-text-heading-1--md' => '44px', '--fl-text-heading-1--lg' => '56px'])
            ->and($vars)->toMatchArray(['--fl-text-body-intro-weight' => '600', '--fl-text-body-intro-style' => 'italic', '--fl-text-body-intro-leading' => '1.5', '--fl-text-body-intro-family' => "'Inter', 'Inter Fallback', sans-serif", '--fl-text-body-intro-tracking' => '-0.02em'])
            ->and($vars)->not->toHaveKey('--fl-text-heading-h1-base')
            ->and($css)->toContain("@media (width >= 48rem) {\n  :root {\n    --fl-text-heading-1: 44px;\n    --fl-text-body-intro: 16px;\n  }\n}")
            ->and(strpos($css, '@utility fl-text-heading-1 {'))->toBeGreaterThan(strpos($css, ':root {'))
            ->and($css)->toContain("@utility fl-text-body-intro {\n  font-size: var(--fl-text-body-intro);\n  font-weight: var(--tw-font-weight, var(--fl-text-body-intro-weight));\n  line-height: var(--tw-leading, var(--fl-text-body-intro-leading));\n  font-family: var(--fl-text-body-intro-family);\n  letter-spacing: var(--tw-tracking, var(--fl-text-body-intro-tracking));\n  font-style: var(--fl-text-body-intro-style);\n}")
            ->and($css)->not->toContain('@utility ts-')
            ->and(BrandCss::rootCss($model))->not->toContain('@utility');
    });

    it('writes a percent line height rounded to the pixel at the element\'s size, as Figma lays it out, and a pixel one as its ratio', function () {
        $f = FigmaFoundations::fromExport(fl_ff_export())['figma'];
        $vars = BrandCss::vars(fl_ff_loaded(fl_ff_export()));
        $config = $f;
        $config['textStyles'][1]['lineHeightUnit'] = 'em';

        expect($vars['--fl-text-heading-1-leading'])->toBe('round(1.1em, 1px)')
            ->and($vars['--fl-text-body-intro-leading'])->toBe('1.5')
            ->and(FigmaFoundations::fromConfig($f)['textStyles'][0]['lineHeightUnit'])->toBe('percent')
            ->and(FigmaFoundations::fromConfig($config)['textStyles'][1])->not->toHaveKey('lineHeightUnit');
    });

    it('draws a text style whose line height is Figma\'s auto at the line height it drew before, normal', function () {
        $vars = BrandCss::vars(fl_ff_loaded(fl_ff_export()));

        expect(FigmaFoundations::fromExport(fl_ff_export())['figma']['textStyles'][2]['lineHeight'])->toBeNull()
            ->and($vars['--fl-text-brand-intro-leading'])->toBe('normal');
    });

    it('writes a text style\'s case into its utility: text-transform, or font-variant-caps for small capitals', function () {
        $export = fl_ff_export();
        $export['textStyles'][0]['textCase'] = 'UPPER';
        $export['textStyles'][1]['textCase'] = 'SMALL_CAPS_FORCED';
        $model = fl_ff_loaded($export);
        $css = BrandCss::build($model);

        expect(BrandCss::vars($model))->toMatchArray(['--fl-text-heading-1-case' => 'uppercase', '--fl-text-body-intro-case' => 'all-small-caps'])
            ->and($css)->toContain("  letter-spacing: var(--tw-tracking, var(--fl-text-heading-1-tracking));\n  text-transform: var(--fl-text-heading-1-case);\n}")
            ->and($css)->toContain("  font-style: var(--fl-text-body-intro-style);\n  font-variant-caps: var(--fl-text-body-intro-case);\n}")
            ->and($css)->toContain("@utility fl-text-brand-intro {\n  font-size: var(--fl-text-brand-intro);\n  font-weight: var(--tw-font-weight, var(--fl-text-brand-intro-weight));\n  line-height: var(--tw-leading, var(--fl-text-brand-intro-leading));\n  font-family: var(--fl-text-brand-intro-family);\n  letter-spacing: var(--tw-tracking, var(--fl-text-brand-intro-tracking));\n}");
    });

    it('adds its colours, its text styles and their values per breakpoint to the registry: the style in textStyle, the overrides in textSize', function () {
        $sets = TokenSets::fromBrand(fl_ff_loaded(fl_ff_export()));
        $sources = RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls');
        $registry = RegistryBuilder::build($sources, $sets)->toArray();
        $plain = RegistryBuilder::build($sources, TokenSets::defaults())->toArray();
        $classes = static fn (array $registry, string $group): array => array_column($registry['groups'][$group]['values'], 'class', 'value');

        expect($sets['namedColors'])->toBe(['black-ink-1', 'text-default'])
            ->and($sets['textStyles'])->toBe([...BrandNames::TEXT_STYLES, 'heading-1', 'body-intro', 'brand-intro'])
            ->and(array_slice($sets['text'], 8))->toBe(['heading-1--base', 'heading-1--md', 'heading-1--lg', 'body-intro--base', 'body-intro--md', 'body-intro--lg', 'brand-intro--base'])
            ->and($classes($registry, 'textStyle'))->toMatchArray(['h1' => 'fl-text-h1', 'heading-1' => 'fl-text-heading-1', 'body-intro' => 'fl-text-body-intro', 'brand-intro' => 'fl-text-brand-intro'])
            ->and($classes($registry, 'textSize'))->toMatchArray(['heading-1--md' => '[font-size:var(--fl-text-heading-1--md)]', 'h1--base' => '[font-size:var(--fl-text-h1--base)]'])
            ->and($classes($registry, 'textSize'))->not->toHaveKey('h1')
            ->and($classes($registry, 'textColor'))->toMatchArray(['black-ink-1' => 'text-[var(--fl-c-black-ink-1)]'])
            ->and($registry['profiles']['tag:h1'])->toContain('textStyle')
            // A Brand without a file still has the library's text styles in textStyle.
            ->and($classes($plain, 'textStyle'))->toBe(array_combine(BrandNames::TEXT_STYLES, array_map(static fn (string $s): string => "fl-text-{$s}", BrandNames::TEXT_STYLES)))
            ->and($plain['profiles']['tag:h1'])->toContain('textStyle');
    });

    it('fills no text style with a Figma size named like one: only the style that takes the size draws it', function () {
        $export = fl_ff_export();
        $export['variables'][3]['name'] = 'body/md';
        $export['variables'][3]['values'] = ['d' => 20, 'm' => 15, 't' => 18];
        $model = fl_ff_loaded($export);

        expect(BrandModel::entry($model, 'textStyles', 'body-md')['sizes'])->toBe(BrandModel::entry(BrandModel::defaults(), 'textStyles', 'body-md')['sizes'])
            ->and(BrandModel::entry($model, 'textStyles', 'body-intro')['sizes'])->toBe(['base' => 15, 'md' => 18, 'lg' => 20])
            ->and(TokenSets::fromBrand($model)['text'])->not->toContain('body-md-base');
    });

    it('names its colours and text styles for the editor: their display label and the provenance design, the registry\'s hash the same', function () {
        $model = fl_ff_loaded(fl_ff_export());
        $names = CraftTokenSets::labelsFromModel($model);
        $sources = RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls');
        $sets = TokenSets::fromBrand($model);
        $named = RegistryBuilder::build($sources, $sets, $names);
        $values = $named->display()['values'];

        expect(array_intersect_key($names, array_flip(['black-ink-1', 'text-default', 'heading-1', 'heading-1--md'])))->toBe(['black-ink-1' => 'black / Ink 1', 'text-default' => 'text / default', 'heading-1' => 'Typography / Headings / Heading 1', 'heading-1--md' => 'Typography / Headings / Heading 1 · md'])
            ->and($values['borderColor']['black-ink-1'])->toMatchArray(['label' => 'black / Ink 1', 'provenance' => 'design'])
            ->and($values['outlineColor']['text-default'])->toMatchArray(['label' => 'text / default', 'provenance' => 'design', 'swatch' => 'var(--fl-c-text-default)'])
            ->and($values['textSize']['heading-1--md'])->toMatchArray(['label' => 'Typography / Headings / Heading 1 · md', 'provenance' => 'design'])
            ->and($values['borderColor']['neutral-800']['provenance'])->toBe('token')
            ->and($values['borderColor']['transparent']['label'])->toBe('Transparent')
            ->and($named->hash())->toBe(RegistryBuilder::build($sources, $sets)->hash())
            // A Brand of no file names no colour: its stops are labelled by the registry.
            ->and(array_keys(CraftTokenSets::labelsFromModel(BrandModel::defaults())))->not->toContain('primary-500');
    });

    it('loads the families its text styles use from Google', function () {
        $model = fl_ff_loaded(fl_ff_export());

        expect(array_column($model['fonts'], 'family', 'slug'))->toBe(['principal' => 'Manrope', 'inter' => 'Inter'])
            ->and(BrandFonts::tags($model))->toContain('family=Inter:ital,wght@0,400;0,500;0,600;0,700;1,400;1,500;1,600;1,700')->toContain('family=Manrope:wght@');
    });
});

describe('a line height and a letter spacing that vary per mode (C4)', function () {
    // Pre:  none
    // Post: returns fl_ff_export() whose «Heading 1» binds its line height and letter spacing to variables of the
    //       type collection in px, as Figma gives them: 61.6 / 39.6 / 46.2 px and -1.12 / -0.36 / -0.44 px over its
    //       56 / 36 / 44 px sizes
    $bound = static function (): array {
        $export = fl_ff_export();
        $export['variables'][] = ['id' => 'V:lh1', 'name' => 'Line Height/Heading 1', 'type' => 'FLOAT', 'collection' => 'C:type', 'values' => ['d' => 61.6, 'm' => 39.6, 't' => 46.2]];
        $export['variables'][] = ['id' => 'V:ls1', 'name' => 'Letter Spacing/Heading 1', 'type' => 'FLOAT', 'collection' => 'C:type', 'values' => ['d' => -1.12, 'm' => -0.36, 't' => -0.44]];
        $export['textStyles'][0] = ['lineHeightVariable' => 'V:lh1', 'letterSpacingVariable' => 'V:ls1', 'lineHeight' => ['unit' => 'PIXELS', 'value' => 61.6], 'letterSpacing' => ['unit' => 'PIXELS', 'value' => -1.12]] + $export['textStyles'][0];

        return $export;
    };

    it('gives the style its ratio and em per breakpoint, each over the size of the same mode, and its variables no size', function () use ($bound) {
        $r = FigmaFoundations::fromExport($bound());
        $style = $r['figma']['textStyles'][0];

        expect($r['errors'])->toBe([])
            ->and(array_column($r['figma']['sizes'], 'slug'))->toBe(['heading-h1', 'body-normal'])
            ->and($style['lineHeights'])->toBe(['base' => 1.1, 'md' => 1.05, 'lg' => 1.1])
            ->and($style['letterSpacings'])->toBe(['base' => -0.01, 'md' => -0.01, 'lg' => -0.02])
            ->and([$style['lineHeight'], $style['letterSpacing']])->toBe([1.1, -0.02])
            ->and($r['figma']['textStyles'][1])->not->toHaveKey('lineHeights')
            ->and(FigmaFoundations::fromConfig(FigmaFoundations::toConfig($r['figma'])))->toBe($r['figma']);
    });

    it('writes them as constants and registry tokens, the line heights and letter spacings groups with them', function () use ($bound) {
        $model = fl_ff_loaded($bound());
        $vars = BrandCss::vars($model);
        $sets = TokenSets::fromBrand($model);
        $registry = RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls'), $sets)->toArray();
        $classes = static fn (string $group): array => array_column($registry['groups'][$group]['values'], 'class', 'value');

        expect(BrandModel::entry($model, 'textStyles', 'heading-1'))->toMatchArray(['lineHeights' => ['base' => 1.1, 'md' => 1.05, 'lg' => 1.1], 'letterSpacings' => ['base' => -0.01, 'md' => -0.01, 'lg' => -0.02]])
            ->and($vars)->toMatchArray(['--fl-leading-heading-1--base' => '1.1', '--fl-leading-heading-1--md' => '1.05', '--fl-tracking-heading-1--lg' => '-0.02em', '--fl-text-heading-1-leading' => '1.1'])
            ->and([$sets['leading'], $sets['tracking']])->toBe([['heading-1--base', 'heading-1--md', 'heading-1--lg'], ['heading-1--base', 'heading-1--md', 'heading-1--lg']])
            ->and($classes('lineHeight'))->toMatchArray(['heading-1--md' => 'leading-(--fl-leading-heading-1--md)'])
            ->and($classes('letterSpacing'))->toMatchArray(['heading-1--base' => 'tracking-(--fl-tracking-heading-1--base)'])
            ->and(BrandCss::vars(fl_ff_loaded(fl_ff_export())))->not->toHaveKey('--fl-leading-heading-1--base');
    });

    it('refuses a variable of another collection, a mode without its value, and a style that binds no size', function () use ($bound) {
        $other = $bound();
        $other['variables'][5]['collection'] = 'C:space';
        $missing = $bound();
        unset($missing['variables'][5]['values']['t']);
        $sizeless = $bound();
        $sizeless['textStyles'][0]['sizeVariable'] = null;

        expect(implode(' ', FigmaFoundations::fromExport($other)['errors']))->toContain('The line height of the text style “Typography/Headings/Heading 1” is bound to “Line Height/Heading 1”, which is not in the type collection')
            ->and(implode(' ', FigmaFoundations::fromExport($missing)['errors']))->toContain('The line height “Line Height/Heading 1” has no value in the mode “Tablet”.')
            ->and(implode(' ', FigmaFoundations::fromExport($sizeless)['errors']))->toContain('binds its line height to a variable but not its size');
    });
});

describe('the Brand', function () {
    afterEach(fn () => Brand::swap(null));
    $meta = ['fingerprint' => 'kit', 'loadedAt' => '2026-11-18T09:00:00Z'];

    it('loads the section through applyFoundations, keeps it on a Brand page save, and gives its tokens to the registry', function () use ($meta) {
        $h = BrandHarness::site();
        $f = FigmaFoundations::fromExport(fl_ff_export())['figma'];
        $saved = $h->brand->applyFoundations($f, [], $meta, false);
        $again = $h->brand->applyFoundations($f, [], $meta, false);
        $data = json_decode(ApiEnvelope::encode(ApiEnvelope::success($h->brand->data())), true)['data'];
        $page = ApiEnvelope::fromOutcome($h->brand->save(['brand' => ['source' => null] + $data['brand'], 'expectedVersion' => $data['version']]));

        expect([$saved['status'], $again['status'], $page['status']])->toBe(['saved', 'unchanged', 200])
            ->and($h->brand->current()['source']['foundations'])->toBe(array_diff_key($f, ['source' => true]))
            ->and(FoundationsMerge::baseline($h->brand->current()))->toBe($f)
            ->and(TokenSets::fromBrand($h->brand->current())['textStyles'])->toBe([...BrandNames::TEXT_STYLES, 'heading-1', 'body-intro', 'brand-intro']);
    });

    it('takes the content width the foundations declare as the Brand\'s, keeps the Brand\'s edit of it on a load, and takes Figma\'s back when asked', function () use ($meta) {
        $h = BrandHarness::site();
        $export = fl_ff_export();
        $export['variables'][] = ['id' => 'V:cw', 'name' => 'content-width', 'type' => 'FLOAT', 'collection' => 'C:space', 'values' => ['s0' => 1200]];
        $f = FigmaFoundations::fromExport($export)['figma'];
        $before = $h->brand->current()['layout'];
        $saved = $h->brand->applyFoundations($f, [], $meta, false);
        $layout = $h->brand->current()['layout'];
        $data = json_decode(ApiEnvelope::encode(ApiEnvelope::success($h->brand->data())), true)['data'];
        $data['brand']['layout']['sectionMax'] = '1400px';
        $page = ApiEnvelope::fromOutcome($h->brand->save(['brand' => $data['brand'], 'expectedVersion' => $data['version']]));
        $reload = $h->brand->applyFoundations($f, [], $meta, false);
        $edited = $h->brand->current()['layout']['sectionMax'];
        $restored = $h->brand->applyFoundations($f, ['layout:sectionMax' => FoundationsMerge::TAKE], $meta, false);

        expect([$saved['status'], $page['status'], $reload['status'], $restored['status']])->toBe(['saved', 200, 'unchanged', 'saved'])
            ->and($layout)->toBe(array_replace($before, ['sectionMax' => '1200px']))
            ->and(array_column($reload['rows'], 'status', 'key')['layout:sectionMax'])->toBe(FoundationsMerge::CHANGED_BRAND)
            ->and($edited)->toBe('1400px')
            ->and($h->brand->current()['layout']['sectionMax'])->toBe('1200px');
    });

    it('gives a Brand file\'s model the tokens the stored Brand would give, without storing it (figma/plan --brand)', function () use ($meta) {
        $h = BrandHarness::site();
        $h->brand->applyFoundations(FigmaFoundations::fromExport(fl_ff_export())['figma'], [], $meta, false);
        $model = $h->brand->current();

        Brand::swap($h->brand);
        expect(TokenSets::fromBrand($model))->toBe(CraftTokenSets::current())
            ->and(TokenSets::fromBrand(BrandModel::defaults())['textStyles'])->toBe(BrandNames::TEXT_STYLES)
            ->and($h->brand->current())->toBe($model);
    });
});

describe('text marks (docs/figma/TEXT-MARKS.md)', function () {
    // Pre:  $paints are the paint styles' paints, by name; $text adds a text style named Marks/Accent when true
    // Post: returns fl_ff_export() with those paint styles and, maybe, that text style
    $export = static function (array $paints, bool $text = true): array {
        $export = fl_ff_export(['paintStyles' => array_map(static fn (string $name, array $paint): array => ['name' => $name, 'paints' => $paint], array_keys($paints), $paints)]);
        if ($text) {
            $export['textStyles'][] = ['name' => 'Marks/Accent', 'family' => 'Inter', 'style' => 'Bold Italic', 'size' => 56, 'sizeVariable' => 'V:h1', 'lineHeight' => ['unit' => 'PERCENT', 'value' => 120], 'letterSpacing' => ['unit' => 'PERCENT', 'value' => 10], 'textCase' => 'UPPER', 'textDecoration' => 'UNDERLINE'];
        }

        return $export;
    };
    $glow = [['type' => 'GRADIENT_LINEAR', 'opacity' => 1, 'handles' => [[0, 0.5], [1, 0.5], [0, 1]], 'stops' => [['position' => 1, 'opacity' => 0.5, 'variable' => 'V:text'], ['position' => 0, 'opacity' => 1, 'variable' => 'V:ink']]]];

    it('reads a Marks/ paint style as a mark\'s colour or linear gradient and a Marks/ text style as its font, one mark per name, out of the text styles', function () use ($export, $glow) {
        $result = FigmaFoundations::fromExport($export(['Marks/Accent' => [['type' => 'SOLID', 'variable' => 'V:ink']], 'Marks / Glow' => $glow, 'Brand/Fill' => [['type' => 'SOLID', 'variable' => 'V:ink']]]));

        expect($result['errors'])->toBe([])
            ->and(array_column($result['figma']['textStyles'], 'slug'))->toBe(['heading-1', 'body-intro', 'brand-intro'])
            ->and($result['figma']['marks'])->toBe([
                ['slug' => 'accent', 'name' => 'Accent', 'fill' => ['color' => 'black-ink-1'], 'text' => ['family' => 'Inter', 'weight' => 700, 'italic' => true, 'letterSpacing' => 0.1, 'size' => 'heading-h1', 'case' => 'uppercase', 'decoration' => 'underline']],
                ['slug' => 'glow', 'name' => 'Glow', 'fill' => ['gradient' => ['angle' => 90, 'stops' => [['color' => 'black-ink-1', 'opacity' => 1, 'position' => 0], ['color' => 'text-default', 'opacity' => 0.5, 'position' => 100]]]]],
            ]);
    });

    it('keeps a file without marks as it was, with no marks key', function () {
        expect(FigmaFoundations::fromExport(fl_ff_export())['figma'])->not->toHaveKey('marks');
    });

    it('refuses a mark it cannot paint: a colour bound to no variable, a radial gradient, two fills, and two names one CSS name', function () use ($export) {
        $errors = FigmaFoundations::fromExport($export([
            'Marks/Loose' => [['type' => 'SOLID', 'variable' => null]],
            'Marks/Round' => [['type' => 'GRADIENT_RADIAL', 'handles' => [[0.5, 0.5], [1, 0.5], [0.5, 1]], 'stops' => [['position' => 0, 'opacity' => 1, 'variable' => 'V:ink'], ['position' => 1, 'opacity' => 1, 'variable' => 'V:ink']]]],
            'Marks/Double' => [['type' => 'SOLID', 'variable' => 'V:ink'], ['type' => 'SOLID', 'variable' => 'V:text']],
            'Marks/Big Deal' => [['type' => 'SOLID', 'variable' => 'V:ink']],
            'Marks/big-deal' => [['type' => 'SOLID', 'variable' => 'V:ink']],
        ], false))['errors'];

        expect($errors)->toHaveCount(4)
            ->and($errors[0])->toContain('“Loose” paints something other than one colour or one linear gradient')
            ->and($errors[1])->toContain('“Round” paints something other')
            ->and($errors[2])->toContain('“Double” paints 2 fills')
            ->and($errors[3])->toBe('Two text marks share the name “big-deal” once written as a CSS name: rename one in Figma.');
    });

    it('stores its marks as a map keyed by slug and reads back the same section', function () use ($export, $glow) {
        $f = FigmaFoundations::fromExport($export(['Marks/Glow' => $glow]))['figma'];
        $config = FigmaFoundations::toConfig($f);

        expect(array_keys($config['marks']))->toBe(['glow', 'accent'])
            ->and(FigmaFoundations::fromConfig($config))->toBe($f)
            ->and(FigmaFoundations::check($f))->toBe([]);
    });

    it('refuses in a Brand file a mark colour the section lacks and a family that could leave its place in the CSS', function () use ($export, $glow) {
        $f = FigmaFoundations::fromExport($export(['Marks/Glow' => $glow]))['figma'];
        $f['marks'][0]['fill']['gradient']['stops'][0]['color'] = 'gone';
        $f['marks'][1]['text']['family'] = 'Inter; } body { color: red';

        expect(FigmaFoundations::check($f))->toBe([
            'The text mark "glow" takes the colour "gone", which the section does not have.',
            'The text mark "accent" has the family "Inter; } body { color: red": letters, digits, spaces, dots, underscores and hyphens only.',
        ]);
    });

    it('writes one class per loaded mark after the text styles: a gradient clipped to the glyphs, a colour, and its font and its size a text style\'s', function () use ($export, $glow) {
        $model = fl_ff_loaded($export(['Marks/Glow' => $glow, 'Marks/Accent' => [['type' => 'SOLID', 'variable' => 'V:text', 'opacity' => 0.4]]]));
        $css = BrandCss::build($model);

        expect(array_column($model['marks'], 'slug'))->toBe(['glow', 'accent'])
            ->and(strpos($css, '.fl-mark-glow {'))->toBeGreaterThan(strpos($css, '@utility fl-text-brand-intro {'))
            ->and($css)->toContain(".fl-mark-glow {\n  background-image: linear-gradient(90deg, var(--fl-c-black-ink-1) 0%, color-mix(in srgb, var(--fl-c-text-default) 50%, transparent) 100%);\n  -webkit-background-clip: text;\n  background-clip: text;\n  -webkit-text-fill-color: transparent;\n  color: transparent;\n}")
            ->and($css)->toContain(".fl-mark-accent {\n  color: color-mix(in srgb, var(--fl-c-text-default) 40%, transparent);\n  font-family: var(--fl-font-inter);\n  font-weight: 700;\n  font-style: italic;\n  letter-spacing: 0.1em;\n  text-transform: uppercase;\n  text-decoration-line: underline;\n  font-size: var(--fl-text-heading-1);\n}")
            ->and(BrandCss::build(fl_ff_loaded(fl_ff_export())))->not->toContain('fl-mark');
    });

    it('reads a Marks/Link text style with Underline and no size variable as a mark that underlines a link at the text\'s own size (F14)', function () use ($export) {
        $file = $export([], false);
        $file['textStyles'][] = ['name' => 'Marks/Link', 'family' => 'Inter', 'style' => 'Regular', 'size' => 16, 'lineHeight' => ['unit' => 'PERCENT', 'value' => 150], 'textDecoration' => 'UNDERLINE'];
        $result = FigmaFoundations::fromExport($file);
        preg_match('/\.fl-mark-link \{[^}]*\}/', BrandCss::build(fl_ff_loaded($file)), $rule);

        expect($result['errors'])->toBe([])
            ->and($result['figma']['marks'])->toBe([['slug' => 'link', 'name' => 'Link', 'text' => ['family' => 'Inter', 'weight' => 400, 'italic' => false, 'letterSpacing' => 0, 'size' => null, 'decoration' => 'underline']]])
            ->and($rule[0])->toContain('text-decoration-line: underline;')
            ->and($rule[0])->not->toContain('font-size');
    });

    it('gives each mark a specimen for a page without the Brand\'s variables: its colours as hex and its size at base', function () use ($export) {
        $model = fl_ff_loaded($export(['Marks/Accent' => [['type' => 'SOLID', 'variable' => 'V:ink']]]));

        expect(BrandMarks::specimens($model))->toBe(['accent' => ['name' => 'Accent', 'css' => "color: #051b1d; font-family: 'Inter', 'Inter Fallback', sans-serif; font-weight: 700; font-style: italic; letter-spacing: 0.1em; text-transform: uppercase; text-decoration-line: underline; font-size: 36px;"]])
            ->and(BrandMarks::specimens(fl_ff_loaded(fl_ff_export())))->toBe([]);
    });
});

describe('the ground (DESIGN-CONTRACT C22)', function () {
    // Pre:  $modes and $variables replace the Ground collection's
    // Post: returns fl_ff_export() with a collection named Ground: its modes the Background tones, its colour variables
    //       the inks, ink-accent aliased to the colour collection on the page and #a5b4fc on dark
    $export = static function (?array $modes = null, ?array $variables = null): array {
        $base = fl_ff_export();
        $base['collections'][] = ['id' => 'C:ground', 'name' => ' Ground ', 'defaultModeId' => 'g:page', 'modes' => $modes ?? [['id' => 'g:page', 'name' => 'Page'], ['id' => 'g:dark', 'name' => 'Dark'], ['id' => 'g:brand', 'name' => 'Brand']]];
        array_push($base['variables'], ...($variables ?? [
            ['id' => 'V:accent', 'name' => 'ink-accent', 'type' => 'COLOR', 'collection' => 'C:ground', 'values' => ['g:page' => ['alias' => 'V:ink'], 'g:dark' => '#A5B4FC', 'g:brand' => '#FFFFFF']],
            ['id' => 'V:inkbody', 'name' => 'Ink body', 'type' => 'COLOR', 'collection' => 'C:ground', 'values' => ['g:page' => '#334155', 'g:dark' => '#F1F5F9', 'g:brand' => '#EEF2FF']],
        ]));

        return $base;
    };

    it('reads its modes as tones and its colour variables as inks, which are no colours of the Brand', function () use ($export) {
        $r = FigmaFoundations::fromExport($export());

        expect($r['errors'])->toBe([])
            ->and($r['figma']['ground'])->toBe(['collection' => 'C:ground', 'modes' => ['g:page' => 'page', 'g:dark' => 'dark', 'g:brand' => 'brand'], 'inks' => [
                ['slug' => 'ink-accent', 'name' => 'ink-accent', 'id' => 'V:accent', 'hex' => '#051b1d'],
                ['slug' => 'ink-body', 'name' => 'Ink body', 'id' => 'V:inkbody', 'hex' => '#334155'],
            ]])
            ->and(array_column($r['figma']['colors'], 'slug'))->toBe(['black-ink-1', 'text-default']);
    });

    it('reads the collection figma-prepare\'s groundCollection() builds from brand/grounds, as tests/Figma/groundCollection.test.mjs froze its export', function () {
        $built = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/figma/foundations-ground.json'), true);
        $base = fl_ff_export();
        array_push($base['collections'], ...$built['collections']);
        array_push($base['variables'], ...$built['variables']);
        $r = FigmaFoundations::fromExport($base);

        expect($r['errors'])->toBe([])
            ->and(array_values($r['figma']['ground']['modes']))->toBe(BrandGrounds::TONES)
            ->and(array_column($r['figma']['ground']['inks'], 'slug'))->toBe(BrandGrounds::INKS)
            ->and($r['figma']['ground']['inks'][0]['hex'])->toBe($built['variables'][0]['values'][$built['collections'][0]['defaultModeId']]);
    });

    it('writes no ground for a file without the collection, so its section and Project Config stay as they were', function () {
        $f = FigmaFoundations::fromExport(fl_ff_export())['figma'];

        expect($f)->not->toHaveKey('ground')->and(FigmaFoundations::toConfig($f))->not->toHaveKey('ground');
    });

    it('stores the ground and reads it back the same', function () use ($export) {
        $f = FigmaFoundations::fromExport($export())['figma'];
        $config = FigmaFoundations::toConfig($f);

        expect($config['ground'])->toBe(['collection' => 'C:ground', 'modes' => ['g:page' => 'page', 'g:dark' => 'dark', 'g:brand' => 'brand'], 'inks' => [
            'ink-accent' => ['name' => 'ink-accent', 'id' => 'V:accent', 'hex' => '#051b1d', 'sortOrder' => 0],
            'ink-body' => ['name' => 'Ink body', 'id' => 'V:inkbody', 'hex' => '#334155', 'sortOrder' => 1],
        ]])
            ->and(FigmaFoundations::fromConfig($config))->toBe($f)
            ->and(FigmaFoundations::check($f))->toBe([]);
    });

    it('refuses a mode that names no tone, a variable that names no ink or is no colour, and a second Ground collection', function () use ($export) {
        $modes = [['id' => 'g:page', 'name' => 'Page'], ['id' => 'g:night', 'name' => 'Night']];
        $variables = [
            ['id' => 'V:accent', 'name' => 'accent', 'type' => 'COLOR', 'collection' => 'C:ground', 'values' => ['g:page' => '#0E12F1']],
            ['id' => 'V:gap', 'name' => 'ink', 'type' => 'FLOAT', 'collection' => 'C:ground', 'values' => ['g:page' => 4]],
        ];
        $twice = $export();
        $twice['collections'][] = ['id' => 'C:ground2', 'name' => 'ground', 'defaultModeId' => 'x', 'modes' => [['id' => 'x', 'name' => 'Page']]];

        expect(FigmaFoundations::fromExport($export($modes, $variables)))->toBe(['figma' => null, 'errors' => [
            'The Ground collection\'s mode “Night” names no Background tone (Page, Tinted, Dark or Brand).',
            'The Ground collection\'s variable “accent” is no ink: name each of its colour variables after one (ink-strong, ink, ink-body, ink-soft, ink-muted, ink-accent, ink-accent-strong, ink-surface, ink-surface-accent).',
            'The Ground collection\'s variable “ink” is no ink: name each of its colour variables after one (ink-strong, ink, ink-body, ink-soft, ink-muted, ink-accent, ink-accent-strong, ink-surface, ink-surface-accent).',
        ]])
            ->and(FigmaFoundations::fromExport($twice)['errors'])->toBe(['Two variable collections are named “Ground”: keep one, whose modes are the Background tones.']);
    });

    it('checks a stored ground as a Brand file holds it', function () use ($export) {
        $f = FigmaFoundations::fromExport($export())['figma'];
        $f['ground']['modes']['g:dark'] = 'night';
        $f['ground']['inks'][0]['slug'] = 'accent';

        expect(FigmaFoundations::check($f))->toBe([
            'The Ground mode "night" names no Background tone (page, tinted, dark, brand).',
            'The Ground variable "accent" names no ink (ink-strong, ink, ink-body, ink-soft, ink-muted, ink-accent, ink-accent-strong, ink-surface, ink-surface-accent).',
        ]);
    });
});
