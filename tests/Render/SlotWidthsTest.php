<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandMotions;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once __DIR__ . '/support.php';

// The `sizes` of an <img> from its slot's widths (SlotWidths, docs/specs/PERFORMANCE.md §4), on a shipped component
// whose nodes take only the styles a case gives. The default Brand: content 1280 px wide, 24 px of padding each side.

// The content box of the cases: the Brand's content width less its padding.
const FL_SW_CONTENT = ['imageWidth' => 'full', 'maxWidth' => 'section', 'paddingX' => 'section'];

// Pre:  $component/$handle is a shipped preset with an image node $image; $styles maps node ids to their style
// Post: returns RenderEngine::imageSizes() of $image under the preset's variant with every node's settings replaced by
//       $styles' (nodes not named take none), for $asset, else a 3000 × 2000 image carrying its width and height
function fl_sw_sizes(string $component, string $handle, string $image, array $styles, array $options = [], ?array $nodes = null, ?AssetView $asset = null): array
{
    $preset = ShippedPresetSource::shipped()->byHandle($component, $handle);
    if (!$preset instanceof Preset) {
        throw new RuntimeException("No shipped preset {$component}/{$handle}.");
    }
    $settings = $preset->settings;
    $settings['nodes'] = $nodes ?? array_map(static fn (array $style): array => ['style' => $style], $styles);
    $h = RenderHarness::make($options);
    $c = $h->engine->context($component, $preset, ['mode' => RenderEngine::MODE_SITE, 'settings' => $settings])['vars']['c'];

    return $h->engine->imageSizes($c, $image, $asset ?? new AssetView('/uploads/a.jpg', width: 3000, height: 2000), $asset === null || ($asset->width !== null && $asset->height !== null));
}

// Pre:  as fl_sw_sizes()
// Post: returns its sizes alone
function fl_sw(string $component, string $handle, string $image, array $styles, array $options = []): string
{
    return fl_sw_sizes($component, $handle, $image, $styles, $options)['sizes'];
}

// Pre:  $imageCol and $image are the styles of the hero's image column and image
// Post: returns the sizes of a hero image whose content is a column on phones and a row from lg
function fl_sw_hero(array $imageCol, array $image, array $content = [], array $options = []): string
{
    return fl_sw('hero', 'split', 'image', [
        'section' => ['imageWidth' => 'full'],
        'content' => FL_SW_CONTENT + ['containerDisplay' => 'flex', 'flexDirection' => ['base' => 'column', 'lg' => 'row']] + $content,
        'imageCol' => $imageCol,
        'image' => $image,
    ], $options);
}

