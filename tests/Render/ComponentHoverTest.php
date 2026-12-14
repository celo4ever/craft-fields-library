<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\css\CssVerifier;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

// The component hover (docs/specs/P9-COMPONENT-HOVER.md): a node's groupHover value applies while the pointer is
// on its component, whose root takes the named group group/fl; modules and globals only.

// Pre:  $style is the CTA title's style
// Post: returns the NodeClasses of CTA text-center in preview with that title style
function fl_ch_cta(array $style): \celo4ever\fieldslibrary\render\NodeClasses
{
    $h = RenderHarness::make();
    $preset = $h->presets->byHandle('cta', 'text-center');
    $settings = $preset->settings;
    $settings['nodes']['heading.title']['style'] = $style + $settings['nodes']['heading.title']['style'];

    return $h->engine->context('cta', null, ['mode' => 'preview', 'variant' => $preset->variant, 'settings' => $settings])['vars']['c'];
}

describe('component hover (P9)', function () {
    it('gives the variant root the component group when a node uses the component hover, and only then', function () {
        $c = fl_ch_cta(['textColor' => ['base' => 'neutral-800', 'groupHover' => 'white']]);
        $plain = fl_ch_cta([]);
        $root = $c->ids()[0];

        expect(Compiler::splitTokens($c->get($root)))->toContain('group/fl')
            ->and(Compiler::splitTokens($c->get('heading.title')))->toContain('group-hover/fl:text-white')
            ->and(Compiler::splitTokens($plain->get($root)))->not->toContain('group/fl');
    });

    it('gives the root the group for a component hover set as an Advanced class too, and reads variants past brackets', function () {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('cta', 'text-center');
        $settings = $preset->settings;
        $settings['nodes']['heading.title']['extra'] = 'md:group-hover/fl:text-white';
        $c = $h->engine->context('cta', null, ['mode' => 'preview', 'variant' => $preset->variant, 'settings' => $settings])['vars']['c'];

        expect(Compiler::splitTokens($c->get($c->ids()[0])))->toContain('group/fl')
            ->and(\celo4ever\fieldslibrary\controls\Registry::variants('md:group-hover/fl:[font-size:var(--x)]'))->toBe(['md', 'group-hover/fl'])
            ->and(\celo4ever\fieldslibrary\controls\Registry::variants('[font-size:21px]'))->toBe([])
            ->and(\celo4ever\fieldslibrary\controls\Registry::variants('group-hover:opacity-60'))->toBe(['group-hover']);
    });

    it('gives the root the group when its only component hover is a styled node\'s stateRefs preset', function () {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('cta', 'text-center');
        $context = static function (array $button) use ($h, $preset): \celo4ever\fieldslibrary\render\NodeClasses {
            $settings = $preset->settings;
            $settings['nodes']['button'] = $button + $settings['nodes']['button'];

            return $h->engine->context('cta', null, ['mode' => 'preview', 'variant' => $preset->variant, 'settings' => $settings])['vars']['c'];
        };
        $c = $context(['ref' => '427378fc-e682-4fdc-9d80-7f551f488c8e', 'stateRefs' => ['groupHover' => '37497ec2-6f0e-43d0-b78e-70eadd088944']]);
        $plain = $context(['ref' => '427378fc-e682-4fdc-9d80-7f551f488c8e']);
        $root = $c->ids()[0];

        expect(Compiler::splitTokens($c->get($root)))->toContain('group/fl')
            ->and(Compiler::splitTokens($c->get('button')))->toContain('group-hover/fl:text-[var(--fl-ink-accent)]')
            ->and(Compiler::splitTokens($plain->get($root)))->not->toContain('group/fl');
    });

    it('compiles the component hover after the element hover, in canonical key order', function () {
        $c = fl_ch_cta(['textColor' => ['groupHover' => 'white', 'base' => 'neutral-800', 'hover' => 'black']]);

        expect(array_values(array_filter(Compiler::splitTokens($c->get('heading.title')), static fn (string $t): bool => str_contains($t, 'text-') && !str_contains($t, 'font-size') && !str_contains($t, 'fl-text-'))))
            // The CTA's title balances its lines, as every shipped heading does.
            ->toBe(['text-[var(--fl-neutral-800)]', 'hover:text-black', 'group-hover/fl:text-white', 'text-balance']);
    });

    it('refuses the component hover in a section and a style preset, and accepts it in a module', function () {
        $library = RenderHarness::library();
        $registry = RenderHarness::registry();
        $codes = static fn (string $component, string $node): array => array_column(SettingsValidator::validate($library->get($component), 'default', ['nodes' => [$node => ['style' => ['textColor' => ['groupHover' => 'white']]]]], $registry)->errors(), 'code');

        expect($codes('section', 'heading.title'))->toBe(['state_not_allowed'])
            ->and($codes('button-style', 'button'))->toBe(['state_not_allowed'])
            ->and($codes('cta', 'heading.title'))->toBe([]);
    });

    it('writes the component hover under group-hover/fl:, after the element hover', function () {
        $classes = (new Compiler(RenderHarness::registry()))->compileNode(['style' => ['textColor' => ['groupHover' => 'white', 'base' => 'black', 'md:groupHover' => 'neutral-50', 'hover' => 'neutral-800']]]);

        expect($classes)->toBe('text-black hover:text-[var(--fl-neutral-800)] group-hover/fl:text-white md:group-hover/fl:text-[var(--fl-neutral-50)]');
    });

    it('takes the component group for a marker, with no CSS rule of its own', function () {
        expect(CssVerifier::isMarker('group/fl'))->toBeTrue()
            ->and(CssVerifier::isMarker('group'))->toBeTrue()
            ->and(CssVerifier::isMarker('group-hover/fl:text-white'))->toBeFalse();
    });
});
