<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/support.php';

// The Section manifest (docs/specs/P2-CONTRACTS.md §1, §5, §6.2): its tree, the content node background, the
// spacing option, toggle, props, placeholders and sample. The shared checks of every component live in
// AllComponentsTest.php; this file pins the Section-specific decisions.

const FL_SECTION_UID = '0b5a3c4e-1f2d-4c6b-8a9e-7d1c2b3a4f5e';

// Pre:  none
// Post: returns the loaded Section definition
function fl_section(): ComponentDefinition
{
    return fl_mf_library()->get('section');
}

it('identifies the Section and its Craft wiring', function () {
    $section = fl_section();

    expect([$section->handle(), $section->name(), $section->category(), $section->icon(), $section->settingsVersion()])->toBe(['section', 'Section', 'sections', 'section', 1])
        ->and($section->craft())->toBe(['entryType' => 'fl_section_module', 'engine' => 'sections', 'presetField' => 'fl_section_dropdown', 'global' => null])
        ->and($section->variantNames())->toBe(['default', 'popup', 'cursor'])
        ->and([$section->isLayer('default'), $section->isLayer('popup'), $section->isLayer('cursor'), $section->isLayer('none')])->toBe([false, true, true, false]);
});

it('draws its popup as a dialog layer holding a panel: Close first, the heading and the modules (docs/specs/POPUPS.md)', function () {
    $shape = array_map(
        static fn (array $n): array => [$n['tag'], $n['parent']],
        array_column(fl_section()->nodes('popup'), null, 'id'),
    );

    expect($shape)->toBe([
        'popup' => ['dialog', null],
        'panel' => ['div', 'popup'],
        'close' => ['button', 'panel'],
        'closeIcon' => ['svg', 'close'],
        'bgVideo' => ['video', 'panel'],
        'bgVideo.pause' => ['button', 'panel'],
        'bgVideo.pauseIcon' => ['svg', 'bgVideo.pause'],
        'bgVideo.resumeIcon' => ['svg', 'bgVideo.pause'],
        'heading' => ['div', 'panel'],
        'heading.chip' => ['span', 'heading'],
        'heading.chipIcon' => ['img', 'heading.chip'],
        'heading.title' => ['h2', 'heading'],
        'heading.subtitle' => ['p', 'heading'],
        'heading.description' => ['div', 'heading'],
        'modules' => ['div', 'panel'],
    ])
        ->and(fl_section()->takesRuntimeState('closed', 'popup'))->toBeTrue()
        ->and(fl_section()->takesRuntimeState('starting', 'panel'))->toBeTrue()
        ->and(fl_section()->takesRuntimeState('closed', 'section'))->toBeFalse();
});

it('starts a new popup preset as a working layer: fixed over the whole screen, shown only while open, its panel centred', function () {
    $initial = fl_section()->initialSettings('popup')['nodes'];

    expect($initial['popup']['style'])->toMatchArray([
        'position' => 'fixed', 'insetAll' => '0', 'imageWidth' => 'full', 'imageHeight' => 'full', 'maxWidth' => 'none', 'maxHeight' => 'none',
        'overflowY' => 'auto', 'zIndex' => '50', 'containerDisplay' => ['base' => 'flex', 'closed' => 'none'],
    ])
        ->and($initial['panel']['style'])->toMatchArray(['marginAll' => 'auto', 'position' => 'relative']);
});

it('has its tree: ids, tags, parents and hidden nodes, the chip a span, a divider hidden at each edge', function () {
    $shape = array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['hidden'], $n['fragment']],
        array_column(fl_section()->nodes('default'), null, 'id'),
    );

    expect($shape)->toBe([
        'section' => ['section', null, false, null],
        'bgVideo' => ['video', 'section', false, 'backgroundVideo'],
        'bgVideo.pause' => ['button', 'section', false, 'backgroundVideo'],
        'bgVideo.pauseIcon' => ['svg', 'bgVideo.pause', false, 'backgroundVideo'],
        'bgVideo.resumeIcon' => ['svg', 'bgVideo.pause', false, 'backgroundVideo'],
        'dividerTop' => ['div', 'section', true, null],
        'content' => ['div', 'section', false, null],
        'heading' => ['div', 'content', false, 'heading'],
        'heading.chip' => ['span', 'heading', false, 'heading'],
        'heading.chipIcon' => ['img', 'heading.chip', false, 'heading'],
        'heading.title' => ['h2', 'heading', false, 'heading'],
        'heading.subtitle' => ['p', 'heading', false, 'heading'],
        'heading.description' => ['div', 'heading', false, 'heading'],
        'modules' => ['div', 'content', false, null],
        'dividerBottom' => ['div', 'section', true, null],
    ]);
});

it('gives the content node a per-node background, and only it', function () {
    $content = ['nodes' => ['content' => ['bg' => ['image' => FL_SECTION_UID, 'hover' => FL_SECTION_UID]]]];
    $root = ['nodes' => ['section' => ['bg' => ['image' => FL_SECTION_UID]]]];

    expect(array_keys(array_filter(array_column(fl_section()->nodes('default'), 'background', 'id'))))->toBe(['content'])
        ->and(SettingsValidator::validate(fl_section(), 'default', $content, fl_mf_registry())->errors())->toBe([])
        ->and(array_column(SettingsValidator::validate(fl_section(), 'default', $root, fl_mf_registry())->errors(), 'code'))->toBe(['bg_not_allowed']);
});

