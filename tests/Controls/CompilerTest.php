<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\FixtureGenerator;
use celo4ever\fieldslibrary\controls\InvalidValueException;
use celo4ever\fieldslibrary\controls\Normalizer;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\controls\RegistryBuilder;

// Compiler (docs/specs/P1-CONTRACTS.md §4) and FixtureGenerator (§5) against a small inline registry, plus a
// replay of the generated fixture's compile cases.

// Pre:  none
// Post: returns a registry with breakpoints base/sm/md/lg, states hover then focus and the groups, in
//       compile order: size (responsive, alias small→sm), color (appearance, hover), fill (appearance,
//       responsive, focus+hover, multi-token gradient), pad (responsive), variant (appearance, multi-token),
//       margin (responsive margin box model)
function fl_ct_registry(): Registry
{
    return RegistryBuilder::build([
        'groups' => [
            'size' => [
                'label' => 'Size', 'section' => 's', 'widget' => 'textSizeList', 'responsive' => true,
                'aliases' => ['small' => 'sm'],
                'values' => [
                    ['@tokens' => 'text', 'class' => '[font-size:var(--fl-text-{token})]'],
                    ['value' => 'sm', 'class' => 'text-sm'],
                ],
            ],
            'color' => [
                'label' => 'Color', 'section' => 's', 'widget' => 'colorDots', 'states' => ['hover'], 'appearance' => true,
                'values' => [
                    ['value' => 'white', 'class' => 'text-white'],
                    ['@tokens' => 'colors', 'class' => 'text-[var(--fl-{token})]'],
                ],
            ],
            'fill' => [
                'label' => 'Fill', 'section' => 's', 'widget' => 'colorDots', 'responsive' => true, 'states' => ['focus', 'hover'], 'appearance' => true,
                'values' => [
                    ['value' => 'white', 'class' => 'bg-white'],
                    ['value' => 'gradient', 'class' => 'bg-linear-to-br from-[var(--fl-a)] to-[var(--fl-b)]'],
                ],
            ],
            'pad' => [
                'label' => 'Padding', 'section' => 's', 'widget' => 'boxModel', 'responsive' => true,
                'boxModel' => ['domain' => 'padding', 'slot' => 'all'],
                'values' => [
                    ['@tokens' => 'spacing', 'class' => 'p-[var(--fl-spacing-{token})]'],
                    ['value' => '0', 'class' => 'p-0'],
                ],
            ],
            'variant' => [
                'label' => 'Variant', 'section' => 's', 'widget' => 'pills', 'appearance' => true,
                'values' => [
                    ['value' => 'primary', 'class' => 'bg-[var(--fl-primary-500)] text-white'],
                    ['value' => 'ghost', 'class' => 'bg-transparent border'],
                ],
            ],
            'margin' => [
                'label' => 'Top margin', 'section' => 's', 'widget' => 'boxModel', 'responsive' => true,
                'boxModel' => ['domain' => 'margin', 'slot' => 'top'],
                'values' => [['value' => 'auto', 'class' => 'mt-auto'], ['value' => '4', 'class' => 'mt-4']],
            ],
        ],
        'sections' => [['id' => 's', 'label' => 'S', 'icon' => '']],
        'breakpoints' => [
            ['key' => 'base', 'prefix' => '', 'label' => 'Mobile'],
            ['key' => 'sm', 'prefix' => 'sm:', 'label' => 'Large mobile'],
            ['key' => 'md', 'prefix' => 'md:', 'label' => 'Tablet'],
            ['key' => 'lg', 'prefix' => 'lg:', 'label' => 'Desktop'],
        ],
        'states' => [
            ['key' => 'hover', 'prefix' => 'hover:', 'label' => 'Hover'],
            ['key' => 'focus', 'prefix' => 'focus:', 'label' => 'Focus'],
        ],
        'profiles' => ['tag:p' => ['size', 'color']],
        'system' => ['bgImage' => 'bg-[image:var(--fl-bg)] bg-cover', 'bgHoverImage' => 'hover:bg-[image:var(--fl-bg-hover)]', 'componentGroup' => 'group/fl', 'itemGroup' => 'group/item', 'styleGroup' => 'group/style', 'fieldGroup' => 'group/field', 'sizeContainer' => '@container'],
    ], ['text' => ['h1', 'h2'], 'colors' => ['primary-500', 'neutral-800'], 'spacing' => ['xs', 'sm']]);
}

// Pre:  none
// Post: returns compileNode($node) on fl_ct_registry(), resolving refs from $refs when given
function fl_ct_compile(array $node, ?array $refs = null): string
{
    $resolve = $refs === null ? null : fn (string $uid) => $refs[$uid] ?? null;

    return (new Compiler(fl_ct_registry()))->compileNode($node, $resolve);
}

