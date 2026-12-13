<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;

// A preset's transitions play only for a visitor who does not ask for reduced motion (#354, WCAG 2.3.3; docs/specs/A11Y.md):
// every class the registry can write that makes a transition run (which properties, how long, after what wait) is under
// motion-safe:, so such a visitor sees each change at once, as with Appearing and Hide after. Read from the registry, so a
// group or hover animation added later is held too.

// Pre:  none
// Post: returns the real registry built from src/controls
function fl_rm_registry(): Registry
{
    static $registry = null;

    return $registry ??= RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls'), TokenSets::defaults());
}

// Pre:  $token is one class token
// Post: returns whether it makes a transition run: a transition's properties (transition, transition-<x>), its duration
//       or its delay, whatever its variants; transition-none, transition-normal and transition-discrete do not
function fl_rm_runs(string $token): bool
{
    $variants = Registry::variants($token);
    $utility = substr($token, $variants === [] ? 0 : strlen(implode(':', $variants)) + 1);

    return preg_match('/^(?:transition(?:-(?!none$|normal$|discrete$).+)?|duration-.+|delay-.+)$/', $utility) === 1;
}

// Pre:  none
// Post: returns group => every class token it can write, its custom class with a value of its kind
function fl_rm_tokens(): array
{
    $registry = fl_rm_registry();
    $out = [];
    foreach ($registry->order() as $group) {
        $def = $registry->group($group);
        $classes = array_column($def['values'], 'class');
        if ($def['custom'] !== null) {
            $classes[] = str_replace(Registry::CUSTOM_PLACEHOLDER, '400ms', $def['custom']['class']);
        }
        $out[$group] = array_merge(...array_map(Compiler::splitTokens(...), $classes));
    }

    return $out;
}

it('writes every class that makes a transition run under motion-safe:', function () {
    $unguarded = [];
    foreach (fl_rm_tokens() as $group => $tokens) {
        foreach ($tokens as $token) {
            if (fl_rm_runs($token) && !in_array('motion-safe', Registry::variants($token), true)) {
                $unguarded[] = "{$group}: {$token}";
            }
        }
    }

    expect(array_values(array_unique($unguarded)))->toBe([]);
});

it('holds the transition groups and every hover animation to it', function () {
    $tokens = fl_rm_tokens();

    foreach (['transition', 'transitionDuration', 'transitionDelay', 'hoverEffect', 'linkHoverEffect'] as $group) {
        expect(array_filter($tokens[$group], fl_rm_runs(...)))->not->toBe([], "{$group} writes no transition to check");
    }
    expect(fl_rm_runs('transition-none'))->toBeFalse()
        ->and(fl_rm_runs('motion-safe:transition-discrete'))->toBeFalse()
        ->and(fl_rm_runs('ease-out'))->toBeFalse()
        ->and(fl_rm_runs('motion-safe:before:transition-all'))->toBeTrue()
        ->and(fl_rm_runs('[&_svg]:duration-[var(--fl-fx-duration,200ms)]'))->toBeTrue();
});

it('still takes a transition class written without the prefix as its group\'s', function () {
    $registry = fl_rm_registry();

    foreach (['transition' => 'transition-all', 'transitionDuration' => 'duration-300', 'transitionDelay' => 'delay-[250ms]'] as $group => $token) {
        expect(preg_match('/' . $registry->group($group)['match'] . '/', $token))->toBe(1)
            ->and(preg_match('/' . $registry->group($group)['match'] . '/', "motion-safe:{$token}"))->toBe(1);
    }
});
