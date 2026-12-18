<?php

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\presets\CarouselControlsUpgrade;
use celo4ever\fieldslibrary\presets\ShippedPresets;
use celo4ever\fieldslibrary\presets\TemplateLooksUpgrade;

require_once dirname(__DIR__) . '/support.php';

// The Carousel manifest (docs/specs/P2-CONTRACTS.md §1, §5, §6.1): its tree, the carousel toggles, props,
// placeholders and samples. The shared checks of every component live in AllComponentsTest.php; this file
// pins the Carousel-specific decisions.

// Pre:  none
// Post: returns the loaded Carousel definition
function fl_carousel(): ComponentDefinition
{
    return fl_mf_library()->get('carousel');
}

it('identifies the Carousel and its Craft wiring', function () {
    $carousel = fl_carousel();

    expect([$carousel->handle(), $carousel->name(), $carousel->category(), $carousel->icon(), $carousel->settingsVersion()])->toBe(['carousel', 'Carousel', 'modules', 'carousel', 1])
        ->and($carousel->craft())->toBe(['entryType' => 'fl_carousel_module', 'engine' => 'modules', 'presetField' => 'fl_carousel_style', 'global' => null])
        ->and($carousel->variantNames())->toBe(['default']);
});

it('has its tree: ids, tags, parents and hidden nodes, the chip a span', function () {
    $shape = array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['hidden'], $n['fragment']],
        array_column(fl_carousel()->nodes('default'), null, 'id'),
    );

    expect($shape)->toBe([
        'section' => ['div', null, false, null],
        'heading' => ['div', 'section', false, 'heading'],
        'heading.chip' => ['span', 'heading', false, 'heading'],
        'heading.chipIcon' => ['img', 'heading.chip', false, 'heading'],
        'heading.title' => ['h2', 'heading', false, 'heading'],
        'heading.subtitle' => ['p', 'heading', false, 'heading'],
        'heading.description' => ['div', 'heading', false, 'heading'],
        'wrapper' => ['div', 'section', false, null],
        'stage' => ['div', 'wrapper', false, null],
        'controls.rotation' => ['button', 'stage', false, 'carouselControls'],
        'controls.rotationPause' => ['svg', 'controls.rotation', false, 'carouselControls'],
        'controls.rotationPlay' => ['svg', 'controls.rotation', false, 'carouselControls'],
        'controls.prev' => ['button', 'stage', false, 'carouselControls'],
        'controls.prevIcon' => ['svg', 'controls.prev', false, 'carouselControls'],
        'controls.next' => ['button', 'stage', false, 'carouselControls'],
        'controls.nextIcon' => ['svg', 'controls.next', false, 'carouselControls'],
        'controls.dots' => ['div', 'stage', false, 'carouselControls'],
        'controls.dotButton' => ['button', 'controls.dots', false, 'carouselControls'],
        'controls.dot' => ['span', 'controls.dotButton', false, 'carouselControls'],
        'viewport' => ['div', 'stage', false, null],
        'track' => ['div', 'viewport', false, null],
        'cell' => ['div', 'track', false, null],
        'image' => ['img', 'cell', false, 'image'],
    ]);
});

it('declares the carousel toggles in order, owned by the slider wrapper, in the carousel section', function () {
    expect(fl_carousel()->toggles())->toBe([
        'wrapAround' => ['label' => 'Wrap around', 'default' => true, 'section' => 'carousel', 'node' => ['wrapper']],
        'autoPlay' => ['label' => 'Auto play', 'default' => false, 'section' => 'carousel', 'node' => ['wrapper']],
    ]);
});

it('offers the slide alignment and the rotation delay as options, centred every 3 s as the carousels always were (P15)', function () {
    expect(fl_carousel()->options())->toBe([
        'slideAlign' => ['label' => 'Slide alignment', 'values' => [['value' => 'start', 'label' => 'Start'], ['value' => 'center', 'label' => 'Center'], ['value' => 'end', 'label' => 'End']], 'default' => 'center', 'section' => 'carousel', 'node' => ['wrapper']],
        'rotationDelay' => ['label' => 'Each slide shows for', 'values' => [['value' => '3000', 'label' => '3 s'], ['value' => '5000', 'label' => '5 s'], ['value' => '8000', 'label' => '8 s']], 'default' => '3000', 'section' => 'carousel', 'node' => ['wrapper'], 'visibleWhen' => ['toggle' => ['autoPlay' => [true]]]],
    ]);
});

