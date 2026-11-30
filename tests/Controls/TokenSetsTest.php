<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandEdits;

// The token sets the registry expands against (docs/specs/BRAND-TOKENS.md §3): the library's, and a Brand's, whose
// colours, text styles and the overrides of its text styles' values become value keys of the colour and text groups.

// Pre:  none
// Post: returns the default Brand with a named colour «navy / bg» (of no group), a text style of its own, «Lead», whose
//       size varies from md, and Heading 1's line height varying at lg
function fl_tks_brand(): array
{
    $model = BrandModel::defaults();
    $model['colors'][] = ['slug' => 'navy-bg', 'group' => null, 'hex' => '#102030', 'name' => 'navy / bg'];
    $model['textStyles'][] = ['slug' => 'lead', 'name' => 'Lead', 'font' => BrandNames::PRINCIPAL_FONT, 'weight' => 500, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 18, 'md' => 22], 'lineHeights' => ['base' => 1.5], 'letterSpacings' => ['base' => 0]];

    return BrandEdits::set($model, 'textStyles', 'h1', ['lineHeights' => ['base' => 1.25, 'lg' => 1.1]]);
}

// Pre:  $sets are token sets
// Post: returns the compiler of the real registry built from src/controls with them
function fl_tks_compiler(array $sets): Compiler
{
    return new Compiler(RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls'), $sets));
}

describe('defaults', function () {
    it('offers the library\'s text styles, and as size overrides each one\'s size at base', function () {
        $sets = TokenSets::defaults();

        expect($sets['textStyles'])->toBe(BrandNames::TEXT_STYLES)
            ->and($sets['text'])->toBe(array_map(static fn (string $style): string => "{$style}--base", BrandNames::TEXT_STYLES))
            ->and($sets['leading'])->toBe([])
            ->and($sets['tracking'])->toBe([]);
    });

    it('offers no named colour, and every stop of the library\'s groups with the ink tokens', function () {
        $sets = TokenSets::defaults();

        expect($sets['namedColors'])->toBe([])
            ->and($sets['textColors'])->toBe([...BrandNames::stops(BrandNames::COLOR_GROUPS), ...TokenSets::INK])
            ->and($sets['bgColors'])->toBe([...BrandNames::stops(BrandNames::COLOR_GROUPS), ...TokenSets::INK, ...TokenSets::INK_SURFACES]);
    });
});

describe('fromBrand', function () {
    it('gives the default Brand the library\'s sets', function () {
        expect(TokenSets::fromBrand(BrandModel::defaults()))->toBe(TokenSets::defaults());
    });

    it('offers the Brand\'s own spacing and radius, the base unit and the pill aside (BRAND-TOKENS.md phase 6)', function () {
        $model = BrandModel::defaults();
        $model['spacing'][] = ['slug' => 'space-24', 'value' => '24px', 'name' => 'space/24'];
        $model['radius'][] = ['slug' => 'radius-10', 'value' => '10px', 'name' => 'radius/10'];
        $model['radius'][] = ['slug' => 'xl', 'value' => '16px', 'name' => 'xl'];
        $sets = TokenSets::fromBrand($model);

        expect($sets['spacing'])->toBe([...BrandNames::SPACING_TOKENS, 'space-24'])
            ->and($sets['radius'])->toBe(['sm', 'md', 'lg', 'radius-10', 'xl']);
    });

    it('leaves out a stored spacing or radius named as one of the controls\' own values, so the registry still builds', function () {
        // Valid before phase 6: a Figma spacing variable named «16» loaded as the token 16.
        $model = BrandModel::defaults();
        $model['spacing'][] = ['slug' => '16', 'value' => '16px', 'name' => '16'];
        $model['spacing'][] = ['slug' => 'px', 'value' => '1px', 'name' => 'px'];
        $model['radius'][] = ['slug' => 'none', 'value' => '0px', 'name' => 'none'];
        $sets = TokenSets::fromBrand($model);

        expect($sets['spacing'])->toBe(BrandNames::SPACING_TOKENS)
            ->and($sets['radius'])->toBe(['sm', 'md', 'lg'])
            ->and(fl_tks_compiler($sets)->compileNode(['style' => ['paddingX' => '16']]))->toBe('px-16');
    });

    it('lets a Brand radius named like a fixed one (xl, 2xl, 3xl) take its place, the pill and none staying (owner, 2026-11-21)', function () {
        $model = BrandModel::defaults();
        $model['radius'][] = ['slug' => 'xl', 'value' => '16px', 'name' => 'xl'];

        $brand = fl_tks_compiler(TokenSets::fromBrand($model));

        expect($brand->compileNode(['style' => ['borderRadius' => 'xl']]))->toBe('rounded-[var(--fl-radius-xl)]')
            ->and(fl_tks_compiler(TokenSets::defaults())->compileNode(['style' => ['borderRadius' => 'xl']]))->toBe('rounded-xl')
            ->and($brand->compileNode(['style' => ['borderRadius' => '2xl']]))->toBe('rounded-2xl')
            ->and($brand->compileNode(['style' => ['borderRadius' => 'full']]))->toBe('rounded-full');
    });

    it('puts a named colour in namedColors only, never beside the group stops', function () {
        $sets = TokenSets::fromBrand(fl_tks_brand());

        expect($sets['namedColors'])->toBe(['navy-bg'])
            ->and($sets['textColors'])->not->toContain('navy-bg')
            ->and($sets['bgColors'])->not->toContain('navy-bg');
    });

    it('compiles a named colour through its own variable, --fl-c-<slug>, under its bare slug', function () {
        $compiler = fl_tks_compiler(TokenSets::fromBrand(fl_tks_brand()));

        expect($compiler->compileNode(['style' => ['textColor' => 'navy-bg']]))->toBe('text-[var(--fl-c-navy-bg)]')
            ->and($compiler->compileNode(['style' => ['bgColor' => 'navy-bg']]))->toBe('bg-[var(--fl-c-navy-bg)]')
            ->and($compiler->compileNode(['style' => ['borderColor' => 'navy-bg']]))->toBe('border-[var(--fl-c-navy-bg)]');
    });

    it('appends the Brand\'s own text styles after the library\'s, in the Brand\'s order', function () {
        expect(TokenSets::fromBrand(fl_tks_brand())['textStyles'])->toBe([...BrandNames::TEXT_STYLES, 'lead']);
    });

    it('offers each style\'s size at every breakpoint it sets one, and a line height or letter spacing only where the style varies it', function () {
        $sets = TokenSets::fromBrand(fl_tks_brand());

        expect($sets['text'])->toBe([...array_map(static fn (string $style): string => "{$style}--base", BrandNames::TEXT_STYLES), 'lead--base', 'lead--md'])
            ->and($sets['leading'])->toBe(['h1--base', 'h1--lg'])
            ->and($sets['tracking'])->toBe([]);
    });

    it('compiles a text style to its utility and each override to the style\'s value at that breakpoint', function () {
        $compiler = fl_tks_compiler(TokenSets::fromBrand(fl_tks_brand()));

        expect($compiler->compileNode(['style' => ['textStyle' => 'lead']]))->toBe('fl-text-lead')
            ->and($compiler->compileNode(['style' => ['textSize' => ['md' => 'lead--md']]]))->toBe('md:[font-size:var(--fl-text-lead--md)]')
            ->and($compiler->compileNode(['style' => ['lineHeight' => ['lg' => 'h1--lg']]]))->toBe('lg:leading-(--fl-leading-h1--lg)');
    });

    it('leaves a group\'s stops out while the group is off', function () {
        $model = BrandEdits::group(BrandModel::defaults(), 'sea', 'Sea', '#2e8b57', enabled: false);

        expect(TokenSets::fromBrand($model)['textColors'])->toBe(TokenSets::defaults()['textColors']);
    });

    it('refuses a colour or a text style slug that is no CSS variable name', function (string $list, array $entry) {
        $model = BrandModel::defaults();
        $model[$list][] = $entry;

        expect(static fn () => TokenSets::fromBrand($model))->toThrow(\InvalidArgumentException::class, 'Invalid brand token');
    })->with([
        'a colour' => ['colors', ['slug' => 'Navy BG', 'group' => null, 'hex' => '#102030', 'name' => 'Navy']],
        'a text style' => ['textStyles', ['slug' => 'lead_in', 'name' => 'Lead', 'font' => 'principal', 'weight' => 400, 'italic' => false, 'case' => null, 'lineHeightUnit' => null, 'sizes' => ['base' => 18], 'lineHeights' => ['base' => 1.5], 'letterSpacings' => ['base' => 0]]],
    ]);
});

it('reads a text style\'s value at one breakpoint as its style and breakpoint, and nothing else as one', function () {
    expect(TokenSets::override('heading-1--lg'))->toBe(['style' => 'heading-1', 'breakpoint' => 'lg'])
        ->and(TokenSets::override('h2--base'))->toBe(['style' => 'h2', 'breakpoint' => 'base'])
        ->and(TokenSets::override('h2'))->toBeNull()
        ->and(TokenSets::override('h2--2xl'))->toBeNull()
        ->and(TokenSets::override("h2--lg\n"))->toBeNull();
});
