<?php

use celo4ever\fieldslibrary\render\EditStage;
use celo4ever\fieldslibrary\templates\Template;
use celo4ever\fieldslibrary\templates\TemplatePage;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/../Render/support.php';

// The preset editor in context (docs/specs/PAGE-TEMPLATES.md §4.4): a page drawn around one live block, the stage, which
// alone carries the editor's hooks and the draft settings; the other blocks on its preset (mirrors) take the draft
// settings without hooks, and every other block is drawn without hooks, named for a click.

const FL_EST_HERO_SLOT = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb1';
const FL_EST_SECOND_HERO = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb4';
const FL_EST_SECTION_SLOT = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa2';

// Pre:  $h holds the shipped presets
// Post: returns a template: a Section holding a Hero on Split, then a Section holding Features, a CTA and a second Hero
//       on Split
function fl_est_template(RenderHarness $h): Template
{
    $uid = static fn (string $component, string $handle): string => $h->presets->byHandle($component, $handle)->uid;
    $section = $uid('section', 'vertical-default');

    return new Template('77777777-7777-4777-8777-777777777777', 'home', 'Home', 1, [
        ['id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1', 'preset' => $section, 'modules' => [
            ['id' => FL_EST_HERO_SLOT, 'component' => 'hero', 'preset' => $uid('hero', 'split')],
        ]],
        ['id' => FL_EST_SECTION_SLOT, 'preset' => $section, 'modules' => [
            ['id' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb2', 'component' => 'feature', 'preset' => $h->presets->defaultFor('feature')->uid],
            ['id' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb3', 'component' => 'cta', 'preset' => $h->presets->defaultFor('cta')->uid],
            ['id' => FL_EST_SECOND_HERO, 'component' => 'hero', 'preset' => $uid('hero', 'split')],
        ]],
    ]);
}

// Pre:  $html is a page drawn with a stage
// Post: returns its XPath
function fl_est_dom(string $html): DOMXPath
{
    return fl_rd_dom($html);
}

it('draws the stage with the editor\'s hooks, its mirror and every other block without, each named', function () {
    $h = RenderHarness::make();
    $template = fl_est_template($h);
    $h->engine->useStage(new EditStage(FL_EST_HERO_SLOT, 'hero', $h->presets->byHandle('hero', 'split')->uid));
    $dom = fl_est_dom((string) $h->engine->renderBlocks(TemplatePage::blocks($template, $h->engine->library()->get('section'))));

    expect($dom->query('//*[@data-fl-stage]'))->toHaveCount(1)
        ->and($dom->query('//*[@data-fl-stage]')->item(0)->getAttribute('data-fl-slot'))->toBe(FL_EST_HERO_SLOT)
        ->and($dom->query('//*[@data-fl-stage]//*[@data-fl-node]')->length)->toBeGreaterThan(0)
        ->and($dom->query('//*[@data-fl-mirror="' . FL_EST_SECOND_HERO . '"]'))->toHaveCount(1)
        ->and($dom->query('//*[@data-fl-mirror]//*[@data-fl-node]'))->toHaveCount(0)
        ->and(array_map(static fn (DOMElement $el): string => $el->getAttribute('data-fl-block-component'), iterator_to_array($dom->query('//*[@data-fl-block]'))))->toBe(['section', 'section', 'feature', 'cta'])
        ->and($dom->query('//*[@data-fl-block-component="feature"]')->item(0)->getAttribute('data-fl-block-label'))->toBe('Features · ' . $h->presets->defaultFor('feature')->name)
        ->and($dom->query('//*[@data-fl-block]//*[@data-fl-node][not(ancestor::*[@data-fl-stage])]'))->toHaveCount(0);
});

it('gives the stage and its mirror the draft settings, and the other blocks their stored ones', function () {
    $h = RenderHarness::make();
    $split = $h->presets->byHandle('hero', 'split');
    $settings = $split->settings;
    $settings['nodes']['heading.title']['extra'] = 'decoration-wavy';
    $h->engine->useStage(new EditStage(FL_EST_HERO_SLOT, 'hero', $split->uid, $settings));
    $dom = fl_est_dom((string) $h->engine->renderBlocks(TemplatePage::blocks(fl_est_template($h), $h->engine->library()->get('section'))));
    $marked = static fn (string $where): int => $dom->query("{$where}//*[contains(concat(' ', @class, ' '), ' decoration-wavy ')]")->length;

    expect($marked('//*[@data-fl-stage]'))->toBe(1)
        ->and($marked('//*[@data-fl-mirror]'))->toBe(1)
        ->and($dom->query("//*[contains(concat(' ', @class, ' '), ' decoration-wavy ')]"))->toHaveCount(2);
});

it('stages a whole Section: its own hooks, its blocks inside named without hooks, and the other Section as its mirror', function () {
    $h = RenderHarness::make();
    $section = $h->presets->byHandle('section', 'vertical-default')->uid;
    $h->engine->useStage(new EditStage(FL_EST_SECTION_SLOT, 'section', $section));
    $dom = fl_est_dom((string) $h->engine->renderBlocks(TemplatePage::blocks(fl_est_template($h), $h->engine->library()->get('section'))));

    expect($dom->query('//*[@data-fl-stage]/*[@data-fl-component="section"]'))->toHaveCount(1)
        ->and($dom->query('//*[@data-fl-stage]//*[@data-fl-block]'))->toHaveCount(3)
        ->and($dom->query('//*[@data-fl-stage]//*[@data-fl-block]//*[@data-fl-node]'))->toHaveCount(0)
        ->and($dom->query('//*[@data-fl-mirror]'))->toHaveCount(1);
});

it('draws a page with no stage as before: no wrapper', function () {
    $h = RenderHarness::make();
    $html = (string) $h->engine->renderBlocks(TemplatePage::blocks(fl_est_template($h), $h->engine->library()->get('section')));

    expect($html)->not->toContain('data-fl-stage')
        ->and($html)->not->toContain('data-fl-block')
        ->and($html)->not->toContain('data-fl-mirror');
});

it('prints the editor\'s hooks where a render asks for them, whatever its mode', function () {
    $h = RenderHarness::make();
    $split = $h->presets->byHandle('hero', 'split')->uid;

    expect((string) $h->engine->renderPreset('hero', $split, ['mode' => 'site', 'source' => fl_rd_hero_block(), 'hooks' => true]))->toContain('data-fl-node=')
        ->and((string) $h->engine->renderPreset('hero', $split, ['mode' => 'site', 'source' => fl_rd_hero_block()]))->not->toContain('data-fl-node=')
        ->and((string) $h->engine->renderPreset('hero', $split, ['mode' => 'preview', 'hooks' => false]))->not->toContain('data-fl-node=');
});

it('draws one block as the stage\'s rules draw it, without the wrapper, for a draft render', function () {
    $h = RenderHarness::make();
    $split = $h->presets->byHandle('hero', 'split')->uid;
    $h->engine->useStage(new EditStage(FL_EST_HERO_SLOT, 'hero', $split));
    $blocks = TemplatePage::blocks(fl_est_template($h), $h->engine->library()->get('section'));
    $stage = $blocks[0]->fl_modules_engine[0];
    $mirror = $blocks[1]->fl_modules_engine[2];

    expect($h->engine->renderStageBlock($stage))->toContain('data-fl-node=')->not->toContain('data-fl-stage')
        ->and($h->engine->renderStageBlock($mirror))->not->toContain('data-fl-node=')->not->toContain('data-fl-mirror');
});
