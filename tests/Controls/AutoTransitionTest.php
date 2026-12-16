<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;

// Transition «Only what changes» (the motion standard's §4): a node's transition names the properties its states
// change and nothing else, so a hover that changes a colour never animates the box, and layout (sizes, spacing, type
// sizes) changes at once. Each group that takes a state declares what it animates (Registry 'animates'); a state of
// place (first, even…) or an error applies at once.

// Pre:  none
// Post: returns the real registry built from src/controls
function fl_at_registry(): Registry
{
    static $registry = null;

    return $registry ??= RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls'), TokenSets::defaults());
}

// Pre:  $style is a node's style without its transition; $resolve maps a ref uid to a node, or is null
// Post: returns the node's class string with transition auto
function fl_at_compile(array $style, array $node = [], ?Closure $resolve = null): string
{
    return (new Compiler(fl_at_registry()))->compileNode(['style' => ['transition' => 'auto'] + $style] + $node, $resolve);
}

// Pre:  $classes is a class string
// Post: returns its transition tokens
function fl_at_transitions(string $classes): array
{
    return array_values(preg_grep('/^motion-safe:transition/', Compiler::splitTokens($classes)));
}

// Pre:  $classes is a class string
// Post: returns its transition and timing tokens: the property, the duration, the curve and the delay, at any key
function fl_at_timed(string $classes): array
{
    return array_values(preg_grep('/(^|:)(transition|duration|ease|delay)-/', Compiler::splitTokens($classes)));
}

// The timing a node starts with in the shipped presets: the Brand's base duration and its curve, and a delay.
const FL_AT_TIMING = ['transitionDuration' => 'base', 'transitionEase' => 'brand-out', 'transitionDelay' => '75'];

describe('a node with transition auto', function () {
    it('transitions the properties its states change', function () {
        expect(fl_at_transitions(fl_at_compile(['textColor' => ['base' => 'ink', 'hover' => 'ink-accent']])))->toBe(['motion-safe:transition-[color]'])
            ->and(fl_at_transitions(fl_at_compile(['bgColor' => ['base' => 'white', 'hover' => 'ink-surface'], 'scale' => ['base' => '100', 'pressed' => '97']])))->toBe(['motion-safe:transition-[background-color,scale]'])
            ->and(fl_at_transitions(fl_at_compile(['opacity' => ['base' => '100', 'starting' => '0', 'closed' => '0']])))->toBe(['motion-safe:transition-[opacity]']);
    });

    it('transitions nothing for layout, a place, an error or a breakpoint', function () {
        expect(fl_at_compile(['paddingY' => ['base' => '4', 'first' => '0'], 'textColor' => ['base' => 'ink', 'md' => 'ink-soft', 'invalid' => 'ink-accent']]))
            ->not->toContain('transition');
    });

    it('keeps a node hidden under a state shown until its fade has run, a dialog in the top layer', function () {
        expect(fl_at_transitions(fl_at_compile(['opacity' => ['closed' => '0'], 'containerDisplay' => ['base' => 'flex', 'closed' => 'none'], 'transitionBehavior' => 'discrete'])))
            ->toBe(['motion-safe:transition-[display,overlay,opacity]', 'motion-safe:transition-discrete']);
    });

    it('hides it at once under reduced motion: what keeps it shown waits for motion-safe with its duration', function () {
        $classes = fl_at_compile(['opacity' => ['closed' => '0'], 'containerDisplay' => ['base' => 'flex', 'closed' => 'none'], 'transitionBehavior' => 'discrete', 'transitionDuration' => 'base']);
        $timed = array_values(preg_grep('/(^|:)(transition|duration|delay)-/', Compiler::splitTokens($classes)));

        expect($timed)->toBe(['motion-safe:transition-[display,overlay,opacity]', 'motion-safe:duration-[var(--fl-duration-base)]', 'motion-safe:transition-discrete']);
    });

    it('animates a disclosure\'s rows only as it opens and closes', function () {
        expect(fl_at_transitions(fl_at_compile(['gridRows' => ['base' => '1fr', 'closed' => '0fr']])))->toBe(['motion-safe:transition-[grid-template-rows]'])
            ->and(fl_at_compile(['gridRows' => ['base' => '1fr', 'scrolled' => '0fr']]))->not->toContain('transition');
    });

    it('counts what a style preset picked for a state changes', function () {
        $presets = [
            'base-style' => ['style' => ['bgColor' => 'white']],
            'hover-style' => ['style' => ['bgColor' => 'ink-surface', 'textColor' => 'ink-accent', 'paddingY' => '4']],
        ];
        $resolve = static fn (string $uid): ?array => $presets[$uid] ?? null;

        expect(fl_at_transitions(fl_at_compile([], ['ref' => 'base-style', 'stateRefs' => ['itemHover' => 'hover-style']], $resolve)))
            ->toBe(['motion-safe:transition-[color,background-color]']);
    });

    it('times nothing while its states change nothing: a duration alone would transition every property', function () {
        expect(fl_at_timed(fl_at_compile(FL_AT_TIMING)))->toBe([])
            ->and(fl_at_timed(fl_at_compile(['transitionDuration' => ['base' => 'base', 'closed' => 'fast'], 'transitionEase' => 'brand-out', 'containerDisplay' => 'flex'])))->toBe([])
            ->and(fl_at_timed(fl_at_compile(['textColor' => ['base' => 'ink', 'hover' => 'ink-accent']] + FL_AT_TIMING)))->toBe([
                'motion-safe:transition-[color]', 'motion-safe:duration-[var(--fl-duration-base)]', 'ease-[var(--fl-ease-out)]', 'motion-safe:delay-75',
            ]);
    });

    it('times nothing through a style preset whose own states change nothing, its timing nor the node\'s', function () {
        $presets = [
            'still' => ['style' => ['transition' => 'auto', 'bgColor' => 'white'] + FL_AT_TIMING],
            'hovered' => ['style' => ['transition' => 'auto', 'bgColor' => ['base' => 'white', 'hover' => 'ink-surface']] + FL_AT_TIMING],
        ];
        $resolve = static fn (string $uid): ?array => $presets[$uid] ?? null;
        $compiler = new Compiler(fl_at_registry());

        expect(fl_at_timed($compiler->compileNode(['ref' => 'still'], $resolve)))->toBe([])
            ->and(fl_at_timed($compiler->compileNode(['ref' => 'still', 'style' => ['transitionDuration' => 'slow']], $resolve)))->toBe([])
            ->and(fl_at_timed($compiler->compileNode(['ref' => 'hovered', 'style' => ['transitionDuration' => 'slow']], $resolve)))->toBe([
                'motion-safe:transition-[background-color]', 'motion-safe:duration-[var(--fl-duration-base)]', 'ease-[var(--fl-ease-out)]', 'motion-safe:delay-75',
                'motion-safe:duration-[var(--fl-duration-slow)]',
            ]);
    });

    it('draws a focus ring at once, at its size and in its colour, and fades an outline colour between two looks', function () {
        $ring = array_map(static fn (string $value): array => ['focus' => $value], Registry::FOCUS_RING['outside']);
        $hover = ['bgColor' => ['base' => 'white', 'hover' => 'ink-surface', 'focus' => 'ink-surface']];
        $between = ['outlineColor' => ['base' => 'neutral-300', 'hover' => 'ink-accent', 'focus' => 'ink-accent']] + $ring;

        expect(fl_at_transitions(fl_at_compile($hover + $ring)))->toBe(['motion-safe:transition-[background-color]'])
            ->and(fl_at_transitions(fl_at_compile($between)))->toBe(['motion-safe:transition-[outline-color]']);
    });

    it("draws the media ring's band at once, and fades a box shadow between two looks", function () {
        $media = array_map(static fn (string $value): array => ['focus' => $value], Registry::MEDIA_RING['outside']);
        $lifted = ['boxShadow' => ['base' => 'sm', 'hover' => 'lg']];

        expect(fl_at_transitions(fl_at_compile(['bgColor' => ['base' => 'white', 'hover' => 'ink-surface']] + $media)))->toBe(['motion-safe:transition-[background-color]'])
            ->and(fl_at_transitions(fl_at_compile($lifted)))->toBe(['motion-safe:transition-[box-shadow]']);
    });

    it('is offered as «Only what changes» and lets the duration and curve show', function () {
        $values = array_column(fl_at_registry()->group('transition')['values'], 'class', 'value');

        expect($values)->toHaveKey('auto')
            ->and(fl_at_registry()->group('transitionDuration')['visibleWhen']['self']['transition'])->toContain('auto')
            ->and(fl_at_registry()->group('transitionEase')['visibleWhen']['self']['transition'])->toContain('auto');
    });
});

