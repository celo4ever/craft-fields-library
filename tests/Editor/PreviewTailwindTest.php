<?php

use celo4ever\fieldslibrary\controllers\PreviewController;

// The editor's tests compile the frame's forced variants (frame/bridge.ts FORCE_CSS) with package.json's tailwindcss,
// so they prove what the preview's Tailwind browser build does only while the two are the same version.

it('pins tailwindcss at the version of the Tailwind browser build the preview loads', function () {
    $pins = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/package.json'), true)['devDependencies'];
    preg_match('/@tailwindcss\/browser@([0-9.]+)$/', PreviewController::TAILWIND_BROWSER, $m);

    expect($pins['tailwindcss'] ?? null)->toBe($m[1]);
});
