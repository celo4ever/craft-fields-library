<?php

use celo4ever\fieldslibrary\controllers\PreviewController;

// THIRD-PARTY-NOTICES.md names the versions the plugin carries and loads, so a dependency bumped without its notice
// fails here: the editor's own LICENSES.md is written by its build, this file by hand.

// Pre:  none
// Post: returns THIRD-PARTY-NOTICES.md
function fl_tpn_notices(): string
{
    return (string) file_get_contents(dirname(__DIR__, 2) . '/THIRD-PARTY-NOTICES.md');
}

it('names the version of every package the plugin carries, as package.json pins it', function (string $package, string $row) {
    $pins = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/package.json'), true)['devDependencies'];

    expect(fl_tpn_notices())->toContain(str_replace('{v}', $pins[$package], $row));
})->with([
    'vue' => ['vue', '`@vue/shared`) | {v} | MIT |'],
    'pinia' => ['pinia', '| Pinia | {v} | MIT |'],
    'axe-core' => ['axe-core', '| axe-core | {v} | MPL-2.0 |'],
    'axe-core source' => ['axe-core', 'axe-core/tree/v{v}'],
    'capsize' => ['@capsizecss/metrics', '| @capsizecss/metrics | {v} | MIT |'],
    'bootstrap-icons' => ['bootstrap-icons', '| bootstrap-icons | {v} | MIT |'],
]);

it('names the Tailwind browser build the preview loads', function () {
    preg_match('/@tailwindcss\/browser@([0-9.]+)$/', PreviewController::TAILWIND_BROWSER, $m);

    expect(fl_tpn_notices())->toContain("`@tailwindcss/browser` {$m[1]}");
});

it('ships the notices and the editor build\'s licences in the Composer archive', function () {
    $attributes = (string) file_get_contents(dirname(__DIR__, 2) . '/.gitattributes');

    expect($attributes)->not->toContain('THIRD-PARTY-NOTICES')
        ->and($attributes)->not->toContain('assetbundles')
        ->and(is_file(dirname(__DIR__, 2) . '/src/assetbundles/editor/LICENSES.md'))->toBeTrue();
});
