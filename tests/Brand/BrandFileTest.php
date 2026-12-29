<?php

use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandFile;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\brand\FigmaFoundations;
use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandEdits;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

// A Brand saved to a file and loaded back (docs/specs/P4-BRAND.md §9): the whole Brand as Project Config stores it, the
// Figma file it was loaded from included (its source), so a test of another design system can set that system's Brand aside and bring the
// first one back exactly, its colours' slugs (which presets' tokens name) and its marks' uids kept. A file of schema
// fields-library-brand@1 holds a Brand of schema 1, read through BrandUpgrade.

require_once __DIR__ . '/Support/brand-files.php';

afterEach(function () {
    Brand::swap(null);
});

describe('a Brand file', function () {
    it('is the stored Brand as Project Config holds it, with its schema, when and which site', function () {
        $h = fl_bf_ilumnia();
        $file = $h->brand->file('Craft Base', '2026-10-23T10:00:00Z');

        expect(array_keys($file))->toBe(['schema', 'savedAt', 'site', 'brand'])
            ->and([$file['schema'], $file['savedAt'], $file['site']])->toBe([BrandFile::SCHEMA, '2026-10-23T10:00:00Z', 'Craft Base'])
            ->and($file['brand'])->toBe(BrandModel::toConfig($h->brand->current()))
            ->and($file['brand'])->not->toHaveKey('figma')
            ->and($file['brand']['source'])->toMatchArray(['fileKey' => 'ILU', 'fileName' => 'Ilumnia', 'fingerprint' => 'ilu-fingerprint', 'loadedAt' => '2026-10-23T08:00:00Z'])
            ->and(array_keys($file['brand']['source']['foundations']['colors']))->toBe(['brand-ink'])
            ->and(json_decode(json_encode($file, JSON_THROW_ON_ERROR), true))->toBe($file);
    });

    it('is refused when it is not an object, of another schema or without a brand', function () {
        expect(BrandFile::read('x')['errors'][0]['path'])->toBe('file')
            ->and(BrandFile::read([1, 2])['errors'][0]['path'])->toBe('file')
            ->and(BrandFile::read(['schema' => 'figma-foundations@1'])['errors'][0])->toMatchArray(['path' => 'file.schema', 'message' => 'This is not a Brand file: its schema is "figma-foundations@1", not fields-library-brand@2.'])
            ->and(BrandFile::read(['schema' => 'fields-library-brand@3', 'brand' => []])['errors'][0]['path'])->toBe('file.schema')
            ->and(BrandFile::read(['schema' => BrandFile::SCHEMA])['errors'][0]['path'])->toBe('file.brand')
            ->and(BrandFile::read(['schema' => BrandFile::SCHEMA, 'brand' => [1]])['errors'][0]['path'])->toBe('file.brand')
            ->and(BrandFile::read(['schema' => BrandFile::SCHEMA, 'brand' => []])['errors'][0]['path'])->toBe('file.brand.schema')
            ->and(BrandFile::read(['schema' => BrandFile::SCHEMA, 'brand' => ['schema' => '2']])['errors'][0]['path'])->toBe('file.brand.schema')
            ->and(BrandFile::read(['schema' => BrandFile::SCHEMA, 'brand' => ['schema' => 2]])['errors'])->toBe([]);
    });

    it('of schema fields-library-brand@1 is always upgraded, whatever its brand map says', function () {
        $model = BrandFile::read(['schema' => 'fields-library-brand@1', 'brand' => ['schema' => 2]])['model'];

        expect(array_diff_key($model, ['radius' => true]))->toBe(array_diff_key(BrandHarness::schema1Defaults(), ['radius' => true]))
            ->and(BrandModel::values($model, 'radius'))->toBe(['sm' => '0px', 'md' => '0px', 'lg' => '0px', 'full' => '9999px']);
    });

    it('saved before plugin 2.16.0, with the Figma section it held then, is read as a first load of that section', function () {
        $section = FigmaFoundations::fromExport(fl_bf_export('ILU', 'Ilumnia'))['figma'];
        $config = BrandModel::toConfig(BrandHarness::siteModel()) + ['figma' => FigmaFoundations::toConfig($section)];
        $read = BrandFile::read(['schema' => BrandFile::SCHEMA, 'savedAt' => '2026-11-17T10:00:00Z', 'site' => 'Craft Base', 'brand' => $config]);

        expect($read['errors'])->toBe([])
            ->and($read['model'])->toBe(FoundationsMerge::firstLoad(BrandHarness::siteModel(), $section))
            ->and($read['model'])->not->toHaveKey('figma')
            ->and($read['model']['source']['fileKey'])->toBe('ILU')
            ->and(BrandEdits::hex($read['model'], 'brand-ink'))->toBe('#051b1d');
    });

    it('of schema fields-library-brand@1 is read as the Brand of schema 1 it holds', function () {
        $read = BrandFile::read(['schema' => 'fields-library-brand@1', 'savedAt' => '2026-10-23T10:00:00Z', 'site' => 'Craft Base', 'brand' => BrandHarness::schema1('site')['config']]);

        expect(BrandFile::SCHEMA)->toBe('fields-library-brand@2')
            ->and(BrandFile::READS)->toBe(['fields-library-brand@1', 'fields-library-brand@2'])
            ->and($read['errors'])->toBe([])
            ->and($read['model'])->toBe(BrandHarness::siteModel());
    });
});

