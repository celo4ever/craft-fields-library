<?php

use celo4ever\fieldslibrary\manifest\fragments\MarqueeControlFragment;
use celo4ever\fieldslibrary\migrations\m261124_002100_fl_marquee_control as MarqueeControl;
use celo4ever\fieldslibrary\presets\MarqueeControlUpgrade;

// The 2.18.0 marquee control (resources/runtime/HOOKS.md §14): a stored preset of a moving variant takes the pause
// control's starting look, applied once by m261124_002100_fl_marquee_control.

// Pre:  $component/$handle is a shipped preset
// Post: returns its settings as 2.18.0 shipped them, frozen for the 2.19.0 upgrade's tests (TemplateLooksUpgradeTest)
function fl_mq_shipped(string $component, string $handle): array
{
    return json_decode((string) file_get_contents(dirname(__DIR__) . "/fixtures/presets-2.18.0/{$component}/{$handle}.json"), true, 512, JSON_THROW_ON_ERROR)['settings'];
}

it('turns each moving shipped preset of 2.17.0, the same without its control, into its 2.18.0 file', function () {
    foreach ([['brands', 'scroll', 'scroll'], ['testimonials', 'scroll', 'scroll'], ['testimonials', 'vertical', 'vertical-columns']] as [$component, $variant, $handle]) {
        $shipped = fl_mq_shipped($component, $handle);
        $before = $shipped;
        unset($before['nodes'][MarqueeControlUpgrade::NODE]);

        expect(MarqueeControlUpgrade::upgradeSettings($component, $variant, $before))->toEqual($shipped, "{$component}/{$handle}")
            ->and($shipped['nodes'][MarqueeControlUpgrade::NODE])->toBe(MarqueeControlUpgrade::VALUES);
    }
});

it('leaves a preset that holds the control as it is, and every variant that does not move', function () {
    $own = ['nodes' => [MarqueeControlUpgrade::NODE => ['style' => ['bgColor' => 'primary-500']]]];

    expect(MarqueeControlUpgrade::upgradeSettings('brands', 'scroll', $own))->toBeNull()
        ->and(MarqueeControlUpgrade::upgradeSettings('brands', 'row', ['nodes' => []]))->toBeNull()
        ->and(MarqueeControlUpgrade::upgradeSettings('testimonials', 'grid', ['nodes' => []]))->toBeNull()
        ->and(MarqueeControlUpgrade::upgradeSettings('carousel', 'default', ['nodes' => []]))->toBeNull()
        ->and(MarqueeControlUpgrade::upgradeSettings('testimonials', 'vertical', ['nodes' => []])['nodes'])->toBe([MarqueeControlUpgrade::NODE => MarqueeControlUpgrade::VALUES]);
});

it('gives a stored preset the look a new preset started with, which a new one still starts with at the motion standard\'s timing, and runs as the 2.18.0 migration, which the plugin declares, refusing to go down', function () {
    $initial = null;
    foreach (MarqueeControlFragment::expand('marquee', MarqueeControlFragment::params())['nodes'] as $node) {
        $initial = $node['id'] === MarqueeControlUpgrade::NODE ? $node['initial'] : $initial;
    }

    $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
    $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/migrations/m261124_002100_fl_marquee_control.php');

    // The control's transition takes the Brand's timing since 1.10.0, a shipped design change no upgrade makes.
    expect(array_intersect_key($initial['style'], MarqueeControlUpgrade::VALUES['style']))->toEqual(array_replace(MarqueeControlUpgrade::VALUES['style'], ['transition' => 'auto', 'transitionDuration' => 'fast']))
        ->and($initial['style']['transitionEase'])->toBe('brand-out')
        ->and(MarqueeControl::SCHEMA_VERSION)->toBe('2.18.0')
        ->and(preg_match("/public string \\\$schemaVersion = '([0-9.]+)';/", $plugin, $declared))->toBe(1)
        ->and(version_compare($declared[1], '2.18.0', '>='))->toBeTrue()
        ->and(preg_match('/public function safeDown\(\): bool\s*\{.*?return false;\s*\}/s', $source))->toBe(1)
        ->and($source)->toContain('pre-marquee-control');
});
