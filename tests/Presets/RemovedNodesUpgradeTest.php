<?php

use craft\db\Migration;
use celo4ever\fieldslibrary\migrations\m261116_001700_fl_library_presets as LibraryPresets;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\RemovedNodesUpgrade;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once dirname(__DIR__) . '/Manifest/support.php';

// The 2.14.0 library presets: the node removals (RemovedNodesUpgrade), by which a stored or exported preset loses the
// settings of the nodes its variant no longer has, so it validates again, the upgrade list every settings rewrite and
// import goes through (SettingsUpgrades), and the DB-free part of the migration, which also folds Content's card
// variant into standard.

describe('upgradeSettings', function () {
    it('drops the Entries pagination, its nav and both buttons, in every variant, and keeps the rest in place', function () {
        $settings = ['nodes' => ['grid' => ['style' => ['gap' => 'lg']], 'pages' => ['style' => ['gap' => 'md']], 'previous' => ['ref' => 'x'], 'next' => ['ref' => 'x'], 'loadMore' => ['ref' => 'y']], 'toggles' => []];

        foreach (['cards', 'portfolio', 'featured'] as $variant) {
            expect(RemovedNodesUpgrade::upgradeSettings('entries', $variant, $settings))
                ->toBe(['nodes' => ['grid' => ['style' => ['gap' => 'lg']], 'loadMore' => ['ref' => 'y']], 'toggles' => []], $variant);
        }
    });

    it('drops the form and its parts from a footer without form, and keeps them in the footer with form', function () {
        $settings = ['nodes' => ['logo' => ['style' => ['imageHeight' => '12']], 'form' => ['style' => ['marginTop' => 'lg']], 'form.input' => ['style' => ['paddingY' => 'sm']], 'formBox' => ['style' => ['gap' => 'md']]], 'toggles' => []];

        expect(RemovedNodesUpgrade::upgradeSettings('footer', 'default', $settings))->toBe(['nodes' => ['logo' => ['style' => ['imageHeight' => '12']], 'formBox' => ['style' => ['gap' => 'md']]], 'toggles' => []])
            ->and(RemovedNodesUpgrade::upgradeSettings('footer', 'form', $settings))->toBeNull();
    });

    it('leaves other components, and presets without a removed node, alone', function () {
        expect(RemovedNodesUpgrade::upgradeSettings('hero', 'default', ['nodes' => ['pages' => []]]))->toBeNull()
            ->and(RemovedNodesUpgrade::upgradeSettings('entries', 'cards', ['nodes' => ['grid' => []]]))->toBeNull()
            ->and(RemovedNodesUpgrade::upgradeSettings('entries', 'cards', ['toggles' => []]))->toBeNull();
    });

    it('names only nodes the current manifests no longer have, and no shipped preset holds one', function () {
        foreach (RemovedNodesUpgrade::REMOVED as $component => $variants) {
            $definition = fl_mf_library()->get($component);
            foreach ($definition->variantNames() as $variant) {
                foreach ($variants[$variant] ?? $variants['*'] ?? [] as $id) {
                    expect($definition->nodeIds($variant))->not->toContain(rtrim($id, '.*'), "{$component}/{$variant}");
                }
            }
            foreach (glob(dirname(__DIR__, 2) . "/src/components/{$component}/presets/*.json") as $file) {
                $preset = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
                expect(RemovedNodesUpgrade::upgradeSettings($component, $preset['variant'], $preset['settings']))->toBeNull(basename($file));
            }
        }
    });
});

describe('SettingsUpgrades', function () {
    it('applies the node removals to a preset as the shipped Blog Cards stored it with its pagination, and is idempotent', function () {
        $shipped = json_decode(file_get_contents(dirname(__DIR__, 2) . '/src/components/entries/presets/blog-cards.json'), true, 512, JSON_THROW_ON_ERROR)['settings'];
        $stored = $shipped;
        $stored['nodes'] += ['pages' => ['style' => ['gap' => 'md']], 'previous' => ['ref' => 'x'], 'next' => ['ref' => 'x']];
        $once = SettingsUpgrades::apply('entries', 'cards', $stored);

        expect($once['applied'])->toBe([SettingsUpgrades::REMOVED_NODES])
            ->and($once['settings'])->toBe($shipped)
            ->and(SettingsUpgrades::apply('entries', 'cards', $once['settings'])['applied'])->toBe([]);
    });
});

