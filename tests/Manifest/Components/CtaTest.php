<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/support.php';

// The CTA manifest (docs/specs/P2-CONTRACTS.md §1, §5): its tree, toggles, props, placeholders, samples and the
// card background. The shared checks of every component live in AllComponentsTest.php; this file pins the
// CTA decisions.

// Pre:  none
// Post: returns the loaded CTA definition
function fl_cta(): ComponentDefinition
{
    return fl_mf_library()->get('cta');
}

it('identifies the CTA and its Craft wiring', function () {
    $cta = fl_cta();

    expect([$cta->handle(), $cta->name(), $cta->category(), $cta->icon(), $cta->settingsVersion()])->toBe(['cta', 'CTA', 'modules', 'cta', 1])
        ->and($cta->craft())->toBe(['entryType' => 'fl_cta_module', 'engine' => 'modules', 'presetField' => 'fl_cta_dropdown', 'global' => null])
        ->and($cta->variantNames())->toBe(['default']);
});

it('has its tree: ids, tags, parents and hidden nodes', function () {
    $shape = array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['hidden'], $n['fragment']],
        array_column(fl_cta()->nodes('default'), null, 'id'),
    );

    expect($shape)->toBe([
        'section' => ['div', null, false, null],
        'card' => ['div', 'section', false, null],
        'bgVideo' => ['video', 'card', false, 'backgroundVideo'],
        'bgVideo.pause' => ['button', 'card', false, 'backgroundVideo'],
        'bgVideo.pauseIcon' => ['svg', 'bgVideo.pause', false, 'backgroundVideo'],
        'bgVideo.resumeIcon' => ['svg', 'bgVideo.pause', false, 'backgroundVideo'],
        'layout' => ['div', 'card', false, null],
        'imageCol' => ['div', 'layout', false, null],
        'image' => ['img', 'imageCol', false, 'image'],
        'image.video' => ['video', 'image', false, 'image'],
        'image.video.pause' => ['button', 'image', false, 'image'],
        'image.video.pauseIcon' => ['svg', 'image.video.pause', false, 'image'],
        'image.video.resumeIcon' => ['svg', 'image.video.pause', false, 'image'],
        'image.animation' => ['div', 'image', false, 'image'],
        'image.animation.pause' => ['button', 'image', false, 'image'],
        'image.animation.pauseIcon' => ['svg', 'image.animation.pause', false, 'image'],
        'image.animation.playIcon' => ['svg', 'image.animation.pause', false, 'image'],
        'content' => ['div', 'layout', false, null],
        'heading' => ['div', 'content', false, 'heading'],
        'heading.chip' => ['span', 'heading', false, 'heading'],
        'heading.chipIcon' => ['img', 'heading.chip', false, 'heading'],
        'heading.title' => ['h2', 'heading', false, 'heading'],
        'heading.description' => ['div', 'heading', false, 'heading'],
        'buttonsRow' => ['div', 'content', false, null],
        'button' => ['a', 'buttonsRow', false, 'button'],
    ]);
});

it('styles the button with the button profile, a style preset ref and the default button style', function () {
    expect(fl_cta()->node('default', 'button'))->toMatchArray([
        'profile' => 'button', 'styleRef' => ['button-style', 'link-style'], 'defaultStyle' => true,
    ]);
});

it('declares no toggle: its nodes show and hide through their own visibility (P8)', function () {
    expect(fl_cta()->toggles())->toBe([]);
});

it('reads its props from the entry fields, the description directly from fl_cta_content', function () {
    expect(fl_mf_prop_shape(fl_cta()))->toBe([
        'heading.chip' => ['text', 'fl_cta_content.fl_chip_field.fl_simpleLabel'],
        'heading.chipIcon' => ['asset', 'fl_cta_content.fl_chip_field.fl_image'],
        'heading.title' => ['richText', 'fl_cta_content.fl_title_field.fl_inline_text'],
        'heading.description' => ['richText', 'fl_cta_content.fl_simple_rich_text'],
        'buttons' => ['links', 'fl_cta_content.fl_link_collection'],
        'visual' => ['asset', 'fl_image_video'],
        'visualAnimation' => ['animation', 'fl_animation'],
        'background' => ['contentBackground', 'fl_assets_content.fl_background_content'],
    ]);
});

it('draws the chip fl_cta_content offers, and no subtitle, which it has not', function () {
    expect(fl_cta()->node('default', 'heading.chip'))->not->toBeNull()
        ->and(fl_cta()->props())->not->toHaveKey('heading.subtitle');
});

it('previews its placeholders', function () {
    expect(fl_mf_placeholders(fl_cta()))->toBe([
        'heading.chip' => 'New',
        'heading.chipIcon' => ['glyph' => 'sparkle'],
        'heading.title' => 'Put your next idea to work',
        'heading.description' => 'A short line that tells visitors what they get when they act, beside the buttons that take them there.',
        'buttons' => [['label' => 'Get started', 'url' => '#'], ['label' => 'Learn more', 'url' => '#']],
        'visual' => ['picture' => 3],
    ]);
});

it('takes a background on the card only, and previews the entry background there and the visual with samples', function () {
    expect(fl_cta()->samples())->toBe(['background' => ['label' => 'Background', 'kind' => 'asset'], 'visual' => ['label' => 'Visual', 'kind' => 'asset']])
        ->and(array_keys(array_filter(array_column(fl_cta()->nodes('default'), 'background', 'id'))))->toBe(['card'])
        ->and(fl_cta()->node('default', 'card')['sample'])->toBe('background')
        ->and(fl_cta()->node('default', 'section')['sample'])->toBeNull()
        ->and(fl_cta()->node('default', 'image')['sample'])->toBe('visual')
        ->and(fl_cta()->props()['visual']['sample'])->toBe('visual')
        ->and(fl_cta()->props()['background']['sample'])->toBe('background');
});

it('canonicalizes empty settings to empty sections', function () {
    expect(SettingsValidator::canonicalize(fl_cta(), 'default', [], fl_mf_registry()))->toBe([
        'nodes' => [], 'toggles' => [], 'options' => [], 'refs' => [], 'samples' => [],
    ]);
});

it('accepts a background image and hover image on the card only', function () {
    $uid = 'a3f1c2d4-5b6e-4f70-8a91-b2c3d4e5f607';
    $ok = SettingsValidator::validate(fl_cta(), 'default', ['nodes' => ['card' => ['bg' => ['image' => $uid, 'hover' => $uid]]]], fl_mf_registry());
    $bad = SettingsValidator::validate(fl_cta(), 'default', ['nodes' => ['section' => ['bg' => ['image' => $uid]]]], fl_mf_registry());

    expect($ok->errors())->toBe([])
        ->and($bad->ok())->toBeFalse();
});
