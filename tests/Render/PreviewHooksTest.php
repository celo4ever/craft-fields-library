<?php

use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once __DIR__ . '/support.php';

// The editor hooks of preview mode (docs/specs/P4-CONTRACTS.md §4.2): data-fl-static (PV2), data-fl-component
// and data-fl-preset on component roots (PV4), data-fl-server (PV5), fl.attrs' 'without' option (PV3), the
// footer social icon node, and per-variant preview repeat (MAN1). None of it reaches the site render.

// Pre:  none
// Post: returns the globals of a site with two social icons (a raster one and an SVG one)
function fl_ph_footer_globals(): array
{
    $social = static fn (string $url, FakeAsset $icon): FakeElement => new FakeElement(null, 'fl_social_media', [
        'fl_simple_url' => new FakeLink($url),
        'fl_image' => new FakeQuery([$icon]),
    ]);

    return [
        'fl_company' => new FakeElement(1, null, [
            'fl_logo' => new FakeQuery([]),
            'fl_social_media_collection' => new FakeQuery([
                $social('https://instagram.com/x', new FakeAsset('/uploads/ig.png', 'Instagram')),
                $social('https://x.com/x', new FakeAsset('/uploads/x.svg', 'X', null, 24, 24, 'image', 'image/svg+xml')),
            ]),
        ]),
        'fl_footer' => new FakeElement(866, null, []),
    ];
}

// Pre:  $html is a rendered fragment
// Post: returns every element of $html carrying data-fl-node
function fl_ph_hooked(string $html): array
{
    $nodes = [];
    foreach (fl_rd_dom($html)->query('//*[@data-fl-node]') as $element) {
        $nodes[] = $element;
    }

    return $nodes;
}

// Pre:  none
// Post: returns the class tokens of $value as a sorted list
function fl_ph_tokens(?string $value): array
{
    $tokens = preg_split('/\s+/', trim((string) $value), -1, PREG_SPLIT_NO_EMPTY);
    sort($tokens);

    return array_values(array_unique($tokens));
}

// Pre:  none
// Post: returns the first element start tag of $html (comments skipped)
function fl_ph_first_tag(string $html): string
{
    preg_match('/<[a-z][^>]*>/i', (string) preg_replace('/<!--.*?-->/s', '', $html), $m);

    return $m[0] ?? '';
}

