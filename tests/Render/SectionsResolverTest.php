<?php

use celo4ever\fieldslibrary\render\resolvers\SectionsResolver;
use celo4ever\fieldslibrary\render\SiteReader;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\twig\FlHelper;

// The 'sections' resolver (render\resolvers\SectionsResolver, docs/specs/TOC.md): a Table of contents block lists the
// Sections of the page it sits on that have an Anchor, in their order; and fl.plain(), which gives each title's words.

// Pre:  $anchors lists each Section's anchor (null or '' for none)
// Post: returns a page holding one Section per anchor, a Table of contents block in its first Section, and that block
function fl_sr_page(array $anchors): FakeElement
{
    $sections = array_map(static fn (?string $anchor, int $i): FakeElement => new FakeElement(100 + $i, 'fl_section_module', ['fl_anchor' => $anchor]), $anchors, array_keys($anchors));
    $page = new FakeElement(1, 'fl_engine_module', ['fl_sections_engine' => new FakeQuery($sections)]);
    $holder = new FakeElement(100, 'fl_section_module', ['fl_anchor' => $anchors[0] ?? null, 'owner' => $page]);

    return new FakeElement(200, 'fl_toc_module', ['owner' => $holder]);
}

it('lists the Sections of the block\'s page that have an anchor, in their order', function () {
    $found = (new SectionsResolver())->resolve(new SiteReader(), fl_sr_page(['overview', null, 'pricing', '', '  ', 'faq']), [], []);

    expect(array_map(static fn (object $section): string => $section->fl_anchor, $found))->toBe(['overview', 'pricing', 'faq']);
});

it('lists an anchor two Sections share once, at its first Section, which its link reaches (launch bug R5)', function () {
    $found = (new SectionsResolver())->resolve(new SiteReader(), fl_sr_page(['plans', 'faq', 'plans', ' faq ']), [], []);

    expect(array_map(static fn (object $section): int => $section->id, $found))->toBe([100, 101]);
});

it('leaves out the Sections drawn as a layer (a popup), which are out of the page\'s flow', function () {
    $isLayer = static fn (object $section): bool => $section->fl_anchor === 'newsletter';
    $found = (new SectionsResolver($isLayer))->resolve(new SiteReader(), fl_sr_page(['overview', 'newsletter', 'pricing']), [], []);

    expect(array_map(static fn (object $section): string => $section->fl_anchor, $found))->toBe(['overview', 'pricing']);
});

it('lists nothing for a block on no page, or on a page whose Sections have no anchor', function () {
    expect((new SectionsResolver())->resolve(new SiteReader(), new FakeElement(200, 'fl_toc_module', []), [], []))->toBe([])
        ->and((new SectionsResolver())->resolve(new SiteReader(), new FakeElement(200, 'fl_toc_module', ['owner' => new FakeElement(100, 'fl_section_module', [])]), [], []))->toBe([])
        ->and((new SectionsResolver())->resolve(new SiteReader(), fl_sr_page([null, '']), [], []))->toBe([]);
});

it('gives a rich text\'s words as plain text, its tags out and its entities decoded, for Twig to escape', function () {
    $fl = new FlHelper(static fn () => null);

    expect($fl->plain('<p>Plans &amp; <span class="fl-mark-accent">pricing</span></p>'))->toBe('Plans & pricing')
        ->and($fl->plain('<p>Two</p><p>lines<br>here</p>'))->toBe('Two lines here')
        ->and($fl->plain('<a href="#x">Q&amp;A</a> &lt;b&gt;'))->toBe('Q&A <b>')
        ->and($fl->plain(null))->toBe('');
});
