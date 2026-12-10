<?php

use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once dirname(__DIR__) . '/support.php';

// The section template (src/components/section/templates/default.twig): the sections-engine wrapper, its
// heading and its nested module blocks (RI §2.13).

// Pre:  $fields overrides the Section block's fields; $background the fl_background_content fields
// Post: returns a Section Matrix block like the showcase's, holding one hero module block
function fl_rc_section_block(array $fields = [], array $background = []): FakeElement
{
    $background += ['fl_image_video' => new FakeQuery([])];

    return new FakeElement(5315, 'fl_section_module', $fields + [
        'fl_section_dropdown' => 'd7051dff-9322-42c1-bd3e-67191b4c36d1',
        'fl_section_titles' => fl_rd_block([
            'fl_chip_field' => fl_rd_block(['fl_simpleLabel' => 'Hero']),
            'fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Split')]),
            'fl_subtitle_field' => fl_rd_block(['fl_inline_text' => null]),
            'fl_description_field' => fl_rd_block(['fl_simple_rich_text' => new Markup('<p>One</p><p>Two</p>', 'UTF-8')]),
        ]),
        'fl_modules_engine' => new FakeQuery([fl_rd_hero_block()]),
        'fl_assets_content' => fl_rd_block(['fl_background_content' => fl_rd_block($background)]),
    ]);
}

describe('section · default in preview mode', function () {
    it('renders every section preset with the v1 structure and the node hooks', function (string $handle) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('section', $handle);
        $context = $h->engine->context('section', $preset, ['mode' => 'preview']);
        $html = (string) $h->engine->renderPreset('section', $preset, ['mode' => 'preview']);
        $x = fl_rd_dom($html);
        $heading = fl_rd_shown($preset->settings, 'heading');

        expect($context['template'])->toBe('_fl/section/templates/default.twig')
            ->and($x->query('/html/body/div[@id="r"]/section[@data-fl-node="section"]/div[@data-fl-node="content"]')->length)->toBe(1)
            ->and($x->query('//div[@data-fl-node="content"]/div[@data-fl-node="heading"]')->length)->toBe($heading ? 1 : 0)
            ->and($x->query('//div[@data-fl-node="heading"]/span[@data-fl-node="heading.chip"]')->item(0)?->textContent)->toBe($heading ? 'New' : null)
            ->and($x->query('//div[@data-fl-node="heading"]/h2[@data-fl-node="heading.title"]')->item(0)?->textContent)->toBe($heading ? 'Section Title' : null)
            ->and($x->query('//div[@data-fl-node="heading"]/p[@data-fl-node="heading.subtitle"]')->length)->toBe($heading ? 1 : 0)
            ->and($x->query('//div[@data-fl-node="heading"]/div[@data-fl-node="heading.description"]')->length)->toBe($heading ? 1 : 0)
            ->and($x->query('//p[@data-fl-node="heading.description"]')->length)->toBe(0)
            ->and($x->query('//div[@data-fl-node="content"]/div[@data-fl-node="modules"]')->length)->toBe(1)
            ->and($x->query('//div[@data-fl-node="modules"]/*')->length)->toBe(0)
            ->and($x->query('//section[@id]')->length)->toBe(0)
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
    })->with(['vertical-none', 'vertical-default', 'vertical-wide', 'band-dark-wave', 'band-slant']);
});

describe('section · default with samples', function () {
    it('previews the background sample as the entry background, through --fl-bg where the Section sets no Image size', function () {
        $assets = new ArrayAssetSource(['bg' => new AssetView('/uploads/bg.jpg', 'Bg', 1600, 900)]);
        $html = (string) RenderHarness::make(['assets' => $assets])->engine->renderPreset('section', null, ['mode' => 'preview', 'settings' => ['samples' => ['background' => 'bg']]]);
        $section = fl_rd_dom($html)->query('/html/body/div[@id="r"]/section')->item(0);

        expect(explode(' ', $section->getAttribute('class')))->toContain('bg-[image:var(--fl-bg)]')
            ->and($section->getAttribute('style'))->toBe("--fl-bg:url('/uploads/bg.jpg')");
    });

    it('previews it in its background layer\'s <img> where the Section covers its box with it, a node whose style change the server renders', function () {
        $assets = new ArrayAssetSource(['bg' => new AssetView('/uploads/bg.jpg', 'Bg', 1600, 900)]);
        $h = RenderHarness::make(['assets' => $assets]);
        $preset = $h->presets->byHandle('section', 'vertical-none');
        $x = fl_rd_dom((string) $h->engine->renderPreset('section', $preset, ['mode' => 'preview', 'settings' => ['samples' => ['background' => 'bg']] + $preset->settings]));
        $section = $x->query('/html/body/div[@id="r"]/section')->item(0);
        $image = $x->query('/html/body/div[@id="r"]/section/img')->item(0);

        expect($section->hasAttribute('style'))->toBeFalse()
            ->and(explode(' ', $section->getAttribute('class')))->not->toContain('bg-[image:var(--fl-bg)]')
            ->and([$image?->getAttribute('src'), $image?->getAttribute('data-fl-node'), $image?->hasAttribute('data-fl-server')])->toBe(['/uploads/bg.jpg', 'bgVideo', true])
            ->and(explode(' ', $image->getAttribute('data-fl-static')))->toContain('object-cover', 'object-center', 'rounded-[inherit]');
    });
});

