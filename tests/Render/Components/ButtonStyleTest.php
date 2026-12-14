<?php

use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

require_once dirname(__DIR__) . '/support.php';

// The button-style template (src/components/button-style/templates/default.twig): the CP preview of a
// style preset, its single node drawn by the button fragment as on the site, with only its compiled classes (P15: the
// inline flex row a button draws is the node's that references the style, and the preview frame lays the specimen
// out as one), with the preview label and the icon of its options (P7).

describe('button-style · default in preview mode', function () {
    it('renders the button node with its compiled classes and the label', function (string $handle) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('button-style', $handle);
        $context = $h->engine->context('button-style', $preset, ['mode' => 'preview']);
        $html = (string) $h->engine->renderPreset('button-style', $preset, ['mode' => 'preview']);
        $x = fl_rd_dom($html);
        $a = $x->query('/html/body/div[@id="r"]/a')->item(0);

        expect($context['template'])->toBe('_fl/button-style/templates/default.twig')
            ->and($x->query('/html/body/div[@id="r"]/*')->length)->toBe(1)
            ->and($a->getAttribute('data-fl-node'))->toBe('button')
            ->and($a->getAttribute('href'))->toBe('#')
            ->and($a->textContent)->toBe('Get started')
            ->and($a->getAttribute('class'))->toBe($context['vars']['c']->get('button'))
            ->and($a->getAttribute('class'))->not->toBe('')
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
    })->with(['primary', 'secondary', 'ghost', 'solid', 'solid-dark', 'outline', 'outline-dark']);
});