describe('migration', function () {
    it('moves every stored Content preset of the card variant to standard, settings and all, and only those', function () {
        $card = ['handle' => 'card', 'name' => 'Card', 'variant' => 'card', 'settings' => ['nodes' => ['image' => ['style' => ['objectFit' => 'cover']]]]];
        $left = ['handle' => 'image-left', 'name' => 'Image Left', 'variant' => 'standard', 'settings' => ['nodes' => []]];

        $hidden = ['handle' => 'mine', 'name' => 'Mine', 'variant' => 'card', 'settings' => ['nodes' => ['image' => ['style' => ['objectFit' => 'cover', 'visibility' => 'hidden']]]]];

        expect(LibraryPresets::foldedCards(['94f48ee7' => $card, 'eb9db9db' => $left, 'broken' => 'x']))->toBe(['94f48ee7' => ['variant' => 'standard'] + $card])
            ->and(LibraryPresets::foldedCards(null))->toBe([])
            // standard guards the image column, so a hidden image hides its column there
            ->and(LibraryPresets::foldedCards(['x' => $hidden])['x']['settings']['nodes'])->toBe(['image' => ['style' => ['objectFit' => 'cover']], 'imageCol' => ['style' => ['visibility' => 'hidden']]]);
        foreach (array_keys($card['settings']['nodes']) as $id) {
            expect(fl_mf_library()->get('content')->nodeIds('standard'))->toContain($id);
        }
    });

    it('runs as the 2.14.0 migration, which the plugin declares, and refuses to go down', function () {
        $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261116_001700_fl_library_presets.php');

        expect(LibraryPresets::SCHEMA_VERSION)->toBe('2.14.0')
            ->and(preg_match("/public string \\\$schemaVersion = '([0-9.]+)';/", $plugin, $declared))->toBe(1)
            ->and(version_compare($declared[1], '2.14.0', '>='))->toBeTrue()
            ->and(is_subclass_of(LibraryPresets::class, Migration::class))->toBeTrue()
            ->and(LibraryPresets::configPending('2.13.0'))->toBeTrue()
            ->and(LibraryPresets::configPending('2.14.0'))->toBeFalse()
            ->and(preg_match('/public function safeDown\(\): bool\s*\{.*?return false;\s*\}/s', $source))->toBe(1)
            ->and($source)->toContain('pre-library-presets');
    });
});

describe('import', function () {
    it('drops the pagination of an Entries preset exported with it and says so', function () {
        $h = Harness::real();
        $report = $h->manager()->import([
            ['component' => 'entries', 'variant' => 'cards', 'handle' => 'old', 'name' => 'Old', 'settings' => ['nodes' => ['loadMoreRow' => ['style' => ['textAlign' => 'center', 'marginTop' => '10']], 'pages' => ['style' => ['gap' => 'md']], 'next' => []]]],
        ]);
        $old = array_values(array_filter($h->manager()->all('entries'), static fn ($preset): bool => $preset->handle === 'old'))[0];

        expect($report->ok())->toBeTrue()
            ->and(array_column($report->items()[0]['warnings'] ?? [], 'code'))->toBe([PresetManager::W_NODES_REMOVED])
            ->and(array_keys($old->settings['nodes']))->toBe(['loadMoreRow']);
    });

    it('imports a Content preset exported on the card variant as a standard one and says so', function () {
        $h = Harness::real();
        $report = $h->manager()->import([
            ['component' => 'content', 'variant' => 'card', 'handle' => 'old', 'name' => 'Old', 'settings' => ['nodes' => ['image' => ['style' => ['objectFit' => 'cover']]]]],
        ]);
        $old = array_values(array_filter($h->manager()->all('content'), static fn ($preset): bool => $preset->handle === 'old'))[0];

        expect($report->ok())->toBeTrue()
            ->and(array_column($report->items()[0]['warnings'] ?? [], 'code'))->toBe([PresetManager::W_VARIANT_FOLDED])
            ->and($old->variant)->toBe('standard')
            ->and($old->settings['nodes'])->toBe(['image' => ['style' => ['objectFit' => 'cover']]]);
    });
});