describe('preview hooks', function () {
    it('lets the editor rebuild every patchable class as data-fl-static plus the compiled tokens (PV2)', function () {
        $h = RenderHarness::make();
        $checked = 0;
        foreach (ShippedPresetSource::shipped()->all() as $preset) {
            $context = $h->engine->context($preset->component, $preset, ['mode' => 'preview']);
            $html = (string) $h->engine->renderPreset($preset->component, $preset, ['mode' => 'preview', 'states' => ['dropdownOpen', 'mobileMenuOpen', 'mobileDropdownOpen']]);
            $c = $context['vars']['c'];
            foreach (fl_ph_hooked($html) as $element) {
                expect($element->hasAttribute('data-fl-static'))->toBeTrue("{$preset->component}/{$preset->handle} {$element->getAttribute('data-fl-node')}");
                $scope = $element;
                while ($scope !== null && !($scope instanceof \DOMElement && $scope->hasAttribute('data-fl-component'))) {
                    $scope = $scope->parentNode;
                }
                if ($scope === null || $scope->getAttribute('data-fl-component') !== $preset->component || $element->hasAttribute('data-fl-server')) {
                    continue;
                }
                $compiled = $c->get($element->getAttribute('data-fl-node'));
                expect(fl_ph_tokens($element->getAttribute('class')))->toBe(fl_ph_tokens($element->getAttribute('data-fl-static') . ' ' . $compiled), "{$preset->component}/{$preset->handle} {$element->getAttribute('data-fl-node')}");
                $checked++;
            }
        }

        expect($checked)->toBeGreaterThan(900);
    });

    it('marks the root of every rendered component with its component and preset (PV4)', function () {
        $h = RenderHarness::make();
        foreach (ShippedPresetSource::shipped()->all() as $preset) {
            $html = (string) $h->engine->renderPreset($preset->component, $preset, ['mode' => 'preview']);
            $first = fl_ph_first_tag($html);

            expect(str_contains($first, 'data-fl-component="' . $preset->component . '"'))->toBeTrue("{$preset->component}/{$preset->handle}")
                ->and(str_contains($first, 'data-fl-preset="' . $preset->uid . '"'))->toBeTrue("{$preset->component}/{$preset->handle}");
        }
    });

    it('scopes the nested testimonials card to its own component and preset', function () {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('testimonials', 'grid');
        $x = fl_rd_dom((string) $h->engine->renderPreset('testimonials', $preset, ['mode' => 'preview', 'repeat' => 2]));
        $cards = $x->query('//*[@data-fl-component="testimonials-card"]');
        $card = $h->engine->resolvePreset('testimonials-card', $preset->settings['refs']['card'] ?? null) ?? $h->presets->defaultFor('testimonials-card');

        expect($x->query('//*[@data-fl-component="testimonials"]')->length)->toBe(1)
            ->and($cards->length)->toBe(2)
            ->and($cards->item(0)->getAttribute('data-fl-node'))->toBe('card')
            ->and($cards->item(0)->getAttribute('data-fl-preset'))->toBe($card->uid)
            ->and($x->query('//*[@data-fl-component="testimonials"]//*[@data-fl-node="container"]')->length)->toBe(1);
    });

    it('omits data-fl-preset for unsaved settings of a new preset', function () {
        $h = RenderHarness::make();
        $first = fl_ph_first_tag((string) $h->engine->renderPreset('cta', null, ['mode' => 'preview', 'settings' => [], 'variant' => 'default']));

        expect($first)->toContain('data-fl-component="cta"')->and($first)->not->toContain('data-fl-preset');
    });

    it('marks class-dependent nodes for a server render (PV5)', function () {
        $h = RenderHarness::make();
        $footer = $h->presets->byHandle('footer', 'newsletter-column');
        $withHr = $footer->with(['settings' => array_replace_recursive($footer->settings, ['nodes' => ['footerHr' => ['style' => ['borderWidth' => 'thin']]]])]);
        $x = fl_rd_dom((string) $h->engine->renderPreset('footer', $withHr, ['mode' => 'preview']));
        $entries = fl_rd_dom((string) $h->engine->renderPreset('entries', $h->presets->byHandle('entries', 'blog-cards'), ['mode' => 'preview']));

        expect($x->query('//hr[@data-fl-node="footerHr"]')->item(0)->hasAttribute('data-fl-server'))->toBeTrue()
            // Besides the rule, only the form's parts, the form fragment's server nodes.
            ->and($x->query('//*[@data-fl-server][not(ancestor::*[@data-fl-node="form"])]')->length)->toBe(1)
            ->and($x->query('//*[@data-fl-node="form"]//*[@data-fl-server]')->length)->toBeGreaterThan(0)
            ->and($entries->query('//*[@data-fl-node="button"][@data-fl-server]')->length)->toBeGreaterThan(0)
            ->and($entries->query('//*[@data-fl-server][not(@data-fl-node="button")]')->length)->toBe(0);
    });

    it('gives the footer social icon its node hook on the link, and the icon that fills it its own, the social image node', function () {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('footer', 'spacious');
        $context = $h->engine->context('footer', $preset, ['mode' => 'preview']);
        $x = fl_rd_dom((string) $h->engine->renderPreset('footer', $preset, ['mode' => 'preview']));
        $icons = $x->query('//a[@data-fl-node="socialIcon"]/svg');

        $link = $x->query('//a[@data-fl-node="socialIcon"]')->item(0);

        expect($icons->length)->toBeGreaterThan(0)
            ->and($icons->item(0)->getAttribute('data-fl-node'))->toBe('socialImage')
            ->and($icons->item(0)->getAttribute('class'))->toBe($context['vars']['c']->get('socialImage'))
            ->and($link->getAttribute('data-fl-static'))->toBe('')
            ->and($link->getAttribute('class'))->toBe($context['vars']['c']->get('socialIcon'));
    });
});

describe('site render', function () {
    it('carries no editor hook in any preset', function () {
        $h = RenderHarness::make();
        foreach (ShippedPresetSource::shipped()->all() as $preset) {
            expect((string) $h->engine->renderPreset($preset->component, $preset, ['mode' => 'site']))->not->toContain('data-fl-node')
                ->not->toContain('data-fl-static')
                ->not->toContain('data-fl-component')
                ->not->toContain('data-fl-preset')
                ->not->toContain('data-fl-server');
        }
    });

    it('keeps the footer social icons as the node classes on their links, raster and SVG icons filling them, without hooks', function () {
        $h = RenderHarness::make(['globals' => fl_ph_footer_globals(), 'svg' => static fn (object $asset): string => '<svg viewBox="0 0 24 24"><path/></svg>']);
        $preset = $h->presets->byUid('74885068-be7b-4a79-91a9-014f0e7f2935');
        $c = $h->engine->context('footer', $preset, ['mode' => 'site'])['vars']['c'];
        $classes = $c->get('socialIcon');
        $html = (string) $h->engine->renderGlobal('footer', ['preset' => $preset->uid]);
        $x = fl_rd_dom($html);

        expect($x->query('//a[@class="' . $classes . '"]/img[@class="' . $c->get('socialImage') . '"]')->length)->toBeGreaterThan(0)
            ->and($x->query('//a[@class="' . $classes . '"]/svg[@class="' . $c->get('socialImage') . '"]')->length)->toBeGreaterThan(0)
            ->and($html)->not->toContain('data-fl-');
    });
});

