<?php

use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once dirname(__DIR__) . '/support.php';

// The hero-carousel template (src/components/hero-carousel/templates/default.twig): its markup (RI §2.2)
// and the carousel hook of resources/runtime/HOOKS.md §3.

describe('hero-carousel · default in preview mode', function () {
    it('renders every preset with the v1 structure, the production DOM order and the carousel hook', function (string $handle) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('hero-carousel', $handle);
        $context = $h->engine->context('hero-carousel', $preset, ['mode' => 'preview']);
        $html = (string) $h->engine->renderPreset('hero-carousel', $preset, ['mode' => 'preview']);
        $x = fl_rd_dom($html);
        $t = $preset->settings['toggles'];
        $shown = static fn (string $id): bool => fl_rd_shown($preset->settings, $id);
        $root = $x->query('/html/body/div[@id="r"]/div')->item(0);
        $children = $x->query('./div', $root);
        $tokens = array_values(array_filter(['wrapAround', 'autoPlay'], static fn (string $name): bool => $t[$name]));

        expect($context['template'])->toBe('_fl/hero-carousel/templates/default.twig')
            ->and($context['template'])->not->toBe(RenderEngine::FALLBACK_TEMPLATE)
            ->and($root->getAttribute('data-fl-node'))->toBe('section')
            ->and(explode(' ', $root->getAttribute('class')))->toContain('relative', 'overflow-hidden')
            ->and($children->length)->toBe(3)
            ->and($children->item(0)->getAttribute('class'))->toBe('absolute inset-0')
            ->and($children->item(0)->getAttribute('data-fl-node'))->toBe('slides')
            ->and($children->item(1)->getAttribute('data-fl-node'))->toBe('overlay')
            ->and(explode(' ', $children->item(1)->getAttribute('class')))->toContain('absolute', 'inset-0', 'z-[5]')
            ->and($children->item(2)->getAttribute('data-fl-node'))->toBe('content')
            ->and(explode(' ', $children->item(2)->getAttribute('class')))->toContain('relative', 'z-10');

        $carousel = $x->query('./div[@data-fl-carousel]', $children->item(0))->item(0);
        $controls = $x->query('./*[@data-fl-carousel-control]', $carousel);
        $cells = $x->query('./div[@data-fl-carousel-viewport]/div[@data-fl-carousel-track]/div', $carousel);
        expect($carousel->getAttribute('data-fl-carousel'))->toBe(implode(' ', ['fill', ...$tokens]))
            ->and($carousel->getAttribute('role'))->toBe('region')
            ->and($carousel->getAttribute('aria-label'))->toBe('Background images')
            ->and(array_map(static fn (\DOMElement $c): string => $c->getAttribute('data-fl-carousel-control'), iterator_to_array($controls)))
            ->toBe([...($t['autoPlay'] ? ['rotation'] : []), ...($shown('controls.prev') ? ['prev'] : []), ...($shown('controls.next') ? ['next'] : []), ...($shown('controls.dots') ? ['dots'] : [])])
            // The controls stack above the overlay and the content, so they can be pressed, and are the preset's elements.
            ->and(array_map(static fn (\DOMElement $c): bool => in_array('z-20', explode(' ', $c->getAttribute('class')), true), iterator_to_array($controls)))->not->toContain(false)
            ->and(array_map(static fn (\DOMElement $c): string => $c->getAttribute('data-fl-node'), iterator_to_array($controls)))
            ->toBe([...($t['autoPlay'] ? ['controls.rotation'] : []), ...($shown('controls.prev') ? ['controls.prev'] : []), ...($shown('controls.next') ? ['controls.next'] : []), ...($shown('controls.dots') ? ['controls.dots'] : [])])
            ->and($cells->length)->toBe(4)
            ->and($cells->item(0)->getAttribute('data-fl-node'))->toBe('cell')
            ->and(explode(' ', $cells->item(0)->getAttribute('class')))->toEqualCanonicalizing(['w-screen', 'h-screen', 'shrink-0'])
            ->and($cells->item(0)->getAttribute('aria-label'))->toBe('1 of 4')
            ->and($x->query('./div[@data-fl-carousel-viewport]/div[@data-fl-carousel-track]/div/img[@data-fl-node="slide"]', $carousel)->length)->toBe(4)
            ->and($x->query('//img[@data-fl-node="slide"][@width or @height]')->length)->toBe(0)
            ->and($x->query('//img[@data-fl-node="slide"]')->item(0)->getAttribute('alt'))->toBe('Slide 1')
            ->and($x->query('//*[@data-flickity]')->length)->toBe(0);

        expect($x->query('//div[@data-fl-node="titlesCol"]/h1[@data-fl-node="heading.title"]')->item(0)?->textContent)->toBe('Where great ideas take shape')
            ->and($x->query('//div[@data-fl-node="titlesCol"]/p[@data-fl-node="heading.subtitle"]')->length)->toBe(1)
            ->and($x->query('//div[@data-fl-node="titlesCol"]/div[@data-fl-node="heading.description"]')->length)->toBe($shown('heading.description') ? 1 : 0)
            ->and($x->query('//div[@data-fl-node="buttonsRow"]/a[@data-fl-node="button"]')->length)->toBe($shown('buttonsRow') ? 2 : 0)
            ->and(explode(' ', $x->query('//a[@data-fl-node="button"]')->item(0)?->getAttribute('class') ?? ''))->toContain('inline-flex', 'items-center')
            ->and($x->query('//div[@data-fl-node="titlesCol"]/span[@data-fl-node="heading.chip"]')->item(0)?->textContent)->toBe('New')
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
    })->with(['full-screen', 'cinematic']);

    it('leaves out the hidden description, buttons row, arrows and dots, and lists no carousel toggle when all are off', function () {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('hero-carousel', 'full-screen');
        $settings = fl_rd_hidden(array_replace_recursive($preset->settings, ['toggles' => ['wrapAround' => false, 'autoPlay' => false]]), 'heading.description', 'buttonsRow', 'controls.prev', 'controls.next', 'controls.dots');
        $x = fl_rd_dom((string) $h->engine->renderPreset('hero-carousel', null, ['mode' => 'preview', 'variant' => 'default', 'settings' => $settings]));

        expect($x->query('//*[@data-fl-carousel]')->item(0)->getAttribute('data-fl-carousel'))->toBe('fill')
            ->and($x->query('//*[@data-fl-carousel-control]')->length)->toBe(0)
            ->and($x->query('//*[@data-fl-node="heading.description"]')->length)->toBe(0)
            ->and($x->query('//*[@data-fl-node="buttonsRow"]')->length)->toBe(0)
            ->and($x->query('//*[@data-fl-node="button"]')->length)->toBe(0)
            ->and($x->query('//*[@data-fl-node="heading.title"]')->length)->toBe(1);
    });
});

