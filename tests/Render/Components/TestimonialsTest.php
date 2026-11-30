<?php

use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once dirname(__DIR__) . '/support.php';

// The Testimonials templates (src/components/testimonials/templates/{grid,scroll,vertical}.twig): the
// layouts of RI §2.11, each card rendered by the testimonials-card preset r.card through the renderer's
// 'item' option.

const FL_RC_T_CARD_DARK = '0d764f8d-9c3c-415a-a96c-44a56b32d1ea';
const FL_RC_T_CARD_LIGHT = 'b44d9d0b-9fe1-45c9-8b44-b2c09aac17ce';

// Pre:  $people lists [name, stars] pairs
// Post: returns fl_testimonial entries for them, ids 701.., each with an avatar, a role and a company
function fl_rc_t_items(array $people): array
{
    $items = [];
    foreach (array_values($people) as $i => [$name, $stars]) {
        $items[] = new FakeElement(701 + $i, 'fl_testimonial', [
            'fl_name' => $name,
            'fl_role' => "Role {$i}",
            'fl_simple_rich_text' => new Markup("<p>Quote {$i}</p>", 'UTF-8'),
            'fl_star_rating' => $stars,
            'fl_image' => new FakeQuery([new FakeAsset("/uploads/avatar-{$i}.jpg", null, null, 400, 400)]),
            'fl_company' => "Company {$i}",
        ]);
    }

    return $items;
}

// Pre:  $layoutUid is a testimonials preset uid; $card is the fl_testimonials_card value
// Post: returns an fl_testimonials_module block over $items
function fl_rc_t_block(string $layoutUid, mixed $card, array $items): FakeElement
{
    return new FakeElement(66, 'fl_testimonials_module', [
        'fl_testimonials_layout' => $layoutUid,
        'fl_testimonials_card' => $card,
        'fl_testimonials' => new FakeQuery($items),
        'fl_section_titles' => fl_rd_block(['fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Reviews')])]),
    ]);
}

// Pre:  $x holds testimonials markup
// Post: returns the card names under $context in document order (the dark card's '— ' prefix removed)
function fl_rc_t_names(DOMXPath $x, DOMNode $context): array
{
    $names = [];
    foreach ($x->query('.//p[@data-fl-node="name"]', $context) as $p) {
        $names[] = preg_replace('/^— /u', '', trim($p->textContent));
    }

    return $names;
}

