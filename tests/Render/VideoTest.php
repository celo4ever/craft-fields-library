<?php

use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\render\views\BackgroundView;
use celo4ever\fieldslibrary\render\views\EmbedView;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

// Video assets: the image fragment plays a video asset, and an entry background that is a video renders as a
// layer under the content, since a CSS background cannot play it. Both are loops of the video fragment, with the pause
// control WCAG 2.2.2 asks for (resources/runtime/HOOKS.md §10).

// Pre:  none
// Post: returns a Craft-like video asset (kind 'video', video/mp4, 1920 × 1080)
function fl_rd_video_asset(?string $alt = null): FakeAsset
{
    return new FakeAsset('/uploads/loop.mp4', $alt, null, 1920, 1080, 'video', 'video/mp4');
}

// Pre:  none
// Post: returns [harness, helper, NodeClasses] of the hero 'split' preset in site mode
function fl_rd_hero_vars(): array
{
    $h = RenderHarness::make();
    $vars = $h->engine->context('hero', $h->presets->byHandle('hero', 'split'), ['mode' => 'site'])['vars'];

    return [$h, $vars['fl'], $vars['c']];
}

describe('the image fragment', function () {
    it('renders a video asset as a loop in the node\'s box: the box, the video, its pause control and the control\'s icons are the slot\'s nodes, the control waiting for the runtime', function () {
        [$h, $fl, $c] = fl_rd_hero_vars();
        $html = $h->templates->render('_fl/_fragments/image.twig', ['c' => $c, 'fl' => $fl, 'meta' => ['component' => 'hero', 'blockId' => '7', 'mode' => 'site'], 'id' => 'image', 'asset' => AssetView::fromElement(fl_rd_video_asset('Studio loop'))]);
        $x = fl_rd_dom($html);
        $box = $x->query('//div[video]')->item(0);
        $video = $x->query('//video')->item(0);
        $pause = $x->query('//div/button[@data-fl-video-pause]')->item(0);
        $icons = $x->query('./svg', $pause);
        $fit = array_values(array_filter(explode(' ', $fl->cls($c, 'image')), static fn (string $t): bool => preg_match('/(^|:)object-/', $t) === 1));

        expect($x->query('//img')->length)->toBe(0)
            ->and($box?->getAttribute('class'))->toBe($fl->cls($c, 'image'))
            // The box places the control and takes no overflow (the node also draws the slot's image); the video
            // clips its picture at the box's corners.
            ->and(explode(' ', $box->getAttribute('class')))->toContain('relative')
            ->and(explode(' ', $box->getAttribute('class')))->not->toContain('overflow-hidden')
            ->and($video?->hasAttribute('src'))->toBeFalse()
            ->and($video->getAttribute('data-fl-video-src'))->toBe('/uploads/loop.mp4')
            ->and($video->getAttribute('data-fl-video'))->toBe('loop')
            ->and($video->getAttribute('id'))->toBe('fl-hero-7-image')
            ->and(array_map(static fn (string $name): bool => $video->hasAttribute($name), ['autoplay', 'muted', 'loop', 'playsinline']))->toBe([false, true, true, true])
            // A video with no native controls is no keyboard stop (Firefox makes one of it): its pause control is its
            // control.
            ->and($video->getAttribute('tabindex'))->toBe('-1')
            ->and($pause?->hasAttribute('tabindex'))->toBeFalse()
            ->and($video->getAttribute('preload'))->toBe('none')
            ->and($video->getAttribute('aria-label'))->toBe('Studio loop')
            ->and([$video->getAttribute('width'), $video->getAttribute('height')])->toBe(['1920', '1080'])
            ->and($video->getAttribute('class'))->toBe($fl->cls($c, 'image.video'))
            ->and(explode(' ', $video->getAttribute('class')))->toContain('block', 'size-full', 'rounded-[inherit]', ...$fit)
            ->and($fit)->not->toBe([])
            ->and($pause?->getAttribute('class'))->toBe($fl->cls($c, 'image.video.pause'))
            ->and(explode(' ', $pause->getAttribute('class')))->toContain('absolute', 'bottom-3', 'right-3', 'z-10')
            ->and($pause->getAttribute('aria-controls'))->toBe('fl-hero-7-image')
            ->and($pause->getAttribute('aria-pressed'))->toBe('false')
            ->and($pause->getAttribute('aria-label'))->toBe('Pause video')
            ->and($pause->hasAttribute('hidden'))->toBeTrue()
            ->and([$icons->item(0)->getAttribute('class'), $icons->item(1)->getAttribute('class')])->toBe([$fl->cls($c, 'image.video.pauseIcon'), $fl->cls($c, 'image.video.resumeIcon')])
            ->and(explode(' ', $icons->item(0)->getAttribute('class')))->toContain('in-data-fl-paused:hidden')
            ->and(explode(' ', $icons->item(1)->getAttribute('class')))->toContain('hidden', 'in-data-fl-paused:block');
    });

    it('plays a video of a node with no video nodes of its own as a player in the node\'s look, with no class of its own (P15)', function () {
        [$h, $fl, $c] = fl_rd_hero_vars();
        $x = fl_rd_dom($h->templates->render('_fl/_fragments/image.twig', ['c' => $c, 'fl' => $fl, 'meta' => ['component' => 'hero', 'blockId' => '7', 'mode' => 'site'], 'id' => 'heading.chipIcon', 'asset' => AssetView::fromElement(fl_rd_video_asset())]));
        $video = $x->query('//video')->item(0);

        expect($video?->getAttribute('data-fl-video'))->toBe('player')
            ->and($video->hasAttribute('controls'))->toBeTrue()
            ->and($video->hasAttribute('tabindex'))->toBeFalse()
            ->and((string) $video->getAttribute('class'))->toBe($fl->cls($c, 'heading.chipIcon'))
            ->and($x->query('//span | //button')->length)->toBe(0);
    });

    it('names each video of a repeated node apart by its item key', function () {
        [$h, $fl, $c] = fl_rd_hero_vars();
        $render = static fn (int $key): ?string => fl_rd_dom($h->templates->render('_fl/_fragments/image.twig', ['c' => $c, 'fl' => $fl, 'meta' => ['component' => 'tabs', 'blockId' => '3', 'mode' => 'site'], 'id' => 'image', 'key' => $key, 'asset' => AssetView::fromElement(fl_rd_video_asset())]))->query('//video')->item(0)?->getAttribute('id');

        expect([$render(1), $render(2)])->toBe(['fl-tabs-3-image-1', 'fl-tabs-3-image-2']);
    });

    it('gives a video without alt no accessible name, and still renders an image as an <img>', function () {
        [$h, $fl, $c] = fl_rd_hero_vars();
        $video = fl_rd_dom($h->templates->render('_fl/_fragments/image.twig', ['c' => $c, 'fl' => $fl, 'id' => 'image', 'asset' => AssetView::fromElement(fl_rd_video_asset())]))->query('//video')->item(0);
        $image = fl_rd_dom($h->templates->render('_fl/_fragments/image.twig', ['c' => $c, 'fl' => $fl, 'id' => 'image', 'asset' => new AssetView('/uploads/a.jpg', 'A', 800, 600)]));

        expect($video->hasAttribute('aria-label'))->toBeFalse()
            ->and($image->query('//video')->length)->toBe(0)
            ->and($image->query('//img')->item(0)?->getAttribute('src'))->toBe('/uploads/a.jpg');
    });
});

