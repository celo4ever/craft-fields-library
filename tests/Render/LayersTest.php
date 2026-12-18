<?php

use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

// A layer (a variant the manifest declares 'layer', the Section's popup, docs/specs/POPUPS.md): RenderEngine::isLayer()
// picks a block's preset as renderBlock() does, and renderLayers() renders only the blocks that draw one, the site-wide
// popups.

const FL_LY_POPUP = '4faed18a-ec2f-4ed1-b75a-da592f1859cf';
const FL_LY_NONE = 'd7051dff-9322-42c1-bd3e-67191b4c36d1';
const FL_LY_CURSOR = '5a62800f-3c72-47c1-82df-469546633d7a';

// Pre:  $preset is a Section preset uid, or null for none
// Post: returns a Section block on $preset, holding one hero block
function fl_ly_section(?string $preset, int $id = 7100): FakeElement
{
    return new FakeElement($id, 'fl_section_module', [
        'fl_section_dropdown' => $preset,
        'fl_anchor' => 'part-' . $id,
        'fl_modules_engine' => new FakeQuery([fl_rd_hero_block()]),
        'fl_assets_content' => fl_rd_block(['fl_background_content' => fl_rd_block(['fl_image_video' => new FakeQuery([])])]),
    ]);
}

it('tells a block on a popup preset from one on a Section preset, one with no preset reading the default, a given preset winning', function () {
    $engine = RenderHarness::make()->engine;

    expect($engine->isLayer(fl_ly_section(FL_LY_POPUP)))->toBeTrue()
        ->and($engine->isLayer(fl_ly_section(FL_LY_NONE)))->toBeFalse()
        ->and($engine->isLayer(fl_ly_section(null)))->toBeFalse()
        ->and($engine->isLayer(fl_ly_section(FL_LY_NONE), ['preset' => FL_LY_POPUP]))->toBeTrue()
        ->and($engine->isLayer(fl_rd_hero_block()))->toBeFalse();
});

it('renders only the layers of a list, leaving any other block out with a devMode note', function () {
    $html = (string) RenderHarness::make(['devMode' => true])->engine->renderLayers(new FakeQuery([fl_ly_section(FL_LY_POPUP, 7101), fl_ly_section(FL_LY_NONE, 7102)]));
    $x = fl_rd_dom($html);

    expect($x->query('//dialog[@id="part-7101"]')->length)->toBe(1)
        ->and($x->query('//section')->length)->toBe(0)
        ->and($html)->toContain('<!-- fl: block 7102 is no popup: a site-wide popup is a Section on a Popup preset -->');
});

it('renders the site-wide popups, the layers of «Library · Popups», through fl.sitePopups(), and nothing without that set', function () {
    $globals = ['fl_popups' => new FakeElement(900, null, ['fl_sections_engine' => new FakeQuery([fl_ly_section(FL_LY_POPUP, 7103), fl_ly_section(FL_LY_NONE, 7104)])])];
    $html = (string) RenderHarness::make(['globals' => $globals])->engine->helper()->sitePopups();

    expect(fl_rd_dom($html)->query('//dialog[@id="part-7103"]')->length)->toBe(1)
        ->and(fl_rd_dom($html)->query('//section')->length)->toBe(0)
        ->and((string) RenderHarness::make()->engine->renderSitePopups())->toBe('');
});

it('draws the page\'s cursor label, a layer too: closed, hidden from assistive technology, carrying its labels\' texts', function () {
    $engine = RenderHarness::make()->engine;
    $x = fl_rd_dom((string) $engine->renderLayers(new FakeQuery([fl_ly_section(FL_LY_CURSOR, 7105)])));
    $layer = $x->query('//div[@data-fl-cursor-layer]')->item(0);
    $label = $x->query('//div[@data-fl-cursor-layer]/span[@data-fl-cursor-label]')->item(0);

    expect($engine->isLayer(fl_ly_section(FL_LY_CURSOR)))->toBeTrue()
        ->and($layer)->toBeInstanceOf(DOMElement::class)
        ->and($layer->getAttribute('aria-hidden'))->toBe('true')
        ->and($layer->hasAttribute('data-fl-open') || $layer->hasAttribute('data-fl-pinned'))->toBeFalse()
        ->and($label)->toBeInstanceOf(DOMElement::class)
        ->and($label->getAttribute('data-fl-cursor-text-drag'))->toBe('Drag')
        ->and($label->getAttribute('data-fl-cursor-text-view'))->toBe('View')
        ->and($label->textContent)->toBe('Drag')
        ->and($label->getAttribute('class'))->toContain('not-data-fl-open:opacity-0')
        ->and($x->query('//dialog|//section')->length)->toBe(0);
});
