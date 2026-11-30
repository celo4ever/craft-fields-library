<?php

use celo4ever\fieldslibrary\render\resolvers\EntriesResolver;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/support.php';

// The entries templates (src/components/entries/templates/{cards,portfolio,featured}.twig): their markup
// (RI §2.6), with items from the 'entries' resolver.

const FL_RD_ENTRIES_PRESETS = [
    'cards' => '7ec4413b-22ca-43f1-a951-565ceb3993dd',
    'portfolio' => '88e153f5-5112-41eb-9f56-411fb69b37bc',
    'featured' => 'd8c1a4df-d6c3-41e7-b5c9-11aade2c7bb2',
];

// Pre:  none
// Post: returns a post entry like the flPosts demo channel's, its fields read as element attributes and
//       custom fields
function fl_rd_entries_post(int $id, ?string $title, string $date, ?string $category = 'Design'): FakeElement
{
    return new FakeElement($id, 'fl_post', [
        'title' => $title,
        'url' => "https://example.com/fl-posts/{$id}",
        'postDate' => new DateTime($date),
        'section' => (object) ['name' => 'FL Posts'],
        'fl_excerpt' => "Excerpt {$id}.",
        'fl_category' => $category,
        'fl_image' => new FakeQuery([new FakeAsset("/uploads/{$id}.jpg", null, "Image {$id}", 1600, 900)]),
    ]);
}

// Pre:  $posts lists the entries the section query returns; $fields overrides the block's fields
// Post: returns [the harness with the 'entries' resolver over $posts, an entries Matrix block styled by
//       the shipped preset of $variant]
function fl_rd_entries_site(string $variant, array $posts, array $fields = []): array
{
    $h = RenderHarness::make(['listResolvers' => ['entries' => new EntriesResolver(static fn (string $section, int $limit, array $with): array => array_slice($posts, 0, $limit))]]);
    $block = new FakeElement(5527, 'fl_entries_module', $fields + [
        'fl_entries_style' => FL_RD_ENTRIES_PRESETS[$variant],
        'fl_section_titles' => fl_rd_block(['fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Latest from the blog')])]),
        'fl_entries_mode' => false,
        'fl_entries_source' => 'flPosts',
        'fl_entries_limit' => '6',
        'fl_link' => null,
    ]);

    return [$h, $block];
}

