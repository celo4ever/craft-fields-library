<?php

use craft\db\Migration;
use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\migrations\m261028_001100_fl_stroke as Stroke;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\presets\StrokeUpgrade;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once dirname(__DIR__) . '/Manifest/support.php';

// The 2.9.0 stroke (docs/specs/P14-STROKE.md): StrokeUpgrade, its place last in the upgrade list every settings rewrite
// and import goes through (SettingsUpgrades), the DB-free part of the migration and the import of a preset exported
// with its strokes in its shadows. The values are the Area imports' (fields-library/components/area-*).

const FL_SU_DIVIDER = 'var(--fl-c-dividers-divider-1)';

const FL_SU_ACCENT = 'var(--fl-c-accent-accent-6)';

// Pre:  $style is a node's style before and after the upgrade
// Post: returns, per key of the old boxShadow, its layers as the new stroke (each side inset) and boxShadow give them,
//       so a test checks that every key paints the same layers in the same order
function fl_su_layers(array $style): array
{
    $values = static fn (mixed $value): array => is_array($value) ? $value : ($value === null ? [] : ['base' => $value]);
    $strokes = $values($style['stroke'] ?? null);
    $shadows = $values($style['boxShadow'] ?? null);
    $layers = [];
    foreach (array_unique([...array_keys($strokes), ...array_keys($shadows)]) as $key) {
        $stroke = ($strokes[$key] ?? 'none') === 'none' ? [] : array_map(static fn (string $side): string => "inset_{$side}", preg_split('/,(?=-?\d)/', $strokes[$key]));
        $shadow = ($shadows[$key] ?? 'none') === 'none' ? [] : [$shadows[$key]];
        $layers[$key] = implode(',', [...$stroke, ...$shadow]);
    }
    ksort($layers);

    return $layers;
}

describe('upgradeSettings', function () {
    it('moves a stroke drawn as inset shadows to stroke, just before boxShadow, keeping the other groups and nodes', function () {
        $settings = ['nodes' => [
            'row' => ['style' => ['paddingY' => '4', 'boxShadow' => 'inset_0px_-0.5px_0px_0px_' . FL_SU_DIVIDER, 'opacity' => '90'], 'extra' => 'x'],
            'title' => ['style' => ['fontWeight' => 'bold']],
        ], 'toggles' => []];

        expect(StrokeUpgrade::upgradeSettings($settings))->toBe(['nodes' => [
            'row' => ['style' => ['paddingY' => '4', 'stroke' => '0px_-0.5px_0px_0px_' . FL_SU_DIVIDER, 'opacity' => '90'], 'extra' => 'x'],
            'title' => ['style' => ['fontWeight' => 'bold']],
        ], 'toggles' => []]);
    });

    it('splits each breakpoint\'s stroke from the drop shadow under it, as the Area hero\'s iPad draws them', function () {
        $before = ['boxShadow' => [
            'lg' => "inset_0px_2px_0px_0px_" . FL_SU_ACCENT . ",inset_-2px_0px_0px_0px_" . FL_SU_ACCENT . ",inset_2px_0px_0px_0px_" . FL_SU_ACCENT . ",0px_-4px_20px_0px_#0000001a",
            'md' => "inset_0px_1.5px_0px_0px_" . FL_SU_ACCENT . ",inset_-1.5px_0px_0px_0px_" . FL_SU_ACCENT . ",inset_1.5px_0px_0px_0px_" . FL_SU_ACCENT . ",0px_-3px_15px_0px_#0000001a",
        ]];
        $after = StrokeUpgrade::upgradeSettings(['nodes' => ['iPad' => ['style' => $before]]])['nodes']['iPad']['style'];

        expect($after)->toBe([
            'stroke' => [
                'lg' => "0px_2px_0px_0px_" . FL_SU_ACCENT . ",-2px_0px_0px_0px_" . FL_SU_ACCENT . ",2px_0px_0px_0px_" . FL_SU_ACCENT,
                'md' => "0px_1.5px_0px_0px_" . FL_SU_ACCENT . ",-1.5px_0px_0px_0px_" . FL_SU_ACCENT . ",1.5px_0px_0px_0px_" . FL_SU_ACCENT,
            ],
            'boxShadow' => ['lg' => '0px_-4px_20px_0px_#0000001a', 'md' => '0px_-3px_15px_0px_#0000001a'],
        ])->and(fl_su_layers($after))->toBe(fl_su_layers($before));
    });

    it('writes none where a key draws no stroke or no other shadow, so every key paints as before', function () {
        $before = ['boxShadow' => [
            'base' => 'inset_0px_1px_0px_0px_' . FL_SU_DIVIDER . ',0px_2px_8px_0px_#00000014',
            'md' => '0px_2px_8px_0px_#00000014',
            'hover' => 'lg',
            'lg' => 'inset_0px_1px_0px_0px_' . FL_SU_DIVIDER,
        ]];
        $after = StrokeUpgrade::upgradeSettings(['nodes' => ['card' => ['style' => $before]]])['nodes']['card']['style'];

        expect($after)->toBe([
            'stroke' => ['base' => '0px_1px_0px_0px_' . FL_SU_DIVIDER, 'md' => 'none', 'hover' => 'none', 'lg' => '0px_1px_0px_0px_' . FL_SU_DIVIDER],
            'boxShadow' => ['base' => '0px_2px_8px_0px_#00000014', 'md' => '0px_2px_8px_0px_#00000014', 'hover' => 'lg', 'lg' => 'none'],
        ])->and(fl_su_layers($after))->toBe(fl_su_layers($before));
    });

    it('leaves a shadow that is no stroke: blurred, spread, on both axes, in a raw colour, or after another shadow', function () {
        $settings = ['nodes' => [
            'blurred' => ['style' => ['boxShadow' => 'inset_0px_1px_2px_0px_' . FL_SU_DIVIDER]],
            'spread' => ['style' => ['boxShadow' => 'inset_0px_1px_0px_1px_' . FL_SU_DIVIDER]],
            'diagonal' => ['style' => ['boxShadow' => 'inset_1px_1px_0px_0px_' . FL_SU_DIVIDER]],
            'raw' => ['style' => ['boxShadow' => 'inset_0px_1px_0px_0px_#000000']],
            'under' => ['style' => ['boxShadow' => '0px_2px_8px_0px_#00000014,inset_0px_1px_0px_0px_' . FL_SU_DIVIDER]],
            'named' => ['style' => ['boxShadow' => ['base' => 'md', 'hover' => 'inner']]],
        ]];

        expect(StrokeUpgrade::upgradeSettings($settings))->toBeNull()
            ->and(StrokeUpgrade::upgradeSettings(['toggles' => []]))->toBeNull();
    });

    it('is idempotent', function () {
        $once = StrokeUpgrade::upgradeSettings(['nodes' => ['row' => ['style' => ['boxShadow' => 'inset_0px_-0.5px_0px_0px_' . FL_SU_DIVIDER]]]]);

        expect(StrokeUpgrade::upgradeSettings($once))->toBeNull();
    });

    it('leaves no shipped preset with a stroke in its shadows', function () {
        foreach (glob(dirname(__DIR__, 2) . '/src/components/*/presets/*.json') as $file) {
            $preset = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            expect(StrokeUpgrade::upgradeSettings($preset['settings']))->toBeNull(basename(dirname($file, 2)) . '/' . basename($file));
        }
    });

    it('compiles a stroke to its own inset shadow beside the node\'s shadow', function () {
        $style = StrokeUpgrade::upgradeSettings(['nodes' => ['n' => ['style' => ['boxShadow' => 'inset_0px_-0.5px_0px_0px_' . FL_SU_DIVIDER . ',0px_2px_8px_0px_#00000014']]]])['nodes']['n']['style'];

        expect((new Compiler(fl_mf_registry()))->compileNode(['style' => $style]))->toBe('inset-shadow-[0px_-0.5px_0px_0px_' . FL_SU_DIVIDER . '] shadow-[0px_2px_8px_0px_#00000014]');
    });
});