describe('fl.attrs without (PV3)', function () {
    it('drops compiled tokens only, never renders the option, and flags the element in preview', function () {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('nav', 'links-center');
        foreach (['preview', 'site'] as $mode) {
            $vars = $h->engine->context('nav', $preset, ['mode' => $mode])['vars'];
            $compiled = $vars['c']->get('mobileMenu');
            $first = preg_split('/\s+/', $compiled)[0];
            $out = (string) $vars['fl']->attrs($vars['c'], 'mobileMenu', ['class' => "keep {$first}", 'without' => [$first, 'absent']]);

            expect($out)->not->toContain('without')
                ->and(fl_ph_tokens(preg_match('/class="([^"]*)"/', $out, $m) ? $m[1] : ''))->toBe(fl_ph_tokens(implode(' ', array_diff(preg_split('/\s+/', $compiled), [$first])) . " keep {$first}"));
            if ($mode === 'preview') {
                expect($out)->toContain('data-fl-server')->toContain("data-fl-static=\"keep {$first}\"");
            } else {
                // A class may name a runtime state (not-data-fl-open:hidden); no editor hook is an attribute.
                expect((string) preg_replace('/class="[^"]*"/', '', $out))->not->toContain('data-fl-');
            }
        }
    });

    it('opens the nav mobile menu by its open mark: its classes its preset\'s alone, pinned (P15)', function () {
        $h = RenderHarness::make();
        foreach (ShippedPresetSource::shipped()->all() as $preset) {
            if ($preset->component !== 'nav') {
                continue;
            }
            $x = fl_rd_dom((string) $h->engine->renderPreset('nav', $preset, ['mode' => 'preview', 'states' => ['mobileMenuOpen']]));
            $menu = $x->query('//*[@data-fl-node="mobileMenu"]')->item(0);
            $compiled = $h->engine->context('nav', $preset, ['mode' => 'preview'])['vars']['c']->get('mobileMenu');

            expect(fl_ph_tokens($menu->getAttribute('class')))->toBe(fl_ph_tokens($compiled))
                ->and(fl_ph_tokens($compiled))->toContain('not-data-fl-open:hidden')
                ->and($menu->hasAttribute('data-fl-open'))->toBeTrue()
                ->and($menu->getAttribute('data-fl-static'))->toBe('')
                ->and($menu->getAttribute('data-fl-pinned'))->toBe('mobileMenuOpen');
        }
    });
});

describe('per-variant preview repeat (MAN1)', function () {
    it('previews feature list with 6 items and entries featured with 3 by default', function () {
        $h = RenderHarness::make();
        $count = static function (string $component, string $handle, array $options = []) use ($h): int {
            $preset = $h->presets->byHandle($component, $handle);

            return count($h->engine->context($component, $preset, ['mode' => 'preview'] + $options)['vars']['p']['items']);
        };
        $listHandle = array_values(array_filter(ShippedPresetSource::shipped()->all(), static fn (Preset $p): bool => $p->component === 'feature' && $p->variant === 'list'))[0]->handle;
        $gridHandle = array_values(array_filter(ShippedPresetSource::shipped()->all(), static fn (Preset $p): bool => $p->component === 'feature' && $p->variant === 'grid'))[0]->handle;
        $featuredHandle = array_values(array_filter(ShippedPresetSource::shipped()->all(), static fn (Preset $p): bool => $p->component === 'entries' && $p->variant === 'featured'))[0]->handle;

        expect($count('feature', $listHandle))->toBe(6)
            ->and($count('feature', $gridHandle))->toBe(4)
            ->and($count('entries', $featuredHandle))->toBe(3)
            ->and($count('entries', 'blog-cards'))->toBe(6)
            ->and($count('feature', $listHandle, ['repeat' => 2]))->toBe(2)
            ->and($count('entries', $featuredHandle, ['repeat' => 99]))->toBe(9);
    });

    it('takes a variant placeholder override in preview only', function () {
        $definition = RenderHarness::library()->get('feature');
        $resolver = new \celo4ever\fieldslibrary\render\PropResolver(new \celo4ever\fieldslibrary\render\SiteReader(), new ArrayAssetSource());
        $settings = ['nodes' => [], 'toggles' => [], 'options' => [], 'refs' => [], 'samples' => []];
        $props = $resolver->resolve($definition, $settings, 'preview', null, ['variant' => 'list']);

        expect(count($props['items']))->toBe(6)
            ->and(count($resolver->resolve($definition, $settings, 'preview', null, ['variant' => 'nope'])['items']))->toBe(4);
    });
});

describe('renderWithNotes (API7)', function () {
    it('returns the markup without note comments and the notes beside it', function () {
        $h = RenderHarness::make(['devMode' => true]);
        $preset = $h->presets->byHandle('hero', 'split');
        $result = $h->engine->renderWithNotes('hero', $preset, ['mode' => 'preview']);
        $bad = $h->engine->renderWithNotes('hero', null, ['mode' => 'preview', 'settings' => ['nodes' => ['ghost' => []]]]);

        expect($result['html'])->toBe((string) RenderHarness::make()->engine->renderPreset('hero', $preset, ['mode' => 'preview']))
            ->and($result['notes'])->toBe([])
            ->and($bad['html'])->not->toContain('<!--')
            ->and($bad['notes'][0])->toContain('settings do not validate')
            ->and($h->engine->renderWithNotes('nope', null))->toBeNull();
    });
});
