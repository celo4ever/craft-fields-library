<?php

use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/support.php';

// The nav templates (src/components/nav/templates/start|center|end.twig with _links.twig, _mobile.twig and _menu.twig):
// the three header hierarchies (RI §2.14) and the runtime hooks of resources/runtime/HOOKS.md §1.

// A dropdown panel's Closed look, its preset's (P15): the runtime marks it open (data-fl-open), and only then it shows.
const FL_RC_NAV_CLOSED = ['not-data-fl-open:opacity-0', 'not-data-fl-open:invisible'];

// Pre:  none
// Post: returns the globals of a site like the showcase's: a normal link, a dropdown without a header
//       link, a dropdown whose header is a link, and another normal link
function fl_rc_nav_globals(): array
{
    $normal = static fn (int $id, string $url, string $label): FakeElement => new FakeElement($id, 'fl_entry_normalLink', ['fl_link' => new FakeLink($url, $label)]);
    $children = static fn (string ...$labels): FakeQuery => new FakeQuery(array_map(
        static fn (string $label): FakeElement => new FakeElement(null, 'fl_entry_normalLink', ['fl_link' => new FakeLink('https://example.com/servicios', $label)]),
        $labels,
    ));
    $dropdown = static fn (int $id, string $label, ?FakeLink $link, FakeQuery $items): FakeElement => new FakeElement($id, 'fl_dropdown_link', [
        'fl_dropdown_header' => fl_rd_block(['fl_simpleLabel' => $label, 'fl_light_switch' => $link !== null, 'fl_link' => $link]),
        'fl_link_collection' => $items,
    ]);

    return [
        'fl_global_nav' => new FakeElement(865, null, [
            'fl_nav' => new FakeQuery([
                $normal(1, 'https://example.com/proyectos', 'Proyectos'),
                $dropdown(2, 'Servicios', null, $children('Diseño residencial', 'Interiorismo')),
                $dropdown(3, 'Estudio', new FakeLink('https://example.com/estudio', 'Estudio'), $children('Equipo')),
                $normal(4, 'https://example.com/contacto', 'Contacto'),
            ]),
            'cta_link' => new FakeLink('https://example.com/contacto', 'Hablemos'),
        ]),
        'fl_company' => new FakeElement(1, null, ['fl_logo' => new FakeQuery([new FakeAsset('/uploads/logo.png', 'Logo', null, 172, 47)])]),
    ];
}

// Pre:  $class is a class attribute value
// Post: returns its tokens
function fl_rc_nav_tokens(string $class): array
{
    return preg_split('/\s+/', trim($class), -1, PREG_SPLIT_NO_EMPTY);
}

