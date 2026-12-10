<?php

use celo4ever\fieldslibrary\templates\Template;
use celo4ever\fieldslibrary\templates\TemplateSlots;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once __DIR__ . '/../Render/support.php';

// A linked page's block draws its slot's preset, never its stored one (docs/specs/PAGE-TEMPLATES.md §4.6, decision 2).

const FL_LRN_TEMPLATE = '77777777-7777-4777-8777-777777777777';
const FL_LRN_HERO_SLOT = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb1';
const FL_LRN_TESTIMONIALS_SLOT = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb2';

// Pre:  $h holds the shipped presets
// Post: returns a resolver over one template whose Hero slot is on Centered and whose Testimonials slot is on Grid
function fl_lrn_slots(RenderHarness $h): TemplateSlots
{
    $template = new Template(FL_LRN_TEMPLATE, 'home', 'Home', 1, [
        ['id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1', 'preset' => $h->presets->byHandle('section', 'vertical-default')->uid, 'modules' => [
            ['id' => FL_LRN_HERO_SLOT, 'component' => 'hero', 'preset' => $h->presets->byHandle('hero', 'centered')->uid],
            ['id' => FL_LRN_TESTIMONIALS_SLOT, 'component' => 'testimonials', 'preset' => $h->presets->byHandle('testimonials', 'grid')->uid],
        ]],
    ]);

    return new TemplateSlots(static fn (string $uid): ?Template => $uid === FL_LRN_TEMPLATE ? $template : null);
}

// Pre:  none
// Post: returns a hero block holding $value in its preset field
function fl_lrn_hero(mixed $value): FakeElement
{
    return fl_rd_hero_block(['title' => 'Linked'], [], ['fl_hero_dropdown' => $value]);
}

it('draws a linked block with its slot\'s preset, whatever preset the block once held', function () {
    $h = RenderHarness::make();
    $linked = RenderHarness::make(['slots' => fl_lrn_slots($h)]);
    $centered = $h->presets->byHandle('hero', 'centered')->uid;

    expect((string) $linked->engine->renderBlock(fl_lrn_hero(TemplateSlots::ref(FL_LRN_TEMPLATE, FL_LRN_HERO_SLOT))))
        ->toBe((string) $h->engine->renderBlock(fl_lrn_hero($centered)))
        ->and($linked->engine->blockIdentity(fl_lrn_hero(TemplateSlots::ref(FL_LRN_TEMPLATE, FL_LRN_HERO_SLOT)))['preset'])->toBe($centered);
});

it('draws its component\'s default for a slot that is gone, or with no resolver', function () {
    $h = RenderHarness::make();
    $linked = RenderHarness::make(['slots' => fl_lrn_slots($h)]);
    $default = (string) $h->engine->renderBlock(fl_lrn_hero(null));

    expect((string) $linked->engine->renderBlock(fl_lrn_hero(TemplateSlots::ref(FL_LRN_TEMPLATE, 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'))))->toBe($default)
        ->and((string) RenderHarness::make()->engine->renderBlock(fl_lrn_hero(TemplateSlots::ref(FL_LRN_TEMPLATE, FL_LRN_HERO_SLOT))))->toBe($default);
});

it('draws a free block as before', function () {
    $h = RenderHarness::make();
    $linked = RenderHarness::make(['slots' => fl_lrn_slots($h)]);
    $split = $h->presets->byHandle('hero', 'split')->uid;

    expect((string) $linked->engine->renderBlock(fl_lrn_hero($split)))->toBe((string) $h->engine->renderBlock(fl_lrn_hero($split)));
});

it('gives a linked block its preset\'s card, never the card its own field names', function () {
    $h = RenderHarness::make();
    $linked = RenderHarness::make(['slots' => fl_lrn_slots($h)]);
    $light = $h->presets->byHandle('testimonials-card', 'light')->uid;
    $block = static fn (mixed $layout, ?string $card): FakeElement => new FakeElement(66, 'fl_testimonials_module', [
        'fl_testimonials_layout' => $layout,
        'fl_testimonials_card' => $card,
        'fl_testimonials' => new FakeQuery([new FakeElement(801, 'fl_testimonial', ['fl_name' => 'Ana', 'fl_role' => 'Lead', 'fl_simple_rich_text' => new Markup('<p>Quote</p>', 'UTF-8'), 'fl_star_rating' => 4, 'fl_image' => new FakeQuery([]), 'fl_company' => 'Acme'])]),
        'fl_section_titles' => null,
    ]);
    $grid = $h->presets->byHandle('testimonials', 'grid')->uid;

    expect((string) $linked->engine->renderBlock($block(TemplateSlots::ref(FL_LRN_TEMPLATE, FL_LRN_TESTIMONIALS_SLOT), $light)))
        ->toBe((string) $h->engine->renderBlock($block($grid, null)))
        ->and((string) $h->engine->renderBlock($block($grid, $light)))->not->toBe((string) $h->engine->renderBlock($block($grid, null)));
});
