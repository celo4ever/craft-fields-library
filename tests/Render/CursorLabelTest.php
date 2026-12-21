<?php

use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

// The Cursor label (docs/specs/MOTION.md, HOOKS.md §23): the hook the runtime reads, written by fl.attrs() where the
// preset sets it, on a carousel's viewport (Drag) and on a card's link as a whole (View, docs/specs/CARD-LINK.md). The
// page's layer is the Section's cursor variant (LayersTest).

// Pre:  $component has a carousel viewport ('carousel' or 'hero-carousel'); $label is a Cursor label, or null for none
// Post: returns what fl.attrs() writes on that viewport with its default preset's settings and $label
function fl_cl_viewport(string $component, ?string $label): string
{
    $h = RenderHarness::make();
    $preset = $h->presets->defaultFor($component);
    $settings = $preset->settings;
    if ($label !== null) {
        $settings['nodes']['viewport']['style']['cursorLabel'] = $label;
    }
    $vars = $h->engine->context($component, $preset->with(['settings' => $settings]), ['mode' => 'site'])['vars'];

    return (string) $vars['fl']->attrs($vars['c'], 'viewport');
}

it('marks a viewport whose preset gives it a Cursor label for the runtime, with its marker class', function (string $component) {
    expect(fl_cl_viewport($component, 'drag'))->toContain('data-fl-cursor="drag"', 'fl-cursor-drag')
        ->and(fl_cl_viewport($component, null))->not->toContain('data-fl-cursor', 'fl-cursor-');
})->with(['carousel', 'hero-carousel']);

// Pre:  $label is a Cursor label, or null for none
// Post: returns what fl.attrs() writes on Portfolio Grid's card link with its shipped settings and $label, from a
//       harness of its own: an engine keeps the classes it compiled for a preset's uid
function fl_cl_card_link(?string $label): string
{
    $h = RenderHarness::make();
    $preset = $h->presets->byHandle('entries', 'portfolio-grid');
    $settings = $preset->settings;
    if ($label !== null) {
        $settings['nodes']['link']['style']['cursorLabel'] = $label;
    }
    $vars = $h->engine->context('entries', $preset->with(['settings' => $settings]), ['mode' => 'site'])['vars'];

    return (string) $vars['fl']->attrs($vars['c'], 'link');
}

it('marks a card\'s link as a whole whose preset gives it View, with its marker class', function () {
    expect(fl_cl_card_link('view'))->toContain('data-fl-cursor="view"', 'fl-cursor-view')
        ->and(fl_cl_card_link(null))->not->toContain('data-fl-cursor', 'fl-cursor-');
});

it('offers the Cursor label where a pointer\'s action spans a whole box: a carousel\'s viewport, which a drag anywhere moves, and a card\'s link as a whole, which a click anywhere opens', function () {
    $profiles = require dirname(__DIR__, 2) . '/src/controls/profiles.php';
    $offering = array_keys(array_filter($profiles, static fn (array $groups): bool => in_array('cursorLabel', $groups, true)));

    expect($offering)->toBe(['carousel:viewport', 'card:link']);
});
