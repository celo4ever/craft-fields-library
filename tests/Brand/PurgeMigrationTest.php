<?php

use craft\helpers\ProjectConfig as ProjectConfigHelper;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\brand\ColorScale;
use celo4ever\fieldslibrary\migrations\m261016_000200_fl_purge_v1 as Purge;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandEdits;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

// The DB-free parts of the P6 purge migration (docs/internal/records/P6-PURGE.md): the Brand move from the v1 paths, the
// schema-version gate, the blockers that keep it from writing, the v1 table list and the legacyUid strip. The move
// builds the schema-1 map of the v1 entry and reads it through BrandModel::fromConfig(), so it writes the Brand of
// schema 2 (BrandUpgrade) and the 2.15.0 migration finds it written.

// Pre:  $changes are v1 entry keys to override
// Post: returns the model the migration moves for this site's v1 entry with $changes
function fl_pm_v1(array $changes = [], array $colors = []): array
{
    return Purge::brandFromV1(BrandHarness::SITE_UID, $changes + BrandHarness::siteV1Entry(), $colors);
}

// Pre:  $brand and $tables override plan() parts
// Post: returns a plan() shaped array with nothing to block
function fl_pm_plan(array $brand = [], array $tables = [], bool $pending = true): array
{
    return [
        'configPending' => $pending,
        'brand' => $brand + ['action' => 'move', 'css' => 'a', 'cssOnDisk' => 'a', 'changed' => [], 'cssPath' => '/x/_fl-brand.css'],
        'tables' => $tables + ['blockingForeignKeys' => []],
    ];
}