describe('what a file changes', function () {
    it('names each colour group it adds, removes or changes, and each part that differs, in the Brand page\'s order', function () {
        $current = BrandEdits::group(BrandHarness::siteModel(), 'sand', 'Sand', '#d8c3a5');
        $next = BrandEdits::group(BrandEdits::withoutGroup($current, 'sand'), 'sky', 'Sky', '#87ceeb');
        $next = BrandEdits::set($next, 'colorGroups', 'secondary', ['enabled' => false]);
        $next = BrandEdits::set($next, 'colors', 'neutral-300', ['hex' => '#cccccc']);
        $next['colors'][] = ['slug' => 'accent', 'group' => null, 'hex' => '#123456'];
        $next['gradient']['enabled'] = true;
        $next['grounds']['dark']['ink'] = 'neutral-100';
        $next = BrandEdits::font($next, ['slug' => 'serif', 'family' => 'Lora']);
        $next = BrandEdits::styleFont($next, ['h1'], 'serif');
        $next = BrandEdits::set($next, 'textStyles', 'caption', ['letterSpacings' => ['base' => 0.02]]);
        $next = BrandEdits::set($next, 'spacing', 'md', ['value' => '12px']);
        $next['layout']['sectionMax'] = '1200px';
        $next = BrandEdits::set($next, 'radius', 'sm', ['value' => '4px']);

        expect(BrandFile::changes($current, $next))->toBe([
            'Colours added: Sky (sky)',
            'Colours removed: Sand (sand)',
            'Colours changed: Secondary (secondary, off), Neutral (neutral)',
            'Named colours',
            'Gradient',
            'Background tones',
            'Fonts: Lora',
            'Text styles: Heading 1, Caption',
            'Spacing',
            'Layout',
            'Radius',
        ])
            ->and(BrandFile::changes($current, $current))->toBe([])
            ->and(BrandFile::changes($next, BrandEdits::withoutGroup($next, 'sky')))->toBe(['Colours removed: Sky (sky)']);
    });

    it('names a font or a text style the file leaves out by the one the Brand has', function () {
        $current = BrandEdits::font(BrandHarness::siteModel(), ['slug' => 'serif', 'family' => 'Lora']);
        $current['textStyles'][] = ['slug' => 'lead', 'name' => 'Lead', 'font' => 'serif', 'weight' => 400, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 20], 'lineHeights' => ['base' => 1.4], 'letterSpacings' => ['base' => 0]];

        expect(BrandFile::changes($current, BrandHarness::siteModel()))->toBe(['Fonts: Lora', 'Text styles: Lead']);
    });

    it('names the motions a file adds, removes or changes, so a motions-only file loads them and says so', function () {
        $current = BrandHarness::siteModel();
        $next = $current;
        $next['motions'][0]['duration'] = 50;
        $next['motions'][0]['iterations'] = 'infinite';
        $next['motions'][] = ['slug' => 'glow', 'name' => 'Glow', 'keyframes' => \celo4ever\fieldslibrary\brand\BrandMotions::parse('from { opacity: .6 } to { opacity: 1 }'), 'duration' => 900, 'easing' => 'ease-in-out', 'iterations' => 'infinite'];

        expect(BrandFile::changes($current, $next))->toBe([
            'Motions added: Glow (glow)',
            'Motions changed: ' . $current['motions'][0]['name'] . ' (' . $current['motions'][0]['slug'] . ')',
        ]);
    });
});

