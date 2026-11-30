<?php

use celo4ever\fieldslibrary\templates\Template;
use celo4ever\fieldslibrary\templates\TemplateDiff;

// What a template's new version asks of its linked pages (docs/specs/PAGE-TEMPLATES.md §4.6, phase B2).

const FL_TDF_S1 = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1';
const FL_TDF_S2 = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa2';
const FL_TDF_HERO = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb1';
const FL_TDF_CTA = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb2';
const FL_TDF_FAQS = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb3';
const FL_TDF_P = '11111111-1111-4111-8111-111111111111';
const FL_TDF_Q = '22222222-2222-4222-8222-222222222222';

// Pre:  $sections are [Section id => [[block id, component], …]]
// Post: returns the template holding them in order, every slot on preset $preset
function fl_tdf(array $sections, string $preset = FL_TDF_P): Template
{
    $out = [];
    foreach ($sections as $id => $modules) {
        $out[] = ['id' => $id, 'preset' => $preset, 'modules' => array_map(static fn (array $m): array => ['id' => $m[0], 'component' => $m[1], 'preset' => $preset], $modules)];
    }

    return new Template('77777777-7777-4777-8777-777777777777', 'home', 'Home', 1, $out);
}

// Pre:  none
// Post: returns the starting template: Section 1 holding a Hero and a CTA, Section 2 holding FAQs
function fl_tdf_start(): Template
{
    return fl_tdf([FL_TDF_S1 => [[FL_TDF_HERO, 'hero'], [FL_TDF_CTA, 'cta']], FL_TDF_S2 => [[FL_TDF_FAQS, 'faqs']]]);
}

it('asks nothing of the pages for presets changed alone', function () {
    $diff = TemplateDiff::of(fl_tdf_start(), fl_tdf([FL_TDF_S1 => [[FL_TDF_HERO, 'hero'], [FL_TDF_CTA, 'cta']], FL_TDF_S2 => [[FL_TDF_FAQS, 'faqs']]], FL_TDF_Q));

    expect($diff['changes'])->toBeFalse()->and($diff['removed'])->toBe([]);
});

it('adds and moves without removing: a block added, a block moved within its Section, the Sections swapped', function () {
    $added = TemplateDiff::of(fl_tdf_start(), fl_tdf([FL_TDF_S1 => [[FL_TDF_HERO, 'hero'], [FL_TDF_CTA, 'cta'], ['cccccccc-cccc-4ccc-8ccc-cccccccccccc', 'cta']], FL_TDF_S2 => [[FL_TDF_FAQS, 'faqs']]]));
    $moved = TemplateDiff::of(fl_tdf_start(), fl_tdf([FL_TDF_S1 => [[FL_TDF_CTA, 'cta'], [FL_TDF_HERO, 'hero']], FL_TDF_S2 => [[FL_TDF_FAQS, 'faqs']]]));
    $swapped = TemplateDiff::of(fl_tdf_start(), fl_tdf([FL_TDF_S2 => [[FL_TDF_FAQS, 'faqs']], FL_TDF_S1 => [[FL_TDF_HERO, 'hero'], [FL_TDF_CTA, 'cta']]]));

    expect([$added['changes'], $added['removed']])->toBe([true, []])
        ->and([$moved['changes'], $moved['removed']])->toBe([true, []])
        ->and([$swapped['changes'], $swapped['removed']])->toBe([true, []])
        ->and($moved['shape'])->toBe([[FL_TDF_S1, [[FL_TDF_CTA, 'cta'], [FL_TDF_HERO, 'hero']]], [FL_TDF_S2, [[FL_TDF_FAQS, 'faqs']]]]);
});

it('removes a slot gone, a block moved to another Section, a block on another component, and a Section with its blocks', function () {
    $gone = TemplateDiff::of(fl_tdf_start(), fl_tdf([FL_TDF_S1 => [[FL_TDF_HERO, 'hero']], FL_TDF_S2 => [[FL_TDF_FAQS, 'faqs']]]));
    $across = TemplateDiff::of(fl_tdf_start(), fl_tdf([FL_TDF_S1 => [[FL_TDF_HERO, 'hero']], FL_TDF_S2 => [[FL_TDF_FAQS, 'faqs'], [FL_TDF_CTA, 'cta']]]));
    $component = TemplateDiff::of(fl_tdf_start(), fl_tdf([FL_TDF_S1 => [[FL_TDF_HERO, 'hero'], [FL_TDF_CTA, 'feature']], FL_TDF_S2 => [[FL_TDF_FAQS, 'faqs']]]));
    $section = TemplateDiff::of(fl_tdf_start(), fl_tdf([FL_TDF_S1 => [[FL_TDF_HERO, 'hero'], [FL_TDF_CTA, 'cta']]]));
    $kind = TemplateDiff::of(fl_tdf_start(), fl_tdf([FL_TDF_S1 => [[FL_TDF_HERO, 'hero'], [FL_TDF_CTA, 'cta'], [FL_TDF_S2, 'faqs']]]));

    expect($gone['removed'])->toBe([FL_TDF_CTA])
        ->and($across['removed'])->toBe([FL_TDF_CTA])
        ->and($component['removed'])->toBe([FL_TDF_CTA])
        ->and($section['removed'])->toBe([FL_TDF_S2, FL_TDF_FAQS])
        ->and($kind['removed'])->toBe([FL_TDF_S2, FL_TDF_FAQS]);
});

it('reads what a field value holds: nothing for a blank or an empty content block, a 0 or a false kept as values', function () {
    $links = \celo4ever\fieldslibrary\services\PageLinks::class;

    expect($links::meaningful(null))->toBeNull()
        ->and($links::meaningful(['fields' => ['fl_chip_field' => ['fields' => ['fl_simpleLabel' => null, 'fl_image' => []]], 'title' => '  ']]))->toBeNull()
        ->and($links::meaningful(['fields' => ['title' => 'Pricing', 'note' => '']]))->toBe(['fields' => ['title' => 'Pricing']])
        ->and($links::meaningful(false))->toBeFalse()
        ->and($links::meaningful(0))->toBe(0)
        ->and($links::meaningful([12, null]))->toBe([12]);
});
