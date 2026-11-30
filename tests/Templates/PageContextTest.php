<?php

use celo4ever\fieldslibrary\controllers\ApiController;
use celo4ever\fieldslibrary\controllers\EditorController;
use celo4ever\fieldslibrary\controllers\PreviewController;
use celo4ever\fieldslibrary\templates\PageContext;
use celo4ever\fieldslibrary\templates\Template;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/../Render/support.php';

// A page the preset editor opens in context (docs/specs/PAGE-TEMPLATES.md §4.4, §4.5): a template or a real page, its
// stage (the slot edited, which must hold the preset), its mirrors (the other blocks on that preset), refused otherwise.

const FL_PCX_TEMPLATE = '77777777-7777-4777-8777-777777777777';
const FL_PCX_HERO_SLOT = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb1';

// Pre:  $h holds the shipped presets
// Post: returns a page entry (id 1, «Home») of two Sections: a Hero (11) on Split, then a CTA (21) and a second Hero
//       (22) on Split
function fl_pcx_page(RenderHarness $h): FakeElement
{
    $split = $h->presets->byHandle('hero', 'split')->uid;
    $section = $h->presets->byHandle('section', 'vertical-default')->uid;
    $module = static fn (int $id, string $type, string $field, string $uid): FakeElement => fl_rd_block([$field => $uid], $id, $type);

    return fl_rd_block(['title' => 'Home', 'fl_sections_engine' => [
        fl_rd_block(['fl_section_dropdown' => $section, 'fl_modules_engine' => [$module(11, 'fl_hero_module', 'fl_hero_dropdown', $split)]], 10, 'fl_section_module'),
        fl_rd_block(['fl_section_dropdown' => $section, 'fl_modules_engine' => [
            $module(21, 'fl_cta_module', 'fl_cta_dropdown', $h->presets->defaultFor('cta')->uid),
            $module(22, 'fl_hero_module', 'fl_hero_dropdown', $split),
        ]], 20, 'fl_section_module'),
    ]], 1, 'fl_engine_module');
}

// Pre:  $h holds the shipped presets
// Post: returns the page contexts over a template «Home» (a Hero on Split in its first Section) and fl_pcx_page() as
//       entry 1, the only entry the person may view
function fl_pcx_context(RenderHarness $h): PageContext
{
    $split = $h->presets->byHandle('hero', 'split')->uid;
    $template = new Template(FL_PCX_TEMPLATE, 'home', 'Home template', 1, [
        ['id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1', 'preset' => $h->presets->byHandle('section', 'vertical-default')->uid, 'modules' => [
            ['id' => FL_PCX_HERO_SLOT, 'component' => 'hero', 'preset' => $split],
        ]],
    ]);
    $page = fl_pcx_page($h);

    return new PageContext(
        $h->engine,
        static fn (string $uid): ?Template => $uid === FL_PCX_TEMPLATE ? $template : null,
        static fn (int $id): ?object => $id === 1 ? $page : null,
    );
}

it('reads a context: a template\'s uid or an entry\'s id', function () {
    expect(PageContext::parse('template:' . FL_PCX_TEMPLATE))->toBe(['kind' => 'template', 'id' => FL_PCX_TEMPLATE])
        ->and(PageContext::parse('entry:42'))->toBe(['kind' => 'entry', 'id' => '42'])
        ->and(PageContext::parse('entry:abc'))->toBeNull()
        ->and(PageContext::parse('page:1'))->toBeNull()
        ->and(PageContext::parse(null))->toBeNull();
});

it('resolves a template\'s slot holding the preset: its page, its stage and its label', function () {
    $h = RenderHarness::make();
    $resolved = fl_pcx_context($h)->resolve('template:' . FL_PCX_TEMPLATE, FL_PCX_HERO_SLOT, 'hero', $h->presets->byHandle('hero', 'split')->uid);

    expect($resolved['kind'])->toBe('template')
        ->and($resolved['label'])->toBe('Home template')
        ->and($resolved['stage']->slot)->toBe(FL_PCX_HERO_SLOT)
        ->and($resolved['blocks'])->toHaveCount(1)
        ->and($resolved['mirrors'])->toBe([]);
});

it('resolves a real page\'s block holding the preset, with the page\'s other block on it as its mirror', function () {
    $h = RenderHarness::make();
    $resolved = fl_pcx_context($h)->resolve('entry:1', '11', 'hero', $h->presets->byHandle('hero', 'split')->uid);

    expect($resolved['kind'])->toBe('entry')
        ->and($resolved['label'])->toBe('Home')
        ->and($resolved['stage']->id)->toBe(11)
        ->and(array_column($resolved['mirrors'], 'slot'))->toBe(['22'])
        ->and($resolved['blocks'])->toHaveCount(2);
});