describe('a slot\'s widths', function () {
    it('gives each range of a three-column grid a third of the content, less the gaps', function () {
        $sizes = fl_sw_sizes('feature', 'feature-grid', 'image', [
            'section' => FL_SW_CONTENT,
            'grid' => ['containerDisplay' => 'grid', 'gridCols' => ['base' => '1', 'md' => '3'], 'gap' => 'lg'],
            'image' => ['imageWidth' => 'full'],
        ]);

        // 1280 - 48 = 1232 px of content: (1232 - 2 × 32) / 3 = 389.33 px a column from 80rem.
        expect($sizes['sizes'])->toBe('(min-width: 80rem) 390px, (min-width: 48rem) calc(33.34vw - 37px), calc(100vw - 48px)')
            ->and($sizes['widest'])->toBe(720.0);
    });

    it('gives a third of a row to a column a third wide, and the whole content where the row is a column', function () {
        expect(fl_sw_hero(['imageWidth' => ['base' => 'full', 'lg' => '1/3'], 'flexShrink' => 'shrink-0'], ['imageWidth' => 'full']))
            ->toBe('(min-width: 80rem) 411px, (min-width: 64rem) calc(33.34vw - 16px), calc(100vw - 48px)');
    });

    it('keeps a fixed width wherever it sits, even in a column sized by its content', function () {
        $sizes = fl_sw_sizes('hero', 'split', 'image', [
            'content' => FL_SW_CONTENT + ['containerDisplay' => 'flex', 'flexDirection' => 'column', 'alignItems' => 'center'],
            'image' => ['imageWidth' => '48'],
        ]);

        expect($sizes)->toBe(['sizes' => '12rem', 'widest' => 192.0, 'cover' => null]);
    });

    it('reads on below a node sized by its content from a node of a fixed width, which nothing around it changes', function () {
        // A brand's logo box, 8rem less 1rem of padding each side, in a row that wraps, itself an item of a row with no
        // width or basis of its own, so sized by its content.
        $styles = [
            'section' => ['maxWidth' => 'section', 'containerDisplay' => 'flex'],
            'wrapper' => ['containerDisplay' => 'flex', 'flexWrap' => 'wrap', 'justifyContent' => 'center'],
            'item' => ['imageWidth' => '32', 'paddingX' => 'md', 'containerDisplay' => 'flex', 'alignItems' => 'center'],
            'image' => ['imageWidth' => 'full', 'imageHeight' => '8', 'objectFit' => 'contain'],
        ];

        // A full-width item leaves the slot unread: the contained logo is then bounded by its 2rem height alone.
        expect(fl_sw_sizes('brands', 'row', 'image', $styles))->toBe(['sizes' => 'calc(8rem - 32px)', 'widest' => 96.0, 'cover' => null])
            ->and(fl_sw('brands', 'row', 'image', ['item' => ['imageWidth' => 'full'] + $styles['item']] + $styles))->toBe('3rem');
    });

    it('reads no width from an inline node, since an inline box takes none: the image fills the block around it', function () {
        expect(fl_sw('hero', 'split', 'image', [
            'section' => ['maxWidth' => 'section', 'centerX' => 'auto'],
            'content' => ['containerDisplay' => 'inline-text', 'imageWidth' => '96'],
            'image' => ['imageWidth' => 'full'],
        ]))->toBe('(min-width: 80rem) 1280px, 100vw');
    });

    it('takes a logo\'s width from its height and its file\'s ratio', function () {
        expect(fl_sw_hero([], ['imageWidth' => 'auto', 'imageHeight' => '12']))->toBe('4.5rem');
    });

    it('leaves at 100vw a range where a node around the image is as wide as its content', function () {
        // From lg the column is an item of a row with no width or basis of its own: as wide as its content.
        expect(fl_sw_hero(['imageWidth' => ['base' => 'full', 'lg' => 'auto']], ['imageWidth' => 'full']))
            ->toBe('(min-width: 64rem) 100vw, calc(100vw - 48px)');
    });

    it('bounds an image that contains its picture in a height of its own by that height and its file\'s ratio, where its slot is unread', function () {
        // An icon in a box sized by its content: with 100vw, Safari 18 took the window's width as its natural width and
        // widened that box to it; its picture is never drawn wider than 2.25rem × 1.5. A zoom around it leaves that natural
        // width, which would widen the box in Safari 18 by the zoom.
        $column = ['imageWidth' => ['base' => 'full', 'lg' => 'auto']];
        $icon = ['imageWidth' => 'full', 'imageHeight' => '9'];

        expect(fl_sw_hero($column, $icon + ['objectFit' => 'contain']))->toBe('(min-width: 64rem) 3.375rem, calc(100vw - 48px)')
            ->and(fl_sw_hero($column + ['scale' => ['hover' => '110']], $icon + ['objectFit' => 'contain']))->toBe('(min-width: 64rem) 3.375rem, calc(110vw - 52px)')
            ->and(fl_sw_hero($column, $icon + ['objectFit' => 'cover']))->toBe('(min-width: 64rem) 100vw, calc(100vw - 48px)')
            ->and(fl_sw_hero($column, ['imageWidth' => 'full', 'objectFit' => 'contain']))->toBe('(min-width: 64rem) 100vw, calc(100vw - 48px)');
    });

    it('bounds a box its column does not stretch by that column and its max width, since it is sized to its content within them', function () {
        // A section centred by its auto margins, at most the Brand's 1280 px less its padding; a column centred by its
        // column's alignment, as wide as the content at most.
        expect(fl_sw('hero', 'split', 'image', [
            'section' => ['maxWidth' => 'section', 'centerX' => 'auto', 'paddingX' => 'section'],
            'image' => ['imageWidth' => 'full'],
        ]))->toBe('(min-width: 80rem) 1232px, calc(100vw - 48px)')
            ->and(fl_sw('hero', 'split', 'image', [
                'section' => ['imageWidth' => 'full'],
                'content' => FL_SW_CONTENT + ['containerDisplay' => 'flex', 'flexDirection' => 'column', 'alignItems' => 'center'],
                'image' => ['imageWidth' => 'full'],
            ]))->toBe('(min-width: 80rem) 1232px, calc(100vw - 48px)');
    });

    it('gives the /showcase cards, a grid centred in a centred section, a third of its content from lg', function () {
        // Illustrated Cards as the site dresses it: three columns from lg, the image 0.8 wide for its height and covered
        // by a 3:2 photo. From 80rem a card is (1232 - 2 × 32) / 3 - 48 = 341.33 px wide and 426.67 px high: the photo
        // is drawn 640 px wide, where every range was 187.5vw; the widest, 1260 px, just below 48rem, in one column.
        $nodes = ShippedPresetSource::shipped()->byHandle('feature', 'illustrated-cards')?->settings['nodes'];
        $nodes['grid']['style']['gridCols'] = ['base' => '1', 'md' => '2', 'lg' => '3'];
        $nodes['image']['style'] = ['objectFit' => 'cover', 'aspectRatio' => '0.8'] + $nodes['image']['style'];

        expect(fl_sw_sizes('feature', 'illustrated-cards', 'image', [], nodes: $nodes))->toBe([
            'sizes' => '(min-width: 80rem) 640px, (min-width: 64rem) calc(62.5vw - 160px), (min-width: 48rem) calc(93.75vw - 165px), calc(187.5vw - 180px)',
            'widest' => 1260.0,
            'cover' => null,
        ]);
    });

    it('leaves at 100vw a box sized to its content whose image takes a fraction of it, since that image would shrink it', function (array $content, array $imageCol) {
        // With 100vw the image is wider than any slot, so the section fills its slot; bounded at half of it, the image
        // would give the section only that half as its content's width, and the section would shrink to it.
        expect(fl_sw('hero', 'split', 'image', [
            'section' => ['maxWidth' => 'section', 'centerX' => 'auto'],
            'content' => $content,
            'imageCol' => $imageCol,
            'image' => ['imageWidth' => 'full'],
        ]))->toBe('100vw');
    })->with([
        'a width' => [[], ['imageWidth' => '1/2']],
        'a flex basis' => [['containerDisplay' => 'flex'], ['flexBasis' => '1/2']],
    ]);

    it('gives a full-bleed node (w-screen) the viewport\'s width, whatever holds it', function () {
        expect(fl_sw_sizes('hero', 'split', 'image', ['content' => FL_SW_CONTENT, 'imageCol' => ['imageWidth' => 'screen'], 'image' => ['imageWidth' => 'full']]))
            ->toBe(['sizes' => '100vw', 'widest' => null, 'cover' => null]);
    });

    it('measures an absolute image against its positioned ancestor, or the viewport when there is none', function () {
        $absolute = ['position' => 'absolute', 'insetAll' => '0', 'imageWidth' => 'full', 'imageHeight' => 'full'];

        expect(fl_sw_hero(['imageWidth' => ['base' => 'full', 'lg' => '1/3'], 'position' => 'relative'], $absolute))
            ->toBe('(min-width: 80rem) 411px, (min-width: 64rem) calc(33.34vw - 16px), calc(100vw - 48px)')
            ->and(fl_sw_hero(['imageWidth' => ['base' => 'full', 'lg' => '1/3']], $absolute))->toBe('100vw');
    });

    it('leaves every range at 100vw for a node with free classes, a style reference or a style that does not compile', function (array $imageCol) {
        $sizes = fl_sw_sizes('hero', 'split', 'image', [], nodes: [
            'content' => ['style' => FL_SW_CONTENT],
            'imageCol' => $imageCol,
            'image' => ['style' => ['imageWidth' => 'full']],
        ]);

        expect($sizes)->toBe(['sizes' => '100vw', 'widest' => null, 'cover' => null]);
    })->with([
        'free classes' => [['style' => ['imageWidth' => '1/3'], 'extra' => 'w-[37rem]']],
        'a value the registry does not know' => [['style' => ['imageWidth' => 'quarter']]],
    ]);

    it('reads the Brand\'s content width in rem exactly, and leaves out a cap in a unit it cannot bound', function () {
        $brand = static fn (string $max): Closure => static function () use ($max): array {
            $model = BrandModel::defaults();
            $model['layout'] = ['sectionPy' => '5rem', 'sectionPx' => '1.5rem', 'sectionMax' => $max];

            return $model;
        };
        $column = ['imageWidth' => ['base' => 'full', 'lg' => '1/3']];

        expect(fl_sw_hero($column, ['imageWidth' => 'full'], [], ['brand' => $brand('72rem')]))->toBe('(min-width: 64rem) 23rem, calc(100vw - 3rem)')
            ->and(fl_sw_hero($column, ['imageWidth' => 'full'], [], ['brand' => $brand('90%')]))->toBe('(min-width: 64rem) calc(33.34vw - 1rem), calc(100vw - 3rem)');
    });

    it('draws an image that covers a square box as wide as the box\'s height times its file\'s ratio', function () {
        expect(fl_sw('feature', 'feature-grid', 'image', [
            'section' => FL_SW_CONTENT,
            'grid' => ['containerDisplay' => 'grid', 'gridCols' => ['base' => '1', 'md' => '3'], 'gap' => 'lg'],
            'image' => ['imageWidth' => 'full', 'aspectRatio' => 'square', 'objectFit' => 'cover'],
        ]))->toBe('(min-width: 80rem) 584px, (min-width: 48rem) calc(50vw - 56px), calc(150vw - 72px)');
    });

    it('draws an image that covers a box 70vh high in vh below the aspect ratio where that is wider', function () {
        // 70vh × 1.5 = 105vh: wider than 100vw on a screen narrower than 1.05 times its height.
        expect(fl_sw_hero(['imageWidth' => 'full'], ['imageWidth' => 'full', 'imageHeight' => '70vh', 'objectFit' => 'cover']))
            ->toBe('(min-width: 80rem) and (max-height: 1173px) 1232px, (min-width: 80rem) 105vh, (max-aspect-ratio: 21/20) 105vh, 100vw');
    });

    it('draws a covering image of an unknown height as wide as the viewport\'s height times its ratio, and never narrower than 100vw', function () {
        expect(fl_sw_hero(['imageWidth' => 'full', 'containerDisplay' => 'flex'], ['imageWidth' => '1/2', 'objectFit' => 'cover']))
            ->toBe('(max-aspect-ratio: 3/2) 150vh, 100vw');
    });

    it('gives the runtime its file\'s ratio where a covering image\'s bound is read from the viewport\'s height, and only there', function () {
        // A box whose height nothing states, one 70vh high and a Section's background layer: each bound holds only while
        // the box is no taller than the viewport's share, which a Section of long text outgrows (HOOKS.md §24).
        $hero = static fn (array $imageCol, array $image, ?AssetView $asset = null): ?float => fl_sw_sizes('hero', 'split', 'image', [
            'section' => ['imageWidth' => 'full'],
            'content' => FL_SW_CONTENT + ['containerDisplay' => 'flex', 'flexDirection' => ['base' => 'column', 'lg' => 'row']],
            'imageCol' => $imageCol,
            'image' => $image,
        ], asset: $asset)['cover'];
        $holder = ['position' => 'relative', 'isolation' => 'isolate', 'bgRepeat' => 'no-repeat'];
        $layer = ['position' => 'absolute', 'insetAll' => '0', 'size' => 'full', 'zIndex' => '-10'];
        $unknown = ['imageWidth' => '1/2', 'objectFit' => 'cover'];

        expect($hero(['imageWidth' => 'full', 'containerDisplay' => 'flex'], $unknown))->toBe(1.5)
            ->and($hero(['imageWidth' => 'full'], ['imageWidth' => 'full', 'imageHeight' => '70vh', 'objectFit' => 'cover']))->toBe(1.5)
            ->and(fl_sw_sizes('section', 'vertical-none', 'bgVideo', ['section' => $holder + ['bgSize' => 'cover'], 'bgVideo' => $layer])['cover'])->toBe(1.5)
            ->and($hero(['imageWidth' => 'full', 'containerDisplay' => 'flex'], $unknown, new AssetView('/uploads/a.jpg', width: 1600, height: 900)))->toBe(1.7778)
            // A box of a stated height in px, a contained picture and an image that covers nothing are bounded on every
            // screen; a file of an unknown ratio has no drawing to raise its sizes to.
            ->and($hero(['imageWidth' => ['base' => 'full', 'lg' => '1/2'], 'maxHeight' => '480px'], ['imageWidth' => 'full', 'imageHeight' => 'full', 'objectFit' => 'cover']))->toBeNull()
            ->and(fl_sw_sizes('section', 'vertical-none', 'bgVideo', ['section' => $holder + ['bgSize' => 'contain'], 'bgVideo' => $layer])['cover'])->toBeNull()
            ->and($hero(['imageWidth' => '48'], ['imageWidth' => 'full']))->toBeNull()
            ->and($hero(['imageWidth' => 'full', 'containerDisplay' => 'flex'], $unknown, new AssetView('/uploads/a.jpg')))->toBeNull();
    });

    it('keeps 100vw, the value every image had, for the footer\'s split image, whose box is as high as the footer\'s content', function () {
        // From lg the panel is 2/5 of the footer's row and stretched to its height: the image would bound at 40vw.
        $preset = ShippedPresetSource::shipped()->byHandle('footer', 'split-image');

        expect(fl_sw_sizes('footer', 'split-image', 'image', [], nodes: $preset?->settings['nodes']))
            ->toBe(['sizes' => '(min-width: 64rem) and (max-aspect-ratio: 3/2) 150vh, 100vw', 'widest' => null, 'cover' => 1.5]);
    });

    it('aligns a grid item with an aspect ratio to the start by default, so its width is not its area\'s', function () {
        // Normal alignment does not stretch it: at least 300 px high, it is 450 px wide, wider than a phone's column, so
        // its width is not read and its image covers the viewport's width or 450 px. Full width, it is as high as its
        // width over 1.5 and at least 300 px: its image covers 450 px from 320 to 592 at 640.
        $grid = ['section' => ['imageWidth' => 'full'], 'content' => FL_SW_CONTENT + ['containerDisplay' => 'grid']];
        $image = ['imageWidth' => 'full', 'imageHeight' => 'full', 'objectFit' => 'cover'];

        expect(fl_sw('hero', 'split', 'image', $grid + ['imageCol' => ['aspectRatio' => '18/12', 'minHeight' => '300px'], 'image' => $image]))
            ->toBe('(min-width: 40rem) 100vw, calc(59.38vw + 260px)')
            ->and(fl_sw('hero', 'split', 'image', $grid + ['imageCol' => ['imageWidth' => 'full', 'aspectRatio' => '18/12', 'minHeight' => '300px'], 'image' => $image]))
            ->toBe('(min-width: 80rem) 1232px, (min-width: 40rem) calc(100vw - 48px), calc(44.38vw + 308px)');
    });
    it('raises a box\'s height to its min height, so a covering image is never bounded by the smaller one', function () {
        // The box is 10rem high but at least 20rem: its image covers 20rem × 1.5 = 480 px, wider than a phone's column.
        // From 320 to 640 px the bound is the line from 480 px to 592 px, above both the column and 480 px between.
        expect(fl_sw_hero(['imageWidth' => 'full', 'imageHeight' => '40', 'minHeight' => '80'], ['imageWidth' => 'full', 'imageHeight' => 'full', 'objectFit' => 'cover']))
            ->toBe('(min-width: 80rem) 1232px, (min-width: 40rem) calc(100vw - 48px), calc(35vw + 368px)');
    });

    it('caps a box\'s height at its max height, a stretched one included, so a covering image has a bound', function () {
        // From lg the column is half the row, stretched to the row's height, at most 480 px: its image covers 720 px.
        expect(fl_sw_hero(['imageWidth' => ['base' => 'full', 'lg' => '1/2'], 'maxHeight' => '480px'], ['imageWidth' => 'full', 'imageHeight' => 'full', 'objectFit' => 'cover']))
            ->toBe('(min-width: 64rem) 720px, (min-width: 48rem) calc(100vw - 48px), 720px');
    });

    it('takes a box whose min height cannot be weighed against its height as of an unknown height', function () {
        // max(300px, 100vh) is no length a bound can hold: the image covers a box of the viewport's height.
        expect(fl_sw_hero(['imageWidth' => 'full', 'imageHeight' => '300px', 'minHeight' => 'screen'], ['imageWidth' => 'full', 'imageHeight' => 'full', 'objectFit' => 'cover']))
            ->toBe('(max-aspect-ratio: 3/2) 150vh, 100vw');
    });

    it('draws a covering image as wide as its box\'s height times its file\'s ratio also where its width is not read', function () {
        // The minimal carousel's slides are a fraction of a track in a root sized by its content: their widths are not
        // read, but an image 18rem high covers 27rem, wider than a phone. The split showcase's column is 3:2, at least
        // 20rem high and as wide as the content up to md: its image covers 480 px on a phone, then the line to 592 px
        // at 640 px; from lg the column is half a row in a section sized by its content, unread. The featured grid's
        // image column is 3:2 and at least 300 px high on phones (450 px covered, then the line to 592 px), and from md
        // as high as the text beside it, at most 640 px: 960 px covered, wider than its half of the content.
        $sizes = static function (string $component, string $handle, string $image): array {
            $preset = ShippedPresetSource::shipped()->byHandle($component, $handle);

            return fl_sw_sizes($component, $handle, $image, [], nodes: $preset?->settings['nodes']);
        };

        expect($sizes('carousel', 'minimal', 'image'))->toBe(['sizes' => '(min-width: 40rem) 100vw, calc(65vw + 224px)', 'widest' => null, 'cover' => null])
            ->and($sizes('feature', 'split-showcase', 'image'))->toBe(['sizes' => '(min-width: 64rem) 100vw, (min-width: 40rem) calc(100vw - 48px), calc(35vw + 368px)', 'widest' => null, 'cover' => null])
            ->and($sizes('entries', 'featured-grid', 'featuredImage'))
            ->toBe(['sizes' => '(min-width: 48rem) 960px, (min-width: 40rem) calc(100vw - 48px), calc(44.38vw + 308px)', 'widest' => 960.0, 'cover' => null]);
    });

    it('keeps a flex column\'s image of a fixed height at least that height times its ratio wide, so it is never squeezed (Area\'s hero)', function () {
        // 453 px × 1.5 = 679.5 px. From 40rem the content (100vw - 48 px) passes it at 727.5 px: the bound is the line
        // from 679.5 px at 640 px to 720 px at 768 px, above both in between.
        expect(fl_sw_hero(['imageWidth' => 'full', 'containerDisplay' => 'flex', 'flexDirection' => 'column'], ['imageWidth' => 'full', 'imageHeight' => '453px']))
            ->toBe('(min-width: 80rem) 1232px, (min-width: 48rem) calc(100vw - 48px), (min-width: 40rem) calc(31.65vw + 477px), 680px');
    });

    it('fits a background layer\'s image as its holder\'s background, whatever the layer\'s own fit', function () {
        // The layer covers its holder's box, the Section, whose height nothing states: a cover of it is the viewport's
        // height times the file's ratio, never less than 100vw; contained, it is the box's width.
        $holder = ['position' => 'relative', 'isolation' => 'isolate', 'bgRepeat' => 'no-repeat'];
        $layer = ['position' => 'absolute', 'insetAll' => '0', 'size' => 'full', 'zIndex' => '-10'];

        expect(fl_sw('section', 'vertical-none', 'bgVideo', ['section' => $holder + ['bgSize' => 'cover'], 'bgVideo' => $layer + ['objectFit' => 'contain']]))->toBe('(max-aspect-ratio: 3/2) 150vh, 100vw')
            ->and(fl_sw('section', 'vertical-none', 'bgVideo', ['section' => $holder + ['bgSize' => 'contain'], 'bgVideo' => $layer + ['objectFit' => 'cover']]))->toBe('100vw');
    });

    it('widens what a hover zoom draws, a step or an exact percentage', function () {
        expect(fl_sw_hero(['imageWidth' => '48', 'scale' => ['base' => '100', 'hover' => '110']], ['imageWidth' => 'full']))->toBe('13.2rem')
            ->and(fl_sw_hero(['imageWidth' => '48', 'scale' => ['base' => '100', 'hover' => '125%']], ['imageWidth' => 'full']))->toBe('15rem');
    });

    it('widens a picture a parallax draws larger With the scroll, while the Brand keeps the parallax\'s keyframes', function () {
        $rewritten = BrandModel::defaults();
        foreach ($rewritten['motions'] as $i => $motion) {
            if ($motion['slug'] === 'parallax-10') {
                $rewritten['motions'][$i]['keyframes'] = BrandMotions::parse('from { opacity: 0 } to { opacity: 1 }');
            }
        }
        $col = ['imageWidth' => '48'];

        expect(fl_sw_hero($col, ['imageWidth' => 'full', 'motion' => 'parallax-10', 'motionTrigger' => 'scroll']))->toBe('13.2rem')
            ->and(fl_sw_hero($col, ['imageWidth' => 'full', 'motion' => ['base' => 'parallax-5', 'lg' => 'parallax-15'], 'motionTrigger' => 'scroll']))->toBe('13.8rem')
            ->and(fl_sw_hero(['imageWidth' => '48', 'scale' => ['hover' => '110']], ['imageWidth' => 'full', 'motion' => 'parallax-10', 'motionTrigger' => 'scroll']))->toBe('14.52rem')
            // Played on a clock it ends at its last keyframe, still drawn larger, but only With the scroll is it a parallax.
            ->and(fl_sw_hero($col, ['imageWidth' => 'full', 'motion' => 'parallax-10']))->toBe('12rem')
            ->and(fl_sw_hero($col, ['imageWidth' => 'full', 'motion' => 'parallax-10', 'motionTrigger' => 'scroll'], [], ['brand' => static fn (): array => $rewritten]))->toBe('12rem');
    });

    it('leaves a template the site overrides at 100vw, since its markup is no longer the manifest\'s', function () {
        $overridden = static fn (string $template): bool => $template === RenderEngine::templateName('hero', 'default');

        expect(fl_sw_sizes('hero', 'split', 'image', ['image' => ['imageWidth' => '48']], ['overridden' => $overridden]))->toBe(['sizes' => '100vw', 'widest' => null, 'cover' => null]);
    });
});

