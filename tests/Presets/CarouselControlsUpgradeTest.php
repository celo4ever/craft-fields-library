<?php

use craft\db\Migration;
use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\migrations\m261112_001500_fl_carousel_controls as CarouselControls;
use celo4ever\fieldslibrary\presets\CarouselControlsUpgrade;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once dirname(__DIR__) . '/Manifest/support.php';
require_once __DIR__ . '/Support/ink.php';

// The 2.12.0 carousel controls (docs/specs/CAROUSEL.md): CarouselControlsUpgrade, its place last in the upgrade list every
// settings rewrite and import goes through (SettingsUpgrades), the DB-free part of the migration and the import of a
// carousel exported before it.

// Pre:  $entry is a 2.18.0 shipped preset of a carousel or a hero carousel ({component, variant, handle, settings})
// Post: returns its settings as they were before 2.12.0: no control node, and the toggles dots and arrows on where
//       their control shows
function fl_cc_before(array $entry): array
{
    $settings = $entry['settings'];
    $hidden = static fn (string $id): bool => ($settings['nodes'][$id]['style']['visibility'] ?? null) === 'hidden';
    $settings['toggles'] = ['dots' => !$hidden('controls.dots'), 'arrows' => !$hidden('controls.arrow'), ...$settings['toggles']];
    $settings['nodes'] = array_diff_key($settings['nodes'], CarouselControlsUpgrade::VALUES);

    return $settings;
}

describe('upgradeSettings', function () {
    it('gives each control the values that draw its old look, hides the control of a toggle that was off and drops both toggles', function () {
        $settings = ['nodes' => ['wrapper' => ['style' => ['maxWidth' => 'section']]], 'toggles' => ['dots' => false, 'arrows' => true, 'wrapAround' => true, 'autoPlay' => true]];
        $after = CarouselControlsUpgrade::upgradeSettings('carousel', $settings);

        expect($after['toggles'])->toBe(['wrapAround' => true, 'autoPlay' => true])
            ->and($after['nodes']['wrapper'])->toBe(['style' => ['maxWidth' => 'section']])
            ->and($after['nodes']['controls.rotation'])->toBe(CarouselControlsUpgrade::VALUES['controls.rotation'])
            ->and($after['nodes']['controls.prev'])->toBe(CarouselControlsUpgrade::VALUES['controls.arrow'])
            ->and($after['nodes']['controls.next'])->toBe(CarouselControlsUpgrade::VALUES['controls.arrow'])
            ->and(isset($after['nodes']['controls.arrow']))->toBeFalse()
            ->and($after['nodes']['controls.dots'])->toBe(['style' => ['gap' => '0.5', 'visibility' => 'hidden']])
            ->and($after['nodes']['controls.dot'])->toBe(CarouselControlsUpgrade::VALUES['controls.dot']);
    });

    it('draws the look the template drew before 2.12.0: white round arrows of 44 px, dots of 10 px at a quarter', function () {
        $compiler = new Compiler(fl_mf_registry());
        $tokens = static fn (string $id): array => Compiler::splitTokens($compiler->compileNode(CarouselControlsUpgrade::VALUES[$id]));

        expect($tokens('controls.arrow'))->toBe(['text-[var(--fl-neutral-900)]', 'bg-white/75', 'hover:bg-white', 'w-[44px]', 'h-[44px]', 'rounded-full'])
            ->and($tokens('controls.rotation'))->toBe($tokens('controls.arrow'))
            ->and($tokens('controls.dots'))->toBe(['gap-0.5'])
            ->and($tokens('controls.dot'))->toBe(['bg-[var(--fl-neutral-900)]', 'w-[10px]', 'h-[10px]', 'rounded-full', 'opacity-25', 'in-aria-[current=true]:opacity-100']);
    });

    it('keeps a control the settings already style, and hides it too when its toggle was off', function () {
        $settings = ['nodes' => ['controls.arrow' => ['style' => ['bgColor' => 'black']]], 'toggles' => ['arrows' => false]];

        $after = CarouselControlsUpgrade::upgradeSettings('hero-carousel', $settings)['nodes'];

        expect($after['controls.prev'])->toBe(['style' => ['bgColor' => 'black', 'visibility' => 'hidden']])
            ->and($after['controls.next'])->toBe($after['controls.prev']);
    });

    it('gives the arrows\' shared node of 2.12.0 to 2.18.0 to each arrow, whatever the schema, keeping an arrow\'s own', function () {
        $shared = ['style' => ['bgColor' => 'black']];
        $after = CarouselControlsUpgrade::upgradeSettings('carousel', ['nodes' => ['controls.arrow' => $shared, 'controls.next' => ['style' => ['bgColor' => 'white']]], 'toggles' => ['autoPlay' => true]]);

        expect($after['nodes'])->toBe(['controls.next' => ['style' => ['bgColor' => 'white']], 'controls.prev' => $shared])
            ->and($after['toggles'])->toBe(['autoPlay' => true])
            ->and(CarouselControlsUpgrade::upgradeSettings('carousel', $after))->toBeNull();
    });

    it('changes nothing it does not own: another component, settings with neither toggle, and its own result', function () {
        $once = CarouselControlsUpgrade::upgradeSettings('carousel', ['toggles' => ['dots' => true, 'arrows' => true]]);

        expect(CarouselControlsUpgrade::upgradeSettings('tabs', ['toggles' => ['dots' => true]]))->toBeNull()
            ->and(CarouselControlsUpgrade::upgradeSettings('carousel', ['nodes' => [], 'toggles' => ['wrapAround' => true]]))->toBeNull()
            ->and(CarouselControlsUpgrade::upgradeSettings('carousel', []))->toBeNull()
            ->and(CarouselControlsUpgrade::upgradeSettings('carousel', $once))->toBeNull();
    });

    it('turns every carousel and hero carousel 2.18.0 shipped, as it was before, into that one, its arrows a node each (through the ink tokens, as presets/install then updates it)', function () {
        $checked = 0;
        foreach (CarouselControlsUpgrade::COMPONENTS as $component) {
            foreach (glob(dirname(__DIR__) . "/fixtures/presets-2.18.0/{$component}/*.json") ?: [] as $file) {
                $entry = ['component' => $component] + json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
                $upgraded = CarouselControlsUpgrade::upgradeSettings($component, fl_cc_before($entry));
                $shipped = CarouselControlsUpgrade::upgradeSettings($component, $entry['settings']);
                expect(fl_ink_apply($component, $entry['variant'], $upgraded))->toEqual($shipped, "{$component}/{$entry['handle']}");
                $checked++;
            }
        }
        expect($checked)->toBe(6);
    });
});

