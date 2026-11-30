<?php

use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayFormProvider;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/support.php';

// The footer templates (src/components/footer/templates/default.twig, form.twig and their partials): their markup
// (RI §2.15).

// Pre:  $form is the Footer global's form handle, or null for none picked
// Post: returns the globals of a site like the showcase's: a raster logo, four social links (three own icons, raster,
//       SVG and one without a URL, and LinkedIn by its network), a plain-header column, a linked-header column, two
//       privacy links and $form
function fl_rc_footer_globals(?string $form = null): array
{
    $social = static fn (?string $url, ?FakeAsset $icon, string $network = ''): FakeElement => new FakeElement(null, 'fl_social_media', [
        'fl_social_network' => $network,
        'fl_simple_url' => $url === null ? null : new FakeLink($url),
        'fl_image' => new FakeQuery($icon === null ? [] : [$icon]),
    ]);
    $column = static fn (string $label, ?FakeLink $link, array $links): FakeElement => new FakeElement(null, 'fl_footer_column', [
        'fl_footer_column_header' => fl_rd_block(['fl_simpleLabel' => $label, 'fl_light_switch' => $link !== null, 'fl_link' => $link]),
        'fl_link_collection' => new FakeQuery(array_map(static fn (FakeLink $l): FakeElement => new FakeElement(null, 'fl_entry_normalLink', ['fl_link' => $l]), $links)),
    ]);

    return [
        'fl_company' => new FakeElement(1, null, [
            'name' => 'Estudio Vela',
            'fl_logo' => new FakeQuery([new FakeAsset('/uploads/logo.png', 'Logo', null, 172, 47)]),
            'fl_social_media_collection' => new FakeQuery([
                $social('https://instagram.com/estudiovela', new FakeAsset('/uploads/ig.png', 'Instagram')),
                $social('https://x.com/estudiovela', new FakeAsset('/uploads/x.svg', 'X', null, 24, 24, 'image', 'image/svg+xml')),
                $social(null, new FakeAsset('/uploads/fb.png', 'Facebook')),
                $social('https://linkedin.com/company/estudiovela', null, 'linkedin'),
            ]),
        ]),
        'fl_footer' => new FakeElement(866, null, [
            'fl_form' => $form,
            'formTitle' => 'Recibe nuestras novedades',
            'description' => 'Arquitectura y diseño de espacios.',
            'fl_footer_columns' => new FakeQuery([
                $column('Estudio', null, [new FakeLink('https://example.com/estudio', 'Sobre nosotros'), new FakeLink('https://example.com/proyectos', 'Proyectos')]),
                $column('Servicios', new FakeLink('https://example.com/servicios', 'Servicios'), [new FakeLink('https://example.com/servicios', 'Interiorismo')]),
            ]),
            'fl_privacy_links' => new FakeQuery([
                new FakeElement(null, 'fl_entry_normalLink', ['fl_link' => new FakeLink('https://example.com/legal', 'Aviso legal')]),
                new FakeElement(null, 'fl_entry_normalLink', ['fl_link' => new FakeLink('https://example.com/privacidad', 'Política de privacidad')]),
            ]),
        ]),
    ];
}

const FL_RC_FOOTERS = ['spacious', 'stacked', 'centered', 'minimal', 'split-image', 'newsletter-column', 'newsletter-top', 'newsletter-band'];
const FL_RC_FORM_FOOTERS = ['newsletter-column', 'newsletter-top', 'newsletter-band'];

