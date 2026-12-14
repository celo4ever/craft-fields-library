<?php

use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\render\PartialRenderer;
use celo4ever\fieldslibrary\render\views\ItemView;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once __DIR__ . '/support.php';

// Preset resolution (P3-CONTRACTS §2.1): field uid → component default → empty settings; a missing
// preset never hides content (N14).

const FL_RD_HERO_SPLIT = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
const FL_RD_HERO_FULL = '88dd1d99-290b-4047-9a83-bd755bce7b5e';

// Pre:  $presetValue is what the block's fl_hero_dropdown holds
// Post: returns a hero block whose content is empty but for the preset field
function fl_rd_bare_hero(mixed $presetValue): FakeElement
{
    return new FakeElement(9, 'fl_hero_module', ['fl_hero_dropdown' => $presetValue]);
}

describe('preset resolution', function () {
    it('takes the preset uid stored in the block field', function () {
        $context = RenderHarness::make()->engine->context('hero', FL_RD_HERO_SPLIT, ['mode' => 'site']);

        expect($context['preset']->handle)->toBe('split')
            ->and($context['vars']['meta']['presetUid'])->toBe(FL_RD_HERO_SPLIT)
            ->and($context['notes'])->toBe([]);
    });

    it('designates no preset with a v1 row id', function () {
        $h = RenderHarness::make();

        expect($h->engine->resolvePreset('hero', 216))->toBeNull()
            ->and($h->engine->resolvePreset('hero', '216'))->toBeNull()
            ->and($h->engine->resolvePreset('hero', 0))->toBeNull();
    });

    it('accepts a Preset object of the same component only', function () {
        $h = RenderHarness::make();
        $card = $h->presets->byHandle('testimonials-card', 'dark');

        expect($h->engine->resolvePreset('hero', $h->presets->byHandle('hero', 'split'))->handle)->toBe('split')
            ->and($h->engine->resolvePreset('hero', $card))->toBeNull()
            ->and($h->engine->resolvePreset('hero', $card->uid))->toBeNull();
    });

    it('falls back to the component default when the block has none', function () {
        $presets = ShippedPresetSource::shipped()->all();
        $presets = array_map(static fn ($p) => $p->component === 'hero' ? $p->with(['isDefault' => $p->uid === FL_RD_HERO_FULL]) : $p, $presets);
        $h = RenderHarness::make(['presets' => new ShippedPresetSource($presets), 'devMode' => true]);
        $html = (string) $h->engine->renderBlock(fl_rd_bare_hero(null));

        expect($html)->toStartWith('<!-- fl: hero has no preset -->')
            ->and($html)->toContain('min-h-screen');
    });

    it('falls back to the initial settings of the first variant, and still renders the content (N14)', function () {
        $presets = array_map(static fn ($p) => $p->with(['isDefault' => false]), ShippedPresetSource::shipped()->all());
        $h = RenderHarness::make(['presets' => new ShippedPresetSource($presets)]);
        $context = $h->engine->context('hero', '00000000-0000-4000-8000-000000000000', ['mode' => 'site', 'source' => fl_rd_bare_hero(null)]);
        $html = (string) $h->engine->renderBlock(new FakeElement(9, 'fl_hero_module', [
            'fl_titles' => new FakeElement(null, null, ['fl_title_field' => new FakeElement(null, null, ['fl_inline_text' => fl_rd_inline('Still here')])]),
        ]));

        expect($context['preset'])->toBeNull()
            ->and($context['vars']['meta']['variant'])->toBe('default')
            ->and($context['vars']['t'])->toBe([])
            ->and($context['vars']['c']->visible('imageCol'))->toBeTrue()
            ->and($h->engine->context('entries', '00000000-0000-4000-8000-000000000000', ['mode' => 'preview'])['vars']['c']->visible('loadMoreRow'))->toBeFalse()
            ->and($html)->toMatch('#<h1\s*>Still here</h1>#')
            ->and($html)->not->toContain('No style selected')
            ->and($html)->not->toContain('<!--');
    });

    it('lets the preset option override the block field', function () {
        $html = (string) RenderHarness::make()->engine->renderBlock(fl_rd_bare_hero(FL_RD_HERO_SPLIT), ['preset' => FL_RD_HERO_FULL]);

        expect($html)->toContain('min-h-screen');
    });

    it('renders the block preset from the manifest preset field', function () {
        $html = (string) RenderHarness::make()->engine->renderBlock(fl_rd_bare_hero(FL_RD_HERO_FULL));

        expect($html)->toContain('min-h-screen');
    });

    it('selects the variant of the preset, else a requested one, else the first', function () {
        $h = RenderHarness::make();

        expect($h->engine->context('faqs', $h->presets->byHandle('faqs', 'two-columns'), [])['vars']['meta']['variant'])->toBe('two-columns')
            ->and($h->engine->context('faqs', null, ['mode' => 'preview', 'variant' => 'two-columns'])['vars']['meta']['variant'])->toBe('two-columns')
            ->and($h->engine->context('faqs', null, ['mode' => 'preview', 'variant' => 'nope'])['vars']['meta']['variant'])->toBe('columns');
    });

    it('gives every render a non-empty block id: the element id on the site, a counter in preview', function () {
        $h = RenderHarness::make();
        $site = $h->engine->context('hero', null, ['mode' => 'site', 'source' => fl_rd_bare_hero(null)])['vars']['meta']['blockId'];
        $first = $h->engine->context('hero', null, ['mode' => 'preview'])['vars']['meta']['blockId'];
        $second = $h->engine->context('hero', null, ['mode' => 'preview'])['vars']['meta']['blockId'];
        $item = $h->engine->context('testimonials-card', null, ['mode' => 'site', 'item' => new ItemView(77, new FakeElement(77), [])])['vars']['meta']['blockId'];

        expect($site)->toBe(9)->and($first)->toBe('p1')->and($second)->toBe('p2')->and($item)->toBe(77);
    });
});

