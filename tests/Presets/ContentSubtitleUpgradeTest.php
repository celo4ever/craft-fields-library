<?php

use celo4ever\fieldslibrary\migrations\m261019_000500_fl_content_subtitle as ContentSubtitle;
use celo4ever\fieldslibrary\presets\ContentSubtitleUpgrade;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once dirname(__DIR__) . '/Manifest/support.php';

// The 2.4.0 Content subtitle removal (docs/internal/figma/PLAN.md, I0): ContentSubtitleUpgrade and the DB-free part of its
// migration. Content draws its subtitle again from 2.17.0, so the upgrade left the list every settings rewrite and
// import goes through (SettingsUpgrades), and an exported Content subtitle is kept.

describe('upgradeSettings', function () {
    it('drops the subtitle node of a Content preset and keeps the rest in place', function () {
        $settings = ['nodes' => ['heading.title' => ['style' => ['fontWeight' => 'bold']], 'heading.subtitle' => ['style' => ['visibility' => 'hidden']], 'button' => ['ref' => 'x']], 'toggles' => []];

        expect(ContentSubtitleUpgrade::upgradeSettings('content', $settings))->toBe(['nodes' => ['heading.title' => ['style' => ['fontWeight' => 'bold']], 'button' => ['ref' => 'x']], 'toggles' => []]);
    });

    it('leaves other components, and Content presets without a subtitle, alone', function () {
        $hero = ['nodes' => ['heading.subtitle' => ['style' => ['textAlign' => 'right']]]];

        expect(ContentSubtitleUpgrade::upgradeSettings('hero', $hero))->toBeNull()
            ->and(ContentSubtitleUpgrade::upgradeSettings('content', ['nodes' => ['button' => []]]))->toBeNull()
            ->and(ContentSubtitleUpgrade::upgradeSettings('content', ['toggles' => []]))->toBeNull();
    });

});

describe('SettingsUpgrades', function () {
    it('keeps a Content subtitle, which the manifest draws again from 2.17.0, after the P8 visibility', function () {
        $settings = ['nodes' => ['heading.subtitle' => ['style' => ['visibility' => 'hidden']]], 'toggles' => ['image' => false]];

        expect(fl_mf_library()->get('content')->nodeIds('standard'))->toContain(ContentSubtitleUpgrade::NODE)
            ->and(SettingsUpgrades::apply('content', 'standard', $settings))->toBe([
                'settings' => ['nodes' => ['heading.subtitle' => ['style' => ['visibility' => 'hidden']], 'imageCol' => ['style' => ['visibility' => 'hidden']]], 'toggles' => []],
                'applied' => [SettingsUpgrades::VISIBILITY],
                'unmapped' => [],
            ]);
    });

    it('returns the settings unchanged when no upgrade applies, and is idempotent', function () {
        $settings = ['nodes' => ['imageCol' => ['style' => ['visibility' => 'hidden']]], 'toggles' => []];
        $once = SettingsUpgrades::apply('content', 'standard', ['nodes' => ['heading.subtitle' => []], 'toggles' => ['image' => false]]);

        expect(SettingsUpgrades::apply('hero', 'default', $settings))->toBe(['settings' => $settings, 'applied' => [], 'unmapped' => []])
            ->and(SettingsUpgrades::apply('content', 'standard', $once['settings'])['applied'])->toBe([]);
    });
});

describe('migration', function () {
    it('rewrites Project Config only while the project config files are below 2.4.0', function () {
        expect(ContentSubtitle::SCHEMA_VERSION)->toBe('2.4.0')
            ->and(ContentSubtitle::configPending(null))->toBeTrue()
            ->and(ContentSubtitle::configPending('2.3.0'))->toBeTrue()
            ->and(ContentSubtitle::configPending('2.4.0'))->toBeFalse();
    });
});

describe('import', function () {
    it('keeps the subtitle of a Content preset exported with one, with no warning', function () {
        $h = Harness::real();
        $report = $h->manager()->import([
            ['component' => 'content', 'variant' => 'standard', 'handle' => 'old', 'name' => 'Old', 'settings' => ['nodes' => ['heading.subtitle' => ['style' => ['textColor' => 'ink']], 'button' => ['style' => ['buttonWidth' => 'auto']]]]],
        ]);
        $old = array_values(array_filter($h->manager()->all('content'), static fn ($preset): bool => $preset->handle === 'old'))[0];

        expect($report->ok())->toBeTrue()
            ->and($report->items()[0]['warnings'] ?? [])->toBe([])
            ->and(array_keys($old->settings['nodes']))->toBe(['heading.subtitle', 'button']);
    });
});
