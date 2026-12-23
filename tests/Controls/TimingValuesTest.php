<?php

use celo4ever\fieldslibrary\brand\BrandTiming;
use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;

// The values that follow the Brand's timing (brand\BrandTiming, the motion standard's §3 tokens): a transition's
// duration and curve and a motion's curve may name a token instead of a number, so a site that changes its timing
// changes every preset that names it. The numbers stay, so a stored preset compiles as before.

// Pre:  none
// Post: returns the real registry built from src/controls
function fl_tmv_registry(): Registry
{
    static $registry = null;

    return $registry ??= RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls'), TokenSets::defaults());
}

// Pre:  $group is a registry group
// Post: returns its values
function fl_tmv_values(string $group): array
{
    return array_column(fl_tmv_registry()->group($group)['values'], 'value');
}

// Pre:  $group is a registry group
// Post: returns its value => class
function fl_tmv_classes(string $group): array
{
    return array_column(fl_tmv_registry()->group($group)['values'], 'class', 'value');
}

it('names the Brand\'s durations and curves, each class one its group reads back', function () {
    $duration = fl_tmv_classes('transitionDuration');
    $ease = fl_tmv_classes('transitionEase');
    $motion = fl_tmv_classes('motionEase');

    expect(array_intersect_key($duration, array_flip(['fast', 'base', 'slow'])))->toBe([
        'fast' => 'motion-safe:duration-[var(--fl-duration-fast)]',
        'base' => 'motion-safe:duration-[var(--fl-duration-base)]',
        'slow' => 'motion-safe:duration-[var(--fl-duration-slow)]',
    ])
        ->and(array_intersect_key($ease, array_flip(['brand-out', 'brand-in-out'])))->toBe([
            'brand-out' => 'ease-[var(--fl-ease-out)]',
            'brand-in-out' => 'ease-[var(--fl-ease-in-out)]',
        ])
        ->and(array_intersect_key($motion, array_flip(['brand-out', 'brand-in-out'])))->toBe([
            'brand-out' => '[--fl-motion-ease:var(--fl-ease-out)]',
            'brand-in-out' => '[--fl-motion-ease:var(--fl-ease-in-out)]',
        ]);
    foreach (['transitionDuration' => $duration, 'transitionEase' => $ease, 'motionEase' => $motion] as $group => $classes) {
        foreach ($classes as $class) {
            expect(preg_match('/' . fl_tmv_registry()->group($group)['match'] . '/', $class))->toBe(1, "{$group} {$class}");
        }
    }
});

it('keeps every number and curve a stored preset holds', function () {
    expect(fl_tmv_values('transitionDuration'))->toContain('75', '100', '150', '200', '300', '500', '700', '1000')
        ->and(fl_tmv_values('transitionEase'))->toContain('linear', 'in', 'out', 'in-out')
        ->and(fl_tmv_values('motionEase'))->toContain('linear', 'out', 'in-out', 'spring', 'overshoot')
        ->and((new Compiler(fl_tmv_registry()))->compileNode(['style' => ['transition' => 'colors', 'transitionDuration' => '200', 'transitionEase' => 'out']]))
        ->toBe('motion-safe:transition-colors motion-safe:duration-200 ease-out');
});

it('staggers by the Brand\'s step and the standard\'s 50, 60 and 80 ms beside the steps stored presets hold', function () {
    $css = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/css/motion.css');

    expect(fl_tmv_classes('motionStagger'))->toBe([
        'brand' => 'fl-motion-stagger-brand', '50' => 'fl-motion-stagger-50', '60' => 'fl-motion-stagger-60', '80' => 'fl-motion-stagger-80',
        '100' => 'fl-motion-stagger-100', '150' => 'fl-motion-stagger-150', '200' => 'fl-motion-stagger-200', '300' => 'fl-motion-stagger-300',
    ]);
    // fields-library/brand/motion reports the steps from BrandTiming (BrandMotionReport); Brand is its stagger token.
    expect(array_slice(array_keys(fl_tmv_classes('motionStagger')), 1))->toBe(BrandTiming::STAGGER_STEPS)
        ->and($css)->toContain('.fl-motion-stagger-brand { --fl-motion-step: var(--fl-stagger); }');
    foreach (fl_tmv_classes('motionStagger') as $value => $class) {
        expect($css)->toContain($value === 'brand' ? ".{$class} { --fl-motion-step: var(--fl-stagger); }" : ".{$class} { --fl-motion-step: {$value}ms; }")
            ->and(preg_match('/' . fl_tmv_registry()->group('motionStagger')['match'] . '/', $class))->toBe(1);
    }
});

it('gives a transition the motions\' overshoot curve, so what an opening panel holds settles past its place and back', function () {
    preg_match('/cubic-bezier\([^)]+\)/', fl_tmv_classes('motionEase')['overshoot'], $curve);
    $classes = explode(' ', (new Compiler(fl_tmv_registry()))->compileNode(['style' => [
        'transition' => 'transform', 'transitionDuration' => 'base', 'transitionEase' => ['base' => 'overshoot', 'closed' => 'brand-out'],
    ]]));

    expect(fl_tmv_classes('transitionEase')['overshoot'] ?? null)->toBe("ease-[{$curve[0]}]")
        ->and($classes)->toContain('ease-[cubic-bezier(0.34,1.56,0.64,1)]', 'not-data-fl-open:ease-[var(--fl-ease-out)]');
});

it('gives a transition its own duration and curve while closed, so a popup opens at base and closes at fast', function () {
    $classes = explode(' ', (new Compiler(fl_tmv_registry()))->compileNode(['style' => [
        'transition' => 'opacity', 'transitionDuration' => ['base' => 'base', 'closed' => 'fast'], 'transitionEase' => ['base' => 'brand-out', 'closed' => 'brand-in-out'],
    ]]));

    expect(fl_tmv_registry()->group('transitionDuration')['states'])->toBe(['closed'])
        ->and(fl_tmv_registry()->group('transitionEase')['states'])->toBe(['closed'])
        ->and($classes)->toContain('motion-safe:duration-[var(--fl-duration-base)]', 'not-data-fl-open:motion-safe:duration-[var(--fl-duration-fast)]', 'ease-[var(--fl-ease-out)]', 'not-data-fl-open:ease-[var(--fl-ease-in-out)]');
});
