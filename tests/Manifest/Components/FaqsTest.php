<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/support.php';

// The FAQs manifest (docs/specs/P2-CONTRACTS.md §1, §5): its two variant trees and background nodes, the
// question, toggle, props and placeholders. The shared checks of every component live in
// AllComponentsTest.php; this file pins the FAQs-specific decisions.

// Pre:  none
// Post: returns the loaded FAQs definition
function fl_faqs(): ComponentDefinition
{
    return fl_mf_library()->get('faqs');
}

// Pre:  $variant is a FAQs variant
// Post: returns node id => [tag, parent, hidden, fragment, background] in pre-order
function fl_faqs_shape(string $variant): array
{
    return array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['hidden'], $n['fragment'], $n['background']],
        array_column(fl_faqs()->nodes($variant), null, 'id'),
    );
}

it('identifies the FAQs and their Craft wiring', function () {
    $faqs = fl_faqs();

    expect([$faqs->handle(), $faqs->name(), $faqs->category(), $faqs->icon(), $faqs->settingsVersion()])->toBe(['faqs', 'FAQs', 'modules', 'faqs', 1])
        ->and($faqs->craft())->toBe(['entryType' => 'fl_faqs_module', 'engine' => 'modules', 'presetField' => 'fl_faqs_dropdown', 'global' => null])
        ->and($faqs->variantNames())->toBe(['columns', 'two-columns']);
});

it('has the columns tree: ids, tags, parents, hidden and background nodes', function () {
    expect(fl_faqs_shape('columns'))->toBe([
        'section' => ['div', null, false, null, true],
        'heading' => ['div', 'section', false, 'heading', true],
        'heading.chip' => ['span', 'heading', false, 'heading', false],
        'heading.chipIcon' => ['img', 'heading.chip', false, 'heading', false],
        'heading.title' => ['h2', 'heading', false, 'heading', false],
        'heading.subtitle' => ['p', 'heading', false, 'heading', false],
        'heading.description' => ['div', 'heading', false, 'heading', false],
        'list' => ['div', 'section', false, null, true],
        'item' => ['div', 'list', false, null, true],
        'questionHeading' => ['h3', 'item', false, null, false],
        'question' => ['button', 'questionHeading', false, null, false],
        'questionText' => ['span', 'question', false, null, false],
        'questionIcon' => ['svg', 'question', false, null, false],
        'questionIconBar' => ['path', 'questionIcon', false, null, false],
        'answerWrap' => ['div', 'item', false, null, true],
        'answerClip' => ['div', 'answerWrap', false, null, false],
        'answerInner' => ['div', 'answerClip', false, null, true],
        'answer' => ['div', 'answerInner', false, null, true],
    ]);
});

it('has the two-columns tree: ids, tags, parents, hidden and background nodes', function () {
    expect(fl_faqs_shape('two-columns'))->toBe([
        'section' => ['div', null, false, null, true],
        'heading' => ['div', 'section', false, 'heading', true],
        'heading.chip' => ['span', 'heading', false, 'heading', false],
        'heading.chipIcon' => ['img', 'heading.chip', false, 'heading', false],
        'heading.title' => ['h2', 'heading', false, 'heading', false],
        'heading.subtitle' => ['p', 'heading', false, 'heading', false],
        'heading.description' => ['div', 'heading', false, 'heading', false],
        'wrapper' => ['div', 'section', false, null, true],
        'grid' => ['div', 'wrapper', false, null, true],
        'col' => ['div', 'grid', false, null, true],
        'card' => ['div', 'col', false, null, true],
        'questionHeading' => ['h3', 'card', false, null, false],
        'question' => ['button', 'questionHeading', false, null, false],
        'questionText' => ['span', 'question', false, null, false],
        'questionIcon' => ['svg', 'question', false, null, false],
        'questionIconBar' => ['path', 'questionIcon', false, null, false],
        'answerWrap' => ['div', 'card', false, null, true],
        'answerClip' => ['div', 'answerWrap', false, null, false],
        'answerInner' => ['div', 'answerClip', false, null, true],
        'answer' => ['div', 'answerInner', false, null, true],
    ]);
});

it('gives the question heading a text\'s tag choices (P12): it holds only its button, a phrasing element', function () {
    foreach (fl_faqs()->variantNames() as $variant) {
        expect(fl_faqs()->tagChoices($variant, 'questionHeading'))->toBe(ComponentDefinition::TEXT_TAGS)
            ->and(fl_faqs()->tagChoices($variant, 'question'))->toBe([])
            ->and(fl_faqs()->allowedGroups($variant, 'questionHeading'))->toBe(fl_faqs()->allowedGroups($variant, 'heading.title'));
    }
});