describe('the presets a token is used by', function () {
    it('are those whose nodes\' style values hold it, a breakpoint or state map\'s included, never a node id or a key', function () {
        $settings = ['nodes' => [
            'button' => ['style' => ['textStyle' => 'body-md', 'textSize' => ['base' => 'h3--base', 'md:hover' => 'h3--md'], 'bgColor' => ''], 'extra' => 'navy-bg'],
            'heading' => ['style' => [], 'tag' => 'h2'],
        ]];

        expect(Brand::styleValues($settings))->toBe(['body-md' => true, 'h3--base' => true, 'h3--md' => true])
            ->and(Brand::styleValues([]))->toBe([])
            ->and(Brand::styleValues($settings, ['textSize']))->toBe(['h3--base' => true, 'h3--md' => true]);
    });

    it('count a token in its own set only: a size and a line height share <style>--<bp>, a spacing and a radius share lg', function () {
        $settings = ['nodes' => [
            'title' => ['style' => ['textSize' => ['lg' => 'h1--lg'], 'paddingX' => 'lg']],
            'card' => ['style' => [], 'extra' => ['[line-height:var(--fl-leading-h2--md)]', 'shadow-[0_0_4px_var(--fl-c-navy-bg)]']],
        ]];

        expect(Brand::usesTokens($settings, ['h1--lg'], ['text']))->toBeTrue()
            ->and(Brand::usesTokens($settings, ['h1--lg'], ['leading']))->toBeFalse()
            ->and(Brand::usesTokens($settings, ['lg'], ['spacing']))->toBeTrue()
            ->and(Brand::usesTokens($settings, ['lg'], ['radius']))->toBeFalse()
            ->and(Brand::usesTokens($settings, ['h2--md'], ['leading']))->toBeTrue()
            ->and(Brand::usesTokens($settings, ['h2--md'], ['text']))->toBeFalse()
            ->and(Brand::usesTokens($settings, ['navy-bg']))->toBeTrue()
            ->and(Brand::usesTokens($settings, ['navy-bg'], ['spacing']))->toBeFalse();
    });
});