// Pre:  none
// Post: returns the path of the InvalidValueException $fn throws, or null if it throws none
function fl_ct_error_path(callable $fn): ?string
{
    try {
        $fn();
    } catch (InvalidValueException $e) {
        return $e->path;
    }

    return null;
}

// Pre:  none
// Post: returns a literal-only registry for the hand-written anchor cases: breakpoints base/md/lg, state
//       hover and, in compile order, tone (appearance, responsive, hover; duo is two tokens), space
//       (responsive; m is two tokens) and look (appearance; card shares p-2 with space.s)
function fl_ct_anchor_registry(): Registry
{
    return RegistryBuilder::build([
        'groups' => [
            'tone' => [
                'label' => 'Tone', 'section' => 's', 'widget' => 'colorDots', 'responsive' => true, 'states' => ['hover'], 'appearance' => true,
                'values' => [['value' => 'ink', 'class' => 'text-ink'], ['value' => 'duo', 'class' => 'text-ink bg-paper']],
            ],
            'space' => [
                'label' => 'Space', 'section' => 's', 'widget' => 'segmented', 'responsive' => true,
                'values' => [['value' => 's', 'class' => 'p-2'], ['value' => 'm', 'class' => 'p-4 gap-4']],
            ],
            'look' => [
                'label' => 'Look', 'section' => 's', 'widget' => 'pills', 'appearance' => true,
                'values' => [['value' => 'card', 'class' => 'rounded shadow p-2']],
            ],
        ],
        'sections' => [['id' => 's', 'label' => 'S', 'icon' => '']],
        'breakpoints' => [
            ['key' => 'base', 'prefix' => '', 'label' => 'Mobile'],
            ['key' => 'md', 'prefix' => 'md:', 'label' => 'Tablet'],
            ['key' => 'lg', 'prefix' => 'lg:', 'label' => 'Desktop'],
        ],
        'states' => [['key' => 'hover', 'prefix' => 'hover:', 'label' => 'Hover']],
        'profiles' => [],
        'system' => ['bgImage' => 'bg-[image:var(--fl-bg)] bg-cover', 'bgHoverImage' => 'hover:bg-[image:var(--fl-bg-hover)]', 'componentGroup' => 'group/fl', 'itemGroup' => 'group/item', 'styleGroup' => 'group/style', 'fieldGroup' => 'group/field', 'sizeContainer' => '@container'],
    ], []);
}

describe('splitTokens', function () {
    it('splits on runs of ASCII whitespace and drops empty strings', function () {
        expect(Compiler::splitTokens(" \ta  b\n\r\nc\f d "))->toBe(['a', 'b', 'c', 'd'])
            ->and(Compiler::splitTokens(''))->toBe([])
            ->and(Compiler::splitTokens(" \n\t"))->toBe([]);
    });

    it('does not split on vertical tab or non-ASCII spaces', function () {
        expect(Compiler::splitTokens("a\vb c\u{00A0}d"))->toBe(["a\vb", "c\u{00A0}d"]);
    });
});

