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

// Pre:  $posts lists the entries the section query returns; $fields overrides the block's fields; $id is the block's
// Post: returns [the harness with the 'entries' resolver over $posts, an entries Matrix block styled by
//       the shipped preset of $variant]
function fl_rd_entries_site(string $variant, array $posts, array $fields = [], int $id = 5527): array
{
    $h = RenderHarness::make(['listResolvers' => ['entries' => new EntriesResolver(static fn (string $section, int $limit, array $with): array => array_slice($posts, 0, $limit))]]);
    $block = new FakeElement($id, 'fl_entries_module', $fields + [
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

describe('a card linked as a whole', function () {
    // Pre:  $variant is an Entries variant; $posts the entries listed; $settings stand in for its shipped preset's,
    //       given the preset's own; $id is the block's
    // Post: returns the block's markup on the site
    $render = static function (string $variant, array $posts, ?callable $settings = null, int $id = 5527): string {
        [$h, $block] = fl_rd_entries_site($variant, $posts, [], $id);
        $preset = $h->presets->byUid(FL_RD_ENTRIES_PRESETS[$variant]);

        return (string) $h->engine->renderPreset('entries', $preset, ['mode' => 'site', 'source' => $block, 'settings' => $settings === null ? $preset->settings : $settings($preset->settings)]);
    };
    $posts = [fl_rd_entries_post(1, 'Lead', '2026-03-01'), fl_rd_entries_post(2, 'Two', '2026-02-01'), fl_rd_entries_post(3, 'Three', '2026-01-01')];

    it('lays an empty link to the entry over each Portfolio tile, its last element, named by its title', function () use ($render, $posts) {
        $x = fl_rd_dom($render('portfolio', $posts));
        $covers = $x->query('//article/a[@data-fl-card-link]');

        expect($covers->length)->toBe(3);
        foreach ([1, 2, 3] as $n) {
            $cover = $covers->item($n - 1);
            $title = $x->query('//article[' . $n . ']//h3')->item(0);
            expect($cover->getAttribute('href'))->toBe("https://example.com/fl-posts/{$n}")
                ->and($cover->childNodes->length)->toBe(0)
                ->and($x->query('following-sibling::*', $cover)->length)->toBe(0)
                ->and($title->getAttribute('id'))->toBe("fl-entries-5527-title-{$n}")
                ->and($cover->getAttribute('aria-labelledby'))->toBe($title->getAttribute('id'))
                ->and(explode(' ', $cover->getAttribute('class')))->toContain('absolute', 'inset-0', 'rounded-[inherit]')
                ->and(explode(' ', $cover->parentNode->getAttribute('class')))->toContain('relative', 'overflow-hidden');
        }
        expect($x->query('//a//a')->length)->toBe(0);
    });

    it('names each title once on a page of two lists', function () use ($render, $posts) {
        $ids = [];
        foreach ([5527, 5528] as $id) {
            foreach (fl_rd_dom($render('portfolio', $posts, null, $id))->query('//h3[@id]') as $el) {
                $ids[] = $el->getAttribute('id');
            }
        }

        expect(count($ids))->toBe(6)
            ->and(array_unique($ids))->toBe($ids);
    });

    it('keeps the card\'s own link beside it, never inside it, where a preset shows both', function () use ($render, $posts) {
        $x = fl_rd_dom($render('cards', $posts, static fn (array $s): array => fl_rd_shown_all($s, 'link')));

        expect($x->query('//article/a[@data-fl-card-link]')->length)->toBe(3)
            ->and(trim((string) $x->query('//article[1]/a[not(@data-fl-card-link)]')->item(0)?->textContent))->toBe('Read more')
            ->and($x->query('//article[1]/a[last()]')->item(0)->hasAttribute('data-fl-card-link'))->toBeTrue()
            ->and($x->query('//a//a')->length)->toBe(0);
    });

    it('links the featured card as a whole, named by its title', function () use ($render, $posts) {
        $x = fl_rd_dom($render('featured', $posts, static fn (array $s): array => fl_rd_shown_all($s, 'featuredLink', 'link')));
        $cover = $x->query('//a[@data-fl-card-link][@href="https://example.com/fl-posts/1"]')->item(0);

        expect($cover->getAttribute('aria-labelledby'))->toBe('fl-entries-5527-featured-title')
            ->and($x->query('//h2[@id="fl-entries-5527-featured-title"]')->item(0)?->textContent)->toBe('Lead')
            ->and($cover->parentNode->getAttribute('class'))->toContain('relative')
            ->and($x->query('following-sibling::*', $cover)->length)->toBe(0)
            ->and($x->query('//article/a[@data-fl-card-link]')->length)->toBe(2)
            ->and($x->query('//article[1]//h3')->item(0)->getAttribute('id'))->toBe('fl-entries-5527-title-1');
    });

    it('states the link on every shipped preset with its starting look, and lays it over each card where it shows: Portfolio Grid\'s alone', function () use ($render, $posts) {
        $links = ['cards' => ['link'], 'portfolio' => ['link'], 'featured' => ['featuredLink', 'link']];
        $shown = [];
        foreach (FL_RD_ENTRIES_PRESETS as $variant => $uid) {
            $settings = RenderHarness::make()->presets->byUid($uid)->settings;
            $initial = RenderHarness::library()->get('entries')->initialSettings($variant)['nodes'];
            $x = fl_rd_dom($render($variant, $posts));
            $expected = 0;
            foreach ($links[$variant] as $link) {
                $style = $settings['nodes'][$link]['style'];
                $start = $initial[$link]['style'];
                if (($style['visibility'] ?? null) !== 'hidden') {
                    $shown[] = "{$variant}/{$link}";
                    $expected += $link === 'featuredLink' ? 1 : $x->query('//article')->length;
                }
                unset($style['visibility'], $start['visibility']);
                expect($style)->toEqual($start, "{$variant}/{$link}");
            }
            expect($x->query('//a[@data-fl-card-link]')->length)->toBe($expected, $variant);
        }
        expect($shown)->toBe(['portfolio/link']);
    });

    it('draws what it drew before where the link is hidden: no link and no title id', function (string $variant) use ($render, $posts) {
        $links = $variant === 'featured' ? ['featuredLink', 'link'] : ['link'];
        $hidden = $render($variant, $posts, static fn (array $s): array => fl_rd_hidden($s, ...$links));
        $absent = $render($variant, $posts, static function (array $s): array {
            unset($s['nodes']['link'], $s['nodes']['featuredLink']);

            return $s;
        });

        expect($hidden)->toBe($absent)
            ->and($hidden)->not->toContain('data-fl-card-link', 'aria-labelledby', 'id="fl-entries-');
    })->with(['cards', 'portfolio', 'featured']);

    it('draws no link a card does not hold: a card or link not placed, an entry with no title or no URL', function () use ($render, $posts) {
        $place = static fn (string $node, mixed $position): callable => static function (array $s) use ($node, $position): array {
            $s['nodes'][$node]['style']['position'] = $position;

            return $s;
        };
        $unplaced = static function (array $s): array {
            unset($s['nodes']['item']['style']['position']);

            return $s;
        };
        $untitled = [fl_rd_entries_post(1, null, '2026-03-01'), new FakeElement(2, 'fl_post', ['title' => 'No page', 'url' => null, 'postDate' => new DateTime('2026-02-01'), 'section' => (object) ['name' => 'FL Posts'], 'fl_category' => null])];

        foreach ([$place('item', 'static'), $place('item', ['base' => 'relative', 'md' => 'static']), $unplaced, $place('link', 'relative'), $place('link', ['base' => 'absolute', 'lg' => 'static'])] as $settings) {
            expect($render('portfolio', $posts, $settings))->not->toContain('data-fl-card-link', 'aria-labelledby', 'id="fl-entries-');
        }
        expect($render('portfolio', $untitled))->not->toContain('data-fl-card-link', 'aria-labelledby', 'id="fl-entries-');
    });
});