it('owns the carousel toggles by the slider wrapper, which holds the carousel root, and starts as the carousels looked: a carousel of 2.11.0 through the 2.12.0 and 2.19.0 upgrades, its controls with the media ring of 1.12.0 and the room for its row of dots below its slides', function () {
    $controls = CarouselControlsUpgrade::upgradeSettings('carousel', ['nodes' => [], 'toggles' => ['dots' => true, 'arrows' => true]]);
    $looked = TemplateLooksUpgrade::upgradeSettings('carousel', 'default', ['nodes' => ['heading.chipIcon' => ['style' => ['imageWidth' => '3.5', 'imageHeight' => '3.5']]] + $controls['nodes']]);
    // A new carousel's controls start with a focus ring since 1.10.0, the media ring since 1.12.0, where an upgraded one
    // keeps its box-shadow ring.
    foreach ($looked['nodes'] as $id => $node) {
        if (isset($node['style']['boxShadow']['focus'])) {
            unset($node['style']['boxShadow'], $node['style']['outlineStyle']);
            $looked['nodes'][$id]['style'] = $node['style'] + fl_mf_ring('media');
        }
    }
    // A new carousel's row of dots lets a click through since 1.12.0, its dots still targets.
    $looked['nodes']['controls.dots']['style']['pointerEvents'] = 'none';
    $looked['nodes']['controls.dotButton']['style']['pointerEvents'] = 'auto';
    // A new carousel's Carousel holds its row of dots and their ring below the slides (docs/specs/CAROUSEL.md).
    $looked['nodes']['wrapper']['style']['paddingBottom'] = '9';

    expect(fl_carousel()->node('default', 'wrapper'))->toMatchArray(['tag' => 'div', 'parent' => 'section'])
        ->and(array_unique(array_merge(...array_column(fl_carousel()->toggles(), 'node'))))->toBe(['wrapper'])
        ->and(SettingsValidator::canonicalize(fl_carousel(), 'default', fl_carousel()->initialSettings('default'), fl_mf_registry())['nodes'])
        ->toEqual(SettingsValidator::canonicalize(fl_carousel(), 'default', $looked, fl_mf_registry())['nodes']);
});

it('makes its controls elements a preset styles: round buttons, a row of dots, a dot that takes the current slide', function () {
    $nodes = array_column(fl_carousel()->nodes('default'), null, 'id');
    $dot = fl_carousel()->allowedGroups('default', 'controls.dot');

    expect(array_map(static fn (string $id): array => [$nodes[$id]['label'], $nodes[$id]['profile']], ['controls.rotation', 'controls.prev', 'controls.next', 'controls.dots', 'controls.dotButton', 'controls.dot', 'viewport']))
        ->toBe([['Rotation control', 'button'], ['Previous arrow', 'button'], ['Next arrow', 'button'], ['Dots', 'tag:div'], ['Dot target', 'button'], ['Dot', 'carousel:dot'], ['Viewport', 'carousel:viewport']])
        ->and(fl_carousel()->allowedGroups('default', 'controls.prev'))->toContain('bgColor', 'textColor', 'imageWidth', 'borderRadius', 'boxShadow', 'position', 'top', 'zIndex', 'translateY')
        ->and(fl_carousel()->allowedGroups('default', 'controls.prev'))->not->toContain('paddingX', 'buttonVariant', 'containerDisplay')
        ->and(fl_carousel()->allowedGroups('default', 'controls.dots'))->toBe(fl_mf_with_universal(['gap', 'gapX', 'gapY', 'containerDisplay', 'flexWrap', 'justifyContent', 'marginTop', 'marginBottom']))
        ->and($dot)->toContain('bgColor', 'opacity', 'imageWidth', 'scale');
});

it('lets a click through its row of dots to what lies under it, each dot a target a visitor can click and reach with the keyboard, in both layouts', function () {
    foreach (['carousel', 'hero-carousel'] as $handle) {
        $definition = fl_mf_library()->get($handle);
        $nodes = $definition->initialSettings('default')['nodes'];
        $button = $definition->node('default', 'controls.dotButton');

        expect($nodes['controls.dots']['style']['pointerEvents'])->toBe('none', $handle)
            ->and($nodes['controls.dotButton']['style']['pointerEvents'])->toBe('auto', $handle)
            ->and([$button['tag'], Registry::takesControlState('focus', (string) $button['profile'], (string) $button['tag'], (bool) ($button['focusable'] ?? false))])->toBe(['button', true]);
    }
});