describe('moving the Brand', function () {
    it('moves this site\'s v1 entry to the same model, the stored map and the exported CSS, byte for byte', function () {
        $model = fl_pm_v1();

        expect($model)->toBe(BrandHarness::siteModel())
            ->and(BrandModel::toConfig($model))->toBe(BrandHarness::siteConfig())
            ->and(BrandCss::build(BrandModel::fromConfig(ProjectConfigHelper::cleanupConfig(BrandModel::toConfig($model)))))->toBe(BrandHarness::siteCss())
            ->and(Brand::version($model))->toBe(Brand::version(BrandModel::fromConfig(BrandHarness::siteConfig())));
    });

    it('reads the v1 secondary family secundaria, and secondary, as secondary', function () {
        $roles = json_encode([['slot' => 'h1', 'family' => 'secundaria'], ['slot' => 'h2', 'family' => 'secondary'], ['slot' => 'h3', 'family' => 'serif']]);
        $styles = fl_pm_v1(['type_roles' => $roles, 'use_secondary_font' => true])['textStyles'];

        expect(array_column($styles, 'font'))->toBe(['principal', 'secondary', 'secondary', 'principal', 'principal', 'principal', 'principal', 'principal'])
            // Their letter spacing is the secondary font's, 0em on this site.
            ->and(array_column($styles, 'letterSpacings', 'slug'))->toMatchArray(['h1' => ['base' => 0], 'h3' => ['base' => -0.01]]);
    });

    it('gives a missing v1 key or slot its default, and keeps a present value normalized', function () {
        $partial = Purge::brandFromV1('u', ['color_primary' => '#ABCDEF', 'type_roles' => '[{"slot":"h2","size":40}]', 'font_principal_source' => 'ftp', 'font_principal_url' => null, 'gradient_to' => 'neutral'], []);
        $none = Purge::brandFromV1(BrandModel::defaultUid(), null, []);

        $withoutSpacing = static fn (array $styles): array => array_map(static fn (array $style): array => array_diff_key($style, ['letterSpacings' => true]), $styles);
        $notJson = fl_pm_v1(['type_roles' => 'not json'])['textStyles'];

        expect($partial['uid'])->toBe('u')
            ->and($partial['colorGroups'][0])->toBe(['slug' => 'primary', 'name' => 'Primary', 'role' => 'Primary action', 'enabled' => true])
            ->and(array_column(array_slice($partial['colors'], 0, 10), 'hex'))->toBe(array_values(ColorScale::generate('#abcdef')))
            ->and($partial['textStyles'][2])->toBe(['slug' => 'h2', 'name' => 'Heading 2', 'font' => 'principal', 'weight' => 700, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 40], 'lineHeights' => ['base' => 1.25], 'letterSpacings' => ['base' => -0.02]])
            ->and($partial['textStyles'][0])->toBe(['slug' => 'display', 'name' => 'Display', 'font' => 'principal', 'weight' => 700, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 72], 'lineHeights' => ['base' => 1.25], 'letterSpacings' => ['base' => -0.02]])
            ->and($partial['fonts'])->toBe([['slug' => 'principal', 'family' => 'Inter', 'source' => 'google', 'url' => '', 'assetUid' => null, 'fallback' => null]])
            ->and($partial['gradient'])->toBe(['enabled' => false, 'from' => 'primary-500', 'to' => null])
            ->and(BrandModel::values($partial, 'spacing')['xl'])->toBe('64px')
            // A v1 Brand drew square corners and schema 1's line heights and letter spacings, which the move keeps;
            // every other value is today's default.
            ->and(array_diff_key($none, ['radius' => true]))->toBe(array_diff_key(BrandHarness::schema1Defaults(), ['radius' => true]))
            ->and(BrandModel::values($none, 'radius'))->toBe(['sm' => '0px', 'md' => '0px', 'lg' => '0px', 'full' => '9999px'])
            // Unreadable roles are the default scale, at this site's letter spacing.
            ->and($withoutSpacing($notJson))->toBe($withoutSpacing(BrandHarness::schema1Defaults()['textStyles']))
            ->and(array_unique(array_column($notJson, 'letterSpacings'), SORT_REGULAR))->toBe([['base' => -0.01]]);
    });

    it('maps the font asset uids, the toggles and the section lengths', function () {
        $uid = '11111111-2222-4333-8444-555555555555';
        $model = fl_pm_v1(['fontPrincipalAssetId' => $uid, 'font_principal_source' => 'upload', 'use_secondary_font' => 1, 'use_secondary_accent' => 0, 'gradient_enabled' => 1, 'layout_section_py' => '64px', 'radius_md' => '4px']);

        expect($model['fonts'][0]['assetUid'])->toBe($uid)
            ->and($model['fonts'][0]['source'])->toBe('upload')
            ->and(array_column($model['fonts'], 'slug'))->toBe(['principal', 'secondary'])
            ->and(BrandModel::entry($model, 'colorGroups', 'secondary')['enabled'])->toBeFalse()
            ->and(BrandModel::activeGroups($model))->toBe(['primary', 'neutral'])
            ->and($model['gradient']['enabled'])->toBeTrue()
            ->and($model['layout']['sectionPy'])->toBe('64px')
            ->and(BrandModel::values($model, 'radius')['md'])->toBe('4px');
    });

    it('moves the v1 brand colours into the map as colour groups of ten stops, in sort_order then name order', function () {
        $model = fl_pm_v1([], [
            'b' => ['name' => 'Sky', 'slug' => 'sky', 'hex' => '#87ceeb', 'sort_order' => 1],
            'a' => ['name' => 'Sand', 'slug' => 'sand', 'hex' => 'D8C3A5', 'sort_order' => 0],
            'c' => 'not a colour',
        ]);

        $config = BrandModel::toConfig($model);

        expect(array_slice($model['colorGroups'], 3))->toBe([
            ['slug' => 'sand', 'name' => 'Sand', 'role' => '', 'enabled' => true],
            ['slug' => 'sky', 'name' => 'Sky', 'role' => '', 'enabled' => true],
        ])
            ->and(array_column(array_slice($model['colors'], 30), 'slug'))->toBe(BrandNames::stops(['sand', 'sky']))
            ->and($config['colorGroups']['sand'])->toBe(['enabled' => true, 'name' => 'Sand', 'role' => '', 'sortOrder' => 3])
            ->and($config['colors']['sky-500'])->toBe(['group' => 'sky', 'hex' => '#87ceeb', 'sortOrder' => 45])
            ->and(BrandEdits::hex($model, 'sand-500'))->toBe('#d8c3a5')
            ->and(BrandCss::vars($model)['--fl-sand-500'])->toBe('#d8c3a5');
    });
});

describe('the schema-version gate', function () {
    it('makes the Project Config steps while the project config files are below 2.1.0', function () {
        expect(Purge::SCHEMA_VERSION)->toBe('2.1.0')
            ->and(Purge::configPending(null))->toBeTrue()
            ->and(Purge::configPending('2.0.0'))->toBeTrue()
            ->and(Purge::configPending('2.1.0'))->toBeFalse()
            ->and(Purge::configPending('2.2.0'))->toBeFalse();
    });
});