describe('nav in preview mode', function () {
    it('renders every nav preset with its v1 hierarchy, every element a node, and the closed runtime marks', function (string $handle) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('nav', $handle);
        $context = $h->engine->context('nav', $preset, ['mode' => 'preview']);
        $html = (string) $h->engine->renderPreset('nav', $preset, ['mode' => 'preview', 'blockId' => 'p1']);
        $x = fl_rd_dom($html);
        $t = $preset->settings['toggles'];
        $o = $preset->settings['options'];
        $variant = $preset->variant;
        $nav = $x->query('/html/body/div[@id="r"]/nav[@data-fl-node="nav"]')->item(0);
        $linksParent = $variant === 'start' ? 'div[@data-fl-node="logoGroup"]' : 'div[@data-fl-node="container"]';
        $ctaParent = $variant === 'end' ? 'div[@data-fl-node="links"]' : 'div[@data-fl-node="container"]';
        $panel = $x->query('//div[@data-fl-dropdown-panel]')->item(0);
        $menu = $x->query('//nav/div[@id]')->item(0);
        $node = static fn (string $id): array => fl_rc_nav_tokens($context['vars']['c']->get($id));

        expect($context['template'])->toBe("_fl/nav/templates/{$variant}.twig")
            ->and($nav->hasAttribute('data-fl-nav'))->toBeTrue()
            ->and(fl_rc_nav_tokens($nav->getAttribute('class')))->toBe($node('nav'))
            ->and(array_intersect(['relative', 'sticky'], $node('nav')))->not->toBe([])
            ->and($x->query('//nav/div[@data-fl-node="container"]/div[@data-fl-node="logoGroup"]')->length)->toBe($variant === 'start' ? 1 : 0)
            ->and($x->query("//{$linksParent}/a[@data-fl-node='logoLink' and @href='/']/img[@data-fl-node='logo']")->length)->toBe(1)
            ->and(fl_rc_nav_tokens($x->query("//{$linksParent}/div[@data-fl-node='links']/ul[@data-fl-node='linkList']")->item(0)?->getAttribute('class') ?? ''))->toContain('hidden', 'md:flex')
            ->and($x->query('//ul/li[@data-fl-node="linkItem"]/a[@data-fl-node="link"]')->length)->toBe(3)
            ->and($x->query('//ul/li[@data-fl-node="dropdownItem"][@data-fl-dropdown]')->item(0)->getAttribute('data-fl-dropdown'))->toBe($o['openMode'])
            ->and($x->query('//ul/li/button[@data-fl-node="dropdown" and @type="button" and @data-fl-dropdown-toggle and @aria-haspopup="true" and @aria-expanded="false"]/svg[@data-fl-node="dropdownChevron"][@data-fl-chevron]')->length)->toBe(1)
            ->and($node('dropdownChevron'))->toContain('in-aria-expanded:rotate-180')
            ->and($panel->getAttribute('data-fl-node'))->toBe('dropdownPanel')
            ->and($panel->hasAttribute('data-fl-open'))->toBeFalse()
            ->and($panel->hasAttribute('data-fl-closed'))->toBeFalse()
            // The panel opens at the Brand's base duration with its ease out (the motion standard's header row).
            ->and(fl_rc_nav_tokens($panel->getAttribute('class')))->toContain('absolute', 'top-full', 'left-0', 'motion-safe:duration-[var(--fl-duration-base)]', 'ease-[var(--fl-ease-out)]', ...FL_RC_NAV_CLOSED)
            ->and(preg_grep('/^motion-safe:transition-\[[a-z,-]*\bopacity\b/', fl_rc_nav_tokens($panel->getAttribute('class'))))->not->toBe([])
            ->and($x->query('//div[@data-fl-dropdown-panel]/a[@data-fl-node="dropdownLink"]')->length)->toBe(3)
            ->and($x->query("//{$ctaParent}/div[@data-fl-node='ctaWrap']/a[@data-fl-node='cta']")->length)->toBe(1)
            ->and($node('ctaWrap'))->toContain('hidden', 'md:flex')
            ->and($x->query('//nav/div[@data-fl-node="container"]/div[@data-fl-node="mobileBar"]/div[@data-fl-node="mobileCtaWrap"]/a[@data-fl-node="cta"]')->length)->toBe($t['ctaMobile'] ? 1 : 0)
            ->and($x->query('//div[@data-fl-node="mobileBar"]/button[@data-fl-node="mobileToggle"][@data-fl-toggle="fl-nav-p1-menu"][@type="button"][@aria-controls="fl-nav-p1-menu"][@aria-expanded="false"][@aria-label="Menu"]/span[@data-fl-bar]')->length)->toBe(3)
            ->and(array_map(static fn (DOMElement $bar): string => $bar->getAttribute('data-fl-node'), iterator_to_array($x->query('//button[@data-fl-node="mobileToggle"]/span'))))->toBe(['barTop', 'barMiddle', 'barBottom'])
            ->and($node('barTop'))->toContain('in-aria-expanded:rotate-45', 'in-aria-expanded:translate-y-2')
            ->and($node('barMiddle'))->toContain('in-aria-expanded:opacity-0')
            ->and($menu->getAttribute('id'))->toBe('fl-nav-p1-menu')
            ->and($menu->getAttribute('data-fl-node'))->toBe('mobileMenu')
            ->and($menu->hasAttribute('data-fl-open'))->toBeFalse()
            ->and(fl_rc_nav_tokens($menu->getAttribute('class')))->toContain('absolute', 'top-full', 'left-0', 'flex', 'not-data-fl-open:hidden')
            ->and($x->query('//div[@id="fl-nav-p1-menu"]/a[@data-fl-node="mobileLink"]')->length)->toBe(3)
            ->and($x->query('//div[@id="fl-nav-p1-menu"]/button[@data-fl-node="mobileDropdown" and @data-fl-toggle="fl-nav-p1-sub-3"][@type="button"][@aria-controls="fl-nav-p1-sub-3"][@aria-expanded="false"]/svg[@data-fl-node="mobileDropdownChevron"][@aria-hidden="true"]/path[@stroke="currentColor"]')->length)->toBe(1)
            ->and($x->query('//button[not(@type="button")]')->length)->toBe(0)
            ->and($x->query('//div[@id="fl-nav-p1-sub-3"][@data-fl-node="mobileDropdownList"][not(@data-fl-open)]/a[@data-fl-node="mobileDropdownLink"]')->length)->toBe(3)
            ->and($node('mobileDropdownList'))->toContain('flex', 'flex-col', 'not-data-fl-open:hidden')
            ->and($x->query('//div[@id="fl-nav-p1-menu"]/a[@data-fl-node="mobileCta"]')->length)->toBe(1)
            // The template passes no static token: the only ones are the motion role's, which fl.attrs() adds (FlHelper::roleHooks()).
            ->and(array_diff(array_merge(...array_map(static fn (DOMElement $el): array => fl_rc_nav_tokens($el->getAttribute('data-fl-static')), [...$x->query('//*[@data-fl-static]')])), ['fl-role-link', 'fl-role-button', 'fx-text-swap']))->toBe([])
            ->and($html)->not->toContain('data-fl-pinned')
            ->and($html)->not->toContain('onclick')
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
    })->with(['links-center', 'links-right', 'links-left', 'links-right-light', 'links-right-dark']);

    it('renders the preview states open and pinned (HOOKS.md §1.5)', function (string $variant) {
        $h = RenderHarness::make();
        $html = (string) $h->engine->renderPreset('nav', null, ['mode' => 'preview', 'variant' => $variant, 'states' => ['dropdownOpen', 'mobileMenuOpen', 'mobileDropdownOpen']]);
        $x = fl_rd_dom($html);
        $menu = $x->query('//div[@id="fl-nav-p1-menu"]')->item(0);
        $sub = $x->query('//div[@id="fl-nav-p1-sub-3"]')->item(0);

        expect($x->query('//ul/li[@data-fl-dropdown]')->item(0)->getAttribute('data-fl-pinned'))->toBe('dropdownOpen')
            ->and($x->query('//button[@data-fl-dropdown-toggle]')->item(0)->getAttribute('aria-expanded'))->toBe('true')
            ->and($x->query('//div[@data-fl-dropdown-panel]')->item(0)->hasAttribute('data-fl-open'))->toBeTrue()
            ->and($menu->getAttribute('data-fl-pinned'))->toBe('mobileMenuOpen')
            ->and($menu->getAttribute('data-fl-node'))->toBe('mobileMenu')
            ->and($menu->hasAttribute('data-fl-open'))->toBeTrue()
            ->and($sub->getAttribute('data-fl-pinned'))->toBe('mobileDropdownOpen')
            ->and($sub->hasAttribute('data-fl-open'))->toBeTrue()
            ->and($x->query('//button[@data-fl-toggle="fl-nav-p1-menu"]')->item(0)->getAttribute('aria-expanded'))->toBe('true')
            ->and($x->query('//button[@data-fl-toggle="fl-nav-p1-sub-3"]')->item(0)->getAttribute('aria-expanded'))->toBe('true');
    })->with(['start', 'center', 'end']);

    it('emits the click mode, and the scroll looks as the root\'s state classes', function () {
        $settings = ['options' => ['openMode' => 'click'], 'nodes' => ['nav' => ['style' => ['position' => 'sticky', 'top' => '0', 'zIndex' => '50', 'translateY' => ['scrollHidden' => '-full'], 'bgColor' => ['scrolled' => 'white/90']]]]];
        $x = fl_rd_dom((string) RenderHarness::make()->engine->renderPreset('nav', null, ['mode' => 'preview', 'variant' => 'end', 'settings' => $settings]));
        $nav = $x->query('//nav')->item(0);

        expect($nav->hasAttribute('data-fl-nav'))->toBeTrue()
            ->and(fl_rc_nav_tokens($nav->getAttribute('class')))->toContain('sticky', 'top-0', 'z-50', 'data-fl-scroll-hidden:-translate-y-full', 'data-fl-scrolled:bg-white/90')
            ->and($x->query('//li[@data-fl-dropdown="click"]')->length)->toBe(1);
    });
});

