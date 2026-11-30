<?php

use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once dirname(__DIR__) . '/support.php';

// The FAQs templates (src/components/faqs/templates/{columns,two-columns}.twig): the accordion markup of
// RI §2.9 with the runtime hooks of resources/runtime/HOOKS.md §2.

// Preset handle => [variant, item wrapper node, the nodes between section and the item wrapper].
const FL_RC_FAQS_PRESETS = [
    'accordion' => ['columns', 'item', ['list']],
    'two-columns' => ['two-columns', 'card', ['wrapper', 'grid', 'col']],
];

// Pre:  $count >= 0
// Post: returns an fl_faqs_module block with $count FAQ blocks and the given preset uid
function fl_rc_faqs_block(string $presetUid, int $count, int $id = 77): FakeElement
{
    $items = [];
    for ($n = 1; $n <= $count; $n++) {
        $items[] = new FakeElement(900 + $n, 'fl_faq', [
            'fl_simpleLabel' => "Question {$n}?",
            'fl_simple_rich_text' => $n === 2 ? '' : new Markup("<p>Answer {$n}.</p>", 'UTF-8'),
        ]);
    }

    return new FakeElement($id, 'fl_faqs_module', [
        'fl_faqs_dropdown' => $presetUid,
        'fl_faqs' => new FakeQuery($items),
        'fl_section_titles' => fl_rd_block([
            'fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('FAQ')]),
            'fl_subtitle_field' => fl_rd_block(['fl_inline_text' => null]),
        ]),
    ]);
}

// Pre:  $x holds a rendered FAQs block whose ids use $blockId; $count items were rendered
// Post: asserts every question/panel pair carries the HOOKS.md §2 hooks, ids 1..$count, the closed marks (the closed
//       look being the panel's preset classes, P15)
function fl_rc_faqs_expect_hooks(DOMXPath $x, string $blockId, int $count): void
{
    $buttons = $x->query('//h3/button');
    expect($buttons->length)->toBe($count)
        ->and($x->query('//*[@data-faq-toggle or @class="plus" or contains(@id, "faq-panel") and not(starts-with(@id, "fl-faqs-"))]')->length)->toBe(0);
    for ($n = 1; $n <= $count; $n++) {
        $heading = "fl-faqs-{$blockId}-heading-{$n}";
        $panel = "fl-faqs-{$blockId}-panel-{$n}";
        $button = $x->query("//h3[@id='{$heading}']/button")->item(0);
        $wrap = $x->query("//*[@id='{$panel}']")->item(0);

        expect($button)->not->toBeNull()
            ->and($button->getAttribute('type'))->toBe('button')
            ->and($button->getAttribute('aria-expanded'))->toBe('false')
            ->and($button->getAttribute('aria-controls'))->toBe($panel)
            ->and($button->hasAttribute('data-fl-faq-toggle'))->toBeTrue()
            ->and($x->query('span[contains(@class, "mr-4")]', $button)->length)->toBe(1)
            ->and($x->query('svg/path[contains(@class, "in-aria-expanded:hidden")]', $button)->length)->toBe(1)
            ->and($wrap->getAttribute('role'))->toBe('region')
            ->and($wrap->getAttribute('aria-labelledby'))->toBe($heading)
            ->and($wrap->getAttribute('aria-hidden'))->toBe('true')
            ->and($wrap->hasAttribute('data-fl-open'))->toBeFalse()
            ->and((string) $wrap->getAttribute('style'))->not->toContain('max-height')
            ->and(explode(' ', $wrap->getAttribute('class')))->toContain('overflow-hidden', 'grid', 'not-data-fl-open:grid-rows-[0fr]', 'not-data-fl-open:invisible');
    }
}