describe('style icons (P13)', function () {
    // Pre:  $options are button-style options; $icon the «Icon» node's settings, or null for the shipped (hidden) one
    // Post: returns the primary button style with $options and that icon: the shipped icon's values (a flex item that
    //       keeps its size) shown, $icon's over them
    function fl_bs_primary(array $options, ?array $icon = null, array $button = []): \celo4ever\fieldslibrary\presets\Preset
    {
        $primary = ShippedPresetSource::shipped()->byHandle('button-style', 'primary');
        $nodes = $primary->settings['nodes'];
        if ($icon !== null) {
            $nodes['icon'] = ['style' => ($icon['style'] ?? []) + array_diff_key($nodes['icon']['style'] ?? [], ['visibility' => true])] + $icon;
        }
        $nodes['button']['style'] = $button + $nodes['button']['style'];

        return $primary->with(['settings' => ['options' => $options, 'nodes' => $nodes] + $primary->settings]);
    }

    it('draws the «Icon» element after the label, as the svg of its drawing with its classes and the editor\'s hook, first in the row by its order, and nothing while hidden', function () {
        // One harness per render: the engine memoizes a preset's settings by uid for the request.
        $render = static fn (\celo4ever\fieldslibrary\presets\Preset $preset): string => (string) RenderHarness::make()->engine->renderPreset('button-style', $preset, ['mode' => 'preview']);
        $shown = fl_rd_dom($render(fl_bs_primary(['icon' => 'arrow-right'], [], ['gap' => '2'])));
        $first = fl_rd_dom($render(fl_bs_primary(['icon' => 'chevron-right'], ['style' => ['order' => 'first']])));
        $hidden = $render(fl_bs_primary(['icon' => 'arrow-right']));
        $a = $shown->query('//a[@data-fl-node="button"]')->item(0);
        $svg = $a->lastChild;

        expect($a->textContent)->toBe('Get started')
            ->and($a->getAttribute('class'))->toContain('gap-2')
            ->and($svg->nodeName)->toBe('svg')
            ->and($svg->getAttribute('data-fl-node'))->toBe('icon')
            ->and($svg->getAttribute('class'))->toBe('shrink-0')
            ->and($svg->getAttribute('width'))->toBe('1em')
            ->and($first->query('//a[@data-fl-node="button"]/svg')->item(0)->getAttribute('class'))->toBe('order-first shrink-0')
            ->and($hidden)->not->toContain('<svg');
    });

    it('gives every button that takes the style its icon on the site, with the icon\'s classes and no hook, and the button the style group while the icon moves on the button\'s hover', function () {
        $moving = ['style' => ['translateX' => ['styleHover' => 'px'], 'translateY' => ['styleHover' => '-7px'], 'transition' => 'transform']];
        $presets = array_map(static fn ($p) => $p->component === 'button-style' && $p->handle === 'primary' ? fl_bs_primary(['icon' => 'arrow-up-right'], $moving) : $p, ShippedPresetSource::shipped()->all());
        $h = RenderHarness::make(['presets' => new ShippedPresetSource($presets)]);
        $cta = fl_rd_dom((string) $h->engine->renderPreset('cta', $h->presets->byHandle('cta', 'text-left'), ['mode' => 'preview']));
        $buttons = $cta->query('//a[@data-fl-node="button"]');

        expect($buttons->length)->toBeGreaterThan(0);
        foreach ($buttons as $button) {
            $svg = $cta->query('svg', $button)->item(0);
            expect(explode(' ', $button->getAttribute('class')))->toContain('group/style')
                ->and($svg->getAttribute('class'))->toBe('shrink-0 motion-safe:transition-transform group-hover/style:translate-x-px group-hover/style:translate-y-[-7px]')
                ->and($svg->hasAttribute('data-fl-node'))->toBeFalse();
        }
    });

    it('ships the drawings the option offers, each drawing with currentColor at 1em', function () {
        foreach (\celo4ever\fieldslibrary\render\StyleIcons::NAMES as $name) {
            $svg = \celo4ever\fieldslibrary\render\StyleIcons::markup($name);
            expect($svg)->toStartWith('<svg')
                ->and($svg)->toContain('currentColor')
                ->and($svg)->toContain('width="1em"');
        }
        $offered = array_column(\celo4ever\fieldslibrary\tests\Render\Support\RenderHarness::library()->get('button-style')->options()['icon']['values'], 'value');
        expect($offered)->toBe(\celo4ever\fieldslibrary\render\StyleIcons::NAMES)
            ->and(\celo4ever\fieldslibrary\render\StyleIcons::markup('none'))->toBe('')
            ->and(\celo4ever\fieldslibrary\render\StyleIcons::markup('../x'))->toBe('');
    });

    it('draws a drawing of its own, kept in the preset and sanitized, at its size (Figma, C15)', function () {
        // Area's «Button linkout»: a 7 × 20 arrow, 2 px from its label.
        $arrow = '<svg width="7" height="20" viewBox="0 0 7 20" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M1 13L6 8M1.5 8H6V12.5" stroke="currentColor" stroke-width="0.62"/></svg>';
        $primary = ShippedPresetSource::shipped()->byHandle('button-style', 'primary');
        $settings = ['options' => ['icon' => $arrow], 'nodes' => ['button' => ['style' => ['gap' => '2px']], 'icon' => ['style' => ['imageWidth' => '7px', 'flexShrink' => 'shrink-0']]]] + $primary->settings;
        $library = RenderHarness::library();
        $valid = $library->validate('button-style', 'default', $settings);
        $dom = fl_rd_dom((string) RenderHarness::make()->engine->renderPreset('button-style', $primary->with(['settings' => $valid->normalized()]), ['mode' => 'preview']));
        $a = $dom->query('//a[@data-fl-node="button"]')->item(0);
        $svg = $dom->query('//a[@data-fl-node="button"]/svg')->item(0);

        expect($valid->errors())->toBe([])
            ->and($valid->normalized()['options']['icon'])->toBe(\celo4ever\fieldslibrary\render\StyleIcons::custom($arrow))
            ->and([$svg->getAttribute('width'), $svg->getAttribute('height'), $svg->getAttribute('aria-hidden'), $svg->getAttribute('class')])->toBe(['7', '20', 'true', 'w-[7px] shrink-0'])
            ->and($a->getAttribute('class'))->toContain('gap-[2px]')
            // What runs, links or loads is no icon: the preset does not validate.
            ->and(array_column($library->validate('button-style', 'default', ['options' => ['icon' => '<svg viewBox="0 0 7 20"><script>alert(1)</script></svg>']] + $primary->settings)->errors(), 'path'))->toBe(['options.icon'])
            ->and(array_column($library->validate('button-style', 'default', ['options' => ['icon' => '<svg viewBox="0 0 7 20"><path d="M0 0" onload="x()"/></svg>']] + $primary->settings)->errors(), 'path'))->toBe(['options.icon'])
            ->and(\celo4ever\fieldslibrary\render\StyleIcons::custom('<svg viewBox="0 0 7 20"><image href="https://x.test/a.png"/></svg>'))->toBeNull();
    });

    it('takes the style hover only in a button or link style, and puts the style group on the style\'s own button', function () {
        $library = RenderHarness::library();
        $primary = ShippedPresetSource::shipped()->byHandle('button-style', 'primary');
        $moving = fl_bs_primary(['icon' => 'arrow-right'], ['style' => ['translateX' => ['styleHover' => '1']]]);
        $dom = fl_rd_dom((string) RenderHarness::make()->engine->renderPreset('button-style', $moving, ['mode' => 'preview']));
        $cta = ShippedPresetSource::shipped()->byHandle('cta', 'text-left');
        $title = array_key_first($cta->settings['nodes']);
        $invalid = $cta->settings;
        $invalid['nodes'][$title]['style']['textColor'] = ['styleHover' => 'white'];

        expect(explode(' ', $dom->query('//a[@data-fl-node="button"]')->item(0)->getAttribute('class')))->toContain('group/style')
            ->and($library->validate('button-style', 'default', $moving->settings)->errors())->toBe([])
            ->and(array_column($library->validate('cta', $cta->variant, $invalid)->errors(), 'code'))->toContain('state_not_allowed')
            ->and($primary->settings['nodes']['icon']['style']['visibility'])->toBe('hidden');
    });

    it('moves the icon on the button\'s keyboard focus as on its hover, with the style group on the button (style focus)', function () {
        $library = RenderHarness::library();
        $moving = fl_bs_primary(['icon' => 'arrow-right'], ['style' => ['translateX' => ['styleFocus' => '1']]]);
        $dom = fl_rd_dom((string) RenderHarness::make()->engine->renderPreset('button-style', $moving, ['mode' => 'preview']));
        $cta = ShippedPresetSource::shipped()->byHandle('cta', 'text-left');
        $title = array_key_first($cta->settings['nodes']);
        $invalid = $cta->settings;
        $invalid['nodes'][$title]['style']['textColor'] = ['styleFocus' => 'white'];

        expect(explode(' ', $dom->query('//a[@data-fl-node="button"]')->item(0)->getAttribute('class')))->toContain('group/style')
            ->and(explode(' ', $dom->query('//*[@data-fl-node="icon"]')->item(0)->getAttribute('class')))->toContain('group-focus-visible/style:translate-x-1')
            ->and($library->validate('button-style', 'default', $moving->settings)->errors())->toBe([])
            ->and(array_column($library->validate('cta', $cta->variant, $invalid)->errors(), 'code'))->toContain('state_not_allowed');
    });
});