it('sizes, colours and places the question icon, and starts a new preset with every look its templates drew', function () {
    foreach (fl_faqs()->variantNames() as $variant) {
        $nodes = fl_faqs()->initialSettings($variant)['nodes'];
        expect(fl_faqs()->allowedGroups($variant, 'questionIcon'))->toBe(fl_mf_with_universal(['imageWidth', 'imageHeight', 'textColor', 'opacity', 'marginLeft', 'flexShrink', 'rotate', 'transition', 'transitionDuration', 'transitionEase', 'transitionDelay']))
            ->and($nodes['questionIcon'])->toBe(['style' => ['marginLeft' => 'auto', 'imageWidth' => '3.5', 'imageHeight' => '3.5', 'flexShrink' => 'shrink-0', 'svgFill' => 'current']])
            ->and($nodes['questionText'])->toBe(['style' => ['marginRight' => '4']])
            ->and($nodes['questionIconBar'])->toBe(['style' => ['containerDisplay' => ['inExpanded' => 'none']]])
            ->and($nodes['answerWrap']['style']['gridRows'])->toBe(['base' => '1fr', 'closed' => '0fr'])
            ->and($nodes['answerClip'])->toBe(['style' => ['minHeight' => '0', 'overflow' => 'hidden']]);
    }
});

it('marks the question open, what sits in it following it, and the answer panel closed and appearing (P15)', function () {
    expect(fl_faqs()->editor()['states'])->toBe([
        'expanded' => ['question'],
        'inExpanded' => ['questionText', 'questionIcon', 'questionIconBar'],
        'closed' => ['answerWrap'],
        'starting' => ['answerWrap'],
    ]);
});

it('styles the question with the link profile and no style preset', function () {
    foreach (fl_faqs()->variantNames() as $variant) {
        expect(fl_faqs()->node($variant, 'question'))->toMatchArray(['tag' => 'button', 'profile' => 'link', 'controls' => null, 'styleRef' => null, 'defaultStyle' => false])
            ->and(fl_faqs()->allowedGroups($variant, 'question'))->toBe(fl_mf_with_universal([...fl_mf_registry()->profile('link')]));
    }
});

it('declares no toggle: its nodes show and hide through their own visibility (P8)', function () {
    expect(fl_faqs()->toggles())->toBe([]);
});

it('reads the heading and the blocks from the entry fields, each item prop relative to one block', function () {
    expect(fl_mf_prop_shape(fl_faqs()))->toBe([
        'heading.chip' => ['text', 'fl_section_titles.fl_chip_field.fl_simpleLabel'],
        'heading.chipIcon' => ['asset', 'fl_section_titles.fl_chip_field.fl_image'],
        'heading.title' => ['richText', 'fl_section_titles.fl_title_field.fl_inline_text'],
        'heading.subtitle' => ['richText', 'fl_section_titles.fl_subtitle_field.fl_inline_text'],
        'heading.description' => ['richText', 'fl_section_titles.fl_description_field.fl_simple_rich_text'],
        'items' => ['blocks', 'fl_faqs'],
        'items.question' => ['text', 'fl_simpleLabel'],
        'items.answer' => ['richText', 'fl_simple_rich_text'],
    ]);
});

it('previews its placeholders, with no samples and no repeat config, and opens the answers while one is edited', function () {
    $first = ['question' => 'How long does it take to set up?', 'answer' => 'Most teams are ready in an afternoon: create the account, invite your colleagues and bring in your first project.'];

    expect(fl_mf_placeholders(fl_faqs()))->toBe([
        'heading.chip' => 'New',
        'heading.chipIcon' => ['glyph' => 'sparkle'],
        'heading.title' => 'Frequently asked questions',
        'heading.subtitle' => 'We\'ve got answers',
        'heading.description' => 'A short description introducing this set of FAQs.',
        'items' => [
            $first,
            ['question' => 'Which files can I import?', 'answer' => 'Spreadsheets, CSV and JSON files up to 50 MB, from your computer or a shared link.'],
            ['question' => 'Who sees what I publish?', 'answer' => 'Only the people you invite, until you choose to make a page public.'],
            ['question' => 'Where can I ask for help?', 'answer' => 'Write to us from any page of your account, and a person replies within one working day.'],
        ],
        'items.question' => $first['question'],
        'items.answer' => $first['answer'],
    ])
        ->and(fl_faqs()->samples())->toBe([])
        ->and(fl_faqs()->editor()['previewStates'])->toBe([['key' => 'answersOpen', 'label' => 'Answers open', 'reveals' => ['answerWrap'], 'states' => []]])
        ->and(fl_faqs()->editor()['repeat'])->toBeNull();
});

it('canonicalizes empty settings to empty sections', function () {
    foreach (fl_faqs()->variantNames() as $variant) {
        expect(SettingsValidator::canonicalize(fl_faqs(), $variant, [], fl_mf_registry()))->toBe([
            'nodes' => [], 'toggles' => [], 'options' => [], 'refs' => [], 'samples' => [],
        ]);
    }
});

it('accepts a background image on a background node and rejects it on the question', function () {
    $uid = '0f8e2a3c-1b4d-4e6f-8a9b-0c1d2e3f4a5b';
    $ok = SettingsValidator::validate(fl_faqs(), 'two-columns', ['nodes' => ['card' => ['bg' => ['image' => $uid]]]], fl_mf_registry());
    $bad = SettingsValidator::validate(fl_faqs(), 'columns', ['nodes' => ['question' => ['bg' => ['image' => $uid]]]], fl_mf_registry());

    expect($ok->errors())->toBe([])
        ->and($ok->normalized()['nodes'])->toBe(['card' => ['bg' => ['image' => $uid, 'hover' => null]]])
        ->and(array_column($bad->errors(), 'code'))->toBe(['bg_not_allowed']);
});
