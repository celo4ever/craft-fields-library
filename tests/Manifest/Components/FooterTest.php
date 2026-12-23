<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\manifest\SubProps;

require_once dirname(__DIR__) . '/support.php';

// The Footer manifest (docs/specs/P2-CONTRACTS.md §1, §5, §6.1): its tree, the social icon controls, style
// refs, toggles, props, placeholders and samples. The shared checks of every component live in
// AllComponentsTest.php; this file pins the Footer-specific decisions.

// Pre:  none
// Post: returns the loaded Footer definition
function fl_footer(): ComponentDefinition
{
    return fl_mf_library()->get('footer');
}

it('identifies the Footer and its Craft wiring, its presets grouped without and with a form', function () {
    $footer = fl_footer();

    expect([$footer->handle(), $footer->name(), $footer->category(), $footer->icon(), $footer->settingsVersion()])->toBe(['footer', 'Footer', 'globals', 'footer', 1])
        ->and($footer->craft())->toBe(['entryType' => null, 'engine' => null, 'presetField' => null, 'global' => 'fl_footer.fl_footer_dropdown'])
        ->and($footer->variantNames())->toBe(['default', 'form'])
        ->and(array_column($footer->variants(), 'label'))->toBe(['Without form', 'With form']);
});

// Pre:  $variant is a Footer variant
// Post: returns node id => [tag, parent, hidden, fragment] of $variant, in tree order
function fl_footer_shape(string $variant): array
{
    return array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['hidden'], $n['fragment']],
        array_column(fl_footer()->nodes($variant), null, 'id'),
    );
}

// The ids both variants share: the logo column's, the link columns' and the bottom bar's.
const FL_FOOTER_SHARED = [
    'columnsCol' => ['div', 'grid', false, null],
    'columnItem' => ['div', 'columnsCol', false, null],
    'columnHeader' => ['p', 'columnItem', false, null],
    'columnList' => ['ul', 'columnItem', false, 'links'],
    'columnList.link' => ['a', 'columnList', false, 'links'],
];
const FL_FOOTER_BOTTOM = [
    'footerHr' => ['hr', 'container', false, null],
    'footerBottom' => ['div', 'container', false, null],
    'copyright' => ['p', 'footerBottom', false, null],
    'privacyNav' => ['ul', 'footerBottom', false, 'links'],
    'privacyNav.link' => ['a', 'privacyNav', false, 'links'],
    'socialRowBottom' => ['div', 'footerBottom', false, null],
];

it('has the tree without form: an image panel and a contact, both hidden in a new preset, and no form', function () {
    expect(fl_footer_shape('default'))->toBe([
        'footer' => ['footer', null, false, null],
        'imagePanel' => ['div', 'footer', true, null],
        'image' => ['img', 'imagePanel', false, 'image'],
        'container' => ['div', 'footer', false, null],
        'grid' => ['div', 'container', false, null],
        'logoCol' => ['div', 'grid', false, null],
        'logo' => ['img', 'logoCol', false, null],
        'contact' => ['div', 'logoCol', true, null],
        'contactLabel' => ['p', 'contact', false, null],
        'phone' => ['p', 'contact', false, null],
        'phoneLink' => ['a', 'phone', false, null],
        'email' => ['p', 'contact', false, null],
        'emailLink' => ['a', 'email', false, null],
        'address' => ['address', 'contact', false, null],
        'description' => ['p', 'logoCol', false, null],
        'socialRow' => ['div', 'logoCol', false, null],
        'socialIcon' => ['a', 'socialRow', false, null],
        'socialLabel' => ['span', 'socialIcon', false, null],
        'socialImage' => ['img', 'socialIcon', false, null],
        ...FL_FOOTER_SHARED,
        ...FL_FOOTER_BOTTOM,
    ]);
});

