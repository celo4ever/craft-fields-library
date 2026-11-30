<?php

use celo4ever\fieldslibrary\controls\InvalidValueException;
use celo4ever\fieldslibrary\controls\Normalizer;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\controls\RegistryBuilder;

// Normalizer (docs/specs/P1-CONTRACTS.md §3) against a small inline registry with two states, so the
// state and bp:state orderings are exercised; plus a replay of the generated fixture's normalize cases.

// Pre:  none
// Post: returns a registry with breakpoints base/sm/md/lg, states hover then focus, and groups
//       size (responsive, alias small→sm), color (hover), fill (responsive, states focus+hover), gap (plain)
function fl_nt_registry(): Registry
{
    return RegistryBuilder::build([
        'groups' => [
            'size' => [
                'label' => 'Size', 'section' => 's', 'widget' => 'textSizeList', 'responsive' => true,
                'aliases' => ['small' => 'sm'],
                'values' => [['@tokens' => 'text', 'class' => 'text-{token}'], ['value' => 'sm', 'class' => 'text-sm']],
            ],
            'color' => [
                'label' => 'Color', 'section' => 's', 'widget' => 'colorDots', 'states' => ['hover'], 'appearance' => true,
                'values' => [['value' => 'white', 'class' => 'text-white'], ['value' => 'black', 'class' => 'text-black']],
            ],
            'fill' => [
                'label' => 'Fill', 'section' => 's', 'widget' => 'colorDots', 'responsive' => true, 'states' => ['focus', 'hover'],
                'values' => [['value' => 'white', 'class' => 'bg-white'], ['value' => 'black', 'class' => 'bg-black']],
            ],
            'gap' => [
                'label' => 'Gap', 'section' => 's', 'widget' => 'segmented',
                'values' => [['@scale' => 'tailwind-spacing', 'class' => 'gap-{n}']],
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
        'profiles' => [],
        'system' => ['bgImage' => 'bg-image', 'bgHoverImage' => 'hover:bg-image', 'componentGroup' => 'group/fl', 'itemGroup' => 'group/item', 'styleGroup' => 'group/style', 'fieldGroup' => 'group/field', 'sizeContainer' => '@container'],
    ], ['text' => ['h1', 'h2']]);
}

// Pre:  none
// Post: returns the normalizer over fl_nt_registry()
function fl_nt(): Normalizer
{
    return new Normalizer(fl_nt_registry());
}

// Pre:  none
// Post: returns the path of the InvalidValueException normalizing $style throws, or null if it succeeds
function fl_nt_error_path(array $style, ?Normalizer $normalizer = null): ?string
{
    try {
        ($normalizer ?? fl_nt())->normalizeStyle($style);
    } catch (InvalidValueException $e) {
        return $e->path;
    }

    return null;
}

describe('canonical form', function () {
    it('orders groups by registry order', function () {
        expect(fl_nt()->normalizeStyle(['gap' => '4', 'color' => 'white', 'size' => 'h1']))
            ->toBe(['size' => 'h1', 'color' => 'white', 'gap' => '4']);
    });

    it('orders map keys base, breakpoints, states in registry order, then bp:state bp-major', function () {
        $style = ['fill' => [
            'lg:focus' => 'white', 'md:focus' => 'black', 'focus' => 'white', 'lg' => 'black',
            'md:hover' => 'white', 'hover' => 'black', 'sm' => 'white', 'base' => 'black', 'lg:hover' => 'black',
        ]];

        expect(array_keys(fl_nt()->normalizeStyle($style)['fill']))
            ->toBe(['base', 'sm', 'lg', 'hover', 'focus', 'md:hover', 'md:focus', 'lg:hover', 'lg:focus']);
    });

    it('collapses a map holding only base to its scalar, also after dropping entries', function () {
        expect(fl_nt()->normalizeStyle(['size' => ['base' => 'h2']]))->toBe(['size' => 'h2'])
            ->and(fl_nt()->normalizeStyle(['size' => ['md' => null, 'base' => 'h2', 'lg' => '']]))->toBe(['size' => 'h2']);
    });

    it('keeps a map without base as a map', function () {
        expect(fl_nt()->normalizeStyle(['size' => ['md' => 'h1']]))->toBe(['size' => ['md' => 'h1']])
            ->and(fl_nt()->normalizeStyle(['color' => ['hover' => 'black']]))->toBe(['color' => ['hover' => 'black']]);
    });

    it("drops null and '' values, empty maps and maps left empty", function () {
        expect(fl_nt()->normalizeStyle(['size' => null, 'color' => '', 'fill' => [], 'gap' => null]))->toBe([])
            ->and(fl_nt()->normalizeStyle(['fill' => ['md' => null, 'hover' => ''], 'gap' => '2']))->toBe(['gap' => '2'])
            ->and(fl_nt()->normalizeStyle([]))->toBe([]);
    });

    it("keeps falsy-looking value keys such as '0'", function () {
        expect(fl_nt()->normalizeStyle(['gap' => '0']))->toBe(['gap' => '0'])
            ->and(fl_nt()->normalizeStyle(['gap' => ['base' => '0']]))->toBe(['gap' => '0']);
    });

    it('resolves aliases in scalars and map entries', function () {
        expect(fl_nt()->normalizeStyle(['size' => 'small']))->toBe(['size' => 'sm'])
            ->and(fl_nt()->normalizeStyle(['size' => ['md' => 'small', 'base' => 'small']]))->toBe(['size' => ['base' => 'sm', 'md' => 'sm']]);
    });

    it('is idempotent', function () {
        $once = fl_nt()->normalizeStyle(['fill' => ['md:hover' => 'white', 'base' => 'black'], 'size' => ['base' => 'small'], 'gap' => '1']);

        expect(fl_nt()->normalizeStyle($once))->toBe($once);
    });

    it('accepts json_decode output, where {} arrives as an empty array', function () {
        $style = json_decode('{"fill":{"md":"white","base":"black"},"size":{},"gap":"0.5"}', true);

        expect(fl_nt()->normalizeStyle($style))->toBe(['fill' => ['base' => 'black', 'md' => 'white'], 'gap' => '0.5']);
    });
});

describe('errors', function () {
    it('reports the path of the offending entry', function (array $style, string $path) {
        expect(fl_nt_error_path($style))->toBe($path);
    })->with([
        'unknown group' => [['size' => 'h1', 'nope' => 'x'], 'style.nope'],
        'unknown group with a null value' => [['nope' => null], 'style.nope'],
        'unknown scalar value' => [['size' => 'h9'], 'style.size'],
        'non-string scalar' => [['gap' => 4], 'style.gap'],
        'unknown value under base' => [['size' => ['base' => 'h9']], 'style.size.base'],
        'unknown value under a breakpoint' => [['size' => ['base' => 'h1', 'md' => 'h9']], 'style.size.md'],
        'unknown value under bp:state' => [['fill' => ['md:hover' => 'pink']], 'style.fill.md:hover'],
        'nested map as a value' => [['size' => ['md' => ['base' => 'h1']]], 'style.size.md'],
        'list instead of a map' => [['size' => ['h1']], 'style.size.0'],
        'breakpoint on a non-responsive group' => [['color' => ['md' => 'white']], 'style.color.md'],
        'state on a group without states' => [['size' => ['hover' => 'h1']], 'style.size.hover'],
        'state the group does not declare' => [['color' => ['focus' => 'white']], 'style.color.focus'],
        'bp:state on a non-responsive group' => [['color' => ['md:hover' => 'white']], 'style.color.md:hover'],
        'bp:state on a group without states' => [['size' => ['md:hover' => 'h1']], 'style.size.md:hover'],
        'state before breakpoint' => [['fill' => ['hover:md' => 'white']], 'style.fill.hover:md'],
        'base combined with a state' => [['fill' => ['base:hover' => 'white']], 'style.fill.base:hover'],
        'two breakpoints' => [['fill' => ['md:lg' => 'white']], 'style.fill.md:lg'],
        'two states' => [['fill' => ['hover:focus' => 'white']], 'style.fill.hover:focus'],
        'unknown breakpoint' => [['fill' => ['xl' => 'white']], 'style.fill.xl'],
        'disallowed key with a null value' => [['color' => ['md' => null]], 'style.color.md'],
        'first error in input order' => [['gap' => 'x', 'nope' => 'y'], 'style.gap'],
        'all-digit group name' => [['7' => 'h1'], 'style.7'],
        'all-digit group name with a null value' => [['0' => null], 'style.0'],
        'all-digit map key' => [['fill' => ['base' => 'white', '2' => 'black']], 'style.fill.2'],
    ]);

    it('throws an InvalidArgumentException subclass exposing the path', function () {
        try {
            fl_nt()->normalizeStyle(['size' => 'h9']);
            $caught = null;
        } catch (InvalidValueException $e) {
            $caught = $e;
        }

        expect($caught)->toBeInstanceOf(\InvalidArgumentException::class)
            ->and($caught->path)->toBe('style.size')
            ->and($caught->getMessage())->toContain('h9');
    });
});

// Pre:  none
// Post: returns a normalizer over a registry whose group 'width' is responsive with the hover state, takes
//       exact lengths (w-[{v}]) and has the values full and 100px, and whose group 'leading' takes ratios
function fl_nt_custom(): Normalizer
{
    return new Normalizer(RegistryBuilder::build([
        'groups' => [
            'width' => [
                'label' => 'Width', 'section' => 's', 'widget' => 'sized', 'responsive' => true, 'states' => ['hover'],
                'custom' => ['kind' => 'length', 'class' => 'w-[{v}]'],
                'values' => [['value' => 'full', 'class' => 'w-full'], ['value' => '100px', 'class' => 'w-[100px]']],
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
    ], []));
}

describe('custom values (docs/figma/I3B-EXACT-VALUES.md)', function () {
    it('stores a custom value in canonical form, under every key the group allows', function () {
        expect(fl_nt_custom()->normalizeStyle(['width' => '547.0px', 'leading' => '1.10']))->toBe(['width' => '547px', 'leading' => '1.1'])
            ->and(fl_nt_custom()->normalizeStyle(['width' => ['md:hover' => '0.50px', 'hover' => '12px', 'md' => '0547px', 'base' => 'full']]))
            ->toBe(['width' => ['base' => 'full', 'md' => '547px', 'hover' => '12px', 'md:hover' => '0.5px']]);
    });

    it('resolves the canonical form of a value key to that value', function () {
        expect(fl_nt_custom()->normalizeStyle(['width' => ['base' => '100.00px', 'md' => '100px']]))->toBe(['width' => ['base' => '100px', 'md' => '100px']]);
    });

    it('is idempotent on custom values', function () {
        $once = fl_nt_custom()->normalizeStyle(['width' => ['md' => '547.50px', 'base' => '1.0px'], 'leading' => '01.25']);

        expect(fl_nt_custom()->normalizeStyle($once))->toBe($once)
            ->and($once)->toBe(['width' => ['base' => '1px', 'md' => '547.5px'], 'leading' => '1.25']);
    });

    it('rejects a value outside the group\'s kind at the unknown-value path', function (array $style, string $path) {
        expect(fl_nt_error_path($style, fl_nt_custom()))->toBe($path);
    })->with([
        'length without unit' => [['width' => '547'], 'style.width'],
        'length in rem' => [['width' => ['base' => '2rem']], 'style.width.base'],
        'negative length' => [['width' => ['md' => '-4px']], 'style.width.md'],
        'ratio with a unit' => [['leading' => '1.1px'], 'style.leading'],
        'a number, not a string' => [['leading' => 1.1], 'style.leading'],
        'disallowed key with a custom value' => [['leading' => ['md' => '1.1']], 'style.leading.md'],
    ]);
});

describe('conformance fixture (tests/fixtures/compile-vocabulary.json)', function () {
    it('reproduces every normalize case', function () {
        $file = dirname(__DIR__) . '/fixtures/compile-vocabulary.json';
        expect(is_file($file))->toBeTrue('Run php scripts/build-controls.php to generate the fixture.');
        $fixture = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $normalizer = new Normalizer(Registry::fromArray($fixture['registry']));

        $failures = [];
        foreach ($fixture['normalize'] as $case) {
            if (isset($case['errorPath'])) {
                $path = fl_nt_error_path($case['input'], $normalizer);
                if ($path !== $case['errorPath'] || $case['expected'] !== null) {
                    $failures[] = "{$case['name']}: error path " . json_encode($path);
                }
                continue;
            }
            $actual = $normalizer->normalizeStyle($case['input']);
            if ($actual !== $case['expected']) {
                $failures[] = "{$case['name']}: got " . json_encode($actual);
            }
        }

        expect($fixture['normalize'])->not->toBeEmpty()
            ->and($failures)->toBe([]);
    });
});