describe('compileNode', function () {
    it('compiles a scalar to the base class and an empty node to an empty string', function () {
        expect(fl_ct_compile(['style' => ['size' => 'h1']]))->toBe('[font-size:var(--fl-text-h1)]')
            ->and(fl_ct_compile([]))->toBe('')
            ->and(fl_ct_compile(['style' => []]))->toBe('');
    });

    it('prefixes breakpoints and states in canonical key order whatever the input order', function () {
        expect(fl_ct_compile(['style' => ['size' => ['lg' => 'sm', 'base' => 'h1', 'md' => 'h2']]]))
            ->toBe('[font-size:var(--fl-text-h1)] md:[font-size:var(--fl-text-h2)] lg:text-sm')
            ->and(fl_ct_compile(['style' => ['color' => ['hover' => 'primary-500', 'base' => 'white']]]))
            ->toBe('text-white hover:text-[var(--fl-primary-500)]');
    });

    it('prefixes every token of a multi-token class, for states, breakpoints and bp:state', function () {
        expect(fl_ct_compile(['style' => ['fill' => ['md:hover' => 'gradient', 'focus' => 'gradient', 'sm' => 'gradient']]]))->toBe(
            'sm:bg-linear-to-br sm:from-[var(--fl-a)] sm:to-[var(--fl-b)] '
            . 'focus:bg-linear-to-br focus:from-[var(--fl-a)] focus:to-[var(--fl-b)] '
            . 'md:hover:bg-linear-to-br md:hover:from-[var(--fl-a)] md:hover:to-[var(--fl-b)]'
        );
    });

    it('orders bp:state entries bp-major, then by registry state order', function () {
        expect(fl_ct_compile(['style' => ['fill' => ['lg:hover' => 'white', 'md:focus' => 'white', 'md:hover' => 'white', 'hover' => 'white']]]))
            ->toBe('hover:bg-white md:hover:bg-white md:focus:bg-white lg:hover:bg-white');
    });

    it('emits groups in registry order and keeps the first occurrence of a token', function () {
        expect(fl_ct_compile(['style' => ['variant' => 'primary', 'margin' => '4', 'color' => 'white', 'size' => 'h2']]))
            ->toBe('[font-size:var(--fl-text-h2)] text-white bg-[var(--fl-primary-500)] mt-4');
    });

    it("compiles falsy-looking value keys such as '0'", function () {
        expect(fl_ct_compile(['style' => ['pad' => '0']]))->toBe('p-0')
            ->and(fl_ct_compile(['style' => ['pad' => ['md' => '0']]]))->toBe('md:p-0');
    });

    it('resolves aliases', function () {
        expect(fl_ct_compile(['style' => ['size' => ['base' => 'small', 'md' => 'small']]]))->toBe('text-sm md:text-sm');
    });

    it('appends bg system classes after the style and extra tokens last, unprefixed and deduped', function () {
        $node = ['style' => ['pad' => 'xs'], 'bg' => ['image' => 'a1', 'hover' => 'a2'], 'extra' => "  custom  p-[var(--fl-spacing-xs)]\nbg-cover custom\thover:x "];

        expect(fl_ct_compile($node))->toBe('p-[var(--fl-spacing-xs)] bg-[image:var(--fl-bg)] bg-cover hover:bg-[image:var(--fl-bg-hover)] custom hover:x')
            ->and(fl_ct_compile(['bg' => ['image' => null, 'hover' => 'a2']]))->toBe('hover:bg-[image:var(--fl-bg-hover)]')
            ->and(fl_ct_compile(['bg' => ['image' => '', 'hover' => null]]))->toBe('')
            ->and(fl_ct_compile(['bg' => null, 'extra' => null, 'ref' => null, 'style' => null]))->toBe('');
    });

    it('puts ref tokens first and skips local appearance groups when the ref resolves', function () {
        $refs = ['btn' => ['style' => ['color' => 'white', 'variant' => 'ghost', 'pad' => 'sm'], 'extra' => 'from-ref']];
        $node = ['ref' => 'btn', 'style' => ['margin' => ['md' => 'auto', 'base' => '4'], 'color' => 'neutral-800', 'fill' => 'white', 'size' => 'h1'], 'extra' => 'local'];

        expect(fl_ct_compile($node, $refs))
            ->toBe('text-white p-[var(--fl-spacing-sm)] bg-transparent border from-ref [font-size:var(--fl-text-h1)] mt-4 md:mt-auto local');
    });

    it('keeps local appearance groups when there is no resolver, the resolver returns null or the ref is empty', function () {
        $expected = 'text-[var(--fl-neutral-800)]';
        $calls = 0;
        // Pre:  none
        // Post: increments $calls and returns null, so every ref stays unresolved
        $counting = function (string $uid) use (&$calls) {
            $calls++;

            return null;
        };

        expect(fl_ct_compile(['ref' => 'btn', 'style' => ['color' => 'neutral-800']]))->toBe($expected)
            ->and(fl_ct_compile(['ref' => 'missing', 'style' => ['color' => 'neutral-800']], []))->toBe($expected)
            ->and((new Compiler(fl_ct_registry()))->compileNode(['ref' => '', 'style' => ['color' => 'neutral-800']], $counting))->toBe($expected)
            ->and($calls)->toBe(0);
    });

    it('treats a resolved empty node as a ref and skips local appearance groups', function () {
        expect(fl_ct_compile(['ref' => 'empty', 'style' => ['color' => 'white', 'size' => 'h1']], ['empty' => []]))
            ->toBe('[font-size:var(--fl-text-h1)]');
    });

    it('resolves chained refs recursively', function () {
        $refs = [
            'outer' => ['ref' => 'inner', 'style' => ['color' => 'white', 'pad' => 'xs'], 'bg' => ['image' => 'x']],
            'inner' => ['style' => ['variant' => 'primary']],
        ];

        expect(fl_ct_compile(['ref' => 'outer', 'style' => ['margin' => '4']], $refs))
            ->toBe('bg-[var(--fl-primary-500)] text-white p-[var(--fl-spacing-xs)] bg-[image:var(--fl-bg)] bg-cover mt-4');
    });

    it('rejects a ref cycle', function () {
        $refs = ['a' => ['ref' => 'b'], 'b' => ['ref' => 'a']];

        expect(fl_ct_error_path(fn () => fl_ct_compile(['ref' => 'a'], $refs)))->toBe('ref')
            ->and(fl_ct_error_path(fn () => fl_ct_compile(['ref' => 'self'], ['self' => ['ref' => 'self']])))->toBe('ref');
    });

    it('throws InvalidValueException with the style path for an invalid style', function () {
        expect(fl_ct_error_path(fn () => fl_ct_compile(['style' => ['nope' => 'x']])))->toBe('style.nope')
            ->and(fl_ct_error_path(fn () => fl_ct_compile(['style' => ['color' => ['md' => 'white']]])))->toBe('style.color.md')
            ->and(fl_ct_error_path(fn () => fl_ct_compile(['ref' => 'r', 'style' => ['size' => 'h1']], ['r' => ['style' => ['size' => 'h9']]])))->toBe('style.size');
    });

    it('rejects malformed node fields', function (array $node, string $path) {
        expect(fl_ct_error_path(fn () => fl_ct_compile($node, [])))->toBe($path);
    })->with([
        'style not a map' => [['style' => 'size'], 'style'],
        'extra not a string' => [['extra' => ['a']], 'extra'],
        'ref not a string' => [['ref' => 12], 'ref'],
        'bg not a map' => [['bg' => 'asset'], 'bg'],
        'bg.image not a string' => [['bg' => ['image' => 5]], 'bg.image'],
        'bg.hover not a string' => [['bg' => ['hover' => true]], 'bg.hover'],
    ]);
});