it('declares no toggle: its nodes show and hide through their own visibility (P8)', function () {
    expect(fl_section()->toggles())->toBe([]);
});

it('offers on a popup when else it opens and how often as options, and nothing that draws nothing (POPUPS.md; the Vertical spacing retired in 2.22.0)', function () {
    expect(fl_section()->options())->toBe([
        'opens' => [
            'label' => 'Opens',
            'values' => [['value' => 'link', 'label' => 'From a link only'], ['value' => 'delay', 'label' => 'After a delay'], ['value' => 'scroll', 'label' => 'At a scroll depth'], ['value' => 'exit', 'label' => 'When leaving the page']],
            'default' => 'link',
            'section' => 'popup',
            'node' => ['popup'],
        ],
        'delay' => [
            'label' => 'Delay',
            'values' => [['value' => '3', 'label' => '3 s'], ['value' => '5', 'label' => '5 s'], ['value' => '10', 'label' => '10 s'], ['value' => '20', 'label' => '20 s'], ['value' => '30', 'label' => '30 s']],
            'default' => '5',
            'section' => 'popup',
            'node' => ['popup'],
            'visibleWhen' => ['option' => ['opens' => ['delay']]],
        ],
        'depth' => [
            'label' => 'Scroll depth',
            'values' => [['value' => '25', 'label' => '25 %'], ['value' => '50', 'label' => '50 %'], ['value' => '75', 'label' => '75 %']],
            'default' => '50',
            'section' => 'popup',
            'node' => ['popup'],
            'visibleWhen' => ['option' => ['opens' => ['scroll']]],
        ],
        'shows' => [
            'label' => 'Shows',
            'values' => [['value' => 'always', 'label' => 'Every page view'], ['value' => 'session', 'label' => 'Once per session'], ['value' => 'days', 'label' => 'Once every few days']],
            'default' => 'always',
            'section' => 'popup',
            'node' => ['popup'],
        ],
        'days' => [
            'label' => 'Days between',
            'values' => [['value' => '1', 'label' => '1 day'], ['value' => '7', 'label' => '7 days'], ['value' => '30', 'label' => '30 days'], ['value' => '90', 'label' => '90 days']],
            'default' => '7',
            'section' => 'popup',
            'node' => ['popup'],
            'visibleWhen' => ['option' => ['shows' => ['days']]],
        ],
    ]);
});

it('reads its props from the entry fields', function () {
    expect(fl_mf_prop_shape(fl_section()))->toBe([
        'heading.chip' => ['text', 'fl_section_titles.fl_chip_field.fl_simpleLabel'],
        'heading.chipIcon' => ['asset', 'fl_section_titles.fl_chip_field.fl_image'],
        'heading.title' => ['richText', 'fl_section_titles.fl_title_field.fl_inline_text'],
        'heading.subtitle' => ['richText', 'fl_section_titles.fl_subtitle_field.fl_inline_text'],
        'heading.description' => ['richText', 'fl_section_titles.fl_description_field.fl_simple_rich_text'],
        'modules' => ['blocks', 'fl_modules_engine'],
        'background' => ['contentBackground', 'fl_assets_content.fl_background_content'],
        'anchor' => ['text', 'fl_anchor'],
    ]);
});

it('previews its placeholders', function () {
    expect(fl_mf_placeholders(fl_section()))->toBe([
        'heading.chip' => 'New',
        'heading.chipIcon' => ['glyph' => 'sparkle'],
        'heading.title' => 'Section Title',
        'heading.subtitle' => 'Section subtitle goes here',
        'heading.description' => 'A short description of what this section is about.',
        'modules' => 'Modules render here',
        'anchor' => '',
    ]);
});

it('previews the entry background on the root with the background sample', function () {
    expect(fl_section()->samples())->toBe(['background' => ['label' => 'Background', 'kind' => 'asset']])
        ->and(fl_section()->props()['background']['sample'])->toBe('background')
        ->and(fl_section()->node('default', 'section')['sample'])->toBe('background');
});

it('canonicalizes empty settings to the options\' defaults', function () {
    expect(SettingsValidator::canonicalize(fl_section(), 'default', [], fl_mf_registry()))->toBe([
        'nodes' => [], 'toggles' => [], 'options' => ['opens' => 'link', 'delay' => '5', 'depth' => '50', 'shows' => 'always', 'days' => '7'], 'refs' => [], 'samples' => [],
    ]);
});

it('draws the Cursor label in the type of the primary button it pairs with: the Brand\'s Body at the small size, semibold', function () {
    // docs/specs/MOTION.md, the cursor label: a textStyle gives the label the Brand's family, which text-sm alone leaves
    // to the site's body rule.
    $type = static fn (array $style): array => array_intersect_key($style, array_flip(['textStyle', 'textSize', 'fontWeight']));
    $read = static fn (string $file): array => json_decode((string) file_get_contents(dirname(__DIR__, 3) . "/src/components/{$file}"), true, 512, JSON_THROW_ON_ERROR);
    $button = $type($read('button-style/presets/primary.json')['settings']['nodes']['button']['style']);

    expect($button)->toEqual(['textStyle' => 'body-md', 'textSize' => 'text-sm', 'fontWeight' => 'semibold'])
        ->and($type($read('section/presets/cursor-label.json')['settings']['nodes']['cursorLabel']['style']))->toEqual($button)
        ->and($type(fl_section()->initialSettings('cursor')['nodes']['cursorLabel']['style']))->toEqual($button);
});