it('has the tree with form: the form box at the end of the grid, its intro and the form fragment', function () {
    $shape = fl_footer_shape('form');

    expect(array_slice($shape, 0, 7, true))->toBe([
        'footer' => ['footer', null, false, null],
        'container' => ['div', 'footer', false, null],
        'grid' => ['div', 'container', false, null],
        'logoCol' => ['div', 'grid', false, null],
        'logo' => ['img', 'logoCol', false, null],
        'description' => ['p', 'logoCol', false, null],
        'socialRow' => ['div', 'logoCol', false, null],
    ])
        ->and(array_intersect_key($shape, FL_FOOTER_SHARED + FL_FOOTER_BOTTOM))->toBe(FL_FOOTER_SHARED + FL_FOOTER_BOTTOM)
        ->and(array_intersect_key($shape, array_flip(['formBox', 'formIntro', 'formTitle', 'formText', 'form', 'form.input', 'form.submit'])))->toBe([
            'formBox' => ['div', 'grid', false, null],
            'formIntro' => ['div', 'formBox', false, null],
            'formTitle' => ['p', 'formIntro', false, null],
            'formText' => ['p', 'formIntro', false, null],
            'form' => ['div', 'formBox', false, 'form'],
            'form.input' => ['input', 'form.field', false, 'form'],
            'form.submit' => ['button', 'form.buttons', false, 'form'],
        ])
        ->and(array_keys($shape))->not->toContain('imagePanel', 'contact');
});

it('keeps the box controls of a div on the link lists, whatever their tags', function () {
    $div = fl_footer()->allowedGroups('default', 'columnsCol');

    expect(fl_footer()->allowedGroups('default', 'columnList'))->toBe($div)
        ->and(fl_footer()->allowedGroups('default', 'privacyNav'))->toBe($div)
        ->and(fl_footer()->allowedGroups('default', 'socialRow'))->toBe($div)
        ->and(fl_footer()->allowedGroups('default', 'socialRowBottom'))->toBe($div);
});

it('has none of the 2.6.0 newsletter\'s ids, and starts a new preset with the values its template drew: the image panel\'s cover, the description\'s type, the address\'s upright text and the social rows\' layout, each icon\'s label for screen readers only, and the focus ring on its links', function () {
    foreach (fl_footer()->variantNames() as $variant) {
        expect(array_filter(fl_footer()->nodeIds($variant), static fn (string $id): bool => str_starts_with($id, 'newsletter')))->toBe([], $variant);
    }
    expect(array_filter(array_keys(fl_footer()->props()), static fn (string $key): bool => str_starts_with($key, 'newsletter')))->toBe([])
        ->and(fl_footer()->initialSettings('default'))->toBe(['nodes' => [
            'imagePanel' => ['style' => ['position' => 'relative', 'visibility' => 'hidden']],
            'image' => ['style' => ['size' => 'full', 'position' => 'absolute', 'insetAll' => '0', 'objectFit' => 'cover']],
            'logo' => ['style' => ['containerDisplay' => 'block']],
            'contact' => ['style' => ['visibility' => 'hidden']],
            'phoneLink' => ['style' => fl_mf_ring()],
            'emailLink' => ['style' => fl_mf_ring()],
            'address' => ['style' => ['fontStyle' => 'normal']],
            'description' => ['style' => ['textStyle' => 'body-md', 'textSize' => 'text-sm', 'lineHeight' => '1.7143', 'textColor' => 'neutral-600', 'maxWidth' => '384px']],
            'socialRow' => ['style' => ['marginTop' => '4', 'containerDisplay' => 'flex', 'alignItems' => 'center', 'gap' => '3']],
            'socialIcon' => ['style' => ['overflow' => 'hidden', 'containerDisplay' => 'inline', ...fl_mf_ring()]],
            'socialLabel' => ['style' => ['textStyle' => 'body-md', 'cssVisibility' => 'screen-reader']],
            'socialImage' => ['style' => ['size' => 'full', 'containerDisplay' => 'block']],
            'columnHeader' => ['style' => ['containerDisplay' => 'block']],
            'columnList.link' => ['style' => fl_mf_ring()],
            'privacyNav.link' => ['style' => fl_mf_ring()],
            'socialRowBottom' => ['style' => ['containerDisplay' => 'flex', 'alignItems' => 'center', 'gap' => '3']],
        ]]);
});

it('rings a form option of the footer with a form as the Form module does', function () {
    expect(fl_footer()->node('form', 'form.option')['profile'])->toBe('form:option')
        ->and(fl_footer()->initialSettings('form')['nodes']['form.option'] ?? null)->toBe(['style' => fl_mf_ring('outside', 'optionFocus')]);
});