describe('the registry', function () {
    it('names the keyboard focus states once: every state the keyboard focus sets', function () {
        $focus = array_values(array_filter(fl_at_registry()->states(), static fn (array $state): bool => str_contains($state['prefix'], 'focus')));

        expect(array_column($focus, 'key'))->toEqualCanonicalizing(Registry::FOCUS_STATES);
    });

    it('draws a focus ring at once: its width and offset animate nothing, its colour in no focus state', function () {
        $registry = fl_at_registry();
        $color = $registry->group('outlineColor');

        expect($registry->group('outlineWidth')['animates'])->toBe([])
            ->and($registry->group('outlineInset')['animates'])->toBe([])
            ->and($color['animates'])->toBe(['outline-color'])
            ->and($color['animatesIn'])->toBe(array_values(array_diff($color['states'], Registry::FOCUS_STATES)))
            ->and(array_intersect($color['animatesIn'], Registry::FOCUS_STATES))->toBe([]);
    });

    it("draws a box shadow at once in every focus state, as the media ring's band", function () {
        $shadow = fl_at_registry()->group('boxShadow');

        expect($shadow['animates'])->toBe(['box-shadow'])
            ->and($shadow['animatesIn'])->toBe(array_values(array_diff($shadow['states'], Registry::FOCUS_STATES)));
    });

    it('says what each group that takes a changing state animates', function () {
        $registry = fl_at_registry();
        $states = array_column($registry->states(), 'key');
        foreach ($registry->order() as $group) {
            $def = $registry->group($group);
            $changing = array_diff($def['states'], Registry::AT_ONCE_STATES);
            if ($changing === []) {
                expect($def['animates'])->toBeNull("{$group} takes no state that changes");
                continue;
            }
            expect($def['animates'])->toBeArray("{$group} declares what it animates, [] for at once");
            foreach ($def['animates'] as $property) {
                expect($property)->toMatch('/^[a-z]+(?:-[a-z]+)*$/');
            }
            expect(array_diff($def['animatesIn'] ?? [], $def['states']))->toBe([], "{$group} animates in states it takes")
                ->and(array_diff(Registry::AT_ONCE_STATES, $states))->toBe([]);
        }
    });
});
