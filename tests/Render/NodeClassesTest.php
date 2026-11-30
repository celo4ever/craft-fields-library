<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once __DIR__ . '/support.php';

// NodeClasses (P3-CONTRACTS §2.2): refs and default styles through the P1 compiler, bg variables, and the
// visibility of each node (P8).

const FL_RD_LINK_PRIMARY = 'a0b79920-3572-49c4-9078-0a1c0d279bd9';
const FL_RD_BUTTON_PRIMARY = '427378fc-e682-4fdc-9d80-7f551f488c8e';

// Pre:  $component/$handle name a shipped preset
// Post: returns the NodeClasses the engine builds for it in $mode
function fl_rd_classes(RenderHarness $h, string $component, string $handle, string $mode = 'site'): \celo4ever\fieldslibrary\render\NodeClasses
{
    $preset = $h->presets->byHandle($component, $handle);

    return $h->engine->context($component, $preset, ['mode' => $mode])['vars']['c'];
}

// Pre:  $uid names a shipped style preset
// Post: returns the compiled class string of its single node
function fl_rd_style_tokens(string $uid): array
{
    $preset = ShippedPresetSource::shipped()->byUid($uid);
    $node = array_values($preset->settings['nodes'])[0] ?? [];

    return Compiler::splitTokens((new Compiler(RenderHarness::registry()))->compileNode($node));
}

