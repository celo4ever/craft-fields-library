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

// The Columns template (src/components/columns/templates/default.twig): its markup (RI §2.4), with the
// item sub-props read relative to one fl_columns block (P3-CONTRACTS §3.3).

describe('columns · default in preview mode', function () {
    it('renders every preset with the heading, one item per placeholder object and the node hooks', function (string $handle) {
        $assets = new ArrayAssetSource(['c6077233-a32b-497b-b7e3-c6d3900c160b' => new AssetView('/uploads/icon.webp', 'Icon', 1100, 1100)]);
        $h = RenderHarness::make(['assets' => $assets]);
        $preset = $h->presets->byHandle('columns', $handle);
        $context = $h->engine->context('columns', $preset, ['mode' => 'preview']);
        $html = (string) $h->engine->renderPreset('columns', $preset, ['mode' => 'preview']);
        $x = fl_rd_dom($html);
        $section = '/html/body/div[@id="r"]/div[@data-fl-node="section"]';
        $items = $x->query($section . '/div[@data-fl-node="grid"]/div[@data-fl-node="item"]');
        $hasIcon = isset($preset->settings['samples']['icon']);

        expect($context['template'])->toBe('_fl/columns/templates/default.twig')
            ->and($context['template'])->not->toBe(RenderEngine::FALLBACK_TEMPLATE)
            ->and($x->query($section . '/div[@data-fl-node="heading"]/span[@data-fl-node="heading.chip"]')->item(0)?->textContent)->toBe('New')
            ->and($x->query($section . '/div[@data-fl-node="heading"]/h2[@data-fl-node="heading.title"]')->item(0)?->textContent)->toBe('Everything you need')
            ->and($x->query($section . '/div[@data-fl-node="heading"]/p[@data-fl-node="heading.subtitle"]')->length)->toBe(1)
            ->and($x->query($section . '/div[@data-fl-node="heading"]/div[@data-fl-node="heading.description"]')->length)->toBe(1)
            ->and($items->length)->toBe(4)
            ->and(array_map(static fn (DOMElement $item): string => $x->query('./h3[@data-fl-node="title"]', $item)->item(0)->textContent, iterator_to_array($items)))->toBe(['Performance', 'Security', 'Scalability', 'Support'])
            ->and($x->query('./div[@data-fl-node="description"]', $items->item(1))->item(0)?->textContent)->toBe('Enterprise-grade protection keeping your data safe at all times.')
            ->and($x->query('//p[@data-fl-node="description"]')->length)->toBe(0)
            ->and($x->query('//div[@data-fl-node="item"]/a[@data-fl-node="button"]')->length)->toBe(4)
            ->and($x->query('//a[@data-fl-node="button"]')->item(0)->textContent)->toBe('Learn more')
            ->and(explode(' ', $x->query('//a[@data-fl-node="button"]')->item(0)->getAttribute('class')))->toContain('inline-flex', 'items-center')
            // A shipped preset names no sample icon, so each item previews the plugin's own icon its placeholder declares.
            ->and($hasIcon)->toBeFalse()
            ->and($x->query('//div[@data-fl-node="item"]/svg[@data-fl-node="icon"]')->length)->toBe(4)
            ->and($x->query('//svg[@data-fl-node="icon"]')->item(0)->getAttribute('stroke'))->toBe('currentColor')
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
    })->with(['feature-row', 'feature-grid']);

    it('repeats the items to the requested count, cycling the placeholder objects', function () {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('columns', 'feature-grid');
        $x = fl_rd_dom((string) $h->engine->renderPreset('columns', $preset, ['mode' => 'preview', 'repeat' => 6]));
        $titles = $x->query('//h3[@data-fl-node="title"]');

        expect($titles->length)->toBe(6)
            ->and($titles->item(4)->textContent)->toBe('Performance');
    });

    it('leaves out the heading, the icon and the button when they are hidden on every breakpoint', function () {
        $assets = new ArrayAssetSource(['c6077233-a32b-497b-b7e3-c6d3900c160b' => new AssetView('/uploads/icon.webp', 'Icon', 1100, 1100)]);
        $h = RenderHarness::make(['assets' => $assets]);
        $preset = $h->presets->byHandle('columns', 'feature-row');
        $settings = fl_rd_hidden($preset->settings, 'heading', 'icon', 'button');
        $x = fl_rd_dom((string) $h->engine->renderPreset('columns', null, ['mode' => 'preview', 'variant' => 'default', 'settings' => $settings]));

        expect($x->query('//*[@data-fl-node="heading" or starts-with(@data-fl-node, "heading.")]')->length)->toBe(0)
            ->and($x->query('//*[@data-fl-node="icon" or @data-fl-node="button"]')->length)->toBe(0)
            ->and($x->query('//*[@data-fl-node="item"]')->length)->toBe(4)
            ->and($x->query('//*[@data-fl-node="title"]')->length)->toBe(4);
    });
});

describe('columns · default on the site', function () {
    it('reads each item relative to its fl_columns block and skips empty parts (N25)', function () {
        // Pre:  $fields are the fl_column_content fields of one column
        // Post: returns an fl_columns block holding them
        $column = static fn (int $id, array $fields): FakeElement => new FakeElement($id, 'fl_column', ['fl_column_content' => fl_rd_block($fields)]);
        $block = new FakeElement(5449, 'fl_columns_module', [
            'fl_columns_dropdown' => '340491d2-2cb8-46e1-b543-d283b32723cf',
            'fl_section_titles' => fl_rd_block([
                'fl_chip_field' => fl_rd_block(['fl_simpleLabel' => '']),
                'fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Why us')]),
            ]),
            'fl_columns' => new FakeQuery([
                $column(1, [
                    'fl_simpleLabel' => 'Fast',
                    'fl_simple_rich_text' => new Markup('<p>Very fast.</p>', 'UTF-8'),
                    'fl_link' => new FakeLink('https://example.com/learn-more', 'Learn more', null, '?ref=cols'),
                    'fl_image' => new FakeQuery([new FakeAsset('/uploads/icon.webp', null, 'Icon', 1100, 1100)]),
                ]),
                $column(2, ['fl_simpleLabel' => '', 'fl_simple_rich_text' => null, 'fl_link' => null, 'fl_image' => new FakeQuery([])]),
            ]),
        ]);
        $x = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock($block));
        $items = $x->query('/html/body/div[@id="r"]/div/div[2]/div');

        expect($x->query('/html/body/div[@id="r"]/div/div[1]/*')->length)->toBe(1)
            ->and($x->query('/html/body/div[@id="r"]/div/div[1]/h2')->item(0)?->textContent)->toBe('Why us')
            ->and($items->length)->toBe(2)
            ->and($x->query('./img', $items->item(0))->item(0)?->getAttribute('src'))->toBe('/uploads/icon.webp')
            ->and($x->query('./img', $items->item(0))->item(0)?->getAttribute('width'))->toBe('1100')
            ->and($x->query('./img', $items->item(0))->item(0)?->hasAttribute('fetchpriority'))->toBeFalse()
            ->and($x->query('./h3', $items->item(0))->item(0)?->textContent)->toBe('Fast')
            ->and($x->query('./div/p', $items->item(0))->item(0)?->textContent)->toBe('Very fast.')
            ->and($x->query('./a', $items->item(0))->item(0)?->getAttribute('href'))->toBe('https://example.com/learn-more?ref=cols')
            ->and($x->query('./*', $items->item(1))->length)->toBe(0)
            ->and($x->query('//*[@data-fl-node]')->length)->toBe(0);
    });
});