describe('entries in preview mode', function () {
    it('renders every entries preset with the v1 structure of its variant and the node hooks', function (string $handle) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('entries', $handle);
        $html = (string) $h->engine->renderPreset('entries', $preset, ['mode' => 'preview', 'repeat' => 4]);
        $x = fl_rd_dom($html);
        $shown = static fn (string $id): bool => fl_rd_shown($preset->settings, $id);
        $cards = $preset->variant === 'featured' ? 3 : 4;
        $item = '//div[@data-fl-node="grid"]/article[@data-fl-node="item"]';

        expect($x->query('/html/body/div[@id="r"]/div')->item(0)->getAttribute('data-fl-node'))->toBe('section')
            ->and($x->query('//div[@data-fl-node="heading"]/h2')->item(0)?->textContent)->toBe('Latest from the blog')
            ->and($x->query($item)->length)->toBe($cards)
            ->and(explode(' ', $x->query($item)->item(0)->getAttribute('class')))->toContain('flex', 'flex-col', 'overflow-hidden')
            ->and($x->query("{$item}/img[@data-fl-node=\"image\"][starts-with(@src, \"data:image/svg+xml,\")]")->length)->toBe($shown('image') ? $cards : 0)
            ->and($x->query("{$item}/div[@class=\"flex-1\"]/div[@data-fl-node=\"meta\"]")->length)->toBe($shown('meta') ? $cards : 0)
            ->and($x->query("{$item}/a[@data-fl-node=\"button\"]")->length)->toBe($shown('button') ? $cards : 0)
            ->and($x->query('//div[@data-fl-node="loadMoreRow"][@class="text-center mt-0"]/a[@data-fl-node="loadMore"][@href="#"]')->item(0)?->textContent)->toBe($preset->variant !== 'featured' && $shown('loadMoreRow') ? 'View all resources' : null)
            ->and($x->query('//button')->length)->toBe(0)
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');

        if ($preset->variant === 'cards') {
            expect($x->query('//time')->item(0)?->getAttribute('datetime'))->toBe('2026-06-10')
                ->and($x->query('//time')->item(0)?->textContent)->toBe('Jun 10, 2026')
                ->and($x->query('//h3[@data-fl-node="title"]')->item(1)?->textContent)->toBe('The future of headless CMS in 2026')
                ->and($x->query('//p[@data-fl-node="description"]')->length)->toBe($shown('description') ? 4 : 0)
                ->and(trim($x->query('//a[@data-fl-node="button"]')->item(0)?->textContent ?? ''))->toBe('Read more')
                ->and(explode(' ', $x->query('//a[@data-fl-node="button"]')->item(0)?->getAttribute('class') ?? ''))->toContain('inline-flex', 'items-center', 'self-start', 'w-fit');
        } elseif ($preset->variant === 'portfolio') {
            expect(explode(' ', $x->query($item)->item(0)->getAttribute('class')))->toContain('relative', 'group/item')
                ->and(trim($x->query('//div[@data-fl-node="meta"]')->item(0)?->textContent ?? ''))->toBe('Mobile apps')
                ->and(explode(' ', $x->query('//div[@data-fl-node="meta"]')->item(0)?->getAttribute('class') ?? ''))->toContain('absolute', 'top-4', 'left-4')
                ->and(explode(' ', $x->query('//h3[@data-fl-node="title"]')->item(0)?->getAttribute('class') ?? ''))->toContain('absolute', 'bottom-0', 'left-0', 'right-0')
                ->and($x->query('//p[@data-fl-node="description"]')->length)->toBe(0);
        } else {
            expect($x->query('//div[@data-fl-node="featuredWrapper"]/div[@data-fl-node="featuredContent"]/h2[@data-fl-node="featuredTitle"]')->item(0)?->textContent)->toBe('How we built our design system from scratch')
                ->and(explode(' ', $x->query('//div[@data-fl-node="featuredWrapper"]')->item(0)->getAttribute('class')))->toContain('overflow-hidden')
                ->and($x->query('//span[@data-fl-node="featuredLabel"]')->item(0)?->textContent)->toBe($shown('featuredLabel') ? 'Featured' : null)
                ->and($x->query('//p[@data-fl-node="featuredDescription"]')->length)->toBe($shown('featuredDescription') ? 1 : 0)
                ->and(explode(' ', $x->query('//a[@data-fl-node="featuredButton"]')->item(0)?->getAttribute('class') ?? ''))->toContain('inline-flex', 'items-center', 'self-start')
                ->and($x->query('//div[@data-fl-node="featuredImageCol"][contains(@class, "relative")]/img[@data-fl-node="featuredImage"]')->length)->toBe($shown('featuredImageCol') ? 1 : 0)
                ->and($x->query('//h3[@data-fl-node="title"]')->item(0)?->textContent)->toBe('The future of headless CMS in 2026')
                ->and($x->query('//div[@data-fl-node="sectionCta"]/a[@data-fl-node="sectionCtaButton"][@href="#"]')->item(0)?->textContent)->toBe($shown('sectionCta') ? 'View all resources' : null);
        }
    })->with(['blog-cards', 'portfolio-grid', 'featured-grid']);

    it('places a button in its card by its own alignment: stretched beside a full width (P15)', function () {
        $settings = ['nodes' => ['button' => ['style' => ['buttonWidth' => 'full', 'alignSelf' => 'stretch']]]];
        $x = fl_rd_dom((string) RenderHarness::make()->engine->renderPreset('entries', null, ['mode' => 'preview', 'variant' => 'cards', 'repeat' => 1, 'settings' => $settings]));
        $classes = explode(' ', $x->query('//a[@data-fl-node="button"]')->item(0)->getAttribute('class'));

        expect($classes)->toContain('self-stretch', 'w-full')
            ->and($classes)->not->toContain('self-start');
    });
});

