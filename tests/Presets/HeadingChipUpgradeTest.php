<?php

use celo4ever\fieldslibrary\presets\HeadingChipUpgrade;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;

require_once dirname(__DIR__) . '/Manifest/support.php';

// The 2.17.0 heading chip (HeadingChipUpgrade): a stored preset that predates the chip's icon, or a heading that drew
// no chip or subtitle, takes what the 2.17.0 shipped presets give; only the 2.17.0 migration applies it.

it('gives a stored chip its icon and the gap that sets it from the text, and keeps the rest', function () {
    $settings = ['nodes' => ['heading.chip' => ['style' => ['textColor' => 'ink-accent']], 'heading.title' => ['style' => ['textStyle' => 'h2']]], 'toggles' => []];

    expect(HeadingChipUpgrade::upgradeSettings('section', $settings))->toBe(['nodes' => [
        'heading.chip' => ['style' => ['textColor' => 'ink-accent', 'gap' => '1.5']],
        'heading.title' => ['style' => ['textStyle' => 'h2']],
        'heading.chipIcon' => ['style' => ['imageWidth' => '3.5', 'imageHeight' => '3.5']],
    ], 'toggles' => []]);
});

it('gives a heading that drew no chip the library\'s chip look, Hero carousel\'s on its slides, and Content Hero\'s subtitle', function () {
    $hero = HeadingChipUpgrade::upgradeSettings('hero', ['nodes' => []]);
    $carousel = HeadingChipUpgrade::upgradeSettings('hero-carousel', ['nodes' => []]);
    $content = HeadingChipUpgrade::upgradeSettings('content', ['nodes' => ['heading.subtitle' => ['style' => ['textColor' => 'ink']]]]);

    expect($hero['nodes']['heading.chip']['style'])->toMatchArray(['textStyle' => 'caption', 'textColor' => 'ink-accent', 'gap' => '1.5', 'marginBottom' => '3'])
        ->and($carousel['nodes']['heading.chip']['style']['textColor'])->toBe('white')
        ->and($content['nodes']['heading.subtitle'])->toBe(['style' => ['textColor' => 'ink']])
        ->and(HeadingChipUpgrade::upgradeSettings('content', ['nodes' => []])['nodes']['heading.subtitle']['style']['textStyle'])->toBe('body-lg');
});

it('takes the palette only for a light card\'s neutral description, reading its base value, and keeps the ink tokens otherwise', function () {
    $chip = static fn (mixed $description): string => HeadingChipUpgrade::upgradeSettings('content', ['nodes' => ['heading.description' => ['style' => ['textColor' => $description]]]])['nodes']['heading.chip']['style']['textColor'];
    $subtitle = static fn (mixed $description): string => HeadingChipUpgrade::upgradeSettings('content', ['nodes' => ['heading.description' => ['style' => ['textColor' => $description]]]])['nodes']['heading.subtitle']['style']['textColor'];

    expect($chip('neutral-600'))->toBe('primary-600')
        ->and($subtitle('neutral-600'))->toBe('neutral-600')
        ->and($chip(['base' => 'neutral-600', 'md' => 'neutral-700']))->toBe('primary-600')
        ->and($subtitle(['base' => 'neutral-600', 'md' => 'neutral-700']))->toBe('neutral-600')
        ->and($chip('white'))->toBe('ink-accent')
        ->and($chip('white/75'))->toBe('ink-accent')
        ->and($chip('navy-bg'))->toBe('ink-accent')
        ->and($subtitle('white'))->toBe('ink-muted')
        ->and($chip('ink-body'))->toBe('ink-accent');
});

it('leaves a preset that sets them all, and components without a chip, alone', function () {
    $done = HeadingChipUpgrade::upgradeSettings('cta', ['nodes' => []]);

    expect(HeadingChipUpgrade::upgradeSettings('cta', $done))->toBeNull()
        ->and(HeadingChipUpgrade::upgradeSettings('form', ['nodes' => []]))->toBeNull()
        ->and(HeadingChipUpgrade::upgradeSettings('nav', ['nodes' => []]))->toBeNull();
});

it('names components whose every variant with a heading holds the chip and its icon, and every shipped preset of them holds what it gives', function () {
    $headless = [];
    foreach (HeadingChipUpgrade::COMPONENTS as $component) {
        $definition = fl_mf_library()->get($component);
        $headed = [];
        foreach ($definition->variantNames() as $variant) {
            if (array_filter($definition->nodeIds($variant), static fn (string $id): bool => $id === 'heading' || str_starts_with($id, 'heading.')) === []) {
                $headless[] = "{$component}/{$variant}";
                continue;
            }
            $headed[] = $variant;
            expect($definition->node($variant, 'heading.chipIcon'))->not->toBeNull("{$component}/{$variant}");
        }
        foreach (glob(dirname(__DIR__, 2) . "/src/components/{$component}/presets/*.json") as $file) {
            $preset = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            if (in_array($preset['variant'], $headed, true)) {
                expect(HeadingChipUpgrade::upgradeSettings($component, $preset['settings']))->toBeNull("{$component}/" . basename($file));
            }
        }
    }

    // The Section's cursor label has no heading; it came after 2.17.0, so no preset of it is old enough to be upgraded.
    expect($headless)->toBe(['section/cursor']);
});

it('is not a settings upgrade: a later rewrite or import leaves a chip without an icon as it is', function () {
    $settings = ['nodes' => ['heading.chip' => ['style' => ['textColor' => 'ink-accent']]]];

    expect(SettingsUpgrades::apply('section', 'default', $settings)['settings']['nodes'])->not->toHaveKey('heading.chipIcon');
});
