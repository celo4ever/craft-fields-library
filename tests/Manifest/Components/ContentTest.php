<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/support.php';

// The Content manifest (docs/specs/P2-CONTRACTS.md §1, §5): its two variant trees, toggles, props,
// placeholders and samples. The shared checks of every component live in AllComponentsTest.php; this file
// pins the Content decisions.

// Pre:  none
// Post: returns the loaded Content definition
function fl_cnt(): ComponentDefinition
{
    return fl_mf_library()->get('content');
}

// Pre:  $variant is a Content variant
// Post: returns node id => [tag, parent, hidden, fragment] of $variant, in tree order
function fl_cnt_shape(string $variant): array
{
    return array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['hidden'], $n['fragment']],
        array_column(fl_cnt()->nodes($variant), null, 'id'),
    );
}

it('identifies Content and its Craft wiring', function () {
    $content = fl_cnt();

    expect([$content->handle(), $content->name(), $content->category(), $content->icon(), $content->settingsVersion()])->toBe(['content', 'Content', 'modules', 'content', 1])
        ->and($content->craft())->toBe(['entryType' => 'fl_content_module', 'engine' => 'modules', 'presetField' => 'fl_content_dropdown', 'global' => null])
        ->and($content->variantNames())->toBe(['standard']);
});

it('has the standard tree: ids, tags, parents and hidden nodes, the image gate on the image column', function () {
    expect(fl_cnt_shape('standard'))->toBe([
        'section' => ['div', null, false, null],
        'bgVideo' => ['video', 'section', false, 'backgroundVideo'],
        'bgVideo.pause' => ['button', 'section', false, 'backgroundVideo'],
        'bgVideo.pauseIcon' => ['svg', 'bgVideo.pause', false, 'backgroundVideo'],
        'bgVideo.resumeIcon' => ['svg', 'bgVideo.pause', false, 'backgroundVideo'],
        'grid' => ['div', 'section', false, null],
        'imageCol' => ['div', 'grid', false, null],
        'aspect' => ['div', 'imageCol', false, null],
        'image' => ['img', 'aspect', false, 'image'],
        'image.video' => ['video', 'image', false, 'image'],
        'image.video.pause' => ['button', 'image', false, 'image'],
        'image.video.pauseIcon' => ['svg', 'image.video.pause', false, 'image'],
        'image.video.resumeIcon' => ['svg', 'image.video.pause', false, 'image'],
        'image.animation' => ['div', 'image', false, 'image'],
        'image.animation.pause' => ['button', 'image', false, 'image'],
        'image.animation.pauseIcon' => ['svg', 'image.animation.pause', false, 'image'],
        'image.animation.playIcon' => ['svg', 'image.animation.pause', false, 'image'],
        'col' => ['div', 'grid', false, null],
        'heading.chip' => ['span', 'col', false, 'heading'],
        'heading.chipIcon' => ['img', 'heading.chip', false, 'heading'],
        'heading.title' => ['h2', 'col', false, 'heading'],
        'heading.subtitle' => ['p', 'col', false, 'heading'],
        'heading.description' => ['div', 'col', false, 'heading'],
        'button' => ['a', 'col', false, 'button'],
    ]);
});

it('styles the button with the button profile, a style preset ref and the default button style, shown by default', function () {
    foreach (fl_cnt()->variantNames() as $variant) {
        expect(fl_cnt()->node($variant, 'button'))->toMatchArray([
            'profile' => 'button', 'styleRef' => ['button-style', 'link-style'], 'defaultStyle' => true, 'hidden' => false,
        ]);
    }
});

it('declares no toggle, and starts a new preset with nothing hidden, the chip icon at its size, the title\'s ink, the image ready for a video and the block\'s own background covering it (P8, P15)', function () {
    expect(fl_cnt()->toggles())->toBe([]);
    foreach (fl_cnt()->variantNames() as $variant) {
        expect(fl_cnt()->initialSettings($variant))->toEqual(['nodes' => fl_mf_video_slot('image') + fl_mf_animation_slot('image') + fl_mf_background_video() + [
            'section' => ['style' => ['bgSize' => 'cover', 'bgPosition' => 'center', 'bgRepeat' => 'no-repeat', 'position' => 'relative', 'isolation' => 'isolate']],
            'heading.chipIcon' => ['style' => ['imageWidth' => '3.5', 'imageHeight' => '3.5']],
            'heading.title' => ['style' => ['textColor' => 'ink']],
            'button' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center']],
        ]]);
    }
});

it('reads its props from the entry fields', function () {
    expect(fl_mf_prop_shape(fl_cnt()))->toBe([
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

it('draws the chip and the subtitle fl_titles offers, as every library heading (2.17.0)', function () {
    foreach (fl_cnt()->variantNames() as $variant) {
        expect(fl_cnt()->node($variant, 'heading.chip'))->not->toBeNull()
            ->and(fl_cnt()->node($variant, 'heading.subtitle'))->not->toBeNull();
    }
});

it('previews its placeholders', function () {
    expect(fl_mf_placeholders(fl_cnt()))->toBe([
        'heading.chip' => 'New',
        'heading.chipIcon' => ['glyph' => 'sparkle'],
        'heading.title' => 'Powerful tools for modern teams',
        'heading.subtitle' => 'Everything your team needs, in one place',
        'heading.description' => 'Build, ship, and scale with confidence. Our platform gives your team everything they need to move faster.',
        'buttons' => [['label' => 'Get started', 'url' => '#']],
        'visual' => ['picture' => 2],
    ]);
});

it('previews the visual and the entry background on the root with samples, and has no background nodes', function () {
    expect(fl_cnt()->samples())->toBe(['background' => ['label' => 'Background', 'kind' => 'asset'], 'visual' => ['label' => 'Visual', 'kind' => 'asset']])
        ->and(fl_cnt()->props()['visual']['sample'])->toBe('visual')
        ->and(fl_cnt()->props()['background']['sample'])->toBe('background');
    foreach (fl_cnt()->variantNames() as $variant) {
        expect(fl_cnt()->node($variant, 'image')['sample'])->toBe('visual')
            ->and(fl_cnt()->node($variant, 'section')['sample'])->toBe('background')
            ->and(array_filter(array_column(fl_cnt()->nodes($variant), 'background')))->toBe([]);
    }
});

it('canonicalizes empty settings to empty sections in both variants', function () {
    foreach (fl_cnt()->variantNames() as $variant) {
        expect(SettingsValidator::canonicalize(fl_cnt(), $variant, [], fl_mf_registry()))->toBe([
            'nodes' => [], 'toggles' => [], 'options' => [], 'refs' => [], 'samples' => [],
        ]);
    }
});
