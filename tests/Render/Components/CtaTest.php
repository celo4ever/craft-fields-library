<?php

use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once dirname(__DIR__) . '/support.php';

// The CTA template (src/components/cta/templates/default.twig): its markup (RI §2.3), the entry background
// on the card (K8), in its background layer, never as an inline URL (N1) or a hex class (N2).

describe('cta · default in preview mode', function () {
    it('renders every preset with the v1 structure and the node hooks', function (string $handle) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('cta', $handle);
        $context = $h->engine->context('cta', $preset, ['mode' => 'preview']);
        $html = (string) $h->engine->renderPreset('cta', $preset, ['mode' => 'preview']);
        $x = fl_rd_dom($html);
        $shown = static fn (string $id): bool => fl_rd_shown($preset->settings, $id);
        $layout = '/html/body/div[@id="r"]/div[@data-fl-node="section"]/div[@data-fl-node="card"]/div[@data-fl-node="layout"]';

        expect($context['template'])->toBe('_fl/cta/templates/default.twig')
            ->and($context['template'])->not->toBe(RenderEngine::FALLBACK_TEMPLATE)
            ->and($x->query($layout)->length)->toBe(1)
            ->and($x->query($layout . '/div[@data-fl-node="imageCol"]')->length)->toBe($shown('imageCol') ? 1 : 0)
            ->and($x->query($layout . '/div[@data-fl-node="content"]/div[@data-fl-node="heading"]/h2[@data-fl-node="heading.title"]')->item(0)?->textContent)->toBe('Put your next idea to work')
            ->and($x->query($layout . '/div[@data-fl-node="content"]/div[@data-fl-node="heading"]/div[@data-fl-node="heading.description"]')->length)->toBe(1)
            ->and($x->query('//p[@data-fl-node="heading.description"]')->length)->toBe(0)
            ->and($x->query($layout . '/div[@data-fl-node="content"]/div[@data-fl-node="heading"]/span[@data-fl-node="heading.chip"]')->item(0)?->textContent)->toBe('New')
            ->and($x->query('//*[@data-fl-node="heading.subtitle"]')->length)->toBe(0)
            ->and($x->query($layout . '/div[@data-fl-node="content"]/div[@data-fl-node="buttonsRow"]/a[@data-fl-node="button"]')->length)->toBe($shown('buttonsRow') ? 2 : 0)
            ->and(explode(' ', $x->query('//a[@data-fl-node="button"]')->item(0)?->getAttribute('class') ?? ''))->toContain('inline-flex', 'items-center')
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
    })->with(['media-left', 'media-top', 'text-left', 'text-center']);

    it('leaves out the hidden image column and buttons row', function () {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('cta', 'media-left');
        $render = static fn (string ...$hide): DOMXPath => fl_rd_dom((string) $h->engine->renderPreset('cta', null, [
            'mode' => 'preview', 'variant' => 'default', 'settings' => fl_rd_hidden($preset->settings, ...$hide),
        ]));
        $off = $render('imageCol', 'buttonsRow');
        $on = $render();

        expect($off->query('//*[@data-fl-node="imageCol" or @data-fl-node="buttonsRow" or @data-fl-node="button"]')->length)->toBe(0)
            ->and($off->query('//*[@data-fl-node="heading.title"]')->length)->toBe(1)
            ->and($on->query('//*[@data-fl-node="imageCol"]')->length)->toBe(1)
            ->and($on->query('//*[@data-fl-node="buttonsRow"]')->length)->toBe(1);
    });

    it('previews the background and visual samples on the card and the image', function () {
        $assets = new ArrayAssetSource([
            '0b5f2a4e-1c3d-4e5f-8a9b-0c1d2e3f4a5b' => new AssetView('/uploads/bg.jpg', 'Bg', 1600, 900),
            '7c8d9e0f-1a2b-4c3d-9e4f-5a6b7c8d9e0f' => new AssetView('/uploads/visual.jpg', 'Visual', 1600, 900),
        ]);
        $h = RenderHarness::make(['assets' => $assets]);
        $preset = $h->presets->byHandle('cta', 'media-left');
        $settings = array_replace_recursive($preset->settings, ['samples' => ['background' => '0b5f2a4e-1c3d-4e5f-8a9b-0c1d2e3f4a5b', 'visual' => '7c8d9e0f-1a2b-4c3d-9e4f-5a6b7c8d9e0f']]);
        $x = fl_rd_dom((string) $h->engine->renderPreset('cta', null, ['mode' => 'preview', 'variant' => 'default', 'settings' => $settings]));
        $card = $x->query('//div[@data-fl-node="card"]')->item(0);

        expect($card->hasAttribute('style'))->toBeFalse()
            ->and(explode(' ', $card->getAttribute('class')))->toContain('bg-cover', 'bg-center', 'bg-no-repeat')
            ->and($x->query('./img[@data-fl-node="bgVideo"]', $card)->item(0)?->getAttribute('src'))->toBe('/uploads/bg.jpg')
            ->and($x->query('//div[@data-fl-node="section"]')->item(0)->hasAttribute('style'))->toBeFalse()
            ->and($x->query('//div[@data-fl-node="imageCol"]/img[@data-fl-node="image"]')->item(0)?->getAttribute('src'))->toBe('/uploads/visual.jpg');
    });
});

