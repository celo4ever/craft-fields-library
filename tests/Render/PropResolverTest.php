<?php

use celo4ever\fieldslibrary\render\ListResolver;
use celo4ever\fieldslibrary\render\SiteReader;
use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\render\views\BackgroundView;
use celo4ever\fieldslibrary\render\views\ItemView;
use celo4ever\fieldslibrary\render\views\LinkView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once __DIR__ . '/support.php';

// Props (P3-CONTRACTS §3): the same view types in site and preview mode, sub-props relative to an item.

// Pre:  none
// Post: returns the resolved props of $component rendered from $source on the site
function fl_rd_site_props(RenderHarness $h, string $component, ?object $source, array $options = []): array
{
    return $h->engine->context($component, null, ['mode' => 'site', 'source' => $source] + $options)['vars']['p'];
}

describe('site mode views', function () {
    it('reads text, rich text, links, an asset and the background of a hero block', function () {
        $p = fl_rd_site_props(RenderHarness::make(), 'hero', fl_rd_hero_block(fields: ['fl_image_video' => new FakeQuery([new FakeAsset('/u/a.jpg', null, 'Title', 640, 480)])]));

        expect($p['heading']['title'])->toBeInstanceOf(Markup::class)
            ->and((string) $p['heading']['title'])->toBe('<p>Estudio Vela</p>')
            ->and($p['heading']['description'])->toBeInstanceOf(Markup::class)
            ->and((string) $p['heading']['description'])->toBe('<p>Diseñamos edificios.</p>')
            ->and($p['buttons'])->toHaveCount(1)
            ->and($p['buttons'][0])->toBeInstanceOf(LinkView::class)
            ->and($p['buttons'][0]->label)->toBe('Ver proyectos')
            ->and($p['visual'])->toBeInstanceOf(AssetView::class)
            ->and([$p['visual']->url, $p['visual']->alt, $p['visual']->width, $p['visual']->height])->toBe(['/u/a.jpg', 'Title', 640, 480])
            ->and($p['background'])->toBeInstanceOf(BackgroundView::class)
            ->and($p['background']->cssVars())->toBe("--fl-bg:url('/uploads/112-1600x900.jpg')");
    });

    it('turns blank text and rich text into null (N25)', function () {
        $p = fl_rd_site_props(RenderHarness::make(), 'hero', fl_rd_hero_block([
            'fl_title_field' => fl_rd_block(['fl_inline_text' => null]),
            'fl_description_field' => fl_rd_block(['fl_simple_rich_text' => null]),
        ]));

        expect($p['heading']['title'])->toBeNull()->and($p['heading']['description'])->toBeNull()
            ->and((new SiteReader())->text("  \n"))->toBeNull()
            ->and((new SiteReader())->richText(new Markup(" \n", 'UTF-8')))->toBeNull();
    });

    it('prints an HTML field\'s rich text as it is and escapes a plain string, so a plain source never prints markup', function () {
        $reader = new SiteReader();

        expect((string) $reader->richText(new Markup('<p>Less <span class="fl-mark-accent">setup</span>.</p>', 'UTF-8')))->toBe('<p>Less <span class="fl-mark-accent">setup</span>.</p>')
            ->and((string) $reader->richText('R&D <script>alert(1)</script>'))->toBe('<p>R&amp;D &lt;script&gt;alert(1)&lt;/script&gt;</p>');
    });

    it('prints a plain text\'s paragraphs and line breaks as a CKEditor field would hold them (the kit\'s rich text without CKEditor)', function () {
        expect((string) (new SiteReader())->richText("First line\r\nsecond line\n\n  Next < paragraph  \n"))->toBe('<p>First line<br>second line</p><p>Next &lt; paragraph</p>');
    });

    it('keeps the URL suffix and the advanced link attributes but a class (N5, P15)', function () {
        $link = new FakeLink('https://example.com/a', 'Go', '_blank', '#team', ['title' => 'Team', 'class' => 'own', 'id' => 'x', 'rel' => 'nofollow', 'ariaLabel' => 'Our team', 'download' => true]);
        $view = (new SiteReader())->link($link);

        expect($view->url)->toBe('https://example.com/a#team')
            ->and($view->attributes)->toBe(['title' => 'Team', 'id' => 'x', 'rel' => 'nofollow', 'aria-label' => 'Our team', 'download' => true])
            ->and($view->attrs(['class' => 'inline-flex']))->toBe([
                'href' => 'https://example.com/a#team', 'target' => '_blank', 'rel' => 'nofollow noopener noreferrer',
                'title' => 'Team', 'id' => 'x', 'aria-label' => 'Our team', 'download' => true, 'class' => 'inline-flex',
            ])
            ->and((new SiteReader())->link(new FakeLink('')))->toBeNull();
    });

    it('renders no link to an entry visitors can\'t see, nor a plain value whose scheme no link allows (launch bug R2)', function () {
        $reader = new SiteReader();

        expect($reader->link(new FakeLink('/careers', 'Careers', live: false)))->toBeNull()
            ->and($reader->link(new FakeLink('/careers', 'Careers'))?->url)->toBe('/careers')
            ->and($reader->link('javascript:alert(1)'))->toBeNull()
            ->and($reader->link(' JaVa script:alert(1)'))->toBeNull()
            ->and($reader->link('/about')?->url)->toBe('/about')
            ->and($reader->link('mailto:hi@example.com')?->url)->toBe('mailto:hi@example.com');
    });

    it('reads the first address as its formatter\'s lines, blank ones left out, and none without an address or a formatter', function () {
        $reader = new SiteReader(addresses: static fn (object $address): array => [' Carrer de Mallorca 1 ', '', '08008 Barcelona']);
        $one = new FakeQuery([new FakeElement(7, null, [])]);

        expect($reader->address($one))->toBe(['Carrer de Mallorca 1', '08008 Barcelona'])
            ->and($reader->address(new FakeQuery([])))->toBeNull()
            ->and($reader->address(null))->toBeNull()
            ->and((new SiteReader())->address($one))->toBeNull();
    });

    it('applies the background rules: a picked image shows, none without one, and never a colour from content', function () {
        $reader = new SiteReader(bgSystemClasses: 'bg-[image:var(--fl-bg)]');
        $noImage = $reader->background(fl_rd_block(['fl_color' => '#000000', 'fl_image_video' => new FakeQuery([])]));
        $empty = $reader->background(null);
        $image = $reader->background(fl_rd_block(['fl_color' => '#ffffff', 'fl_image_video' => new FakeQuery([new FakeAsset('/a.jpg')])]));

        expect($noImage->cssVars())->toBeNull()
            ->and($noImage->binding())->toBe('')
            ->and($noImage->hasImage())->toBeFalse()
            ->and($empty->cssVars())->toBeNull()
            ->and($image->cssVars())->toBe("--fl-bg:url('/a.jpg')")
            ->and($image->binding())->toBe('bg-[image:var(--fl-bg)]');
    });

    it('resolves @global: sources from the global sets', function () {
        $logo = new FakeAsset('/logo.svg', 'Logo', null, 120, 40, 'image', 'image/svg+xml');
        $h = RenderHarness::make([
            'globals' => [
                'fl_company' => fl_rd_block(['fl_logo' => new FakeQuery([$logo])]),
                'fl_footer' => fl_rd_block(['description' => 'We build things.', 'fl_privacy_links' => [fl_rd_block(['fl_link' => new FakeLink('/privacy', 'Privacy')])]]),
            ],
            'svg' => static fn (object $asset): string => '<svg viewBox="0 0 1 1"></svg>',
        ]);
        $p = fl_rd_site_props($h, 'footer', null);

        expect($p['logo']->isSvg)->toBeTrue()
            ->and($p['logo']->svgMarkup())->toBe('<svg viewBox="0 0 1 1"></svg>')
            ->and($p['description'])->toBe('We build things.')
            ->and($p['privacyLinks'][0]->url)->toBe('/privacy')
            ->and($p['copyright'])->toBeNull();
    });

    it('reads list sub-props relative to each item and eager-loads their element fields', function () {
        $card = fl_rd_block(['fl_name' => 'Sarah K.', 'fl_role' => 'Designer', 'fl_simple_rich_text' => new Markup('<p>Great</p>', 'UTF-8'), 'fl_star_rating' => 5, 'fl_image' => new FakeQuery([new FakeAsset('/sarah.jpg')]), 'fl_company' => 'Northpeak'], 41);
        $item = new ItemView(41, $card, []);
        $p = RenderHarness::make()->engine->context('testimonials-card', null, ['mode' => 'site', 'item' => $item])['vars']['p'];

        expect($p['items'])->toHaveCount(1)
            ->and($p['items'][0]->id)->toBe(41)
            ->and($p['items'][0]->element)->toBe($card)
            ->and($p['items'][0]->name)->toBe('Sarah K.')
            ->and((string) $p['items'][0]->text)->toBe('<p>Great</p>')
            ->and($p['items'][0]->stars)->toBe(5)
            ->and($p['items'][0]->avatar->url)->toBe('/sarah.jpg')
            ->and($p['items'][0]->company)->toBe('Northpeak');

        $query = new FakeQuery([fl_rd_block(['fl_simpleLabel' => 'Q1', 'fl_simple_rich_text' => 'A1'], 7)]);
        $faqs = fl_rd_site_props(RenderHarness::make(), 'faqs', fl_rd_block(['fl_faqs' => $query]));
        expect($faqs['items'][0])->toBeInstanceOf(ItemView::class)->and($faqs['items'][0]->id)->toBe(7);
    });

    it('rejects an undeclared item sub-prop', function () {
        $item = new ItemView(1, null, ['title' => 'x']);

        expect(isset($item->title))->toBeTrue()
            ->and(isset($item->nope))->toBeFalse()
            ->and(fn () => $item->nope)->toThrow(OutOfBoundsException::class);
    });

    it('runs the named entries resolver and turns its elements into items', function () {
        $resolver = new class() implements ListResolver {
            public array $calls = [];

            // Pre:  as ListResolver::resolve()
            // Post: records the call and returns one entry
            public function resolve(SiteReader $reader, object $source, array $prop, array $with): array
            {
                $this->calls[] = [$prop['source'], $with];

                return [new FakeElement(3, 'fl_post', ['title' => 'Post'])];
            }
        };
        $p = fl_rd_site_props(RenderHarness::make(['listResolvers' => ['entries' => $resolver]]), 'entries', fl_rd_block(['fl_entries_source' => 'blog']));

        expect($p['items'])->toHaveCount(1)
            ->and($p['items'][0]->id)->toBe(3)
            ->and($resolver->calls[0][0])->toBe('fl_entries_source');
    });
});