describe('SettingsUpgrades', function () {
    it('applies the stroke last', function () {
        $settings = ['nodes' => ['card' => ['style' => ['boxShadow' => 'inset_0px_1px_0px_0px_' . FL_SU_DIVIDER]]], 'toggles' => []];

        expect(SettingsUpgrades::apply('cta', 'default', $settings))->toBe([
            'settings' => ['nodes' => ['card' => ['style' => ['stroke' => '0px_1px_0px_0px_' . FL_SU_DIVIDER]]], 'toggles' => []],
            'applied' => [SettingsUpgrades::STROKE],
            'unmapped' => [],
        ]);
    });
});

describe('migration', function () {
    it('runs as the 2.9.0 migration, which the plugin declares, and refuses to go down', function () {
        $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261028_001100_fl_stroke.php');

        expect(Stroke::SCHEMA_VERSION)->toBe('2.9.0')
            ->and(preg_match("/public string \\\$schemaVersion = '([0-9.]+)';/", $plugin, $declared))->toBe(1)
            ->and(version_compare($declared[1], '2.9.0', '>='))->toBeTrue()
            ->and(is_subclass_of(Stroke::class, Migration::class))->toBeTrue()
            ->and(Stroke::configPending(null))->toBeTrue()
            ->and(Stroke::configPending('2.8.0'))->toBeTrue()
            ->and(Stroke::configPending('2.9.0'))->toBeFalse()
            ->and(preg_match('/public function safeDown\(\): bool\s*\{.*?return false;\s*\}/s', $source))->toBe(1)
            ->and($source)->toContain('pre-stroke');
    });
});

describe('import', function () {
    it('upgrades a preset exported with its stroke in its shadow and says so', function () {
        $h = Harness::real();
        $report = $h->manager()->import([
            ['component' => 'cta', 'variant' => 'default', 'handle' => 'old', 'name' => 'Old', 'settings' => ['nodes' => ['card' => ['style' => ['boxShadow' => 'inset_0px_1px_0px_0px_var(--fl-neutral-200),0px_2px_8px_0px_#00000014']]]]],
        ]);
        $old = array_values(array_filter($h->manager()->all('cta'), static fn ($preset): bool => $preset->handle === 'old'))[0];

        expect($report->ok())->toBeTrue()
            ->and(array_column($report->items()[0]['warnings'] ?? [], 'code'))->toContain(PresetManager::W_STROKE_UPGRADED)
            ->and($old->settings['nodes']['card']['style'])->toBe(['stroke' => '0px_1px_0px_0px_var(--fl-neutral-200)', 'boxShadow' => '0px_2px_8px_0px_#00000014']);
    });
});
