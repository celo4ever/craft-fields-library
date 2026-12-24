<?php

use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once __DIR__ . '/support.php';

// The hero reference template (src/components/hero/templates/default.twig) and the fragments it uses.

describe('hero · default in preview mode', function () {
    it('renders every hero preset with the v1 structure and the node hooks', function (string $handle) {
        $assets = new ArrayAssetSource(['41a4497d-f427-4030-8443-7e332b792c6f' => new AssetView('/uploads/599.jpg', '599', 1600, 900)]);
        $h = RenderHarness::make(['assets' => $assets]);
        $preset = $h->presets->byHandle('hero', $handle);
        $html = (string) $h->engine->renderPreset('hero', $preset, ['mode' => 'preview']);
        $x = fl_rd_dom($html);
        $root = $x->query('/html/body/div[@id="r"]/div')->item(0);
        $shown = static fn (string $id): bool => fl_rd_shown($preset->settings, $id);

        expect($root->getAttribute('data-fl-node'))->toBe('section')
            ->and(explode(' ', $root->getAttribute('class')))->toContain('relative')
            ->and($x->query('//h1[@data-fl-node="heading.title"]')->item(0)?->textContent)->toBe('The platform modern teams build on')
            ->and($x->query('//p[@data-fl-node="heading.subtitle"]')->length)->toBe(1)
            ->and($x->query('//div[@data-fl-node="heading.description"]')->length)->toBe($shown('heading.description') ? 1 : 0)
            ->and($x->query('//p[@data-fl-node="heading.description"]')->length)->toBe(0)
            ->and($x->query('//a[@data-fl-node="button"]')->length)->toBe($shown('buttonsRow') ? 2 : 0)
            ->and($x->query('//div[@data-fl-node="imageCol"]')->length)->toBe($shown('imageCol') ? 1 : 0)
            ->and($x->query('//*[@data-fl-node and not(@data-fl-node="section" or @data-fl-node="content" or @data-fl-node="titlesCol" or starts-with(@data-fl-node, "heading.") or @data-fl-node="buttonsRow" or @data-fl-node="button" or @data-fl-node="imageCol" or @data-fl-node="image")]')->length)->toBe(0)
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
        if ($shown('imageCol')) {
            expect($x->query('//img[@data-fl-node="image"]')->item(0)?->getAttribute('src'))->toBe(
                ($preset->settings['samples']['visual'] ?? null) === '41a4497d-f427-4030-8443-7e332b792c6f' ? '/uploads/599.jpg' : AssetView::picture(1)->url,
            );
        }
    })->with(['split', 'centered', 'full-screen']);
});

