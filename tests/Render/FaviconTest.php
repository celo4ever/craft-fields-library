<?php

use celo4ever\fieldslibrary\render\Favicon;

// The site's icons from the Company global's Favicon (render/Favicon, printed by fl.favicon() in the site layout).

it('prints an SVG favicon as the tab icon, which scales to every size', function () {
    expect(Favicon::tags('image/svg+xml', '/uploads/icon.svg', static fn (int $size): string => "/uploads/icon-{$size}.png"))
        ->toBe('<link rel="icon" type="image/svg+xml" href="/uploads/icon.svg">');
});

it('prints a raster favicon as a 32 px PNG tab icon and a 180 px home-screen icon, each a square transform', function () {
    $png = static fn (int $size): string => "/uploads/_{$size}x{$size}_crop/logo.png";

    expect(Favicon::tags('image/png', '/uploads/logo.png', $png))->toBe(implode("\n", [
        '<link rel="icon" type="image/png" sizes="32x32" href="/uploads/_32x32_crop/logo.png">',
        '<link rel="apple-touch-icon" sizes="180x180" href="/uploads/_180x180_crop/logo.png">',
    ]));
});

it('falls back to the file itself where a transform has no URL, and escapes every URL', function () {
    expect(Favicon::tags('image/jpeg', '/uploads/a&b".jpg', static fn (int $size): ?string => null))->toBe(implode("\n", [
        '<link rel="icon" type="image/jpeg" sizes="32x32" href="/uploads/a&amp;b&quot;.jpg">',
        '<link rel="apple-touch-icon" sizes="180x180" href="/uploads/a&amp;b&quot;.jpg">',
    ]));
});

it('prints an ICO favicon as the tab icon alone: it holds its own sizes and is no home-screen icon', function () {
    expect(Favicon::tags('image/x-icon', '/uploads/favicon.ico', static fn (int $size): string => '/x.png'))
        ->toBe('<link rel="icon" type="image/x-icon" href="/uploads/favicon.ico">');
});

it('prints nothing without a favicon', function () {
    expect(Favicon::tags('image/png', '', static fn (int $size): string => '/x.png'))->toBe('');
});
