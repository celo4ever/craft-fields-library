<?php

use craft\events\ConfigEvent;
use craft\services\ProjectConfig;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

// The Brand Project Config handler (docs/internal/records/P6-PURGE.md §1): Brand::registerConfigHandlers() puts handleChanged()
// on add, update and remove of fieldsLibrary.brand, through Craft's own handler matching; handleChanged()
// exports the CSS of the event's new value and never throws.

// Pre:  none
// Post: returns a craft\services\ProjectConfig that only registers and dispatches change handlers (its
//       constructor is skipped, so no Craft application is needed)
function fl_bh_project_config(): ProjectConfig
{
    return new class extends ProjectConfig {
        // Pre:  none
        // Post: the service holds no handlers
        public function __construct()
        {
        }
    };
}

// Pre:  $event is a ProjectConfig::EVENT_* name
// Post: returns the change event Craft dispatches for $path
function fl_bh_event(string $event, string $path, mixed $newValue, mixed $oldValue = null): ConfigEvent
{
    return new ConfigEvent(['name' => $event, 'path' => $path, 'newValue' => $newValue, 'oldValue' => $oldValue]);
}

afterEach(function () {
    Brand::swap(null);
});

describe('registration', function () {
    it('runs on add, update and remove of fieldsLibrary.brand, exporting the CSS of the new value', function () {
        $h = new BrandHarness();
        $pc = fl_bh_project_config();
        $h->brand->registerConfigHandlers($pc);
        $site = BrandHarness::siteConfig();

        $pc->handleChangeEvent(fl_bh_event(ProjectConfig::EVENT_ADD_ITEM, Brand::CONFIG_PATH, $site));
        $added = file_get_contents($h->cssPath);

        $changed = $site;
        $changed['colors']['neutral-500']['hex'] = '#111111';
        $pc->handleChangeEvent(fl_bh_event(ProjectConfig::EVENT_UPDATE_ITEM, Brand::CONFIG_PATH, $changed, $site));
        $updated = file_get_contents($h->cssPath);

        $pc->handleChangeEvent(fl_bh_event(ProjectConfig::EVENT_REMOVE_ITEM, Brand::CONFIG_PATH, null, $changed));

        expect($added)->toBe(BrandHarness::siteCss())
            ->and($updated)->toContain('--fl-neutral-500: #111111;')
            ->and(file_get_contents($h->cssPath))->toBe(BrandCss::build(BrandModel::defaults()))
            ->and($h->get(Brand::CONFIG_PATH))->toBeNull();
        $h->cleanup();
    });

    it('ignores the v1 paths and other paths that only start alike', function () {
        $h = new BrandHarness();
        $pc = fl_bh_project_config();
        $h->brand->registerConfigHandlers($pc);
        $uid = 'aaaaaaaa-0000-4000-8000-000000000001';

        foreach (["fieldsLibrary.brandColors.{$uid}", "fieldsLibrary.presets.brand.{$uid}", 'fieldsLibrary.brandX', 'fieldsLibrary'] as $path) {
            foreach ([ProjectConfig::EVENT_ADD_ITEM, ProjectConfig::EVENT_UPDATE_ITEM, ProjectConfig::EVENT_REMOVE_ITEM] as $event) {
                $pc->handleChangeEvent(fl_bh_event($event, $path, ['name' => 'Sand']));
            }
        }

        expect(is_file($h->cssPath))->toBeFalse();
    });
});

describe('handleChanged()', function () {
    it('exports the CSS of a schema-1 map too, as project-config/apply brings one in before the 2.15.0 migration', function () {
        $h = new BrandHarness();

        expect($h->brand->handleChanged(fl_bh_event(ProjectConfig::EVENT_UPDATE_ITEM, Brand::CONFIG_PATH, BrandHarness::schema1('site')['config'])))->toBeTrue()
            ->and(file_get_contents($h->cssPath))->toBe(BrandHarness::siteCss());
        $h->cleanup();
    });

    it('exports from the event, not from the working config, which Craft updates only after the handlers', function () {
        $h = new BrandHarness();
        $result = $h->brand->handleChanged(fl_bh_event(ProjectConfig::EVENT_UPDATE_ITEM, Brand::CONFIG_PATH, BrandHarness::siteConfig()));

        expect($result)->toBeTrue()
            ->and($h->brand->current())->toBe(BrandModel::defaults())
            ->and(file_get_contents($h->cssPath))->toBe(BrandHarness::siteCss());
        $h->cleanup();
    });

    it('leaves the file alone when its bytes would not change', function () {
        $h = new BrandHarness();
        file_put_contents($h->cssPath, BrandHarness::siteCss());
        touch($h->cssPath, 1_000_000_000);
        clearstatcache();

        $result = $h->brand->handleChanged(fl_bh_event(ProjectConfig::EVENT_UPDATE_ITEM, Brand::CONFIG_PATH, BrandHarness::siteConfig()));
        clearstatcache();

        expect($result)->toBeTrue()->and(filemtime($h->cssPath))->toBe(1_000_000_000);
        $h->cleanup();
    });

    it('returns false instead of throwing when the CSS cannot be written', function () {
        $h = new BrandHarness();
        $h->brand->useCollaborators($h, fn (): bool => true, $h, null, null, '/nonexistent-dir/x/_fl-brand.css');

        expect($h->brand->handleChanged(fl_bh_event(ProjectConfig::EVENT_UPDATE_ITEM, Brand::CONFIG_PATH, BrandHarness::siteConfig())))->toBeFalse()
            ->and($h->brand->handleChanged(fl_bh_event(ProjectConfig::EVENT_UPDATE_ITEM, Brand::CONFIG_PATH, ['colors' => 'not a map', 'typeScale' => 7])))->toBeFalse();
    });

    it('turns a malformed value into a model instead of failing', function () {
        $h = new BrandHarness();

        expect($h->brand->handleChanged(fl_bh_event(ProjectConfig::EVENT_UPDATE_ITEM, Brand::CONFIG_PATH, ['colors' => 'not a map', 'typeScale' => 7])))->toBeTrue()
            ->and(file_get_contents($h->cssPath))->toBe(BrandCss::build(BrandModel::fromConfig(['colors' => 'not a map', 'typeScale' => 7])))
            ->and($h->brand->handleChanged(fl_bh_event(ProjectConfig::EVENT_UPDATE_ITEM, Brand::CONFIG_PATH, ['schema' => 2, 'colors' => 'not a map', 'textStyles' => 7, 'fonts' => ['principal' => 'x']])))->toBeTrue()
            ->and(file_get_contents($h->cssPath))->toBe(BrandCss::build(BrandModel::defaults()));
        $h->cleanup();
    });
});
