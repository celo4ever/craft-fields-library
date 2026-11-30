<?php

use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;
use Twig\Markup;

require_once __DIR__ . '/support.php';

// The heading fragment (src/components/_fragments/heading.twig) takes its shape and every tag from the manifest
// use: the wrapper when the use has one, each part the use includes, and each element's tag through c.tag()
// (P12), so a template passes only the use id.

// Pre:  $use holds the heading use's params beyond 'use' and 'id'; $harness more RenderHarness::make() options
// Post: returns a harness over a demo component whose template includes the fragment with its id only (its
//       directory is removed when the process ends)
function fl_hf_demo(array $use, array $harness = []): RenderHarness
{
    $root = sys_get_temp_dir() . '/fl-hf-' . bin2hex(random_bytes(6));
    mkdir("{$root}/_fl/demo/templates", 0777, true);
    register_shutdown_function(static fn () => exec('rm -rf ' . escapeshellarg($root)));
    $manifest = [
        'handle' => 'demo',
        'name' => 'Demo',
        'category' => 'modules',
        'settingsVersion' => 1,
        'props' => ['heading' => ['use' => 'heading', 'source' => 'fl_section_titles']],
        'variants' => ['default' => ['label' => 'Demo', 'nodes' => [
            ['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [['use' => 'heading', 'id' => 'heading'] + $use]],
        ]]],
    ];
    file_put_contents("{$root}/_fl/demo/component.php", '<?php return ' . var_export($manifest, true) . ';');
    file_put_contents("{$root}/_fl/demo/templates/default.twig", "<div {{ fl.attrs(c, 'root') }}>{% include '_fl/_fragments/heading.twig' with {c: c, p: p, t: t, fl: fl, meta: meta, id: 'heading'} only %}</div>");
    $library = new ComponentLibrary(RenderHarness::registry(), ["{$root}/_fl/demo"]);

    return RenderHarness::make(['library' => $library, 'overrideDir' => $root, 'presets' => new ShippedPresetSource([])] + $harness);
}

// Pre:  $html is a preview render
// Post: returns node id => tag of every element carrying data-fl-node, in document order
function fl_hf_tags(string $html): array
{
    $tags = [];
    foreach (fl_rd_dom($html)->query('//*[@data-fl-node]') as $element) {
        $tags[$element->getAttribute('data-fl-node')] = $element->nodeName;
    }

    return $tags;
}

describe('the chip icon', function () {
    // Pre:  $chip holds the fl_chip_field fields
    // Post: returns the demo heading rendered on the site with that chip and a title
    $site = static function (array $chip, array $settings = []): DOMXPath {
        $source = fl_rd_block(['fl_section_titles' => fl_rd_block([
            'fl_chip_field' => fl_rd_block($chip),
            'fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Title')]),
        ])]);

        $harness = ['svg' => static fn (object $asset): string => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M12 2l3 7h7l-6 5 2 8-6-4-6 4 2-8-6-5h7z"/></svg>'];

        return fl_rd_dom((string) fl_hf_demo([], $harness)->engine->renderPreset('demo', null, ['mode' => 'site', 'source' => $source] + ($settings === [] ? [] : ['settings' => $settings])));
    };
    $svg = static fn (): FakeAsset => new FakeAsset('/uploads/star.svg', 'Star', null, 24, 24, 'image', 'image/svg+xml');

    it('draws an SVG icon inline before the chip\'s text, hidden from assistive technology', function () use ($site, $svg) {
        $x = $site(['fl_simpleLabel' => 'New', 'fl_image' => new FakeQuery([$svg()])]);
        $chip = $x->query('//span')->item(0);

        expect($chip?->firstChild?->nodeName)->toBe('svg')
            ->and($chip?->firstChild?->attributes?->getNamedItem('aria-hidden')?->nodeValue)->toBe('true')
            ->and($chip?->textContent)->toBe('New');
    });

    it('draws a chip that has only an icon, and no chip without either', function () use ($site, $svg) {
        expect($site(['fl_image' => new FakeQuery([$svg()])])->query('//span/svg')->length)->toBe(1)
            ->and($site([])->query('//span')->length)->toBe(0);
    });

    it('draws a raster icon as a decorative <img> that never takes the page\'s first image priority', function () {
        $hero = fl_rd_hero_block(background: ['fl_image_video' => new FakeQuery([])], fields: ['fl_hero_dropdown' => 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7', 'fl_image_video' => new FakeQuery([new FakeAsset('/uploads/599.jpg', 'Visual', null, 1600, 900)])], titles: [
            'fl_chip_field' => fl_rd_block(['fl_simpleLabel' => 'New', 'fl_image' => new FakeQuery([new FakeAsset('/uploads/star.png', 'Star', null, 48, 48)])]),
        ]);
        $x = fl_rd_dom((string) RenderHarness::make()->engine->renderBlock($hero));
        $icon = $x->query('//img[@src="/uploads/star.png"]')->item(0);

        expect($icon?->getAttribute('alt'))->toBe('')
            ->and($icon?->hasAttribute('fetchpriority'))->toBeFalse()
            ->and($x->query('//img[@fetchpriority="high"]')->item(0)?->getAttribute('src'))->toBe('/uploads/599.jpg');
    });
});

