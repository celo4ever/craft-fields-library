<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/support.php';

// The Feature manifest (docs/specs/P2-CONTRACTS.md §1, §5, §6.4): its three variant trees, the grid button and
// the list link, toggles, props, placeholders, repeat config and samples. The shared checks of every
// component live in AllComponentsTest.php; this file pins the Feature-specific decisions.

// The heading subtree every variant shares.
const FL_FEATURE_HEADING = [
    'section' => ['div', null, false, null],
    'heading' => ['div', 'section', false, 'heading'],
    'heading.chip' => ['span', 'heading', false, 'heading'],
    'heading.chipIcon' => ['img', 'heading.chip', false, 'heading'],
    'heading.title' => ['h2', 'heading', false, 'heading'],
    'heading.subtitle' => ['p', 'heading', false, 'heading'],
    'heading.description' => ['div', 'heading', false, 'heading'],
];

// Pre:  none
// Post: returns the loaded Feature definition
function fl_feature(): ComponentDefinition
{
    return fl_mf_library()->get('feature');
}

// Pre:  $variant is a Feature variant
// Post: returns node id => [tag, parent, hidden, fragment] for every node of $variant
function fl_feature_shape(string $variant): array
{
    return array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['hidden'], $n['fragment']],
        array_column(fl_feature()->nodes($variant), null, 'id'),
    );
}

it('identifies the Features component and its Craft wiring', function () {
    $feature = fl_feature();

    expect([$feature->handle(), $feature->name(), $feature->category(), $feature->icon(), $feature->settingsVersion()])->toBe(['feature', 'Features', 'modules', 'feature', 1])
        ->and($feature->craft())->toBe(['entryType' => 'fl_features_module', 'engine' => 'modules', 'presetField' => 'fl_feature_style', 'global' => null])
        ->and($feature->variantNames())->toBe(['grid', 'list', 'split']);
});

it('has the variant trees: ids, tags, parents and hidden nodes', function () {
    expect(fl_feature_shape('grid'))->toBe(FL_FEATURE_HEADING + [
        'grid' => ['div', 'section', false, null],
        'item' => ['div', 'grid', false, null],
        'image' => ['img', 'item', false, 'image'],
        'image.animation' => ['div', 'image', false, 'image'],
        'image.animation.pause' => ['button', 'image', false, 'image'],
        'image.animation.pauseIcon' => ['svg', 'image.animation.pause', false, 'image'],
        'image.animation.playIcon' => ['svg', 'image.animation.pause', false, 'image'],
        'featureTitle' => ['h3', 'item', false, null],
        'featureDescription' => ['div', 'item', false, null],
        'button' => ['a', 'item', false, 'button'],
    ])
        ->and(fl_feature_shape('list'))->toBe(FL_FEATURE_HEADING + [
            'list' => ['div', 'section', false, null],
            'item' => ['div', 'list', false, null],
            'number' => ['span', 'item', false, null],
            'text' => ['div', 'item', false, null],
            'featureTitle' => ['h3', 'text', false, null],
            'featureDescription' => ['div', 'text', false, null],
            'link' => ['a', 'text', false, 'button'],
        ])
        ->and(fl_feature_shape('split'))->toBe(FL_FEATURE_HEADING + [
            'row' => ['div', 'section', false, null],
            'contentCol' => ['div', 'row', false, null],
            'item' => ['div', 'contentCol', false, null],
            'check' => ['span', 'item', false, null],
            'checkIcon' => ['svg', 'check', false, null],
            'text' => ['div', 'item', false, null],
            'featureTitle' => ['h3', 'text', false, null],
            'featureDescription' => ['div', 'text', false, null],
            'imageCol' => ['div', 'row', false, null],
            'image' => ['img', 'imageCol', false, 'image'],
            'image.video' => ['video', 'image', false, 'image'],
            'image.video.pause' => ['button', 'image', false, 'image'],
            'image.video.pauseIcon' => ['svg', 'image.video.pause', false, 'image'],
            'image.video.resumeIcon' => ['svg', 'image.video.pause', false, 'image'],
            'image.animation' => ['div', 'image', false, 'image'],
            'image.animation.pause' => ['button', 'image', false, 'image'],
            'image.animation.pauseIcon' => ['svg', 'image.animation.pause', false, 'image'],
            'image.animation.playIcon' => ['svg', 'image.animation.pause', false, 'image'],
        ]);
});

it('styles the grid button and the list link with the button profile and a style preset ref, the link with no default style', function () {
    expect(fl_feature()->node('grid', 'button'))->toMatchArray(['profile' => 'button', 'styleRef' => ['button-style', 'link-style'], 'defaultStyle' => true])
        ->and(fl_feature()->node('list', 'link'))->toMatchArray(['profile' => 'button', 'styleRef' => ['button-style', 'link-style'], 'defaultStyle' => false]);
});

