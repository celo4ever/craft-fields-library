<?php

use celo4ever\fieldslibrary\migrations\m261020_000600_fl_border_sides as BorderSides;
use celo4ever\fieldslibrary\presets\BorderSidesUpgrade;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once dirname(__DIR__) . '/Manifest/support.php';

// The 2.5.0 border sides (docs/figma/J8-STYLES.md S4): BorderSidesUpgrade, its place in the upgrade list every
// settings rewrite and import goes through (SettingsUpgrades), the DB-free part of the migration and the
// import of a preset exported with borderSide.

describe('upgradeSettings', function () {
    it('turns a side into its thin width in place, keeping the other groups and nodes', function () {
        $settings = ['nodes' => ['row' => ['style' => ['gap' => 'lg', 'borderSide' => 'bottom', 'borderColor' => 'neutral-100'], 'extra' => 'x'], 'title' => ['style' => ['fontWeight' => 'bold']]], 'toggles' => []];

        expect(BorderSidesUpgrade::upgradeSettings($settings))->toBe(['nodes' => ['row' => ['style' => ['gap' => 'lg', 'borderWidthBottom' => 'thin', 'borderColor' => 'neutral-100'], 'extra' => 'x'], 'title' => ['style' => ['fontWeight' => 'bold']]], 'toggles' => []]);
    });

    it('keeps each breakpoint\'s side, an axis as its axis group, and a width the node already sets', function () {
        $settings = ['nodes' => [
            'menu' => ['style' => ['borderSide' => ['base' => 'top', 'md' => 'bottom', 'lg' => 'top']]],
            'rule' => ['style' => ['borderSide' => 'y']],
            'card' => ['style' => ['borderWidthTop' => 'thick', 'borderSide' => 'top']],
        ]];

        expect(BorderSidesUpgrade::upgradeSettings($settings)['nodes'])->toBe([
            'menu' => ['style' => ['borderWidthTop' => ['base' => 'thin', 'lg' => 'thin'], 'borderWidthBottom' => ['md' => 'thin']]],
            'rule' => ['style' => ['borderWidthY' => 'thin']],
            'card' => ['style' => ['borderWidthTop' => 'thick']],
        ]);
    });

    it('returns null when no node sets borderSide', function () {
        expect(BorderSidesUpgrade::upgradeSettings(['nodes' => ['row' => ['style' => ['borderWidth' => 'thin']]]]))->toBeNull()
            ->and(BorderSidesUpgrade::upgradeSettings(['toggles' => []]))->toBeNull();
    });

    it('leaves no shipped preset with borderSide', function () {
        foreach (glob(dirname(__DIR__, 2) . '/src/components/*/presets/*.json') as $file) {
            $preset = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            expect(BorderSidesUpgrade::upgradeSettings($preset['settings']))->toBeNull(basename(dirname($file, 2)) . '/' . basename($file));
        }
    });

    it('compiles each upgraded value to the classes borderSide compiled to', function () {
        $compiler = new \celo4ever\fieldslibrary\controls\Compiler(fl_mf_registry());
        $classes = [];
        foreach (['top' => 'border-t', 'right' => 'border-r', 'bottom' => 'border-b', 'left' => 'border-l', 'x' => 'border-x', 'y' => 'border-y'] as $side => $class) {
            $style = BorderSidesUpgrade::upgradeSettings(['nodes' => ['n' => ['style' => ['borderSide' => ['base' => $side, 'md' => $side]]]]])['nodes']['n']['style'];
            $classes[$side] = $compiler->compileNode(['style' => $style]);
            expect($classes[$side])->toBe("{$class} md:{$class}", $side);
        }
    });
});

describe('SettingsUpgrades', function () {
    it('applies the border sides after the P8 visibility', function () {
        $settings = ['nodes' => ['heading.subtitle' => ['style' => ['visibility' => 'hidden']], 'imageCol' => ['style' => ['borderSide' => 'top']]], 'toggles' => []];

        expect(SettingsUpgrades::apply('content', 'standard', $settings))->toBe([
            'settings' => ['nodes' => ['heading.subtitle' => ['style' => ['visibility' => 'hidden']], 'imageCol' => ['style' => ['borderWidthTop' => 'thin']]], 'toggles' => []],
            'applied' => [SettingsUpgrades::BORDER_SIDES],
            'unmapped' => [],
        ]);
    });
});

describe('migration', function () {
    it('rewrites Project Config only while the project config files are below 2.5.0', function () {
        expect(BorderSides::SCHEMA_VERSION)->toBe('2.5.0')
            ->and(BorderSides::configPending(null))->toBeTrue()
            ->and(BorderSides::configPending('2.4.0'))->toBeTrue()
            ->and(BorderSides::configPending('2.5.0'))->toBeFalse();
    });
});

describe('import', function () {
    it('upgrades the border side of a preset exported with one and says so', function () {
        $h = Harness::real();
        $report = $h->manager()->import([
            ['component' => 'footer', 'variant' => 'default', 'handle' => 'old', 'name' => 'Old', 'settings' => ['nodes' => ['grid' => ['style' => ['borderSide' => 'top', 'borderColor' => 'neutral-200']]]]],
        ]);
        $old = array_values(array_filter($h->manager()->all('footer'), static fn ($preset): bool => $preset->handle === 'old'))[0];

        expect($report->ok())->toBeTrue()
            // exported before 2.6.0 too, it also takes the values the footer template drew
            ->and(array_column($report->items()[0]['warnings'] ?? [], 'code'))->toBe([PresetManager::W_BORDER_SIDES_UPGRADED, PresetManager::W_TEMPLATE_VALUES_UPGRADED])
            ->and($old->settings['nodes']['grid']['style'])->toBe(['borderWidthTop' => 'thin', 'borderColor' => 'neutral-200']);
    });
});
