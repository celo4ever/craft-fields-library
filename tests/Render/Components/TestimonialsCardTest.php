<?php

use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once dirname(__DIR__) . '/support.php';

// The Testimonials card templates (src/components/testimonials-card/templates/{dark,light,gradient}.twig):
// the cards of RI §2.12, one per item, standalone in the card's own preview and per testimonial through
// the testimonials component.

const FL_RC_TC_AVATAR_UID = 'a7a7a7a7-0000-4000-8000-000000000001';

// Pre:  $fields overrides the fields of one fl_testimonial entry
// Post: returns an fl_testimonials_module block (grid layout) with that one testimonial and card $cardUid
function fl_rc_tc_block(RenderHarness $h, string $cardUid, array $fields = []): FakeElement
{
    $testimonial = new FakeElement(801, 'fl_testimonial', $fields + [
        'fl_name' => 'Ana',
        'fl_role' => 'Founder',
        'fl_simple_rich_text' => new Markup('<p>Great work.</p>', 'UTF-8'),
        'fl_star_rating' => 4,
        'fl_image' => new FakeQuery([new FakeAsset('/uploads/ana.jpg', 'Portrait', null, 400, 400)]),
        'fl_company' => 'Acme',
    ]);

    return new FakeElement(67, 'fl_testimonials_module', [
        'fl_testimonials_layout' => $h->presets->byHandle('testimonials', 'grid')->uid,
        'fl_testimonials_card' => $cardUid,
        'fl_testimonials' => new FakeQuery([$testimonial]),
    ]);
}

// Pre:  $html holds exactly one rendered card
// Post: returns the card's DOM and its root element
function fl_rc_tc_card(string $html): array
{
    $x = fl_rd_dom($html);

    return [$x, $x->query('//div[contains(@class, "rounded-[var(--fl-radius-lg)]")]')->item(0)];
}

describe('testimonials-card in preview mode', function () {
    it('renders every card preset once per placeholder testimonial with its nodes', function (string $handle, array $nodes) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('testimonials-card', $handle);
        $context = $h->engine->context('testimonials-card', $preset, ['mode' => 'preview']);
        $html = (string) $h->engine->renderPreset('testimonials-card', $preset, ['mode' => 'preview']);
        $x = fl_rd_dom($html);

        expect($context['template'])->toBe("_fl/testimonials-card/templates/{$preset->variant}.twig")
            ->and($x->query('/html/body/div[@id="r"]/div[@data-fl-node="card"]')->length)->toBe(3)
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
        foreach ($nodes as $node => $count) {
            expect($x->query("//*[@data-fl-node='{$node}']")->length)->toBe($count, "{$handle} {$node}");
        }
    })->with([
        'dark' => ['dark', ['role' => 3, 'text' => 3, 'name' => 3]],
        'light' => ['light', ['stars' => 3, 'text' => 3, 'authorRow' => 3, 'name' => 3]],
        'gradient' => ['gradient', ['text' => 3, 'authorRow' => 3, 'name' => 3, 'company' => 3]],
    ]);

    it('prefixes the dark name with an em dash', function () {
        $h = RenderHarness::make();
        $x = fl_rd_dom((string) $h->engine->renderPreset('testimonials-card', $h->presets->byHandle('testimonials-card', 'dark'), ['mode' => 'preview', 'repeat' => 1]));

        expect($x->query('//p[@data-fl-node="name"]')->item(0)->textContent)->toBe('— Sarah K.');
    });

    it('renders the avatar from the preset sample, without dimensions, its alt the name', function (string $handle) {
        $h = RenderHarness::make(['assets' => new ArrayAssetSource([FL_RC_TC_AVATAR_UID => new AssetView('/uploads/avatar.jpg', 'Avatar', 400, 400)])]);
        $preset = $h->presets->byHandle('testimonials-card', $handle);
        $settings = $preset->settings;
        $settings['samples']['avatar'] = FL_RC_TC_AVATAR_UID;
        $x = fl_rd_dom((string) $h->engine->renderPreset('testimonials-card', null, ['mode' => 'preview', 'variant' => $preset->variant, 'settings' => $settings, 'repeat' => 1]));
        $img = $x->query('//div[@data-fl-node="authorRow"]/img[@data-fl-node="avatar"]')->item(0);

        expect($img->getAttribute('src'))->toBe('/uploads/avatar.jpg')
            ->and($img->getAttribute('alt'))->toBe('Sarah K.')
            ->and($img->hasAttribute('width'))->toBeFalse()
            ->and($img->hasAttribute('height'))->toBeFalse()
            ->and(explode(' ', $img->getAttribute('class')))->toContain('rounded-full', 'object-cover');
    })->with(['light', 'gradient']);
});

