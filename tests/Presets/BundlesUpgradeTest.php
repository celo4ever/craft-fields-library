<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\presets\BundlesUpgrade;

require_once dirname(__DIR__) . '/Manifest/support.php';

// P15 (docs/specs/P15-EVERY-VALUE.md): a button's variant and size, the shared borders and the two named gradients drew
// several properties at once until 2.19.0. These are the classes they drew, which the values that replace them must
// draw again.
const FL_BU_DREW = [
    'buttonVariant' => [
        'primary' => 'bg-[var(--fl-primary-500)] text-white',
        'secondary' => 'bg-transparent text-[var(--fl-primary-500)] border border-[var(--fl-primary-500)]',
        'ghost' => 'bg-transparent text-[var(--fl-neutral-800)] border border-[var(--fl-neutral-400)]',
    ],
    'buttonSize' => [
        'sm' => 'px-[var(--fl-spacing-sm)] py-[var(--fl-spacing-xs)]',
        'md' => 'px-[var(--fl-spacing-md)] py-[var(--fl-spacing-sm)]',
        'lg' => 'px-[var(--fl-spacing-lg)] py-[var(--fl-spacing-md)]',
        'nav' => 'px-[var(--fl-section-px)] py-[var(--fl-spacing-sm)]',
        'library' => 'px-5 py-2.5',
        'compact' => 'px-4 py-1.5',
        'cozy' => 'px-5 py-2',
        'tight' => 'px-3.5 py-2',
    ],
    'sharedBorders' => [
        'none' => 'space-x-0 space-y-0',
        'row' => '-space-x-px space-y-0',
        'column' => 'space-x-0 -space-y-px',
    ],
];

it('draws each variant and size with the values that replace it, as the bundle drew them', function () {
    $compiler = new Compiler(fl_mf_registry());
    foreach (FL_BU_DREW as $group => $values) {
        foreach ($values as $value => $drew) {
            $upgraded = BundlesUpgrade::upgradeSettings(['nodes' => ['button' => ['style' => [$group => $value]]]]);

            expect($upgraded['nodes']['button']['style'])->not->toHaveKey($group)
                ->and(fl_mf_token_set($compiler->compileNode($upgraded['nodes']['button'])))->toBe(fl_mf_token_set($drew), "{$group}: {$value}");
        }
    }
});

it('turns the gradient variant and the named gradients into the gradients Tailwind drew, in oklab to their side or corner', function () {
    $upgraded = BundlesUpgrade::upgradeSettings(['nodes' => [
        'button' => ['style' => ['buttonVariant' => 'gradient']],
        'card' => ['style' => ['bgColor' => 'gradient-neutral']],
        'overlay' => ['style' => ['bgColor' => ['base' => 'white', 'md:hover' => 'gradient-overlay']]],
    ]]);

    expect($upgraded['nodes']['button']['style'])->toBe(['bgColor' => 'linear-gradient(to_right_in_oklab,var(--fl-primary-500)_0%,var(--fl-secondary-500)_100%)', 'textColor' => 'white'])
        ->and($upgraded['nodes']['card']['style']['bgColor'])->toBe('linear-gradient(to_bottom_right_in_oklab,var(--fl-neutral-600)_0%,var(--fl-neutral-800)_100%)')
        ->and($upgraded['nodes']['overlay']['style']['bgColor'])->toBe(['base' => 'white', 'md:hover' => BundlesUpgrade::GRADIENTS['gradient-overlay']])
        ->and((new Compiler(fl_mf_registry()))->compileNode($upgraded['nodes']['card']))->toBe('bg-[linear-gradient(to_bottom_right_in_oklab,var(--fl-neutral-600)_0%,var(--fl-neutral-800)_100%)]');
});

it('keeps at each breakpoint and state what the node sets itself, which drew over the bundle there', function () {
    $upgraded = BundlesUpgrade::upgradeSettings(['nodes' => ['button' => ['style' => [
        'buttonVariant' => 'secondary',
        'buttonSize' => ['base' => 'sm', 'md' => 'lg'],
        'textColor' => ['base' => 'white'],
        'paddingX' => ['md' => '8'],
    ]]]]);

    expect($upgraded['nodes']['button']['style'])->toEqual([
        'textColor' => 'white',
        'paddingX' => ['base' => 'sm', 'md' => '8'],
        'bgColor' => 'transparent',
        'borderWidth' => 'thin',
        'borderColor' => 'primary-500',
        'paddingY' => ['base' => 'xs', 'md' => 'md'],
    ]);
});

it('turns shared borders that change direction at a breakpoint into the space between the children at each one', function () {
    $upgraded = BundlesUpgrade::upgradeSettings(['nodes' => ['row' => ['style' => ['sharedBorders' => ['base' => 'column', 'lg' => 'row']]]]]);

    expect($upgraded['nodes']['row']['style'])->toEqual(['spaceX' => ['base' => '0', 'lg' => '-px'], 'spaceY' => ['base' => '-px', 'lg' => '0']])
        ->and(fl_mf_token_set((new Compiler(fl_mf_registry()))->compileNode($upgraded['nodes']['row'])))->toBe(fl_mf_token_set('space-x-0 -space-y-px lg:-space-x-px lg:space-y-0'));
});

it('changes nothing in settings that hold no bundle', function () {
    expect(BundlesUpgrade::upgradeSettings(['nodes' => ['button' => ['style' => ['bgColor' => 'primary-500', 'paddingX' => '5']]]]))->toBeNull()
        ->and(BundlesUpgrade::upgradeSettings(['nodes' => []]))->toBeNull()
        ->and(BundlesUpgrade::upgradeSettings([]))->toBeNull();
});
