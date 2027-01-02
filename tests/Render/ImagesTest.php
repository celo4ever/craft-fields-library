<?php

use celo4ever\fieldslibrary\render\CraftCollaborators;
use celo4ever\fieldslibrary\render\PartialRenderer;
use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\render\views\BackgroundView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once __DIR__ . '/support.php';

// Image delivery (docs/specs/PERFORMANCE.md, Images): an image Craft transforms takes a srcset of the width ladder and a
// 1024 px src; every <img> loads by where it sits in the page and takes the sizes of its slot (SlotWidthsTest), its
// srcset cut to its widest slot. An entry background its holder covers or contains once is such an <img>, in the
// holder's background layer; any other CSS background takes one URL.

// Pre:  $calls, when given, collects every [asset URL, width] asked
// Post: returns transforms like CraftCollaborators::imageTransforms(), a WebP URL per width: '<url>@<width>.webp'
function fl_im_transforms(?array &$calls = null): Closure
{
    return static function (object $asset, int $width) use (&$calls): string {
        $calls[] = [$asset->getUrl(), $width];

        return $asset->getUrl() . "@{$width}.webp";
    };
}

// Pre:  none
// Post: returns a Craft-like asset of $url, $width × $height, of $mime (kind 'image' unless $kind says)
function fl_im_asset(string $url, ?int $width = 3000, ?int $height = 2000, string $mime = 'image/jpeg', string $kind = 'image'): FakeAsset
{
    return new FakeAsset($url, 'Alt', null, $width, $height, $kind, $mime);
}