describe('blockers', function () {
    it('blocks a move that changes what the file on disk declares, and a foreign key into a dropped table', function () {
        $differs = fl_pm_plan(['changed' => ['--fl-primary-500' => ['#111111', '#222222'], '--fl-radius-sm' => ['4px', null]]]);
        $fk = fl_pm_plan([], ['blockingForeignKeys' => [['table' => 'craft_other', 'name' => 'fk_x', 'references' => 'fieldslibrary_fields']]]);

        expect(Purge::blockers(fl_pm_plan()))->toBe([])
            ->and(Purge::blockers($differs))->toHaveCount(1)
            ->and(Purge::blockers($differs)[0])->toContain('/x/_fl-brand.css')->toContain('--fl-primary-500 #111111 → #222222')->toContain('--fl-radius-sm 4px → none')
            ->and(Purge::blockers($fk))->toBe(['craft_other.fk_x references fieldslibrary_fields, which is dropped']);
    });

    it('does not block when there is no file to compare, when the Brand is kept, or when the config steps are skipped', function () {
        $changed = ['--fl-primary-500' => ['#111111', '#222222']];

        expect(Purge::blockers(fl_pm_plan(['cssOnDisk' => null])))->toBe([])
            ->and(Purge::blockers(fl_pm_plan(['action' => 'kept', 'css' => 'new', 'cssOnDisk' => 'old', 'identical' => false])))->toBe([])
            ->and(Purge::blockers(fl_pm_plan(['changed' => $changed], [], false)))->toBe([]);
    });

    it('lets a later CSS writer upgrade a 2.0 site: the file P6 moved from, read against today\'s CSS of the same Brand, changes nothing', function () {
        $p6File = (string) file_get_contents(__DIR__ . '/fixtures/site-brand-p6.css');
        $today = BrandCss::build(BrandModel::fromConfig(ProjectConfigHelper::cleanupConfig(BrandModel::toConfig(fl_pm_v1()))));

        expect($today)->not->toBe($p6File)
            ->and($today)->toContain("'Manrope', 'Manrope Fallback', sans-serif")
            ->and(Purge::changedDeclarations($today, $p6File))->toBe([]);
    });

    it('lists a declaration the moved Brand gives another value or drops, and never one it only adds', function () {
        $onDisk = ":root {\n  --fl-primary-500: #111111;\n  --fl-font-principal: 'Inter', sans-serif;\n  --fl-radius-sm: 4px;\n}\n";
        $planned = ":root {\n  --fl-primary-500: #222222;\n  --fl-font-principal: 'Inter', 'Inter Fallback', sans-serif;\n  --fl-gap: 8px;\n}\n";
        $otherFont = ":root {\n  --fl-primary-500: #111111;\n  --fl-font-principal: 'Lora', 'Lora Fallback', sans-serif;\n  --fl-radius-sm: 4px;\n}\n";

        expect(Purge::changedDeclarations($planned, $onDisk))->toBe(['--fl-primary-500' => ['#111111', '#222222'], '--fl-radius-sm' => ['4px', null]])
            ->and(Purge::changedDeclarations($otherFont, $onDisk))->toBe(['--fl-font-principal' => ["'Inter', sans-serif", "'Lora', 'Lora Fallback', sans-serif"]])
            ->and(Purge::changedDeclarations($onDisk, $onDisk))->toBe([]);
    });
});

describe('what goes', function () {
    it('drops the 21 v1 tables, fieldslibrary_fields last, and never a v2 table', function () {
        $presetTables = ['brands', 'button_style', 'carousel', 'columns', 'content', 'cta', 'entries', 'faqs', 'feature', 'footer', 'hero', 'hero_carousel', 'link_style', 'nav', 'section', 'testimonials_card', 'testimonials_layout'];

        expect(Purge::V1_TABLES)->toHaveCount(21)
            ->and(array_unique(Purge::V1_TABLES))->toBe(Purge::V1_TABLES)
            ->and(array_slice(Purge::V1_TABLES, 0, 17))->toBe(array_map(static fn (string $t): string => "fieldslibrary_{$t}", $presetTables))
            ->and(array_slice(Purge::V1_TABLES, 17))->toBe(['fieldslibrary_brand', 'fieldslibrary_brand_color', 'fieldslibrary_figma_import', 'fieldslibrary_fields'])
            ->and(array_intersect(Purge::V1_TABLES, Purge::KEPT_TABLES))->toBe([])
            ->and(Purge::KEPT_TABLES)->toBe(['fieldslibrary_presets', 'fieldslibrary_preset_reviews']);
    });

    it('removes only legacyUid from a component preset entry', function () {
        $payload = ['handle' => 'split', 'isDefault' => false, 'legacyUid' => '36fd3b19-95b4-4041-814d-a095ba8dc454', 'name' => 'Split', 'settings' => ['nodes' => []], 'shippedHash' => str_repeat('a', 40)];
        $stripped = Purge::withoutLegacyUid($payload);

        expect($stripped)->toBe(['handle' => 'split', 'isDefault' => false, 'name' => 'Split', 'settings' => ['nodes' => []], 'shippedHash' => str_repeat('a', 40)])
            ->and(Purge::withoutLegacyUid($stripped))->toBe($stripped);
    });

    it('cannot be reverted', function () {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261016_000200_fl_purge_v1.php');

        expect(preg_match('/public function safeDown\(\): bool\s*\{.*?return false;\s*\}/s', $source))->toBe(1)
            ->and($source)->toContain('v2-p6-pre-purge');
    });
});