describe('the shipped templates', function () {
    it('nest every image\'s nodes as their manifest does, with no element of their own between them', function () {
        $library = RenderHarness::library();
        $misnested = [];
        foreach (ShippedPresetSource::shipped()->all() as $preset) {
            $states = $library->get($preset->component)->previewStateKeys();
            $xpath = fl_rd_dom((string) RenderHarness::make()->engine->renderPreset($preset->component, $preset, ['mode' => RenderEngine::MODE_PREVIEW, 'states' => $states]));
            foreach ($xpath->query('//img[@data-fl-node]') as $img) {
                $root = $xpath->query('ancestor-or-self::*[@data-fl-component][1]', $img)->item(0);
                $component = $library->get((string) $root?->getAttribute('data-fl-component'));
                $owner = ShippedPresetSource::shipped()->byUid((string) $root?->getAttribute('data-fl-preset')) ?? $preset;
                $expected = $component === null ? [] : $component->ancestorsOf($owner->variant, $img->getAttribute('data-fl-node'));
                $actual = [];
                for ($element = $img->parentNode; $element instanceof DOMElement && $element !== $root?->parentNode; $element = $element->parentNode) {
                    $actual[] = $element->getAttribute('data-fl-node');
                }
                if ($actual !== $expected) {
                    $misnested[] = "{$preset->component}/{$preset->handle} " . $img->getAttribute('data-fl-node') . ': ' . implode(' < ', $actual);
                }
            }
        }

        expect(array_values(array_unique($misnested)))->toBe([]);
    });
});