describe('the heading fragment', function () {
    it('renders the wrapper and every part with the tags the manifest use declares', function () {
        $h = fl_hf_demo(['wrapperTag' => 'section', 'chipTag' => 'p', 'titleTag' => 'h3']);

        expect(fl_hf_tags((string) $h->engine->renderPreset('demo', null, ['mode' => 'preview'])))->toBe([
            'root' => 'div',
            'heading' => 'section',
            'heading.chip' => 'p',
            'heading.chipIcon' => 'svg',
            'heading.title' => 'h3',
            'heading.subtitle' => 'p',
            'heading.description' => 'div',
        ]);
    });

    it('leaves out the wrapper and the parts the use leaves out', function () {
        $h = fl_hf_demo(['wrapper' => false, 'chip' => false, 'subtitle' => false, 'titleTag' => 'h1']);

        expect(fl_hf_tags((string) $h->engine->renderPreset('demo', null, ['mode' => 'preview'])))->toBe([
            'root' => 'div',
            'heading.title' => 'h1',
            'heading.description' => 'div',
        ]);
    });

    it('renders a part with the tag its preset chooses, the chip too once the use makes it a text', function () {
        $h = fl_hf_demo(['chipTag' => 'p']);
        $settings = ['nodes' => ['heading.chip' => ['tag' => 'h6'], 'heading.title' => ['tag' => 'h4']]];

        expect(fl_hf_tags((string) $h->engine->renderPreset('demo', null, ['mode' => 'preview', 'settings' => $settings])))->toMatchArray([
            'heading' => 'div',
            'heading.chip' => 'h6',
            'heading.title' => 'h4',
        ]);
    });

    it('prints the title and the subtitle as inline texts, their marked words kept and no <p> in the heading, and the chip as text', function () {
        $source = fl_rd_block(['fl_section_titles' => fl_rd_block([
            'fl_chip_field' => fl_rd_block(['fl_simpleLabel' => 'R&D']),
            'fl_title_field' => fl_rd_block(['fl_inline_text' => new Markup('<p>Less <span class="fl-mark-accent">setup</span>.</p><p>More <em>possibility</em>.</p>', 'UTF-8')]),
            'fl_subtitle_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Built <strong>for</strong> teams')]),
        ])]);
        $dom = fl_rd_dom((string) fl_hf_demo(['chipTag' => 'p'])->engine->renderPreset('demo', null, ['mode' => 'site', 'source' => $source]));
        $inner = static fn (string $tag): string => implode('', array_map(
            static fn (DOMNode $n): string => (string) $n->ownerDocument?->saveHTML($n),
            iterator_to_array($dom->query("//{$tag}")->item(0)?->childNodes ?? []),
        ));

        expect($inner('h2'))->toBe('Less <span class="fl-mark-accent">setup</span>.<br>More <em>possibility</em>.')
            ->and($inner('p[2]'))->toBe('Built <strong>for</strong> teams')
            ->and($dom->query('//h2//p')->length)->toBe(0)
            ->and($dom->query('//p')->item(0)?->textContent)->toBe('R&D');
    });

    it('is included with the use id alone by every shipped template', function () {
        $templates = glob(dirname(__DIR__, 2) . '/src/components/*/templates/*.twig');
        $includes = [];
        foreach ($templates as $file) {
            preg_match_all("/include '_fl\\/_fragments\\/heading\\.twig' with (\\{[^}]*\\})/", (string) file_get_contents($file), $m);
            array_push($includes, ...$m[1]);
        }

        expect($includes)->not->toBeEmpty()
            ->and(array_values(array_unique($includes)))->toBe(["{c: c, p: p, t: t, fl: fl, meta: meta, id: 'heading'}"]);
    });
});
