<?php

use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once dirname(__DIR__) . '/support.php';

// The feature templates (src/components/feature/templates/{grid,list,split}.twig): their markup (RI §2.7).

const FL_RD_FEATURE_SAMPLE = '9e5b1c1e-0000-4000-8000-00000000f001';

// Pre:  $items lists fl_feature blocks; $fields overrides the block's fields
// Post: returns a feature Matrix block holding $items under fl_features, styled by preset $uid
function fl_rd_feature_block(string $uid, array $items, array $fields = []): FakeElement
{
    return new FakeElement(5579, 'fl_features_module', $fields + [
        'fl_feature_style' => $uid,
        'fl_section_titles' => fl_rd_block(['fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Why choose us')])]),
        'fl_features' => new FakeQuery($items),
        'fl_image_video' => new FakeQuery([]),
    ]);
}

// Pre:  none
// Post: returns one fl_feature block with the given title, description, link and image
function fl_rd_feature_item(?string $title, string $description, ?FakeLink $link = null, ?FakeAsset $image = null): FakeElement
{
    return new FakeElement(null, 'fl_feature', [
        'fl_simpleLabel' => $title,
        'fl_simple_rich_text' => new Markup($description, 'UTF-8'),
        'fl_link' => $link,
        'fl_image' => new FakeQuery($image === null ? [] : [$image]),
    ]);
}

describe('feature in preview mode', function () {
    it('renders every feature preset with the v1 structure of its variant and the node hooks', function (string $handle) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('feature', $handle);
        $html = (string) $h->engine->renderPreset('feature', $preset, ['mode' => 'preview', 'repeat' => 3]);
        $x = fl_rd_dom($html);
        $shown = static fn (string $id): bool => fl_rd_shown($preset->settings, $id);
        $container = ['grid' => 'grid', 'list' => 'list', 'split' => 'contentCol'][$preset->variant];

        expect($x->query('/html/body/div[@id="r"]/div')->item(0)->getAttribute('data-fl-node'))->toBe('section')
            ->and($x->query('//div[@data-fl-node="heading"]/h2')->item(0)?->textContent)->toBe('Why choose us')
            ->and($x->query("//div[@data-fl-node=\"{$container}\"]/div[@data-fl-node=\"item\"]")->length)->toBe(3)
            ->and($x->query('//h3[@data-fl-node="featureTitle"]')->item(2)?->textContent)->toBe('Easy to Integrate')
            ->and($x->query('//div[@data-fl-node="featureDescription"]')->length)->toBe(3)
            ->and($x->query('//p[@data-fl-node="featureDescription"]')->length)->toBe(0)
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');

        if ($preset->variant === 'grid') {
            expect($x->query('//a[@data-fl-node="button"]')->length)->toBe($shown('button') ? 3 : 0)
                ->and(explode(' ', $x->query('//a[@data-fl-node="button"]')->item(0)?->getAttribute('class') ?? ''))->toContain('inline-flex', 'items-center', 'bg-[var(--fl-primary-500)]')
                ->and($x->query('//div[@data-fl-node="item"]/svg[@data-fl-node="image"]')->length)->toBe($shown('image') ? 3 : 0)
                ->and($x->query('//div[@data-fl-node="item"]/img[@data-fl-node="image"]')->length)->toBe(0);
        } elseif ($preset->variant === 'list') {
            expect($x->query('//span[@data-fl-node="number"]')->item(1)?->textContent)->toBe('02.')
                ->and($x->query('//span[@data-fl-node="number"]/following-sibling::div[not(@class)]/h3')->length)->toBe(3)
                ->and($x->query('//a[@data-fl-node="link"]')->length)->toBe($shown('link') ? 3 : 0)
                ->and(explode(' ', $x->query('//a[@data-fl-node="link"]')->item(0)?->getAttribute('class') ?? ''))->not->toContain('bg-[var(--fl-primary-500)]');
        } else {
            expect($x->query('//span[@data-fl-node="check"]/svg[@class="w-3 h-3"]')->length)->toBe(3)
                ->and($x->query('//div[@data-fl-node="imageCol"]')->length)->toBe($shown('imageCol') ? 1 : 0)
                ->and(explode(' ', $x->query('//div[@data-fl-node="imageCol"]')->item(0)?->getAttribute('class') ?? ''))->toContain('relative', 'overflow-hidden')
                ->and(array_map(static fn (DOMElement $img): string => $img->getAttribute('src'), iterator_to_array($x->query('//div[@data-fl-node="imageCol"]//img'))))->toBe($shown('imageCol') ? [AssetView::picture(4)->url] : [])
                ->and($x->query('//img')->length)->toBe($shown('imageCol') ? 1 : 0);
        }
    })->with(['feature-row', 'feature-grid', 'numbered-list', 'split-showcase']);

    it('shows the item image and the showcase from the preset samples', function () {
        $h = RenderHarness::make(['assets' => new ArrayAssetSource([FL_RD_FEATURE_SAMPLE => new AssetView('/uploads/s.jpg', 'Sample', 1600, 900)])]);
        $grid = fl_rd_dom((string) $h->engine->renderPreset('feature', null, ['mode' => 'preview', 'variant' => 'grid', 'repeat' => 2, 'settings' => ['samples' => ['itemImage' => FL_RD_FEATURE_SAMPLE]]]));
        $split = fl_rd_dom((string) $h->engine->renderPreset('feature', null, ['mode' => 'preview', 'variant' => 'split', 'settings' => ['samples' => ['showcase' => FL_RD_FEATURE_SAMPLE]]]));

        expect($grid->query('//div[@data-fl-node="item"]/img[@data-fl-node="image"][@src="/uploads/s.jpg"]')->length)->toBe(2)
            ->and($grid->query('//img[@width]')->length)->toBe(0)
            ->and($split->query('//div[@data-fl-node="imageCol"]/img[@data-fl-node="image"]')->item(0)?->getAttribute('src'))->toBe('/uploads/s.jpg');
    });
});

