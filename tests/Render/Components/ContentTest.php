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

// The Content template (src/components/content/templates/standard.twig): its markup (RI §2.5), the image gate on
// imageCol (K7), the entry background in the root's background layer, never as an inline URL (N1).

describe('content in preview mode', function () {
    it('renders every preset of its variant template with the v1 structure and the node hooks', function (string $handle, string $variant) {
        $assets = new ArrayAssetSource(['41a4497d-f427-4030-8443-7e332b792c6f' => new AssetView('/uploads/599.jpg', '599', 1600, 900)]);
        $h = RenderHarness::make(['assets' => $assets]);
        $preset = $h->presets->byHandle('content', $handle);
        $context = $h->engine->context('content', $preset, ['mode' => 'preview']);
        $html = (string) $h->engine->renderPreset('content', $preset, ['mode' => 'preview']);
        $x = fl_rd_dom($html);
        $shown = static fn (string $id): bool => fl_rd_shown($preset->settings, $id);
        $grid = '/html/body/div[@id="r"]/div[@data-fl-node="section"]/div[@data-fl-node="grid"]';
        $image = $grid . '/div[@data-fl-node="imageCol"]/div[@data-fl-node="aspect"]/img[@data-fl-node="image"]';
        $col = $grid . '/div[@data-fl-node="col"]';

        expect($preset->variant)->toBe($variant)
            ->and($context['template'])->toBe("_fl/content/templates/{$variant}.twig")
            ->and($context['template'])->not->toBe(RenderEngine::FALLBACK_TEMPLATE)
            ->and($x->query($col . '/h2[@data-fl-node="heading.title"]')->item(0)?->textContent)->toBe('Powerful tools for modern teams')
            ->and($x->query($col . '/div[@data-fl-node="heading.description"]')->length)->toBe($shown('heading.description') ? 1 : 0)
            ->and($x->query('//p[@data-fl-node="heading.description"]')->length)->toBe(0)
            ->and($x->query($col . '/a[@data-fl-node="button"]')->length)->toBe(1)
            ->and(explode(' ', $x->query('//a[@data-fl-node="button"]')->item(0)->getAttribute('class')))->toContain('inline-flex', 'items-center')
            ->and($x->query('//*[@data-fl-node="imageCol" or @data-fl-node="aspect"]')->length)->toBe($shown('imageCol') ? 2 : 0)
            ->and($x->query($col . '/span[@data-fl-node="heading.chip"]')->item(0)?->textContent)->toBe('New')
            ->and($x->query($col . '/span[@data-fl-node="heading.chip"]/svg[@data-fl-node="heading.chipIcon"]')->length)->toBe(1)
            ->and($x->query($col . '/p[@data-fl-node="heading.subtitle"]')->item(0)?->textContent)->toBe('Everything your team needs, in one place')
            ->and($x->query('//*[@data-fl-node="heading" or @data-fl-node="buttonsRow"]')->length)->toBe(0)
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
        if ($shown('imageCol') && isset($preset->settings['samples']['visual'])) {
            expect($x->query($image)->item(0)?->getAttribute('src'))->toBe('/uploads/599.jpg');
        }
    })->with([['image-left', 'standard'], ['image-right', 'standard'], ['stacked', 'standard'], ['card', 'standard']]);

    it('leaves out the whole hidden image column (K7) and the hidden description', function (string $handle) {
        $assets = new ArrayAssetSource(['41a4497d-f427-4030-8443-7e332b792c6f' => new AssetView('/uploads/599.jpg', '599', 1600, 900)]);
        $h = RenderHarness::make(['assets' => $assets]);
        $preset = $h->presets->byHandle('content', $handle);
        $image = 'imageCol';
        $render = static fn (string ...$hide): DOMXPath => fl_rd_dom((string) $h->engine->renderPreset('content', null, [
            'mode' => 'preview',
            'variant' => $preset->variant,
            'settings' => fl_rd_hidden(fl_rd_shown_all(array_replace_recursive($preset->settings, ['samples' => ['visual' => '41a4497d-f427-4030-8443-7e332b792c6f']]), $image, 'heading.description'), ...$hide),
        ]));
        $off = $render($image, 'heading.description');
        $on = $render();

        expect($off->query('//*[@data-fl-node="imageCol" or @data-fl-node="aspect" or @data-fl-node="image"]')->length)->toBe(0)
            ->and($off->query('//*[@data-fl-node="heading.description"]')->length)->toBe(0)
            ->and($on->query('//img[@data-fl-node="image"]')->length)->toBe(1)
            ->and($on->query('//*[@data-fl-node="heading.description"]')->length)->toBe(1)
            ->and($on->query('//*[@data-fl-node="heading.subtitle"]')->length)->toBe(1);
    })->with(['image-left', 'image-right', 'stacked', 'card']);
});