// Expected strings below are written by hand from contract §4 and §8 (5, 7), not produced by the compiler,
// so they anchor the PHP engine to the spec while the generated fixture only proves PHP == TS.
describe('compileNode: hand-written anchor cases (contract §4, §8)', function () {
    it('compiles to the string the contract prescribes', function (array $node, ?array $refs, string $expected) {
        // Pre:  $refs is a uid => node map
        // Post: returns the node stored under $uid, or null when there is none
        $resolve = $refs === null ? null : fn (string $uid) => $refs[$uid] ?? null;

        expect((new Compiler(fl_ct_anchor_registry()))->compileNode($node, $resolve))->toBe($expected);
    })->with([
        'one token at base' => [['style' => ['tone' => 'ink']], null, 'text-ink'],
        'multi-token value at base keeps its token order' => [['style' => ['tone' => 'duo']], null, 'text-ink bg-paper'],
        'md prefixes every token of a multi-token value' => [['style' => ['tone' => ['md' => 'duo']]], null, 'md:text-ink md:bg-paper'],
        'hover prefixes every token of a multi-token value' => [['style' => ['tone' => ['hover' => 'duo']]], null, 'hover:text-ink hover:bg-paper'],
        'md:hover prefixes bp then state on every token' => [['style' => ['tone' => ['md:hover' => 'duo']]], null, 'md:hover:text-ink md:hover:bg-paper'],
        'map keys emit base, breakpoints, states, then bp:state' => [
            ['style' => ['tone' => ['md:hover' => 'ink', 'hover' => 'duo', 'lg' => 'ink', 'base' => 'ink']]],
            null,
            'text-ink lg:text-ink hover:text-ink hover:bg-paper md:hover:text-ink',
        ],
        'groups emit in registry order, not input order' => [
            ['style' => ['look' => 'card', 'space' => 'm', 'tone' => 'ink']],
            null,
            'text-ink p-4 gap-4 rounded shadow p-2',
        ],
        'a token repeated across groups keeps its first position' => [['style' => ['look' => 'card', 'space' => 's']], null, 'p-2 rounded shadow'],
        'a resolved ref comes first and local appearance groups are skipped' => [
            ['ref' => 'r', 'style' => ['tone' => 'ink', 'look' => 'card', 'space' => 'm']],
            ['r' => ['style' => ['look' => 'card']]],
            'rounded shadow p-2 p-4 gap-4',
        ],
        'an unresolved ref keeps local appearance groups' => [['ref' => 'missing', 'style' => ['tone' => 'ink']], [], 'text-ink'],
        'bg image and hover add the system classes after the style' => [
            ['style' => ['space' => 's'], 'bg' => ['image' => 'a', 'hover' => 'b']],
            null,
            'p-2 bg-[image:var(--fl-bg)] bg-cover hover:bg-[image:var(--fl-bg-hover)]',
        ],
        "bg uid '0' counts as set and '' does not" => [['bg' => ['image' => '', 'hover' => '0']], null, 'hover:bg-[image:var(--fl-bg-hover)]'],
        'dedupe across ref, style, bg and extra' => [
            ['ref' => 'r', 'style' => ['space' => 's', 'look' => 'card'], 'bg' => ['image' => 'a'], 'extra' => 'p-2 bg-cover custom rounded'],
            ['r' => ['style' => ['space' => 's'], 'extra' => 'bg-cover']],
            'p-2 bg-cover bg-[image:var(--fl-bg)] custom rounded',
        ],
        'extra is appended unprefixed and deduped as exact strings' => [
            ['style' => ['tone' => ['hover' => 'ink']], 'extra' => 'text-ink hover:text-ink'],
            null,
            'hover:text-ink text-ink',
        ],
        'extra splits on runs of TAB, LF, FF, CR and SPACE' => [['extra' => "\ta\nb\fc\rd  \t e\r\n"], null, 'a b c d e'],
        'extra does not split on VT or NBSP' => [['extra' => "a\vb c\u{00A0}d"], null, "a\vb c\u{00A0}d"],
    ]);
});

