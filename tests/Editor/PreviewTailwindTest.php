<?php

use celo4ever\fieldslibrary\controllers\PreviewController;

// The preview compiles the classes of unsaved editor settings with Tailwind's browser build, which the editor build
// copies from @tailwindcss/browser into its bundle (vite.editor.config.ts), so a preview draws a preset's looks without
// a CDN. The editor's tests compile the frame's forced variants (frame/bridge.ts FORCE_CSS) with package.json's
// tailwindcss, so they prove what that build does only while the two are the same version. A variant the site's CSS
// gets from the plugin (resources/css/variants.css, through _fl-sources.css) is declared again in FORCE_CSS for the
// preview's build, which reads no site CSS, with the forced mark added: the two may differ by that mark alone, and by
// the site's hover media around a hover variant, which the preview's hover drops as its own does.

it('pins tailwindcss at the version of the Tailwind browser build the preview loads', function () {
    $pins = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/package.json'), true)['devDependencies'];

    expect($pins['@tailwindcss/browser'] ?? null)->toMatch('/^\d+\.\d+\.\d+$/D')
        ->and($pins['tailwindcss'] ?? null)->toBe($pins['@tailwindcss/browser']);
});

it('ships the Tailwind browser build in the editor bundle', function () {
    $file = dirname(__DIR__, 2) . '/src/assetbundles/editor/' . PreviewController::TAILWIND_BROWSER;

    expect(is_file($file) && filesize($file) > 0)->toBeTrue();
});

it('loads nothing into the preview frame from another origin', function () {
    $root = dirname(__DIR__, 2);

    expect((string) file_get_contents("{$root}/src/controllers/PreviewController.php"))->not->toContain('://')
        ->and((string) file_get_contents("{$root}/src/templates/preview/frame.twig"))->not->toContain('://');
});

it('declares every variant of the site\'s CSS again for the preview, its selector the site\'s and the forced mark', function () {
    $root = dirname(__DIR__, 2);
    preg_match_all('/^@custom-variant ([a-z-]+) (?:\(&:is\((.+)\)\);|\{\n  @media \(hover: hover\) \{\n    &:is\((.+)\) \{)$/m', (string) file_get_contents($root . '/resources/css/variants.css'), $site, PREG_SET_ORDER);
    preg_match_all('/`@custom-variant ([a-z-]+) \(&:is\((.+), \[\$\{FORCE_ATTRS\.([a-zA-Z]+)\}\]\)\);`/', (string) file_get_contents($root . '/resources/editor/src/frame/bridge.ts'), $preview, PREG_SET_ORDER);
    $forced = array_column($preview, 2, 1);
    $marks = array_column($preview, 3, 1);

    expect(array_column($site, 1))->toBe(['fl-focus-visible-within', 'fl-sibling-hover']);
    foreach ($site as $match) {
        $name = $match[1];
        expect($forced[$name] ?? null)->toBe(($match[2] ?? '') !== '' ? $match[2] : $match[3], $name)
            ->and($marks[$name])->toBe($name === 'fl-sibling-hover' ? 'siblingHover' : 'focusWithin');
    }
});
