<?php

use celo4ever\fieldslibrary\controllers\PreviewController;
use celo4ever\fieldslibrary\render\views\PreviewBlock;
use celo4ever\fieldslibrary\templates\Template;
use celo4ever\fieldslibrary\templates\TemplatePage;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/../Render/support.php';

// A template drawn as a page draws it (docs/specs/PAGE-TEMPLATES.md §4.2): each Section an in-memory block the renderer
// reads in site mode, so its spacing and background are the real ones and its heading, with no text, is left out; its
// blocks drawn in preview, from their presets' placeholders.

// Pre:  $h holds the shipped presets
// Post: returns a template of two Sections on Section › Space above: a Hero, then Features and a CTA
function fl_tpp_template(RenderHarness $h): Template
{
    $uid = static fn (string $component, string $handle): string => $h->presets->byHandle($component, $handle)->uid;
    $section = $uid('section', 'vertical-default');

    return new Template('77777777-7777-4777-8777-777777777777', 'home', 'Home', 1, [
        ['id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1', 'preset' => $section, 'modules' => [
            ['id' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb1', 'component' => 'hero', 'preset' => $uid('hero', 'split')],
        ]],
        ['id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa2', 'preset' => $section, 'modules' => [
            ['id' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb2', 'component' => 'feature', 'preset' => $h->presets->defaultFor('feature')->uid],
            ['id' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb3', 'component' => 'cta', 'preset' => $h->presets->defaultFor('cta')->uid],
        ]],
    ]);
}

it('builds one Section block per Section, typed and bound as the Section\'s manifest says, holding its blocks to preview', function () {
    $h = RenderHarness::make();
    $template = fl_tpp_template($h);
    $blocks = TemplatePage::blocks($template, $h->engine->library()->get('section'));

    expect($blocks)->toHaveCount(2)
        ->and($blocks[0]->id)->toBe($template->sections[0]['id'])
        ->and($blocks[0]->type->handle)->toBe('fl_section_module')
        ->and($blocks[0]->fl_section_dropdown)->toBe($template->sections[0]['preset'])
        ->and($blocks[1]->fl_modules_engine)->toEqual([
            new PreviewBlock('feature', $template->sections[1]['modules'][0]['preset'], $template->sections[1]['modules'][0]['id']),
            new PreviewBlock('cta', $template->sections[1]['modules'][1]['preset'], $template->sections[1]['modules'][1]['id']),
        ]);
});

it('draws each Section without a heading and its blocks from their placeholders, in order, with the preview\'s hooks', function () {
    $h = RenderHarness::make();
    $html = (string) $h->engine->renderBlocks(TemplatePage::blocks(fl_tpp_template($h), $h->engine->library()->get('section')));
    $dom = fl_rd_dom($html);
    $blocks = array_map(static fn (DOMElement $el): string => $el->getAttribute('data-fl-component'), iterator_to_array($dom->query('//*[@data-fl-component]')));

    expect($blocks)->toBe(['hero', 'feature', 'cta'])
        ->and($dom->query('//section')->length)->toBe(2)
        ->and($html)->not->toContain('Section Title')
        ->and($html)->not->toContain('Modules render here');
});

it('draws nothing for a template with no Section', function () {
    $h = RenderHarness::make();

    expect((string) $h->engine->renderBlocks(TemplatePage::blocks(new Template('u', 'empty', 'Empty', 1, []), $h->engine->library()->get('section'))))->toBe('');
});

it('puts the template\'s page between the site\'s header and footer, and leaves out a global the site shows none of', function () {
    $h = RenderHarness::make();
    $template = fl_tpp_template($h);
    $order = static function (string $html): array {
        $dom = fl_rd_dom($html);

        return array_values(array_unique(array_map(static fn (DOMElement $el): string => $el->getAttribute('data-fl-component'), iterator_to_array($dom->query('//*[@data-fl-component]')))));
    };
    $whole = (string) PreviewController::templateBody($h->engine, $template, ['nav' => 'nav', 'footer' => 'footer']);
    $bare = (string) PreviewController::templateBody($h->engine, $template, ['nav' => null, 'footer' => null]);

    expect(str_starts_with(ltrim($whole), '<nav'))->toBeTrue()
        ->and(strrpos($whole, '<footer'))->toBeGreaterThan(strrpos($whole, 'data-fl-component="cta"'))
        ->and($order($bare))->toBe(['hero', 'feature', 'cta']);
});