describe('a new nav preset', function () {
    it('shows the desktop link list from md, centred and spaced as its template drew it, starting from the manifest\'s initial values', function (string $variant) {
        $h = RenderHarness::make();
        $settings = RenderHarness::library()->get('nav')->initialSettings($variant);
        $list = fl_rd_dom((string) $h->engine->renderPreset('nav', null, ['mode' => 'site', 'variant' => $variant, 'settings' => $settings]))->query('//ul')->item(0);

        expect(fl_rc_nav_tokens($list->getAttribute('class')))->toEqualCanonicalizing(['md:flex', 'hidden', 'items-center', 'gap-10']);
    })->with(['start', 'center', 'end']);
});

describe('nav with samples', function () {
    it('previews the logo sample inside the logo link as the logo node, with its own classes and never the link class (N18)', function (string $variant) {
        $assets = new ArrayAssetSource(['logo' => new AssetView('/uploads/logo.png', 'Logo', 172, 47)]);
        $settings = ['samples' => ['logo' => 'logo'], 'nodes' => ['logo' => ['style' => ['imageHeight' => '12', 'imageWidth' => 'auto']]]];
        $html = (string) RenderHarness::make(['assets' => $assets])->engine->renderPreset('nav', null, ['mode' => 'preview', 'variant' => $variant, 'settings' => $settings]);
        $img = fl_rd_dom($html)->query('//a[@href="/" and not(@class)]/img')->item(0);

        expect($img->getAttribute('src'))->toBe('/uploads/logo.png')
            ->and($img->getAttribute('width'))->toBe('172')
            ->and($img->getAttribute('data-fl-node'))->toBe('logo')
            ->and($img->getAttribute('class'))->toBe('w-auto h-12');
    })->with(['start', 'center', 'end']);

    it('gives the neutral placeholder of a missing logo sample the logo size of every shipped preset (P7)', function (string $handle) {
        $h = RenderHarness::make();
        $img = fl_rd_dom((string) $h->engine->renderPreset('nav', $h->presets->byHandle('nav', $handle), ['mode' => 'preview']))->query('//img[@data-fl-node="logo"]')->item(0);

        expect($img->getAttribute('src'))->toStartWith('data:image/svg+xml,')
            ->and(explode(' ', $img->getAttribute('class')))->toContain('h-12', 'w-auto');
    })->with(['links-left', 'links-center', 'links-right', 'links-right-dark', 'links-right-light']);
});

