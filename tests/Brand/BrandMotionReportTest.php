<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandMotionReport;
use celo4ever\fieldslibrary\brand\BrandMotions;

// What fields-library/brand/motion prints (brand\BrandMotionReport, format fields-library-brand-motion@1): the Brand's
// timing under the motion standard's kebab names, its motions with their class and resolved timing, and what reduced
// motion does. A script reads it, so its keys are added and never renamed.

it('names the timing tokens by the standard\'s kebab names, never the Brand\'s stored keys', function () {
    $report = BrandMotionReport::of(BrandModel::defaults(), '1.10.0');

    expect(array_keys($report))->toBe(['format', 'plugin', 'timing', 'staggerSteps', 'motions', 'pageTransitions', 'system', 'systemValues', 'reducedMotion'])
        ->and($report['format'])->toBe('fields-library-brand-motion@1')
        ->and($report['plugin'])->toBe('1.10.0')
        ->and(array_keys($report['timing']))->toBe(['fast', 'base', 'slow', 'page', 'ease-out', 'ease-in-out', 'stagger', 'stagger-span'])
        ->and($report['timing']['fast'])->toBe(['ms' => 120, 'variable' => '--fl-duration-fast', 'set' => false])
        ->and($report['timing']['ease-out'])->toBe(['curve' => 'cubic-bezier(0.22, 1, 0.36, 1)', 'variable' => '--fl-ease-out', 'set' => false])
        ->and($report['timing']['stagger-span'])->toBe(['ms' => 400, 'variable' => '--fl-stagger-span', 'set' => false])
        ->and($report['staggerSteps'])->toBe([50, 60, 80, 100, 150, 200, 300])
        ->and($report['reducedMotion'])->toBe(['transitions' => 'none', 'motions' => 'none', 'hoverAnimations' => 'none', 'loops' => 'paused', 'marquees' => 'paused', 'scenes' => 'paused', 'carousels' => 'stopped', 'anchorScroll' => 'jump', 'pageTransitions' => 'none', 'motionSystem' => 'none', 'scrollPace' => 'native']);
});

it('says whether the Brand turns the page transitions on, and at which duration and curve', function () {
    $model = BrandModel::defaults();
    $model['pageTransition'] = true;
    $model['timing']['page'] = 250;

    expect(BrandMotionReport::of(BrandModel::defaults(), '1.10.0')['pageTransitions'])->toBe(['on' => false, 'duration' => ['ms' => 300, 'token' => 'page'], 'easing' => ['curve' => 'cubic-bezier(0.22, 1, 0.36, 1)', 'token' => 'ease-out']])
        ->and(BrandMotionReport::of($model, '1.10.0')['pageTransitions'])->toBe(['on' => true, 'duration' => ['ms' => 250, 'token' => 'page'], 'easing' => ['curve' => 'cubic-bezier(0.22, 1, 0.36, 1)', 'token' => 'ease-out']])
        ->and(BrandMotionReport::of($model, '1.10.0')['timing']['page'])->toBe(['ms' => 250, 'variable' => '--fl-duration-page', 'set' => true]);
});

it('reports each motion\'s class, source and resolved timing, a token by its standard name', function () {
    $model = BrandModel::defaults();
    $model['timing'] = array_replace($model['timing'], ['slow' => 600, 'easeOut' => 'cubic-bezier(0.2, 0, 0, 1)']);
    $model['motions'][1] = array_replace($model['motions'][1], ['duration' => 'base', 'easing' => 'brand-in-out']);
    $model['motions'][] = ['slug' => 'glow', 'name' => 'Glow', 'keyframes' => BrandMotions::parse('from { opacity: .6 } to { opacity: 1 }'), 'duration' => 1200, 'easing' => 'ease-in-out', 'iterations' => 'infinite'];
    $motions = array_column(BrandMotionReport::of($model, '1.10.0')['motions'], null, 'slug');

    expect($motions['fade-in'])->toBe(['slug' => 'fade-in', 'name' => 'Fade in', 'class' => 'entrance', 'source' => 'library', 'duration' => ['ms' => 600, 'token' => 'slow'], 'easing' => ['curve' => 'cubic-bezier(0.2, 0, 0, 1)', 'token' => 'ease-out'], 'iterations' => 1, 'totalMs' => 600])
        ->and($motions['rise'])->toMatchArray(['class' => 'entrance', 'source' => 'changed', 'duration' => ['ms' => 220, 'token' => 'base'], 'easing' => ['curve' => 'cubic-bezier(0.65, 0, 0.35, 1)', 'token' => 'ease-in-out'], 'totalMs' => 220])
        ->and($motions['pulse'])->toMatchArray(['class' => 'loop', 'iterations' => 3, 'totalMs' => 4800])
        ->and($motions['typing']['class'])->toBe('stepped')
        ->and($motions['glow'])->toMatchArray(['class' => 'own', 'source' => 'own', 'iterations' => 'infinite', 'totalMs' => null])
        ->and(BrandMotionReport::of($model, '1.10.0')['timing']['slow'])->toBe(['ms' => 600, 'variable' => '--fl-duration-slow', 'set' => true]);
});

it('prints the default Brand\'s report byte for byte as pinned', function () {
    $json = json_encode(BrandMotionReport::of(BrandModel::defaults(), '1.10.0'), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    $file = dirname(__DIR__) . '/golden/brand-motion.json';
    if (getenv('FL_UPDATE_GOLDENS') === '1') {
        file_put_contents($file, $json);
    }

    expect(is_file($file))->toBeTrue('tests/golden/brand-motion.json is missing: run with FL_UPDATE_GOLDENS=1')
        ->and($json)->toBe((string) file_get_contents($file));
});