describe('faqs in preview mode', function () {
    it('renders every FAQs preset with its nodes, hooks and block-unique ids', function (string $handle) {
        [$variant, $itemNode, $path] = FL_RC_FAQS_PRESETS[$handle];
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('faqs', $handle);
        $context = $h->engine->context('faqs', $preset, ['mode' => 'preview', 'blockId' => 'p9']);
        $html = (string) $h->engine->renderPreset('faqs', $preset, ['mode' => 'preview', 'blockId' => 'p9']);
        $x = fl_rd_dom($html);

        expect($context['template'])->toBe("_fl/faqs/templates/{$variant}.twig")
            ->and($preset->variant)->toBe($variant)
            ->and($x->query('/html/body/div[@id="r"]/div')->item(0)->getAttribute('data-fl-node'))->toBe('section')
            ->and($x->query('//div[@data-fl-node="heading"]/h2[@data-fl-node="heading.title"]')->item(0)?->textContent)->toBe('Frequently asked questions')
            ->and($x->query('//div[@data-fl-node="heading.description"]')->length)->toBe(1)
            ->and($x->query('//p[@data-fl-node="heading.description"]')->length)->toBe(0)
            ->and($x->query("//div[@data-fl-node='{$itemNode}']")->length)->toBe(4)
            ->and($x->query("//div[@data-fl-node='{$itemNode}']/h3/button[@data-fl-node='question']")->length)->toBe(4)
            ->and($x->query("//div[@data-fl-node='{$itemNode}']/div[@data-fl-node='answerWrap']/div[@data-fl-node='answerClip']/div[@data-fl-node='answerInner']/div[@data-fl-node='answer']")->length)->toBe(4)
            ->and($x->query('//button[@data-fl-node="question"]/span')->item(0)->textContent)->toBe('How long does it take to set up?')
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
        foreach ($path as $node) {
            expect($x->query("//div[@data-fl-node='{$node}']")->length)->toBe($node === 'col' ? 2 : 1);
        }
        fl_rc_faqs_expect_hooks($x, 'p9', 4);
    })->with(array_keys(FL_RC_FAQS_PRESETS));

    it('leaves out the heading hidden on every breakpoint', function (string $handle) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('faqs', $handle);
        $settings = fl_rd_hidden($preset->settings, 'heading');
        $x = fl_rd_dom((string) $h->engine->renderPreset('faqs', null, ['mode' => 'preview', 'variant' => $preset->variant, 'settings' => $settings]));

        expect($x->query('//*[@data-fl-node="heading" or starts-with(@data-fl-node, "heading.")]')->length)->toBe(0)
            ->and($x->query('//button[@data-fl-node="question"]')->length)->toBe(4);
    })->with(array_keys(FL_RC_FAQS_PRESETS));

    it('gives the answer panel its node background as its only inline style (N1)', function () {
        $h = RenderHarness::make(['assets' => new ArrayAssetSource(['a1b2c3d4-0000-4000-8000-000000000001' => new AssetView('/uploads/bg.jpg', 'Bg', 10, 10)])]);
        $preset = $h->presets->byHandle('faqs', 'accordion');
        $settings = $preset->settings;
        $settings['nodes']['answerWrap']['bg'] = ['image' => 'a1b2c3d4-0000-4000-8000-000000000001'];
        $x = fl_rd_dom((string) $h->engine->renderPreset('faqs', null, ['mode' => 'preview', 'variant' => 'columns', 'settings' => $settings]));
        $wrap = $x->query('//div[@data-fl-node="answerWrap"]')->item(0);

        expect($wrap->getAttribute('style'))->toBe("--fl-bg:url('/uploads/bg.jpg')")
            ->and(explode(' ', $wrap->getAttribute('class')))->toContain('bg-[image:var(--fl-bg)]', 'not-data-fl-open:invisible');
    });
});

describe('faqs on the site', function () {
    it('renders the block items with ids from the block id, rich text in a div and empty answers skipped', function () {
        $h = RenderHarness::make();
        $x = fl_rd_dom((string) $h->engine->renderBlock(fl_rc_faqs_block($h->presets->byHandle('faqs', 'accordion')->uid, 3)));

        fl_rc_faqs_expect_hooks($x, '77', 3);
        expect($x->query('//*[@data-fl-node]')->length)->toBe(0)
            ->and($x->query('//h3[@id="fl-faqs-77-heading-3"]/button/span')->item(0)->textContent)->toBe('Question 3?')
            ->and($x->query('//*[@id="fl-faqs-77-panel-1"]/div/div/div/p')->item(0)?->textContent)->toBe('Answer 1.')
            ->and($x->query('//*[@id="fl-faqs-77-panel-2"]/div/div/*')->length)->toBe(0)
            ->and($x->query('//h2')->item(0)->textContent)->toBe('FAQ')
            ->and($x->query('//h2/following-sibling::p')->length)->toBe(0);
    });

    it('splits two columns at ceil(n/2) and numbers the second column on from it', function () {
        $h = RenderHarness::make();
        $x = fl_rd_dom((string) $h->engine->renderBlock(fl_rc_faqs_block($h->presets->byHandle('faqs', 'two-columns')->uid, 5, 78)));
        $cols = $x->query('/html/body/div[@id="r"]/div/div[2]/div/div');

        expect($cols->length)->toBe(2)
            ->and($x->query('div/h3', $cols->item(0))->length)->toBe(3)
            ->and($x->query('div/h3', $cols->item(1))->length)->toBe(2)
            ->and($x->query('div/h3', $cols->item(1))->item(0)->getAttribute('id'))->toBe('fl-faqs-78-heading-4');
        fl_rc_faqs_expect_hooks($x, '78', 5);
    });
});
