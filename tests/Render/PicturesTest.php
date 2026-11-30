<?php

use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

// The plugin's own sample pictures (P4-CONTRACTS §0.2.11): a photographic image previews a picture its placeholder
// declares (['picture' => n]), drawn by the plugin, so a preview needs no other host and shows no grey frame.

describe('AssetView::picture()', function () {
    it('draws nine scenes of its own, five by day and four at dusk, as 1200 × 800 data-URI SVGs through <img>, cycling past the ninth', function () {
        $urls = array_map(static fn (int $n): string => AssetView::picture($n)->url, range(1, 9));

        expect(array_unique($urls))->toHaveCount(9)
            ->and(AssetView::picture(10)->url)->toBe($urls[0])
            ->and(AssetView::picture(0)->url)->toBe($urls[8]);
        foreach (range(1, 9) as $n) {
            $view = AssetView::picture($n, "Slide {$n}");
            $svg = rawurldecode(substr($view->url, strlen('data:image/svg+xml,')));
            expect($view->url)->toStartWith('data:image/svg+xml,')
                ->and($svg)->toStartWith('<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="800"')
                ->and($svg)->not->toContain('href')
                ->and([$view->width, $view->height, $view->kind, $view->isSvg, $view->alt, $view->ownAlt])->toBe([1200, 800, 'image', false, "Slide {$n}", "Slide {$n}"]);
        }
    });

    it('is what a placeholder that declares a picture previews', function () {
        $view = AssetView::fromPlaceholder(['picture' => 3, 'alt' => 'Slide 3']);

        expect($view?->url)->toBe(AssetView::picture(3)->url)
            ->and($view?->alt)->toBe('Slide 3')
            ->and(AssetView::fromPlaceholder(['picture' => 'three']))->toBeNull();
    });
});

describe('AssetView::glyph()', function () {
    it('draws seven line icons of its own as inline SVGs in currentColor, and none for an unknown name', function () {
        $svgs = array_map(static fn (string $name): string => (string) AssetView::glyph($name)?->svgMarkup(), ['bolt', 'shield', 'chart', 'chat', 'link', 'clock', 'sparkle']);

        expect(array_unique($svgs))->toHaveCount(7)
            ->and(AssetView::glyph('rocket'))->toBeNull();
        foreach ($svgs as $svg) {
            expect($svg)->toStartWith('<svg xmlns="http://www.w3.org/2000/svg"')
                ->and($svg)->toContain('stroke="currentColor"')
                ->and($svg)->not->toContain('href');
        }
        $view = AssetView::glyph('bolt', 'Fast');
        expect([$view?->isSvg, $view?->alt, $view?->ownAlt, $view?->kind])->toBe([true, 'Fast', 'Fast', 'image']);
    });

    it('is what a placeholder that declares a glyph previews', function () {
        expect(AssetView::fromPlaceholder(['glyph' => 'shield'])?->svgMarkup())->toBe(AssetView::glyph('shield')?->svgMarkup())
            ->and(AssetView::fromPlaceholder(['glyph' => 'rocket']))->toBeNull();
    });
});

