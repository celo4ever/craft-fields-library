<?php

use celo4ever\fieldslibrary\brand\MotionSample;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/Render/support.php';
require_once dirname(__DIR__) . '/Figma/support.php';

// The Motion tab's mock texts (docs/specs/MOTION-SYSTEM.md §8, GET api/brand/motion-sample): the header's first four
// link labels and the Home's first headline, read as the site's pages read them, each with its fallback.

// Pre:  $items are fl_nav items
// Post: returns the globals of a site whose header menu holds $items
function fl_ms_globals(array $items): array
{
    return ['fl_global_nav' => new FakeElement(865, null, ['fl_nav' => new FakeQuery($items)])];
}

// Pre:  none
// Post: returns a normal link item
function fl_ms_link(int $id, string $label): FakeElement
{
    return new FakeElement($id, 'fl_entry_normalLink', ['fl_link' => new FakeLink("https://example.com/{$id}", $label)]);
}

// Pre:  $title is the Section's title HTML, or null for none; $modules its module blocks
// Post: returns a Section block (vertical-none) with that title and modules
function fl_ms_section(?string $title, array $modules = []): FakeElement
{
    return new FakeElement(7000, 'fl_section_module', [
        'fl_section_dropdown' => 'd7051dff-9322-42c1-bd3e-67191b4c36d1',
        'fl_section_titles' => $title === null ? null : fl_rd_block(['fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline($title)])]),
        'fl_modules_engine' => new FakeQuery($modules),
    ]);
}

// Pre:  $sections are Section blocks
// Post: returns a page entry holding $sections
function fl_ms_page(array $sections): FakeElement
{
    return new FakeElement(1, null, ['fl_sections_engine' => new FakeQuery($sections)]);
}

describe('build', function () {
    it('pads the menu from the fallbacks by place, skipping blank labels and keeping four', function () {
        expect(MotionSample::build(' Vela ', 'vela.example', ['Work', ' ', 'Notes'], 'Move unhurried'))->toBe([
            'name' => 'Vela',
            'host' => 'vela.example',
            'links' => ['Work', 'Notes', 'Approach', 'Contact'],
            'headline' => 'Move unhurried',
        ])
            ->and(MotionSample::build('Vela', '', ['A', 'B', 'C', 'D', 'E'], ' ')['links'])->toBe(['A', 'B', 'C', 'D'])
            ->and(MotionSample::build('Vela', '', [], null))->toMatchArray(['host' => 'localhost', 'links' => MotionSample::LINKS, 'headline' => 'Vela']);
    });
});

describe('menu', function () {
    it('labels a link by its link, a dropdown by its header link or its label, as the header prints them', function () {
        $dropdown = static fn (int $id, string $label, ?FakeLink $link): FakeElement => new FakeElement($id, 'fl_dropdown_link', [
            'fl_dropdown_header' => fl_rd_block(['fl_simpleLabel' => $label, 'fl_light_switch' => $link !== null, 'fl_link' => $link]),
            'fl_link_collection' => new FakeQuery([fl_ms_link(9, 'Inside')]),
        ]);
        $engine = RenderHarness::make(['globals' => fl_ms_globals([
            fl_ms_link(1, 'Projects'),
            $dropdown(2, 'Services', null),
            $dropdown(3, 'Studio', new FakeLink('https://example.com/studio', 'The studio')),
            fl_ms_link(4, 'Contact'),
            fl_ms_link(5, 'Journal'),
        ])])->engine;

        expect(MotionSample::menu($engine, 'nav'))->toBe(['Projects', 'Services', 'The studio', 'Contact', 'Journal'])
            ->and(MotionSample::sample($engine, 'Vela', 'vela.example', 'nav', null)['links'])->toBe(['Projects', 'Services', 'The studio', 'Contact']);
    });

    it('reads an imported header\'s menu by what its manifest declares: its list of links', function () {
        $library = new ComponentLibrary(RenderHarness::registry(), [...ComponentLibrary::discover(dirname(__DIR__, 2) . '/src/components'), fl_fg_fixture('home-header/expected/package/home-header')]);
        $links = new FakeQuery(array_map(static fn (string $label): FakeElement => fl_rd_block(['textLink' => new FakeLink('https://example.com/', $label)]), ['Docs', 'Pricing']));
        $engine = RenderHarness::make(['library' => $library, 'globals' => ['fl_home_header' => new FakeElement(870, null, ['fl_home_header_links' => $links])]])->engine;

        expect(MotionSample::menu($engine, 'home-header'))->toBe(['Docs', 'Pricing'])
            ->and(MotionSample::sample($engine, 'Vela', 'vela.example', 'home-header', null)['links'])->toBe(['Docs', 'Pricing', 'Approach', 'Contact']);
    });

    it('reads nothing from a component that is no global, nor from a header without its global set', function () {
        $engine = RenderHarness::make()->engine;

        expect(MotionSample::menu($engine, 'hero'))->toBe([])
            ->and(MotionSample::menu($engine, 'nope'))->toBe([])
            ->and(MotionSample::menu($engine, 'nav'))->toBe([])
            ->and(MotionSample::sample($engine, 'Vela', 'vela.example', false, null)['links'])->toBe(MotionSample::LINKS);
    });
});

describe('headline', function () {
    it('takes the first main heading in page order as plain text: a Section\'s own before its modules\'', function () {
        $engine = RenderHarness::make()->engine;
        $hero = fl_rd_hero_block(['fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Move <em>unhurried</em><br>every day &amp; night')])]);

        expect(MotionSample::headline($engine, fl_ms_page([fl_ms_section(null, [$hero])])))->toBe('Move unhurried every day & night')
            ->and(MotionSample::headline($engine, fl_ms_page([fl_ms_section(null), fl_ms_section('Our studio', [$hero])])))->toBe('Our studio');
    });

    it('falls back to the site\'s name for a Home without a heading, or no Home', function () {
        $engine = RenderHarness::make()->engine;
        $untitled = fl_rd_hero_block(['fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline(' ')])]);

        expect(MotionSample::headline($engine, fl_ms_page([fl_ms_section(null, [$untitled])])))->toBeNull()
            ->and(MotionSample::headline($engine, fl_ms_page([])))->toBeNull()
            ->and(MotionSample::sample($engine, 'Vela', 'vela.example', false, fl_ms_page([]))['headline'])->toBe('Vela')
            ->and(MotionSample::sample($engine, 'Vela', 'vela.example', false, null)['headline'])->toBe('Vela');
    });
});
