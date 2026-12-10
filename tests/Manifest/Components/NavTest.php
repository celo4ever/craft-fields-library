<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\manifest\SubProps;

require_once dirname(__DIR__) . '/support.php';

// The Nav manifest (docs/specs/P2-CONTRACTS.md §1, §5, §6.1): its three variant hierarchies, viewports,
// curated controls, style refs, toggles, options, preview states, props, placeholders and the logo sample.
// The shared checks of every component live in AllComponentsTest.php; this file pins the Nav-specific
// decisions.

// The mobile menu classes every Nav preset started from: its placement, which the template writes, then its look.
const FL_NAV_MOBILE_MENU = 'absolute top-full left-0 w-full bg-white border-t border-[var(--fl-neutral-200)]';

// A hamburger bar and a dropdown panel as the Nav presets draw them.
const FL_NAV_TOGGLE_BAR = 'w-6 h-0.5 bg-[var(--fl-neutral-800)]';
const FL_NAV_DROPDOWN_PANEL = 'w-44 bg-white border border-[var(--fl-neutral-200)] shadow-lg py-2 z-50';

// Pre:  $style is a style of node $id of the end variant
// Post: returns the classes it compiles to, once SettingsValidator has accepted it for that node's groups;
//       throws InvalidSettingsException otherwise
function fl_nav_classes(string $id, array $style): string
{
    $settings = SettingsValidator::canonicalize(fl_nav(), 'end', ['nodes' => [$id => ['style' => $style]]], fl_mf_registry());

    return (new Compiler(fl_mf_registry()))->compileNode($settings['nodes'][$id]);
}

// Pre:  none
// Post: returns the loaded Nav definition
function fl_nav(): ComponentDefinition
{
    return fl_mf_library()->get('nav');
}

it('identifies the Nav and its Craft wiring', function () {
    $nav = fl_nav();

    expect([$nav->handle(), $nav->name(), $nav->category(), $nav->icon(), $nav->settingsVersion()])->toBe(['nav', 'Nav', 'globals', 'nav', 1])
        ->and($nav->craft())->toBe(['entryType' => null, 'engine' => null, 'presetField' => null, 'global' => 'fl_global_nav.fl_nav_dropdown'])
        ->and($nav->variantNames())->toBe(['start', 'center', 'end']);
});

it('has the three variant hierarchies, every element its templates draw a node', function () {
    $shape = static fn (string $variant): array => array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['viewport'], $n['fragment']],
        array_column(fl_nav()->nodes($variant), null, 'id'),
    );
    $logo = static fn (string $parent): array => ['logoLink' => ['a', $parent, null, null], 'logo' => ['img', 'logoLink', null, null]];
    $links = static fn (string $parent): array => [
        'links' => ['div', $parent, 'desktop', null],
        'linkList' => ['ul', 'links', 'desktop', null],
        'linkItem' => ['li', 'linkList', 'desktop', null],
        'link' => ['a', 'linkItem', 'desktop', null],
        'dropdownItem' => ['li', 'linkList', 'desktop', null],
        'dropdownHeader' => ['div', 'dropdownItem', 'desktop', null],
        'dropdownHeaderLink' => ['a', 'dropdownHeader', 'desktop', null],
        'dropdownToggle' => ['button', 'dropdownHeader', 'desktop', null],
        'dropdown' => ['button', 'dropdownItem', 'desktop', null],
        'dropdownChevron' => ['svg', 'dropdown', 'desktop', null],
        'dropdownPanel' => ['div', 'dropdownItem', 'desktop', null],
        'dropdownLink' => ['a', 'dropdownPanel', 'desktop', null],
    ];
    $cta = static fn (string $parent): array => ['ctaWrap' => ['div', $parent, 'desktop', null], 'cta' => ['a', 'ctaWrap', null, 'button']];
    $bar = [
        'mobileBar' => ['div', 'container', 'mobile', null],
        'mobileCtaWrap' => ['div', 'mobileBar', 'mobile', null],
        'mobileToggle' => ['button', 'mobileBar', 'mobile', null],
        'barTop' => ['span', 'mobileToggle', 'mobile', null],
        'barMiddle' => ['span', 'mobileToggle', 'mobile', null],
        'barBottom' => ['span', 'mobileToggle', 'mobile', null],
    ];
    $menu = [
        'mobileMenu' => ['div', 'nav', 'mobile', null],
        'mobileLink' => ['a', 'mobileMenu', 'mobile', null],
        'mobileDropdown' => ['button', 'mobileMenu', 'mobile', null],
        'mobileDropdownChevron' => ['svg', 'mobileDropdown', 'mobile', null],
        'mobileDropdownList' => ['div', 'mobileMenu', 'mobile', null],
        'mobileDropdownLink' => ['a', 'mobileDropdownList', 'mobile', null],
        'mobileCta' => ['a', 'mobileMenu', 'mobile', 'button'],
    ];
    $root = ['nav' => ['nav', null, null, null], 'container' => ['div', 'nav', null, null]];

    expect($shape('start'))->toBe([...$root, 'logoGroup' => ['div', 'container', null, null], ...$logo('logoGroup'), ...$links('logoGroup'), ...$cta('container'), ...$bar, ...$menu])
        ->and($shape('center'))->toBe([...$root, ...$logo('container'), ...$links('container'), ...$cta('container'), ...$bar, ...$menu])
        ->and($shape('end'))->toBe([...$root, ...$logo('container'), ...$links('container'), ...$cta('links'), ...$bar, ...$menu]);
});