describe('FixtureGenerator', function () {
    it('covers every case kind of contract §5', function () {
        $fixture = (new FixtureGenerator(fl_ct_registry()))->generate();
        $names = array_column($fixture['cases'], 'name');
        $normalizeNames = array_column($fixture['normalize'], 'name');
        $registry = fl_ct_registry();

        $base = 0;
        $md = 0;
        $states = 0;
        foreach ($registry->order() as $group) {
            $def = $registry->group($group);
            $base += count($def['values']);
            $md += $def['responsive'] ? count($def['values']) : 0;
            $states += count($def['states']) * count($def['values']);
        }

        expect(count(array_filter($names, fn ($n) => str_ends_with($n, '@base'))))->toBe($base)
            ->and(count(array_filter($names, fn ($n) => str_ends_with($n, '@md'))))->toBe($md)
            ->and(count(array_filter($names, fn ($n) => str_ends_with($n, '@hover') || str_ends_with($n, '@focus'))))->toBe($states)
            ->and($names)->toContain('size=h1@base', 'pad=0@md', 'fill=gradient@focus', 'color=neutral-800@hover', 'fill=white@md:hover')
            ->and(array_values(array_filter($names, fn ($n) => str_contains($n, '@md:'))))->toBe(['fill=white@md:hover'])
            ->and($names)->toContain('alias: size=small compiles as sm')
            ->and($names)->toContain("multi-token value under a prefix: every token of fill=gradient gets 'md'")
            ->and(implode("\n", $names))->toContain('composite: groups compile in registry order', 'composite: a token shared by', 'ref: local appearance groups are skipped', 'ref: local placement group margin', 'ref: an unresolved uid', 'ref: a chained ref', 'bg: image and hover', 'extra: appended unprefixed')
            ->and($normalizeNames)->toContain('order: bp:state keys come last, bp-major', 'alias: size=small resolves to its target', 'error: md:hover on non-responsive color')
            ->and(count(array_filter($fixture['normalize'], fn ($c) => isset($c['errorPath']))))->toBeGreaterThan(10)
            ->and(array_unique($names))->toBe($names)
            ->and(array_filter($names, fn ($n) => str_starts_with($n, 'stateRefs: ')))->toBe([], 'a registry with no container state has no stateRefs case');
    });

    it('expects exactly what Compiler and Normalizer produce after a JSON round trip', function () {
        $registry = fl_ct_registry();
        $fixture = json_decode((new FixtureGenerator($registry))->toJson(), true);
        $compiler = new Compiler(Registry::fromArray($fixture['registry']));
        $normalizer = new Normalizer(Registry::fromArray($fixture['registry']));

        foreach ($fixture['cases'] as $case) {
            $refs = $case['refs'] ?? null;
            $resolve = $refs === null ? null : fn (string $uid) => $refs[$uid] ?? null;
            expect($compiler->compileNode($case['node'], $resolve))->toBe($case['expected'], $case['name']);
        }
        foreach ($fixture['normalize'] as $case) {
            if (isset($case['errorPath'])) {
                expect(fl_ct_error_path(fn () => $normalizer->normalizeStyle($case['input'])))->toBe($case['errorPath'], $case['name']);
            } else {
                expect($normalizer->normalizeStyle($case['input']))->toBe($case['expected'], $case['name']);
            }
        }
        expect($fixture['registry']['hash'])->toBe($registry->hash());
    });

    it('is deterministic and keeps the canonical key order of expected maps', function () {
        $json = (new FixtureGenerator(fl_ct_registry()))->toJson();

        expect((new FixtureGenerator(fl_ct_registry()))->toJson())->toBe($json)
            ->and($json)->toEndWith("}\n")
            ->and($json)->toContain('"expected": {' . "\n" . '                "size": {' . "\n" . '                    "base"')
            ->and($json)->toContain('"refs": {}');
    });
});