describe('footer in preview mode', function () {
    it('renders every footer preset with its variant\'s structure and the node hooks', function (string $handle) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('footer', $handle);
        $context = $h->engine->context('footer', $preset, ['mode' => 'preview']);
        $html = (string) $h->engine->renderPreset('footer', $preset, ['mode' => 'preview']);
        $x = fl_rd_dom($html);
        $t = $preset->settings['toggles'];
        $shown = static fn (string $id): bool => fl_rd_shown($preset->settings, $id);
        $withForm = $preset->variant === 'form';

        expect($context['template'])->toBe("_fl/footer/templates/{$preset->variant}.twig")
            ->and($x->query('/html/body/div[@id="r"]/footer[@data-fl-node="footer"]/div[@data-fl-node="container"]/div[@data-fl-node="grid"]/div[@data-fl-node="logoCol"]')->length)->toBe(1)
            ->and($x->query('//div[@data-fl-node="logoCol"]/p[@data-fl-node="description"]')->item(0)?->textContent)->toBe($shown('description') ? 'Short description about what your company does and what you stand for.' : null)
            ->and($x->query('//div[@data-fl-node="logoCol"]/div[@data-fl-node="socialRow"]/a[@data-fl-node="socialIcon"]')->length)->toBe($t['social'] && $shown('socialRow') ? 3 : 0)
            ->and($x->query('//div[@data-fl-node="columnsCol"]/div[@data-fl-node="columnItem"]')->length)->toBe($shown('columnsCol') ? 3 : 0)
            ->and($x->query('//hr')->length)->toBe($context['vars']['c']->get('footerHr') === '' ? 0 : 1)
            ->and($x->query('//div[@data-fl-node="footerBottom"]/p[@data-fl-node="copyright"]')->item(0)?->textContent)->toBe('© ' . date('Y') . ' YourBrand. All rights reserved.')
            ->and($x->query('//div[@data-fl-node="footerBottom"]/ul[@data-fl-node="privacyNav"]/li/a[@data-fl-node="privacyNav.link"]')->length)->toBe(2)
            ->and($x->query('//div[@data-fl-node="footerBottom"]/div[@data-fl-node="socialRowBottom"]/a[@data-fl-node="socialIcon"]')->length)->toBe($t['socialBottom'] ? 3 : 0)
            // The form: the forms plugin's first form in the form box under its title and text, only in a footer with form.
            ->and($x->query('//div[@data-fl-node="grid"]/div[@data-fl-node="formBox"]/div[@data-fl-node="form"]/form[@data-inline]')->length)->toBe($withForm ? 1 : 0)
            ->and($x->query('//form')->length)->toBe($withForm ? 1 : 0)
            ->and($x->query('//div[@data-fl-node="formIntro"]/p[@data-fl-node="formTitle"]')->item(0)?->textContent)->toBe($withForm ? 'Get the latest news' : null)
            // Without form: the image panel and the contact, each only where the preset shows it.
            ->and($x->query('/html/body/div[@id="r"]/footer/div[@data-fl-node="imagePanel"][contains(concat(" ", @class, " "), " relative ")]')->length)->toBe(!$withForm && $shown('imagePanel') ? 1 : 0)
            ->and($x->query('//div[@data-fl-node="contact"]/p[@data-fl-node="phone"]/a[@href="tel:0123456789"]')->item(0)?->textContent)->toBe(!$withForm && $shown('contact') ? '0123 456 789' : null)
            ->and($x->query('//div[@data-fl-node="contact"]/p[@data-fl-node="contactLabel"]')->item(0)?->textContent)->toBe(!$withForm && $shown('contact') ? 'Call us' : null)
            ->and($x->query('//div[@data-fl-node="contact"]/p[@data-fl-node="email"]/a[@href="mailto:hello@example.com"]')->item(0)?->textContent)->toBe(!$withForm && $shown('contact') ? 'hello@example.com' : null)
            ->and($x->query('//div[@data-fl-node="contact"]/address[@data-fl-node="address"]/br')->length)->toBe(!$withForm && $shown('contact') ? 1 : 0)
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
    })->with(FL_RC_FOOTERS);

    it('styles the form with the Form presets\' parts, so its look and its error colours are theirs, and previews the newsletter', function (string $handle) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('footer', $handle);
        $parts = static fn (array $nodes): array => array_filter($nodes, static fn (string $id): bool => str_starts_with($id, 'form.'), ARRAY_FILTER_USE_KEY);

        expect($parts($preset->settings['nodes']))->toEqual($parts($h->presets->byHandle('form', 'stacked')->settings['nodes']))
            ->and($preset->settings['samples'])->toBe(['form' => 'newsletter']);
    })->with(FL_RC_FORM_FOOTERS);

    it('renders the divider and no social icons when the settings say so, and keeps in the default preset its description\'s and social row\'s values', function () {
        $settings = [
            'nodes' => ['footerHr' => ['style' => ['borderColor' => 'neutral-200']]],
            'toggles' => ['social' => false, 'socialBottom' => false],
        ];
        $x = fl_rd_dom((string) RenderHarness::make()->engine->renderPreset('footer', null, ['mode' => 'preview', 'settings' => $settings]));
        $blank = fl_rd_dom((string) RenderHarness::make()->engine->renderPreset('footer', null, ['mode' => 'preview']));

        expect($x->query('//hr[@data-fl-node="footerHr"]')->length)->toBe(1)
            ->and($x->query('//a[@data-fl-node="socialIcon"]')->length)->toBe(0)
            ->and($blank->query('//p[@data-fl-node="description"]')->item(0)->getAttribute('class'))->toBe('fl-text-body-md text-sm leading-[1.7143] text-[var(--fl-neutral-600)] max-w-[384px]')
            ->and($blank->query('//div[@data-fl-node="socialRow"]')->item(0)->getAttribute('class'))->toBe('mt-[var(--fl-spacing-lg)] flex items-center gap-[var(--fl-spacing-md)]');
    });
});