describe('cta · default on the site', function () {
    // Pre:  $background holds the fl_background_content fields to override
    // Post: returns a CTA block on the Media Left preset with a title, description, link, image and background
    $block = static fn (array $background = [], array $cta = []): FakeElement => new FakeElement(5403, 'fl_cta_module', [
        'fl_cta_dropdown' => '1f98b285-0bb7-431d-ab16-fae8251d8109',
        'fl_cta_content' => fl_rd_block($cta + [
            'fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Unlock')]),
            'fl_simple_rich_text' => new Markup('<p>Achieve.</p>', 'UTF-8'),
            'fl_link_collection' => new FakeQuery([fl_rd_block(['fl_link' => new FakeLink('https://example.com/learn-more', 'Learn More', '_blank')], 1, 'fl_entry_normalLink')]),
        ]),
        'fl_image_video' => new FakeQuery([new FakeAsset('/uploads/112.jpg', null, '112', 1600, 900)]),
        'fl_assets_content' => fl_rd_block(['fl_background_content' => fl_rd_block($background + [
            'fl_image_video' => new FakeQuery([new FakeAsset('/uploads/599.jpg')]),
        ])]),
    ]);

    it('draws the entry background image on the card in its background layer, as an <img> its corners clip (K8, N1)', function () use ($block) {
        $x = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock($block()));
        $root = $x->query('/html/body/div[@id="r"]/div')->item(0);
        $card = $x->query('./div', $root)->item(0);

        expect($root->hasAttribute('style'))->toBeFalse()
            ->and($card->hasAttribute('style'))->toBeFalse()
            ->and(explode(' ', $card->getAttribute('class')))->toContain('bg-cover', 'bg-center', 'bg-no-repeat', 'rounded-[var(--fl-radius-lg)]')
            ->and(explode(' ', $card->getAttribute('class')))->not->toContain('bg-[image:var(--fl-bg)]')
            ->and($card->getAttribute('class'))->not->toContain('url(')
            ->and($x->query('./img', $card)->item(0)?->getAttribute('src'))->toBe('/uploads/599.jpg')
            ->and(explode(' ', $x->query('./img', $card)->item(0)->getAttribute('class')))->toContain('rounded-tl-[calc(var(--fl-radius-lg)_-_1px)]', 'rounded-br-[calc(var(--fl-radius-lg)_-_1px)]')
            ->and(array_map(static fn (DOMElement $img): string => $img->getAttribute('src'), iterator_to_array($x->query('//img'))))->toBe(['/uploads/599.jpg', '/uploads/112.jpg'])
            ->and($x->query('//h2/following-sibling::div[1]/p')->item(0)?->textContent)->toBe('Achieve.')
            ->and($x->query('//a')->item(0)->getAttribute('rel'))->toBe('noopener noreferrer')
            ->and($x->query('//*[@data-fl-node]')->length)->toBe(0);
    });

    it('renders no colour from content, inline or as a class, when the switch is on without an asset', function () use ($block) {
        $x = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock($block(['fl_color' => '#000000', 'fl_image_video' => new FakeQuery([])])));
        $card = $x->query('/html/body/div[@id="r"]/div/div')->item(0);

        expect($card->hasAttribute('style'))->toBeFalse()
            ->and($card->getAttribute('class'))->not->toContain('#')
            ->and($card->getAttribute('class'))->not->toContain('bg-[image:var(--fl-bg)]');
    });

    it('renders no colour from content without an image, and skips an empty title (N25)', function () use ($block) {
        $x = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock($block(['fl_image_video' => new FakeQuery([]), 'fl_color' => '#ffffff'], ['fl_title_field' => fl_rd_block(['fl_inline_text' => null])])));
        $card = $x->query('/html/body/div[@id="r"]/div/div')->item(0);

        expect($card->hasAttribute('style'))->toBeFalse()
            ->and($x->query('//h2')->length)->toBe(0)
            ->and($x->query('//div[div/p]')->length)->toBe(1);
    });
});
