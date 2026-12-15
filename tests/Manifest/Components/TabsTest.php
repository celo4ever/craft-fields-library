<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/support.php';

// The Tabs manifest (docs/specs/TABS.md): its one tree, the hidden accordion header, the tab profiles, the active look
// and the fixed fields of a tab. The shared checks of every component live in AllComponentsTest.php; this file pins
// the Tabs-specific decisions.

// Pre:  none
// Post: returns the loaded Tabs definition
function fl_tabs(): ComponentDefinition
{
    return fl_mf_library()->get('tabs');
}

it('identifies the tabs and their Craft wiring', function () {
    $tabs = fl_tabs();

    expect([$tabs->handle(), $tabs->name(), $tabs->category(), $tabs->icon(), $tabs->settingsVersion()])->toBe(['tabs', 'Tabs', 'modules', 'tabs', 1])
        ->and($tabs->craft())->toBe(['entryType' => 'fl_tabs_module', 'engine' => 'modules', 'presetField' => 'fl_tabs_dropdown', 'global' => null])
        ->and($tabs->variantNames())->toBe(['default'])
        ->and($tabs->tabs())->toBeTrue();
});

it('has one tree: a tab list beside the panels, each panel under its item with its accordion header', function () {
    expect(array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['hidden'], $n['fragment']],
        array_column(fl_tabs()->nodes('default'), null, 'id'),
    ))->toBe([
        'section' => ['div', null, false, null],
        'heading' => ['div', 'section', false, 'heading'],
        'heading.chip' => ['span', 'heading', false, 'heading'],
        'heading.chipIcon' => ['img', 'heading.chip', false, 'heading'],
        'heading.title' => ['h2', 'heading', false, 'heading'],
        'heading.subtitle' => ['p', 'heading', false, 'heading'],
        'heading.description' => ['div', 'heading', false, 'heading'],
        'tabs' => ['div', 'section', false, null],
        'tabList' => ['div', 'tabs', false, null],
        'tab' => ['button', 'tabList', false, null],
        'panels' => ['div', 'tabs', false, null],
        'tabItem' => ['div', 'panels', false, null],
        'header' => ['h3', 'tabItem', true, null],
        'headerButton' => ['button', 'header', false, null],
        'headerLabel' => ['span', 'headerButton', false, null],
        'headerIcon' => ['svg', 'headerButton', false, null],
        'panel' => ['div', 'tabItem', false, null],
        'media' => ['img', 'panel', false, 'image'],
        'media.video' => ['video', 'media', false, 'image'],
        'media.video.pause' => ['button', 'media', false, 'image'],
        'media.video.pauseIcon' => ['svg', 'media.video.pause', false, 'image'],
        'media.video.resumeIcon' => ['svg', 'media.video.pause', false, 'image'],
        'media.animation' => ['div', 'media', false, 'image'],
        'media.animation.pause' => ['button', 'media', false, 'image'],
        'media.animation.pauseIcon' => ['svg', 'media.animation.pause', false, 'image'],
        'media.animation.playIcon' => ['svg', 'media.animation.pause', false, 'image'],
        'body' => ['div', 'panel', false, null],
        'title' => ['h3', 'body', false, null],
        'text' => ['div', 'body', false, null],
        'button' => ['a', 'body', false, 'button'],
    ]);
});

it('starts a new preset as tabs: the accordion header hidden, the tabs and headers pointers, the icon at the size its template drew and never shrinking, the panel fading in, the focus ring on the tab, the header button and the panel', function () {
    expect(fl_tabs()->initialSettings('default'))->toEqual(['nodes' => fl_mf_video_slot('media') + fl_mf_animation_slot('media') + [
        'heading.chipIcon' => ['style' => ['imageWidth' => '3.5', 'imageHeight' => '3.5']],
        'tab' => ['style' => ['cursor' => 'pointer'] + fl_mf_ring()],
        'header' => ['style' => ['visibility' => 'hidden']],
        'headerButton' => ['style' => ['cursor' => 'pointer'] + fl_mf_ring()],
        'headerIcon' => ['style' => ['imageWidth' => '4', 'imageHeight' => '4', 'flexShrink' => 'shrink-0']],
        'panel' => ['style' => ['opacity' => ['starting' => '0']] + fl_mf_ring()],
        'button' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center']],
    ]]);
});

