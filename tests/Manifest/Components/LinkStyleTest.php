<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/support.php';

// The Link style manifest (docs/specs/P2-CONTRACTS.md §1, §5): one link node, its curated controls, the icon
// options and the preview label. The shared checks of every component live in AllComponentsTest.php; this
// file pins the Link-style-specific decisions.

// The link classes of the three shipped styles, the media ring under Focus over an image among them.
// underline-offset-4 is an accepted one-off that stays in
// extra (docs/internal/records/P1-RESIDUE-DECISIONS.md R3).
const FL_LINK_STYLE_SHIPPED = [
    'primary' => 'fl-text-body-md text-[var(--fl-ink)] hover:text-[var(--fl-ink-accent)] focus-visible:text-[var(--fl-ink-accent)] text-sm font-medium underline decoration-2 decoration-[var(--fl-ink-accent)] underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--fl-ink-accent)] focus-visible:outline-solid motion-safe:transition-[color] motion-safe:duration-[var(--fl-duration-fast)] ease-[var(--fl-ease-out)] [[data-fl-media][data-fl-media]_&]:focus-visible:outline-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-offset-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-solid [[data-fl-media][data-fl-media]_&]:focus-visible:outline-black [[data-fl-media][data-fl-media]_&]:focus-visible:shadow-[0px_0px_0px_2px_#ffffff]',
    'secondary' => 'fl-text-body-md text-[var(--fl-ink-muted)] hover:text-[var(--fl-ink)] focus-visible:text-[var(--fl-ink)] text-sm font-medium underline decoration-1 decoration-[var(--fl-neutral-300)] hover:decoration-[var(--fl-ink-muted)] focus-visible:decoration-[var(--fl-ink-muted)] underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--fl-ink-accent)] focus-visible:outline-solid motion-safe:transition-[color,text-decoration-color] motion-safe:duration-[var(--fl-duration-fast)] ease-[var(--fl-ease-out)] [[data-fl-media][data-fl-media]_&]:focus-visible:outline-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-offset-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-solid [[data-fl-media][data-fl-media]_&]:focus-visible:outline-black [[data-fl-media][data-fl-media]_&]:focus-visible:shadow-[0px_0px_0px_2px_#ffffff]',
    'bold' => 'fl-text-body-md text-[var(--fl-ink)] hover:text-[var(--fl-ink-accent)] focus-visible:text-[var(--fl-ink-accent)] text-base font-bold underline decoration-2 decoration-[var(--fl-ink)] underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--fl-ink-accent)] focus-visible:outline-solid motion-safe:transition-[color] motion-safe:duration-[var(--fl-duration-fast)] ease-[var(--fl-ease-out)] [[data-fl-media][data-fl-media]_&]:focus-visible:outline-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-offset-2 [[data-fl-media][data-fl-media]_&]:focus-visible:outline-solid [[data-fl-media][data-fl-media]_&]:focus-visible:outline-black [[data-fl-media][data-fl-media]_&]:focus-visible:shadow-[0px_0px_0px_2px_#ffffff]',
];

// Pre:  none
// Post: returns the loaded Link style definition
function fl_link_style(): ComponentDefinition
{
    return fl_mf_library()->get('link-style');
}

it('identifies the Link style, a style with no Craft wiring', function () {
    $style = fl_link_style();

    expect([$style->handle(), $style->name(), $style->category(), $style->icon(), $style->settingsVersion()])->toBe(['link-style', 'Link style', 'styles', 'link-style', 1])
        ->and($style->craft())->toBe(['entryType' => null, 'engine' => null, 'presetField' => null, 'global' => null])
        ->and($style->variantNames())->toBe(['default']);
});