describe('a video background', function () {
    it('is neither a CSS image nor its binding, the stacking context its layer needs being the container\'s own values', function () {
        $video = new BackgroundView(AssetView::fromElement(fl_rd_video_asset()), 'bg-[image:var(--fl-bg)]');
        $image = new BackgroundView(new AssetView('/uploads/a.jpg'), 'bg-[image:var(--fl-bg)]');
        $off = new BackgroundView(null, 'bg-[image:var(--fl-bg)]');

        expect([$video->hasVideo(), $video->hasImage(), $video->cssVars(), $video->binding()])->toBe([true, false, null, ''])
            ->and([$image->hasVideo(), $image->hasImage(), $image->binding()])->toBe([false, true, 'bg-[image:var(--fl-bg)]'])
            ->and([$off->hasVideo(), $off->binding()])->toBe([false, '']);
    });

    it('renders the layer fragment for a video, a decorative loop with its pause control, both its nodes, and for an image only as the layer\'s <img>', function () {
        [$h, $fl, $c] = fl_rd_hero_vars();
        $render = static fn (?BackgroundView $bg): string => $h->templates->render('_fl/_fragments/background-video.twig', ['c' => $c, 'fl' => $fl, 'meta' => ['component' => 'section', 'blockId' => '5', 'mode' => 'site'], 'background' => $bg, 'id' => 'bgVideo']);
        $x = fl_rd_dom($render(new BackgroundView(AssetView::fromElement(fl_rd_video_asset()))));
        $video = $x->query('//video')->item(0);
        $pause = $x->query('//button[@data-fl-video-pause]')->item(0);

        expect($video->getAttribute('class'))->toBe($fl->cls($c, 'bgVideo'))
            ->and(explode(' ', $video->getAttribute('class')))->toEqualCanonicalizing(['pointer-events-none', 'absolute', 'inset-0', '-z-10', 'size-full', 'object-cover'])
            ->and($pause->getAttribute('class'))->toBe($fl->cls($c, 'bgVideo.pause'))
            ->and($video->hasAttribute('src'))->toBeFalse()
            ->and($video->getAttribute('data-fl-video-src'))->toBe('/uploads/loop.mp4')
            ->and($video->getAttribute('aria-hidden'))->toBe('true')
            ->and($video->hasAttribute('aria-label'))->toBeFalse()
            ->and($video->getAttribute('tabindex'))->toBe('-1')
            ->and([$video->getAttribute('data-fl-video'), $video->getAttribute('id')])->toBe(['loop', 'fl-section-5-background'])
            ->and($pause?->getAttribute('aria-controls'))->toBe('fl-section-5-background')
            ->and($pause->getAttribute('aria-label'))->toBe('Pause background video')
            ->and($pause->hasAttribute('hidden'))->toBeTrue()
            ->and(fl_rd_dom($render(new BackgroundView(new AssetView('/uploads/a.jpg'))))->query('//video | //button | //img[@src="/uploads/a.jpg"][@alt=""]')->length)->toBe(1)
            ->and($render(null))->toBe('');
    });

    it('marks the node that draws the background data-fl-media, "video" for a video and "image" for a picture, and none without one', function () {
        $render = static fn (array $background): DOMXPath => fl_rd_dom((string) RenderHarness::make()->engine->renderBlock(fl_rd_hero_block(background: $background, fields: ['fl_hero_dropdown' => '88dd1d99-290b-4047-9a83-bd755bce7b5e'])));
        $video = $render(['fl_image_video' => new FakeQuery([fl_rd_video_asset()])]);
        $image = $render(['fl_image_video' => new FakeQuery([new FakeAsset('/uploads/a.jpg', null, 'A', 1600, 900)])]);
        $none = $render(['fl_image_video' => new FakeQuery([])]);

        expect($video->query('/html/body/div[@id="r"]/div')->item(0)->getAttribute('data-fl-media'))->toBe('video')
            ->and($video->query('//*[@data-fl-media]')->length)->toBe(1)
            ->and($image->query('/html/body/div[@id="r"]/div')->item(0)->getAttribute('data-fl-media'))->toBe('image')
            ->and($image->query('//*[@data-fl-media]')->length)->toBe(1)
            ->and($none->query('//*[@data-fl-media]')->length)->toBe(0);
    });

    it('names a block\'s two pause controls apart where it plays a background video and a picture one (WCAG 2.4.6, #450)', function () {
        $block = fl_rd_hero_block(background: ['fl_image_video' => new FakeQuery([fl_rd_video_asset()])], fields: [
            'fl_hero_dropdown' => 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7',
            'fl_image_video' => new FakeQuery([fl_rd_video_asset('Studio loop')]),
        ]);
        $x = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock($block));
        $controls = array_map(
            static fn (DOMElement $b): array => [$b->getAttribute('aria-label'), $b->getAttribute('aria-controls')],
            iterator_to_array($x->query('//button[@data-fl-video-pause]')),
        );
        $loops = array_map(static fn (DOMElement $v): string => $v->getAttribute('id'), iterator_to_array($x->query('//video[@data-fl-video="loop"]')));

        expect($controls)->toHaveCount(2)
            ->and(array_column($controls, 0))->toEqualCanonicalizing(['Pause background video', 'Pause video'])
            ->and(array_column($controls, 1))->toEqualCanonicalizing($loops)
            ->and($x->query('//video[@id="' . $controls[array_search('Pause background video', array_column($controls, 0), true)][1] . '"]')->item(0)?->getAttribute('aria-hidden'))->toBe('true');
    });

    it('plays under the hero content on the site, with no background-image', function () {
        $block = fl_rd_hero_block(background: ['fl_image_video' => new FakeQuery([fl_rd_video_asset()])], fields: ['fl_hero_dropdown' => '88dd1d99-290b-4047-9a83-bd755bce7b5e']);
        $x = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock($block));
        $root = $x->query('/html/body/div[@id="r"]/div')->item(0);
        $first = $root->firstChild;

        expect($root->hasAttribute('style'))->toBeFalse()
            ->and(explode(' ', $root->getAttribute('class')))->toContain('relative', 'isolate')
            ->and($first?->nodeName)->toBe('video')
            ->and($first->getAttribute('data-fl-video-src'))->toBe('/uploads/loop.mp4')
            ->and($x->query('//h1')->item(0)->textContent)->toBe('Estudio Vela');
    });
});