it('ships every preset of both carousels with its row of dots letting a click through and its dots targets', function () {
    $root = dirname(__DIR__, 3) . '/src/components';
    $entries = ShippedPresets::loadDirs(["{$root}/carousel", "{$root}/hero-carousel"]);
    $pointers = array_map(static fn (array $entry): array => [
        "{$entry['component']}/{$entry['handle']}",
        $entry['settings']['nodes']['controls.dots']['style']['pointerEvents'] ?? null,
        $entry['settings']['nodes']['controls.dotButton']['style']['pointerEvents'] ?? null,
    ], $entries);

    expect($pointers)->toBe(array_map(static fn (array $pointer): array => [$pointer[0], 'none', 'auto'], $pointers))
        ->and(count($pointers))->toBe(6);
});

it('takes the current slide\'s look on its dot only, which every other element refuses', function () {
    $current = static fn (string $id): array => array_column(SettingsValidator::validate(fl_carousel(), 'default', ['nodes' => [$id => ['style' => ['opacity' => ['currentSlide' => '100']]]]], fl_mf_registry())->errors(), 'code');

    expect($current('controls.dot'))->toBe([])
        ->and($current('controls.prev'))->toBe(['state_not_allowed'])
        ->and($current('cell'))->toBe(['state_not_allowed']);
});

it('reads its props from the entry fields', function () {
    expect(fl_mf_prop_shape(fl_carousel()))->toBe([
        'heading.chip' => ['text', 'fl_section_titles.fl_chip_field.fl_simpleLabel'],
        'heading.chipIcon' => ['asset', 'fl_section_titles.fl_chip_field.fl_image'],
        'heading.title' => ['richText', 'fl_section_titles.fl_title_field.fl_inline_text'],
        'heading.subtitle' => ['richText', 'fl_section_titles.fl_subtitle_field.fl_inline_text'],
        'heading.description' => ['richText', 'fl_section_titles.fl_description_field.fl_simple_rich_text'],
        'slides' => ['assets', 'fl_image_multiple'],
    ]);
});

it('previews its placeholders', function () {
    expect(fl_mf_placeholders(fl_carousel()))->toBe([
        'heading.chip' => 'New',
        'heading.chipIcon' => ['glyph' => 'sparkle'],
        'heading.title' => 'See it in action',
        'heading.subtitle' => 'A closer look',
        'heading.description' => 'A short description introducing this set of images.',
        'slides' => [
            ['picture' => 1, 'alt' => 'Slide 1'],
            ['picture' => 2, 'alt' => 'Slide 2'],
            ['picture' => 3, 'alt' => 'Slide 3'],
            ['picture' => 4, 'alt' => 'Slide 4'],
            ['picture' => 5, 'alt' => 'Slide 5'],
        ],
    ]);
});

it('previews the slides with the slide sample, and has no background nodes', function () {
    expect(fl_carousel()->samples())->toBe(['slide' => ['label' => 'Sample slide', 'kind' => 'asset']])
        ->and(fl_carousel()->props()['slides']['sample'])->toBe('slide')
        ->and(fl_carousel()->node('default', 'image')['sample'])->toBe('slide')
        ->and(array_filter(array_column(fl_carousel()->nodes('default'), 'background')))->toBe([]);
});

it('has no repeat config, and marks its rotation control and its icons paused as its runtime does', function () {
    expect(fl_carousel()->editor())->toBe(['previewStates' => [], 'repeat' => null, 'variants' => [], 'serverNodes' => [], 'tabs' => false, 'active' => [], 'states' => [
        'paused' => ['controls.rotation'], 'inPaused' => ['controls.rotationPause', 'controls.rotationPlay'],
    ]]);
});

it('canonicalizes empty settings to the toggle defaults', function () {
    expect(SettingsValidator::canonicalize(fl_carousel(), 'default', [], fl_mf_registry()))->toBe([
        'nodes' => [], 'toggles' => ['wrapAround' => true, 'autoPlay' => false], 'options' => ['slideAlign' => 'center', 'rotationDelay' => '3000'], 'refs' => [], 'samples' => [],
    ]);
});