it('has a link node that references nothing and takes no background, and its «Icon» element inside it, hidden in a new style (P13)', function () {
    expect(fl_link_style()->nodeIds('default'))->toBe(['link', 'icon'])
        ->and(fl_link_style()->node('default', 'link'))->toMatchArray(['tag' => 'a', 'parent' => null, 'hidden' => false, 'styleRef' => null, 'defaultStyle' => false, 'background' => false])
        ->and(fl_link_style()->node('default', 'icon'))->toMatchArray(['tag' => 'svg', 'profile' => 'tag:span', 'parent' => 'link', 'hidden' => true, 'styleRef' => null, 'background' => false])
        ->and(fl_link_style()->allowedGroups('default', 'icon'))->toBe(fl_mf_with_universal([
            'imageWidth', 'imageHeight', 'textColor', 'opacity', 'order', 'alignSelf', 'flexShrink', 'translateX', 'translateY', 'scale', 'rotate',
            'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
        ]));
});

it('curates its controls, the text colour hover being a state of its group, then the P7 and the J8 groups, the focus ring\'s and the media ring\'s band', function () {
    expect(fl_link_style()->allowedGroups('default', 'link'))->toBe(fl_mf_with_universal([
        'textColor', 'textDecoration', 'textDecorationThickness', 'textUnderlineOffset', 'textDecorationColor', 'gap', 'alignItems', 'textSize', 'fontWeight', 'linkHoverEffect', 'fxOrigin', 'fxDistance', 'fxGap', 'fxDuration', 'fxEase',
        'underlineThickness', 'underlineColor', 'underlinePosition', 'underlineOpacity',
        'opacity', 'scale', 'translateX', 'translateY',
        'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
        'textStyle', 'lineHeight', 'letterSpacing', 'textTransform', 'textWrap', 'containerDisplay', 'paddingBottom',
        'borderWidth', 'borderWidthY', 'borderWidthX', 'borderWidthTop', 'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft',
        'borderStyle', 'borderColor',
        ...Registry::FOCUS_RING_GROUPS, 'boxShadow',
    ]))
        ->and(fl_mf_registry()->group('textColor')['states'])->toBe(['hover', 'itemHover', 'groupHover', 'styleHover', 'itemFocus', 'styleFocus', 'focusInside', 'active', 'activeTab', 'focus', 'fieldFocus', 'invalid', 'fieldInvalid', 'disabled', 'pressed', 'expanded', 'inExpanded', 'closed', 'starting', 'paused', 'inPaused', 'scrolled', 'scrollHidden', 'inScrolled', 'stuck', 'inStuck', 'ended', 'inEnded', 'current']);
});

it('holds the shipped styles in its own groups, the underline offset its own too since 2.19.0', function () {
    $compiler = new Compiler(fl_mf_registry());

    foreach (FL_LINK_STYLE_SHIPPED as $handle => $classes) {
        $node = SettingsValidator::canonicalize(fl_link_style(), 'default', fl_mf_shipped_settings('link-style', $handle), fl_mf_registry())['nodes']['link'];
        expect(fl_mf_token_set($compiler->compileNode($node)))->toBe(fl_mf_token_set($classes), $handle)
            ->and($node)->not->toHaveKey('extra')
            ->and($node['style']['textUnderlineOffset'])->toBe('4', $handle);
    }
});

it('offers the icon element\'s drawing as an option of its own, the library\'s arrow by default, or a drawing kept in the preset (P13)', function () {
    expect(fl_link_style()->options())->toBe([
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

it('has no toggles', function () {
    expect(fl_link_style()->toggles())->toBe([]);
});

it('previews a placeholder label and reads no content', function () {
    expect(fl_mf_prop_shape(fl_link_style()))->toBe(['label' => ['text', null]])
        ->and(fl_mf_placeholders(fl_link_style()))->toBe(['label' => 'Learn more'])
        ->and(fl_link_style()->samples())->toBe([]);
});

it('canonicalizes empty settings to the option defaults', function () {
    expect(SettingsValidator::canonicalize(fl_link_style(), 'default', [], fl_mf_registry()))->toBe([
        'nodes' => [], 'toggles' => [], 'options' => ['icon' => 'arrow-right'], 'refs' => [], 'samples' => [],
    ]);
});