describe('feature on the site', function () {
    it('renders each fl_features block as the v1 grid item: raw image, title, rich description, link', function () {
        $items = [
            fl_rd_feature_item('Fast & Reliable', '<p>Built for speed.</p>', new FakeLink('https://example.com/learn-more', 'Learn more'), new FakeAsset('/uploads/a.jpg', null, 'A', 1600, 900)),
            fl_rd_feature_item('', 'Secure.', null),
        ];
        $x = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock(fl_rd_feature_block('7b3c5f2b-ccc3-4dca-bbfa-8e461c2213ac', $items)));
        $first = $x->query('//div[contains(@class, "grid")]/div')->item(0);

        expect($x->query('.//img', $first)->item(0)->getAttribute('src'))->toBe('/uploads/a.jpg')
            ->and($x->query('.//img', $first)->item(0)->hasAttribute('width'))->toBeFalse()
            ->and($x->query('.//h3', $first)->item(0)->textContent)->toBe('Fast & Reliable')
            ->and($x->query('.//h3/following-sibling::div[1]/p', $first)->item(0)->textContent)->toBe('Built for speed.')
            ->and($x->query('.//a', $first)->item(0)->getAttribute('href'))->toBe('https://example.com/learn-more')
            ->and(trim($x->query('.//a', $first)->item(0)->textContent))->toBe('Learn more')
            ->and($x->query('//h3')->length)->toBe(1)
            ->and($x->query('//a')->length)->toBe(1)
            ->and($x->query('//*[@data-fl-node]')->length)->toBe(0);
    });

    it('numbers the list items from 01 and renders the split showcase from fl_image_video (K1)', function () {
        $items = array_map(static fn (int $i): FakeElement => fl_rd_feature_item("Item {$i}", 'Text.'), range(1, 10));
        $list = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock(fl_rd_feature_block('3ff3441f-b52c-4580-abe8-206576cde667', $items)));
        $split = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock(fl_rd_feature_block('d9326883-406b-40a7-8ab5-caca53200173', $items, [
            'fl_image_video' => new FakeQuery([new FakeAsset('/uploads/showcase.jpg', null, 'Showcase', 1600, 900)]),
        ])));

        expect($list->query('//span')->item(0)->textContent)->toBe('01.')
            ->and($list->query('//span')->item(9)->textContent)->toBe('10.')
            ->and($split->query('//div[contains(@class, "relative") and contains(@class, "overflow-hidden")]/img')->item(0)?->getAttribute('src'))->toBe('/uploads/showcase.jpg')
            ->and($split->query('//svg[@class="w-3 h-3"]')->length)->toBe(10);
    });
});
