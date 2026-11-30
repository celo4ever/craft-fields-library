<?php

use celo4ever\fieldslibrary\templates\Template;
use celo4ever\fieldslibrary\templates\TemplateSlots;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

// A linked page's block names its slot, not a preset (docs/specs/PAGE-TEMPLATES.md §4.6). The usage reads it as the preset
// it draws, so «where used», the delete guard, the default guard and «View in context» stay true.

const FL_LUS_HERO = 'af692b5b-a8c9-4d0d-98b9-c7fde8560075';
const FL_LUS_SPLIT = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
const FL_LUS_CENTERED = 'd327fb60-cea4-4fdd-b90a-47e60576bb93';
const FL_LUS_TEMPLATE = '77777777-7777-4777-8777-777777777777';
const FL_LUS_SLOT = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb1';

// Pre:  none
// Post: returns a harness with the shipped presets installed, the hero field placed in layout 1, a template whose Hero
//       slot is on Centered, and page 10 holding a Section (20) whose hero block (100) fills that slot
function fl_lus_harness(): Harness
{
    $h = Harness::real();
    expect($h->service->install()->ok())->toBeTrue();
    $h->place('hero', FL_LUS_HERO, 'fl_hero_dropdown', 'Hero', 1);
    $h->templates = [new Template(FL_LUS_TEMPLATE, 'home', 'Home', 1, [
        ['id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1', 'preset' => '37cb81f5-75cf-4e79-bcba-de3aba76ec3f', 'modules' => [
            ['id' => FL_LUS_SLOT, 'component' => 'hero', 'preset' => FL_LUS_CENTERED],
        ]],
    ])];
    $h->element(10, 9);
    $h->element(20, 8, [], 10);
    $h->element(100, 1, [FL_LUS_HERO => TemplateSlots::ref(FL_LUS_TEMPLATE, FL_LUS_SLOT)], 20);

    return $h;
}

it('counts a linked block as a user of its slot\'s preset, and of no other', function () {
    $h = fl_lus_harness();
    $centered = $h->manager()->usage($h->manager()->byUid(FL_LUS_CENTERED));
    $split = $h->manager()->usage($h->manager()->byUid(FL_LUS_SPLIT));

    expect(array_column($centered['content'], 'elementId'))->toBe([100])
        ->and(array_map(static fn (array $item): ?string => $item['via'] ?? null, $centered['content']))->toBe([null])
        ->and(array_column($split['content'], 'elementId'))->toBe([]);
});

it('counts a block whose slot is gone as relying on the default it draws', function () {
    $h = fl_lus_harness();
    $h->element(101, 1, [FL_LUS_HERO => TemplateSlots::ref(FL_LUS_TEMPLATE, 'cccccccc-cccc-4ccc-8ccc-cccccccccccc')], 20);
    $split = $h->manager()->usage($h->manager()->byUid(FL_LUS_SPLIT));

    expect(array_map(static fn (array $item): array => [$item['elementId'], $item['via'] ?? null], $split['content']))->toBe([[101, 'default']]);
});
