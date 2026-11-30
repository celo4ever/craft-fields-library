<?php

use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/support.php';

// The link-style template (src/components/link-style/templates/default.twig): the CP preview of a style
// preset, its single node as a link with the preview label.

describe('link-style · default in preview mode', function () {
    it('renders the link node with its compiled classes and the label', function (string $handle) {
        $h = RenderHarness::make();
        $preset = $h->presets->byHandle('link-style', $handle);
        $context = $h->engine->context('link-style', $preset, ['mode' => 'preview']);
        $html = (string) $h->engine->renderPreset('link-style', $preset, ['mode' => 'preview']);
        $x = fl_rd_dom($html);
        $a = $x->query('/html/body/div[@id="r"]/a')->item(0);

        expect($context['template'])->toBe('_fl/link-style/templates/default.twig')
            ->and($x->query('/html/body/div[@id="r"]/*')->length)->toBe(1)
            ->and($a->getAttribute('data-fl-node'))->toBe('link')
            ->and($a->getAttribute('href'))->toBe('#')
            ->and($a->textContent)->toBe('Learn more')
            ->and($a->getAttribute('class'))->toBe($context['vars']['c']->get('link'))
            ->and(explode(' ', $a->getAttribute('class')))->toContain('underline-offset-4')
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
    })->with(['primary', 'secondary', 'bold']);
});
