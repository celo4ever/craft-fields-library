<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/support.php';

// The Columns manifest (docs/specs/P2-CONTRACTS.md §1, §5): its tree, toggles, props, placeholders, repeat
// config and samples. The shared checks of every component live in AllComponentsTest.php; this file pins
// the Columns decisions.

// Pre:  none
// Post: returns the loaded Columns definition
function fl_cols(): ComponentDefinition
{
    return fl_mf_library()->get('columns');
}

it('identifies Columns and its Craft wiring', function () {
    $columns = fl_cols();

    expect([$columns->handle(), $columns->name(), $columns->category(), $columns->icon(), $columns->settingsVersion()])->toBe(['columns', 'Columns', 'modules', 'columns', 1])
        ->and($columns->craft())->toBe(['entryType' => 'fl_columns_module', 'engine' => 'modules', 'presetField' => 'fl_columns_dropdown', 'global' => null])
        ->and($columns->variantNames())->toBe(['default']);
});

it('has its tree: ids, tags, parents and hidden nodes, the chip a span', function () {
    $shape = array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['hidden'], $n['fragment']],
        array_column(fl_cols()->nodes('default'), null, 'id'),
    );

    expect($shape)->toBe([
        'section' => ['div', null, false, null],
        'heading' => ['div', 'section', false, 'heading'],
        'heading.chip' => ['span', 'heading', false, 'heading'],
        'heading.chipIcon' => ['img', 'heading.chip', false, 'heading'],
        'heading.title' => ['h2', 'heading', false, 'heading'],
        'heading.subtitle' => ['p', 'heading', false, 'heading'],
        'heading.description' => ['div', 'heading', false, 'heading'],
        'grid' => ['div', 'section', false, null],
        'item' => ['div', 'grid', false, null],
        'icon' => ['img', 'item', false, 'image'],
        'title' => ['h3', 'item', false, null],
        'description' => ['div', 'item', false, null],
        'button' => ['a', 'item', false, 'button'],
    ]);
});

it('styles the button with the button profile, a style preset ref and the default button style', function () {
    expect(fl_cols()->node('default', 'button'))->toMatchArray([
        'profile' => 'button', 'styleRef' => ['button-style', 'link-style'], 'defaultStyle' => true,
    ]);
});

it('declares no toggle: its nodes show and hide through their own visibility (P8)', function () {
    expect(fl_cols()->toggles())->toBe([]);
});

it('reads the heading and the blocks from the entry fields and each block field relative to one block', function () {
    expect(fl_mf_prop_shape(fl_cols()))->toBe([
        'heading.chip' => ['text', 'fl_section_titles.fl_chip_field.fl_simpleLabel'],
        'heading.chipIcon' => ['asset', 'fl_section_titles.fl_chip_field.fl_image'],
        'heading.title' => ['richText', 'fl_section_titles.fl_title_field.fl_inline_text'],
        'heading.subtitle' => ['richText', 'fl_section_titles.fl_subtitle_field.fl_inline_text'],
        'heading.description' => ['richText', 'fl_section_titles.fl_description_field.fl_simple_rich_text'],
        'items' => ['blocks', 'fl_columns'],
        'items.title' => ['text', 'fl_column_content.fl_simpleLabel'],
        'items.description' => ['richText', 'fl_column_content.fl_simple_rich_text'],
        'items.button' => ['link', 'fl_column_content.fl_link'],
        'items.icon' => ['asset', 'fl_column_content.fl_image'],
    ]);
});

it('previews its placeholders, the column items keyed by sub-prop name', function () {
    $item = static fn (string $title, string $description, string $glyph): array => ['title' => $title, 'description' => $description, 'button' => ['label' => 'Learn more', 'url' => '#'], 'icon' => ['glyph' => $glyph]];

    expect(fl_mf_placeholders(fl_cols()))->toBe([
        'heading.chip' => 'New',
        'heading.chipIcon' => ['glyph' => 'sparkle'],
        'heading.title' => 'Everything you need',
        'heading.subtitle' => 'Made for the way you work',
        'heading.description' => 'A short description introducing this set of columns.',
        'items' => [
            $item('Performance', 'Lightning-fast results optimized for every device and connection speed.', 'bolt'),
            $item('Security', 'Enterprise-grade protection keeping your data safe at all times.', 'shield'),
            $item('Scalability', 'Grows with your business from startup to enterprise without limits.', 'chart'),
            $item('Support', '24/7 dedicated support team ready to help whenever you need it.', 'chat'),
        ],
    ]);
});

it('repeats the column items in the preview', function () {
    expect(fl_cols()->editor()['repeat'])->toBe(['prop' => 'items', 'default' => 4, 'min' => 1, 'max' => 8]);
});

it('previews the icon with the icon sample, and has no background nodes', function () {
    expect(fl_cols()->samples())->toBe(['icon' => ['label' => 'Icon', 'kind' => 'asset']])
        ->and(fl_cols()->props()['items.icon']['sample'])->toBe('icon')
        ->and(fl_cols()->node('default', 'icon')['sample'])->toBe('icon')
        ->and(array_filter(array_column(fl_cols()->nodes('default'), 'background')))->toBe([]);
});

it('canonicalizes empty settings to empty sections', function () {
    expect(SettingsValidator::canonicalize(fl_cols(), 'default', [], fl_mf_registry()))->toBe([
        'nodes' => [], 'toggles' => [], 'options' => [], 'refs' => [], 'samples' => [],
    ]);
});