describe('section · default on the site', function () {
    it('renders its heading and its module blocks, the description in a div (N3) and empty parts skipped (N25)', function () {
        $html = (string) RenderHarness::make()->engine->renderBlock(fl_rc_section_block(['fl_section_dropdown' => '37cb81f5-75cf-4e79-bcba-de3aba76ec3f']));
        $x = fl_rd_dom($html);
        $section = $x->query('/html/body/div[@id="r"]/section')->item(0);

        expect(explode(' ', $section->getAttribute('class')))->toContain('pt-[var(--fl-section-py)]')
            ->and($section->hasAttribute('style'))->toBeFalse()
            ->and($x->query('//section/div/div[1]/span')->item(0)->textContent)->toBe('Hero')
            ->and($x->query('//section/div/div[1]/h2')->item(0)->textContent)->toBe('Split')
            ->and($x->query('//section/div/div[1]/p')->length)->toBe(0)
            ->and($x->query('//section/div/div[1]/div/p')->length)->toBe(2)
            ->and($x->query('//section/div/div[2]/div//h1')->item(0)?->textContent)->toBe('Estudio Vela')
            ->and($x->query('//*[@data-fl-node]')->length)->toBe(0);
    });

    it('renders the anchor the entry gives as the section\'s id, so a link to #contact jumps to it, and no id without one', function () {
        $anchored = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock(fl_rc_section_block(['fl_anchor' => 'contact'])));
        $plain = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock(fl_rc_section_block()));

        expect($anchored->query('/html/body/div[@id="r"]/section')->item(0)?->getAttribute('id'))->toBe('contact')
            ->and($plain->query('//section[@id]')->length)->toBe(0);
    });

    it('still renders the modules of a Section without a preset, with no placeholder box (N14)', function () {
        $html = (string) RenderHarness::make()->engine->renderBlock(fl_rc_section_block(['fl_section_dropdown' => null]));

        expect($html)->toContain('Estudio Vela')
            ->and($html)->not->toContain('No style selected');
    });

    it('renders the entry background as its layer\'s <img>, and the content hover pair through --fl-bg variables (N1)', function () {
        $assets = new ArrayAssetSource([FL_RD_SECTION_HOVER_ASSET => new AssetView('/uploads/hover.jpg')]);
        $block = fl_rc_section_block(background: ['fl_image_video' => new FakeQuery([new FakeAsset('/uploads/grid.png')])]);
        $h = RenderHarness::make(['assets' => $assets]);
        $x = fl_rd_dom((string) $h->engine->renderBlock($block, ['settings' => fl_rd_section_hover($h)]));
        $section = $x->query('/html/body/div[@id="r"]/section')->item(0);
        $content = $x->query('/html/body/div[@id="r"]/section/div')->item(0);

        // The Section covers its box with the image once, so its background layer draws it (PERFORMANCE.md §4).
        expect(explode(' ', $section->getAttribute('class')))->toContain('bg-cover', 'bg-center', 'bg-no-repeat')
            ->and(explode(' ', $section->getAttribute('class')))->not->toContain('bg-[image:var(--fl-bg)]')
            ->and($section->hasAttribute('style'))->toBeFalse()
            ->and($x->query('/html/body/div[@id="r"]/section/img')->item(0)?->getAttribute('src'))->toBe('/uploads/grid.png')
            ->and(explode(' ', $content->getAttribute('class')))->toContain('hover:bg-[image:var(--fl-bg-hover)]')
            ->and($content->getAttribute('style'))->toBe("--fl-bg-hover:url('/uploads/hover.jpg')")
            ->and($section->getAttribute('class') . $content->getAttribute('class'))->not->toContain('url(');
    });

    it('renders no background without an image or video, and never a colour from content', function () {
        $section = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock(fl_rc_section_block(background: ['fl_color' => '#000000'])))->query('/html/body/div[@id="r"]/section')->item(0);

        expect($section->hasAttribute('style'))->toBeFalse()
            ->and($section->getAttribute('class'))->not->toContain('#')
            ->and($section->getAttribute('class'))->not->toContain('bg-[image:var(--fl-bg)]');
    });

    it('renders a stored switch-off background\'s image: picking one is what shows it', function () {
        $block = fl_rc_section_block(background: ['fl_light_switch' => false, 'fl_image_video' => new FakeQuery([new FakeAsset('/uploads/grid.png')])]);
        $image = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock($block))->query('/html/body/div[@id="r"]/section/img')->item(0);

        expect($image?->getAttribute('src'))->toBe('/uploads/grid.png');
    });
});