// Pre:  none
// Post: returns a registry with breakpoints base/md, state hover and the groups, in compile order: width
//       (responsive, hover, exact lengths as w-[{v}], values full and 100px), radius (appearance, exact lengths
//       as rounded-[{v}], value none) and leading (exact ratios as leading-[{v}], value none)
function fl_ct_custom_registry(): Registry
{
    return RegistryBuilder::build([
        'groups' => [
            'width' => [
                'label' => 'Width', 'section' => 's', 'widget' => 'sized', 'responsive' => true, 'states' => ['hover'],
                'custom' => ['kind' => 'length', 'class' => 'w-[{v}]'],
                'values' => [['value' => 'full', 'class' => 'w-full'], ['value' => '100px', 'class' => 'w-[100px]']],
            ],
            'radius' => [
                'label' => 'Radius', 'section' => 's', 'widget' => 'boxModel', 'appearance' => true,
                'boxModel' => ['domain' => 'radius', 'slot' => 'all'],
                'custom' => ['kind' => 'length', 'class' => 'rounded-[{v}]'],
                'values' => [['value' => 'none', 'class' => 'rounded-none']],
            ],
            'leading' => [
                'label' => 'Leading', 'section' => 's', 'widget' => 'segmented',
                'custom' => ['kind' => 'ratio', 'class' => 'leading-[{v}]'],
                'values' => [['value' => 'none', 'class' => 'leading-none']],
            ],
        ],
        'sections' => [['id' => 's', 'label' => 'S', 'icon' => '']],
        'breakpoints' => [['key' => 'base', 'prefix' => '', 'label' => 'Mobile'], ['key' => 'md', 'prefix' => 'md:', 'label' => 'Tablet']],
        'states' => [['key' => 'hover', 'prefix' => 'hover:', 'label' => 'Hover']],
        'profiles' => [],
        'system' => ['bgImage' => 'bg-image', 'bgHoverImage' => 'hover:bg-image', 'componentGroup' => 'group/fl', 'itemGroup' => 'group/item', 'styleGroup' => 'group/style', 'fieldGroup' => 'group/field', 'sizeContainer' => '@container'],
    ], []);
}

describe('custom values (docs/figma/I3B-EXACT-VALUES.md)', function () {
    it('compiles a custom value through its template, prefixed like a value', function (array $node, string $expected) {
        expect((new Compiler(fl_ct_custom_registry()))->compileNode($node))->toBe($expected);
    })->with([
        'base' => [['style' => ['width' => '547px']], 'w-[547px]'],
        'every key' => [['style' => ['width' => ['md:hover' => '3px', 'hover' => '2px', 'md' => '1px', 'base' => 'full']]], 'w-full md:w-[1px] hover:w-[2px] md:hover:w-[3px]'],
        'a spelling compiles as its canonical form' => [['style' => ['width' => '0547.50px', 'leading' => '1.10']], 'w-[547.5px] leading-[1.1]'],
        'a value key wins over the same text' => [['style' => ['width' => '100.0px']], 'w-[100px]'],
        'next to values of other groups, in registry order' => [['style' => ['leading' => '1.25', 'radius' => 'none', 'width' => ['md' => '320px']]], 'md:w-[320px] rounded-none leading-[1.25]'],
    ]);

    it('skips a custom appearance value when a ref resolves, like any appearance value', function () {
        $node = ['ref' => 'card', 'style' => ['radius' => '12px', 'width' => '200px']];
        $compiler = new Compiler(fl_ct_custom_registry());

        expect($compiler->compileNode($node, fn (string $uid) => ['style' => ['radius' => '4px']]))->toBe('rounded-[4px] w-[200px]')
            ->and($compiler->compileNode($node))->toBe('w-[200px] rounded-[12px]');
    });

    it('throws at the unknown-value path for a malformed custom value', function () {
        $compiler = new Compiler(fl_ct_custom_registry());

        expect(fl_ct_error_path(fn () => $compiler->compileNode(['style' => ['width' => '547']])))->toBe('style.width')
            ->and(fl_ct_error_path(fn () => $compiler->compileNode(['style' => ['width' => ['md' => '1em']]])))->toBe('style.width.md');
    });

    it('lets FixtureGenerator cover every key, a spelling, a value key and the errors of each custom group', function () {
        $registry = fl_ct_custom_registry();
        $fixture = json_decode((new FixtureGenerator($registry))->toJson(), true);
        $cases = array_column($fixture['cases'], 'expected', 'name');
        $normalize = array_column($fixture['normalize'], null, 'name');

        expect($cases)->toMatchArray([
            'custom: width=547px@base' => 'w-[547px]',
            'custom: width=547px@md' => 'md:w-[547px]',
            'custom: width=547px@hover' => 'hover:w-[547px]',
            'custom: width=547px@md:hover' => 'md:hover:w-[547px]',
            'custom: width=0547.50px compiles as its canonical form' => 'w-[547.5px]',
            'custom: width=100.0px compiles as the value 100px' => 'w-[100px]',
            'custom: radius=547px@base' => 'rounded-[547px]',
            'custom: leading=1.1@base' => 'leading-[1.1]',
            'custom: leading=01.250 compiles as its canonical form' => 'leading-[1.25]',
        ])
            ->and($normalize['custom: width stores the canonical form']['expected'])->toBe(['width' => ['base' => '547.5px', 'md' => '0px']])
            ->and($normalize['custom: leading=0.00 stores 0']['expected'])->toBe(['leading' => '0'])
            ->and($normalize['custom: width=100.0px resolves to the value 100px']['expected'])->toBe(['width' => '100px'])
            ->and($normalize['error: malformed custom value for width under base']['errorPath'])->toBe('style.width.base')
            ->and($normalize['error: malformed custom value for leading']['errorPath'])->toBe('style.leading');
    });
});

