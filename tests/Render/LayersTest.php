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