describe('entries on the site', function () {
    it('renders the resolver entries as v1 cards: raw image, date, title, excerpt and a link to the entry', function () {
        [$h, $block] = fl_rd_entries_site('cards', [fl_rd_entries_post(5309, 'Design systems', '2026-10-01 10:00'), fl_rd_entries_post(5310, null, '2026-09-30 10:00')]);
        $x = fl_rd_dom((string) $h->engine->renderBlock($block));
        $first = $x->query('//article')->item(0);

        expect($x->query('//article')->length)->toBe(2)
            ->and($x->query('./img', $first)->item(0)->getAttribute('src'))->toBe('/uploads/5309.jpg')
            ->and($x->query('./img', $first)->item(0)->hasAttribute('width'))->toBeFalse()
            ->and($x->query('./div[@class="flex-1"]/div/time', $first)->item(0)->getAttribute('datetime'))->toBe('2026-10-01')
            ->and($x->query('./div[@class="flex-1"]/div/time', $first)->item(0)->textContent)->toBe('Oct 1, 2026')
            ->and($x->query('./div[@class="flex-1"]/h3', $first)->item(0)->textContent)->toBe('Design systems')
            ->and($x->query('./div[@class="flex-1"]/p', $first)->item(0)->textContent)->toBe('Excerpt 5309.')
            ->and($x->query('./a', $first)->item(0)->getAttribute('href'))->toBe('https://example.com/fl-posts/5309')
            ->and($x->query('//article[2]//h3')->length)->toBe(0)
            ->and($x->query('//*[@data-fl-node]')->length)->toBe(0);
    });

    it('lists nothing without a source section (N13)', function () {
        [$h, $block] = fl_rd_entries_site('cards', [fl_rd_entries_post(1, 'A', '2026-01-01')], ['fl_entries_source' => null]);

        expect(fl_rd_dom((string) $h->engine->renderBlock($block))->query('//article')->length)->toBe(0);
    });

    it('writes the category in the portfolio meta, else the section name', function () {
        [$h, $block] = fl_rd_entries_site('portfolio', [fl_rd_entries_post(1, 'A', '2026-01-01', 'Product'), fl_rd_entries_post(2, 'B', '2026-01-01', null)]);
        $meta = fl_rd_dom((string) $h->engine->renderBlock($block))->query('//article/div[@class="flex-1"]/div');

        expect(trim($meta->item(0)->textContent))->toBe('Product')
            ->and(trim($meta->item(1)->textContent))->toBe('FL Posts');
    });

    it('features the first entry, grids the rest and links the section CTA to the block link (K3), as a button style', function () {
        $posts = [fl_rd_entries_post(1, 'Lead', '2026-03-01'), fl_rd_entries_post(2, 'Two', '2026-02-01'), fl_rd_entries_post(3, 'Three', '2026-01-01')];
        [$h, $block] = fl_rd_entries_site('featured', $posts, ['fl_link' => new FakeLink('https://example.com/blog', 'View all posts')]);
        $x = fl_rd_dom((string) $h->engine->renderBlock($block));
        $cta = $x->query('//div[contains(@class, "text-center")]/a[contains(@class, "inline-flex")]')->item(0);

        expect($x->query('//div/div/h2')->item(1)?->textContent)->toBe('Lead')
            ->and($x->query('//div[contains(@class, "relative")]/img')->item(0)->getAttribute('src'))->toBe('/uploads/1.jpg')
            ->and($x->query('//article')->length)->toBe(2)
            ->and($x->query('//article[1]//h3')->item(0)->textContent)->toBe('Two')
            ->and($cta->getAttribute('href'))->toBe('https://example.com/blog')
            ->and($cta->textContent)->toBe('View all posts')
            ->and(explode(' ', $cta->getAttribute('class')))->toContain('bg-[var(--fl-primary-500)]', 'rounded-full')
            ->and($x->query('//a[contains(@class, "inline-block")]')->length)->toBe(0);
    });

    it('renders neither link row without the block link: no stand-in link, no inert button', function (string $variant) {
        $posts = [fl_rd_entries_post(1, 'Lead', '2026-03-01'), fl_rd_entries_post(2, 'Two', '2026-02-01')];
        [$h, $block] = fl_rd_entries_site($variant, $posts);
        $preset = $h->presets->byUid(FL_RD_ENTRIES_PRESETS[$variant]);
        $settings = fl_rd_shown_all($preset->settings, 'loadMoreRow', 'sectionCta');
        $html = (string) $h->engine->renderPreset('entries', $preset, ['mode' => 'site', 'source' => $block, 'settings' => $settings]);
        [$h2, $linked] = fl_rd_entries_site($variant, $posts, ['fl_link' => new FakeLink('https://example.com/blog', 'All posts')]);
        $withLink = fl_rd_dom((string) $h2->engine->renderPreset('entries', $preset, ['mode' => 'site', 'source' => $linked, 'settings' => $settings]));

        expect(fl_rd_dom($html)->query('//a[not(starts-with(@href, "https://example.com/fl-posts/"))]')->length)->toBe(0)
            ->and(fl_rd_dom($html)->query('//div[contains(@class, "mt-10") or contains(@class, "mt-12")]')->length)->toBe(0)
            ->and($html)->not->toContain('<button')
            ->and($html)->not->toContain('View all')
            ->and($withLink->query('//a[@href="https://example.com/blog"]')->length)->toBe(1)
            ->and($withLink->query('//div[contains(@class, "text-center")]/a[@href="https://example.com/blog"]')->item(0)?->textContent)->toBe('All posts');
    })->with(['cards', 'portfolio', 'featured']);

    it('translates its labels: Read more, View project and Featured', function () {
        $posts = [fl_rd_entries_post(1, 'Lead', '2026-03-01'), fl_rd_entries_post(2, 'Two', '2026-02-01')];
        $labels = [];
        foreach (['cards', 'portfolio', 'featured'] as $variant) {
            [$h, $block] = fl_rd_entries_site($variant, $posts);
            $preset = $h->presets->byUid(FL_RD_ENTRIES_PRESETS[$variant]);
            $html = (string) $h->engine->renderPreset('entries', $preset, ['mode' => 'site', 'source' => $block, 'settings' => fl_rd_shown_all($preset->settings, 'button')]);
            $labels[$variant] = trim((string) fl_rd_dom($html)->query('//article//a')->item(0)?->textContent);
        }
        $sources = implode('', array_map(static fn (string $v): string => (string) file_get_contents(dirname(__DIR__, 3) . "/src/components/entries/templates/{$v}.twig"), ['cards', 'portfolio', 'featured']));

        expect($labels)->toBe(['cards' => 'Read more', 'portfolio' => 'View project', 'featured' => 'Read more'])
            ->and(substr_count($sources, "'Read more'|t('fields-library')"))->toBe(3)
            ->and($sources)->toContain("'View project'|t('fields-library')", "'Featured'|t('fields-library')");
    });
});