describe('content on the site', function () {
    // Pre:  $background holds the fl_background_content fields to override; $preset is a content preset uid
    // Post: returns a Content block with a title, subtitle, description, two links, an image and a background
    $block = static fn (array $background = [], string $preset = 'eb9db9db-4605-48bb-a887-65a2eeb65fd7'): FakeElement => new FakeElement(5489, 'fl_content_module', [
        'fl_content_dropdown' => $preset,
        'fl_titles' => fl_rd_block([
            'fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Powerful tools')]),
            'fl_subtitle_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Sub')]),
            'fl_description_field' => fl_rd_block(['fl_simple_rich_text' => new Markup('<p>Build.</p>', 'UTF-8')]),
            'fl_link_collection' => new FakeQuery([
                fl_rd_block(['fl_link' => new FakeLink('https://example.com/get-started', 'Get started')], 1, 'fl_entry_normalLink'),
                fl_rd_block(['fl_link' => new FakeLink('https://example.com/docs', 'Docs')], 2, 'fl_entry_normalLink'),
            ]),
        ]),
        'fl_image_video' => new FakeQuery([new FakeAsset('/uploads/599.jpg', null, '599', 1600, 900)]),
        'fl_assets_content' => fl_rd_block(['fl_background_content' => fl_rd_block($background + [
            'fl_image_video' => new FakeQuery([new FakeAsset('/uploads/gradient.png')]),
        ])]),
    ]);

    it('draws the entry background image the root covers its box with in the root\'s background layer, as an <img> (N1)', function () use ($block) {
        $x = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock($block()));
        $root = $x->query('/html/body/div[@id="r"]/div')->item(0);

        expect($root->hasAttribute('style'))->toBeFalse()
            ->and(explode(' ', $root->getAttribute('class')))->toContain('bg-cover', 'bg-center', 'bg-no-repeat', 'm-[var(--fl-spacing-lg)]')
            ->and(explode(' ', $root->getAttribute('class')))->not->toContain('bg-[image:var(--fl-bg)]')
            ->and($x->query('./img', $root)->item(0)?->getAttribute('src'))->toBe('/uploads/gradient.png')
            ->and($root->getAttribute('class'))->not->toContain('url(')
            ->and($x->query('//div[@class]/div/img')->item(0)?->getAttribute('src'))->toBe('/uploads/599.jpg')
            ->and($x->query('//h2/following-sibling::div[1]/p')->item(0)?->textContent)->toBe('Build.')
            ->and($x->query('//h2/following-sibling::a')->length)->toBe(2)
            ->and($x->query('//h2/following-sibling::p[1]')->item(0)?->textContent)->toBe('Sub')
            ->and($x->query('//*[@data-fl-node]')->length)->toBe(0);
    });

    it('renders no background without an image or video, and never a colour from content (the preset gives it)', function () use ($block) {
        $on = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock($block(['fl_color' => '#000000', 'fl_image_video' => new FakeQuery([])])));
        $off = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock($block(['fl_image_video' => new FakeQuery([]), 'fl_color' => '#ffffff'], '94f48ee7-f5e8-4c1d-b46f-8b7db07838d5')));
        $onRoot = $on->query('/html/body/div[@id="r"]/div')->item(0);
        $offRoot = $off->query('/html/body/div[@id="r"]/div')->item(0);

        expect($onRoot->hasAttribute('style'))->toBeFalse()
            ->and($onRoot->getAttribute('class'))->not->toContain('#')
            ->and($onRoot->getAttribute('class'))->not->toContain('bg-[image:var(--fl-bg)]')
            ->and($offRoot->hasAttribute('style'))->toBeFalse()
            ->and($off->query('/html/body/div[@id="r"]/div/div/div/div/img')->item(0)?->getAttribute('src'))->toBe('/uploads/599.jpg')
            ->and($off->query('//h2/following-sibling::div[1]/p')->item(0)?->textContent)->toBe('Build.');
    });
});
