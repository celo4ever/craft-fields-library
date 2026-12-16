<?php

// A node's keyboard looks (KeyboardLooks): the rule the shipped presets and a Figma import share, so a hover look a
// design declares has the same keyboard twin, and a focusable element the same Brand ring, wherever it comes from.

use celo4ever\fieldslibrary\controls\KeyboardLooks;
use celo4ever\fieldslibrary\controls\Registry;

require_once dirname(__DIR__) . '/Manifest/support.php';

it('gives a link its hover on Focus and the Brand ring, in place of a box shadow ring', function () {
    [$style, $refs, $added] = KeyboardLooks::apply(fl_mf_registry(), [
        'textColor' => ['base' => 'ink', 'hover' => 'ink-accent', 'md:hover' => 'ink'],
        'boxShadow' => ['base' => 'sm', 'focus' => 'ring'],
    ], [], ['focusable' => true]);

    expect($style)->toBe([
        'textColor' => ['base' => 'ink', 'hover' => 'ink-accent', 'md:hover' => 'ink', 'focus' => 'ink-accent', 'md:focus' => 'ink'],
        'boxShadow' => 'sm',
        'outlineStyle' => ['focus' => 'solid'],
        'outlineWidth' => ['focus' => 'medium'],
        'outlineInset' => ['focus' => 'out-medium'],
        'outlineColor' => ['focus' => 'ink-accent'],
    ])->and($refs)->toBe([])
        ->and($added)->toBe([
            ['focus', 'textColor', 'ink-accent', 'keyboard.twin'],
            ['md:focus', 'textColor', 'ink', 'keyboard.twin'],
            ['focus', 'outlineStyle', 'solid', 'keyboard.ring'],
            ['focus', 'outlineWidth', 'medium', 'keyboard.ring'],
            ['focus', 'outlineInset', 'out-medium', 'keyboard.ring'],
            ['focus', 'outlineColor', 'ink-accent', 'keyboard.ring'],
        ]);
});

it('gives a card that holds a link Focus inside, and its parts Item focus, its swapped button included', function () {
    $registry = fl_mf_registry();
    [$card] = KeyboardLooks::apply($registry, ['bgColor' => ['base' => 'surface', 'hover' => 'surface-2']], [], ['holder' => true]);
    [$title, , $added] = KeyboardLooks::apply($registry, ['textColor' => ['base' => 'ink', 'lg:itemHover' => 'ink-accent']], [], []);
    [, $refs] = KeyboardLooks::apply($registry, [], ['lg:itemHover' => 'light-uid', Registry::COMPONENT_HOVER => 'dark-uid'], ['styled' => true]);

    expect($card)->toBe(['bgColor' => ['base' => 'surface', 'hover' => 'surface-2', 'focusInside' => 'surface-2']])
        ->and($title)->toBe(['textColor' => ['base' => 'ink', 'lg:itemHover' => 'ink-accent', 'lg:itemFocus' => 'ink-accent']])
        ->and($added)->toBe([['lg:itemFocus', 'textColor', 'ink-accent', 'keyboard.twin']])
        ->and($refs)->toBe(['lg:itemHover' => 'light-uid', Registry::COMPONENT_HOVER => 'dark-uid', 'lg:itemFocus' => 'light-uid']);
});

it("gives a style's parts Style focus, and nothing for the component's hover, which has no keyboard state", function () {
    [$icon] = KeyboardLooks::apply(fl_mf_registry(), ['translateX' => ['base' => '0', 'styleHover' => '1']], [], []);
    [$layer, , $added] = KeyboardLooks::apply(fl_mf_registry(), ['opacity' => ['base' => '0', Registry::COMPONENT_HOVER => '100']], [], []);

    expect($icon)->toBe(['translateX' => ['base' => '0', 'styleHover' => '1', 'styleFocus' => '1']])
        ->and($layer)->toBe(['opacity' => ['base' => '0', Registry::COMPONENT_HOVER => '100']])
        ->and($added)->toBe([]);
});