it('resolves a Section slot of a real page', function () {
    $h = RenderHarness::make();
    $resolved = fl_pcx_context($h)->resolve('entry:1', '20', 'section', $h->presets->byHandle('section', 'vertical-default')->uid);

    expect($resolved['stage']->id)->toBe(20)
        ->and(array_column($resolved['mirrors'], 'slot'))->toBe(['10']);
});

it('refuses a slot that holds another preset, a slot not on the page, a page the person may not view, and a bad context', function () {
    $h = RenderHarness::make();
    $context = fl_pcx_context($h);
    $split = $h->presets->byHandle('hero', 'split')->uid;

    expect($context->resolve('entry:1', '21', 'hero', $split))->toBeNull()
        ->and($context->resolve('entry:1', '99', 'hero', $split))->toBeNull()
        ->and($context->resolve('entry:2', '11', 'hero', $split))->toBeNull()
        ->and($context->resolve('template:' . FL_PCX_TEMPLATE, 'nope', 'hero', $split))->toBeNull()
        ->and($context->resolve('template:66666666-6666-4666-8666-666666666666', FL_PCX_HERO_SLOT, 'hero', $split))->toBeNull()
        ->and($context->resolve('nonsense', FL_PCX_HERO_SLOT, 'hero', $split))->toBeNull();
});

it('lists a preset\'s pages: each template naming it, then each page rendering it, once at its first slot, without drafts, globals or hidden places', function () {
    $h = RenderHarness::make();
    $split = $h->presets->byHandle('hero', 'split');
    $template = new Template(FL_PCX_TEMPLATE, 'home', 'Home template', 1, [
        ['id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1', 'preset' => $h->presets->byHandle('section', 'vertical-default')->uid, 'modules' => [
            ['id' => FL_PCX_HERO_SLOT, 'component' => 'hero', 'preset' => $split->uid],
        ]],
    ]);
    $item = static fn (array $over): array => $over + ['elementId' => 11, 'siteId' => 1, 'title' => 'Home', 'type' => 'entry', 'field' => 'fl_hero_dropdown', 'fieldName' => 'Preset', 'rootId' => 1];
    $usage = ['content' => [
        $item([]),
        $item(['elementId' => 22]),
        $item(['type' => 'draft', 'rootId' => 5]),
        $item(['type' => 'global', 'rootId' => 7]),
        $item(['elementId' => null, 'rootId' => null, 'hidden' => true]),
    ], 'presets' => [], 'templates' => []];

    expect(PageContext::contexts($split, $usage, [$template]))->toBe([
        ['kind' => 'template', 'id' => FL_PCX_TEMPLATE, 'slot' => FL_PCX_HERO_SLOT, 'label' => 'Home template'],
        ['kind' => 'entry', 'id' => '1', 'slot' => '11', 'label' => 'Home'],
    ])
        ->and(PageContext::contexts($h->presets->byHandle('section', 'vertical-default'), ['content' => []], [$template]))->toBe([
            ['kind' => 'template', 'id' => FL_PCX_TEMPLATE, 'slot' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1', 'label' => 'Home template'],
        ]);
});

it('puts a context that resolved in the editor\'s boot, says why one that did not was dropped, and answers a draft render with its mirrors', function () {
    $resolved = ['kind' => 'entry', 'id' => '1', 'label' => 'Home'];

    expect(EditorController::context('entry:1', '11', $resolved))->toBe([['value' => 'entry:1', 'kind' => 'entry', 'id' => '1', 'slot' => '11', 'label' => 'Home'], null])
        ->and(EditorController::context(null, '', null))->toBe([null, null])
        ->and(EditorController::context('entry:1', '99', null)[0])->toBeNull()
        ->and(EditorController::context('entry:1', '99', null)[1])->toContain('shows the preset alone')
        ->and(PreviewController::contextResult('<b>x</b>', [['slot' => '22', 'html' => '<i>y</i>']]))->toBe(['status' => 200, 'body' => ['ok' => true, 'data' => ['html' => '<b>x</b>', 'notes' => [], 'mirrors' => [['slot' => '22', 'html' => '<i>y</i>']]]]])
        ->and(array_keys(ApiController::cpUrlRules()))->toContain('GET fields-library/api/presets/<uid:{uid}>/contexts');
});