it('declares no toggle: its nodes show and hide through their own visibility (P8)', function () {
    expect(fl_feature()->toggles())->toBe([]);
});

it('reads the heading and the blocks from the entry fields, each item prop relative to one block', function () {
    expect(fl_mf_prop_shape(fl_feature()))->toBe([
        'heading.chip' => ['text', 'fl_section_titles.fl_chip_field.fl_simpleLabel'],
        'heading.chipIcon' => ['asset', 'fl_section_titles.fl_chip_field.fl_image'],
        'heading.title' => ['richText', 'fl_section_titles.fl_title_field.fl_inline_text'],
        'heading.subtitle' => ['richText', 'fl_section_titles.fl_subtitle_field.fl_inline_text'],
        'heading.description' => ['richText', 'fl_section_titles.fl_description_field.fl_simple_rich_text'],
        'items' => ['blocks', 'fl_features'],
        'items.title' => ['text', 'fl_simpleLabel'],
        'items.description' => ['richText', 'fl_simple_rich_text'],
        'items.link' => ['link', 'fl_link'],
        'items.image' => ['asset', 'fl_image'],
        'items.animation' => ['animation', 'fl_animation'],
        'showcase' => ['asset', 'fl_image_video'],
        'showcaseAnimation' => ['animation', 'fl_animation'],
    ]);
});

it('previews its placeholders, the items keyed by sub-prop name', function () {
    $item = static fn (string $title, string $description, string $glyph): array => ['title' => $title, 'description' => $description, 'link' => ['label' => 'Learn more', 'url' => '#'], 'image' => ['glyph' => $glyph]];

    expect(fl_mf_placeholders(fl_feature()))->toBe([
        'heading.chip' => 'New',
        'heading.chipIcon' => ['glyph' => 'sparkle'],
        'heading.title' => 'Why choose us',
        'heading.subtitle' => 'Built for scale',
        'heading.description' => 'A short description introducing this set of features.',
        'items' => [
            $item('Fast & Reliable', 'Built for speed. Our infrastructure handles millions of requests without breaking a sweat.', 'bolt'),
            $item('Secure by Default', 'End-to-end encryption and zero-trust architecture keep your data safe at every layer.', 'shield'),
            $item('Easy to Integrate', 'Connect with your existing stack in minutes. REST API, webhooks, and native SDKs for every platform.', 'link'),
            $item('Always Available', '99.99% uptime SLA backed by a global network of redundant nodes across 20+ data centers.', 'clock'),
        ],
        'showcase' => ['picture' => 4],
    ]);
});

it('repeats the items, six by default in the list variant', function () {
    expect(fl_feature()->editor())->toBe([
        'previewStates' => [],
        'repeat' => ['prop' => 'items', 'default' => 4, 'min' => 1, 'max' => 8],
        'variants' => ['list' => ['repeat' => ['prop' => 'items', 'default' => 6, 'min' => 1, 'max' => 8]]],
        'serverNodes' => [],
        'tabs' => false,
        'active' => [],
        // The grid's items take an animation; the split's showcase a video and an animation.
        'states' => [
            'paused' => ['image.animation.pause', 'image.video.pause'],
            'inPaused' => ['image.animation.pauseIcon', 'image.animation.playIcon', 'image.video.pauseIcon', 'image.video.resumeIcon'],
        ],
    ]);
});

it('previews the item image and the split showcase with samples, and has no background nodes', function () {
    expect(fl_feature()->samples())->toBe(['itemImage' => ['label' => 'Preview image', 'kind' => 'asset'], 'showcase' => ['label' => 'Showcase image', 'kind' => 'asset']])
        ->and(fl_feature()->node('grid', 'image')['sample'])->toBe('itemImage')
        ->and(fl_feature()->node('split', 'image')['sample'])->toBe('showcase')
        ->and(fl_feature()->props()['items.image']['sample'])->toBe('itemImage')
        ->and(fl_feature()->props()['showcase']['sample'])->toBe('showcase')
        ->and(fl_feature()->props()['items']['sample'])->toBeNull();
    foreach (fl_feature()->variantNames() as $variant) {
        expect(array_filter(array_column(fl_feature()->nodes($variant), 'background')))->toBe([]);
    }
});

it('canonicalizes empty settings to empty sections', function () {
    foreach (fl_feature()->variantNames() as $variant) {
        expect(SettingsValidator::canonicalize(fl_feature(), $variant, [], fl_mf_registry()))->toBe([
            'nodes' => [], 'toggles' => [], 'options' => [], 'refs' => [], 'samples' => [],
        ]);
    }
});
