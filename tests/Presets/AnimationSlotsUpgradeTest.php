<?php

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\migrations\m261126_002700_fl_animation_slots as AnimationSlots;
use celo4ever\fieldslibrary\presets\AnimationSlotsUpgrade;
use celo4ever\fieldslibrary\presets\SettingsUpgrades;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/Render/support.php';
require_once __DIR__ . '/Support/surface-contract.php';

// The 2.24.0 animation slots (docs/specs/ANIMATIONS.md): a stored preset of a variant with an image slot that takes an
// animation gets the slot's capsule and pause control with their starting values, and the slot's box a place for the
// control, so an animation draws in it as in a new preset; applied once by m261126_002700_fl_animation_slots.

// Pre:  none
// Post: returns the shipped presets of the components with an animation slot, '<component>/<handle>' => [variant, settings]
function fl_as_shipped(): array
{
    $presets = [];
    foreach (array_keys(AnimationSlotsUpgrade::SLOTS) as $component) {
        foreach (glob(dirname(__DIR__, 2) . "/src/components/{$component}/presets/*.json") ?: [] as $file) {
            $preset = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $presets["{$component}/{$preset['handle']}"] = [$preset['variant'], $preset['settings']];
        }
    }

    return $presets;
}

it('gives a preset that lacks a slot\'s nodes all four, after its other nodes, and the slot\'s box a place', function () {
    $settings = ['nodes' => ['image' => ['style' => ['imageWidth' => '14']]]];
    $upgraded = AnimationSlotsUpgrade::upgradeSettings('feature', 'grid', $settings);

    expect(array_keys($upgraded['nodes']))->toBe(['image', 'image.animation', 'image.animation.pause', 'image.animation.pauseIcon', 'image.animation.playIcon'])
        ->and($upgraded['nodes']['image']['style'])->toBe(['position' => 'relative', 'imageWidth' => '14'])
        ->and($upgraded['nodes']['image.animation.pause'])->toBe(AnimationSlotsUpgrade::NODES['animation.pause']);
});

it('keeps a box that places itself, leaves a preset that holds the nodes, and every other variant alone', function () {
    $absolute = ['nodes' => ['image' => ['style' => ['position' => 'absolute']]]];
    $held = AnimationSlotsUpgrade::upgradeSettings('hero', 'default', ['nodes' => []]);

    expect(AnimationSlotsUpgrade::upgradeSettings('hero', 'default', $absolute)['nodes']['image']['style'])->toBe(['position' => 'absolute'])
        ->and(AnimationSlotsUpgrade::upgradeSettings('hero', 'default', $held))->toBeNull()
        ->and(AnimationSlotsUpgrade::upgradeSettings('tabs', 'default', ['nodes' => []])['nodes'])->toHaveKey('media.animation.pause')
        ->and(AnimationSlotsUpgrade::upgradeSettings('feature', 'list', ['nodes' => []]))->toBeNull()
        ->and(AnimationSlotsUpgrade::upgradeSettings('section', 'default', ['nodes' => []]))->toBeNull();
});

it('turns each shipped preset of 2.23.0, the same without its animation nodes, into its 2.24.0 file', function () {
    $checked = 0;
    foreach (fl_as_shipped() as $key => [$variant, $shipped]) {
        $component = explode('/', $key)[0];
        $slots = AnimationSlotsUpgrade::SLOTS[$component][$variant] ?? [];
        if ($slots === []) {
            continue;
        }
        $before = $shipped;
        foreach ($slots as $slot) {
            foreach (array_keys(AnimationSlotsUpgrade::NODES) as $suffix) {
                unset($before['nodes']["{$slot}.{$suffix}"]);
            }
        }
        // The pause control's focus ring since then is a shipped design change, which no upgrade makes (fl_sc_apply()).
        $upgraded = fl_sc_apply($component, explode('/', $key)[1], AnimationSlotsUpgrade::upgradeSettings($component, $variant, $before));
        ksort($upgraded['nodes']);
        $expected = $shipped['nodes'];
        ksort($expected);

        expect(array_map(static fn (array $node): array => $node['style'] ?? [], $upgraded['nodes']))->toEqualCanonicalizing(array_map(static fn (array $node): array => $node['style'] ?? [], $expected), $key)
            ->and(AnimationSlotsUpgrade::upgradeSettings($component, $variant, $shipped))->toBeNull($key);
        $checked++;
    }
    expect($checked)->toBe(22);
});

it('gives a stored preset what a new preset starts with, and runs as the 2.24.0 migration, which the plugin declares, refusing to go down', function () {
    $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
    $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261126_002700_fl_animation_slots.php');
    foreach (AnimationSlotsUpgrade::SLOTS as $component => $variants) {
        foreach ($variants as $variant => $slots) {
            $initial = RenderHarness::library()->get($component)?->initialSettings($variant)['nodes'];
            foreach ($slots as $slot) {
                foreach (AnimationSlotsUpgrade::NODES as $suffix => $values) {
                    // The pause control's transition takes the Brand's timing since 1.10.0, and its focus the ring every
                    // focusable element starts with in place of a box-shadow ring, the media ring over the scene since
                    // 1.12.0: shipped design changes no upgrade makes.
                    if ($suffix === 'animation.pause') {
                        unset($values['style']['boxShadow']);
                        $ring = array_map(static fn (string $value): array => ['focus' => $value], Registry::MEDIA_RING['outside']);
                        $values['style'] = array_replace($values['style'], ['transition' => 'auto', 'transitionDuration' => 'fast', 'transitionEase' => 'brand-out'], $ring);
                    }
                    expect($initial["{$slot}.{$suffix}"] ?? null)->toEqual($values, "{$component}/{$variant}/{$slot}.{$suffix}");
                }
            }
        }
    }

    expect(AnimationSlots::SCHEMA_VERSION)->toBe('2.24.0')
        ->and(SettingsUpgrades::SINCE['2.24.0'])->toBe([SettingsUpgrades::ANIMATION_SLOTS])
        ->and(preg_match("/public string \\\$schemaVersion = '([0-9.]+)';/", $plugin, $declared))->toBe(1)
        ->and(version_compare($declared[1], '2.24.0', '>='))->toBeTrue()
        ->and(preg_match('/public function safeDown\(\): bool\s*\{.*?return false;\s*\}/s', $source))->toBe(1)
        ->and($source)->toContain('pre-animation-slots');
});
