<?php

use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once dirname(__DIR__) . '/support.php';

// The Tabs template (src/components/tabs/templates/default.twig): the start state and the runtime hooks of
// resources/runtime/HOOKS.md §9, the accordion headers a preset shows, and the fade under reduced motion.

const FL_RC_TABS_PRESETS = ['underline', 'pills', 'side', 'accordion'];

// Pre:  $tabs lists fl_tab blocks
// Post: returns an fl_tabs_module block holding $tabs, styled by preset $uid
function fl_rc_tabs_block(string $uid, array $tabs, int $id = 88): FakeElement
{
    return new FakeElement($id, 'fl_tabs_module', [
        'fl_tabs_dropdown' => $uid,
        'fl_section_titles' => fl_rd_block(['fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('How we work')])]),
        'fl_tabs' => new FakeQuery($tabs),
    ]);
}

// Pre:  none
// Post: returns one fl_tab block with the given label, title, text, button and image
function fl_rc_tab(string $label, ?string $headline, string $text, ?FakeLink $button = null, ?FakeAsset $image = null): FakeElement
{
    return new FakeElement(null, 'fl_tab', [
        'label' => $label,
        'headline' => $headline,
        'fl_simple_rich_text' => new Markup($text, 'UTF-8'),
        'fl_link' => $button,
        'fl_image_video' => new FakeQuery($image === null ? [] : [$image]),
    ]);
}

// Pre:  $x holds one rendered tabs group of $count tabs
// Post: asserts the start state: one trigger and one panel per tab, keyed 1..$count, the first active and the
//       other panels hidden, each panel fading in only under motion-safe
function fl_rc_tabs_expect_start(DOMXPath $x, int $count): void
{
    $group = $x->query('//*[@data-fl-tabs]');
    expect($group->length)->toBe(1);
    $triggers = $x->query('.//button[@data-fl-tab]', $group->item(0));
    $panels = $x->query('.//div[@data-fl-tab-panel]', $group->item(0));
    expect($triggers->length)->toBe($count)->and($panels->length)->toBe($count);
    for ($n = 0; $n < $count; $n++) {
        $trigger = $triggers->item($n);
        $panel = $panels->item($n);
        expect($trigger->getAttribute('type'))->toBe('button')
            ->and($trigger->getAttribute('data-fl-tab'))->toBe((string) ($n + 1))
            ->and($trigger->hasAttribute('data-active'))->toBe($n === 0)
            ->and($panel->getAttribute('data-fl-tab-panel'))->toBe((string) ($n + 1))
            ->and($panel->hasAttribute('data-active'))->toBe($n === 0)
            ->and($panel->hasAttribute('hidden'))->toBe($n > 0)
            ->and(explode(' ', $panel->getAttribute('class')))->toContain('motion-safe:starting:opacity-0')
            ->and($panel->getAttribute('class'))->not->toMatch('/(?<!motion-safe:)starting:opacity-0/');
    }
}

describe('tabs in preview mode', function () {
    it('renders every Tabs preset with its nodes and the runtime\'s start state', function (string $handle) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('tabs', $handle);
        $html = (string) $h->engine->renderPreset('tabs', $preset, ['mode' => 'preview', 'blockId' => 'p7']);
        $x = fl_rd_dom($html);

        expect($x->query('/html/body/div[@id="r"]/div')->item(0)->getAttribute('data-fl-node'))->toBe('section')
            ->and($x->query('//div[@data-fl-node="tabs"]')->item(0)->getAttribute('id'))->toBe('fl-tabs-p7')
            ->and($x->query('//div[@data-fl-node="tabList"]/button[@data-fl-node="tab"]')->item(1)?->textContent)->toBe('Design')
            ->and($x->query('//div[@data-fl-node="panels"]/div[@data-fl-node="tabItem"]/div[@data-fl-node="panel"]/div[@data-fl-node="body"]/h3[@data-fl-node="title"]')->item(2)?->textContent)->toBe('We publish and measure')
            ->and($x->query('//div[@data-fl-node="body"]/div[@data-fl-node="text"][normalize-space()]')->length)->toBe(3)
            ->and($x->query('//div[@data-fl-node="body"]/a[@data-fl-node="button"]')->length)->toBe(3)
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
        fl_rc_tabs_expect_start($x, 3);
    })->with(FL_RC_TABS_PRESETS);

    it('renders an accordion header over each panel only where the preset shows it', function (string $handle) {
        $h = RenderHarness::make();
        $x = fl_rd_dom((string) $h->engine->renderPreset('tabs', $h->presets->byHandle('tabs', $handle), ['mode' => 'preview']));
        $headers = $x->query('//div[@data-fl-node="tabItem"]/h3[@data-fl-node="header"]/button[@data-fl-node="headerButton"]');

        if ($handle !== 'accordion') {
            expect($headers->length)->toBe(0);

            return;
        }
        expect($headers->length)->toBe(3);
        foreach ([0, 1, 2] as $n) {
            $header = $headers->item($n);
            expect($header->getAttribute('data-fl-tab-header'))->toBe((string) ($n + 1))
                ->and($header->getAttribute('aria-expanded'))->toBe($n === 0 ? 'true' : 'false')
                ->and($header->hasAttribute('data-active'))->toBe($n === 0)
                ->and($x->query('following-sibling::div[@data-fl-tab-panel]', $header->parentNode)->length)->toBe(1)
                ->and($x->query('svg[@data-fl-node="headerIcon"][@aria-hidden="true"]', $header)->length)->toBe(1);
        }
        expect($x->query('//div[@data-fl-node="tabList"]')->item(0)->getAttribute('class'))->toContain('max-md:hidden!')
            ->and($x->query('//h3[@data-fl-node="header"]')->item(0)->getAttribute('class'))->toContain('md:hidden!');
    })->with(FL_RC_TABS_PRESETS);
});

describe('tabs on the site', function () {
    it('renders one tab per block with its fields, leaving out the parts a tab has no content for', function () {
        $h = RenderHarness::make();
        $block = fl_rc_tabs_block($h->presets->byHandle('tabs', 'underline')->uid, [
            fl_rc_tab('Discovery', 'We listen', '<p>Two sessions.</p>', new FakeLink('https://example.com/process', 'See the process'), new FakeAsset('/uploads/d.jpg', null, 'Workshop', 1600, 1200)),
            fl_rc_tab('Design', null, ''),
        ]);
        $x = fl_rd_dom((string) $h->engine->renderBlock($block));

        fl_rc_tabs_expect_start($x, 2);
        expect($x->query('//*[@data-fl-node]')->length)->toBe(0)
            ->and($x->query('//*[@data-fl-tabs]')->item(0)->getAttribute('id'))->toBe('fl-tabs-88')
            ->and($x->query('//button[@data-fl-tab="2"]')->item(0)->textContent)->toBe('Design')
            ->and($x->query('//div[@data-fl-tab-panel="1"]//img')->item(0)?->getAttribute('src'))->toBe('/uploads/d.jpg')
            ->and($x->query('//div[@data-fl-tab-panel="1"]//h3')->item(0)?->textContent)->toBe('We listen')
            ->and($x->query('//div[@data-fl-tab-panel="1"]//a')->item(0)?->getAttribute('href'))->toBe('https://example.com/process')
            ->and($x->query('//div[@data-fl-tab-panel="2"]//img | //div[@data-fl-tab-panel="2"]//h3 | //div[@data-fl-tab-panel="2"]//a')->length)->toBe(0)
            ->and($x->query('//h2')->item(0)->textContent)->toBe('How we work');
    });

    it('renders the heading alone for a block without tabs', function () {
        $h = RenderHarness::make();
        $x = fl_rd_dom((string) $h->engine->renderBlock(fl_rc_tabs_block($h->presets->byHandle('tabs', 'underline')->uid, [])));

        expect($x->query('//*[@data-fl-tabs]')->length)->toBe(0)
            ->and($x->query('//h2')->item(0)->textContent)->toBe('How we work');
    });
});
