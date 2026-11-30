<?php

use celo4ever\fieldslibrary\animation\Snippet;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\manifest\fragments\ImageFragment;
use celo4ever\fieldslibrary\render\views\AnimationView;
use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

// A block's animation (docs/specs/ANIMATIONS.md): the image fragment draws it in its slot instead of the image, in a
// capsule of its own, with the pause control WCAG 2.2.2 asks for (resources/runtime/HOOKS.md §20).

// Pre:  $label is the scene's description
// Post: returns a stored value: a dot whose --ink the editor gave primary-600
function fl_an_value(string $label = ''): array
{
    return (array) Snippet::value([
        'html' => '<div class="dot"></div>',
        'css' => ':root { --ink: #2E55F5; --soft: #E2E8FF; } .dot { background: var(--ink); animation: pulse 2s infinite; } @keyframes pulse { 50% { opacity: .4; } }',
        'colors' => [['var' => '--ink', 'brand' => 'primary-600']],
        'label' => $label,
    ]);
}

// Pre:  none
// Post: returns the Brand colour lookup of a Brand that holds primary-600
function fl_an_brand_color(): Closure
{
    return static fn (string $slug): ?string => $slug === 'primary-600' ? '--fl-primary-600' : null;
}

// Pre:  $preset is a shipped hero preset handle
// Post: returns [harness, helper, NodeClasses] of that preset in site mode
function fl_an_hero(string $preset = 'split'): array
{
    $h = RenderHarness::make();
    $vars = $h->engine->context('hero', $h->presets->byHandle('hero', $preset), ['mode' => 'site'])['vars'];

    return [$h, $vars['fl'], $vars['c']];
}

// Pre:  $vars hold the fragment's inputs
// Post: returns the image fragment rendered with them, as a DOM
function fl_an_render(array $vars): DOMXPath
{
    [$h, $fl, $c] = fl_an_hero();

    return fl_rd_dom($h->templates->render('_fl/_fragments/image.twig', ['c' => $c, 'fl' => $fl, 'meta' => ['component' => 'hero', 'blockId' => '7', 'mode' => 'site']] + $vars));
}

// Pre:  $trigger is a sceneTrigger value, or null for none
// Post: returns the attributes fl.attrs writes on the scene's capsule and on its card in Features › Illustrated Cards
//       with its scene set to $trigger: [capsule, item]
function fl_an_trigger(?string $trigger): array
{
    $h = RenderHarness::make();
    $preset = $h->presets->byHandle('feature', 'illustrated-cards');
    $settings = $preset->settings;
    if ($trigger !== null) {
        $settings['nodes']['image.animation']['style']['sceneTrigger'] = $trigger;
    }
    $vars = $h->engine->context('feature', $preset->with(['settings' => $settings]), ['mode' => 'site'])['vars'];

    return [(string) $vars['fl']->attrs($vars['c'], 'image.animation'), (string) $vars['fl']->attrs($vars['c'], 'item')];
}

afterEach(fn () => Brand::swap(null));