describe('conformance fixture (tests/fixtures/compile-vocabulary.json)', function () {
    it('carries a registry whose hash matches its content', function () {
        $file = dirname(__DIR__) . '/fixtures/compile-vocabulary.json';
        expect(is_file($file))->toBeTrue('Run php scripts/build-controls.php to generate the fixture.');
        $fixture = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        expect(array_keys($fixture))->toBe(['registry', 'cases', 'normalize'])
            ->and(Registry::fromArray($fixture['registry'])->hash())->toBe($fixture['registry']['hash']);
    });

    it('reproduces every compile case', function () {
        $fixture = json_decode(file_get_contents(dirname(__DIR__) . '/fixtures/compile-vocabulary.json'), true, 512, JSON_THROW_ON_ERROR);
        $compiler = new Compiler(Registry::fromArray($fixture['registry']));

        $failures = [];
        foreach ($fixture['cases'] as $case) {
            $refs = $case['refs'] ?? null;
            $resolve = $refs === null ? null : fn (string $uid) => $refs[$uid] ?? null;
            $actual = $compiler->compileNode($case['node'], $resolve);
            if ($actual !== $case['expected']) {
                $failures[] = "{$case['name']}: got '{$actual}'";
            }
        }

        expect($fixture['cases'])->not->toBeEmpty()
            ->and($failures)->toBe([]);
    });

    it('pins the exact values and stretch of I3b for both engines', function () {
        $fixture = json_decode(file_get_contents(dirname(__DIR__) . '/fixtures/compile-vocabulary.json'), true, 512, JSON_THROW_ON_ERROR);
        $cases = array_column($fixture['cases'], 'expected', 'name');
        $errors = array_column(array_filter($fixture['normalize'], fn (array $case) => isset($case['errorPath'])), 'errorPath', 'name');

        expect($cases)->toMatchArray([
            'custom: imageWidth=547px@md' => 'md:w-[547px]',
            'custom: textSize=547px@base' => '[font-size:547px]',
            'custom: lineHeight=1.1@md' => 'md:leading-[1.1]',
            'custom: letterSpacing=-0.02em@base' => 'tracking-[-0.02em]',
            'custom: borderRadiusBottomLeft=547px@base' => 'rounded-bl-[547px]',
            'custom: minHeight=300.0px compiles as the value 300px' => 'min-h-[300px]',
            'alignItems=stretch@md' => 'md:items-stretch',
            'alignSelf=stretch@base' => 'self-stretch',
        ])->and($errors)->toMatchArray([
            'error: malformed custom value for letterSpacing' => 'style.letterSpacing',
            'error: exact value 547px for textStyle, which takes none' => 'style.textStyle',
        ]);
    });

    it('pins Focus inside for both engines: a box\'s look while something inside it has the keyboard focus', function () {
        $fixture = json_decode(file_get_contents(dirname(__DIR__) . '/fixtures/compile-vocabulary.json'), true, 512, JSON_THROW_ON_ERROR);
        $cases = array_column($fixture['cases'], 'expected', 'name');

        expect($cases['bgColor=ink-surface@focusInside'] ?? null)->toBe('has-focus-visible:bg-[var(--fl-ink-surface)]')
            ->and($cases['bgColor=ink-surface@focus'] ?? null)->toBe('focus-visible:bg-[var(--fl-ink-surface)]');
    });

    it('pins the stateRefs presets of P10 for both engines: their appearance under the container state or after the first, nothing unresolved', function () {
        $fixture = json_decode(file_get_contents(dirname(__DIR__) . '/fixtures/compile-vocabulary.json'), true, 512, JSON_THROW_ON_ERROR);
        $cases = array_column(array_filter($fixture['cases'], static fn (array $case): bool => str_starts_with($case['name'], 'stateRefs: ')), 'expected', 'name');

        expect($cases)->toBe([
            "stateRefs: itemHover gives the preset's appearance under its prefix, without its other groups" => 'text-white group-hover/item:text-[var(--fl-primary-50)]',
            'stateRefs: md:itemHover puts the breakpoint before the state' => 'text-white md:group-hover/item:text-[var(--fl-primary-50)]',
            "stateRefs: itemFocus gives the preset's appearance under its prefix, without its other groups" => 'text-white group-fl-focus-visible-within/item:text-[var(--fl-primary-50)]',
            'stateRefs: md:itemFocus puts the breakpoint before the state' => 'text-white md:group-fl-focus-visible-within/item:text-[var(--fl-primary-50)]',
            "stateRefs: groupHover gives the preset's appearance under its prefix, without its other groups" => 'text-white group-hover/fl:text-[var(--fl-primary-50)]',
            'stateRefs: md:groupHover puts the breakpoint before the state' => 'text-white md:group-hover/fl:text-[var(--fl-primary-50)]',
            "stateRefs: notFirst gives the preset's appearance under its prefix, without its other groups" => 'text-white not-first:text-[var(--fl-primary-50)]',
            'stateRefs: md:notFirst puts the breakpoint before the state' => 'text-white md:not-first:text-[var(--fl-primary-50)]',
            "stateRefs: the base preset's own hover value takes the state's preset's base value" => 'text-white hover:text-[var(--fl-primary-100)] group-hover/item:text-[var(--fl-primary-50)] group-hover/item:hover:text-[var(--fl-primary-50)]',
            'stateRefs: two keys compile in their map order' => 'text-white group-hover/fl:text-white group-hover/fl:hover:text-[var(--fl-primary-100)] group-hover/item:text-[var(--fl-primary-50)]',
            "stateRefs: md:itemHover on the node's own ref overrides the preset itemHover gives" => 'text-white group-hover/item:text-[var(--fl-primary-50)] md:group-hover/item:text-white',
            'stateRefs: an unresolved uid adds nothing' => 'text-white',
            'stateRefs: nothing without a resolved ref of the node' => 'text-[var(--fl-primary-50)]',
        ]);
    });

    it('pins the exact opacity, blur and duration of review A7 for both engines, a bare number refused', function () {
        $fixture = json_decode(file_get_contents(dirname(__DIR__) . '/fixtures/compile-vocabulary.json'), true, 512, JSON_THROW_ON_ERROR);
        $cases = array_column($fixture['cases'], 'expected', 'name');
        $errors = array_column(array_filter($fixture['normalize'], fn (array $case) => isset($case['errorPath'])), 'errorPath', 'name');
        $compiler = new Compiler(Registry::fromArray($fixture['registry']));

        expect($cases)->toMatchArray([
            'custom: opacity=15%@base' => 'opacity-[15%]',
            'custom: opacity=15%@groupHover' => 'group-hover/fl:opacity-[15%]',
            'custom: opacity=15%@md:hover' => 'md:hover:opacity-[15%]',
            'custom: opacity=072.20% compiles as its canonical form' => 'opacity-[72.2%]',
            'custom: transitionDuration=400ms@base' => 'motion-safe:duration-[400ms]',
            'custom: blur=547px@base' => 'blur-[547px]',
            'custom: backdropBlur=547px@base' => 'backdrop-blur-[547px]',
        ])->and($errors)->toMatchArray([
            'error: malformed custom value for opacity' => 'style.opacity',
            'error: malformed custom value for transitionDuration' => 'style.transitionDuration',
        ])->and($compiler->compileNode(['style' => ['opacity' => '50', 'transitionDuration' => '300']]))->toBe('motion-safe:duration-300 opacity-50');
    });
});
