<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/support.php';

// The Button style manifest (docs/specs/P2-CONTRACTS.md §1, §5, §6.3): one button node, its curated controls,
// its «Icon» element and the option that names its drawing (P13), and the preview label. The shared checks of every component live in
// AllComponentsTest.php; this file pins the Button-style-specific decisions.

// The button classes of four shipped styles, whose px-10 py-4 (the P1 curated gap) is paddingX/paddingY, in the
// Brand's running text since 2.20.0.
// Every button style is a pill (docs/specs/LAYOUT.md § Surfaces and corners), and draws the media ring under Focus over
// an image.
const FL_BUTTON_STYLE_PADDED = [
    'solid' => 'fl-text-body-md bg-[var(--fl-primary-500)] hover:bg-[var(--fl-primary-600)] focus-visible:bg-[var(--fl-primary-600)] text-sm font-bold px-10 py-4 rounded-full border-0 cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--fl-ink-accent)] focus-visible:outline-solid motion-safe:transition-[background-color,scale] motion-safe:duration-[var(--fl-duration-fast)] ease-[var(--fl-ease-out)] active:scale-97 text-[var(--fl-neutral-50)] [[data-fl-media][data-fl-media]_&]:focus-visible:outline-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-offset-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-solid [[data-fl-media][data-fl-media]_&]:focus-visible:outline-black [[data-fl-media][data-fl-media]_&]:focus-visible:shadow-[0px_0px_0px_2px_#ffffff]',
    'solid-dark' => 'fl-text-body-md bg-[var(--fl-neutral-800)] text-white hover:bg-[var(--fl-neutral-600)] focus-visible:bg-[var(--fl-neutral-600)] text-sm font-bold px-10 py-4 rounded-full border-0 cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--fl-ink-accent)] focus-visible:outline-solid motion-safe:transition-[background-color,scale] motion-safe:duration-[var(--fl-duration-fast)] ease-[var(--fl-ease-out)] active:scale-97 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-offset-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-solid [[data-fl-media][data-fl-media]_&]:focus-visible:outline-black [[data-fl-media][data-fl-media]_&]:focus-visible:shadow-[0px_0px_0px_2px_#ffffff]',
    'outline' => 'fl-text-body-md bg-transparent text-[var(--fl-ink-accent)] hover:bg-[var(--fl-primary-500)]/10 focus-visible:bg-[var(--fl-primary-500)]/10 border-2 border-[var(--fl-ink-accent)] text-sm font-bold px-10 py-4 rounded-full cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--fl-ink-accent)] focus-visible:outline-solid motion-safe:transition-[background-color,scale] motion-safe:duration-[var(--fl-duration-fast)] ease-[var(--fl-ease-out)] active:scale-97 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-offset-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-solid [[data-fl-media][data-fl-media]_&]:focus-visible:outline-black [[data-fl-media][data-fl-media]_&]:focus-visible:shadow-[0px_0px_0px_2px_#ffffff]',
    'outline-dark' => 'fl-text-body-md bg-white text-[var(--fl-neutral-800)] hover:bg-[var(--fl-neutral-50)] focus-visible:bg-[var(--fl-neutral-50)] border-2 border-[var(--fl-neutral-800)] text-sm font-bold px-10 py-4 rounded-full cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--fl-ink-accent)] focus-visible:outline-solid motion-safe:transition-[background-color,scale] motion-safe:duration-[var(--fl-duration-fast)] ease-[var(--fl-ease-out)] active:scale-97 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-offset-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-solid [[data-fl-media][data-fl-media]_&]:focus-visible:outline-black [[data-fl-media][data-fl-media]_&]:focus-visible:shadow-[0px_0px_0px_2px_#ffffff]',
];

// The button classes of the Primary style, whose padding was the buttonSize bundle 'library' until 2.19.0 (px-5 py-2.5).
const FL_BUTTON_STYLE_PRIMARY = 'fl-text-body-md bg-[var(--fl-primary-500)] text-white hover:bg-[var(--fl-primary-600)] focus-visible:bg-[var(--fl-primary-600)] text-sm font-semibold px-5 py-2.5 rounded-full border-0 cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--fl-ink-accent)] focus-visible:outline-solid motion-safe:transition-[background-color,scale] motion-safe:duration-[var(--fl-duration-fast)] ease-[var(--fl-ease-out)] active:scale-97 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-offset-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-solid [[data-fl-media][data-fl-media]_&]:focus-visible:outline-black [[data-fl-media][data-fl-media]_&]:focus-visible:shadow-[0px_0px_0px_2px_#ffffff]';

// Pre:  none
// Post: returns the loaded Button style definition
function fl_button_style(): ComponentDefinition
{
    return fl_mf_library()->get('button-style');
}

it('identifies the Button style, a style with no Craft wiring', function () {
    $style = fl_button_style();

    expect([$style->handle(), $style->name(), $style->category(), $style->icon(), $style->settingsVersion()])->toBe(['button-style', 'Button style', 'styles', 'button-style', 1])
        ->and($style->craft())->toBe(['entryType' => null, 'engine' => null, 'presetField' => null, 'global' => null])
        ->and($style->variantNames())->toBe(['default']);
});

