<?php

use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

describe('site render data attributes', function () {
    it('stamps data-section and data-variant on renderBlock() root element in site mode', function () {
        $h = RenderHarness::make();
        $html = (string) $h->engine->renderBlock(fl_rd_hero_block());
        $root = fl_rd_dom($html)->query('//*[@data-section]')->item(0);

        expect($root?->getAttribute('data-section'))->toBe('hero')
            ->and($root?->getAttribute('data-variant'))->toBe('split');
    });

    it('stamps data-global and data-variant on renderGlobal() root element including preset override', function () {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('footer', 'minimal');
        $html = (string) $h->engine->renderGlobal('footer', ['preset' => $preset]);
        $root = fl_rd_dom($html)->query('//footer')->item(0);

        expect($root?->getAttribute('data-global'))->toBe('footer')
            ->and($root?->getAttribute('data-variant'))->toBe('minimal');
    });

    it('does not stamp data-section or data-global in preview mode', function () {
        $h = RenderHarness::make();
        $html = (string) $h->engine->renderPreset('hero', $h->presets->byHandle('hero', 'split'), ['mode' => 'preview']);
        $x = fl_rd_dom($html);

        expect($x->query('//*[@data-section]')->length)->toBe(0)
            ->and($x->query('//*[@data-global]')->length)->toBe(0);
    });
});