it('starts every node with the look its templates drew, and owns every toggle and option by a node of every variant', function () {
    $initial = fl_nav()->initialSettings('end')['nodes'];

    expect($initial['nav'])->toBe(['style' => ['position' => 'relative']])
        ->and($initial['linkList'])->toBe(['style' => ['containerDisplay' => ['base' => 'none', 'md' => 'flex'], 'alignItems' => 'center', 'gap' => '10']])
        ->and($initial['mobileMenu']['style']['containerDisplay'])->toBe(['base' => 'flex', 'closed' => 'none'])
        ->and($initial['dropdownPanel']['style']['opacity'])->toBe(['closed' => '0'])
        ->and($initial['barTop']['style']['rotate'])->toBe(['inExpanded' => '45'])
        ->and($initial['dropdownChevron']['style']['rotate'])->toBe(['inExpanded' => '180']);
    foreach (fl_nav()->variantNames() as $variant) {
        $ids = fl_nav()->nodeIds($variant);
        expect(array_keys(fl_nav()->initialSettings($variant)['nodes']))->toBe(array_keys(fl_nav()->initialSettings('end')['nodes']));
        foreach ([...fl_nav()->toggles(), ...fl_nav()->options()] as $setting) {
            expect(array_diff($setting['node'], $ids))->toBe([]);
        }
    }
});

it('puts the links on desktop, and the mobile menu and hamburger on mobile', function () {
    foreach (fl_nav()->variantNames() as $variant) {
        $byViewport = [];
        foreach (fl_nav()->nodes($variant) as $node) {
            $byViewport[$node['viewport'] ?? 'shared'][] = $node['id'];
        }

        expect($byViewport['desktop'])->toBe(['links', 'linkList', 'linkItem', 'link', 'dropdownItem', 'dropdownHeader', 'dropdownHeaderLink', 'dropdownToggle', 'dropdown', 'dropdownChevron', 'dropdownPanel', 'dropdownLink', 'ctaWrap'])
            ->and($byViewport['mobile'])->toBe(['mobileBar', 'mobileCtaWrap', 'mobileToggle', 'barTop', 'barMiddle', 'barBottom', 'mobileMenu', 'mobileLink', 'mobileDropdown', 'mobileDropdownChevron', 'mobileDropdownList', 'mobileDropdownLink', 'mobileCta'])
            ->and($byViewport['shared'])->toContain('cta');
    }
});