describe('hero-carousel · its content over the slides', function () {
    it('marks its section data-fl-media, which its manifest declares, since its slides are always pictures under its content', function () {
        $x = fl_rd_dom((string) RenderHarness::make()->engine->renderPreset('hero-carousel', null, ['mode' => 'site']));

        expect(RenderHarness::library()->get('hero-carousel')->node('default', 'section')['media'] ?? null)->toBeTrue()
            // "image": its slides are a layer of pictures, a video among them or not, never the block's background video.
            ->and($x->query('/html/body/div[@id="r"]/div')->item(0)?->getAttribute('data-fl-media'))->toBe('image')
            ->and($x->query('//*[@data-fl-media]')->length)->toBe(1);
    });
});

describe('hero-carousel · default on the site', function () {
    it('renders the block slides as v1 raw images, skips empty heading parts and renders no node hooks', function () {
        $block = new FakeElement(5377, 'fl_hero_carousel_module', [
            'fl_hero_carousel_style' => '4b341852-fa2a-46f7-acf2-d9819bf9e026',
            'fl_titles' => fl_rd_block([
                'fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Slides')]),
                'fl_subtitle_field' => fl_rd_block(['fl_inline_text' => null]),
                'fl_description_field' => fl_rd_block(['fl_simple_rich_text' => new Markup('<p>One</p>', 'UTF-8')]),
                'fl_link_collection' => new FakeQuery([fl_rd_block(['fl_link' => new FakeLink('/about', 'About', null, '#team')], 1, 'fl_entry_normalLink')]),
            ]),
            'fl_image_multiple' => new FakeQuery([
                new FakeAsset('/uploads/a.png', null, 'Users group', 1600, 900),
                new FakeAsset('/uploads/b.png', 'B alt', 'B', 1600, 900),
            ]),
        ]);
        $html = (string) RenderHarness::make()->engine->renderBlock($block);
        $x = fl_rd_dom($html);
        $imgs = $x->query('//div[@data-fl-carousel-track]/div[@class="w-screen h-screen shrink-0"]/img');

        expect($x->query('//*[@data-fl-carousel]')->item(0)->getAttribute('data-fl-carousel'))->toBe('fill wrapAround autoPlay')
            ->and(array_map(static fn (\DOMElement $c): string => $c->getAttribute('data-fl-carousel-control'), iterator_to_array($x->query('//*[@data-fl-carousel-control]'))))->toBe(['rotation', 'dots'])
            ->and($imgs->length)->toBe(2)
            ->and($imgs->item(0)->getAttribute('src'))->toBe('/uploads/a.png')
            ->and($imgs->item(0)->getAttribute('alt'))->toBe('Users group')
            ->and($imgs->item(1)->getAttribute('alt'))->toBe('B alt')
            ->and($imgs->item(0)->hasAttribute('width'))->toBeFalse()
            ->and(explode(' ', $imgs->item(0)->getAttribute('class')))->toContain('w-full', 'h-full', 'object-cover')
            ->and($x->query('//h1')->item(0)->textContent)->toBe('Slides')
            ->and($x->query('//h1/following-sibling::p')->length)->toBe(0)
            ->and($x->query('//h1/following-sibling::div[1]/p')->item(0)?->textContent)->toBe('One')
            ->and($x->query('//a')->item(0)->getAttribute('href'))->toBe('/about#team')
            ->and($x->query('//*[@data-fl-node]')->length)->toBe(0);
    });
});
