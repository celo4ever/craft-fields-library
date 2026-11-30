<?php

use celo4ever\fieldslibrary\migrations\m261019_000300_fl_hover_model as HoverModel;
use celo4ever\fieldslibrary\migrations\m261019_000400_fl_node_visibility as NodeVisibility;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\ContentSubtitleUpgrade;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\presets\TemplateValuesUpgrade;
use celo4ever\fieldslibrary\presets\VisibilityUpgrade;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once dirname(__DIR__) . '/Manifest/support.php';

// The P8 node visibility upgrade (docs/specs/P8-VISIBILITY.md): VisibilityUpgrade, the DB-free parts of its
// migration and the import of a preset exported before P8. GoldenTest pins that the upgraded shipped
// presets render the HTML they rendered before.

describe('GATES', function () {
    it('names, for every gate, nodes of its component variant and toggles the manifests no longer declare', function () {
        $library = fl_mf_library();
        foreach (VisibilityUpgrade::GATES as $component => $variants) {
            $definition = $library->get($component);
            expect($definition)->not->toBeNull($component);
            foreach ($variants as $variant => $gates) {
                // the frozen map predates 2.4.0, whose Content has no subtitle, 2.6.0, which dropped the footer
                // newsletter and the featured link row (SettingsUpgrades drops those nodes again), and 2.14.0, which
                // folded Content's card variant into standard (SettingsUpgrades::variant())
                $dropped = [...($component === ContentSubtitleUpgrade::COMPONENT ? [ContentSubtitleUpgrade::NODE] : []), ...TemplateValuesUpgrade::dropped($component, $variant)];
                foreach ($gates as $gate => $ids) {
                    expect(array_diff($ids, $definition->nodeIds(SettingsUpgrades::variant($component, $variant)), $dropped))->toBe([], "{$component}/{$variant}.{$gate}")
                        ->and(array_key_exists($gate, $definition->toggles()))->toBeFalse("{$component}: {$gate} is still a toggle");
                }
            }
        }
    });

    it('lists the gates of a component once, across its variants', function () {
        expect(VisibilityUpgrade::gateNames('entries'))->toBe(['heading', 'image', 'meta', 'description', 'button', 'loadMore', 'featuredImage', 'sectionCta'])
            ->and(VisibilityUpgrade::gateNames('nav'))->toBe([])
            ->and(VisibilityUpgrade::gateNames('nope'))->toBe([]);
    });
});

describe('upgradeSettings', function () {
    it('hides the nodes of every gate that was off in the preset variant and drops every gate', function () {
        $settings = [
            'nodes' => ['button' => ['style' => ['textColor' => 'white'], 'ref' => 'x'], 'title' => ['style' => ['fontWeight' => 'bold']]],
            'toggles' => ['heading' => true, 'icon' => false, 'button' => false],
            'options' => [],
        ];

        expect(VisibilityUpgrade::upgradeSettings('columns', 'default', $settings))->toBe([
            'nodes' => [
                'button' => ['style' => ['textColor' => 'white', 'visibility' => 'hidden'], 'ref' => 'x'],
                'title' => ['style' => ['fontWeight' => 'bold']],
                'icon' => ['style' => ['visibility' => 'hidden']],
            ],
            'toggles' => [],
            'options' => [],
        ]);
    });

    it('hides every node a shared gate hid in the variant, and only drops a gate the variant has no node for', function () {
        $featured = VisibilityUpgrade::upgradeSettings('entries', 'featured', ['nodes' => [], 'toggles' => ['meta' => false, 'button' => false, 'loadMore' => false]]);
        $list = VisibilityUpgrade::upgradeSettings('feature', 'list', ['nodes' => [], 'toggles' => ['button' => false, 'link' => true]]);

        expect(array_keys($featured['nodes']))->toBe(['featuredLabel', 'meta', 'featuredButton', 'button', 'loadMoreRow'])
            ->and($list)->toBe(['nodes' => [], 'toggles' => []]);
    });

    it('keeps the behaviour toggles, and returns null without a gate', function () {
        $nav = ['nodes' => [], 'toggles' => ['sticky' => true, 'ctaMobile' => false]];
        $carousel = ['nodes' => [], 'toggles' => ['dots' => false, 'heading' => false]];

        expect(VisibilityUpgrade::upgradeSettings('nav', 'start', $nav))->toBeNull()
            ->and(VisibilityUpgrade::needsUpgrade('nav', $nav))->toBeFalse()
            ->and(VisibilityUpgrade::upgradeSettings('carousel', 'default', $carousel))->toBe(['nodes' => ['heading' => ['style' => ['visibility' => 'hidden']]], 'toggles' => ['dots' => false]])
            ->and(VisibilityUpgrade::upgradeSettings('carousel', 'default', ['toggles' => ['dots' => false]]))->toBeNull();
    });

    it('is idempotent', function () {
        $once = VisibilityUpgrade::upgradeSettings('hero', 'default', ['nodes' => [], 'toggles' => ['description' => false, 'buttons' => true, 'image' => false]]);

        expect($once)->toBe(['nodes' => ['heading.description' => ['style' => ['visibility' => 'hidden']], 'imageCol' => ['style' => ['visibility' => 'hidden']]], 'toggles' => []])
            ->and(VisibilityUpgrade::upgradeSettings('hero', 'default', $once))->toBeNull();
    });

    it('leaves no gate in the shipped presets', function () {
        foreach (glob(dirname(__DIR__, 2) . '/src/components/*/presets/*.json') as $file) {
            $preset = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            expect(VisibilityUpgrade::needsUpgrade($preset['component'], $preset['settings']))->toBeFalse(basename(dirname($file, 2)) . '/' . basename($file));
        }
    });
});

describe('migration', function () {
    it('rewrites Project Config only while the project config files are below 2.3.0', function () {
        expect(NodeVisibility::SCHEMA_VERSION)->toBe('2.3.0')
            ->and(NodeVisibility::configPending(null))->toBeTrue()
            ->and(NodeVisibility::configPending('2.2.0'))->toBeTrue()
            ->and(NodeVisibility::configPending('2.3.0'))->toBeFalse()
            ->and(HoverModel::configPending('2.2.0'))->toBeFalse()
            ->and(ConfigRewrite::pending('2.10.0', '2.3.0'))->toBeFalse();
    });
});

describe('import', function () {
    it('upgrades a preset exported before P8 and says so', function () {
        $h = Harness::real();
        $report = $h->manager()->import([
            ['component' => 'columns', 'variant' => 'default', 'handle' => 'old', 'name' => 'Old', 'settings' => ['toggles' => ['heading' => true, 'icon' => false, 'button' => true]]],
            ['component' => 'columns', 'variant' => 'default', 'handle' => 'new', 'name' => 'New', 'settings' => ['nodes' => ['icon' => ['style' => ['visibility' => ['md' => 'hidden']]]]]],
        ]);

        $old = array_values(array_filter($h->manager()->all('columns'), static fn ($preset): bool => $preset->handle === 'old'))[0];

        expect($report->ok())->toBeTrue()
            ->and(array_column($report->items()[0]['warnings'] ?? [], 'code'))->toBe([PresetManager::W_VISIBILITY_UPGRADED])
            ->and($report->items()[1]['warnings'] ?? [])->toBe([])
            ->and($old->settings['nodes'])->toBe(['icon' => ['style' => ['visibility' => 'hidden']]])
            ->and($old->settings['toggles'])->toBe([]);
    });
});
