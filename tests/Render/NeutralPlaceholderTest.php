<?php

use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

// The neutral placeholder (P4-CONTRACTS §0.2.11, MAN5): in preview, an asset prop that declares a sample but
// has neither the sample asset (none picked, or a uid this site does not have, as on a fresh install) nor a
// placeholder shows a grey picture, so the layout keeps its shape: a logo, an avatar, an icon. A photographic
// image declares one of the plugin's pictures instead (PicturesTest.php). Site output never changes.

const FL_NP_MISSING = '99999999-9999-4999-8999-999999999999';
const FL_NP_SAMPLE = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';

describe('AssetView::neutral()', function () {
    it('is a grey 1200 × 800 data-URI SVG that renders through <img>, never inlined', function () {
        $view = AssetView::neutral();
        $svg = rawurldecode(substr($view->url, strlen('data:image/svg+xml,')));

        expect($view->url)->toStartWith('data:image/svg+xml,')
            ->and($svg)->toStartWith('<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="800"')
            ->and($svg)->toContain('fill="#e4e4e7"')
            ->and([$view->width, $view->height, $view->kind, $view->isSvg])->toBe([AssetView::NEUTRAL_WIDTH, AssetView::NEUTRAL_HEIGHT, 'image', false])
            ->and([$view->alt, $view->uid, $view->element])->toBe([null, null, null])
            ->and($view->svgMarkup())->toBe('');
    });
});

describe('preview mode', function () {
    it('shows the neutral picture for a sample prop with no sample picked, or one this site does not have', function (array $samples) {
        $h = RenderHarness::make();
        $x = fl_rd_dom((string) $h->engine->renderPreset('nav', null, ['mode' => 'preview', 'variant' => 'start', 'settings' => ['samples' => $samples]]));
        $img = $x->query('//img[@data-fl-node="logo"]')->item(0);

        expect($img?->getAttribute('src'))->toBe(AssetView::neutral()->url)
            ->and([$img?->getAttribute('width'), $img?->getAttribute('height')])->toBe(['1200', '800']);
    })->with([
        'no sample picked' => [[]],
        'a missing sample uid' => [['logo' => FL_NP_MISSING]],
    ]);

    it('prefers the sample asset, then the placeholder, to the neutral picture', function () {
        $h = RenderHarness::make(['assets' => new ArrayAssetSource([FL_NP_SAMPLE => new AssetView('/uploads/visual.jpg', 'Visual', 1600, 900)])]);
        $hero = $h->engine->context('hero', null, ['mode' => 'preview', 'settings' => ['samples' => ['visual' => FL_NP_SAMPLE]]])['vars']['p'];
        $carousel = $h->engine->context('carousel', null, ['mode' => 'preview'])['vars']['p'];

        expect($hero['visual']->url)->toBe('/uploads/visual.jpg')
            ->and($carousel['slides'])->not->toBeEmpty()
            ->and(array_filter($carousel['slides'], static fn (AssetView $slide): bool => $slide->url === AssetView::neutral()->url))->toBe([]);
    });

    it('fills an empty asset list that has a sample with neutral pictures, to the requested count', function () {
        $p = RenderHarness::make()->engine->context('brands', null, ['mode' => 'preview', 'variant' => 'row', 'settings' => ['samples' => ['logo' => FL_NP_MISSING]], 'repeat' => 4])['vars']['p'];

        expect(array_map(static fn (AssetView $logo): string => $logo->url, $p['logos']))->toBe(array_fill(0, 4, AssetView::neutral()->url));
    });

    it('leaves an asset prop without a sample empty', function () {
        $items = RenderHarness::make()->engine->context('testimonials', null, ['mode' => 'preview'])['vars']['p']['items'];

        expect($items)->not->toBeEmpty()
            ->and($items[0]->avatar)->toBeNull();
    });
});

describe('site mode', function () {
    it('never shows the neutral picture: missing content stays empty', function () {
        $h = RenderHarness::make();
        $hero = (string) $h->engine->renderBlock(fl_rd_hero_block(background: ['fl_image_video' => new FakeQuery([])], fields: ['fl_hero_dropdown' => $h->presets->byHandle('hero', 'split')->uid]));
        $brands = (string) $h->engine->renderBlock(new FakeElement(55, 'fl_brands_module', [
            'fl_brands_dropdown' => $h->presets->byHandle('brands', 'row')->uid,
            'fl_section_titles' => null,
            'fl_image_multiple' => new FakeQuery([]),
        ]));

        expect($hero)->toContain('Estudio Vela')
            ->and(fl_rd_dom($hero)->query('//img')->length)->toBe(0)
            ->and(fl_rd_dom($brands)->query('//img')->length)->toBe(0)
            ->and($hero . $brands)->not->toContain('data:image/svg+xml');
    });
});