it('curates the panel, menu, toggle and bar controls, and compiles the looks the presets draw', function () {
    $div = fl_mf_registry()->profile('tag:div');
    $groups = static fn (string $id): array => fl_nav()->allowedGroups('end', $id);
    $bar = ['containerDisplay', 'bgColor', 'borderRadius', 'imageWidth', 'imageHeight', 'opacity', 'rotate', 'translateX', 'translateY', 'scale', 'transition', 'transitionDuration', 'transitionEase', 'transitionDelay'];

    expect($groups('dropdownPanel'))->toBe(fl_mf_with_universal([...$div, 'zIndex']))
        ->and($div)->toContain('boxShadow')
        ->and($groups('mobileMenu'))->toBe(fl_mf_with_universal([...$div, 'zIndex']))
        ->and($groups('mobileMenu'))->toContain('borderWidthTop')
        ->and($groups('mobileDropdown'))->toBe(fl_mf_with_universal([...$div, 'cursor']))
        ->and($groups('linkList'))->toBe(fl_mf_with_universal([...$div]))
        ->and($groups('barTop'))->toBe(fl_mf_with_universal($bar))
        ->and(fl_mf_token_set(fl_nav_classes('barTop', ['imageWidth' => '6', 'imageHeight' => '0.5', 'bgColor' => 'neutral-800'])))->toBe(fl_mf_token_set(FL_NAV_TOGGLE_BAR))
        ->and(fl_mf_token_set(fl_nav_classes('dropdownPanel', ['imageWidth' => '44', 'bgColor' => 'white', 'borderWidth' => 'thin', 'borderColor' => 'neutral-200', 'boxShadow' => 'lg', 'paddingY' => '2', 'zIndex' => '50'])))->toBe(fl_mf_token_set(FL_NAV_DROPDOWN_PANEL))
        ->and(fl_mf_token_set(fl_nav_classes('mobileMenu', ['position' => 'absolute', 'top' => 'full', 'left' => '0', 'imageWidth' => 'full', 'bgColor' => 'white', 'borderWidthTop' => 'thin', 'borderColor' => 'neutral-200'])))->toBe(fl_mf_token_set(FL_NAV_MOBILE_MENU))
        ->and(fl_mf_token_set(fl_nav_classes('barTop', ['translateY' => ['inExpanded' => '2'], 'rotate' => ['inExpanded' => '45']])))->toBe(['in-aria-expanded:rotate-45', 'in-aria-expanded:translate-y-2'])
        ->and(fl_mf_token_set(fl_nav_classes('mobileMenu', ['containerDisplay' => ['base' => 'flex', 'md' => 'none', 'closed' => 'none']])))->toBe(['flex', 'md:hidden', 'not-data-fl-open:hidden'])
        ->and(fl_mf_token_set(fl_nav_classes('nav', ['bgColor' => ['scrolled' => 'white/90'], 'translateY' => ['scrollHidden' => '-full']])))->toBe(['data-fl-scroll-hidden:-translate-y-full', 'data-fl-scrolled:bg-white/90']);
});

it('marks which nodes take each runtime state: the toggles open, what sits in them, the panels closed and appearing, the root as the page scrolls', function () {
    expect(fl_nav()->editor()['states'])->toBe([
        'expanded' => ['dropdown', 'dropdownToggle', 'mobileToggle', 'mobileDropdown'],
        'inExpanded' => ['dropdownChevron', 'mobileDropdownChevron', 'barTop', 'barMiddle', 'barBottom'],
        'closed' => ['dropdownPanel', 'mobileMenu', 'mobileDropdownList'],
        'starting' => ['dropdownPanel', 'mobileMenu', 'mobileDropdownList'],
        'scrolled' => ['nav'],
        'scrollHidden' => ['nav'],
    ])->and(fl_nav()->takesRuntimeState('closed', 'mobileMenu'))->toBeTrue()
        ->and(fl_nav()->takesRuntimeState('closed', 'mobileLink'))->toBeFalse();
});