describe('block and global rendering', function () {
    it('skips entry types no manifest renders, with a devMode comment only', function () {
        $blocks = [new FakeElement(1, 'fl_unknown_module'), null, fl_rd_bare_hero(FL_RD_HERO_FULL)];

        expect((string) RenderHarness::make()->engine->renderBlocks($blocks))->toStartWith('<div')
            ->and((string) RenderHarness::make(['devMode' => true])->engine->renderBlocks($blocks))->toStartWith('<!-- fl: no component renders entry type fl_unknown_module and it has no partial template --><div');
    });

    it('renders the others when a site component\'s manifest does not load, naming it in the devMode comment', function () {
        $site = sys_get_temp_dir() . '/fl-broken-' . bin2hex(random_bytes(4));
        mkdir("{$site}/broken", 0777, true);
        file_put_contents("{$site}/broken/component.php", '<?php return [\'handle\' => \'broken\'];');
        $library = new ComponentLibrary(RenderHarness::registry(), [...ComponentLibrary::discover(dirname(__DIR__, 2) . '/src/components'), "{$site}/broken"]);
        $blocks = [new FakeElement(1, 'fl_broken_module'), fl_rd_bare_hero(FL_RD_HERO_FULL)];

        $html = (string) RenderHarness::make(['library' => $library, 'devMode' => true])->engine->renderBlocks($blocks);
        unlink("{$site}/broken/component.php");
        rmdir("{$site}/broken");
        rmdir($site);

        expect($html)->toStartWith('<!-- fl: no component renders entry type fl_broken_module and it has no partial template; invalid manifests: broken --><div')
            ->and($library->failures())->toHaveKey('broken');
    });

    it('renders a block no component renders through its partial template, a developer\'s block type', function () {
        $asked = [];
        $partials = new class ($asked) implements PartialRenderer {
            public function __construct(private array &$asked)
            {
            }

            public function render(object $element): ?string
            {
                $this->asked[] = $element->type->handle;

                return $element->type->handle === 'custom_note' ? '<aside class="note">A note</aside>' : null;
            }
        };
        $blocks = [new FakeElement(1, 'custom_note'), fl_rd_bare_hero(FL_RD_HERO_FULL), new FakeElement(2, 'custom_without_partial')];

        $html = (string) RenderHarness::make(['partials' => $partials, 'devMode' => true])->engine->renderBlocks($blocks);

        expect($html)->toStartWith('<aside class="note">A note</aside><div')
            ->and($html)->toEndWith('<!-- fl: no component renders entry type custom_without_partial and it has no partial template -->')
            ->and($asked)->toBe(['custom_note', 'custom_without_partial']);
    });

    it('renders the elements of item views and skips preview items without one', function () {
        $html = (string) RenderHarness::make()->engine->renderBlocks([new ItemView(null, null, []), new ItemView(9, fl_rd_bare_hero(FL_RD_HERO_FULL), [])]);

        expect(substr_count($html, 'min-h-screen'))->toBe(1);
    });

    it('takes a global component\'s preset from its global field and its content from the global set', function () {
        $set = new FakeElement(865, null, ['fl_nav_dropdown' => '474c3672-3f18-4571-b84d-56c24fb407c5']);
        $h = RenderHarness::make(['globals' => ['fl_global_nav' => $set], 'devMode' => true]);
        $context = $h->engine->context('nav', $h->engine->resolvePreset('nav', $set->fl_nav_dropdown), ['mode' => 'site', 'source' => $set]);
        $html = (string) $h->engine->renderGlobal('nav');

        expect($context['preset']->handle)->toBe('links-center')
            ->and($context['vars']['meta']['blockId'])->toBe(865)
            // The logo's link home, whatever its look (NavTest pins the look).
            ->and($html)->toContain('<a href="/" ')
            ->and($html)->not->toContain('<!-- fl:')
            ->and((string) $h->engine->renderGlobal('hero'))->toBe('<!-- fl: hero is not a global component -->');
    });

    it('renders nothing for an unknown component', function () {
        expect((string) RenderHarness::make()->engine->renderPreset('nope', null))->toBe('')
            ->and((string) RenderHarness::make(['devMode' => true])->engine->renderPreset('nope', null))->toBe('<!-- fl: unknown component nope -->');
    });
});
