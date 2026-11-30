<?php

use celo4ever\fieldslibrary\render\resolvers\SectionsResolver;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once dirname(__DIR__) . '/support.php';

// The Table of contents template (src/components/toc/templates/default.twig, docs/specs/TOC.md): one navigation, named
// for screen readers, of links to the page's anchored Sections, each labelled with its title's words.

// Pre:  $sections maps each Section's anchor to its title (null for none)
// Post: returns a Table of contents block on the Card preset, in the first of a page's Sections
function fl_rc_toc_block(array $sections): FakeElement
{
    $items = [];
    foreach ($sections as $anchor => $title) {
        $titles = $title === null ? null : fl_rd_block(['fl_title_field' => fl_rd_block(['fl_inline_text' => new Markup($title, 'UTF-8')])]);
        $items[] = new FakeElement(null, 'fl_section_module', ['fl_anchor' => (string) $anchor, 'fl_section_titles' => $titles]);
    }
    $page = new FakeElement(1, 'fl_engine_module', ['fl_sections_engine' => new FakeQuery($items)]);

    return new FakeElement(94, 'fl_toc_module', [
        'fl_toc_dropdown' => RenderHarness::make()->presets->byHandle('toc', 'card')->uid,
        'owner' => new FakeElement(100, 'fl_section_module', ['owner' => $page]),
    ]);
}

// Pre:  none
// Post: returns a harness that resolves the page's sections
function fl_rc_toc_harness(): RenderHarness
{
    return RenderHarness::make(['listResolvers' => ['sections' => new SectionsResolver()]]);
}

it('renders one navigation named for screen readers, an ordered list of links to each anchored Section, labelled by its title', function () {
    $x = fl_rd_dom((string) fl_rc_toc_harness()->engine->renderBlock(fl_rc_toc_block(['overview' => '<p>Plans &amp; <span class="fl-mark-accent">pricing</span></p>', 'faq' => null])));
    $links = [];
    foreach ($x->query('//nav[@data-fl-toc]/ol/li/a[@data-fl-toc-link]') as $link) {
        $links[] = [$link->getAttribute('href'), $link->textContent];
    }

    expect($x->query('//nav')->length)->toBe(1)
        ->and($x->query('//nav')->item(0)?->getAttribute('aria-label'))->toBe('On this page')
        ->and($links)->toBe([['#overview', 'Plans & pricing'], ['#faq', 'faq']])
        ->and($x->query('//nav//span')->length)->toBe(0);
});

it('renders nothing on a page with no anchored Section, and the preview\'s four placeholders', function () {
    $h = fl_rc_toc_harness();
    $empty = (string) $h->engine->renderBlock(new FakeElement(94, 'fl_toc_module', ['fl_toc_dropdown' => $h->presets->byHandle('toc', 'card')->uid]));
    $preview = fl_rd_dom((string) $h->engine->renderPreset('toc', null, ['mode' => 'preview']));

    expect(trim(strip_tags($empty)))->toBe('')
        ->and(str_contains($empty, '<nav'))->toBeFalse()
        ->and($preview->query('//a[@data-fl-toc-link]')->length)->toBe(4)
        ->and($preview->query('//a[@data-fl-toc-link]')->item(2)?->getAttribute('href'))->toBe('#pricing');
});
