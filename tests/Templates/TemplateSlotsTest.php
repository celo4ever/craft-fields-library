<?php

use celo4ever\fieldslibrary\templates\Template;
use celo4ever\fieldslibrary\templates\TemplateSlots;

// A linked page's block names the slot it fills in its preset field (docs/specs/PAGE-TEMPLATES.md §4.6):
// 'template:<template uid>:<slot id>', which resolves to the slot's preset.

const FL_TSL_TEMPLATE = '77777777-7777-4777-8777-777777777777';
const FL_TSL_SECTION = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1';
const FL_TSL_HERO = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb1';
const FL_TSL_SECTION_PRESET = '11111111-1111-4111-8111-111111111111';
const FL_TSL_HERO_PRESET = '22222222-2222-4222-8222-222222222222';

// Pre:  none
// Post: returns a template of one Section holding one Hero
function fl_tsl_template(): Template
{
    return new Template(FL_TSL_TEMPLATE, 'home', 'Home', 1, [
        ['id' => FL_TSL_SECTION, 'preset' => FL_TSL_SECTION_PRESET, 'modules' => [
            ['id' => FL_TSL_HERO, 'component' => 'hero', 'preset' => FL_TSL_HERO_PRESET],
        ]],
    ]);
}

it('writes and reads a slot value, and tells it from a preset uid or anything else', function () {
    $ref = TemplateSlots::ref(FL_TSL_TEMPLATE, FL_TSL_HERO);

    expect($ref)->toBe('template:' . FL_TSL_TEMPLATE . ':' . FL_TSL_HERO)
        ->and(TemplateSlots::parse($ref))->toBe(['template' => FL_TSL_TEMPLATE, 'slot' => FL_TSL_HERO])
        ->and(TemplateSlots::parse(strtoupper($ref)))->not->toBeNull()
        ->and(TemplateSlots::parse(FL_TSL_HERO_PRESET))->toBeNull()
        ->and(TemplateSlots::parse('template:' . FL_TSL_TEMPLATE))->toBeNull()
        ->and(TemplateSlots::parse('template:x:y'))->toBeNull()
        ->and(TemplateSlots::parse(null))->toBeNull()
        ->and(TemplateSlots::parse(['template' => FL_TSL_TEMPLATE]))->toBeNull();
});

it('finds a template\'s slot: a Section as the section component, a block as its own', function () {
    $template = fl_tsl_template();

    expect($template->slot(FL_TSL_SECTION))->toBe(['component' => 'section', 'preset' => FL_TSL_SECTION_PRESET])
        ->and($template->slot(FL_TSL_HERO))->toBe(['component' => 'hero', 'preset' => FL_TSL_HERO_PRESET])
        ->and($template->slot('cccccccc-cccc-4ccc-8ccc-cccccccccccc'))->toBeNull();
});

it('resolves a slot value to its slot\'s preset, reading each template once, and nothing for a missing template or slot', function () {
    $reads = 0;
    $slots = new TemplateSlots(static function (string $uid) use (&$reads): ?Template {
        $reads++;

        return $uid === FL_TSL_TEMPLATE ? fl_tsl_template() : null;
    });

    expect($slots->presetOf(TemplateSlots::ref(FL_TSL_TEMPLATE, FL_TSL_HERO)))->toBe(FL_TSL_HERO_PRESET)
        ->and($slots->presetOf(TemplateSlots::ref(FL_TSL_TEMPLATE, FL_TSL_SECTION)))->toBe(FL_TSL_SECTION_PRESET)
        ->and($slots->presetOf(TemplateSlots::ref(FL_TSL_TEMPLATE, 'cccccccc-cccc-4ccc-8ccc-cccccccccccc')))->toBeNull()
        ->and($slots->presetOf(TemplateSlots::ref('66666666-6666-4666-8666-666666666666', FL_TSL_HERO)))->toBeNull()
        ->and($slots->presetOf(TemplateSlots::ref('66666666-6666-4666-8666-666666666666', FL_TSL_HERO)))->toBeNull()
        ->and($slots->presetOf(FL_TSL_HERO_PRESET))->toBe(FL_TSL_HERO_PRESET)
        ->and($slots->presetOf(null))->toBeNull()
        ->and($reads)->toBe(2);
});