describe('testimonials in preview mode', function () {
    it('renders the grid with one card of the referenced card preset per item', function () {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('testimonials', 'grid');
        $context = $h->engine->context('testimonials', $preset, ['mode' => 'preview', 'repeat' => 3]);
        $html = (string) $h->engine->renderPreset('testimonials', $preset, ['mode' => 'preview', 'repeat' => 3]);
        $x = fl_rd_dom($html);
        $container = $x->query('//div[@data-fl-node="section"]/div[@data-fl-node="container"]')->item(0);

        expect($context['template'])->toBe('_fl/testimonials/templates/grid.twig')
            ->and($context['vars']['r']['card']->uid)->toBe(FL_RC_T_CARD_DARK)
            ->and($x->query('//div[@data-fl-node="heading"]/h2[@data-fl-node="heading.title"]')->item(0)?->textContent)->toBe('What our customers say')
            ->and($x->query('div[@data-fl-node="card"]', $container)->length)->toBe(3)
            ->and(fl_rc_t_names($x, $container))->toBe(['Sarah K.', 'James L.', 'Maria T.'])
            ->and($x->query('//p[@data-fl-node="role"]')->item(0)->textContent)->toBe('Product Designer')
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
    });

    it('renders the scroll rowWrapper once per track, forward and reversed, each list twice', function () {
        $h = RenderHarness::make();
        $html = (string) $h->engine->renderPreset('testimonials', $h->presets->byHandle('testimonials', 'scroll'), ['mode' => 'preview', 'repeat' => 3]);
        $x = fl_rd_dom($html);
        $rows = $x->query('//div[@data-fl-node="section"]/div[@data-fl-node="rowWrapper"]');
        $section = $x->query('//div[@data-fl-node="section"]')->item(0);

        expect($rows->length)->toBe(2)
            ->and(explode(' ', $section->getAttribute('class')))->toContain('overflow-hidden')
            ->and(explode(' ', $rows->item(0)->getAttribute('class')))->toContain('relative', 'overflow-hidden')
            ->and(explode(' ', $rows->item(1)->getAttribute('class')))->toContain('relative', 'overflow-hidden')
            ->and($x->query('div[@data-fl-node="track"]', $rows->item(0))->length)->toBe(1)
            ->and($x->query('div[@data-fl-node="trackReverse"]', $rows->item(1))->length)->toBe(1)
            ->and(fl_rc_t_names($x, $rows->item(0)))->toBe(['Sarah K.', 'James L.', 'Maria T.', 'Sarah K.', 'James L.', 'Maria T.'])
            ->and(fl_rc_t_names($x, $rows->item(1)))->toBe(['Maria T.', 'James L.', 'Sarah K.', 'Maria T.', 'James L.', 'Sarah K.'])
            ->and($x->query('//div[@data-fl-node="stars"][@role="img"]')->length)->toBe(12);
    });

    it('splits the vertical columns at ceil(n/3), each column holding its slice twice', function () {
        $h = RenderHarness::make();
        $html = (string) $h->engine->renderPreset('testimonials', $h->presets->byHandle('testimonials', 'vertical-columns'), ['mode' => 'preview', 'repeat' => 5]);
        $x = fl_rd_dom($html);
        $grid = $x->query('//div[@data-fl-node="section"]/div[@data-fl-node="grid"]')->item(0);

        expect(explode(' ', $x->query('//div[@data-fl-node="section"]')->item(0)->getAttribute('class')))->toContain('overflow-hidden', 'relative')
            ->and(explode(' ', $grid->getAttribute('class')))->toContain('overflow-hidden')
            ->and(fl_rc_t_names($x, $x->query('div[@data-fl-node="col1"]', $grid)->item(0)))->toBe(['Sarah K.', 'James L.', 'Sarah K.', 'James L.'])
            ->and(fl_rc_t_names($x, $x->query('div[@data-fl-node="col2"]', $grid)->item(0)))->toBe(['Maria T.', 'Sarah K.', 'Maria T.', 'Sarah K.'])
            ->and(fl_rc_t_names($x, $x->query('div[@data-fl-node="col3"]', $grid)->item(0)))->toBe(['James L.', 'James L.'])
            ->and($x->query('//p[@data-fl-node="company"]')->item(0)?->textContent)->toBe('Northpeak');
    });

    it('leaves out the heading hidden on every breakpoint', function (string $handle) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('testimonials', $handle);
        $settings = fl_rd_hidden($preset->settings, 'heading');
        $x = fl_rd_dom((string) $h->engine->renderPreset('testimonials', null, ['mode' => 'preview', 'variant' => $preset->variant, 'settings' => $settings, 'repeat' => 2]));

        expect($x->query('//*[@data-fl-node="heading" or starts-with(@data-fl-node, "heading.")]')->length)->toBe(0)
            ->and($x->query('//div[@data-fl-node="card"]')->length)->toBeGreaterThan(0);
    })->with(['grid', 'scroll', 'vertical-columns']);
});

describe('testimonials on the site', function () {
    it('renders the preset card, or the entry override', function () {
        $h = RenderHarness::make();
        $grid = $h->presets->byHandle('testimonials', 'grid')->uid;
        $items = fl_rc_t_items([['Ana', 3], ['Ben', 5]]);
        $preset = fl_rd_dom((string) $h->engine->renderBlock(fl_rc_t_block($grid, null, $items)));
        $override = fl_rd_dom((string) $h->engine->renderBlock(fl_rc_t_block($grid, FL_RC_T_CARD_LIGHT, $items)));

        expect(trim($preset->query('//p[contains(., "Ana")]')->item(0)->textContent))->toBe('— Ana')
            ->and($preset->query('//div[@role="img"]')->length)->toBe(0)
            ->and($override->query('//div[@role="img"]')->length)->toBe(2)
            ->and($override->query('//div[@role="img"]')->item(0)->getAttribute('aria-label'))->toBe('3 out of 5 stars')
            ->and($override->query('//div[@role="img"]')->item(0)->getElementsByTagName('svg')->length)->toBe(3)
            ->and($override->query('//*[@data-fl-node]')->length)->toBe(0)
            ->and($override->query('//h2')->item(0)->textContent)->toBe('Reviews');
    });

    it('renders the cards with the default card when there is neither an override nor a preset card (N14)', function () {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('testimonials', 'grid');
        $settings = $preset->settings;
        $settings['refs'] = [];
        $html = (string) $h->engine->renderBlock(fl_rc_t_block($preset->uid, null, fl_rc_t_items([['Ana', 3], ['Ben', 5]])), ['preset' => $preset->with(['settings' => $settings])]);
        $x = fl_rd_dom($html);

        expect($x->query('/html/body/div[@id="r"]/div/div[2]/div')->length)->toBe(2)
            ->and($html)->toContain('Ana')
            ->and($html)->toContain('Ben');
    });
});