it('lets every link and CTA reference a style preset, with the default button style on the CTAs only', function () {
    $styled = ['link', 'dropdown', 'dropdownHeaderLink', 'dropdownLink', 'cta', 'mobileLink', 'mobileDropdownLink', 'mobileCta'];

    foreach (fl_nav()->variantNames() as $variant) {
        foreach ($styled as $node) {
            $definition = fl_nav()->node($variant, $node);
            expect($definition['styleRef'])->toBe(['button-style', 'link-style'])
                ->and($definition['profile'])->toBe(in_array($node, ['cta', 'mobileCta'], true) ? 'button' : 'link')
                ->and($definition['defaultStyle'])->toBe(in_array($node, ['cta', 'mobileCta'], true));
        }
    }
});

it('declares one toggle, the mobile bar copy on the CTA: sticking and the scroll looks are the root\'s values', function () {
    expect(fl_nav()->toggles())->toBe([
        'ctaMobile' => ['label' => 'Show in the mobile bar', 'default' => false, 'section' => 'visibility', 'node' => ['cta']],
    ]);
});

it('offers the open trigger on the dropdown and its panel, how the phone menu shows a dropdown on the menu and its dropdowns, and the scroll distances on the nav', function () {
    expect(fl_nav()->options())->toBe([
        'openMode' => ['label' => 'Open trigger', 'values' => [['value' => 'hover', 'label' => 'Hover'], ['value' => 'click', 'label' => 'Click']], 'default' => 'hover', 'section' => 'interactions', 'node' => ['dropdown', 'dropdownPanel']],
        'mobileDropdowns' => ['label' => 'Dropdowns on phones', 'values' => [['value' => 'expand', 'label' => 'Expand'], ['value' => 'flatten', 'label' => 'Flatten']], 'default' => 'expand', 'section' => 'interactions', 'node' => ['mobileMenu', 'mobileDropdown']],
        'scrolledAfter' => ['label' => 'Scrolled after', 'values' => [['value' => '0', 'label' => '0 px'], ['value' => '20', 'label' => '20 px'], ['value' => '50', 'label' => '50 px'], ['value' => '100', 'label' => '100 px'], ['value' => '200', 'label' => '200 px']], 'default' => '20', 'section' => 'interactions', 'node' => ['nav']],
        'hideAfter' => ['label' => 'Hide on scroll after', 'values' => [['value' => '80', 'label' => '80 px'], ['value' => '160', 'label' => '160 px'], ['value' => '320', 'label' => '320 px'], ['value' => '640', 'label' => '640 px']], 'default' => '80', 'section' => 'interactions', 'node' => ['nav']],
    ]);
});

it('declares the preview states, labelled, with the nodes that reveal them: the desktop dropdown, the mobile menu and its dropdown', function () {
    expect(fl_nav()->editor())->toBe([
        'previewStates' => [
            ['key' => 'dropdownOpen', 'label' => 'Dropdowns open', 'reveals' => ['dropdownPanel'], 'states' => []],
            ['key' => 'mobileMenuOpen', 'label' => 'Mobile menu open', 'reveals' => ['mobileMenu'], 'states' => []],
            ['key' => 'mobileDropdownOpen', 'label' => 'Mobile dropdowns open', 'reveals' => ['mobileDropdownList'], 'states' => []],
        ],
        'repeat' => null,
        'variants' => [],
        'serverNodes' => [],
        'tabs' => false,
        'active' => [],
        'states' => [
            'expanded' => ['dropdown', 'dropdownToggle', 'mobileToggle', 'mobileDropdown'],
            'inExpanded' => ['dropdownChevron', 'mobileDropdownChevron', 'barTop', 'barMiddle', 'barBottom'],
            'closed' => ['dropdownPanel', 'mobileMenu', 'mobileDropdownList'],
            'starting' => ['dropdownPanel', 'mobileMenu', 'mobileDropdownList'],
            'scrolled' => ['nav'],
            'scrollHidden' => ['nav'],
        ],
    ])->and(fl_nav()->previewStateKeys())->toBe(['dropdownOpen', 'mobileMenuOpen', 'mobileDropdownOpen']);
});