describe('nav on the site', function () {
    it('renders the global nav with block-unique ids, the logo image without the link\'s classes (N18) and both dropdown headers', function () {
        $h = RenderHarness::make(['globals' => fl_rc_nav_globals()]);
        $html = (string) $h->engine->renderGlobal('nav', ['preset' => '474c3672-3f18-4571-b84d-56c24fb407c5']);
        $x = fl_rd_dom($html);
        $logo = $x->query('//nav/div/a[@href="/"]')->item(0);
        $headerLink = $x->query('//ul/li[@data-fl-dropdown][2]/div[1]')->item(0);

        // The link draws the focus ring every focusable element shows; the image inside takes none of it.
        expect($logo->getAttribute('class'))->toBe('focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--fl-ink-accent)] focus-visible:outline-solid')
            ->and($x->query('//nav/div/a[@href="/"]/img')->item(0)->getAttribute('class'))->toBe('w-auto h-12')
            ->and($x->query('//nav/div/a[@href="/"]/img')->item(0)->getAttribute('alt'))->toBe('Logo')
            ->and($x->query('//ul/li/a')->length)->toBe(2)
            ->and($x->query('//ul/li[@data-fl-dropdown][1]/button[@data-fl-dropdown-toggle]')->item(0)->textContent)->toBe('Servicios')
            ->and($headerLink->getElementsByTagName('a')->item(0)->getAttribute('href'))->toBe('https://example.com/estudio')
            ->and($x->query('//ul/li[@data-fl-dropdown][2]/div/button[@aria-label="Toggle submenu" and @data-fl-dropdown-toggle]/svg[@data-fl-chevron]')->length)->toBe(1)
            ->and($x->query('//button[@data-fl-toggle="fl-nav-865-menu"][@aria-controls="fl-nav-865-menu"][@aria-expanded="false"][@aria-label="Menu"][@type="button"]')->length)->toBe(1)
            ->and($x->query('//div[@id="fl-nav-865-menu"]/button[@aria-controls="fl-nav-865-sub-2"][@aria-expanded="false"][@type="button"]')->length)->toBe(1)
            ->and($x->query('//ul/li[@data-fl-dropdown][2]/div[@data-fl-dropdown-panel]/a')->item(0)->textContent)->toBe('Equipo')
            ->and($x->query('//button[@data-fl-toggle="fl-nav-865-menu"]')->length)->toBe(1)
            ->and($x->query('//div[@id="fl-nav-865-menu"]')->length)->toBe(1)
            ->and($x->query('//div[@id="fl-nav-865-menu"]/button[@data-fl-toggle="fl-nav-865-sub-2"]')->item(0)?->textContent)->toContain('Servicios')
            ->and($x->query('//div[@id="fl-nav-865-menu"]/button[@data-fl-toggle="fl-nav-865-sub-3"]')->item(0)?->textContent)->toContain('Estudio')
            ->and($x->query('//div[@id="fl-nav-865-sub-2"]/a')->length)->toBe(2)
            ->and($x->query('//div[@id="fl-nav-865-sub-3"]/a')->length)->toBe(1)
            ->and($x->query('//div[@id="fl-nav-865-menu"]/a[last()]')->item(0)->textContent)->toBe('Hablemos')
            ->and(fl_rc_nav_tokens($x->query('//div[@id="fl-nav-865-menu"]/a[last()]')->item(0)->getAttribute('class')))->toContain('inline-flex')
            ->and($x->query('//*[@data-fl-node]')->length)->toBe(0)
            ->and($html)->not->toContain('data-fl-pinned')
            ->and($html)->not->toContain('<script');
    });

    it('names its home link with the company\'s name where there is no logo, else with the site\'s name (WCAG 2.4.4)', function (?string $name, FakeQuery $logo, string $text, int $images) {
        $globals = fl_rc_nav_globals();
        $globals['fl_company'] = new FakeElement(1, null, ['name' => $name, 'fl_logo' => $logo, 'site' => (object) ['name' => 'Vela']]);
        $h = RenderHarness::make(['globals' => $globals]);
        $x = fl_rd_dom((string) $h->engine->renderGlobal('nav', ['preset' => '474c3672-3f18-4571-b84d-56c24fb407c5']));
        $link = $x->query('//nav/div/a[@href="/"]')->item(0);

        expect(trim($link->textContent))->toBe($text)
            ->and($link->getElementsByTagName('img')->length)->toBe($images);
    })->with([
        'no logo, a name' => ['Estudio Vela', new FakeQuery([]), 'Estudio Vela', 0],
        'no logo, no name' => [null, new FakeQuery([]), 'Vela', 0],
        'a logo' => ['Estudio Vela', new FakeQuery([new FakeAsset('/uploads/logo.png', 'Logo', null, 172, 47)]), '', 1],
    ]);

    it('flattens each dropdown in the phone menu into its own link, or into its links when it has none', function () {
        $h = RenderHarness::make(['globals' => fl_rc_nav_globals()]);
        $preset = $h->presets->byUid('474c3672-3f18-4571-b84d-56c24fb407c5');
        $settings = $preset->settings;
        $settings['options']['mobileDropdowns'] = 'flatten';
        $x = fl_rd_dom((string) $h->engine->renderGlobal('nav', ['preset' => $preset->uid, 'settings' => $settings]));
        $links = iterator_to_array($x->query('//div[@id="fl-nav-865-menu"]/a'));
        $mobileLink = fl_rc_nav_tokens($links[0]->getAttribute('class'));

        expect($x->query('//div[@id="fl-nav-865-menu"]/button')->length)->toBe(0)
            ->and($x->query('//div[starts-with(@id, "fl-nav-865-sub-")]')->length)->toBe(0)
            ->and(array_map(static fn (DOMElement $a): string => $a->textContent, $links))->toBe(['Proyectos', 'Diseño residencial', 'Interiorismo', 'Estudio', 'Contacto', 'Hablemos'])
            ->and($links[3]->getAttribute('href'))->toBe('https://example.com/estudio')
            ->and(fl_rc_nav_tokens($links[1]->getAttribute('class')))->toBe($mobileLink)
            ->and(fl_rc_nav_tokens($links[3]->getAttribute('class')))->toBe($mobileLink);
    });
});

describe('nav CTA', function () {
    it('takes its look from its button style alone: content gives the link and its label, never an icon', function (string $variant) {
        $icons = ['arrow-right.svg' => '<svg class="bi"><path d="M0"/></svg>'];
        $globals = fl_rc_nav_globals(true);
        $html = (string) RenderHarness::make(['globals' => $globals, 'icons' => $icons])->engine->renderPreset('nav', null, ['mode' => 'site', 'variant' => $variant, 'source' => $globals['fl_global_nav'], 'settings' => ['toggles' => ['ctaMobile' => true]]]);
        $x = fl_rd_dom($html);
        // The desktop CTA, its copy in the mobile bar and the menu's.
        $ctas = iterator_to_array($x->query('//a[normalize-space()="Hablemos"]'));

        expect($ctas)->toHaveCount(3);
        foreach ($ctas as $cta) {
            expect(trim($cta->textContent))->toBe('Hablemos')
                ->and($cta->getAttribute('href'))->toBe('https://example.com/contacto')
                ->and($x->query('svg[@class="bi"]', $cta)->length)->toBe(0);
        }
    })->with(['start', 'center', 'end']);
});
