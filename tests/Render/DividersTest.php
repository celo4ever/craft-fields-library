<?php

use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

// A Section's shape dividers (docs/specs/DIVIDERS.md): two elements at its edges, hidden in a preset until an editor shows
// them, each a decorative layer whose shape, colour, height, flip and layer are its values.

it('offers a divider its shape, colour, height, flip and opacity, and the universal place, layer and visibility', function () {
    $node = RenderHarness::library()->get('section')?->node('default', 'dividerBottom');

    expect($node['profile'])->toBe('section:divider')
        ->and($node['allowedGroups'])->toContain('shape', 'shapeRepeat', 'bgColor', 'opacity', 'imageHeight', 'scaleX', 'scaleY', 'position', 'insetX', 'bottom', 'zIndex', 'pointerEvents', 'visibility')
        ->and($node['allowedGroups'])->not->toContain('textColor', 'paddingTop');
});

it('renders no divider where the preset hides them, on the site and in the preview', function () {
    $h = RenderHarness::make();
    foreach (['vertical-default', 'sticky-bar'] as $handle) {
        foreach (['site', 'preview'] as $mode) {
            $html = (string) $h->engine->renderPreset('section', $h->presets->byHandle('section', $handle), ['mode' => $mode]);

            expect($html)->not->toContain('fl-shape-', "{$handle} {$mode}")
                ->and($html)->not->toContain('data-fl-node="divider', "{$handle} {$mode}");
        }
    }
});

it('draws a shown divider as a decorative layer at its edge, the top one before the content and the bottom one after it', function () {
    $h = RenderHarness::make();
    $wave = $h->presets->byHandle('section', 'band-dark-wave');
    $settings = $wave->settings;
    unset($settings['nodes']['dividerTop']['style']['visibility']);
    $dom = fl_rd_dom((string) $h->engine->renderPreset('section', null, ['mode' => 'site', 'settings' => $settings]));
    $children = [];
    foreach ($dom->query('/descendant::section[1]/*') as $child) {
        $children[] = $child;
    }
    $classes = static fn (DOMElement $el): array => preg_split('/\s+/', trim($el->getAttribute('class'))) ?: [];

    expect(count($children))->toBe(3);
    [$top, $content, $bottom] = $children;
    expect($top->getAttribute('aria-hidden'))->toBe('true')
        ->and($top->textContent)->toBe('')
        ->and($classes($top))->toContain('fl-shape-wave', 'absolute', 'top-0', '-scale-y-100', 'pointer-events-none', '-z-10', 'bg-white')
        ->and($classes($content))->not->toContain('fl-shape-wave')
        ->and($bottom->getAttribute('aria-hidden'))->toBe('true')
        ->and($classes($bottom))->toContain('fl-shape-wave', 'absolute', 'bottom-0', 'pointer-events-none', '-z-10', 'bg-white')
        ->and($classes($bottom))->not->toContain('-scale-y-100');
});