describe('footer with samples', function () {
    it('previews the logo sample and its social links as networks, each icon filling its link with its name beside it', function () {
        $assets = new ArrayAssetSource(['logo' => new AssetView('/uploads/logo.png', 'Logo', 172, 47), 'icon' => new AssetView('/uploads/ig.png', 'Instagram', 24, 24)]);
        $h = RenderHarness::make(['assets' => $assets]);
        $preset = $h->presets->byHandle('footer', 'spacious');
        $settings = ['samples' => ['logo' => 'logo', 'socialIcon' => 'icon']] + $preset->settings;
        $x = fl_rd_dom((string) $h->engine->renderPreset('footer', null, ['mode' => 'preview', 'settings' => $settings]));

        expect($x->query('//div[@data-fl-node="logoCol"]/img')->item(0)->getAttribute('class'))->toBe('w-auto h-12 block')
            ->and($x->query('//div[@data-fl-node="logoCol"]/img')->item(0)->getAttribute('data-fl-node'))->toBe('logo')
            ->and($x->query('//a[@data-fl-node="socialIcon"][contains(@class, "w-6 h-6")]/svg[contains(concat(" ", @class, " "), " block ")][contains(concat(" ", @class, " "), " size-full ")][@fill="currentColor"][@aria-hidden="true"]')->length)->toBe(3)
            ->and(array_map(static fn (DOMNode $n): string => $n->textContent, iterator_to_array($x->query('//div[@data-fl-node="socialRow"]/a/span[contains(concat(" ", @class, " "), " sr-only ")]'))))->toBe(['Facebook', 'Instagram', 'LinkedIn'])
            ->and($x->query('//a[@data-fl-node="socialIcon"]/img')->length)->toBe(0);
    });
});