it('keeps a twin the node sets, and leaves out a group that takes no twin state', function () {
    $registry = fl_mf_registry();
    [$style, , $added] = KeyboardLooks::apply($registry, [
        'bgColor' => ['base' => 'surface', 'hover' => 'surface-2', 'focus' => 'surface-3'],
        'blur' => ['base' => 'none', 'hover' => 'sm'],
    ], [], ['focusable' => true, 'styled' => true]);

    expect($registry->group('blur')['states'])->toContain('hover')->not->toContain('focus')
        ->and($style)->toBe([
            'bgColor' => ['base' => 'surface', 'hover' => 'surface-2', 'focus' => 'surface-3'],
            'blur' => ['base' => 'none', 'hover' => 'sm'],
        ])
        ->and($added)->toBe([]);
});

it('draws the ring inside a node that scrolls or sits in a scroller, and none on a node a style preset dresses', function () {
    [$inside] = KeyboardLooks::apply(fl_mf_registry(), [], [], ['focusable' => true, 'inside' => true]);
    [$styled] = KeyboardLooks::apply(fl_mf_registry(), ['boxShadow' => ['focus' => 'ring']], [], ['focusable' => true, 'styled' => true]);

    expect($inside)->toBe(array_map(static fn (string $value): array => ['focus' => $value], Registry::FOCUS_RING['inside']))
        ->and($styled)->toBe(['boxShadow' => ['focus' => 'ring']]);
});

it('rings a form option on Option focus unless it takes the focus itself, and shrinks a button style while pressed', function () {
    $registry = fl_mf_registry();
    [$option] = KeyboardLooks::apply($registry, [], [], ['option' => true]);
    [$focusable] = KeyboardLooks::apply($registry, [], [], ['option' => true, 'focusable' => true, 'styled' => true]);
    [$button, , $added] = KeyboardLooks::apply($registry, ['scale' => '100'], [], ['press' => true, 'focusable' => true, 'styled' => true]);

    expect($option)->toBe(array_map(static fn (string $value): array => ['optionFocus' => $value], Registry::FOCUS_RING['outside']))
        ->and($focusable)->toBe([])
        ->and($button)->toBe(['scale' => ['base' => '100', 'pressed' => KeyboardLooks::PRESSED_SCALE]])
        ->and($added)->toBe([['pressed', 'scale', '97', 'keyboard.press']]);
});

it('gives a focusable node the corners of the rounded box it fills, at rest, so its ring follows them, and records each', function () {
    $registry = fl_mf_registry();
    $corners = ['borderRadius' => ['base' => 'radius-10', 'lg' => 'radius-16'], 'borderRadiusTopLeft' => 'radius-4'];
    [$style, , $added] = KeyboardLooks::apply($registry, [], [], ['focusable' => true, 'inside' => true, 'corners' => $corners]);

    expect(array_intersect_key($style, $corners))->toBe($corners)
        ->and(array_slice($added, -3))->toBe([
            ['base', 'borderRadius', 'radius-10', 'keyboard.ring'],
            ['lg', 'borderRadius', 'radius-16', 'keyboard.ring'],
            ['base', 'borderRadiusTopLeft', 'radius-4', 'keyboard.ring'],
        ]);
});

it('gives no corners to a node a style preset dresses, one with a radius of its own, or one no visitor can focus', function () {
    $registry = fl_mf_registry();
    $corners = ['borderRadius' => 'radius-10'];
    $looks = static fn (array $style, array $node): array => KeyboardLooks::apply($registry, $style, [], $node + ['corners' => $corners]);

    expect($looks([], ['focusable' => true, 'styled' => true])[0])->toBe([])
        ->and($looks(['borderRadiusBottomLeft' => 'radius-4'], ['focusable' => true])[0]['borderRadiusBottomLeft'])->toBe('radius-4')
        ->and(isset($looks(['borderRadiusBottomLeft' => 'radius-4'], ['focusable' => true])[0]['borderRadius']))->toBeFalse()
        ->and($looks([], ['holder' => true])[0])->toBe([])
        // A radius of none is none of its own: the box's corners fill the groups it lacks.
        ->and($looks(['borderRadiusTopLeft' => 'none'], ['focusable' => true])[0])->toMatchArray(['borderRadiusTopLeft' => 'none', 'borderRadius' => 'radius-10']);
});
