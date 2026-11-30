<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\css\CssVerifier;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

// The size container (docs/figma/J4B-LAYOUT.md §6): a node that sizes by the component's width (a cqw value)
// makes the variant root the size container, @container, after the component group; only then.

// Pre:  $title is the CTA title's style and extra
// Post: returns the NodeClasses of CTA text-center in preview with that title
function fl_cs_cta(array $title): \celo4ever\fieldslibrary\render\NodeClasses
{
    $h = RenderHarness::make();
    $preset = $h->presets->byHandle('cta', 'text-center');
    $settings = $preset->settings;
    $settings['nodes']['heading.title'] = $title + $settings['nodes']['heading.title'];

    return $h->engine->context('cta', null, ['mode' => 'preview', 'variant' => $preset->variant, 'settings' => $settings])['vars']['c'];
}

describe('size container (J4b)', function () {
    it('makes the variant root the size container when a node has a fluid size, and only then', function () {
        $fluid = fl_cs_cta(['style' => ['textScale' => ['base' => '22.08cqw', 'lg' => '20cqw']]]);
        $plain = fl_cs_cta([]);
        $root = $fluid->ids()[0];

        expect(Compiler::splitTokens($fluid->get($root)))->toContain('@container')
            ->and(Compiler::splitTokens($fluid->get('heading.title')))->toContain('[font-size:22.08cqw]')->toContain('lg:[font-size:20cqw]')->not->toContain('@container')
            ->and(Compiler::splitTokens($plain->get($root)))->not->toContain('@container');
    });

    it('does so for a container unit in an Advanced class, after the component group', function () {
        $c = fl_cs_cta(['style' => ['textColor' => ['groupHover' => 'white']], 'extra' => 'md:[font-size:12cqw]']);
        $tokens = Compiler::splitTokens($c->get($c->ids()[0]));

        expect(array_slice($tokens, -2))->toBe(['group/fl', '@container'])
            ->and(Compiler::splitTokens(fl_cs_cta(['extra' => '[font-size:21px]'])->get($c->ids()[0])))->not->toContain('@container');
    });

    it('takes the size container for a rule of its own, not a marker', function () {
        expect(CssVerifier::isMarker('@container'))->toBeFalse()
            ->and(RenderHarness::registry()->system()['sizeContainer'])->toBe('@container');
    });
});
