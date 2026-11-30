<?php

use celo4ever\fieldslibrary\migrations\m261116_001700_fl_library_presets as LibraryPresets;
use celo4ever\fieldslibrary\presets\AddedNodesUpgrade;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;

require_once dirname(__DIR__) . '/Manifest/support.php';

// The 2.14.0 added nodes (AddedNodesUpgrade): a stored preset that predates a node its variant gained hides it, as a new
// preset starts, so it draws as before; only the 2.14.0 migration applies it.

it('hides the footer\'s image panel and contact in a footer without form that predates them, and keeps the rest', function () {
    $settings = ['nodes' => ['logo' => ['style' => ['imageHeight' => '12']]], 'toggles' => []];

    expect(AddedNodesUpgrade::upgradeSettings('footer', 'default', $settings))->toBe(['nodes' => [
        'logo' => ['style' => ['imageHeight' => '12']],
        'imagePanel' => ['style' => ['visibility' => 'hidden']],
        'contact' => ['style' => ['visibility' => 'hidden']],
    ], 'toggles' => []]);
});

it('leaves a node the preset already sets, other variants and other components alone', function () {
    $shown = ['nodes' => ['imagePanel' => ['style' => ['imageWidth' => ['lg' => '2/5']]], 'contact' => []]];

    expect(AddedNodesUpgrade::upgradeSettings('footer', 'default', $shown))->toBeNull()
        ->and(AddedNodesUpgrade::upgradeSettings('footer', 'form', ['nodes' => []]))->toBeNull()
        ->and(AddedNodesUpgrade::upgradeSettings('hero', 'default', ['nodes' => []]))->toBeNull();
});

it('names nodes its variants have, hidden in a new preset, and every shipped preset sets them', function () {
    foreach (AddedNodesUpgrade::ADDED as $component => $variants) {
        $definition = fl_mf_library()->get($component);
        foreach ($variants as $variant => $ids) {
            foreach ($ids as $id) {
                expect($definition->node($variant, $id)['hidden'])->toBeTrue("{$component}/{$variant} {$id}");
            }
        }
        foreach (glob(dirname(__DIR__, 2) . "/src/components/{$component}/presets/*.json") as $file) {
            $preset = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            expect(AddedNodesUpgrade::upgradeSettings($component, $preset['variant'], $preset['settings']))->toBeNull(basename($file));
        }
    }
});

it('runs only in the 2.14.0 migration, after the removals, never on a later rewrite or import, so a footer that shows its contact keeps it', function () {
    $minimal = json_decode(file_get_contents(dirname(__DIR__, 2) . '/src/components/footer/presets/minimal.json'), true, 512, JSON_THROW_ON_ERROR)['settings'];
    unset($minimal['nodes']['contact']);
    $migrated = LibraryPresets::upgrade('footer', 'default', ['nodes' => ['form' => ['style' => ['marginTop' => 'lg']]], 'toggles' => []]);

    expect(SettingsUpgrades::apply('footer', 'default', $minimal)['settings']['nodes'])->not->toHaveKey('contact')
        ->and(array_keys($migrated['nodes']))->toBe(['imagePanel', 'contact'])
        ->and(LibraryPresets::upgrade('footer', 'default', $migrated))->toBeNull();
});