describe('a carousel of video slides (launch bug R7)', function () {
    it('names each video slide apart by its place, in both carousels', function () {
        $h = RenderHarness::make();
        foreach (['carousel' => 'standard', 'hero-carousel' => 'cinematic'] as $component => $preset) {
            $context = $h->engine->context($component, $h->presets->byHandle($component, $preset), ['mode' => 'site', 'blockId' => '9']);
            $vars = $context['vars'];
            $vars['p']['slides'] = [AssetView::fromElement(fl_rd_video_asset()), AssetView::fromElement(fl_rd_video_asset())];
            $ids = [];
            foreach (fl_rd_dom($h->templates->render($context['template'], $vars))->query('//video') as $video) {
                $ids[] = $video->getAttribute('id');
            }

            expect($ids)->toHaveCount(2)
                ->and(array_unique($ids))->toHaveCount(2);
        }
    });
});

describe('the video fragment (HOOKS.md §video)', function () {
    // Pre:  $vars are video.twig's inputs but c, fl and meta
    // Post: returns the fragment's DOM, rendered with the hero split preset's classes for block 7 of a teaser, the
    //       node 'image' unless $vars give an id
    $render = static function (array $vars): DOMXPath {
        [$h, $fl, $c] = fl_rd_hero_vars();

        return fl_rd_dom($h->templates->render('_fl/_fragments/video.twig', $vars + ['c' => $c, 'fl' => $fl, 'meta' => ['component' => 'teaser', 'blockId' => '7', 'mode' => 'site'], 'id' => 'image']));
    };
    $poster = static fn (): AssetView => AssetView::fromElement(new FakeAsset('/uploads/poster.jpg', null, null, 1600, 900));
    $captions = static fn (): AssetView => AssetView::fromElement(new FakeAsset('/uploads/demo.vtt', null, null, null, null, 'captionsSubtitles', 'text/vtt'));

    it('renders a player that loads nothing until played: native controls, its poster and its captions', function () use ($render, $poster, $captions) {
        $x = $render(['video' => AssetView::fromElement(fl_rd_video_asset()), 'poster' => $poster(), 'captions' => $captions(), 'mode' => 'player']);
        $video = $x->query('//video')->item(0);
        $track = $x->query('//video/track')->item(0);

        expect($video?->getAttribute('id'))->toBe('fl-teaser-7-image')
            ->and($video->getAttribute('data-fl-video'))->toBe('player')
            ->and($video->getAttribute('src'))->toBe('/uploads/loop.mp4')
            ->and($video->getAttribute('poster'))->toBe('/uploads/poster.jpg')
            ->and($video->getAttribute('preload'))->toBe('none')
            ->and(array_map(static fn (string $name): bool => $video->hasAttribute($name), ['controls', 'playsinline', 'autoplay', 'muted', 'loop', 'tabindex']))->toBe([true, true, false, false, false, false])
            ->and([$track?->getAttribute('kind'), $track?->getAttribute('src'), $track?->getAttribute('label'), $track?->hasAttribute('default')])->toBe(['captions', '/uploads/demo.vtt', 'Captions', true])
            ->and($x->query('//button')->length)->toBe(0);
    });

    it('renders a loop that loads nothing with the page, its source as data for the runtime and its pause control hidden until the runtime runs (#304)', function () use ($render, $poster) {
        [, $fl, $c] = fl_rd_hero_vars();
        $x = $render(['id' => 'image.video', 'name' => 'image', 'video' => AssetView::fromElement(fl_rd_video_asset()), 'poster' => $poster(), 'mode' => 'loop']);
        $video = $x->query('//video')->item(0);
        $pause = $x->query('//button')->item(0);

        // autoplay would override preload and download every loop with the page, seen or not.
        expect($video?->getAttribute('data-fl-video'))->toBe('loop')
            ->and(array_map(static fn (string $name): bool => $video->hasAttribute($name), ['autoplay', 'muted', 'loop', 'playsinline', 'controls', 'src']))->toBe([false, true, true, true, false, false])
            ->and($video->getAttribute('tabindex'))->toBe('-1')
            ->and($video->getAttribute('data-fl-video-src'))->toBe('/uploads/loop.mp4')
            ->and($video->getAttribute('preload'))->toBe('none')
            ->and($x->query('//video/track')->length)->toBe(0)
            ->and([$pause?->getAttribute('type'), $pause?->hasAttribute('data-fl-video-pause'), $pause?->getAttribute('aria-controls'), $pause?->getAttribute('aria-pressed'), $pause?->getAttribute('aria-label'), $pause?->hasAttribute('hidden')])
            ->toBe(['button', true, 'fl-teaser-7-image', 'false', 'Pause video', true])
            ->and($x->query('//button/svg[@aria-hidden="true"]')->length)->toBe(2)
            // Its look is its nodes' (P15).
            ->and([$video->getAttribute('class'), $pause->getAttribute('class')])->toBe([$fl->cls($c, 'image.video'), $fl->cls($c, 'image.video.pause')]);
    });

    // A poster Craft transforms, as the prop resolver gives it: '<url>@<width>.webp' at each width.
    $transformed = static fn (): AssetView => AssetView::fromElement(new FakeAsset('/uploads/poster.jpg', null, null, 1600, 900), null, static fn (object $asset, int $width): string => $asset->getUrl() . "@{$width}.webp");

    it('gives a loop of an eagerly loaded block its poster in the page, and its poster candidates and their ratio for the runtime', function () use ($transformed) {
        $h = RenderHarness::make();
        $vars = $h->engine->context('hero', $h->presets->byHandle('hero', 'split'), ['mode' => 'site'])['vars'];
        $video = fl_rd_dom($h->templates->render('_fl/_fragments/video.twig', ['c' => $vars['c'], 'fl' => $vars['fl'], 'meta' => ['component' => 'teaser', 'blockId' => '7', 'mode' => 'site'], 'id' => 'image.video', 'name' => 'image', 'video' => AssetView::fromElement(fl_rd_video_asset()), 'poster' => $transformed(), 'mode' => 'loop']))->query('//video')->item(0);

        expect($video?->getAttribute('poster'))->toBe('/uploads/poster.jpg@1024.webp')
            ->and($video->getAttribute('data-fl-video-poster'))->toBe('/uploads/poster.jpg@480.webp 480w, /uploads/poster.jpg@768.webp 768w, /uploads/poster.jpg@1024.webp 1024w, /uploads/poster.jpg@1440.webp 1440w, /uploads/poster.jpg@1600.webp 1600w')
            ->and($video->getAttribute('data-fl-video-ratio'))->toBe('1.7778');
    });

    it('leaves the poster of a loop its page loads lazily to the runtime, which downloads it only as the loop nears the viewport', function () use ($transformed) {
        $h = RenderHarness::make();
        $split = $h->presets->byHandle('hero', 'split');
        $vars = $h->engine->context('hero', $split, ['mode' => 'site', 'settings' => array_replace_recursive($split->settings, ['nodes' => ['image' => ['style' => ['visibility' => ['base' => 'hidden', 'md' => 'visible']]]]])])['vars'];
        $video = fl_rd_dom($h->templates->render('_fl/_fragments/video.twig', ['c' => $vars['c'], 'fl' => $vars['fl'], 'meta' => ['component' => 'teaser', 'blockId' => '7', 'mode' => 'site'], 'id' => 'image.video', 'name' => 'image', 'video' => AssetView::fromElement(fl_rd_video_asset()), 'poster' => $transformed(), 'mode' => 'loop']))->query('//video')->item(0);

        expect($video?->hasAttribute('poster'))->toBeFalse()
            ->and($video->getAttribute('data-fl-video-poster'))->toStartWith('/uploads/poster.jpg@480.webp 480w,')
            ->and($video->getAttribute('data-fl-video-src'))->toBe('/uploads/loop.mp4');
    });

    it('gives a player of an eagerly loaded block its poster in the page, and no candidates for the runtime', function () use ($transformed) {
        $h = RenderHarness::make();
        $vars = $h->engine->context('hero', $h->presets->byHandle('hero', 'split'), ['mode' => 'site'])['vars'];
        $video = fl_rd_dom($h->templates->render('_fl/_fragments/video.twig', ['c' => $vars['c'], 'fl' => $vars['fl'], 'meta' => ['component' => 'teaser', 'blockId' => '7', 'mode' => 'site'], 'id' => 'image.video', 'name' => 'image', 'video' => AssetView::fromElement(fl_rd_video_asset()), 'poster' => $transformed(), 'mode' => 'player']))->query('//video')->item(0);

        expect($video?->getAttribute('data-fl-video'))->toBe('player')
            ->and($video->getAttribute('poster'))->toBe('/uploads/poster.jpg@1024.webp')
            ->and([$video->hasAttribute('data-fl-video-poster'), $video->hasAttribute('data-fl-video-ratio')])->toBe([false, false])
            ->and($video->getAttribute('src'))->toBe('/uploads/loop.mp4');
    });

    it('leaves the poster of a player its page loads lazily to the runtime, which downloads it only as the player nears the viewport', function () use ($transformed) {
        $h = RenderHarness::make();
        $split = $h->presets->byHandle('hero', 'split');
        $vars = $h->engine->context('hero', $split, ['mode' => 'site', 'settings' => array_replace_recursive($split->settings, ['nodes' => ['image' => ['style' => ['visibility' => ['base' => 'hidden', 'md' => 'visible']]]]])])['vars'];
        $video = fl_rd_dom($h->templates->render('_fl/_fragments/video.twig', ['c' => $vars['c'], 'fl' => $vars['fl'], 'meta' => ['component' => 'teaser', 'blockId' => '7', 'mode' => 'site'], 'id' => 'image.video', 'name' => 'image', 'video' => AssetView::fromElement(fl_rd_video_asset()), 'poster' => $transformed(), 'mode' => 'player']))->query('//video')->item(0);

        // A player keeps its file as its src, which any browser plays without the runtime.
        expect($video?->getAttribute('data-fl-video'))->toBe('player')
            ->and($video->hasAttribute('poster'))->toBeFalse()
            ->and($video->getAttribute('data-fl-video-poster'))->toStartWith('/uploads/poster.jpg@480.webp 480w,')
            ->and($video->getAttribute('data-fl-video-ratio'))->toBe('1.7778')
            ->and($video->getAttribute('src'))->toBe('/uploads/loop.mp4');
    });

    it('gives a loop below the page\'s first block no poster in the page, and a loop with no poster no candidates', function () {
        $h = RenderHarness::make();
        $hero = static fn (): \celo4ever\fieldslibrary\tests\Render\Support\FakeElement => fl_rd_hero_block(background: ['fl_image_video' => new FakeQuery([fl_rd_video_asset()])], fields: ['fl_hero_dropdown' => '88dd1d99-290b-4047-9a83-bd755bce7b5e']);
        $videos = fl_rd_dom((string) $h->engine->renderBlocks(new FakeQuery([$hero(), $hero()])))->query('//video');

        expect($videos->length)->toBe(2)
            ->and(array_map(static fn (DOMElement $video): array => [$video->getAttribute('data-fl-video-src'), $video->hasAttribute('src'), $video->hasAttribute('poster'), $video->hasAttribute('data-fl-video-poster'), $video->hasAttribute('data-fl-video-ratio')], iterator_to_array($videos)))
            ->toBe([['/uploads/loop.mp4', false, false, false, false], ['/uploads/loop.mp4', false, false, false, false]]);
    });

    it('sizes a loop by its poster where Craft does not know the video\'s size, so its box has its size before anything loads, and loads nothing of one it cannot size', function () use ($render, $poster) {
        $unsized = static fn (): AssetView => AssetView::fromElement(new FakeAsset('/uploads/loop.webm', null, null, null, null, 'video', 'video/webm'));
        $byPoster = $render(['id' => 'image.video', 'name' => 'image', 'video' => $unsized(), 'poster' => $poster(), 'mode' => 'loop'])->query('//video')->item(0);
        $bare = $render(['id' => 'image.video', 'name' => 'image', 'video' => $unsized(), 'mode' => 'loop'])->query('//video')->item(0);
        $layer = $render(['id' => 'image.video', 'name' => 'image', 'video' => $unsized(), 'mode' => 'loop', 'dims' => false])->query('//video')->item(0);
        $state = static fn (?DOMElement $video): array => [$video?->getAttribute('width'), $video?->getAttribute('height'), $video?->getAttribute('src'), $video?->getAttribute('preload'), $video?->hasAttribute('autoplay')];

        // preload="metadata" would not spare the unsized one: Firefox and WebKit download the whole file with it.
        expect($state($byPoster))->toBe(['1600', '900', '', 'none', false])
            ->and($state($bare))->toBe(['', '', '', 'none', false])
            ->and($state($layer))->toBe(['', '', '', 'none', false]);
    });

    it('gives a loop and a player the sources of a video with renditions for the runtime to choose from, and every video its size from its file (#316)', function () use ($render) {
        $sources = [
            ['src' => '/uploads/loop.mp4', 'type' => 'video/mp4; codecs="avc1.64003C"', 'width' => 2880, 'height' => 1648, 'bitrate' => 1056478, 'framerate' => 30.0],
            ['src' => '/uploads/loop.av1-1440.mp4', 'type' => 'video/mp4; codecs="av01.0.08M.08"', 'width' => 1440, 'height' => 824, 'bitrate' => 294639, 'framerate' => 30.0],
        ];
        // Craft records no size for an uploaded video: VideoSources reads it from the file's header.
        $video = static fn (array $sources): AssetView => AssetView::fromElement(new FakeAsset('/uploads/loop.mp4', null, null, null, null, 'video', 'video/mp4'), null, null, static fn (): array => ['width' => 2880, 'height' => 1648, 'sources' => $sources]);
        $loop = $render(['id' => 'image.video', 'name' => 'image', 'video' => $video($sources), 'mode' => 'loop'])->query('//video')->item(0);
        $player = $render(['video' => $video($sources), 'mode' => 'player'])->query('//video')->item(0);
        $single = $render(['id' => 'image.video', 'name' => 'image', 'video' => $video([]), 'mode' => 'loop'])->query('//video')->item(0);

        // JSON writes 30.0 as 30, the same number to the runtime.
        expect(json_decode((string) $loop?->getAttribute('data-fl-video-sources'), true))->toEqual($sources)
            ->and([$loop->getAttribute('data-fl-video-src'), $loop->hasAttribute('src'), $loop->getAttribute('width'), $loop->getAttribute('height')])->toBe(['/uploads/loop.mp4', false, '2880', '1648'])
            // Without the runtime a player plays its video, which any browser can.
            ->and(json_decode((string) $player?->getAttribute('data-fl-video-sources'), true))->toEqual($sources)
            ->and($player->getAttribute('src'))->toBe('/uploads/loop.mp4')
            ->and([$single?->hasAttribute('data-fl-video-sources'), $single->getAttribute('width'), $single->getAttribute('height')])->toBe([false, '2880', '1648']);
    });

    it('plays a video as a player where the slot has no pause control: a loop needs one (WCAG 2.2.2)', function () use ($render) {
        $x = $render(['video' => AssetView::fromElement(fl_rd_video_asset()), 'mode' => 'loop']);

        expect($x->query('//video')->item(0)?->getAttribute('data-fl-video'))->toBe('player')
            ->and($x->query('//video')->item(0)?->hasAttribute('controls'))->toBeTrue()
            ->and($x->query('//button')->length)->toBe(0);
    });

    it('shows the poster as an image while there is no video, as a preview or a block with none does, and nothing without either', function () use ($render, $poster) {
        $still = $render(['video' => null, 'poster' => $poster(), 'mode' => 'player']);
        $sample = $render(['video' => new AssetView('/samples/poster.png', '', 1600, 900), 'poster' => null, 'mode' => 'loop']);

        expect($still->query('//video')->length)->toBe(0)
            ->and($still->query('//img')->item(0)?->getAttribute('src'))->toBe('/uploads/poster.jpg')
            ->and($sample->query('//img')->item(0)?->getAttribute('src'))->toBe('/samples/poster.png')
            ->and($sample->query('//button')->length)->toBe(0)
            ->and(trim($render(['video' => null, 'poster' => null, 'mode' => 'player'])->document->saveHTML() ?: ''))->not->toContain('<img');
    });

    it('names a slot\'s layer video by its slot, and marks a player layer, not a loop one, whose node lets clicks through', function () use ($render) {
        $x = $render(['id' => 'image.video', 'name' => 'stage-video', 'layer' => true, 'video' => AssetView::fromElement(fl_rd_video_asset()), 'mode' => 'loop']);
        $video = $x->query('//video')->item(0);
        $pause = $x->query('//button')->item(0);

        expect($video?->getAttribute('id'))->toBe('fl-teaser-7-stage-video')
            ->and($pause?->getAttribute('aria-controls'))->toBe('fl-teaser-7-stage-video')
            ->and($video->hasAttribute('data-fl-video-layer'))->toBeFalse();
        $player = $render(['id' => 'image.video', 'name' => 'stage-video', 'layer' => true, 'video' => AssetView::fromElement(fl_rd_video_asset()), 'mode' => 'player'])->query('//video')->item(0);

        expect($player?->hasAttribute('data-fl-video-layer'))->toBeTrue()
            ->and($render(['video' => AssetView::fromElement(fl_rd_video_asset()), 'mode' => 'player'])->query('//video')->item(0)?->hasAttribute('data-fl-video-layer'))->toBeFalse();
    });

    it('renders a link as its poster and the provider\'s player as data, loading nothing of it, its own play button hidden until the runtime runs', function () use ($render, $poster) {
        $x = $render(['link' => EmbedView::fromUrl('https://youtu.be/aqz-KE-bpKQ'), 'poster' => $poster(), 'mode' => 'player']);
        $box = $x->query('//div[@data-fl-video]')->item(0);
        $play = $x->query('//div[@data-fl-video]/button')->item(0);
        $html = $x->document->saveHTML() ?: '';

        expect($box?->getAttribute('id'))->toBe('fl-teaser-7-image')
            ->and($box->getAttribute('data-fl-video'))->toBe('embed')
            ->and($box->getAttribute('data-fl-video-src'))->toBe('https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ?autoplay=1&rel=0&playsinline=1')
            ->and($box->getAttribute('data-fl-video-title'))->toBe('YouTube video')
            ->and($box->hasAttribute('data-fl-video-layer'))->toBeFalse()
            ->and([$x->query('//div[@data-fl-video]/img')->item(0)?->getAttribute('src'), $x->query('//div[@data-fl-video]/img')->item(0)?->getAttribute('alt')])->toBe(['/uploads/poster.jpg', ''])
            ->and([$play?->getAttribute('type'), $play?->hasAttribute('data-fl-video-play'), $play?->getAttribute('aria-controls'), $play?->getAttribute('aria-label'), $play?->hasAttribute('hidden')])
            ->toBe(['button', true, 'fl-teaser-7-image', 'Play video', true])
            // The slot has no play node: the control takes no look of its own (P15; an import's slot has one).
            ->and($play->hasAttribute('class'))->toBeFalse()
            // The provider's player waits, inert, in its template until the runtime puts it in the slot.
            ->and($x->query('//div[@data-fl-video]/template[@data-fl-video-frame]/iframe')->length)->toBe(1)
            ->and($x->query('//iframe[not(ancestor::template)] | //video')->length)->toBe(0)
            ->and(substr_count($html, 'youtube'))->toBe(1);
    });

    it('leaves an embed\'s play to the design\'s control while the slot plays as a player, and plays a link as a player under «Loop» too', function () use ($render) {
        $link = EmbedView::fromUrl('https://vimeo.com/1084537');
        $designed = $render(['link' => $link, 'mode' => 'player', 'control' => true, 'label' => 'Product demo']);
        $loop = $render(['id' => null, 'name' => 'stage-video', 'layer' => true, 'link' => $link, 'mode' => 'loop', 'control' => true]);
        $box = $loop->query('//div[@data-fl-video]')->item(0);

        expect($designed->query('//button')->length)->toBe(0)
            ->and($designed->query('//div[@data-fl-video]')->item(0)?->getAttribute('data-fl-video-title'))->toBe('Product demo')
            ->and($designed->query('//div[@data-fl-video]/span')->length)->toBe(0)
            ->and($box?->getAttribute('data-fl-video'))->toBe('embed')
            ->and($box->getAttribute('id'))->toBe('fl-teaser-7-stage-video')
            ->and($box->hasAttribute('class'))->toBeFalse()
            ->and($box->hasAttribute('data-fl-video-layer'))->toBeTrue()
            ->and($loop->query('//div[@data-fl-video]/span')->length)->toBe(0)
            ->and($loop->query('//button[@data-fl-video-play]')->item(0)?->getAttribute('aria-controls'))->toBe('fl-teaser-7-stage-video')
            ->and($loop->query('//button[@data-fl-video-pause] | //video')->length)->toBe(0);
    });

    it('plays the uploaded video before the link, and shows the poster without either', function () use ($render, $poster) {
        $link = EmbedView::fromUrl('https://youtu.be/aqz-KE-bpKQ');
        $file = $render(['video' => AssetView::fromElement(fl_rd_video_asset()), 'link' => $link, 'mode' => 'player']);
        $still = $render(['video' => null, 'link' => null, 'poster' => $poster(), 'mode' => 'player']);

        expect($file->query('//video')->item(0)?->getAttribute('src'))->toBe('/uploads/loop.mp4')
            ->and($file->query('//div[@data-fl-video]')->length)->toBe(0)
            ->and($still->query('//*[@data-fl-video]')->length)->toBe(0)
            ->and($still->query('//img')->item(0)?->getAttribute('src'))->toBe('/uploads/poster.jpg');
    });

    it('takes the player for a mode it does not know', function () use ($render) {
        expect($render(['video' => AssetView::fromElement(fl_rd_video_asset()), 'mode' => 'banner'])->query('//video')->item(0)?->getAttribute('data-fl-video'))->toBe('player');
    });
});
