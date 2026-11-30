<?php

use celo4ever\fieldslibrary\controllers\PreviewController;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

// The specimen preview (P7): a style preset has no page around it on the site, so the CP frame shows it
// centred on a transparent page, over the editor canvas, instead of at the top left of a white page.

it('previews the style components, and only them, as specimens', function () {
    $specimens = [];
    foreach (RenderHarness::library()->all() as $handle => $definition) {
        if (PreviewController::isSpecimen($definition->category())) {
            $specimens[] = $handle;
        }
    }
    sort($specimens);

    expect($specimens)->toBe(['button-style', 'link-style', 'rich-text-style', 'testimonials-card']);
});

it('gives the specimen frame a transparent page that centres the markup, and keeps the thumbnail page', function () {
    $frame = file_get_contents(dirname(__DIR__, 2) . '/src/templates/preview/frame.twig');

    expect($frame)->toContain("{%- elseif specimen ?? false %}")
        ->and($frame)->toMatch('/elseif specimen.*background: transparent !important;.*min-height: 100vh;.*align-items: center;.*justify-content: center;/s')
        ->and($frame)->toContain("{%- if transparent ?? false %}");
});

it('inlines the stored Brand after the site CSS, so it wins over the Brand the last build compiled in', function () {
    $frame = file_get_contents(dirname(__DIR__, 2) . '/src/templates/preview/frame.twig');

    expect($frame)->toMatch("/craft\\.vite\\.script\\('src\\/js\\/app\\.js'\\) \\}\\}\\s*<style>\\{\\{ brandCss\\|raw \\}\\}<\\/style>/")
        ->and(substr_count($frame, '{{ brandCss|raw }}'))->toBe(1);
});

it('keeps the editor\'s frame free of scrollbars, and the standalone preview page its own', function () {
    $frame = file_get_contents(dirname(__DIR__, 2) . '/src/templates/preview/frame.twig');

    expect($frame)->toMatch('/if editorFrame \?\? null %}.*html \{ scrollbar-width: none; \} ::-webkit-scrollbar \{ display: none; \}.*endif %}\s*\{%- if transparent/s')
        ->and(substr_count($frame, 'scrollbar-width: none'))->toBe(1);
});
