<?php

use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once dirname(__DIR__) . '/support.php';

// The carousel template (src/components/carousel/templates/default.twig): its markup (RI §2.8) and the
// data-fl-carousel hook (HOOKS.md §3).

// Pre:  $slides lists Craft-like assets; $fields overrides the block's fields
// Post: returns a carousel Matrix block with the given slides and a full section heading
function fl_rd_carousel_block(array $slides, array $fields = []): FakeElement
{
    return new FakeElement(5627, 'fl_carousel_module', $fields + [
        'fl_carousel_style' => '270a49a4-0fd8-4fea-8725-5aa717d888d4',
        'fl_section_titles' => fl_rd_block([
            'fl_chip_field' => fl_rd_block(['fl_simpleLabel' => 'New']),
            'fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('See it in action')]),
            'fl_subtitle_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('A closer look')]),
            'fl_description_field' => fl_rd_block(['fl_simple_rich_text' => new Markup('<p>Images.</p>', 'UTF-8')]),
        ]),
        'fl_image_multiple' => new FakeQuery($slides),
    ]);
}

describe('carousel · default in preview mode', function () {
    it('renders every carousel preset with the v1 structure, the node hooks and the carousel hooks', function (string $handle) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('carousel', $handle);
        $html = (string) $h->engine->renderPreset('carousel', $preset, ['mode' => 'preview']);
        $x = fl_rd_dom($html);
        $t = $preset->settings['toggles'];
        $root = $x->query('/html/body/div[@id="r"]/div')->item(0);
        $slider = $x->query('//div[@data-fl-node="wrapper"]/div[@data-fl-node="stage"]')->item(0);
        $shown = static fn (string $id): bool => fl_rd_shown($preset->settings, $id);
        $tokens = array_values(array_filter(['wrapAround', 'autoPlay'], static fn (string $name): bool => $t[$name]));
        $controls = array_map(static fn (\DOMElement $c): string => $c->getAttribute('data-fl-carousel-control'), iterator_to_array($x->query('./*[@data-fl-carousel-control]', $slider)));
        $cells = $x->query('./div[@data-fl-node="viewport"][@data-fl-carousel-viewport]/div[@data-fl-node="track"][@data-fl-carousel-track]/div[@data-fl-node="cell"]', $slider);

        expect($root->getAttribute('data-fl-node'))->toBe('section')
            ->and($x->query('//div[@data-fl-node="heading"]/h2[@data-fl-node="heading.title"]')->item(0)?->textContent)->toBe('See it in action')
            ->and($x->query('//div[@data-fl-node="heading.description"]')->length)->toBe(1)
            ->and($slider->getAttribute('class'))->toBe('relative')
            ->and($slider->getAttribute('data-fl-carousel'))->toBe(implode(' ', $tokens))
            // The WAI-ARIA carousel pattern: a region of slides, the rotation control first.
            ->and($slider->getAttribute('role'))->toBe('region')
            ->and($slider->getAttribute('aria-roledescription'))->toBe('carousel')
            ->and($slider->getAttribute('aria-label'))->toBe('Images')
            ->and(array_values($controls))->toBe([...($t['autoPlay'] ? ['rotation'] : []), ...($shown('controls.prev') ? ['prev'] : []), ...($shown('controls.next') ? ['next'] : []), ...($shown('controls.dots') ? ['dots'] : [])])
            ->and($x->query('./*[@data-fl-carousel-control][not(@hidden)]', $slider)->length)->toBe(0)
            ->and($x->query('./*[@data-fl-carousel-control="dots"]/button', $slider)->length)->toBe($shown('controls.dots') ? 5 : 0)
            // Each dot's button is its 24 px target and draws the media ring over the picture: a black outline, which a
            // high-contrast mode keeps, and the white band against it, a box shadow it drops; the mark inside is the
            // preset's Dot.
            ->and($x->query('./*[@data-fl-carousel-control="dots"]/button[@data-fl-node="controls.dotButton"][contains(@class, "size-6")][contains(concat(" ", @class, " "), " focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-black focus-visible:shadow-[0px_0px_0px_2px_#ffffff] focus-visible:outline-solid ")]/span[@data-fl-node="controls.dot"]', $slider)->length)->toBe($shown('controls.dots') ? 5 : 0)
            ->and($cells->length)->toBe(5)
            ->and($cells->item(1)->getAttribute('role'))->toBe('group')
            ->and($cells->item(1)->getAttribute('aria-roledescription'))->toBe('slide')
            ->and($cells->item(1)->getAttribute('aria-label'))->toBe('2 of 5')
            ->and(explode(' ', $cells->item(1)->getAttribute('class')))->toContain('min-w-0', 'shrink-0')
            ->and($x->query('//div[@data-fl-node="cell"]/img[@data-fl-node="image"]')->length)->toBe(5)
            ->and($x->query('//img[@data-fl-node="image"]')->item(0)->getAttribute('src'))->toBe(AssetView::picture(1)->url)
            ->and($x->query('//img[@width or @height]')->length)->toBe(0)
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
    })->with(['standard', 'minimal', 'film-strip', 'hero-slide']);

    it('leaves out the hidden heading and keeps an empty hook value when every slider toggle is off', function () {
        $h = RenderHarness::make();
        $settings = fl_rd_hidden(['toggles' => ['wrapAround' => false, 'autoPlay' => false]], 'heading');
        $x = fl_rd_dom((string) $h->engine->renderPreset('carousel', null, ['mode' => 'preview', 'variant' => 'default', 'settings' => $settings]));

        expect($x->query('//*[@data-fl-node="heading"]')->length)->toBe(0)
            ->and($x->query('//div[@data-fl-carousel=""]')->length)->toBe(1);
    });

    it('draws each control with its node classes, its place and its accessibility looks included', function () {
        $h = RenderHarness::make();
        $settings = ['toggles' => ['autoPlay' => true], 'nodes' => [
            'controls.next' => ['style' => ['bgColor' => 'primary-500', 'textColor' => 'white', 'imageWidth' => '12', 'position' => 'absolute', 'right' => '2.5', 'zIndex' => '10', 'boxShadow' => ['focus' => '0px_0px_0px_5px_#1199ff'], 'opacity' => ['disabled' => '30']]],
            'controls.dot' => ['style' => ['bgColor' => 'primary-500', 'opacity' => ['base' => '40', 'currentSlide' => '100'], 'scale' => ['currentSlide' => '125']]],
            'controls.rotation' => ['style' => ['visibility' => ['base' => 'hidden', 'md' => 'visible']]],
        ]];
        $x = fl_rd_dom((string) $h->engine->renderPreset('carousel', null, ['mode' => 'preview', 'variant' => 'default', 'settings' => $settings]));
        $classes = static fn (string $control): array => explode(' ', $x->query("//*[@data-fl-carousel-control=\"{$control}\"]")->item(0)?->getAttribute('class') ?? '');

        expect($classes('next'))->toContain('bg-[var(--fl-primary-500)]', 'text-white', 'w-12', 'absolute', 'right-2.5', 'z-10', 'focus-visible:shadow-[0px_0px_0px_5px_#1199ff]', 'disabled:opacity-30')
            ->and($classes('next'))->not->toContain('bg-white/75')
            ->and($classes('prev'))->toBe([''])
            ->and($classes('rotation'))->toContain('max-md:hidden!')
            ->and(explode(' ', $x->query('//button[@aria-label="Go to slide 1"]/span')->item(0)->getAttribute('class')))
            ->toBe(['bg-[var(--fl-primary-500)]', 'opacity-40', 'in-aria-[current=true]:opacity-100', 'in-aria-[current=true]:scale-125']);
    });
});