describe('loading a Brand', function () {
    it('previews what it changes on a dry run, writing nothing', function () {
        $h = fl_bf_ilumnia();
        $before = $h->brand->current();
        $result = ApiEnvelope::fromOutcome($h->brand->loadFile(['file' => fl_bf_area($h), 'dryRun' => true]));
        $data = json_decode(ApiEnvelope::encode($result['body']), true)['data'];

        expect($result['status'])->toBe(200)
            ->and($data['dryRun'])->toBeTrue()
            ->and($data['changes'])->toBe([
                'Colours removed: Desert (sand)',
                'Colours changed: Primary (primary)',
                'Named colours',
                'Text styles: area / Headings / Heading 1',
                'Figma file: “Ilumnia” (ILU) → “Area” (AREA)',
            ])
            ->and($data['brand'])->toBe(json_decode(json_encode($before), true))
            ->and($h->writes)->toBe([])
            ->and($h->brand->current())->toBe($before);
    });

    it('writes the file\'s Brand, the Figma file it was loaded from included, and exports its CSS', function () {
        $h = fl_bf_ilumnia();
        $result = ApiEnvelope::fromOutcome($h->brand->loadFile(['file' => fl_bf_area($h), 'expectedVersion' => Brand::version($h->brand->current())]));
        $current = $h->brand->current();

        expect($result['status'])->toBe(200)
            ->and($h->writes)->toHaveCount(1)
            ->and(BrandEdits::hex($current, 'primary-500'))->toBe('#3d4a1c')
            ->and(array_column($current['colorGroups'], 'slug'))->toBe(BrandNames::COLOR_GROUPS)
            ->and($current['source']['fileKey'])->toBe('AREA')
            ->and(array_column(array_filter($current['colors'], static fn (array $c): bool => $c['group'] === null), 'slug'))->toBe(['area-ink'])
            ->and((string) file_get_contents($h->cssPath))->toBe($h->brand->css($current));
    });

    it('brings a saved Brand back exactly: its colour groups\' slugs and names, the Figma file it was loaded from', function () {
        $h = fl_bf_ilumnia();
        $saved = $h->brand->current();
        $file = $h->brand->file('Craft Base', '2026-10-23T10:00:00Z');
        $h->brand->loadFile(['file' => fl_bf_area($h), 'expectedVersion' => Brand::version($h->brand->current())]);
        $back = ApiEnvelope::fromOutcome($h->brand->loadFile(['file' => $file, 'expectedVersion' => Brand::version($h->brand->current())]));

        expect($back['status'])->toBe(200)
            ->and($h->brand->current())->toBe($saved)
            ->and(BrandModel::toConfig($h->brand->current()))->toBe($file['brand'])
            ->and(BrandModel::entry($h->brand->current(), 'colorGroups', 'sand'))->toBe(['slug' => 'sand', 'name' => 'Desert', 'role' => '', 'enabled' => true])
            ->and(BrandEdits::hex($h->brand->current(), 'sand-500'))->toBe('#d8c3a5');
    });

    it('of the default Brand makes the stored Brand the one a new site starts with (brand/save --defaults)', function () {
        $h = fl_bf_ilumnia();
        $file = BrandFile::of(BrandModel::defaults(), '2026-10-29T10:00:00Z', 'Craft Base');
        $result = ApiEnvelope::fromOutcome($h->brand->loadFile(['file' => json_decode(json_encode($file, JSON_THROW_ON_ERROR), true), 'expectedVersion' => Brand::version($h->brand->current())]));

        // The stored Brand keeps its own uid, as every load does.
        $withoutUid = static fn (array $model): array => array_diff_key($model, ['uid' => true]);
        expect($result['status'])->toBe(200)
            ->and($withoutUid($h->brand->current()))->toBe($withoutUid(BrandModel::defaults()))
            ->and((string) file_get_contents($h->cssPath))->toBe($h->brand->css(BrandModel::defaults()));
    });

    it('changes nothing for a file of the stored Brand', function () {
        $h = fl_bf_ilumnia();
        $result = ApiEnvelope::fromOutcome($h->brand->loadFile(['file' => $h->brand->file('Craft Base', '2026-10-23T10:00:00Z'), 'expectedVersion' => Brand::version($h->brand->current())]));

        expect(json_decode(ApiEnvelope::encode($result['body']), true)['data']['changes'])->toBe([])
            ->and($h->writes)->toBe([]);
    });

    it('warns of the presets that use tokens the loaded Brand does not have, and of removed colours in use', function () {
        $h = fl_bf_ilumnia();
        $h->tokenUsers = ['brand-ink' => ['ilumnia-hero/default'], 'sand-500' => ['hero/split']];
        $kept = fl_bf_area($h);
        $kept['brand']['colors']['brand-ink'] = BrandModel::toConfig($h->brand->current())['colors']['brand-ink'];
        $warn = static fn (array $file): array => array_column(json_decode(ApiEnvelope::encode(ApiEnvelope::fromOutcome($h->brand->loadFile(['file' => $file, 'dryRun' => true]))['body']), true)['warnings'], null, 'code');
        $warnings = $warn(fl_bf_area($h));

        expect(array_keys($warnings))->toEqualCanonicalizing([Brand::W_COLOR_IN_USE, Brand::W_TOKENS_IN_USE])
            ->and(Brand::W_TOKENS_IN_USE)->toBe('tokens_in_use')
            ->and($warnings[Brand::W_TOKENS_IN_USE]['message'])->toBe('1 preset(s) use tokens this Brand does not have (brand-ink; ilumnia-hero/default): they stop validating until a Brand with them is loaded.')
            ->and($warnings[Brand::W_COLOR_IN_USE]['message'])->toContain('hero/split')
            // The removed group's stops are named by its own warning, not again among the tokens.
            ->and($warnings[Brand::W_TOKENS_IN_USE]['message'])->not->toContain('sand-')
            ->and(array_keys($warn($kept)))->not->toContain(Brand::W_TOKENS_IN_USE);
    });

    it('refuses while read-only, a stale version, a file that is no Brand file and a Brand that does not validate, writing nothing', function () {
        $h = fl_bf_ilumnia();
        $bad = fl_bf_area($h);
        $bad['brand']['colors']['primary-500']['hex'] = 'green';
        $version = Brand::version($h->brand->current());
        $answers = [
            'invalid' => ApiEnvelope::fromOutcome($h->brand->loadFile(['file' => $bad, 'expectedVersion' => $version])),
            'schema' => ApiEnvelope::fromOutcome($h->brand->loadFile(['file' => ['schema' => 'x'], 'expectedVersion' => $version])),
            'stale' => ApiEnvelope::fromOutcome($h->brand->loadFile(['file' => fl_bf_area($h), 'expectedVersion' => 'old'])),
            'missingVersion' => ApiEnvelope::fromOutcome($h->brand->loadFile(['file' => fl_bf_area($h)])),
            'body' => ApiEnvelope::fromOutcome($h->brand->loadFile('x')),
        ];
        $h->canEdit = false;
        $answers['readOnly'] = ApiEnvelope::fromOutcome($h->brand->loadFile(['file' => fl_bf_area($h), 'expectedVersion' => $version]));
        $codes = array_map(static fn (array $a): array => [$a['status'], json_decode(ApiEnvelope::encode($a['body']), true)['errors'][0]['code']], $answers);

        expect($codes['invalid'][0])->toBe(400)
            ->and(json_decode(ApiEnvelope::encode($answers['invalid']['body']), true)['errors'][0]['path'])->toBe('brand.colors.5.hex')
            ->and($codes['schema'])->toBe([400, 'invalid_value'])
            ->and($codes['stale'])->toBe([409, 'version_conflict'])
            ->and($codes['missingVersion'])->toBe([400, 'invalid_type'])
            ->and($codes['body'][1])->toBe('invalid_type')
            ->and($codes['readOnly'])->toBe([403, 'read_only'])
            ->and($h->writes)->toBe([]);
    });

    it('refuses a colour or group slug or a Figma file\'s foundations that could leave their place in the brand CSS, writing nothing, on a dry run too', function () {
        $h = fl_bf_ilumnia();
        $css = is_file($h->cssPath) ? file_get_contents($h->cssPath) : null;
        $area = fl_bf_area($h);
        [$color, $style, $size] = [array_key_first($area['brand']['source']['foundations']['colors']), array_key_first($area['brand']['source']['foundations']['textStyles']), array_key_first($area['brand']['source']['foundations']['sizes'])];
        $edit = static function (Closure $change) use ($area): array {
            $change($area['brand']);

            return $area;
        };
        $files = [
            'Brand colour slug' => $edit(static function (array &$brand): void {
                $brand['colors']['ink-x: red; } </style><script>window.V08_A=1</script><style> :root { --fl-y'] = ['hex' => '#112233', 'sortOrder' => 99];
            }),
            'Brand group slug' => $edit(static function (array &$brand): void {
                $slug = 'ink} </style><script>window.V08_D=1</script>';
                $brand['colorGroups'][$slug] = ['enabled' => true, 'name' => 'Ink', 'sortOrder' => 99];
                foreach (BrandNames::STOPS as $i => $stop) {
                    $brand['colors']["{$slug}-{$stop}"] = ['group' => $slug, 'hex' => '#112233', 'sortOrder' => 100 + $i];
                }
            }),
            'colour hex' => $edit(static function (array &$brand) use ($color): void {
                $brand['source']['foundations']['colors'][$color]['hex'] = '#000000; } </style><script>window.V08_B=1</script><style> :root { --fl-z: 0';
            }),
            'colour url' => $edit(static function (array &$brand) use ($color): void {
                $brand['source']['foundations']['colors'][$color]['hex'] = 'url(../../.env)';
            }),
            'colour slug' => $edit(static function (array &$brand) use ($color): void {
                $brand['source']['foundations']['colors']['x} </style>'] = $brand['source']['foundations']['colors'][$color];
            }),
            'family markup' => $edit(static function (array &$brand) use ($style): void {
                $brand['source']['foundations']['textStyles'][$style]['family'] = 'Inter</style><script>window.V08_C=1</script><style>';
            }),
            'family quote' => $edit(static function (array &$brand) use ($style): void {
                $brand['source']['foundations']['textStyles'][$style]['family'] = "a\\'} .fl-probe{color:red} .fl-tail{--fl-x:\\'";
            }),
            'size breakpoint' => $edit(static function (array &$brand) use ($size): void {
                $brand['source']['foundations']['sizes'][$size]['values']['x</style>'] = 12;
            }),
        ];
        $paths = [];
        $version = Brand::version($h->brand->current());
        foreach ($files as $case => $file) {
            foreach ([false, true] as $dryRun) {
                $answer = ApiEnvelope::fromOutcome($h->brand->loadFile(['file' => $file, 'dryRun' => $dryRun, 'expectedVersion' => $version]));
                $paths[$case][] = [$answer['status'], array_values(array_unique(array_column(json_decode(ApiEnvelope::encode($answer['body']), true)['errors'], 'path')))];
            }
        }

        // The file's Brand holds the library's 30 stops and its named colour area-ink before what each case adds.
        $groupPaths = ['brand.colorGroups.3.slug', ...array_map(static fn (int $i): string => 'brand.colors.' . (31 + $i) . '.slug', array_keys(BrandNames::STOPS))];
        expect($paths)->toBe([
            'Brand colour slug' => [[400, ['brand.colors.31.slug']], [400, ['brand.colors.31.slug']]],
            'Brand group slug' => [[400, $groupPaths], [400, $groupPaths]],
        ] + array_fill_keys(array_keys($files), [[400, ['brand.source']], [400, ['brand.source']]]))
            ->and($h->writes)->toBe([])
            ->and(is_file($h->cssPath) ? file_get_contents($h->cssPath) : null)->toBe($css)
            ->and(FigmaFoundations::check(FigmaFoundations::fromConfig(['source' => array_intersect_key($area['brand']['source'], array_flip(['fileKey', 'fileName', 'exportedAt']))] + $area['brand']['source']['foundations'])))->toBe([]);
    });
});