it('styles a tab as text in a box and gives the header and the title a text\'s tag choices (P12)', function () {
    expect(fl_tabs()->node('default', 'tab'))->toMatchArray(['tag' => 'button', 'profile' => 'tag:span', 'styleRef' => null, 'defaultStyle' => false])
        ->and(fl_tabs()->tagChoices('default', 'header'))->toBe(ComponentDefinition::TEXT_TAGS)
        ->and(fl_tabs()->tagChoices('default', 'title'))->toBe(ComponentDefinition::TEXT_TAGS)
        ->and(fl_tabs()->tagChoices('default', 'headerButton'))->toBe([])
        ->and(fl_tabs()->allowedGroups('default', 'headerIcon'))->toBe(fl_mf_with_universal(['imageWidth', 'imageHeight', 'textColor', 'opacity', 'rotate', 'transition', 'transitionDuration', 'transitionEase', 'flexShrink']));
});

it('takes the active look on its nodes, which a component without tabs refuses', function () {
    $settings = ['nodes' => ['tab' => ['style' => ['textColor' => ['base' => 'neutral-600', 'active' => 'primary-600']]], 'headerIcon' => ['style' => ['rotate' => ['activeTab' => '180']]]]];
    $faqs = SettingsValidator::validate(fl_mf_library()->get('faqs'), 'columns', ['nodes' => ['question' => ['style' => ['textColor' => ['active' => 'primary-600']]]]], fl_mf_registry());

    expect(SettingsValidator::validate(fl_tabs(), 'default', $settings, fl_mf_registry())->errors())->toBe([])
        ->and(array_column($faqs->errors(), 'code'))->toBe(['state_not_allowed']);
});

it('declares no toggle and no option: layout, phones and the accordion are its presets\' values (P8)', function () {
    expect(fl_tabs()->toggles())->toBe([])
        ->and(fl_tabs()->options())->toBe([]);
});

it('reads the heading and one block per tab, each with its fixed fields', function () {
    expect(fl_mf_prop_shape(fl_tabs()))->toBe([
        'heading.chip' => ['text', 'fl_section_titles.fl_chip_field.fl_simpleLabel'],
        'heading.chipIcon' => ['asset', 'fl_section_titles.fl_chip_field.fl_image'],
        'heading.title' => ['richText', 'fl_section_titles.fl_title_field.fl_inline_text'],
        'heading.subtitle' => ['richText', 'fl_section_titles.fl_subtitle_field.fl_inline_text'],
        'heading.description' => ['richText', 'fl_section_titles.fl_description_field.fl_simple_rich_text'],
        'tabs' => ['blocks', 'fl_tabs'],
        'tabs.label' => ['text', 'label'],
        'tabs.headline' => ['text', 'headline'],
        'tabs.text' => ['richText', 'fl_simple_rich_text'],
        'tabs.image' => ['asset', 'fl_image_video'],
        'tabs.animation' => ['animation', 'fl_animation'],
        'tabs.button' => ['link', 'fl_link'],
    ]);
});

it('previews three distinct tabs with a sample image and repeats one to eight', function () {
    expect(array_column(fl_mf_placeholders(fl_tabs())['tabs'], 'label'))->toBe(['Discovery', 'Design', 'Launch'])
        ->and(fl_tabs()->samples())->toBe(['tabImage' => ['label' => 'Preview image', 'kind' => 'asset']])
        ->and(fl_tabs()->editor())->toBe(['previewStates' => [], 'repeat' => ['prop' => 'tabs', 'default' => 3, 'min' => 1, 'max' => 8], 'variants' => [], 'serverNodes' => [], 'tabs' => true, 'active' => [], 'states' => ['starting' => ['panel'], 'paused' => ['media.video.pause', 'media.animation.pause'], 'inPaused' => ['media.video.pauseIcon', 'media.video.resumeIcon', 'media.animation.pauseIcon', 'media.animation.playIcon']]]);
});