describe('hero · default on the site', function () {
    it('renders the /engine hero block as v1 does, but for the N3 description div', function () {
        $html = (string) RenderHarness::make()->engine->renderBlock(fl_rd_hero_block(fields: ['fl_hero_dropdown' => '88dd1d99-290b-4047-9a83-bd755bce7b5e']));
        $x = fl_rd_dom($html);
        $root = $x->query('/html/body/div[@id="r"]/div')->item(0);
        $background = $x->query('/html/body/div[@id="r"]/div/img')->item(0);

        // The entry's background image covers the root once, so its background layer draws it as an <img>.
        expect($root->hasAttribute('style'))->toBeFalse()
            ->and(explode(' ', $root->getAttribute('class')))->toEqualCanonicalizing(['relative', 'isolate', 'w-screen', 'ml-[50%]', '-translate-x-1/2', 'min-h-screen', 'flex', 'items-center', 'justify-center', 'data-[fl-media=video]:pb-15', 'bg-cover', 'bg-center', 'bg-no-repeat'])
            ->and([$background?->getAttribute('src'), $background?->getAttribute('alt')])->toBe(['/uploads/112-1600x900.jpg', ''])
            ->and($background === $root->firstChild)->toBeTrue()
            ->and($x->query('//h1')->item(0)->textContent)->toBe('Estudio Vela')
            ->and($x->query('//h1/following-sibling::div[1]')->item(0)->textContent)->toBe('Diseñamos edificios.')
            ->and(explode(' ', $x->query('//a')->item(0)->getAttribute('class')))->toContain('inline-flex', 'items-center', 'w-fit', 'justify-start', 'bg-[var(--fl-primary-500)]')
            ->and($x->query('//a')->item(0)->getAttribute('href'))->toBe('https://example.com/proyectos')
            ->and($x->query('//*[@data-fl-node]')->length)->toBe(0)
            ->and(trim($x->query('//div[contains(@class, "mt-14")]')->item(0)->textContent))->toBe('');
    });

    it('skips empty heading parts (N25) and keeps link suffixes and attributes (N5)', function () {
        $block = fl_rd_hero_block([
            'fl_subtitle_field' => new FakeElement(null, null, ['fl_inline_text' => null]),
            'fl_description_field' => new FakeElement(null, null, ['fl_simple_rich_text' => new Markup('<p>One</p><p>Two</p>', 'UTF-8')]),
            'fl_link_collection' => new FakeQuery([new FakeElement(1, 'fl_entry_normalLink', ['fl_link' => new FakeLink('/about', 'About', '_blank', '#team', ['title' => 'Team', 'class' => 'own'])])]),
        ], fields: ['fl_hero_dropdown' => 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7']);
        $x = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock($block));
        $a = $x->query('//a')->item(0);

        expect($x->query('//h1/following-sibling::p')->length)->toBe(0)
            ->and($x->query('//h1/following-sibling::div[1]/p')->length)->toBe(2)
            ->and($a->getAttribute('href'))->toBe('/about#team')
            ->and($a->getAttribute('target'))->toBe('_blank')
            ->and($a->getAttribute('rel'))->toBe('noopener noreferrer')
            ->and($a->getAttribute('title'))->toBe('Team')
            // The entry's class draws nothing: the link's look is its node's (P15).
            ->and(explode(' ', $a->getAttribute('class')))->toContain('inline-flex')
            ->and(explode(' ', $a->getAttribute('class')))->not->toContain('own');
    });

    it('renders no colour from content when the switch is on without an asset', function () {
        $html = (string) RenderHarness::make()->engine->renderBlock(fl_rd_hero_block(background: ['fl_color' => '#000000', 'fl_image_video' => new FakeQuery([])]));
        $root = fl_rd_dom($html)->query('/html/body/div[@id="r"]/div')->item(0);

        expect($root->hasAttribute('style'))->toBeFalse()
            ->and($root->getAttribute('class'))->not->toContain('#');
    });

    it('inlines an SVG visual with the image node classes (K5), an image named by its alt', function () {
        $svg = new FakeAsset('/v.svg', 'Visual', null, 361, 81, 'image', 'image/svg+xml');
        $h = RenderHarness::make(['svg' => static fn (object $a): string => '<svg width="361" height="81"><path/></svg>']);
        $html = (string) $h->engine->renderBlock(fl_rd_hero_block(background: ['fl_image_video' => new FakeQuery([])], fields: ['fl_hero_dropdown' => 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7', 'fl_image_video' => new FakeQuery([$svg])]));

        expect($html)->toContain('<svg width="361" height="81" class="w-full h-auto relative rounded-[var(--fl-radius-lg)] object-contain object-center fl-role-media" role="img" aria-label="Visual"><path/></svg>')
            ->and($html)->not->toContain('<img');
    });

    it('hides an SVG visual with no alt from assistive technology, as an <img alt=""> is', function () {
        $svg = new FakeAsset('/v.svg', null, null, 361, 81, 'image', 'image/svg+xml');
        $h = RenderHarness::make(['svg' => static fn (object $a): string => '<svg width="361" height="81"><path/></svg>']);
        $html = (string) $h->engine->renderBlock(fl_rd_hero_block(fields: ['fl_hero_dropdown' => 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7', 'fl_image_video' => new FakeQuery([$svg])]));

        expect($html)->toContain('<svg width="361" height="81" class="w-full h-auto relative rounded-[var(--fl-radius-lg)] object-contain object-center fl-role-media" aria-hidden="true"><path/></svg>')
            ->and($html)->not->toContain('role="img"');
    });
});

describe('template overrides', function () {
    it('prefers a site file under templates/_fl/ over the plugin template', function () {
        $dir = sys_get_temp_dir() . '/fl-rd-override-' . getmypid();
        @mkdir($dir . '/_fl/hero/templates', 0777, true);
        @mkdir($dir . '/_fl/_fragments', 0777, true);
        file_put_contents($dir . '/_fl/hero/templates/default.twig', '<section {{ fl.attrs(c, \'section\') }}>{% include \'_fl/_fragments/heading.twig\' with {c: c, p: p, t: t, fl: fl, meta: meta, id: \'heading\'} only %}</section>');
        file_put_contents($dir . '/_fl/_fragments/heading.twig', '<h1 class="site-heading">{{ p[id].title }}</h1>');
        try {
            $h = RenderHarness::make(['overrideDir' => $dir]);
            $html = (string) $h->engine->renderPreset('hero', null, ['mode' => 'preview']);

            expect($html)->toStartWith('<section')
                ->and($html)->toContain('<h1 class="site-heading">The platform modern teams build on</h1>');
        } finally {
            @unlink($dir . '/_fl/hero/templates/default.twig');
            @unlink($dir . '/_fl/_fragments/heading.twig');
        }
    });
});