it('curates the social icon controls, the colour hovers being states of their groups', function () {
    expect(fl_footer()->allowedGroups('default', 'socialIcon'))->toBe(fl_mf_focusable([
        'containerDisplay', 'textColor', 'bgColor', 'borderRadius', 'borderWidth', 'borderColor', 'hoverEffect', 'imageWidth', 'imageHeight',
        'borderStyle', 'boxShadow', 'opacity', 'scale', 'rotate', 'translateY',
        'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
    ]))
        ->and(fl_mf_registry()->group('bgColor')['states'])->toBe(['hover', 'itemHover', 'groupHover', 'styleHover', 'itemFocus', 'styleFocus', 'focusInside', 'active', 'activeTab', 'focus', 'fieldFocus', 'invalid', 'fieldInvalid', 'disabled', 'pressed', 'currentSlide', 'expanded', 'inExpanded', 'closed', 'starting', 'paused', 'inPaused', 'scrolled', 'scrollHidden', 'inScrolled', 'stuck', 'inStuck', 'ended', 'inEnded', 'current'])
        ->and(fl_mf_registry()->group('borderColor')['states'])->toBe(['hover', 'itemHover', 'groupHover', 'styleHover', 'itemFocus', 'styleFocus', 'focusInside', 'active', 'activeTab', 'focus', 'fieldFocus', 'invalid', 'fieldInvalid', 'disabled', 'pressed', 'currentSlide', 'expanded', 'inExpanded', 'closed', 'starting', 'paused', 'inPaused', 'scrolled', 'scrollHidden', 'inScrolled', 'stuck', 'inStuck', 'ended', 'inEnded', 'current']);
});

it('lets the links reference a style preset, with no default style', function () {
    foreach (['columnList.link', 'privacyNav.link'] as $node) {
        $definition = fl_footer()->node('default', $node);
        expect($definition['styleRef'])->toBe(['button-style', 'link-style'])
            ->and($definition['defaultStyle'])->toBeFalse()
            ->and($definition['profile'])->toBe('link');
    }
});

it('declares where the social icon shows, owned by its node, each on by default (P8)', function () {
    expect(fl_footer()->toggles())->toBe([
        'social' => ['label' => 'Show in the logo column', 'default' => true, 'section' => 'visibility', 'node' => ['socialIcon']],
        'socialBottom' => ['label' => 'Show in the bottom bar', 'default' => true, 'section' => 'visibility', 'node' => ['socialIcon']],
    ]);
});

it('reads its props from the globals, and the item sub-props relative to one item', function () {
    $props = fl_footer()->props();

    expect(fl_mf_prop_shape(fl_footer()))->toBe([
        'logo' => ['asset', '@global:fl_company.fl_logo'],
        'description' => ['text', '@global:fl_footer.description'],
        'social' => ['blocks', '@global:fl_company.fl_social_media_collection'],
        'social.network' => ['text', 'fl_social_network'],
        'social.url' => ['link', 'fl_simple_url'],
        'social.icon' => ['asset', 'fl_image'],
        'columns' => ['blocks', '@global:fl_footer.fl_footer_columns'],
        'columns.header' => ['text', 'fl_footer_column_header.fl_simpleLabel'],
        'columns.headerHasLink' => ['custom', 'fl_footer_column_header.fl_light_switch'],
        'columns.headerLink' => ['link', 'fl_footer_column_header.fl_link'],
        'columns.links' => ['links', 'fl_link_collection'],
        'privacyLinks' => ['links', '@global:fl_footer.fl_privacy_links'],
        'copyright' => ['text', '@global:fl_company.name'],
        'form' => ['form', '@global:fl_footer.fl_form'],
        'formTitle' => ['text', '@global:fl_footer.formTitle'],
        'formText' => ['text', '@global:fl_footer.formText'],
        'image' => ['asset', '@global:fl_footer.image'],
        'phone' => ['text', '@global:fl_company.tel'],
        'email' => ['text', '@global:fl_company.mail'],
        'address' => ['address', '@global:fl_company.address'],
    ])
        ->and(SubProps::children('social', $props))->toBe(['social.network', 'social.url', 'social.icon'])
        ->and(SubProps::children('columns', $props))->toBe(['columns.header', 'columns.headerHasLink', 'columns.headerLink', 'columns.links']);
});

