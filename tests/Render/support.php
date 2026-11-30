<?php

use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use Twig\Markup;

// Shared helpers of the render tests (tests/Render/**). Every test file loads it with require_once; the
// 'fl_rd_' prefix keeps the global names unique.

// Pre:  $text is a line of text, or HTML of inline content
// Post: returns it as an inline text field (fl_inline_text) gives it: CKEditor field data, one paragraph
function fl_rd_inline(string $text): Markup
{
    return new Markup('<p>' . $text . '</p>', 'UTF-8');
}

// Pre:  $fields maps field handle => value
// Post: returns a ContentBlock-like element holding $fields
function fl_rd_block(array $fields, ?int $id = null, ?string $type = null): FakeElement
{
    return new FakeElement($id, $type, $fields);
}

// Pre:  none
// Post: returns a hero Matrix block like /engine #5026, with the given overrides of its titles and background
function fl_rd_hero_block(array $titles = [], array $background = [], array $fields = []): FakeElement
{
    $titles += [
        'fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Estudio Vela')]),
        'fl_subtitle_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Arquitectura y diseño de espacios')]),
        'fl_description_field' => fl_rd_block(['fl_simple_rich_text' => new Markup('<p>Diseñamos edificios.</p>', 'UTF-8')]),
        'fl_link_collection' => new FakeQuery([
            fl_rd_block(['fl_link' => new FakeLink('https://example.com/proyectos', 'Ver proyectos')], 11, 'fl_entry_normalLink'),
        ]),
    ];
    $background += ['fl_image_video' => new FakeQuery([new FakeAsset('/uploads/112-1600x900.jpg')])];

    return new FakeElement(5026, 'fl_hero_module', $fields + [
        'fl_hero_dropdown' => null,
        'fl_titles' => fl_rd_block($titles),
        'fl_image_video' => new FakeQuery([]),
        'fl_assets_content' => fl_rd_block(['fl_background_content' => fl_rd_block($background)]),
    ]);
}

// Pre:  $html is an HTML fragment
// Post: returns its DOM, wrapped in a root <div id="r">
function fl_rd_dom(string $html): DOMXPath
{
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="r">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($doc);
}


// Pre:  $settings is a preset settings object; $ids are node ids
// Post: returns $settings with the visibility of every node of $ids hidden on every breakpoint (P8)
function fl_rd_hidden(array $settings, string ...$ids): array
{
    foreach ($ids as $id) {
        $settings['nodes'][$id]['style']['visibility'] = 'hidden';
    }

    return $settings;
}

// Pre:  $settings is a preset settings object
// Post: returns false when node $id is hidden on every breakpoint as the shipped presets write it (the
//       scalar visibility 'hidden'), else true
function fl_rd_shown(array $settings, string $id): bool
{
    return ($settings['nodes'][$id]['style']['visibility'] ?? null) !== 'hidden';
}

// Pre:  $settings is a preset settings object; $ids are node ids
// Post: returns $settings with the visibility of every node of $ids unset (shown on every breakpoint)
function fl_rd_shown_all(array $settings, string ...$ids): array
{
    foreach ($ids as $id) {
        unset($settings['nodes'][$id]['style']['visibility']);
    }

    return $settings;
}

// Pre:  $form is the block's fl_form value
// Post: returns a Form Matrix block with a title, a description and $form
function fl_form_block(?string $form = 'contact'): FakeElement
{
    return new FakeElement(7001, 'fl_form_module', [
        'fl_form_dropdown' => null,
        'fl_heading_tag' => null,
        'fl_form_content' => fl_rd_block([
            'fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Contact.')]),
            'fl_simple_rich_text' => new Markup('<p>Write to us.</p>', 'UTF-8'),
        ]),
        'fl_form' => $form,
    ]);
}

// Pre:  $settings are a Form preset's settings
// Post: returns them with no value on the form's parts (the nodes 'form.*'), as the forms plugin draws the form alone
function fl_form_bare(array $settings): array
{
    $settings['nodes'] = array_filter($settings['nodes'], static fn (string $id): bool => !str_starts_with($id, 'form.'), ARRAY_FILTER_USE_KEY);

    return $settings;
}

// A Section content's bg hover asset the render tests resolve (no shipped preset names an asset as a background).
const FL_RD_SECTION_HOVER_ASSET = '042fd43c-f5b3-4493-8031-42ccc6fcceb1';

// Pre:  none
// Post: returns the settings of the shipped Section 'vertical-none' with its content given the bg hover
//       FL_RD_SECTION_HOVER_ASSET
function fl_rd_section_hover(\celo4ever\fieldslibrary\tests\Render\Support\RenderHarness $h): array
{
    $settings = $h->presets->byHandle('section', 'vertical-none')->settings;
    $settings['nodes']['content']['bg'] = ['image' => null, 'hover' => FL_RD_SECTION_HOVER_ASSET];

    return $settings;
}
