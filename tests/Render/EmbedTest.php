<?php

use celo4ever\fieldslibrary\fields\VideoLinkField;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\render\PropResolver;
use celo4ever\fieldslibrary\render\SiteReader;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\render\views\EmbedView;
use yii\db\Schema;

require_once __DIR__ . '/support.php';
require_once dirname(__DIR__) . '/Manifest/support.php';

// A video slot's YouTube or Vimeo link (docs/figma/MEDIA-ASSETS.md, phase 3): EmbedView reads it, in the provider's
// privacy mode, and VideoLinkField stores it, refusing on save a link EmbedView cannot play.

describe('EmbedView', function () {
    it('reads every form of a YouTube video link into its privacy-mode player', function (string $url, int $start) {
        $view = EmbedView::fromUrl($url);

        expect($view?->provider)->toBe(EmbedView::YOUTUBE)
            ->and($view->id)->toBe('aqz-KE-bpKQ')
            ->and($view->providerName())->toBe('YouTube')
            ->and($view->src())->toBe('https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ?autoplay=1&rel=0&playsinline=1' . ($start > 0 ? "&start={$start}" : ''));
    })->with([
        'watch' => ['https://www.youtube.com/watch?v=aqz-KE-bpKQ', 0],
        'watch, a start time in seconds' => ['https://www.youtube.com/watch?v=aqz-KE-bpKQ&t=90', 90],
        'phone site, a start time in minutes' => ['https://m.youtube.com/watch?v=aqz-KE-bpKQ&t=1m30s', 90],
        'short link' => ['https://youtu.be/aqz-KE-bpKQ?t=3600', 3600],
        'shorts' => ['https://youtube.com/shorts/aqz-KE-bpKQ', 0],
        'embed' => ['https://www.youtube.com/embed/aqz-KE-bpKQ?start=12', 12],
        'live' => ['https://www.youtube.com/live/aqz-KE-bpKQ', 0],
        'privacy domain, plain http, spaces' => ['  http://www.youtube-nocookie.com/embed/aqz-KE-bpKQ  ', 0],
    ]);

    it('reads every form of a Vimeo video link, an unlisted video\'s hash and its start time included', function (string $url, string $src) {
        $view = EmbedView::fromUrl($url);

        expect($view?->provider)->toBe(EmbedView::VIMEO)
            ->and($view->providerName())->toBe('Vimeo')
            ->and($view->src())->toBe($src);
    })->with([
        'video' => ['https://vimeo.com/1084537', 'https://player.vimeo.com/video/1084537?autoplay=1&dnt=1'],
        'unlisted' => ['https://vimeo.com/1084537/a1b2c3d4e5', 'https://player.vimeo.com/video/1084537?autoplay=1&dnt=1&h=a1b2c3d4e5'],
        'a channel\'s, at 1 minute' => ['https://vimeo.com/channels/staffpicks/1084537#t=60s', 'https://player.vimeo.com/video/1084537?autoplay=1&dnt=1#t=60s'],
        'player, with its hash' => ['https://player.vimeo.com/video/1084537?h=a1b2c3d4e5', 'https://player.vimeo.com/video/1084537?autoplay=1&dnt=1&h=a1b2c3d4e5'],
    ]);

    it('reads nothing else: another site, a page that is no video, a malformed id, another scheme or no link', function (?string $url) {
        expect(EmbedView::fromUrl($url))->toBeNull();
    })->with([
        'another site' => ['https://example.com/watch?v=aqz-KE-bpKQ'],
        'a look-alike host' => ['https://youtube.com.example.com/watch?v=aqz-KE-bpKQ'],
        'a channel page' => ['https://www.youtube.com/@blender'],
        'a playlist' => ['https://www.youtube.com/playlist?list=PL123'],
        'an id of the wrong length' => ['https://youtu.be/abc'],
        'an id with a quote' => ['https://youtu.be/aqz-KE-bp"Q'],
        'a Vimeo page with no id' => ['https://vimeo.com/blender'],
        'javascript' => ['javascript:alert(1)'],
        'no scheme' => ['youtu.be/aqz-KE-bpKQ'],
        'empty' => [''],
        'none' => [null],
    ]);
});

describe('an embed prop', function () {
    // Pre:  $mode is 'site' or 'preview'; $source the block read on the site
    // Post: returns the resolved props of a component whose 'media' slot uses the video fragment, its link the field
    //       fl_media.link
    $resolve = static function (string $mode, ?object $source): array {
        $definition = (new ManifestLoader())->fromArray(fl_mf_with_nodes(
            [['id' => 'root', 'label' => 'Root', 'tag' => 'section']],
            ['props' => ['media' => ['use' => 'video', 'source' => 'fl_media']]],
        ), fl_mf_registry());
        $reader = new SiteReader(static fn (): ?object => null, null, RenderHarness::registry()->system()['bgImage'], static fn (): string => '');

        return (new PropResolver($reader, new ArrayAssetSource()))->resolve($definition, $definition->initialSettings('default'), $mode, $source);
    };

    it('reads the block\'s link into its player on the site, and nothing for a link it cannot play', function () use ($resolve) {
        $block = static fn (string $link): object => fl_rd_block(['fl_media' => fl_rd_block(['link' => $link])]);

        expect($resolve('site', $block('https://vimeo.com/1084537'))['media']['link']?->src())->toBe('https://player.vimeo.com/video/1084537?autoplay=1&dnt=1')
            ->and($resolve('site', $block('https://example.com/a.mp4'))['media']['link'])->toBeNull();
    });

    it('is nothing in a preview, so a preview never loads a provider', function () use ($resolve) {
        expect($resolve('preview', null)['media'])->toHaveKey('link')
            ->and($resolve('preview', null)['media']['link'])->toBeNull();
    });
});

describe('VideoLinkField', function () {
    it('stores the link as written, trimmed, as text, or nothing', function () {
        $field = new VideoLinkField(['handle' => 'videoLink', 'name' => 'Video link']);

        expect(VideoLinkField::dbType())->toBe(Schema::TYPE_TEXT)
            ->and(VideoLinkField::phpType())->toBe('string|null')
            ->and($field->normalizeValue('  https://youtu.be/aqz-KE-bpKQ ', null))->toBe('https://youtu.be/aqz-KE-bpKQ')
            ->and($field->normalizeValue('   ', null))->toBeNull()
            ->and($field->normalizeValue(null, null))->toBeNull();
    });

    it('accepts a YouTube or Vimeo video and no link, and refuses any other link', function () {
        expect(VideoLinkField::accepts('https://youtu.be/aqz-KE-bpKQ'))->toBeTrue()
            ->and(VideoLinkField::accepts('https://vimeo.com/1084537'))->toBeTrue()
            ->and(VideoLinkField::accepts(null))->toBeTrue()
            ->and(VideoLinkField::accepts('https://example.com/clip.mp4'))->toBeFalse();
    });

    it('validates through one rule of its own, so Craft reports a refused link on the field', function () {
        $rules = (new VideoLinkField(['handle' => 'videoLink', 'name' => 'Video link']))->getElementValidationRules();

        expect($rules)->toHaveCount(1)
            ->and($rules[0][0])->toBeInstanceOf(Closure::class);
    });
});