it('previews its placeholders', function () {
    expect(fl_mf_placeholders(fl_footer()))->toBe([
        'logo' => ['sample' => 'logo', 'alt' => 'YourBrand'],
        'description' => 'Short description about what your company does and what you stand for.',
        'social' => [
            ['url' => '#', 'network' => 'facebook'],
            ['url' => '#', 'network' => 'instagram'],
            ['url' => '#', 'network' => 'linkedin'],
        ],
        'social.url' => '#',
        'columns' => [
            ['header' => 'Product', 'links' => ['Features', 'Pricing', 'Changelog', 'Docs']],
            ['header' => 'Company', 'links' => ['About', 'Blog', 'Careers', 'Press']],
            ['header' => 'Legal', 'links' => ['Privacy', 'Terms', 'Cookies']],
        ],
        'columns.header' => 'Product',
        'columns.headerHasLink' => false,
        'columns.headerLink' => ['label' => 'Product', 'url' => '#'],
        'columns.links' => ['Features', 'Pricing', 'Changelog', 'Docs'],
        'privacyLinks' => [['label' => 'Privacy Policy', 'url' => '#'], ['label' => 'Terms of Service', 'url' => '#']],
        'copyright' => 'YourBrand',
        'form' => 'newsletter',
        'formTitle' => 'Get the latest news',
        'formText' => 'Product updates and new articles, once a month. No spam.',
        'image' => ['picture' => 5],
        'phone' => '0123 456 789',
        'email' => 'hello@example.com',
        'address' => ['Calle Mayor 1', '28013 Madrid'],
    ]);
});

it('previews the logo and the social icons with samples, renders the rule on the server, and has no background nodes', function () {
    expect(fl_footer()->samples())->toBe(['logo' => ['label' => 'Logo', 'kind' => 'asset'], 'socialIcon' => ['label' => 'Social icon', 'kind' => 'asset'], 'form' => ['label' => 'Form', 'kind' => 'form'], 'image' => ['label' => 'Image', 'kind' => 'asset']])
        ->and(fl_footer()->props()['form']['sample'])->toBe('form')
        ->and(fl_footer()->node('form', 'form')['sample'])->toBe('form')
        ->and(fl_footer()->props()['image']['sample'])->toBe('image')
        ->and(fl_footer()->node('default', 'image')['sample'])->toBe('image')
        ->and(fl_footer()->props()['logo']['sample'])->toBe('logo')
        ->and(fl_footer()->props()['social']['sample'])->toBe('socialIcon')
        ->and(fl_footer()->props()['social.icon']['sample'])->toBe('socialIcon')
        ->and(fl_footer()->node('default', 'logo')['sample'])->toBe('logo')
        ->and(fl_footer()->node('default', 'logoCol')['sample'])->toBeNull()
        ->and(fl_footer()->allowedGroups('default', 'logo'))->toBe(fl_mf_with_universal(['containerDisplay', 'imageHeight', 'imageWidth', 'maxWidth', 'objectFit', 'opacity', 'marginBottom']))
        ->and(fl_footer()->node('default', 'socialIcon')['sample'])->toBe('socialIcon')
        // The form fragment adds its parts as server nodes and its two preview states, errors and sent.
        ->and(array_column(fl_footer()->editor()['previewStates'], 'key'))->toBe(['formInvalid', 'formSent'])
        ->and(fl_footer()->editor()['serverNodes'])->toBe(['footerHr', ...array_map(static fn (string $part): string => "form.{$part}", ['sample', 'success', 'failure', 'rows', 'row', 'field', 'label', 'required', 'instructions', 'input', 'textarea', 'select', 'options', 'option', 'error', 'rowButtons', 'buttons', 'submit'])])
        ->and(array_filter(array_column(fl_footer()->nodes('default'), 'background')))->toBe([])
        ->and(array_filter(array_column(fl_footer()->nodes('form'), 'background')))->toBe([]);
});

it('canonicalizes empty settings to the toggle defaults', function () {
    expect(SettingsValidator::canonicalize(fl_footer(), 'default', [], fl_mf_registry()))->toBe([
        'nodes' => [], 'toggles' => ['social' => true, 'socialBottom' => true], 'options' => [], 'refs' => [], 'samples' => [],
    ]);
});