describe('footer on the site', function () {
    it('renders the globals, the social icon size on its link and raster and SVG icons alike filling it (N18, K5)', function () {
        $h = RenderHarness::make(['globals' => fl_rc_footer_globals(), 'svg' => static fn (object $asset): string => '<svg viewBox="0 0 24 24"><path/></svg>']);
        $html = (string) $h->engine->renderGlobal('footer', ['preset' => '74885068-be7b-4a79-91a9-014f0e7f2935']);
        $x = fl_rd_dom($html);
        $logoCol = $x->query('//footer/div/div[1]/div[1]')->item(0);
        $socials = $x->query('//footer/div/div[1]/div[1]/div/a');
        $header = $x->query('//footer/div/div[1]/div[2]/div[2]/a')->item(0);

        expect($x->query('img', $logoCol)->item(0)->getAttribute('class'))->toBe('w-auto h-12 block')
            ->and($x->query('img', $logoCol)->item(0)->getAttribute('alt'))->toBe('Logo')
            ->and($x->query('p', $logoCol)->item(0)->textContent)->toBe('Arquitectura y diseño de espacios.')
            ->and($socials->length)->toBe(4)
            ->and($socials->item(0)->getAttribute('href'))->toBe('https://instagram.com/estudiovela')
            ->and(explode(' ', $socials->item(0)->getAttribute('class')))->toContain('w-6', 'h-6', 'inline-flex', 'overflow-hidden')
            ->and(explode(' ', $x->query('img', $socials->item(0))->item(0)->getAttribute('class')))->toEqualCanonicalizing(['block', 'size-full'])
            ->and($x->query('img', $socials->item(0))->item(0)->getAttribute('alt'))->toBe('Instagram')
            ->and(explode(' ', $x->query('svg', $socials->item(1))->item(0)->getAttribute('class')))->toEqualCanonicalizing(['block', 'size-full'])
            ->and($socials->item(2)->getAttribute('href'))->toBe('/')
            ->and(trim($socials->item(0)->textContent))->toBe('')
            ->and($socials->item(3)->getAttribute('href'))->toBe('https://linkedin.com/company/estudiovela')
            ->and($x->query('svg[@fill="currentColor"][@aria-hidden="true"][contains(concat(" ", @class, " "), " size-full ")]/path', $socials->item(3))->length)->toBe(1)
            ->and($x->query('span[contains(concat(" ", @class, " "), " sr-only ")]', $socials->item(3))->item(0)?->textContent)->toBe('LinkedIn')
            ->and($x->query('//footer/div/div[1]/div[2]/div[1]/p')->item(0)->textContent)->toBe('Estudio')
            ->and($header->getAttribute('href'))->toBe('https://example.com/servicios')
            ->and(explode(' ', $header->getAttribute('class')))->toContain('block')
            ->and($x->query('//footer/div/div[1]/div[2]/div[1]/ul/li/a')->length)->toBe(2)
            ->and($x->query('//footer/div/div[2]/p')->item(0)->textContent)->toBe('© ' . date('Y') . ' Estudio Vela. All rights reserved.')
            ->and($x->query('//footer/div/div[2]/ul/li/a')->item(1)->textContent)->toBe('Política de privacidad')
            ->and($x->query('//footer/div/div[2]/div/a')->length)->toBe(0)
            ->and($x->query('//hr')->length)->toBe(0)
            ->and($x->query('//*[@data-fl-node]')->length)->toBe(0);
    });

    it('renders no stand-in text: no copyright without the company name, no newsletter without content, even when shown', function () {
        $globals = fl_rc_footer_globals();
        $globals['fl_company'] = new FakeElement(1, null, ['fl_logo' => new FakeQuery([]), 'fl_social_media_collection' => new FakeQuery([])]);
        $h = RenderHarness::make(['globals' => $globals]);
        $preset = $h->presets->byUid('74885068-be7b-4a79-91a9-014f0e7f2935');
        $html = (string) $h->engine->renderPreset('footer', $preset, ['mode' => 'site', 'source' => $globals['fl_footer'], 'settings' => fl_rd_shown_all($preset->settings, 'newsletterCol')]);
        $x = fl_rd_dom($html);

        expect($x->query('//footer/div/div[2]/p')->length)->toBe(0)
            ->and($x->query('//input')->length)->toBe(0)
            ->and($x->query('//button')->length)->toBe(0)
            ->and($html)->not->toContain('PrebuiltUI')
            ->and($html)->not->toContain('All rights reserved')
            ->and($html)->not->toContain('STAY UPDATED');
    });

    it('renders the Footer global\'s form in the form box of a footer with form, never in one without, and none without one picked', function () {
        $forms = new ArrayFormProvider(['contact' => 'Contact', 'newsletter' => 'Newsletter']);
        $render = static fn (?string $form, string $preset): DOMXPath => fl_rd_dom((string) RenderHarness::make(['globals' => fl_rc_footer_globals($form), 'forms' => $forms])->engine->renderGlobal('footer', ['preset' => $preset]));
        $column = '5b374501-5932-45f4-b865-cac4bf9b79f7';
        $none = $render(null, $column);
        $x = $render('newsletter', $column);
        $spacious = $render('newsletter', '74885068-be7b-4a79-91a9-014f0e7f2935');

        expect($x->query('//footer/div/div[1]/div[3]/div[2]/form[@data-form="newsletter"]')->length)->toBe(1)
            ->and($x->query('//footer/div/div[1]/div[3]/div[1]/p')->item(0)?->textContent)->toBe('Recibe nuestras novedades')
            ->and($x->query('//footer/div/div[1]/div[1]/div/a')->length)->toBe(4)
            ->and($none->query('//form')->length)->toBe(0)
            ->and($spacious->query('//form')->length)->toBe(0)
            ->and($forms->rendered)->toBe(['newsletter']);
    });

    it('draws Split with image\'s panel only with an image, and the phone as a tel: link of its digits, or as text without one', function () {
        $split = '692226fb-5827-48ce-831f-db4f3d57b034';
        $render = static function (array $company, array $footer = []) use ($split): DOMXPath {
            $globals = fl_rc_footer_globals();
            $globals['fl_company'] = new FakeElement(1, null, $company + ['name' => 'Estudio Vela', 'fl_logo' => new FakeQuery([]), 'fl_social_media_collection' => new FakeQuery([])]);
            $globals['fl_footer'] = new FakeElement(866, null, $footer + ['description' => 'Lunes a viernes, 9 a 18 h.']);

            return fl_rd_dom((string) RenderHarness::make(['globals' => $globals])->engine->renderGlobal('footer', ['preset' => $split]));
        };
        $bare = $render(['tel' => '+34 (93) 555-12 34 ext. 2']);
        $pictured = $render(['tel' => 'Llámanos'], ['image' => new FakeQuery([new FakeAsset('/uploads/estudio.jpg', 'Estudio')])]);

        expect($bare->query('/html/body/div[@id="r"]/footer/div')->length)->toBe(1)
            ->and($bare->query('//a[starts-with(@href, "tel:")]')->item(0)?->getAttribute('href'))->toBe('tel:+349355512342')
            ->and($pictured->query('/html/body/div[@id="r"]/footer/div[1]/img[@src="/uploads/estudio.jpg"]')->length)->toBe(1)
            ->and($pictured->query('//a[starts-with(@href, "tel:")]')->length)->toBe(0)
            ->and($pictured->query('//footer//p[.="Llámanos"]')->length)->toBe(1);
    });

    it('draws Split with image\'s email as a mailto: link and its address in lines, and the contact with any of the three, «Call us» only with a phone', function () {
        $split = '692226fb-5827-48ce-831f-db4f3d57b034';
        $render = static function (array $company): DOMXPath {
            $globals = fl_rc_footer_globals();
            $globals['fl_company'] = new FakeElement(1, null, $company + ['name' => 'Estudio Vela', 'fl_logo' => new FakeQuery([]), 'fl_social_media_collection' => new FakeQuery([])]);
            $addresses = static fn (object $address): array => ['Carrer de Mallorca 1', '08008 Barcelona'];

            return fl_rd_dom((string) RenderHarness::make(['globals' => $globals, 'addresses' => $addresses])->engine->renderGlobal('footer', ['preset' => '692226fb-5827-48ce-831f-db4f3d57b034']));
        };
        $all = $render(['tel' => '930 000 000', 'mail' => 'hello@example.com', 'address' => new FakeQuery([new FakeElement(7, null, [])])]);
        $mailOnly = $render(['mail' => 'hello@example.com']);
        $contact = '//a[starts-with(@href, "mailto:")]/ancestor::div[1]';
        $address = $all->query($contact . '/address')->item(0);

        expect(array_map(static fn (DOMNode $n): string => $n->nodeName, iterator_to_array($all->query($contact . '/*'))))->toBe(['p', 'p', 'p', 'address'])
            ->and($all->query($contact . '/p[1]')->item(0)?->textContent)->toBe('Call us')
            ->and($all->query($contact . '/p[3]/a[@href="mailto:hello@example.com"]')->item(0)?->textContent)->toBe('hello@example.com')
            ->and($address?->textContent)->toBe('Carrer de Mallorca 108008 Barcelona')
            ->and($address?->getElementsByTagName('br')->length)->toBe(1)
            ->and($mailOnly->query($contact . '/*')->length)->toBe(1)
            ->and($mailOnly->query('//footer//p[.="Call us"]')->length)->toBe(0)
            ->and($render([])->query('//footer//address | //a[starts-with(@href, "mailto:")]')->length)->toBe(0);
    });

    it('draws the contact only for the lines its preset shows: a hidden phone takes «Call us» with it', function () {
        $h = RenderHarness::make();
        $globals = fl_rc_footer_globals();
        $globals['fl_company'] = new FakeElement(1, null, ['name' => 'Estudio Vela', 'tel' => '930 000 000', 'fl_logo' => new FakeQuery([]), 'fl_social_media_collection' => new FakeQuery([])]);
        $settings = fl_rd_hidden($h->presets->byHandle('footer', 'split-image')->settings, 'phone');
        $x = fl_rd_dom((string) RenderHarness::make(['globals' => $globals])->engine->renderPreset('footer', '692226fb-5827-48ce-831f-db4f3d57b034', ['mode' => 'site', 'source' => $globals['fl_footer'], 'settings' => $settings]));

        expect($x->query('//footer//p[.="Call us"] | //a[starts-with(@href, "tel:")]')->length)->toBe(0);
    });

    it('escapes every address line, so an address cannot write markup', function () {
        $globals = fl_rc_footer_globals();
        $globals['fl_company'] = new FakeElement(1, null, ['name' => 'Estudio Vela', 'address' => new FakeQuery([new FakeElement(7, null, [])]), 'fl_logo' => new FakeQuery([]), 'fl_social_media_collection' => new FakeQuery([])]);
        $addresses = static fn (object $address): array => ['<img src=x onerror=alert(1)>', 'Barcelona'];
        $html = (string) RenderHarness::make(['globals' => $globals, 'addresses' => $addresses])->engine->renderGlobal('footer', ['preset' => '692226fb-5827-48ce-831f-db4f3d57b034']);

        expect($html)->toContain('&lt;img src=x onerror=alert(1)&gt;<br>Barcelona')
            ->and($html)->not->toContain('<img src=x');
    });

    it('translates the copyright line, its year and holder filled in', function () {
        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/src/components/footer/templates/_bottom.twig');

        expect($source)->toContain("'© {year} {holder}. All rights reserved.'|t('fields-library', {year: 'now'|date('Y'), holder: p.copyright})")
            ->and($source)->not->toContain('PrebuiltUI');
    });

    it('skips an empty description', function () {
        $globals = fl_rc_footer_globals();
        $globals['fl_footer'] = new FakeElement(866, null, ['description' => '  ']);
        $x = fl_rd_dom((string) RenderHarness::make(['globals' => $globals])->engine->renderGlobal('footer', ['preset' => '74885068-be7b-4a79-91a9-014f0e7f2935']));

        expect($x->query('//footer/div/div[1]/div[1]/p')->length)->toBe(0)
            ->and($x->query('//footer/div/div[1]/div[2]/div')->length)->toBe(0);
    });
});
