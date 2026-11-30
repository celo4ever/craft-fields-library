<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/support.php';

// The Hero manifest (docs/specs/P2-CONTRACTS.md §1, §5): its tree, toggles, props, placeholders and samples.
// The shared checks of every component live in AllComponentsTest.php; this file pins the Hero decisions.

// Pre:  none
// Post: returns the loaded Hero definition
function fl_hero(): ComponentDefinition
{
    return fl_mf_library()->get('hero');
}

it('identifies the Hero and its Craft wiring', function () {
    $hero = fl_hero();

    expect([$hero->handle(), $hero->name(), $hero->category(), $hero->icon(), $hero->settingsVersion()])->toBe(['hero', 'Hero', 'modules', 'hero', 1])
        ->and($hero->craft())->toBe(['entryType' => 'fl_hero_module', 'engine' => 'modules', 'presetField' => 'fl_hero_dropdown', 'global' => null])
        ->and($hero->variantNames())->toBe(['default']);
});

it('has its tree: ids, tags, parents and hidden nodes', function () {
    $shape = array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['hidden'], $n['fragment']],
        array_column(fl_hero()->nodes('default'), null, 'id'),
    );

    expect($shape)->toBe([
        'section' => ['div', null, false, null],
        'bgVideo' => ['video', 'section', false, 'backgroundVideo'],
        'bgVideo.pause' => ['button', 'section', false, 'backgroundVideo'],
        'bgVideo.pauseIcon' => ['svg', 'bgVideo.pause', false, 'backgroundVideo'],
        'bgVideo.resumeIcon' => ['svg', 'bgVideo.pause', false, 'backgroundVideo'],
        'content' => ['div', 'section', false, null],
        'titlesCol' => ['div', 'content', false, null],
        'heading.chip' => ['span', 'titlesCol', false, 'heading'],
        'heading.chipIcon' => ['img', 'heading.chip', false, 'heading'],
        'heading.title' => ['h1', 'titlesCol', false, 'heading'],
        'heading.subtitle' => ['p', 'titlesCol', false, 'heading'],
        'heading.description' => ['div', 'titlesCol', false, 'heading'],
        'buttonsRow' => ['div', 'titlesCol', false, null],
        'button' => ['a', 'buttonsRow', false, 'button'],
        'imageCol' => ['div', 'content', false, null],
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

it('styles the button with the button profile, a style preset ref and the default button style', function () {
    expect(fl_hero()->node('default', 'button'))->toMatchArray([
        'profile' => 'button', 'styleRef' => ['button-style', 'link-style'], 'defaultStyle' => true,
    ]);
});

it('declares no toggle: its nodes show and hide through their own visibility (P8)', function () {
    expect(fl_hero()->toggles())->toBe([]);
});

it('reads its props from the entry fields', function () {
    expect(fl_mf_prop_shape(fl_hero()))->toBe([
        'heading.chip' => ['text', 'fl_titles.fl_chip_field.fl_simpleLabel'],
        'heading.chipIcon' => ['asset', 'fl_titles.fl_chip_field.fl_image'],
        'heading.title' => ['richText', 'fl_titles.fl_title_field.fl_inline_text'],
        'heading.subtitle' => ['richText', 'fl_titles.fl_subtitle_field.fl_inline_text'],
        'heading.description' => ['richText', 'fl_titles.fl_description_field.fl_simple_rich_text'],
        'buttons' => ['links', 'fl_titles.fl_link_collection'],
        'visual' => ['asset', 'fl_image_video'],
        'visualAnimation' => ['animation', 'fl_animation'],
        'background' => ['contentBackground', 'fl_assets_content.fl_background_content'],
    ]);
});

it('previews its placeholders', function () {
    expect(fl_mf_placeholders(fl_hero()))->toBe([
        'heading.chip' => 'New',
        'heading.chipIcon' => ['glyph' => 'sparkle'],
        'heading.title' => 'The platform modern teams build on',
        'heading.subtitle' => 'Plan, ship, and scale — all in one place',
        'heading.description' => 'Bring your team, your tools, and your roadmap together in a single workspace built to move as fast as you do.',
        'buttons' => [['label' => 'Get started', 'url' => '#'], ['label' => 'Watch demo', 'url' => '#']],
        'visual' => ['picture' => 1],
    ]);
});

it('previews the visual and the entry background with samples, and has no background nodes', function () {
    expect(fl_hero()->samples())->toBe(['background' => ['label' => 'Background', 'kind' => 'asset'], 'visual' => ['label' => 'Visual', 'kind' => 'asset']])
        ->and(fl_hero()->props()['visual']['sample'])->toBe('visual')
        ->and(fl_hero()->props()['background']['sample'])->toBe('background')
        ->and(fl_hero()->node('default', 'section')['sample'])->toBe('background')
        ->and(fl_hero()->node('default', 'image')['sample'])->toBe('visual')
        ->and(array_filter(array_column(fl_hero()->nodes('default'), 'background')))->toBe([]);
});

it('canonicalizes empty settings to empty sections', function () {
    expect(SettingsValidator::canonicalize(fl_hero(), 'default', [], fl_mf_registry()))->toBe([
        'nodes' => [], 'toggles' => [], 'options' => [], 'refs' => [], 'samples' => [],
    ]);
});
