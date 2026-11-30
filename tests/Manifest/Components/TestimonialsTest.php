<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/support.php';

// The Testimonials manifest (docs/specs/P2-CONTRACTS.md §1, §5): its three variant trees, the card style ref,
// toggle, props, placeholders and repeat config. The shared checks of every component live in
// AllComponentsTest.php; this file pins the Testimonials-specific decisions.

// Pre:  none
// Post: returns the loaded Testimonials definition
function fl_testimonials(): ComponentDefinition
{
    return fl_mf_library()->get('testimonials');
}

// Pre:  $variant is a Testimonials variant
// Post: returns node id => [tag, parent, hidden, fragment] in pre-order
function fl_testimonials_shape(string $variant): array
{
    return array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['hidden'], $n['fragment']],
        array_column(fl_testimonials()->nodes($variant), null, 'id'),
    );
}

it('identifies the Testimonials and their Craft wiring', function () {
    $testimonials = fl_testimonials();

    expect([$testimonials->handle(), $testimonials->name(), $testimonials->category(), $testimonials->icon(), $testimonials->settingsVersion()])->toBe(['testimonials', 'Testimonials', 'modules', 'testimonials', 1])
        ->and($testimonials->craft())->toBe(['entryType' => 'fl_testimonials_module', 'engine' => 'modules', 'presetField' => 'fl_testimonials_layout', 'global' => null])
        ->and($testimonials->variantNames())->toBe(['grid', 'scroll', 'vertical']);
});

it('has the variant trees, with one row wrapper node for both scroll rows', function () {
    $heading = [
        'section' => ['div', null, false, null],
        'heading' => ['div', 'section', false, 'heading'],
        'heading.chip' => ['span', 'heading', false, 'heading'],
        'heading.chipIcon' => ['img', 'heading.chip', false, 'heading'],
        'heading.title' => ['h2', 'heading', false, 'heading'],
        'heading.subtitle' => ['p', 'heading', false, 'heading'],
        'heading.description' => ['div', 'heading', false, 'heading'],
    ];

    expect(fl_testimonials_shape('grid'))->toBe($heading + [
        'container' => ['div', 'section', false, null],
    ])
        ->and(fl_testimonials_shape('scroll'))->toBe($heading + [
            'rowWrapper' => ['div', 'section', false, null],
            'track' => ['div', 'rowWrapper', false, null],
            'cardSlot' => ['div', 'track', false, null],
            'marquee.pause' => ['button', 'rowWrapper', false, 'marqueeControl'],
            'marquee.pauseIcon' => ['svg', 'marquee.pause', false, 'marqueeControl'],
            'marquee.playIcon' => ['svg', 'marquee.pause', false, 'marqueeControl'],
            'trackReverse' => ['div', 'rowWrapper', false, null],
        ])
        ->and(fl_testimonials_shape('vertical'))->toBe($heading + [
            'grid' => ['div', 'section', false, null],
            'marquee.pause' => ['button', 'grid', false, 'marqueeControl'],
            'marquee.pauseIcon' => ['svg', 'marquee.pause', false, 'marqueeControl'],
            'marquee.playIcon' => ['svg', 'marquee.pause', false, 'marqueeControl'],
            'col1' => ['div', 'grid', false, null],
            'col2' => ['div', 'grid', false, null],
            'col3' => ['div', 'grid', false, null],
        ]);
});

it('references the card style preset, overridable by the entry field', function () {
    expect(fl_testimonials()->refs())->toBe(['card' => [
        'label' => 'Card style', 'component' => 'testimonials-card', 'overridableBy' => 'card',
        'node' => ['section', 'container', 'track', 'trackReverse', 'grid', 'col1', 'col2', 'col3'],
    ]])
        ->and(fl_testimonials()->props()['card'])->toMatchArray(['type' => 'custom', 'source' => 'fl_testimonials_card', 'placeholder' => ''])
        ->and(fl_mf_library()->get('testimonials-card')->category())->toBe('styles');
});

it('declares no toggle: its nodes show and hide through their own visibility (P8)', function () {
    expect(fl_testimonials()->toggles())->toBe([]);
});

it('reads its props from the entry fields, plus the card avatar the list eager-loads (N21)', function () {
    expect(fl_mf_prop_shape(fl_testimonials()))->toBe([
        'heading.chip' => ['text', 'fl_section_titles.fl_chip_field.fl_simpleLabel'],
        'heading.chipIcon' => ['asset', 'fl_section_titles.fl_chip_field.fl_image'],
        'heading.title' => ['richText', 'fl_section_titles.fl_title_field.fl_inline_text'],
        'heading.subtitle' => ['richText', 'fl_section_titles.fl_subtitle_field.fl_inline_text'],
        'heading.description' => ['richText', 'fl_section_titles.fl_description_field.fl_simple_rich_text'],
        'items' => ['blocks', 'fl_testimonials'],
        'items.avatar' => ['asset', 'fl_image'],
        'card' => ['custom', 'fl_testimonials_card'],
    ]);
});

it('previews its placeholders, the items those of the card, and repeats them', function () {
    $placeholders = fl_mf_placeholders(fl_testimonials());

    expect(array_diff_key($placeholders, ['items' => true]))->toBe([
        'heading.chip' => 'New',
        'heading.chipIcon' => ['glyph' => 'sparkle'],
        'heading.title' => 'What our customers say',
        'heading.subtitle' => 'Loved by teams worldwide',
        'heading.description' => 'A short description introducing this set of testimonials.',
        'items.avatar' => '',
        'card' => '',
    ])
        ->and($placeholders['items'])->toBe(fl_mf_library()->get('testimonials-card')->props()['items']['placeholder'])
        ->and(fl_testimonials()->editor()['repeat'])->toBe(['prop' => 'items', 'default' => 6, 'min' => 1, 'max' => 12])
        ->and(fl_testimonials()->samples())->toBe([]);
});

it('canonicalizes empty settings to empty sections and keeps a card ref', function () {
    $uid = '3c2b1a09-8f7e-4d6c-9b5a-4e3d2c1b0a9f';

    foreach (fl_testimonials()->variantNames() as $variant) {
        expect(SettingsValidator::canonicalize(fl_testimonials(), $variant, [], fl_mf_registry()))->toBe([
            'nodes' => [], 'toggles' => [], 'options' => [], 'refs' => [], 'samples' => [],
        ]);
    }
    expect(SettingsValidator::canonicalize(fl_testimonials(), 'scroll', ['refs' => ['card' => $uid]], fl_mf_registry())['refs'])->toBe(['card' => $uid]);
});