describe('SettingsUpgrades', function () {
    it('applies the carousel controls last, after the container', function () {
        $result = SettingsUpgrades::apply('carousel', 'default', ['toggles' => ['dots' => true, 'arrows' => false]]);

        expect(array_slice($result['applied'], -1))->toBe([SettingsUpgrades::CAROUSEL_CONTROLS])
            ->and($result['settings']['nodes']['controls.prev']['style']['visibility'])->toBe('hidden')
            ->and($result['settings']['nodes']['controls.next']['style']['visibility'])->toBe('hidden');
    });
});

describe('migration', function () {
    it('runs as the 2.12.0 migration, which the plugin declares, and refuses to go down', function () {
        $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261112_001500_fl_carousel_controls.php');

        expect(CarouselControls::SCHEMA_VERSION)->toBe('2.12.0')
            ->and(preg_match("/public string \\\$schemaVersion = '([0-9.]+)';/", $plugin, $declared))->toBe(1)
            ->and(version_compare($declared[1], '2.12.0', '>='))->toBeTrue()
            ->and(is_subclass_of(CarouselControls::class, Migration::class))->toBeTrue()
            ->and(CarouselControls::configPending(null))->toBeTrue()
            ->and(CarouselControls::configPending('2.11.0'))->toBeTrue()
            ->and(CarouselControls::configPending('2.12.0'))->toBeFalse()
            ->and(preg_match('/public function safeDown\(\): bool\s*\{.*?return false;\s*\}/s', $source))->toBe(1)
            ->and($source)->toContain('pre-carousel-controls');
    });
});

describe('import', function () {
    it('upgrades a carousel exported with its dots and arrows toggles and says so', function () {
        $h = Harness::real();
        $report = $h->manager()->import([
            ['component' => 'carousel', 'variant' => 'default', 'handle' => 'old', 'name' => 'Old', 'settings' => ['toggles' => ['dots' => false, 'arrows' => true, 'wrapAround' => true, 'autoPlay' => false]]],
        ]);
        $old = array_values(array_filter($h->manager()->all('carousel'), static fn ($preset): bool => $preset->handle === 'old'))[0];

        expect($report->ok())->toBeTrue()
            ->and(array_column($report->items()[0]['warnings'] ?? [], 'code'))->toContain(PresetManager::W_CAROUSEL_CONTROLS_UPGRADED)
            ->and($old->settings['toggles'])->toBe(['wrapAround' => true, 'autoPlay' => false])
            ->and($old->settings['nodes']['controls.dots']['style']['visibility'])->toBe('hidden')
            ->and(array_keys($old->settings['nodes']['controls.prev']['style']))->not->toContain('visibility');
    });
});
