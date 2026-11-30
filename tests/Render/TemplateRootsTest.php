<?php

use celo4ever\fieldslibrary\render\TemplateRoots;

// The '_fl' template root's base paths (render\TemplateRoots): the component library's precedence turned around, so
// the source whose component wins a handle also gives its templates.

it('tries the latest source first and the plugin last, each parent once', function () {
    $plugin = '/app/plugins/fields-library/src/components';
    $site = '/app/fields-library/components';
    $pack = '/app/vendor/acme/pack/components';
    $sources = ["{$plugin}/hero", "{$plugin}/cta", "{$site}/area-cta", "{$site}/hero", "{$pack}/map/"];

    expect(TemplateRoots::for($plugin, $sources))->toBe([$pack, $site, $plugin])
        ->and(TemplateRoots::for("{$plugin}/", $sources))->toBe([$pack, $site, $plugin]);
});

it('keeps the plugin as the only root when no other source has components', function () {
    $plugin = '/app/plugins/fields-library/src/components';

    expect(TemplateRoots::for($plugin, ["{$plugin}/hero"]))->toBe([$plugin])
        ->and(TemplateRoots::for($plugin, []))->toBe([$plugin]);
});