describe('NodeClasses', function () {
    it('compiles a node ref through the referenced style preset and keeps local placement groups', function () {
        $c = fl_rd_classes(RenderHarness::make(), 'hero', 'split');
        $tokens = Compiler::splitTokens($c->get('button'));

        expect(array_slice($tokens, 0, count(fl_rd_style_tokens(FL_RD_LINK_PRIMARY))))->toBe(fl_rd_style_tokens(FL_RD_LINK_PRIMARY))
            ->and($tokens)->toContain('w-fit', 'justify-start');
    });

    it('falls back to the default button style for a defaultStyle node without a ref, its style after the first too', function () {
        $c = fl_rd_classes(RenderHarness::make(), 'hero', 'full-screen');
        $tokens = Compiler::splitTokens($c->get('button'));

        // Hero › Full screen gives the buttons after the first the Secondary style (stateRefs notFirst), on the default.
        expect(array_values(array_filter($tokens, static fn (string $t): bool => !str_starts_with($t, 'not-first:'))))->toBe([...fl_rd_style_tokens(FL_RD_BUTTON_PRIMARY), 'inline-flex', 'items-center', 'w-fit', 'justify-start'])
            ->and($tokens)->toContain('not-first:bg-transparent', 'not-first:border');
    });

    it('treats a ref that no longer resolves as no ref, so the default style still applies', function () {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('hero', 'split');
        $settings = $preset->settings;
        $settings['nodes']['button']['ref'] = '11111111-2222-4333-8444-555555555555';
        $c = $h->engine->context('hero', null, ['mode' => 'preview', 'settings' => $settings])['vars']['c'];

        expect(Compiler::splitTokens($c->get('button')))->toBe([...fl_rd_style_tokens(FL_RD_BUTTON_PRIMARY), 'inline-flex', 'items-center', 'w-fit', 'justify-start']);
    });

    it('compiles without the ref when the node has no default style and the ref is missing', function () {
        $h = RenderHarness::make();
        $settings = $h->presets->byHandle('feature', 'numbered-list')->settings;
        $own = (new Compiler(RenderHarness::registry()))->compileNode($settings['nodes']['link']);
        $settings['nodes']['link']['ref'] = '11111111-2222-4333-8444-555555555555';
        $c = $h->engine->context('feature', null, ['mode' => 'preview', 'variant' => 'list', 'settings' => $settings])['vars']['c'];

        expect($c->get('link'))->toBe($own);

        $settings['nodes']['link']['ref'] = FL_RD_LINK_PRIMARY;
        $c = $h->engine->context('feature', null, ['mode' => 'preview', 'variant' => 'list', 'settings' => $settings])['vars']['c'];

        expect(array_slice(Compiler::splitTokens($c->get('link')), 0, count(fl_rd_style_tokens(FL_RD_LINK_PRIMARY))))->toBe(fl_rd_style_tokens(FL_RD_LINK_PRIMARY));
    });

    it('ignores a ref to a preset of a component the node does not allow', function () {
        $h = RenderHarness::make();
        $settings = $h->presets->byHandle('hero', 'split')->settings;
        $settings['nodes']['button']['ref'] = '0d764f8d-9c3c-415a-a96c-44a56b32d1ea'; // a testimonials-card preset
        $c = $h->engine->context('hero', null, ['mode' => 'preview', 'settings' => $settings])['vars']['c'];

        expect(Compiler::splitTokens($c->get('button')))->toBe([...fl_rd_style_tokens(FL_RD_BUTTON_PRIMARY), 'inline-flex', 'items-center', 'w-fit', 'justify-start']);
    });

    it('emits the bg system classes and sets --fl-bg variables from resolved assets', function () {
        $assets = new ArrayAssetSource([FL_RD_SECTION_HOVER_ASSET => new AssetView("/uploads/o'hare.jpg")]);
        $h = RenderHarness::make(['assets' => $assets]);
        $c = $h->engine->context('section', null, ['mode' => 'site', 'settings' => fl_rd_section_hover($h)])['vars']['c'];

        expect(Compiler::splitTokens($c->get('content')))->toContain('hover:bg-[image:var(--fl-bg-hover)]')
            ->and($c->bgStyle('content'))->toBe("--fl-bg-hover:url('/uploads/o\\'hare.jpg')")
            ->and($c->bgStyle('section'))->toBe('')
            ->and($assets->calls)->toBe([[FL_RD_SECTION_HOVER_ASSET]]);
    });

    it('sets the variable to none when a bg asset no longer resolves', function () {
        $h = RenderHarness::make();
        $c = $h->engine->context('section', null, ['mode' => 'site', 'settings' => fl_rd_section_hover($h)])['vars']['c'];

        expect($c->bgStyle('content'))->toBe('--fl-bg-hover:none');
    });

    it('reports a node as shown when it and every node around it show on some breakpoint', function () {
        $h = RenderHarness::make();
        $settings = fl_rd_hidden($h->presets->byHandle('hero', 'split')->settings, 'imageCol');
        $settings['nodes']['buttonsRow']['style']['visibility'] = ['base' => 'hidden', 'md' => 'visible'];
        $c = $h->engine->context('hero', null, ['mode' => 'site', 'settings' => $settings])['vars']['c'];

        expect($c->visible('image'))->toBeTrue()
            ->and($c->shown('image'))->toBeFalse()
            ->and($c->shown('imageCol'))->toBeFalse()
            ->and($c->shown('buttonsRow'))->toBeTrue()
            ->and($c->shown('heading.title'))->toBeTrue()
            ->and($c->shown('nope'))->toBeFalse();
    });

    it('counts a hidden node as shown where its classes may show it: a free class of its own, or a style that does not compile', function () {
        $h = RenderHarness::make();
        $settings = fl_rd_hidden($h->presets->byHandle('hero', 'split')->settings, 'imageCol', 'buttonsRow');
        $settings['nodes']['imageCol']['extra'] = 'md:flex!';
        $settings['nodes']['buttonsRow']['style']['textColor'] = 'no-such-token';
        $c = $h->engine->context('hero', null, ['mode' => 'site', 'settings' => $settings])['vars']['c'];

        expect($c->shown('image'))->toBeTrue()
            ->and($c->shown('buttonsRow'))->toBeTrue()
            ->and($c->get('buttonsRow'))->not->toContain('hidden!');
    });

    it('reports a node hidden on every breakpoint as not visible, one hidden on some as visible with its range classes, tags and unknown nodes', function () {
        $h = RenderHarness::make();
        $settings = fl_rd_hidden($h->presets->byHandle('hero', 'split')->settings, 'buttonsRow');
        $settings['nodes']['imageCol']['style']['visibility'] = ['base' => 'hidden', 'md' => 'visible'];
        $settings['nodes']['heading.description']['style']['visibility'] = ['md' => 'hidden'];
        $c = $h->engine->context('hero', null, ['mode' => 'preview', 'settings' => $settings])['vars']['c'];

        expect($c->visible('buttonsRow'))->toBeFalse()
            ->and($c->get('buttonsRow'))->toContain('hidden!')
            ->and($c->visible('imageCol'))->toBeTrue()
            ->and(explode(' ', $c->get('imageCol')))->toContain('max-md:hidden!')
            ->and($c->visible('heading.description'))->toBeTrue()
            ->and(explode(' ', $c->get('heading.description')))->toContain('md:hidden!')
            ->and($c->visible('heading.title'))->toBeTrue()
            ->and($c->visible('nope'))->toBeFalse()
            ->and($c->get('nope'))->toBe('')
            ->and($c->tag('heading.title'))->toBe('h1')
            ->and($c->preview())->toBeTrue();
    });

    it('keeps rendering when a stored style no longer compiles and records the node', function () {
        $h = RenderHarness::make(['devMode' => true]);
        $settings = $h->presets->byHandle('hero', 'split')->settings;
        $settings['nodes']['content']['style']['gap'] = 'not-a-value';
        $context = $h->engine->context('hero', null, ['mode' => 'preview', 'settings' => $settings]);
        $c = $context['vars']['c'];

        expect($c->get('content'))->toBe('')
            ->and(array_keys($c->errors()))->toBe(['content'])
            ->and($c->get('section'))->not->toBe('')
            ->and($context['notes'][0])->toStartWith('hero settings do not validate');
    });

    it('memoizes presets, defaults and classes for the request', function () {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('hero', 'full-screen');
        $first = $h->engine->context('hero', $preset->uid, ['mode' => 'site'])['vars']['c'];
        $first->get('button');
        $lookups = [$h->presets->uidLookups, $h->presets->defaultLookups];
        $second = $h->engine->context('hero', $preset->uid, ['mode' => 'site'])['vars']['c'];
        $second->get('button');

        expect($second)->toBe($first)
            ->and([$h->presets->uidLookups, $h->presets->defaultLookups])->toBe($lookups);
    });
});
