<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\presets\MarqueeLoopUpgrade;

require_once dirname(__DIR__) . '/Manifest/support.php';

// 2.25.0: the seven marquees resources/css/animations.css drew until then, each its keyframes, duration, easing,
// repeats and direction, frozen as their @theme declared them.
const FL_ML_DREW = [
    'logos' => ['keyframes' => 'x', 'duration' => '25s', 'reverse' => false],
    'logos-right' => ['keyframes' => 'x', 'duration' => '25s', 'reverse' => true],
    'testimonials' => ['keyframes' => 'x', 'duration' => '30s', 'reverse' => false],
    'testimonials-reverse' => ['keyframes' => 'x', 'duration' => '30s', 'reverse' => true],
    'scroll-up-1' => ['keyframes' => 'y', 'duration' => '24s', 'reverse' => false],
    'scroll-up-2' => ['keyframes' => 'y', 'duration' => '32s', 'reverse' => false],
    'scroll-up-3' => ['keyframes' => 'y', 'duration' => '28s', 'reverse' => false],
];

it('turns each retired marquee into its loop at the duration and direction it drew with', function () {
    $compiler = new Compiler(fl_mf_registry());
    foreach (FL_ML_DREW as $value => $drew) {
        $upgraded = MarqueeLoopUpgrade::upgradeSettings(['nodes' => ['track' => ['style' => ['animation' => $value, 'willChange' => 'transform']]]]);
        $expected = ['animate-marquee-' . $drew['keyframes'], "[animation-duration:{$drew['duration']}]", 'will-change-transform', ...($drew['reverse'] ? ['[animation-direction:reverse]'] : [])];

        expect(fl_mf_token_set($compiler->compileNode($upgraded['nodes']['track'])))->toBe(fl_mf_token_set(implode(' ', $expected)), $value);
    }
});

it('upgrades each breakpoint that holds a retired marquee, and keeps a duration or direction the node sets itself', function () {
    $upgraded = MarqueeLoopUpgrade::upgradeSettings(['nodes' => [
        'track' => ['style' => ['animation' => ['base' => 'scroll-up-1', 'md' => 'logos-right'], 'animationDuration' => ['md' => '40s']]],
        'col' => ['style' => ['animation' => 'testimonials-reverse', 'animationDirection' => 'normal']],
    ]]);

    expect($upgraded['nodes']['track']['style'])->toBe([
        'animation' => ['base' => 'marquee-y', 'md' => 'marquee-x'],
        'animationDuration' => ['md' => '40s', 'base' => '24s'],
        'animationDirection' => ['md' => 'reverse'],
    ])
        ->and($upgraded['nodes']['col']['style'])->toBe(['animation' => 'marquee-x', 'animationDirection' => 'normal', 'animationDuration' => '30s']);
});

it('leaves a preset with no retired marquee alone, and is idempotent', function () {
    $loop = ['nodes' => ['track' => ['style' => ['animation' => 'marquee-x', 'animationDuration' => '25s']], 'icon' => ['style' => ['animation' => 'spin']]]];

    expect(MarqueeLoopUpgrade::upgradeSettings($loop))->toBeNull()
        ->and(MarqueeLoopUpgrade::upgradeSettings(['nodes' => []]))->toBeNull()
        ->and(MarqueeLoopUpgrade::upgradeSettings(MarqueeLoopUpgrade::upgradeSettings(['nodes' => ['t' => ['style' => ['animation' => 'logos']]]]) ?? []))->toBeNull();
});
