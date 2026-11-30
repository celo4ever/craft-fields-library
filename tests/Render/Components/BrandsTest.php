<?php

use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/support.php';

// The Brands templates (src/components/brands/templates/{scroll,row,grid}.twig): the markup of RI §2.10.

const FL_RC_BRANDS_LOGO_UID = 'b7a1c0de-0000-4000-8000-000000000001';

// The scroll wrapper's edge fades, a mask as wide as the w-20 / w-20 md:w-40 layers that faded to white.
const FL_RC_BRANDS_FADES = ['mask-l-from-[calc(100%-var(--spacing)*16)]', 'md:mask-l-from-[calc(100%-var(--spacing)*32)]', 'mask-r-from-[calc(100%-var(--spacing)*16)]', 'md:mask-r-from-[calc(100%-var(--spacing)*32)]'];

// Pre:  none
// Post: returns a harness whose asset source serves the sample logo
function fl_rc_brands_harness(array $options = []): RenderHarness
{
    return RenderHarness::make($options + ['assets' => new ArrayAssetSource([FL_RC_BRANDS_LOGO_UID => new AssetView('/uploads/logo.png', 'Acme', 120, 40)])]);
}

describe('brands in preview mode', function () {
    it('renders every Brands preset with its nodes, the sample logo repeated and the scroll structure', function (string $handle) {
        $h = fl_rc_brands_harness();
        $preset = $h->presets->byHandle('brands', $handle);
        $settings = $preset->settings;
        $settings['samples']['logo'] = FL_RC_BRANDS_LOGO_UID;
        $options = ['mode' => 'preview', 'variant' => $preset->variant, 'settings' => $settings, 'repeat' => 3];
        $context = $h->engine->context('brands', null, $options);
        $html = (string) $h->engine->renderPreset('brands', null, $options);
        $x = fl_rd_dom($html);
        $scroll = $preset->variant === 'scroll';
        $wrapper = $x->query('//div[@data-fl-node="wrapper"]')->item(0);
        $itemPath = $scroll ? '//div[@data-fl-node="wrapper"]/div[@data-fl-node="track"]/div[@data-fl-node="item"]' : '//div[@data-fl-node="wrapper"]/div[@data-fl-node="item"]';

        expect($context['template'])->toBe("_fl/brands/templates/{$preset->variant}.twig")
            ->and($x->query('/html/body/div[@id="r"]/div')->item(0)->getAttribute('data-fl-node'))->toBe('section')
            ->and($x->query('//div[@data-fl-node="heading"]/h2[@data-fl-node="heading.title"]')->item(0)?->textContent)->toBe('Trusted by teams everywhere')
            ->and($x->query('//div[@data-fl-node="heading.description"]')->length)->toBe(1)
            ->and($x->query($itemPath)->length)->toBe($scroll ? 6 : 3)
            ->and($x->query($itemPath . '/img[@data-fl-node="image"]')->item(0)?->getAttribute('src'))->toBe('/uploads/logo.png')
            ->and($html)->not->toContain('from-white')
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
        if ($scroll) {
            expect(explode(' ', $wrapper->getAttribute('class')))->toContain('overflow-hidden', ...FL_RC_BRANDS_FADES)
                ->and($wrapper->childElementCount)->toBe(1)
                ->and(explode(' ', $x->query('//div[@data-fl-node="track"]')->item(0)->getAttribute('class')))->toContain('animate-marquee-x', '[animation-duration:25s]');
        } else {
            expect(array_intersect(explode(' ', $wrapper->getAttribute('class')), FL_RC_BRANDS_FADES))->toBe([]);
        }
    })->with(['scroll', 'row', 'grid']);

    it('previews the shipped presets, which have no sample, with neutral logos (MAN5) and leaves out the heading hidden on every breakpoint', function (string $handle) {
        $h = fl_rc_brands_harness();
        $preset = $h->presets->byHandle('brands', $handle);
        $settings = fl_rd_hidden($preset->settings, 'heading');
        $shipped = fl_rd_dom((string) $h->engine->renderPreset('brands', $preset, ['mode' => 'preview']));
        $hidden = fl_rd_dom((string) $h->engine->renderPreset('brands', null, ['mode' => 'preview', 'variant' => $preset->variant, 'settings' => $settings]));

        $logos = array_map(static fn (DOMElement $img): string => $img->getAttribute('src'), iterator_to_array($shipped->query('//div[@data-fl-node="item"]/img[@data-fl-node="image"]')));

        expect($shipped->query('//div[@data-fl-node="wrapper"]')->length)->toBe(1)
            ->and($shipped->query('//div[@data-fl-node="item"]')->length)->toBe($handle === 'scroll' ? 12 : 6)
            ->and($logos)->toBe(array_fill(0, $handle === 'scroll' ? 12 : 6, AssetView::neutral()->url))
            ->and($hidden->query('//*[@data-fl-node="heading" or starts-with(@data-fl-node, "heading.")]')->length)->toBe(0)
            ->and($hidden->query('//div[@data-fl-node="wrapper"]')->length)->toBe(1);
    })->with(['scroll', 'row', 'grid']);
});

describe('brands on the site', function () {
    it('inlines an SVG logo with the image node classes (K5) and keeps raster logos as img', function () {
        $svg = new FakeAsset('/logo.svg', 'Svg logo', null, 361, 81, 'image', 'image/svg+xml');
        $png = new FakeAsset('/logo.png', 'Png logo', null, 120, 40);
        $h = fl_rc_brands_harness(['svg' => static fn (object $a): string => '<svg width="361" height="81"><path/></svg>']);
        $block = new FakeElement(55, 'fl_brands_module', [
            'fl_brands_dropdown' => $h->presets->byHandle('brands', 'scroll')->uid,
            'fl_image_multiple' => new FakeQuery([$svg, $png]),
        ]);
        $html = (string) $h->engine->renderBlock($block);
        $x = fl_rd_dom($html);
        $img = $x->query('//img')->item(0);

        expect($html)->toContain('<svg width="361" height="81" class="w-full h-8 md:h-10 object-contain" role="img" aria-label="Svg logo"><path/></svg>')
            ->and($x->query('//div[@data-fl-node]|//*[@data-fl-node]')->length)->toBe(0)
            ->and($x->query('//div[contains(@class, "animate-marquee-x")]/div')->length)->toBe(4)
            ->and($x->query('//img')->length)->toBe(2)
            ->and($img->getAttribute('src'))->toBe('/logo.png')
            ->and($img->getAttribute('alt'))->toBe('Png logo')
            ->and($img->getAttribute('width'))->toBe('120')
            ->and($img->getAttribute('height'))->toBe('40')
            ->and($x->query('//div[@data-fl-node="heading"]')->length)->toBe(0);
    });
});
