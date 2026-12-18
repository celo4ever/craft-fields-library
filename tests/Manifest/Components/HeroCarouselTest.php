<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\render\NodeClasses;
use celo4ever\fieldslibrary\render\StyleRefs;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once dirname(__DIR__) . '/support.php';

// The Hero carousel manifest (docs/specs/P2-CONTRACTS.md §1, §5): its tree, toggles, props, placeholders and
// samples. The shared checks of every component live in AllComponentsTest.php; this file pins the Hero
// carousel decisions.

// Pre:  none
// Post: returns the loaded Hero carousel definition
function fl_hc(): ComponentDefinition
{
    return fl_mf_library()->get('hero-carousel');
}

it('identifies the Hero carousel and its Craft wiring', function () {
    $hc = fl_hc();

    expect([$hc->handle(), $hc->name(), $hc->category(), $hc->icon(), $hc->settingsVersion()])->toBe(['hero-carousel', 'Hero carousel', 'modules', 'hero-carousel', 1])
        ->and($hc->craft())->toBe(['entryType' => 'fl_hero_carousel_module', 'engine' => 'modules', 'presetField' => 'fl_hero_carousel_style', 'global' => null])
        ->and($hc->variantNames())->toBe(['default']);
});

it('has its tree: ids, tags, parents and hidden nodes', function () {
    $shape = array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['hidden'], $n['fragment']],
        array_column(fl_hc()->nodes('default'), null, 'id'),
    );

    expect($shape)->toBe([
        'section' => ['div', null, false, null],
        'slides' => ['div', 'section', false, null],
        'stage' => ['div', 'slides', false, null],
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
        'slide' => ['img', 'cell', false, 'image'],
        'overlay' => ['div', 'section', false, null],
        'content' => ['div', 'section', false, null],
        'titlesCol' => ['div', 'content', false, null],
        'heading.chip' => ['span', 'titlesCol', false, 'heading'],
        'heading.chipIcon' => ['img', 'heading.chip', false, 'heading'],
        'heading.title' => ['h1', 'titlesCol', false, 'heading'],
        'heading.subtitle' => ['p', 'titlesCol', false, 'heading'],
        'heading.description' => ['div', 'titlesCol', false, 'heading'],
        'buttonsRow' => ['div', 'titlesCol', false, null],
        'button' => ['a', 'buttonsRow', false, 'button'],
    ]);
});

it('styles the button with the button profile, a style preset ref and the default button style', function () {
    expect(fl_hc()->node('default', 'button'))->toMatchArray([
        'profile' => 'button', 'styleRef' => ['button-style', 'link-style'], 'defaultStyle' => true,
    ]);
});

it('declares the carousel behaviour toggles in order, owned by the root, in the carousel section', function () {
    expect(fl_hc()->toggles())->toBe([
        'wrapAround' => ['label' => 'Wrap around', 'default' => true, 'section' => 'carousel', 'node' => ['section']],
        'autoPlay' => ['label' => 'Auto play', 'default' => false, 'section' => 'carousel', 'node' => ['section']],
    ]);
});

it('offers the slide alignment and the rotation delay as options, centred every 3 s as the carousels always were (P15)', function () {
    expect(fl_hc()->options())->toBe([
        'slideAlign' => ['label' => 'Slide alignment', 'values' => [['value' => 'start', 'label' => 'Start'], ['value' => 'center', 'label' => 'Center'], ['value' => 'end', 'label' => 'End']], 'default' => 'center', 'section' => 'carousel', 'node' => ['section']],
        'rotationDelay' => ['label' => 'Each slide shows for', 'values' => [['value' => '3000', 'label' => '3 s'], ['value' => '5000', 'label' => '5 s'], ['value' => '8000', 'label' => '8 s']], 'default' => '3000', 'section' => 'carousel', 'node' => ['section'], 'visibleWhen' => ['toggle' => ['autoPlay' => [true]]]],
    ]);
});

it('reads its props from the entry fields', function () {
    expect(fl_mf_prop_shape(fl_hc()))->toBe([
        'heading.chip' => ['text', 'fl_titles.fl_chip_field.fl_simpleLabel'],
        'heading.chipIcon' => ['asset', 'fl_titles.fl_chip_field.fl_image'],
        'heading.title' => ['richText', 'fl_titles.fl_title_field.fl_inline_text'],
        'heading.subtitle' => ['richText', 'fl_titles.fl_subtitle_field.fl_inline_text'],
        'heading.description' => ['richText', 'fl_titles.fl_description_field.fl_simple_rich_text'],
        'buttons' => ['links', 'fl_titles.fl_link_collection'],
        'slides' => ['assets', 'fl_image_multiple'],
    ]);
});

it('previews its placeholders', function () {
    expect(fl_mf_placeholders(fl_hc()))->toBe([
        'heading.chip' => 'New',
        'heading.chipIcon' => ['glyph' => 'sparkle'],
        'heading.title' => 'Where great ideas take shape',
        'heading.subtitle' => 'Built for teams who ship often',
        'heading.description' => 'See how fast-moving teams use our platform to turn plans into products, one sprint at a time.',
        'buttons' => [['label' => 'Get started', 'url' => '#'], ['label' => 'See it in action', 'url' => '#']],
        'slides' => [
            ['picture' => 6, 'alt' => 'Slide 1'],
            ['picture' => 7, 'alt' => 'Slide 2'],
            ['picture' => 8, 'alt' => 'Slide 3'],
            ['picture' => 9, 'alt' => 'Slide 4'],
        ],
    ]);
});

it('previews the slides with the slide sample, and has no background nodes', function () {
    expect(fl_hc()->samples())->toBe(['slide' => ['label' => 'Slide', 'kind' => 'asset']])
        ->and(fl_hc()->props()['slides']['sample'])->toBe('slide')
        ->and(fl_hc()->node('default', 'slide')['sample'])->toBe('slide')
        ->and(array_filter(array_column(fl_hc()->nodes('default'), 'background')))->toBe([]);
});

it('canonicalizes empty settings to the toggle defaults', function () {
    expect(SettingsValidator::canonicalize(fl_hc(), 'default', [], fl_mf_registry()))->toBe([
        'nodes' => [], 'toggles' => ['wrapAround' => true, 'autoPlay' => false], 'options' => ['slideAlign' => 'center', 'rotationDelay' => '3000'], 'refs' => [], 'samples' => [],
    ]);
});

it('lets the pointer through its overlay to the slides, so a drag or a swipe reaches the carousel: a new preset starts with it and every shipped one renders it', function () {
    $source = ShippedPresetSource::shipped();
    $compiler = new Compiler(fl_mf_registry());
    $refs = new StyleRefs(fl_mf_library(), $source);
    $through = [];
    foreach ($source->all() as $preset) {
        if ($preset->component === 'hero-carousel') {
            $classes = new NodeClasses(fl_hc(), $preset->variant, $preset->settings, $compiler, $refs, [], false);
            $through[$preset->handle] = in_array('pointer-events-none', Compiler::splitTokens($classes->get('overlay')), true);
        }
    }
    ksort($through);

    expect(fl_hc()->initialSettings('default')['nodes']['overlay']['style']['pointerEvents'])->toBe('none')
        ->and($through)->toBe(['cinematic' => true, 'full-screen' => true]);
});