describe('preview mode views', function () {
    it('gives the same view types from placeholders and samples', function () {
        $assets = new ArrayAssetSource(['41a4497d-f427-4030-8443-7e332b792c6f' => new AssetView('/uploads/599.jpg', '599', 1600, 900)]);
        $h = RenderHarness::make(['assets' => $assets]);
        $split = $h->presets->byHandle('hero', 'split');
        $p = $h->engine->context('hero', $split->with(['settings' => ['samples' => ['visual' => '41a4497d-f427-4030-8443-7e332b792c6f']] + $split->settings]), ['mode' => 'preview'])['vars']['p'];

        expect($p['heading']['title'])->toBeInstanceOf(Markup::class)
            ->and((string) $p['heading']['title'])->toBe('The platform modern teams build on')
            ->and($p['heading']['description'])->toBeInstanceOf(Markup::class)
            ->and($p['buttons'])->each->toBeInstanceOf(LinkView::class)
            ->and(array_map(fn (LinkView $l) => $l->label, $p['buttons']))->toBe(['Get started', 'Watch demo'])
            ->and($p['visual']->url)->toBe('/uploads/599.jpg')
            ->and($p['background'])->toBeInstanceOf(BackgroundView::class)
            ->and($p['background']->hasImage())->toBeFalse();
    });

    it('escapes plain-text placeholders that fill a rich text prop', function () {
        $p = RenderHarness::make()->engine->context('faqs', null, ['mode' => 'preview'])['vars']['p'];

        expect($p['items'][0]->answer)->toBeInstanceOf(Markup::class)
            ->and((string) $p['items'][0]->answer)->toBe('Most teams are ready in an afternoon: create the account, invite your colleagues and bring in your first project.');
    });

    it('cycles the repeat prop to the requested length, clamped to the manifest bounds', function () {
        $h = RenderHarness::make();
        $three = $h->engine->context('testimonials', null, ['mode' => 'preview', 'repeat' => 5])['vars']['p']['items'];
        $max = $h->engine->context('testimonials', null, ['mode' => 'preview', 'repeat' => 99])['vars']['p']['items'];
        $default = $h->engine->context('testimonials', null, ['mode' => 'preview'])['vars']['p']['items'];

        expect($three)->toHaveCount(5)
            ->and($three[3]->placeholder()['name'])->toBe('Sarah K.')
            ->and($max)->toHaveCount(12)
            ->and($default)->toHaveCount(6)
            ->and($three[0]->id)->toBeNull()
            ->and($three[0]->element)->toBeNull();
    });

    it('re-resolves another component\'s item against its own sub-props', function () {
        $h = RenderHarness::make();
        $items = $h->engine->context('testimonials', null, ['mode' => 'preview'])['vars']['p']['items'];
        $card = $h->engine->context('testimonials-card', null, ['mode' => 'preview', 'item' => $items[1]])['vars']['p'];

        expect($card['items'])->toHaveCount(1)
            ->and($card['items'][0]->name)->toBe('James L.')
            ->and((string) $card['items'][0]->text)->toBe('The API is incredibly well documented. Saved us weeks of integration time.')
            ->and($card['items'][0]->stars)->toBe(4)
            ->and($card['items'][0]->avatar->url)->toBe(AssetView::neutral()->url);
    });

    it('fills a sample-only asset list with the sample, repeated', function () {
        $assets = new ArrayAssetSource(['aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee' => new AssetView('/logo.png')]);
        $settings = ['samples' => ['logo' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee']];
        $p = RenderHarness::make(['assets' => $assets])->engine->context('brands', null, ['mode' => 'preview', 'variant' => 'row', 'settings' => $settings, 'repeat' => 4])['vars']['p'];

        expect($p['logos'])->toHaveCount(4)->and($p['logos'][0]->url)->toBe('/logo.png');
    });

    it('builds assets lists and nested link lists from placeholder objects', function () {
        $h = RenderHarness::make();
        $slides = $h->engine->context('carousel', null, ['mode' => 'preview'])['vars']['p']['slides'];
        $privacy = $h->engine->context('footer', null, ['mode' => 'preview'])['vars']['p']['privacyLinks'];

        expect($slides)->toHaveCount(5)
            ->and($slides[0]->alt)->toBe('Slide 1')
            ->and($privacy[1]->label)->toBe('Terms of Service');
    });

    it('lists the active preview states the manifest declares', function () {
        $h = RenderHarness::make();
        $s = $h->engine->context('nav', null, ['mode' => 'preview', 'states' => ['dropdownOpen', 'bogus']])['vars']['s'];
        $site = $h->engine->context('nav', null, ['mode' => 'site', 'states' => ['dropdownOpen']])['vars']['s'];

        expect($s)->toBe(['dropdownOpen'])->and($site)->toBe([]);
    });
});

describe('top-level refs', function () {
    it('takes the preset ref, overridden on the site by the override field', function () {
        $h = RenderHarness::make();
        $grid = $h->presets->byHandle('testimonials', 'grid');
        $preview = $h->engine->context('testimonials', $grid, ['mode' => 'preview'])['vars']['r'];
        $overridden = $h->engine->context('testimonials', $grid, ['mode' => 'site', 'source' => fl_rd_block(['fl_testimonials_card' => 'b44d9d0b-9fe1-45c9-8b44-b2c09aac17ce'])])['vars']['r'];
        $notOverridden = $h->engine->context('testimonials', $grid, ['mode' => 'site', 'source' => fl_rd_block(['fl_testimonials_card' => null])])['vars']['r'];

        expect($preview['card']->handle)->toBe('dark')
            ->and($overridden['card']->handle)->toBe('light')
            ->and($notOverridden['card']->handle)->toBe('dark');
    });
});

describe('a prop read only where a node that draws it shows', function () {
    // Pre:  $settings are footer settings
    // Post: returns [the footer's address prop in $mode, how many addresses Craft's formatter was asked for]
    $address = static function (array $settings, string $mode = 'site', array $options = [], ?\Closure $overridden = null): array {
        $formatted = 0;
        $company = new FakeElement(1, null, ['address' => new FakeQuery([new FakeElement(7, null, [])])]);
        $h = RenderHarness::make(['globals' => ['fl_company' => $company], 'overridden' => $overridden, 'addresses' => static function (object $address) use (&$formatted): array {
            $formatted++;

            return ['Carrer de Mallorca 1', '08008 Barcelona'];
        }]);
        $p = $h->engine->context('footer', null, ['mode' => $mode, 'source' => new FakeElement(2, null, []), 'variant' => 'default', 'settings' => $settings] + $options)['vars']['p'];

        return [$p['address'], $formatted];
    };

    it('reads a prop whose node shows, and not one whose node, or a node around it, is hidden on every breakpoint', function () use ($address) {
        $settings = RenderHarness::make()->presets->byHandle('footer', 'split-image')->settings;

        expect($address($settings))->toBe([['Carrer de Mallorca 1', '08008 Barcelona'], 1])
            ->and($address(fl_rd_hidden($settings, 'address')))->toBe([null, 0])
            ->and($address(fl_rd_hidden($settings, 'contact')))->toBe([null, 0]);
    });

    it('still reads a prop hidden on some breakpoints, and in the preview, where a hidden node can show again at once', function () use ($address) {
        $settings = RenderHarness::make()->presets->byHandle('footer', 'split-image')->settings;
        $phones = $settings;
        $phones['nodes']['address']['style']['visibility'] = ['base' => 'hidden', 'md' => 'visible'];

        expect($address($phones)[1])->toBe(1)
            ->and($address(fl_rd_hidden($settings, 'address'), 'preview')[0])->toBe(['Calle Mayor 1', '28013 Madrid']);
    });

    it('reads every prop where the site overrides the template, which the manifest\'s nodes do not describe, and for a caller that asks', function () use ($address) {
        $hidden = fl_rd_hidden(RenderHarness::make()->presets->byHandle('footer', 'split-image')->settings, 'address');

        expect($address($hidden, overridden: static fn (string $template): bool => $template === '_fl/footer/templates/default.twig')[1])->toBe(1)
            ->and($address($hidden, overridden: static fn (string $template): bool => $template === '_fl/hero/templates/default.twig')[1])->toBe(0)
            ->and($address($hidden, options: ['shown' => null])[1])->toBe(1);
    });
});