describe('section · popup (docs/specs/POPUPS.md)', function () {
    it('renders a closed dialog named by its title, its id the anchor and its opening and frequency as hooks, Close first in its panel', function () {
        $html = (string) RenderHarness::make()->engine->renderBlock(fl_rc_section_block(['fl_anchor' => 'newsletter']), ['variant' => 'popup']);
        $x = fl_rd_dom($html);
        $dialog = $x->query('/html/body/div[@id="r"]/dialog')->item(0);

        expect($dialog?->getAttribute('id'))->toBe('newsletter')
            ->and($dialog->getAttribute('aria-label'))->toBe('Split')
            ->and($dialog->hasAttribute('open'))->toBeFalse()
            ->and($dialog->hasAttribute('data-fl-open'))->toBeFalse()
            ->and($dialog->hasAttribute('data-fl-pinned'))->toBeFalse()
            ->and([$dialog->getAttribute('data-fl-popup'), $dialog->getAttribute('data-fl-popup-opens'), $dialog->getAttribute('data-fl-popup-delay'), $dialog->getAttribute('data-fl-popup-depth'), $dialog->getAttribute('data-fl-popup-shows'), $dialog->getAttribute('data-fl-popup-days')])
            ->toBe(['', 'link', '5', '50', 'always', '7'])
            ->and(explode(' ', $dialog->getAttribute('class')))->toContain('fixed', 'not-data-fl-open:hidden')
            ->and($x->query('//dialog/div/*[1]')->item(0)?->nodeName)->toBe('button')
            ->and($x->query('//dialog/div/button[@data-fl-popup-close][@type="button"][@aria-label="Close"]/svg[@aria-hidden="true"]')->length)->toBe(1)
            ->and($x->query('//dialog/div//h2')->item(0)?->textContent)->toBe('Split')
            ->and($x->query('//dialog/div/div[last()]//h1')->item(0)?->textContent)->toBe('Estudio Vela');
    });

    it('takes an id of its own without an anchor, and a plain name without a title', function () {
        $block = fl_rc_section_block(['fl_section_titles' => fl_rd_block([
            'fl_chip_field' => fl_rd_block(['fl_simpleLabel' => null]),
            'fl_title_field' => fl_rd_block(['fl_inline_text' => null]),
            'fl_subtitle_field' => fl_rd_block(['fl_inline_text' => null]),
            'fl_description_field' => fl_rd_block(['fl_simple_rich_text' => null]),
        ])]);
        $dialog = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock($block, ['variant' => 'popup']))->query('//dialog')->item(0);

        expect($dialog?->getAttribute('id'))->toBe('fl-section-5315-popup')
            ->and($dialog->getAttribute('aria-label'))->toBe('Popup');
    });

    it('previews open and pinned, so the editor shows it and the runtime leaves it alone, both its layer and its panel marked open', function () {
        $html = (string) RenderHarness::make()->engine->renderPreset('section', null, ['mode' => 'preview', 'variant' => 'popup']);
        $x = fl_rd_dom($html);
        $dialog = $x->query('/html/body/div[@id="r"]/dialog')->item(0);

        expect($dialog?->hasAttribute('open'))->toBeTrue()
            ->and($dialog->getAttribute('data-fl-pinned'))->toBe('popup')
            ->and($dialog->hasAttribute('data-fl-open'))->toBeTrue()
            ->and($x->query('//dialog/div[@data-fl-open]')->length)->toBe(1)
            ->and($dialog->getAttribute('data-fl-node'))->toBe('popup');
    });
});