describe('preview mode', function () {
    it('previews the Columns items with the plugin\'s own icons, inline in the item\'s colour', function () {
        $html = (string) RenderHarness::make()->engine->renderPreset('columns', null, ['mode' => 'preview', 'variant' => 'default']);
        $x = fl_rd_dom($html);

        expect($x->query('//div[@data-fl-node="item"]/svg[@data-fl-node="icon"]')->length)->toBe(4)
            ->and($x->query('//img[@data-fl-node="icon"]')->length)->toBe(0)
            ->and($html)->toContain('stroke="currentColor"');
    });

    it('previews the Features grid items with the plugin\'s own icons, inline in the item\'s colour', function () {
        $h = RenderHarness::make();
        foreach (['feature-grid', 'feature-row'] as $handle) {
            $x = fl_rd_dom((string) $h->engine->renderPreset('feature', $h->presets->byHandle('feature', $handle), ['mode' => 'preview']));

            expect($x->query('//div[@data-fl-node="item"]//svg[@data-fl-node="image"]')->length)->toBe(4, $handle)
                ->and($x->query('//div[@data-fl-node="item"]//img')->length)->toBe(0, $handle);
        }
    });

    it('previews a list item\'s declared icon or picture only until the preset picks a sample', function () {
        $h = RenderHarness::make(['assets' => new ArrayAssetSource(['aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee' => new AssetView('/uploads/icon.webp', 'Icon', 100, 100)])]);
        $columns = fl_rd_dom((string) $h->engine->renderPreset('columns', null, ['mode' => 'preview', 'variant' => 'default', 'settings' => ['samples' => ['icon' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee']]]));
        $tabs = $h->engine->context('tabs', null, ['mode' => 'preview', 'settings' => ['samples' => ['tabImage' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee']]])['vars']['p'];

        expect($columns->query('//div[@data-fl-node="item"]/img[@data-fl-node="icon"][@src="/uploads/icon.webp"]')->length)->toBe(4)
            ->and($columns->query('//svg[@data-fl-node="icon"]')->length)->toBe(0)
            ->and(array_map(static fn ($tab): string => $tab->image->url, $tabs['tabs']))->toBe(array_fill(0, 3, '/uploads/icon.webp'));
    });

    it('previews a photographic image with its declared picture, and a preset\'s sample asset before it', function () {
        $h = RenderHarness::make(['assets' => new ArrayAssetSource(['aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee' => new AssetView('/uploads/visual.jpg', 'Visual', 1600, 900)])]);
        $bare = $h->engine->context('hero', null, ['mode' => 'preview', 'settings' => ['samples' => []]])['vars']['p'];
        $sampled = $h->engine->context('hero', null, ['mode' => 'preview', 'settings' => ['samples' => ['visual' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee']]])['vars']['p'];
        $carousel = $h->engine->context('carousel', null, ['mode' => 'preview'])['vars']['p'];

        expect($bare['visual']->url)->toStartWith('data:image/svg+xml,')
            ->and($bare['visual']->url)->not->toBe(AssetView::neutral()->url)
            ->and($sampled['visual']->url)->toBe('/uploads/visual.jpg')
            ->and(array_map(static fn (AssetView $slide): string => $slide->url, $carousel['slides']))->toBe(array_map(static fn (int $n): string => AssetView::picture($n)->url, range(1, 5)));
    });
});

describe('the shipped presets', function () {
    it('name no site\'s asset as a background, so a preset draws the same on every site', function () {
        $named = [];
        foreach (glob(dirname(__DIR__, 2) . '/src/components/*/presets/*.json') as $file) {
            foreach (json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)['settings']['nodes'] ?? [] as $id => $node) {
                foreach (array_filter((array) ($node['bg'] ?? [])) as $slot => $uid) {
                    $named[] = basename(dirname($file, 2)) . '/' . basename($file, '.json') . " {$id}.bg.{$slot}";
                }
            }
        }

        expect($named)->toBe([]);
    });

    it('name no site\'s asset as a preview sample, so a preset previews the same on every site', function () {
        $named = [];
        foreach (glob(dirname(__DIR__, 2) . '/src/components/*/presets/*.json') as $file) {
            $samples = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)['settings']['samples'] ?? [];
            foreach ($samples as $slot => $value) {
                if (is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-/', $value) === 1) {
                    $named[] = basename(dirname($file, 2)) . '/' . basename($file, '.json') . " {$slot}";
                }
            }
        }

        expect($named)->toBe([]);
    });
});

describe('the shipped manifests', function () {
    it('declare no placeholder image on another host', function () {
        $external = [];
        $walk = static function (mixed $value, string $at) use (&$walk, &$external): void {
            if (!is_array($value)) {
                return;
            }
            foreach ($value as $key => $item) {
                if ($key === 'url' && is_string($item) && preg_match('#^(https?:)?//#i', $item) === 1) {
                    $external[] = "{$at}: {$item}";
                }
                $walk($item, "{$at}.{$key}");
            }
        };
        foreach (glob(dirname(__DIR__, 2) . '/src/components/*/component.php') as $file) {
            $manifest = require $file;
            foreach ($manifest['props'] ?? [] as $key => $prop) {
                if (in_array($prop['type'] ?? '', ['asset', 'assets'], true)) {
                    $walk($prop['placeholder'] ?? null, "{$manifest['handle']}.{$key}");
                }
            }
        }

        expect($external)->toBe([]);
    });
});
