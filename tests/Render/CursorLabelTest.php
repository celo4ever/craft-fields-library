<?php

use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

// A carousel viewport's Cursor label (docs/specs/MOTION.md, HOOKS.md §23): the hook the runtime reads, written by
// fl.attrs() where the preset sets it, on the carousels' viewport alone. The page's layer is the Section's cursor
// variant (LayersTest).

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

it('offers the Cursor label on a carousel\'s viewport alone, where a drag anywhere moves the slides', function () {
    $profiles = require dirname(__DIR__, 2) . '/src/controls/profiles.php';
    $offering = array_keys(array_filter($profiles, static fn (array $groups): bool => in_array('cursorLabel', $groups, true)));

    expect($offering)->toBe(['carousel:viewport']);
});