describe('testimonials-card on the site', function () {
    it('renders the dark card: role, text and the em-dash name, skipping an empty role', function () {
        $h = RenderHarness::make();
        [$x, $card] = fl_rc_tc_card((string) $h->engine->renderBlock(fl_rc_tc_block($h, $h->presets->byHandle('testimonials-card', 'dark')->uid)));
        [$y] = fl_rc_tc_card((string) $h->engine->renderBlock(fl_rc_tc_block($h, $h->presets->byHandle('testimonials-card', 'dark')->uid, ['fl_role' => ''])));

        expect($x->query('p', $card)->item(0)->textContent)->toBe('Founder')
            ->and($x->query('div/p', $card)->item(0)->textContent)->toBe('Great work.')
            ->and($x->query('p', $card)->item(1)->textContent)->toBe('— Ana')
            ->and($x->query('//img')->length)->toBe(0)
            ->and($y->query('//p[.="Founder"]')->length)->toBe(0)
            ->and($y->query('//p[.="— Ana"]')->length)->toBe(1);
    });

    it('renders the light card rating as the stars node, a row of one star node per point it colours, named for assistive technology', function () {
        $h = RenderHarness::make();
        $uid = $h->presets->byHandle('testimonials-card', 'light')->uid;
        [$x, $card] = fl_rc_tc_card((string) $h->engine->renderBlock(fl_rc_tc_block($h, $uid)));
        [$none] = fl_rc_tc_card((string) $h->engine->renderBlock(fl_rc_tc_block($h, $uid, ['fl_star_rating' => null])));
        $row = $x->query('div[@role="img"]', $card)->item(0);
        $stars = $x->query('svg', $row);
        $img = $x->query('//img')->item(0);

        expect($row->getAttribute('class'))->toBe('text-amber-400 flex gap-1')
            ->and($row->getAttribute('aria-label'))->toBe('4 out of 5 stars')
            ->and($stars->length)->toBe(4)
            ->and($stars->item(0)->getAttribute('class'))->toBe('w-3.5 h-3.5')
            ->and($stars->item(0)->hasAttribute('width'))->toBeFalse()
            ->and($stars->item(0)->getAttribute('viewbox'))->toBe('0 0 16 16')
            ->and($stars->item(0)->getAttribute('fill'))->toBe('currentColor')
            ->and($stars->item(0)->getAttribute('aria-hidden'))->toBe('true')
            ->and($none->query('//div[@role="img"]')->length)->toBe(0)
            ->and($img->getAttribute('src'))->toBe('/uploads/ana.jpg')
            ->and($img->getAttribute('alt'))->toBe('Ana')
            ->and($img->hasAttribute('width'))->toBeFalse();
    });

    it('renders the gradient card company from fl_company (K2) and skips empty text nodes (N25)', function () {
        $h = RenderHarness::make();
        $uid = $h->presets->byHandle('testimonials-card', 'gradient')->uid;
        [$x, $card] = fl_rc_tc_card((string) $h->engine->renderBlock(fl_rc_tc_block($h, $uid)));
        [$y, $bare] = fl_rc_tc_card((string) $h->engine->renderBlock(fl_rc_tc_block($h, $uid, ['fl_company' => null, 'fl_name' => '', 'fl_image' => new FakeQuery([])])));

        expect($x->query('div[1]/svg[@aria-hidden="true"]', $card)->item(0)->getAttribute('class'))->toBe('w-[20px] h-[18px] opacity-70 fill-white')
            ->and($x->query('div[3]/div/p', $card)->item(0)->textContent)->toBe('Ana')
            ->and($x->query('div[3]/div/p', $card)->item(1)->textContent)->toBe('Acme')
            ->and($x->query('div[3]/img', $card)->length)->toBe(1)
            ->and($y->query('div[3]/div/p', $bare)->length)->toBe(0)
            ->and($y->query('div[3]/img', $bare)->length)->toBe(0);
    });
});
