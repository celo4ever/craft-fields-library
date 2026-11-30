<?php

use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once __DIR__ . '/support.php';

// Eager loading on the site (P3-CONTRACTS §10, N21): a list prop's query loads the element fields its items
// read, including the ones the nested card reads, so a block of testimonials costs one avatar query instead
// of one per card.

const FL_EL_CARD_LIGHT = 'b44d9d0b-9fe1-45c9-8b44-b2c09aac17ce';

// Pre:  $count >= 0
// Post: returns $count fl_testimonial entries, ids 801.., each with its own avatar query
function fl_el_testimonials(int $count): array
{
    $items = [];
    for ($i = 0; $i < $count; $i++) {
        $items[] = new FakeElement(801 + $i, 'fl_testimonial', [
            'fl_name' => "Person {$i}",
            'fl_role' => "Role {$i}",
            'fl_simple_rich_text' => new Markup("<p>Quote {$i}</p>", 'UTF-8'),
            'fl_star_rating' => 4,
            'fl_image' => new FakeQuery([new FakeAsset("/uploads/avatar-{$i}.jpg", null, null, 400, 400)]),
            'fl_company' => "Company {$i}",
        ]);
    }

    return $items;
}

describe('testimonials avatars (N21)', function () {
    it('eager-loads fl_image on the list query and renders every card avatar from the loaded items', function () {
        $h = RenderHarness::make();
        $list = new FakeQuery(fl_el_testimonials(3));
        $block = new FakeElement(66, 'fl_testimonials_module', [
            'fl_testimonials_layout' => $h->presets->byHandle('testimonials', 'grid')->uid,
            'fl_testimonials_card' => FL_EL_CARD_LIGHT,
            'fl_testimonials' => $list,
            'fl_section_titles' => null,
        ]);
        $x = fl_rd_dom((string) $h->engine->renderBlock($block));
        $sources = array_map(static fn (DOMElement $img): string => $img->getAttribute('src'), iterator_to_array($x->query('//img')));

        expect($list->calls->getArrayCopy())->toBe([['fl_image']])
            ->and($list->with)->toBe([])
            ->and($sources)->toBe(['/uploads/avatar-0.jpg', '/uploads/avatar-1.jpg', '/uploads/avatar-2.jpg']);
    });

    it('declares the avatar on the testimonials list, as the card reads it', function () {
        $library = RenderHarness::library();
        $list = $library->get('testimonials')->props()['items.avatar'];
        $card = $library->get('testimonials-card')->props()['items.avatar'];

        expect([$list['type'], $list['source']])->toBe([$card['type'], $card['source']]);
    });
});