describe('carousel · default on the site', function () {
    it('renders the block slides as v1 raw <img>s, alt falling back to the title, with no preview hooks', function () {
        $slides = [new FakeAsset('/uploads/a.jpg', null, 'Users group', 1600, 900), new FakeAsset('/uploads/b.jpg', 'Team', 'B', 1600, 900)];
        $x = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock(fl_rd_carousel_block($slides)));
        $images = $x->query('//div[@data-fl-carousel-track]/div/img');

        expect($x->query('//div[@data-fl-carousel="wrapAround"]')->length)->toBe(1)
            ->and($x->query('//*[@data-fl-carousel-control="dots"]/button')->length)->toBe(2)
            ->and($x->query('//*[@data-fl-carousel-control="dots"]/button')->item(1)->getAttribute('aria-label'))->toBe('Go to slide 2')
            ->and($images->length)->toBe(2)
            ->and($images->item(0)->getAttribute('src'))->toBe('/uploads/a.jpg')
            ->and($images->item(0)->getAttribute('alt'))->toBe('Users group')
            ->and($images->item(1)->getAttribute('alt'))->toBe('Team')
            ->and($images->item(0)->hasAttribute('width'))->toBeFalse()
            ->and(explode(' ', $images->item(0)->getAttribute('class')))->toContain('w-full', 'object-cover')
            ->and($x->query('//h2/following-sibling::p[1]')->item(0)->textContent)->toBe('A closer look')
            ->and($x->query('//h2/following-sibling::div/p')->item(0)->textContent)->toBe('Images.')
            ->and($x->query('//*[@data-fl-node]')->length)->toBe(0);
    });

    it('inlines an SVG slide with the image node classes (K5)', function () {
        $svg = new FakeAsset('/s.svg', 'Logo', null, 361, 81, 'image', 'image/svg+xml');
        $h = RenderHarness::make(['svg' => static fn (object $a): string => '<svg width="361" height="81"><path/></svg>']);
        $html = (string) $h->engine->renderBlock(fl_rd_carousel_block([$svg]));

        expect($html)->toContain('<svg width="361" height="81" class="')
            ->and($html)->not->toContain('<img');
    });
});