// Pre:  none
// Post: returns a hero block of the split preset (its visual shown) whose visual is $image
function fl_im_hero(FakeAsset $image): FakeElement
{
    return fl_rd_hero_block(background: ['fl_image_video' => new FakeQuery([])], fields: ['fl_hero_dropdown' => 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7', 'fl_image_video' => new FakeQuery([$image])]);
}

// Pre:  $modules are module blocks
// Post: returns a Section block (vertical-none, no background) holding $modules
function fl_im_section(array $modules): FakeElement
{
    return new FakeElement(7000, 'fl_section_module', [
        'fl_section_dropdown' => 'd7051dff-9322-42c1-bd3e-67191b4c36d1',
        'fl_modules_engine' => new FakeQuery($modules),
        'fl_assets_content' => fl_rd_block(['fl_background_content' => fl_rd_block(['fl_image_video' => new FakeQuery([])])]),
    ]);
}

// Pre:  $background is the Section's background asset; $modules its module blocks
// Post: returns a Section block (vertical-none) of id $id with $background, holding $modules
function fl_im_bg_section(FakeAsset $background, int $id = 7100, array $modules = []): FakeElement
{
    return new FakeElement($id, 'fl_section_module', [
        'fl_section_dropdown' => 'd7051dff-9322-42c1-bd3e-67191b4c36d1',
        'fl_modules_engine' => new FakeQuery($modules),
        'fl_assets_content' => fl_rd_block(['fl_background_content' => fl_rd_block(['fl_image_video' => new FakeQuery([$background])])]),
    ]);
}

// Pre:  $nodes maps node ids to settings merged over vertical-none's (a null value removes one); $options the harness's
// Post: returns that Section rendered on the site with /uploads/bg.jpg, 3000 × 2000, as its background
function fl_im_bg(array $nodes = [], array $options = []): DOMXPath
{
    $h = RenderHarness::make(['imageTransforms' => fl_im_transforms()] + $options);
    $preset = $h->presets->byHandle('section', 'vertical-none');
    $prune = static function (array $value) use (&$prune): array {
        return array_map(static fn (mixed $v): mixed => is_array($v) ? $prune($v) : $v, array_filter($value, static fn (mixed $v): bool => $v !== null));
    };
    $settings = $prune(array_replace_recursive($preset->settings, ['nodes' => $nodes]));

    return fl_rd_dom((string) $h->engine->renderPreset('section', $preset, ['mode' => 'site', 'source' => fl_im_bg_section(fl_im_asset('/uploads/bg.jpg')), 'settings' => $settings]));
}

// Pre:  $type and $presetField are a carousel component's entry type and preset field; $slides its slide assets
// Post: returns a carousel block of that type on its default preset holding $slides, with no heading or buttons
function fl_im_carousel(string $type, string $presetField, array $slides): FakeElement
{
    return new FakeElement(7200, $type, [
        $presetField => null,
        'fl_titles' => fl_rd_block(['fl_link_collection' => new FakeQuery([])]),
        'fl_image_multiple' => new FakeQuery($slides),
    ]);
}

// Pre:  $html is rendered markup
// Post: returns asset URL => the loading attributes of its <img> (srcset, sizes, loading, fetchpriority,
//       decoding; a missing one null), keyed by the asset URL its src starts with
function fl_im_imgs(string $html): array
{
    $out = [];
    foreach (fl_rd_dom($html)->query('//img') as $img) {
        $attrs = [];
        foreach (['src', 'srcset', 'sizes', 'loading', 'fetchpriority', 'decoding'] as $name) {
            $attrs[$name] = $img->hasAttribute($name) ? $img->getAttribute($name) : null;
        }
        $out[(string) strtok($attrs['src'], '@')] = $attrs;
    }

    return $out;
}

describe('the width ladder', function () {
    it('steps up to the image\'s own width, capped at the widest step, a step close below it giving way to it', function (int $width, array $widths) {
        expect(AssetView::widths($width))->toBe($widths);
    })->with([
        'narrower than every step' => [300, [300]],
        'the first step' => [480, [480]],
        'just past the first step, which gives way' => [500, [500]],
        'between steps' => [900, [480, 768, 900]],
        'on the src step' => [1024, [480, 768, 1024]],
        'past the src step' => [1300, [480, 768, 1024, 1300]],
        'a step' => [2560, [480, 768, 1024, 1440, 1920, 2560]],
        'past a step by under a tenth, which gives way' => [2604, [480, 768, 1024, 1440, 1920, 2604]],
        'past a step by a tenth or more' => [3200, [480, 768, 1024, 1440, 1920, 2560, 2880, 3200]],
        'the widest step' => [3840, [480, 768, 1024, 1440, 1920, 2560, 2880, 3840]],
        'wider than every step' => [5920, [480, 768, 1024, 1440, 1920, 2560, 2880, 3840]],
    ]);

    it('ends at the first width that fills the image\'s widest slot on a 2x screen', function (int $width, float $slot, array $widths) {
        expect(AssetView::widths($width, $slot))->toBe($widths);
    })->with([
        'a 400 px card' => [3000, 400.0, [480, 768, 1024]],
        'a slot on a step' => [3000, 512.0, [480, 768, 1024]],
        'a small icon' => [3000, 48.0, [480]],
        'a slot its own width fills' => [900, 400.0, [480, 768, 900]],
        'a slot wider than the image' => [3000, 2000.0, [480, 768, 1024, 1440, 1920, 2560, 3000]],
    ]);

    it('asks Craft for the width and the quality alone, as WebP when the image driver writes it and in the image\'s format when not', function () {
        expect(CraftCollaborators::imageTransform(768, true, 95))->toBe(['width' => 768, 'quality' => 95, 'format' => 'webp'])
            ->and(CraftCollaborators::imageTransform(768, false, 98))->toBe(['width' => 768, 'quality' => 98]);
    });

    it('encodes a photo, a JPEG, at 95 and any other image at 98, the lowest qualities that keep each class over SSIMULACRA2 85', function (?string $mime, int $quality) {
        expect(AssetView::quality($mime))->toBe($quality);
    })->with([
        'a JPEG' => ['image/jpeg', 95],
        'a PNG' => ['image/png', 98],
        'a WebP' => ['image/webp', 98],
        'an AVIF' => ['image/avif', 98],
        'no type' => [null, 98],
    ]);
});

describe('an image asset', function () {
    it('takes a srcset of its ladder, the 1024 step as src and its widest step as a background', function () {
        $view = AssetView::fromElement(fl_im_asset('/uploads/hero.png', mime: 'image/png'), null, fl_im_transforms());

        expect($view->srcset())->toBe('/uploads/hero.png@480.webp 480w, /uploads/hero.png@768.webp 768w, /uploads/hero.png@1024.webp 1024w, /uploads/hero.png@1440.webp 1440w, /uploads/hero.png@1920.webp 1920w, /uploads/hero.png@2560.webp 2560w, /uploads/hero.png@3000.webp 3000w')
            ->and($view->src())->toBe('/uploads/hero.png@1024.webp')
            ->and($view->backgroundUrl())->toBe('/uploads/hero.png@3000.webp')
            ->and($view->url)->toBe('/uploads/hero.png');
    });

    it('takes the srcset and src of its slot\'s ladder when the <img> has one', function () {
        $view = AssetView::fromElement(fl_im_asset('/uploads/card.jpg'), null, fl_im_transforms());

        expect([$view->srcset(200.0), $view->src(200.0)])->toBe(['/uploads/card.jpg@480.webp 480w', '/uploads/card.jpg@480.webp'])
            ->and($view->src(400.0))->toBe('/uploads/card.jpg@1024.webp');
    });

    it('keeps its own width as its widest entry when narrower than the src step', function () {
        $mid = AssetView::fromElement(fl_im_asset('/uploads/mid.jpg', 900, 600), null, fl_im_transforms());
        $small = AssetView::fromElement(fl_im_asset('/uploads/small.jpg', 300, 200), null, fl_im_transforms());

        expect([$mid->srcset(), $mid->src(), $mid->backgroundUrl()])->toBe(['/uploads/mid.jpg@480.webp 480w, /uploads/mid.jpg@768.webp 768w, /uploads/mid.jpg@900.webp 900w', '/uploads/mid.jpg@900.webp', '/uploads/mid.jpg@900.webp'])
            ->and([$small->srcset(), $small->src(), $small->backgroundUrl()])->toBe(['/uploads/small.jpg@300.webp 300w', '/uploads/small.jpg@300.webp', '/uploads/small.jpg@300.webp']);
    });

    it('asks each width once, and a background only its widest', function () {
        $calls = [];
        $view = AssetView::fromElement(fl_im_asset('/uploads/a.jpg'), null, fl_im_transforms($calls));
        $view->backgroundUrl();
        $afterBackground = $calls;
        $view->srcset();
        $view->src();
        $view->srcset();

        expect($afterBackground)->toBe([['/uploads/a.jpg', 3000]])
            ->and(array_column($calls, 1))->toBe([3000, 480, 768, 1024, 1440, 1920, 2560]);
    });

    it('leaves an SVG, a GIF, a video and an image without a width as they are, never asking for a transform', function (FakeAsset $asset) {
        $calls = [];
        $view = AssetView::fromElement($asset, null, fl_im_transforms($calls));

        expect([$view->srcset(), $view->src(), $view->backgroundUrl()])->toBe([null, $asset->getUrl(), $asset->getUrl()])
            ->and($calls)->toBe([]);
    })->with([
        'SVG' => [fl_im_asset('/uploads/logo.svg', 240, 80, 'image/svg+xml')],
        'GIF' => [fl_im_asset('/uploads/loop.gif', 800, 600, 'image/gif')],
        'video' => [fl_im_asset('/uploads/loop.mp4', 1920, 1080, 'video/mp4', 'video')],
        'no width' => [fl_im_asset('/uploads/a.jpg', null, null)],
    ]);

    it('is delivered as it is when Craft gives no transform URL, asking once', function () {
        $calls = 0;
        $view = AssetView::fromElement(fl_im_asset('/uploads/a.heic', mime: 'image/heic'), null, static function () use (&$calls): ?string {
            $calls++;

            return null;
        });

        expect([$view->srcset(), $view->src()])->toBe([null, '/uploads/a.heic'])
            ->and($calls)->toBe(1)
            ->and($view->backgroundUrl())->toBe('/uploads/a.heic');
    });

    it('has no transform as a placeholder, the neutral stand-in or a view without an element', function () {
        foreach ([AssetView::fromPlaceholder(['url' => '/p.jpg', 'width' => 2000, 'height' => 1000]), AssetView::neutral(), new AssetView('/samples/a.png', null, 2000, 1000)] as $view) {
            expect([$view->srcset(), $view->src(), $view->backgroundUrl()])->toBe([null, $view->url, $view->url]);
        }
    });
});

describe('an entry or preset background image', function () {
    it('is one URL, its ladder\'s widest entry, through --fl-bg and its binding', function () {
        $bg = new BackgroundView(AssetView::fromElement(fl_im_asset('/uploads/bg.jpg', 1600, 900), null, fl_im_transforms()), 'bg-[image:var(--fl-bg)]');

        expect($bg->cssVars())->toBe("--fl-bg:url('/uploads/bg.jpg@1600.webp')")
            ->and($bg->binding())->toBe('bg-[image:var(--fl-bg)]');
    });

    it('reaches the site through the block background, read with the reader\'s transforms', function () {
        $block = fl_rd_hero_block(background: ['fl_image_video' => new FakeQuery([fl_im_asset('/uploads/bg.jpg', 1600, 900)])], fields: ['fl_hero_dropdown' => '88dd1d99-290b-4047-9a83-bd755bce7b5e']);
        $hero = fl_rd_dom((string) RenderHarness::make(['imageTransforms' => fl_im_transforms()])->engine->renderBlock($block));
        $repeating = fl_rd_dom((string) RenderHarness::make(['imageTransforms' => fl_im_transforms()])->engine->renderBlock($block, ['settings' => array_replace_recursive(ShippedPresetSource::shipped()->byUid('88dd1d99-290b-4047-9a83-bd755bce7b5e')->settings, ['nodes' => ['section' => ['style' => ['bgRepeat' => 'repeat']]]])]));
        $root = $repeating->query('/html/body/div[@id="r"]/div')->item(0);

        expect($hero->query('/html/body/div[@id="r"]/div/img')->item(0)?->getAttribute('srcset'))->toStartWith('/uploads/bg.jpg@480.webp 480w,')
            ->and($root->getAttribute('style'))->toBe("--fl-bg:url('/uploads/bg.jpg@1600.webp')")
            ->and(explode(' ', $root->getAttribute('class')))->toContain('bg-[image:var(--fl-bg)]', 'bg-cover');
    });

    it('is drawn as an <img> in its holder\'s background layer where the holder covers its box with it once, with a srcset, its slot\'s sizes and the holder\'s fit, position and corners, and no --fl-bg', function () {
        $x = fl_im_bg();
        $section = $x->query('/html/body/div[@id="r"]/section')->item(0);
        $img = $section->firstChild;

        // The layer covers the Section's box, whose height its content sets: a cover of the viewport's height at most,
        // never less than the screen's width, so its srcset is the whole ladder.
        expect($section->hasAttribute('style'))->toBeFalse()
            ->and($section->getAttribute('class'))->not->toContain('bg-[image:var(--fl-bg)]')
            ->and($img->nodeName)->toBe('img')
            ->and(explode(' ', $img->getAttribute('class')))->toEqualCanonicalizing(['pointer-events-none', 'absolute', 'inset-0', '-z-10', 'size-full', 'object-cover', 'object-center', 'rounded-[inherit]'])
            ->and($img->getAttribute('src'))->toBe('/uploads/bg.jpg@1024.webp')
            ->and($img->getAttribute('srcset'))->toBe('/uploads/bg.jpg@480.webp 480w, /uploads/bg.jpg@768.webp 768w, /uploads/bg.jpg@1024.webp 1024w, /uploads/bg.jpg@1440.webp 1440w, /uploads/bg.jpg@1920.webp 1920w, /uploads/bg.jpg@2560.webp 2560w, /uploads/bg.jpg@3000.webp 3000w')
            ->and($img->getAttribute('sizes'))->toBe('(max-aspect-ratio: 3/2) 150vh, 100vw')
            ->and([$img->getAttribute('alt'), $img->getAttribute('decoding')])->toBe(['', 'async'])
            ->and([$img->hasAttribute('alt'), $img->hasAttribute('width'), $img->hasAttribute('height')])->toBe([true, false, false]);
    });

    it('carries its file\'s ratio for the runtime where its sizes reckon a cover from the viewport\'s height, and no other image does (HOOKS.md §24)', function () {
        $h = RenderHarness::make(['imageTransforms' => fl_im_transforms()]);
        $preset = $h->presets->byHandle('hero', 'split');
        // Pre:  $style is the split hero's image's style, in a flex column of its content, a column on phones and a row
        //       from lg (SlotWidthsTest's covering image of an unknown height)
        // Post: returns the image fragment's <img> of a 3000 × 2000 photo under it
        $image = static function (array $style) use ($h, $preset): DOMElement {
            $settings = $preset->settings;
            $settings['nodes'] = [
                'section' => ['style' => ['imageWidth' => 'full']],
                'content' => ['style' => ['imageWidth' => 'full', 'maxWidth' => 'section', 'paddingX' => 'section', 'containerDisplay' => 'flex', 'flexDirection' => ['base' => 'column', 'lg' => 'row']]],
                'imageCol' => ['style' => ['imageWidth' => 'full', 'containerDisplay' => 'flex']],
                'image' => ['style' => $style],
            ];
            $vars = $h->engine->context('hero', $preset, ['mode' => 'site', 'settings' => $settings])['vars'];

            return fl_rd_dom($h->templates->render('_fl/_fragments/image.twig', ['c' => $vars['c'], 'fl' => $vars['fl'], 'id' => 'image', 'asset' => AssetView::fromElement(fl_im_asset('/uploads/photo.jpg'), null, fl_im_transforms())]))->query('//img')->item(0);
        };
        $band = fl_im_bg()->query('//section/img')->item(0);
        $contained = fl_im_bg(['section' => ['style' => ['bgSize' => 'contain']]])->query('//section/img')->item(0);

        expect($band->getAttribute('data-fl-cover-ratio'))->toBe('1.5')
            ->and($image(['imageWidth' => '1/2', 'objectFit' => 'cover'])->getAttribute('data-fl-cover-ratio'))->toBe('1.5')
            ->and($contained->hasAttribute('data-fl-cover-ratio'))->toBeFalse()
            ->and($image(['imageWidth' => 'full', 'imageHeight' => '453px', 'objectFit' => 'cover'])->hasAttribute('data-fl-cover-ratio'))->toBeFalse();
    });

    it('takes its holder\'s Image size and Image position on each breakpoint in place of its own fit, top-left where the holder gives none', function () {
        $responsive = fl_im_bg(['section' => ['style' => ['bgSize' => ['base' => 'cover', 'md' => 'contain'], 'bgPosition' => ['base' => 'top', 'lg' => 'bottom-right']]], 'bgVideo' => ['style' => ['objectFit' => 'contain']]]);
        $unset = fl_im_bg(['section' => ['style' => ['bgPosition' => null]]]);
        $classes = static fn (DOMXPath $x): array => explode(' ', (string) $x->query('//section/img')->item(0)?->getAttribute('class'));

        expect($classes($responsive))->toContain('object-cover', 'md:object-contain', 'object-top', 'lg:object-right-bottom', 'rounded-[inherit]')
            ->and($classes($responsive))->not->toContain('object-contain')
            ->and($classes($unset))->toContain('object-cover', 'object-left-top')
            ->and($classes($unset))->not->toContain('object-center');
    });

    it('rounds its <img> as its holder\'s padding box where the holder has a border: each corner\'s radius less the border\'s width, on each breakpoint', function () {
        $classes = static fn (DOMXPath $x): array => explode(' ', (string) $x->query('//section/img')->item(0)?->getAttribute('class'));
        $card = $classes(fl_im_bg(['section' => ['style' => ['borderRadius' => 'lg', 'borderWidth' => 'thin']]]));
        $responsive = $classes(fl_im_bg(['section' => ['style' => ['borderRadius' => ['base' => 'lg', 'md' => '20px'], 'borderRadiusTopLeft' => ['lg' => 'none'], 'borderWidth' => ['base' => 'thin', 'md' => 'medium']]]]));

        // The <img> fills the padding box, whose corners are the border box's less the border: rounded as the border box,
        // it would leave the holder's own fill showing inside the border at each corner.
        expect($card)->toContain('rounded-tl-[calc(var(--fl-radius-lg)_-_1px)]', 'rounded-tr-[calc(var(--fl-radius-lg)_-_1px)]', 'rounded-br-[calc(var(--fl-radius-lg)_-_1px)]', 'rounded-bl-[calc(var(--fl-radius-lg)_-_1px)]')
            ->and($card)->not->toContain('rounded-[inherit]')
            ->and($responsive)->toContain('rounded-tl-[calc(var(--fl-radius-lg)_-_1px)]', 'md:rounded-tl-[calc(20px_-_2px)]', 'md:rounded-br-[calc(20px_-_2px)]', 'lg:rounded-tl-none', 'lg:rounded-tr-[calc(20px_-_2px)]');
    });

    it('stays its holder\'s CSS background, --fl-bg, where the holder does not draw it once over its whole box', function (array $nodes) {
        $x = fl_im_bg($nodes);
        $section = $x->query('/html/body/div[@id="r"]/section')->item(0);

        expect($section->getAttribute('style'))->toContain("--fl-bg:url('/uploads/bg.jpg@3000.webp')")
            ->and(explode(' ', $section->getAttribute('class')))->toContain('bg-[image:var(--fl-bg)]')
            ->and($x->query('//img')->length)->toBe(0);
    })->with([
        'a repeat' => [['section' => ['style' => ['bgRepeat' => 'repeat']]]],
        'an auto size' => [['section' => ['style' => ['bgSize' => 'auto']]]],
        'an auto size on one breakpoint' => [['section' => ['style' => ['bgSize' => ['base' => 'cover', 'lg' => 'auto']]]]],
        'a tile size' => [['section' => ['style' => ['bgSize' => ['base' => 'cover', 'md' => '40px']]]]],
        'no size, which is auto' => [['section' => ['style' => ['bgSize' => null]]]],
        'a holder that is no stacking context' => [['section' => ['style' => ['isolation' => null]]]],
        'a holder the layer cannot be placed in' => [['section' => ['style' => ['position' => ['base' => 'relative', 'md' => 'static']]]]],
        'a background image of the holder\'s own' => [['section' => ['bg' => ['image' => 'own-image', 'hover' => null]]]],
        'free classes on the holder' => [['section' => ['extra' => 'bg-fixed']]],
        'free classes on the layer' => [['bgVideo' => ['extra' => 'opacity-50']]],
        'a layer hidden on some breakpoint' => [['bgVideo' => ['style' => ['visibility' => ['base' => 'hidden', 'md' => 'visible']]]]],
        'a layer in the flow' => [['bgVideo' => ['style' => ['position' => null]]]],
        'a layer inset on some breakpoint' => [['bgVideo' => ['style' => ['insetAll' => ['base' => '0', 'lg' => '1/4']]]]],
        'a layer not the size of its box' => [['bgVideo' => ['style' => ['size' => null]]]],
        'a layer over the content' => [['bgVideo' => ['style' => ['zIndex' => '0']]]],
        'a border that differs by side' => [['section' => ['style' => ['borderRadius' => 'lg', 'borderWidth' => 'thin', 'borderWidthTop' => 'medium']]]],
        'a corner its holder inherits, with a border' => [['section' => ['style' => ['borderRadius' => 'inherit', 'borderWidth' => 'thin']]]],
    ]);

    it('stays a CSS background in a template, or a background fragment, the site overrides', function (string $template) {
        $x = fl_im_bg(options: ['overridden' => static fn (string $name): bool => $name === $template]);

        expect($x->query('//section')->item(0)?->getAttribute('style'))->toBe("--fl-bg:url('/uploads/bg.jpg@3000.webp')")
            ->and($x->query('//img')->length)->toBe(0);
    })->with(['_fl/section/templates/default.twig', '_fl/_fragments/background-video.twig']);

    it('loads as any image where it sits: the first block\'s first and eagerly, ahead of the images it holds, a later block\'s lazily', function () {
        $engine = RenderHarness::make(['imageTransforms' => fl_im_transforms()])->engine;
        $page = fl_im_imgs((string) $engine->renderBlocks(new FakeQuery([
            fl_im_bg_section(fl_im_asset('/uploads/first.jpg'), 7100, [fl_im_hero(fl_im_asset('/uploads/hero.jpg'))]),
            fl_im_bg_section(fl_im_asset('/uploads/second.jpg'), 7101),
        ])));
        $loading = static fn (array $img): array => [$img['loading'], $img['fetchpriority'], $img['decoding']];

        expect(array_keys($page))->toBe(['/uploads/first.jpg', '/uploads/hero.jpg', '/uploads/second.jpg'])
            ->and($loading($page['/uploads/first.jpg']))->toBe([null, 'high', 'async'])
            ->and($loading($page['/uploads/hero.jpg']))->toBe([null, null, 'async'])
            ->and($loading($page['/uploads/second.jpg']))->toBe(['lazy', null, 'async']);
    });

    it('leaves a video background as it was: a loop in the layer, with no <img> and no --fl-bg', function () {
        $engine = RenderHarness::make(['imageTransforms' => fl_im_transforms()])->engine;
        $x = fl_rd_dom((string) $engine->renderBlock(fl_im_bg_section(fl_im_asset('/uploads/loop.mp4', 1920, 1080, 'video/mp4', 'video'))));
        $section = $x->query('/html/body/div[@id="r"]/section')->item(0);
        $video = $section->firstChild;

        expect($video->nodeName)->toBe('video')
            ->and($video->getAttribute('data-fl-video-src'))->toBe('/uploads/loop.mp4')
            ->and(explode(' ', $video->getAttribute('class')))->toEqualCanonicalizing(['pointer-events-none', 'absolute', 'inset-0', '-z-10', 'size-full', 'object-cover'])
            ->and($section->hasAttribute('style'))->toBeFalse()
            ->and($x->query('//img')->length)->toBe(0);
    });

    it('sets a node\'s bg.image to its asset\'s widest entry', function () {
        $assets = new ArrayAssetSource(['bg-uid' => AssetView::fromElement(fl_im_asset('/uploads/node.jpg'), null, fl_im_transforms())]);
        $html = (string) RenderHarness::make(['assets' => $assets])->engine->renderPreset('section', null, ['mode' => 'site', 'settings' => ['nodes' => ['content' => ['bg' => ['image' => 'bg-uid']]]]]);
        $content = fl_rd_dom($html)->query('//section/div[@style]')->item(0);

        expect($content->getAttribute('style'))->toBe("--fl-bg:url('/uploads/node.jpg@3000.webp')");
    });

    it('marks a node whose own background image resolves data-fl-media, and not one whose image is gone', function () {
        $assets = new ArrayAssetSource(['bg-uid' => AssetView::fromElement(fl_im_asset('/uploads/node.jpg'), null, fl_im_transforms())]);
        $render = static fn (string $uid): DOMXPath => fl_rd_dom((string) RenderHarness::make(['assets' => $assets])->engine->renderPreset('section', null, ['mode' => 'site', 'settings' => ['nodes' => ['content' => ['bg' => ['image' => $uid]]]]]));

        expect($render('bg-uid')->query('//section/div[@data-fl-media="image"][@style]')->length)->toBe(1)
            ->and($render('bg-uid')->query('//*[@data-fl-media]')->length)->toBe(1)
            ->and($render('gone-uid')->query('//*[@data-fl-media]')->length)->toBe(0);
    });
});

describe('the image fragment', function () {
    it('renders a transformed image with its srcset, its src and async decoding, its own size kept', function () {
        $h = RenderHarness::make();
        $vars = $h->engine->context('hero', $h->presets->byHandle('hero', 'split'), ['mode' => 'site'])['vars'];
        $img = fl_rd_dom($h->templates->render('_fl/_fragments/image.twig', ['c' => $vars['c'], 'fl' => $vars['fl'], 'id' => 'image', 'asset' => AssetView::fromElement(fl_im_asset('/uploads/a.jpg', 1300, 800), null, fl_im_transforms())]))->query('//img')->item(0);

        expect($img->getAttribute('src'))->toBe('/uploads/a.jpg@1024.webp')
            ->and($img->getAttribute('srcset'))->toBe('/uploads/a.jpg@480.webp 480w, /uploads/a.jpg@768.webp 768w, /uploads/a.jpg@1024.webp 1024w, /uploads/a.jpg@1300.webp 1300w')
            ->and([$img->getAttribute('width'), $img->getAttribute('height')])->toBe(['1300', '800'])
            ->and($img->getAttribute('decoding'))->toBe('async');
    });

    it('loads by where the image sits: the first block eager, its first image first; globals eager; later blocks lazy', function () {
        $globals = [
            'fl_company' => new FakeElement(1, null, ['name' => 'Estudio Vela', 'fl_logo' => new FakeQuery([fl_im_asset('/uploads/logo.png', 400, 100, 'image/png')])]),
            'fl_global_nav' => new FakeElement(865, null, []),
            'fl_footer' => new FakeElement(866, null, []),
        ];
        $engine = RenderHarness::make(['globals' => $globals, 'imageTransforms' => fl_im_transforms()])->engine;
        $nav = fl_im_imgs((string) $engine->renderGlobal('nav'));
        $page = fl_im_imgs((string) $engine->renderBlocks(new FakeQuery([
            fl_im_section([fl_im_hero(fl_im_asset('/uploads/first.jpg')), fl_im_hero(fl_im_asset('/uploads/second.jpg'))]),
            fl_im_hero(fl_im_asset('/uploads/third.jpg')),
            fl_im_section([fl_im_hero(fl_im_asset('/uploads/fourth.jpg'))]),
        ])));
        $footer = fl_im_imgs((string) $engine->renderGlobal('footer'));
        $loading = static fn (array $img): array => [$img['loading'], $img['fetchpriority'], $img['decoding']];

        expect(array_keys($page))->toBe(['/uploads/first.jpg', '/uploads/second.jpg', '/uploads/third.jpg', '/uploads/fourth.jpg'])
            ->and($loading($nav['/uploads/logo.png']))->toBe([null, null, 'async'])
            ->and($loading($page['/uploads/first.jpg']))->toBe([null, 'high', 'async'])
            ->and($loading($page['/uploads/second.jpg']))->toBe([null, null, 'async'])
            ->and($loading($page['/uploads/third.jpg']))->toBe(['lazy', null, 'async'])
            ->and($loading($page['/uploads/fourth.jpg']))->toBe(['lazy', null, 'async'])
            ->and($loading($footer['/uploads/logo.png']))->toBe([null, null, 'async'])
            ->and($page['/uploads/first.jpg']['srcset'])->toStartWith('/uploads/first.jpg@480.webp 480w,')
            ->and($nav['/uploads/logo.png']['srcset'])->toBe('/uploads/logo.png@400.webp 400w');
    });

    it('takes the sizes of its slot, never auto, and ends its srcset at the width that fills its widest slot on a 2x screen', function () {
        $globals = ['fl_company' => new FakeElement(1, null, ['name' => 'Estudio Vela', 'fl_logo' => new FakeQuery([fl_im_asset('/uploads/logo.png', 2000, 500, 'image/png')])]), 'fl_global_nav' => new FakeElement(865, null, [])];
        $engine = RenderHarness::make(['globals' => $globals, 'imageTransforms' => fl_im_transforms()])->engine;
        $hero = fl_im_imgs((string) $engine->renderBlocks(new FakeQuery([fl_im_hero(fl_im_asset('/uploads/hero.jpg'))])))['/uploads/hero.jpg'];
        $logo = fl_im_imgs((string) $engine->renderGlobal('nav'))['/uploads/logo.png'];
        $h = RenderHarness::make(['imageTransforms' => fl_im_transforms()]);
        $vars = $h->engine->context('hero', $h->presets->byHandle('hero', 'split'), ['mode' => 'site'])['vars'];
        $bare = fl_rd_dom($h->templates->render('_fl/_fragments/image.twig', ['fl' => $vars['fl'], 'asset' => AssetView::fromElement(fl_im_asset('/uploads/bare.jpg'), null, fl_im_transforms())]))->query('//img')->item(0);

        // The split hero's image: the content (1280 - 48 px) on phones and tablets, a third of it from lg; 976 px at
        // most, at 64rem, so its srcset ends at 2560, the first width over 2 × 976. The logo: 48 px high, 192 px wide.
        expect([$hero['sizes'], $hero['srcset']])->toBe(['(min-width: 80rem) 411px, (min-width: 64rem) calc(33.34vw - 16px), calc(100vw - 48px)', '/uploads/hero.jpg@480.webp 480w, /uploads/hero.jpg@768.webp 768w, /uploads/hero.jpg@1024.webp 1024w, /uploads/hero.jpg@1440.webp 1440w, /uploads/hero.jpg@1920.webp 1920w, /uploads/hero.jpg@2560.webp 2560w'])
            ->and([$logo['sizes'], $logo['srcset'], $logo['src']])->toBe(['12rem', '/uploads/logo.png@480.webp 480w', '/uploads/logo.png@480.webp'])
            ->and([$bare->getAttribute('sizes'), substr_count($bare->getAttribute('srcset'), 'w,') + 1])->toBe(['100vw', 7]);
    });

    it('leaves a popup out of the page\'s image order: its images lazy, the first block\'s priority to the next one (docs/specs/POPUPS.md)', function () {
        $engine = RenderHarness::make(['imageTransforms' => fl_im_transforms()])->engine;
        $popup = new FakeElement(7001, 'fl_section_module', [
            'fl_section_dropdown' => '4faed18a-ec2f-4ed1-b75a-da592f1859cf',
            'fl_modules_engine' => new FakeQuery([fl_im_hero(fl_im_asset('/uploads/popup.jpg'))]),
            'fl_assets_content' => fl_rd_block(['fl_background_content' => fl_rd_block(['fl_image_video' => new FakeQuery([])])]),
        ]);
        $page = fl_im_imgs((string) $engine->renderBlocks(new FakeQuery([$popup, fl_im_section([fl_im_hero(fl_im_asset('/uploads/first.jpg'))]), fl_im_hero(fl_im_asset('/uploads/second.jpg'))])));
        $loading = static fn (array $img): array => [$img['loading'], $img['fetchpriority']];

        expect($loading($page['/uploads/popup.jpg']))->toBe(['lazy', null])
            ->and($loading($page['/uploads/first.jpg']))->toBe([null, 'high'])
            ->and($loading($page['/uploads/second.jpg']))->toBe(['lazy', null]);
    });

    it('loads an image its design hides on some breakpoint lazily, and gives the priority to the next one', function () {
        $h = RenderHarness::make(['imageTransforms' => fl_im_transforms()]);
        $split = $h->presets->byUid('de2cb205-d3a0-4dca-8ebd-d0872887cdf7');
        $render = static fn (FakeElement $block, array $visibility, string $node): array => fl_im_imgs((string) $h->engine->renderPreset('hero', $split, ['mode' => 'site', 'source' => $block, 'settings' => array_replace_recursive($split->settings, ['nodes' => [$node => ['style' => ['visibility' => $visibility]]]])]));
        $phones = $render(fl_im_hero(fl_im_asset('/uploads/desktop.jpg')), ['base' => 'hidden', 'md' => 'visible'], 'image');
        $column = $render(fl_im_hero(fl_im_asset('/uploads/column.jpg')), ['lg' => 'hidden'], 'imageCol');
        $shown = $render(fl_im_hero(fl_im_asset('/uploads/shown.jpg')), ['base' => 'visible'], 'image');

        // A browser downloads an eager image even where it is display:none; a lazy one only where it shows.
        expect([$phones['/uploads/desktop.jpg']['loading'], $phones['/uploads/desktop.jpg']['fetchpriority']])->toBe(['lazy', null])
            ->and([$column['/uploads/column.jpg']['loading'], $column['/uploads/column.jpg']['fetchpriority']])->toBe(['lazy', null])
            ->and([$shown['/uploads/shown.jpg']['loading'], $shown['/uploads/shown.jpg']['fetchpriority']])->toBe([null, 'high']);
    });

    it('counts a block that renders through its partial as a page block: the hero after it loads its image lazily', function () {
        $partials = new class () implements PartialRenderer {
            public function render(object $element): ?string
            {
                return '<aside>A note</aside>';
            }
        };
        $engine = RenderHarness::make(['imageTransforms' => fl_im_transforms(), 'partials' => $partials])->engine;
        $page = fl_im_imgs((string) $engine->renderBlocks([new FakeElement(1, 'custom_note'), fl_im_hero(fl_im_asset('/uploads/after.jpg'))]));

        expect([$page['/uploads/after.jpg']['loading'], $page['/uploads/after.jpg']['fetchpriority']])->toBe(['lazy', null]);
    });

    it('gives one priority per request: a later block of another call and a single render after the page take none', function () {
        $engine = RenderHarness::make(['imageTransforms' => fl_im_transforms()])->engine;
        $first = fl_im_imgs((string) $engine->renderBlocks([fl_im_hero(fl_im_asset('/uploads/first.jpg'))]));
        $again = fl_im_imgs((string) $engine->renderBlocks([fl_im_hero(fl_im_asset('/uploads/again.jpg'))]));
        $single = fl_im_imgs((string) $engine->renderBlock(fl_im_hero(fl_im_asset('/uploads/single.jpg'))));

        expect([$first['/uploads/first.jpg']['loading'], $first['/uploads/first.jpg']['fetchpriority']])->toBe([null, 'high'])
            ->and([$again['/uploads/again.jpg']['loading'], $again['/uploads/again.jpg']['fetchpriority']])->toBe(['lazy', null])
            ->and([$single['/uploads/single.jpg']['loading'], $single['/uploads/single.jpg']['fetchpriority']])->toBe([null, null]);
    });

    it('loads a carousel\'s first slide where it sits, and leaves its others to the runtime: their srcset and src as hooks, nothing fetched with the page', function (string $component, string $type, string $presetField) {
        $engine = RenderHarness::make(['imageTransforms' => fl_im_transforms()])->engine;
        $slides = [fl_im_asset('/uploads/s1.jpg'), fl_im_asset('/uploads/s2.jpg'), fl_im_asset('/uploads/s3.jpg')];
        $attrs = static function (string $html): array {
            $names = ['src', 'srcset', 'sizes', 'loading', 'fetchpriority', 'data-fl-carousel-src', 'data-fl-carousel-srcset'];
            $out = [];
            foreach (fl_rd_dom($html)->query('//img') as $img) {
                $out[] = array_combine($names, array_map(static fn (string $name): ?string => $img->hasAttribute($name) ? $img->getAttribute($name) : null, $names));
            }

            return $out;
        };
        [$first, $second, $third] = $attrs((string) $engine->renderBlocks(new FakeQuery([fl_im_carousel($type, $presetField, $slides)])));
        $below = $attrs((string) RenderHarness::make(['imageTransforms' => fl_im_transforms()])->engine->renderBlocks(new FakeQuery([fl_im_hero(fl_im_asset('/uploads/top.jpg')), fl_im_carousel($type, $presetField, $slides)])));
        $h = RenderHarness::make();
        $preview = $attrs((string) $h->engine->renderPreset($component, $h->presets->defaultFor($component), ['mode' => 'preview']));

        expect([$first['src'], $first['loading'], $first['fetchpriority'], $first['data-fl-carousel-src']])->toBe(['/uploads/s1.jpg@1024.webp', null, 'high', null])
            ->and($first['srcset'])->toStartWith('/uploads/s1.jpg@480.webp 480w,')
            ->and([$second['src'], $second['srcset'], $second['loading'], $second['fetchpriority']])->toBe([null, null, null, null])
            ->and([$second['data-fl-carousel-src'], $second['sizes']])->toBe(['/uploads/s2.jpg@1024.webp', $first['sizes']])
            ->and($second['data-fl-carousel-srcset'])->toBe(str_replace('s1.jpg', 's2.jpg', (string) $first['srcset']))
            ->and($third['data-fl-carousel-src'])->toBe('/uploads/s3.jpg@1024.webp')
            ->and([$below[1]['loading'], $below[1]['fetchpriority'], $below[1]['src']])->toBe(['lazy', null, '/uploads/s1.jpg@1024.webp'])
            ->and([$below[2]['src'], $below[2]['loading'], $below[2]['data-fl-carousel-src']])->toBe([null, null, '/uploads/s2.jpg@1024.webp'])
            ->and(count($preview))->toBeGreaterThan(1)
            ->and(array_map(static fn (array $img): bool => $img['src'] !== null && $img['data-fl-carousel-src'] === null, $preview))->not->toContain(false);
    })->with([
        'a hero carousel' => ['hero-carousel', 'fl_hero_carousel_module', 'fl_hero_carousel_style'],
        'a carousel' => ['carousel', 'fl_carousel_module', 'fl_carousel_style'],
    ]);

    it('renders a single component as a first block, every image eager, its first fetched first', function () {
        $h = RenderHarness::make();
        $html = (string) $h->engine->renderPreset('carousel', $h->presets->byHandle('carousel', 'hero-slide'), ['mode' => 'preview']);
        $imgs = iterator_to_array(fl_rd_dom($html)->query('//img'));

        expect(count($imgs))->toBeGreaterThan(1)
            ->and(array_map(static fn (DOMElement $img): ?string => $img->hasAttribute('loading') ? $img->getAttribute('loading') : null, $imgs))->toBe(array_fill(0, count($imgs), null))
            ->and(array_map(static fn (DOMElement $img): string => $img->getAttribute('fetchpriority'), $imgs))->toBe(['high', ...array_fill(0, count($imgs) - 1, '')])
            ->and(array_filter(array_map(static fn (DOMElement $img): bool => $img->hasAttribute('srcset'), $imgs)))->toBe([]);
    });

    it('keeps an SVG inline and a video a <video>, with no loading attributes, wherever they sit', function () {
        $svg = new FakeAsset('/uploads/x.svg', 'X', null, 24, 24, 'image', 'image/svg+xml');
        $h = RenderHarness::make(['imageTransforms' => fl_im_transforms(), 'svg' => static fn (object $asset): string => '<svg viewBox="0 0 24 24"></svg>']);
        $html = (string) $h->engine->renderBlocks([
            fl_im_hero(fl_im_asset('/uploads/first.jpg')),
            fl_im_hero(fl_im_asset('/uploads/loop.mp4', 1920, 1080, 'video/mp4', 'video')),
            fl_im_hero($svg),
        ]);
        $x = fl_rd_dom($html);
        $video = $x->query('//video')->item(0);

        expect($x->query('//img')->length)->toBe(1)
            ->and($video?->getAttribute('data-fl-video-src'))->toBe('/uploads/loop.mp4')
            ->and(array_map(static fn (string $name): bool => $video->hasAttribute($name), ['srcset', 'loading', 'decoding', 'fetchpriority']))->toBe([false, false, false, false])
            ->and($x->query('//svg')->length)->toBeGreaterThan(0)
            ->and($x->query('//svg[@loading or @decoding or @srcset]')->length)->toBe(0);
    });
});

describe('AssetView filename-title alt filtering', function () {
    it('leaves alt null when ownAlt is empty and title matches the filename stem', function () {
        $asset = new FakeAsset('/uploads/what-youll-get-serviceImageItem2.webp', null, 'What youll get service Image Item2', 1400, 2097);
        $view = AssetView::fromElement($asset);

        expect(AssetView::isFilenameTitle('What youll get service Image Item2', 'what-youll-get-serviceImageItem2.webp'))->toBeTrue()
            ->and($view->alt)->toBeNull()
            ->and($view->title)->toBe('What youll get service Image Item2');
    });

    it('preserves explicit ownAlt and non-filename human titles', function () {
        $withOwnAlt = AssetView::fromElement(new FakeAsset('/uploads/hero.jpg', 'Team collaborating', 'Hero', 1200, 800));
        $withHumanTitle = AssetView::fromElement(new FakeAsset('/uploads/img_0421.jpg', null, 'Barcelona studio', 1200, 800));

        expect($withOwnAlt->alt)->toBe('Team collaborating')
            ->and($withHumanTitle->alt)->toBe('Barcelona studio')
            ->and(AssetView::isFilenameTitle('Barcelona studio', 'img_0421.jpg'))->toBeFalse();
    });

    it('falls back to the link label for an asset logo link when the asset has no explicit alt', function () {
        $logo = new FakeAsset('/uploads/wordmark.svg', null, 'Wordmark', 120, 32, 'image', 'image/svg+xml');
        $h = RenderHarness::make(['svg' => static fn (object $asset): string => '<svg viewBox="0 0 120 32"></svg>']);
        $fl = new \celo4ever\fieldslibrary\twig\FlHelper(static fn () => $h->engine);
        $html = $h->templates->render('_fl/_fragments/link.twig', [
            'c' => null,
            'fl' => $fl,
            'meta' => ['mode' => 'site'],
            'id' => 'logoLink',
            'link' => \celo4ever\fieldslibrary\render\views\LinkView::fromUrl('/'),
            'asset' => AssetView::fromElement($logo, static fn (object $a): string => '<svg viewBox="0 0 120 32"></svg>'),
            'imageId' => 'logo',
            'label' => 'Acme Studio',
        ]);
        $x = fl_rd_dom($html);
        $svg = $x->query('//a[@href="/"]/svg')->item(0);

        expect($svg)->not->toBeNull()
            ->and($svg?->getAttribute('role'))->toBe('img')
            ->and($svg?->getAttribute('aria-label'))->toBe('Acme Studio');
    });
});
