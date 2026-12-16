<?php

use celo4ever\fieldslibrary\controllers\PreviewController;

// The editor's tests compile the frame's forced variants (frame/bridge.ts FORCE_CSS) with package.json's tailwindcss,
// so they prove what the preview's Tailwind browser build does only while the two are the same version. A variant the
// site's CSS gets from the plugin (resources/css/variants.css, through _fl-sources.css) is declared again in FORCE_CSS
// for the preview's build, which reads no site CSS, with the forced mark added: the two may differ by that mark alone.

it('pins tailwindcss at the version of the Tailwind browser build the preview loads', function () {
    $pins = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/package.json'), true)['devDependencies'];
    preg_match('/@tailwindcss\/browser@([0-9.]+)$/', PreviewController::TAILWIND_BROWSER, $m);

    expect($pins['tailwindcss'] ?? null)->toBe($m[1]);
});

it('declares every variant of the site\'s CSS again for the preview, its selector the site\'s and the forced mark', function () {
    $root = dirname(__DIR__, 2);
    preg_match_all('/^@custom-variant ([a-z-]+) \(&:is\((.+)\)\);$/m', (string) file_get_contents($root . '/resources/css/variants.css'), $site, PREG_SET_ORDER);
    preg_match_all('/`@custom-variant ([a-z-]+) \(&:is\((.+)\)\);`/', (string) file_get_contents($root . '/resources/editor/src/frame/bridge.ts'), $preview, PREG_SET_ORDER);
    $forced = array_column($preview, 2, 1);

    expect($site)->not->toBe([]);
    foreach ($site as [, $name, $selector]) {
        expect($forced[$name] ?? null)->toBe($selector . ', [${FORCE_ATTRS.focusWithin}]', $name);
    }
});