it('reads its props from the globals (the site\'s name through the Company global\'s site), and the nav item sub-props relative to one fl_nav item', function () {
    $props = fl_nav()->props();

    expect(fl_mf_prop_shape(fl_nav()))->toBe([
        'logo' => ['asset', '@global:fl_company.fl_logo'],
        'companyName' => ['text', '@global:fl_company.name'],
        'siteName' => ['text', '@global:fl_company.site.name'],
        'items' => ['blocks', '@global:fl_global_nav.fl_nav'],
        'items.type' => ['text', 'type.handle'],
        'items.link' => ['link', 'fl_link'],
        'items.label' => ['text', 'fl_dropdown_header.fl_simpleLabel'],
        'items.hasLink' => ['custom', 'fl_dropdown_header.fl_light_switch'],
        'items.headerLink' => ['link', 'fl_dropdown_header.fl_link'],
        'items.children' => ['links', 'fl_link_collection'],
        'cta' => ['link', '@global:fl_global_nav.cta_link'],
    ])
        ->and(SubProps::children('items', $props))->toBe(['items.type', 'items.link', 'items.label', 'items.hasLink', 'items.headerLink', 'items.children']);
});

it('previews its placeholders, keyed by sub-prop', function () {
    $services = [['label' => 'Web Design', 'url' => '#'], ['label' => 'Development', 'url' => '#'], ['label' => 'Branding', 'url' => '#']];
    $link = static fn (string $label): array => ['type' => 'fl_entry_normalLink', 'link' => ['label' => $label, 'url' => '#']];

    expect(fl_mf_placeholders(fl_nav()))->toBe([
        'logo' => ['sample' => 'logo', 'alt' => 'YourBrand'],
        'companyName' => 'YourBrand',
        'siteName' => 'YourBrand',
        'items' => [
            $link('Home'),
            $link('About'),
            ['type' => 'fl_dropdown_link', 'link' => null, 'label' => 'Services', 'hasLink' => false, 'headerLink' => ['label' => 'Services', 'url' => '#'], 'children' => $services],
            $link('Contact'),
        ],
        'items.type' => 'fl_entry_normalLink',
        'items.link' => ['label' => 'Home', 'url' => '#'],
        'items.label' => 'Services',
        'items.hasLink' => false,
        'items.headerLink' => ['label' => 'Services', 'url' => '#'],
        'items.children' => [['label' => 'Web Design', 'url' => '#']],
        'cta' => ['label' => 'Get started', 'url' => '#'],
    ]);
});

it('previews the logo with the logo sample on the logo node of every variant, sized by its own controls, and has no background nodes', function () {
    expect(fl_nav()->samples())->toBe(['logo' => ['label' => 'Logo', 'kind' => 'asset']])
        ->and(fl_nav()->props()['logo']['sample'])->toBe('logo')
        ->and(fl_nav()->node('start', 'logoGroup')['sample'])->toBeNull();
    foreach (['start', 'center', 'end'] as $variant) {
        expect(fl_nav()->node($variant, 'logo')['sample'])->toBe('logo')
            ->and(fl_nav()->allowedGroups($variant, 'logo'))->toBe(fl_mf_with_universal(['imageHeight', 'imageWidth', 'maxWidth', 'objectFit', 'opacity', 'scale', 'transition', 'transitionDuration', 'transitionEase', 'transitionDelay']));
    }
    expect(fl_nav()->node('start', 'logo')['tag'])->toBe('img')
        ->and(array_filter(array_column(fl_nav()->nodes('end'), 'background')))->toBe([]);
});

it('gives the mobile CTA the default style', function () {
    expect(fl_nav()->node('end', 'mobileCta')['defaultStyle'])->toBeTrue()
        ->and(fl_nav()->node('end', 'mobileCta')['styleRef'])->toContain('button-style');
});

it('canonicalizes empty settings to the toggle and option defaults in every variant', function () {
    foreach (fl_nav()->variantNames() as $variant) {
        expect(SettingsValidator::canonicalize(fl_nav(), $variant, [], fl_mf_registry()))->toBe([
            'nodes' => [],
            'toggles' => ['ctaMobile' => false],
            'options' => ['openMode' => 'hover', 'mobileDropdowns' => 'expand', 'scrolledAfter' => '20', 'hideAfter' => '80'],
            'refs' => [],
            'samples' => [],
        ]);
    }
});
