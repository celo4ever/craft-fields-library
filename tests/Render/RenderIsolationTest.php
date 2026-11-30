<?php

use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

// One author's file never takes the site down (SECURITY-REVIEW-2026-11.md F1): a component whose render throws, as
// Craft's SVG sanitizer does on a large file, renders nothing in its place on the site, and the rest of the page
// renders; devMode keeps the exception, so a developer sees it.

// Pre:  $html is rendered markup
// Post: returns the src of every <img> in it, in order
function fl_ri_srcs(string $html): array
{
    preg_match_all('/<img\b[^>]*\ssrc="([^"]*)"/', $html, $m);

    return $m[1];
}

// Pre:  $svg is the inline SVG loader the harness uses; $devMode as the engine's
// Post: returns the engine of a site whose company logo is an SVG asset and whose nav and footer are the defaults
function fl_ri_engine(Closure $svg, bool $devMode = false, ?array &$failures = null): celo4ever\fieldslibrary\render\RenderEngine
{
    $globals = [
        'fl_company' => new FakeElement(1, null, ['name' => 'Estudio Vela', 'fl_logo' => new FakeQuery([new FakeAsset('/uploads/logo.svg', 'Logo', null, 120, 40, 'image', 'image/svg+xml')])]),
        'fl_global_nav' => new FakeElement(865, null, []),
        'fl_footer' => new FakeElement(866, null, []),
    ];

    return RenderHarness::make([
        'globals' => $globals,
        'svg' => $svg,
        'devMode' => $devMode,
        'onFailure' => static function (Throwable $e, string $component) use (&$failures): void {
            $failures[] = [$component, $e->getMessage()];
        },
    ])->engine;
}

describe('render isolation', function () {
    it('renders nothing in place of a global whose render throws, and the rest of the page still renders', function () {
        $failures = [];
        $engine = fl_ri_engine(static fn (object $asset): string => throw new TypeError('sanitizeSvg(): Return value must be of type string, null returned'), false, $failures);

        $nav = (string) $engine->renderGlobal('nav');
        $page = (string) $engine->renderBlocks(new FakeQuery([fl_rd_hero_block(background: ['fl_light_switch' => false], fields: ['fl_hero_dropdown' => 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7', 'fl_image_video' => new FakeQuery([new FakeAsset('/uploads/hero.jpg', 'Hero', null, 1300, 800)])])]));

        expect($nav)->toBe('')
            ->and($page)->toContain('/uploads/hero.jpg')
            ->and($failures[0][0])->toBe('nav')
            ->and($failures[0][1])->toContain('null returned');
    });

    it('keeps the exception in devMode', function () {
        $engine = fl_ri_engine(static fn (object $asset): string => throw new TypeError('null returned'), true);

        expect(fn () => (string) $engine->renderGlobal('nav'))->toThrow(Twig\Error\RuntimeError::class);
    });

    it('draws an SVG asset as an <img> of its file when it yields no inline markup', function () {
        $engine = fl_ri_engine(static fn (object $asset): string => '');

        expect(fl_ri_srcs((string) $engine->renderGlobal('nav')))->toContain('/uploads/logo.svg');
    });

    it('still inlines an SVG asset that yields markup', function () {
        $engine = fl_ri_engine(static fn (object $asset): string => '<svg viewBox="0 0 1 1"><path d="M0 0h1v1z"/></svg>');

        $nav = (string) $engine->renderGlobal('nav');

        expect($nav)->toContain('<path d="M0 0h1v1z"/>')
            ->and(fl_ri_srcs($nav))->not->toContain('/uploads/logo.svg');
    });
});