it('has a button node that references nothing and takes no background, and its «Icon» element inside it, hidden in a new style (P13)', function () {
    expect(fl_button_style()->nodeIds('default'))->toBe(['button', 'icon'])
        ->and(fl_button_style()->node('default', 'button'))->toMatchArray(['tag' => 'a', 'parent' => null, 'hidden' => false, 'styleRef' => null, 'defaultStyle' => false, 'background' => false])
        ->and(fl_button_style()->node('default', 'icon'))->toMatchArray(['tag' => 'svg', 'profile' => 'tag:span', 'parent' => 'button', 'hidden' => true, 'styleRef' => null, 'background' => false])
        ->and(fl_button_style()->allowedGroups('default', 'icon'))->toBe(fl_mf_with_universal([
            'imageWidth', 'imageHeight', 'textColor', 'opacity', 'order', 'alignSelf', 'flexShrink', 'translateX', 'translateY', 'scale', 'rotate',
            'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
        ]));
});

it('curates its controls, the colour hovers being states of their groups, with paddingX/paddingY, then the P7 and the J8 groups', function () {
    $groups = fl_button_style()->allowedGroups('default', 'button');

    expect($groups)->toBe(fl_mf_focusable([
        'bgColor', 'textColor', 'borderColor', 'borderWidth', 'borderRadius', 'gap', 'textSize', 'fontWeight', 'cursor', 'hoverEffect', 'fxFill', 'fxOrigin', 'fxDistance', 'fxGap', 'fxDuration', 'fxEase', 'paddingX', 'paddingY',
        'borderStyle', 'borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft',
        'boxShadow', 'opacity', 'backdropBlur', 'scale', 'rotate', 'translateX', 'translateY',
        'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
        'minWidth', 'containerDisplay', 'alignItems', 'contentAlign', 'textStyle', 'lineHeight', 'letterSpacing', 'textTransform', 'textWrap',
        'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft',
    ]));
    foreach (['bgColor', 'textColor', 'borderColor'] as $group) {
        // A carousel dot's current slide (docs/specs/CAROUSEL.md) takes what the dot paints, never a text colour.
        expect(fl_mf_registry()->group($group)['states'])->toBe(['hover', 'itemHover', 'groupHover', 'styleHover', 'itemFocus', 'styleFocus', 'focusInside', 'active', 'activeTab', 'focus', 'fieldFocus', 'invalid', 'fieldInvalid', 'disabled', 'pressed', ...($group === 'textColor' ? [] : ['currentSlide']), 'expanded', 'inExpanded', 'closed', 'starting', 'paused', 'inPaused', 'scrolled', 'scrollHidden', 'inScrolled', 'stuck', 'inStuck', 'ended', 'inEnded', 'current']);
    }
});

it('holds the shipped styles in its own groups: px-10 py-4 and the Primary\'s px-5 py-2.5 as paddingX and paddingY', function () {
    $compiler = new Compiler(fl_mf_registry());
    $node = static fn (string $handle): array => SettingsValidator::canonicalize(fl_button_style(), 'default', fl_mf_shipped_settings('button-style', $handle), fl_mf_registry())['nodes']['button'];

    foreach (FL_BUTTON_STYLE_PADDED as $handle => $classes) {
        expect(fl_mf_token_set($compiler->compileNode($node($handle))))->toBe(fl_mf_token_set($classes), $handle)
            ->and($node($handle))->not->toHaveKey('extra')
            ->and([$node($handle)['style']['paddingX'], $node($handle)['style']['paddingY']])->toBe(['10', '4']);
    }
    expect(fl_mf_token_set($compiler->compileNode($node('primary'))))->toBe(fl_mf_token_set(FL_BUTTON_STYLE_PRIMARY))
        ->and($node('primary'))->not->toHaveKey('extra')
        ->and($node('primary')['style'])->not->toHaveKey('buttonSize')
        ->and([$node('primary')['style']['paddingX'], $node('primary')['style']['paddingY']])->toBe(['5', '2.5']);
});

it('offers the icon element\'s drawing as an option of its own, the library\'s arrow by default, or a drawing kept in the preset (P13)', function () {
    expect(fl_button_style()->options())->toBe([
        'icon' => [
            'label' => 'Icon',
            'values' => [['value' => 'arrow-right', 'label' => 'Arrow →'], ['value' => 'arrow-up-right', 'label' => 'Arrow ↗'], ['value' => 'chevron-right', 'label' => 'Chevron ›']],
            'default' => 'arrow-right',
            'section' => 'icon',
            'node' => ['icon'],
            // Or a drawing of its own, kept in the preset (a Figma button's icon, C15).
            'custom' => 'svg',
        ],
    ]);
});

it('has no toggles: the default flag is the preset-level isDefault (contract §6.3)', function () {
    expect(fl_button_style()->toggles())->toBe([]);
});

it('previews a placeholder label and reads no content', function () {
    expect(fl_mf_prop_shape(fl_button_style()))->toBe(['label' => ['text', null]])
        ->and(fl_mf_placeholders(fl_button_style()))->toBe(['label' => 'Get started'])
        ->and(fl_button_style()->samples())->toBe([]);
});

it('canonicalizes empty settings to the option defaults', function () {
    expect(SettingsValidator::canonicalize(fl_button_style(), 'default', [], fl_mf_registry()))->toBe([
        'nodes' => [], 'toggles' => [], 'options' => ['icon' => 'arrow-right'], 'refs' => [], 'samples' => [],
    ]);
});
