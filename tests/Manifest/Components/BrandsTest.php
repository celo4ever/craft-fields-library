<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/support.php';

// The Brands manifest (docs/specs/P2-CONTRACTS.md §1, §5): its variant trees, toggle, props, placeholders,
// repeat config and the logo sample. The shared checks of every component live in AllComponentsTest.php;
// this file pins the Brands-specific decisions.

// Pre:  none
// Post: returns the loaded Brands definition
function fl_brands(): ComponentDefinition
{
    return fl_mf_library()->get('brands');
}

// Pre:  $variant is a Brands variant
// Post: returns node id => [tag, parent, hidden, fragment, sample] in pre-order
function fl_brands_shape(string $variant): array
{
    return array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['hidden'], $n['fragment'], $n['sample']],
        array_column(fl_brands()->nodes($variant), null, 'id'),
    );
}

it('identifies the Brands and their Craft wiring', function () {
    $brands = fl_brands();

    expect([$brands->handle(), $brands->name(), $brands->category(), $brands->icon(), $brands->settingsVersion()])->toBe(['brands', 'Brands', 'modules', 'brands', 1])
        ->and($brands->craft())->toBe(['entryType' => 'fl_brands_module', 'engine' => 'modules', 'presetField' => 'fl_brands_dropdown', 'global' => null])
        ->and($brands->variantNames())->toBe(['scroll', 'row', 'grid']);
});

it('has the variant trees: the scroll track, and the shared row/grid tree', function () {
    $heading = [
        'section' => ['div', null, false, null, null],
        'heading' => ['div', 'section', false, 'heading', null],
        'heading.chip' => ['span', 'heading', false, 'heading', null],
        'heading.chipIcon' => ['img', 'heading.chip', false, 'heading', null],
        'heading.title' => ['h2', 'heading', false, 'heading', null],
        'heading.subtitle' => ['p', 'heading', false, 'heading', null],
        'heading.description' => ['div', 'heading', false, 'heading', null],
    ];

    expect(fl_brands_shape('scroll'))->toBe($heading + [
        'strip' => ['div', 'section', false, null, null],
        'marquee.pause' => ['button', 'strip', false, 'marqueeControl', null],
        'marquee.pauseIcon' => ['svg', 'marquee.pause', false, 'marqueeControl', null],
        'marquee.playIcon' => ['svg', 'marquee.pause', false, 'marqueeControl', null],
        'wrapper' => ['div', 'strip', false, null, null],
        'track' => ['div', 'wrapper', false, null, null],
        'item' => ['div', 'track', false, null, null],
        'image' => ['img', 'item', false, 'image', 'logo'],
    ])
        ->and(fl_brands_shape('row'))->toBe($heading + [
            'wrapper' => ['div', 'section', false, null, null],
            'item' => ['div', 'wrapper', false, null, null],
            'image' => ['img', 'item', false, 'image', 'logo'],
        ])
        ->and(fl_brands_shape('grid'))->toBe(fl_brands_shape('row'));
});

it('puts the media ring on its strip\'s pause control: the logos pass under it, so a logo of any colour is its ground', function () {
    $ring = fl_mf_ring('media');

    expect(fl_brands()->node('scroll', 'marquee.pause')['initial']['focusRing'] ?? null)->toBe('media')
        ->and(fl_brands()->initialSettings('scroll')['nodes']['marquee.pause']['style'])->toMatchArray($ring)
        ->and(fl_mf_shipped_settings('brands', 'scroll')['nodes']['marquee.pause']['style'])->toMatchArray($ring);
});

it('declares no toggle: its nodes show and hide through their own visibility (P8)', function () {
    expect(fl_brands()->toggles())->toBe([]);
});

it('reads its props from the entry fields', function () {
    expect(fl_mf_prop_shape(fl_brands()))->toBe([
        'heading.chip' => ['text', 'fl_section_titles.fl_chip_field.fl_simpleLabel'],
        'heading.chipIcon' => ['asset', 'fl_section_titles.fl_chip_field.fl_image'],
        'heading.title' => ['richText', 'fl_section_titles.fl_title_field.fl_inline_text'],
        'heading.subtitle' => ['richText', 'fl_section_titles.fl_subtitle_field.fl_inline_text'],
        'heading.description' => ['richText', 'fl_section_titles.fl_description_field.fl_simple_rich_text'],
        'logos' => ['assets', 'fl_image_multiple'],
    ]);
});

it('previews its placeholders, and repeats the logo sample', function () {
    expect(fl_mf_placeholders(fl_brands()))->toBe([
        'heading.chip' => 'New',
        'heading.chipIcon' => ['glyph' => 'sparkle'],
        'heading.title' => 'Trusted by teams everywhere',
        'heading.subtitle' => 'Join thousands of companies',
        'heading.description' => 'A short description introducing this set of brand logos.',
    ])
        ->and(fl_brands()->props()['logos'])->toMatchArray(['placeholder' => null, 'sample' => 'logo'])
        ->and(fl_brands()->editor()['repeat'])->toBe(['prop' => 'logos', 'default' => 6, 'min' => 1, 'max' => 16]);
});

it('previews the logos with the logo sample, and has no background nodes', function () {
    expect(fl_brands()->samples())->toBe(['logo' => ['label' => 'Brand logo', 'kind' => 'asset']]);
    foreach (fl_brands()->variantNames() as $variant) {
        expect(array_filter(array_column(fl_brands()->nodes($variant), 'background')))->toBe([]);
    }
});

it('canonicalizes empty settings to empty sections', function () {
    foreach (fl_brands()->variantNames() as $variant) {
        expect(SettingsValidator::canonicalize(fl_brands(), $variant, [], fl_mf_registry()))->toBe([
            'nodes' => [], 'toggles' => [], 'options' => [], 'refs' => [], 'samples' => [],
        ]);
    }
});

it('styles the track on scroll only', function () {
    $result = SettingsValidator::validate(fl_brands(), 'row', ['nodes' => ['track' => ['extra' => 'animate-logos']]], fl_mf_registry());

    expect(fl_brands()->node('scroll', 'track'))->not->toBeNull()
        ->and(array_column($result->errors(), 'code'))->toBe(['unknown_node']);
});
