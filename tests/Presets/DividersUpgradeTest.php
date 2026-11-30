<?php

use celo4ever\fieldslibrary\migrations\m261125_002400_fl_section_dividers as SectionDividers;
use celo4ever\fieldslibrary\presets\DividersUpgrade;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/Render/support.php';

// The 2.21.0 shape dividers (docs/specs/DIVIDERS.md): a stored Section preset takes the two dividers' starting values,
// hidden, so either draws as a new preset's does once an editor shows it; applied once by
// m261125_002400_fl_section_dividers.

// Pre:  none
// Post: returns the shipped Section presets' settings of its default variant, by handle
function fl_dv_shipped(): array
{
    $settings = [];
    foreach (glob(dirname(__DIR__, 2) . '/src/components/section/presets/*.json') ?: [] as $file) {
        $preset = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        // The upgrade gives dividers to the default variant, the only one the Section had at 2.20.0 (a popup has none).
        if ($preset['variant'] === 'default') {
            $settings[$preset['handle']] = $preset['settings'];
        }
    }

    return $settings;
}

it('gives a Section preset that lacks the dividers both, hidden, with their starting values', function () {
    $settings = ['nodes' => ['section' => ['style' => ['paddingTop' => 'section']]]];

    expect(DividersUpgrade::upgradeSettings('section', 'default', $settings))->toBe(['nodes' => [
        'section' => ['style' => ['paddingTop' => 'section']],
        'dividerTop' => DividersUpgrade::NODES['dividerTop'],
        'dividerBottom' => DividersUpgrade::NODES['dividerBottom'],
    ]])
        ->and(DividersUpgrade::NODES['dividerTop']['style']['visibility'])->toBe('hidden')
        ->and(DividersUpgrade::NODES['dividerBottom']['style']['visibility'])->toBe('hidden');
});

it('leaves a preset that holds them as it is, adds only the one it lacks, and leaves every other component alone', function () {
    $shown = ['nodes' => ['dividerTop' => ['style' => ['shape' => 'zigzag']], 'dividerBottom' => ['style' => ['shape' => 'curve']]]];
    $one = ['nodes' => ['dividerBottom' => ['style' => ['shape' => 'curve']]]];

    expect(DividersUpgrade::upgradeSettings('section', 'default', $shown))->toBeNull()
        ->and(DividersUpgrade::upgradeSettings('section', 'default', $one)['nodes'])->toBe(['dividerBottom' => ['style' => ['shape' => 'curve']], 'dividerTop' => DividersUpgrade::NODES['dividerTop']])
        ->and(DividersUpgrade::upgradeSettings('hero', 'default', ['nodes' => []]))->toBeNull()
        ->and(DividersUpgrade::upgradeSettings('cta', 'default', ['nodes' => []]))->toBeNull();
});

it('turns each shipped Section preset of 2.20.0, the same without its dividers, into its 2.21.0 file', function () {
    foreach (fl_dv_shipped() as $handle => $shipped) {
        if (in_array($handle, ['band-dark-wave', 'band-slant'], true)) {
            continue;
        }
        $before = $shipped;
        unset($before['nodes']['dividerTop'], $before['nodes']['dividerBottom']);

        expect(DividersUpgrade::upgradeSettings('section', 'default', $before))->toEqual($shipped, $handle)
            ->and(DividersUpgrade::upgradeSettings('section', 'default', $shipped))->toBeNull($handle);
    }
});

it('gives a stored preset what a new preset starts with, and runs as the 2.21.0 migration, which the plugin declares, refusing to go down', function () {
    $initial = RenderHarness::library()->get('section')?->initialSettings('default')['nodes'];
    $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
    $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261125_002400_fl_section_dividers.php');

    expect($initial['dividerTop'])->toEqual(DividersUpgrade::NODES['dividerTop'])
        ->and($initial['dividerBottom'])->toEqual(DividersUpgrade::NODES['dividerBottom'])
        ->and(SectionDividers::SCHEMA_VERSION)->toBe('2.21.0')
        ->and(SettingsUpgrades::SINCE['2.21.0'])->toBe([SettingsUpgrades::DIVIDERS])
        ->and(preg_match("/public string \\\$schemaVersion = '([0-9.]+)';/", $plugin, $declared))->toBe(1)
        ->and(version_compare($declared[1], '2.21.0', '>='))->toBeTrue()
        ->and(preg_match('/public function safeDown\(\): bool\s*\{.*?return false;\s*\}/s', $source))->toBe(1)
        ->and($source)->toContain('pre-section-dividers');
});