describe('the image fragment\'s animation slot', function () {
    it('holds the capsule and its pause control, with the control\'s states, where the slot takes an animation', function () {
        $expanded = ImageFragment::expand('image', ['animation' => true] + ImageFragment::params());
        $node = $expanded['nodes'][0];

        expect(array_column($node['children'], 'id'))->toBe(['image.animation', 'image.animation.pause'])
            ->and(array_column($node['children'][1]['children'], 'id'))->toBe(['image.animation.pauseIcon', 'image.animation.playIcon'])
            ->and($node['initial']['style']['position'])->toBe('relative')
            ->and($node['children'][0]['initial']['style'])->toBe(['containerDisplay' => 'flex', 'flexDirection' => 'column', 'justifyContent' => 'center', 'size' => 'full', 'borderRadius' => 'inherit'])
            ->and($node['children'][0]['controls'])->toContain('+sceneTrigger')
            ->and($node['children'][1]['controls'] ?? [])->not->toContain('+sceneTrigger')
            ->and($node['children'][1]['initial']['style'])->toMatchArray(['position' => 'absolute', 'bottom' => '3', 'right' => '3'])
            ->and($expanded['states'])->toBe(['paused' => ['image.animation.pause'], 'inPaused' => ['image.animation.pauseIcon', 'image.animation.playIcon']])
            ->and(ImageFragment::expand('image', ImageFragment::params())['nodes'][0])->not->toHaveKey('children');
    });

    it('keeps a slot\'s video nodes first, then the animation\'s, and both controls\' states', function () {
        $expanded = ImageFragment::expand('image', ['video' => true, 'animation' => true] + ImageFragment::params());

        expect(array_column($expanded['nodes'][0]['children'], 'id'))->toBe(['image.video', 'image.video.pause', 'image.animation', 'image.animation.pause'])
            ->and($expanded['states']['paused'])->toBe(['image.video.pause', 'image.animation.pause']);
    });

    it('draws the scene in a declarative shadow root in the node\'s box, decorative without a description, its pause control waiting for the runtime', function () {
        [, $fl, $c] = fl_an_hero();
        $x = fl_an_render(['id' => 'image', 'asset' => AssetView::fromElement(new FakeAsset('/uploads/hero.jpg', 'Hero', null, 1200, 800)), 'animation' => AnimationView::site(fl_an_value(), fl_an_brand_color())]);
        $box = $x->query('//div[@id="r"]/div')->item(0);
        $host = $x->query('./div[@data-fl-animation]', $box)->item(0);
        $template = $x->query('./template', $host)->item(0);
        $pause = $x->query('./button[@data-fl-animation-control]', $box)->item(0);

        expect($x->query('//img')->length)->toBe(0)
            ->and($box?->getAttribute('class'))->toBe($fl->cls($c, 'image'))
            ->and($host?->getAttribute('class'))->toBe($fl->cls($c, 'image.animation'))
            ->and($host->getAttribute('data-fl-animation'))->toBe('')
            ->and($host->getAttribute('aria-hidden'))->toBe('true')
            ->and($host->hasAttribute('role'))->toBeFalse()
            ->and($template?->getAttribute('shadowrootmode'))->toBe('open')
            ->and($pause?->getAttribute('class'))->toBe($fl->cls($c, 'image.animation.pause'))
            ->and($pause->hasAttribute('hidden'))->toBeTrue()
            ->and($pause->getAttribute('aria-pressed'))->toBe('false')
            ->and($pause->getAttribute('aria-label'))->toBe('Pause animation')
            ->and($x->query('./svg', $pause)->length)->toBe(2);
    });

    it('writes the capsule\'s rules, the scene\'s and the Brand colour over the scene\'s own, then the scene', function () {
        [$h, $fl, $c] = fl_an_hero();
        $html = $h->templates->render('_fl/_fragments/image.twig', ['c' => $c, 'fl' => $fl, 'meta' => null, 'id' => 'image', 'asset' => null, 'animation' => AnimationView::site(fl_an_value(), fl_an_brand_color())]);
        preg_match('#<template shadowrootmode="open"><style>(.*?)</style>(.*?)</template>#s', $html, $m);

        expect($m[1] ?? null)->toStartWith(Snippet::CAPSULE_CSS)
            ->and($m[1])->toContain(".dot { background: var(--ink);")
            ->and($m[1])->toEndWith("@layer fl-capsule {\n.fl-scene { --ink: var(--fl-primary-600) !important; }\n}")
            ->and($m[2] ?? null)->toBe('<div class="fl-scene"><div class="dot"></div></div>');
    });

    it('names the scene by its description', function () {
        $x = fl_an_render(['id' => 'image', 'asset' => null, 'animation' => AnimationView::site(fl_an_value('The palette lights up'), fl_an_brand_color())]);
        $host = $x->query('//div[@data-fl-animation]')->item(0);

        expect($host?->getAttribute('role'))->toBe('img')
            ->and($host->getAttribute('aria-label'))->toBe('The palette lights up')
            ->and($host->hasAttribute('aria-hidden'))->toBeFalse();
    });

    it('draws the image where there is no scene, and ignores a scene where the slot takes none', function () {
        $asset = AssetView::fromElement(new FakeAsset('/uploads/hero.jpg', 'Hero', null, 1200, 800));

        expect(fl_an_render(['id' => 'image', 'asset' => $asset, 'animation' => null])->query('//img')->length)->toBe(1)
            ->and(fl_an_render(['id' => 'heading.chipIcon', 'asset' => $asset, 'animation' => AnimationView::site(fl_an_value(), fl_an_brand_color())])->query('//img | //template')->item(0)?->nodeName)->toBe('img');
    });
});

describe('a block\'s animation', function () {
    it('is read from its Animation field and drawn in the Hero\'s visual, its colours the stored Brand\'s', function () {
        Brand::swap(new class () extends Brand {
            public function current(): array
            {
                return BrandModel::defaults();
            }
        });
        $h = RenderHarness::make();
        $block = new FakeElement(7, 'fl_hero_module', ['fl_animation' => fl_an_value('A dot that pulses')]);
        $html = (string) $h->engine->renderPreset('hero', $h->presets->byHandle('hero', 'split'), ['mode' => 'site', 'source' => $block]);

        expect($html)->toContain('<template shadowrootmode="open">')
            ->and($html)->toContain('--ink: var(--fl-primary-600) !important;')
            ->and($html)->toContain('aria-label="A dot that pulses"')
            ->and($html)->toContain('data-fl-animation-control');
    });

    it('takes no view without a scene', function (mixed $value) {
        expect(AnimationView::site($value, fl_an_brand_color()))->toBeNull();
    })->with([
        'nothing' => [null],
        'another schema' => [['schema' => 'other', 'html' => '<div></div>', 'css' => '']],
        'no HTML' => [['schema' => Snippet::SCHEMA, 'html' => '', 'css' => '']],
    ]);
});

describe('when a scene plays (sceneTrigger, HOOKS.md §20)', function () {
    it('marks a scene that plays on its item\'s hover, and its card, for the runtime', function () {
        [$capsule, $item] = fl_an_trigger('item');

        expect($capsule)->toContain('fl-scene-on-item-hover', 'data-fl-animation-trigger="item"')
            ->and($item)->toContain('data-fl-animation-item');
    });

    it('marks a scene that plays on its own hover, and leaves its card unmarked', function () {
        [$capsule, $item] = fl_an_trigger('hover');

        expect($capsule)->toContain('fl-scene-on-hover', 'data-fl-animation-trigger="hover"')
            ->and($item)->not->toContain('data-fl-animation-item');
    });

    it('writes no hook on a scene that always plays, as before the option', function () {
        [$capsule, $item] = fl_an_trigger(null);

        expect($capsule)->not->toContain('data-fl-animation-trigger')
            ->and($capsule)->not->toContain('fl-scene-on')
            ->and($item)->not->toContain('data-fl-animation-item');
    });
});

