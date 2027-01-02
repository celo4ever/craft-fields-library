<?php

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\interpret\Interpreter;
use celo4ever\fieldslibrary\figma\interpret\Normalize;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\translate\Keyboard;
use celo4ever\fieldslibrary\figma\translate\Responsive;
use celo4ever\fieldslibrary\figma\translate\Translator;
use celo4ever\fieldslibrary\figma\translate\Vocabulary;

require_once __DIR__ . '/support.php';

function fl_pr4_registry(): Registry
{
    static $registry = null;

    return $registry ??= Registry::fromArray(json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/schemas/controls.json'), true, 512, JSON_THROW_ON_ERROR));
}

function fl_pr4_translator(): Translator
{
    $foundations = fl_fg_foundations();
    $foundations['spacing'][] = ['id' => 'v:space-20', 'name' => 'space-20', 'slug' => 'space-20', 'px' => 20.0];

    return new Translator(fl_fg_figma_vocabulary(), $foundations);
}

describe('alignSelf reset, internal sticky, hidden sizing, and wrapped C6 odd-full lists', function () {
    it('resets alignSelf to auto when a wider breakpoint drops it', function () {
        $responsive = new Responsive(fl_pr4_registry());
        $issues = new Issues();
        $style = $responsive->merge([
            'base' => ['alignSelf' => 'center'],
            'lg' => [],
        ], ['base', 'lg'], 'box', $issues);

        expect($style['alignSelf'] ?? null)->toBe(['base' => 'center', 'lg' => 'auto'])
            ->and($issues->all())->toBe([]);
    });

    it('translates STICKY_SCROLLS on non-root nodes to position sticky, top header, and alignSelf left', function () {
        $structure = [
            'schema' => 'figma-structure@1',
            'handle' => 'sticky-test',
            'name' => 'Sticky',
            'source' => ['fileKey' => 'f', 'fileName' => 'F', 'nodeId' => '1:1', 'rootName' => 'Sticky', 'variant' => 'Default', 'image' => ''],
            'versions' => ['lg' => '1:1'],
            'root' => 'section',
            'nodes' => [
                [
                    'id' => 'section',
                    'label' => 'Root',
                    'role' => 'container',
                    'tag' => 'div',
                    'parent' => null,
                    'children' => ['aside'],
                    'figmaId' => ['lg' => '1:1'],
                    'layout' => ['lg' => ['mode' => 'flex', 'direction' => 'row', 'gap' => 0.0, 'crossGap' => null, 'wrap' => false, 'padding' => [0.0, 0.0, 0.0, 0.0], 'justify' => 'start', 'align' => 'start', 'clips' => false]],
                    'size' => ['lg' => ['h' => ['sizing' => 'fixed', 'px' => 1200.0], 'v' => ['sizing' => 'hug', 'px' => 600.0], 'grow' => false, 'alignSelf' => 'auto', 'absolute' => false, 'box' => ['x' => 0.0, 'y' => 0.0, 'w' => 1200.0, 'h' => 600.0]]],
                    'paint' => ['lg' => ['fills' => [], 'strokes' => [], 'strokeWidths' => [0, 0, 0, 0], 'radius' => [0, 0, 0, 0], 'effects' => [], 'opacity' => 1.0]],
                ],
                [
                    'id' => 'aside',
                    'label' => 'Aside',
                    'role' => 'container',
                    'tag' => 'div',
                    'parent' => 'section',
                    'children' => [],
                    'figmaId' => ['lg' => '1:2'],
                    'layout' => ['lg' => ['mode' => 'flex', 'direction' => 'column', 'gap' => 0.0, 'crossGap' => null, 'wrap' => false, 'padding' => [0.0, 0.0, 0.0, 0.0], 'justify' => 'start', 'align' => 'start', 'clips' => false, 'sticky' => true]],
                    'size' => ['lg' => ['h' => ['sizing' => 'fixed', 'px' => 300.0], 'v' => ['sizing' => 'hug', 'px' => 200.0], 'grow' => false, 'alignSelf' => 'auto', 'absolute' => false, 'box' => ['x' => 0.0, 'y' => 0.0, 'w' => 300.0, 'h' => 200.0]]],
                    'paint' => ['lg' => ['fills' => [], 'strokes' => [], 'strokeWidths' => [0, 0, 0, 0], 'radius' => [0, 0, 0, 0], 'effects' => [], 'opacity' => 1.0]],
                ],
            ],
            'issues' => [],
        ];

        $translated = fl_pr4_translator()->translate($structure);

        expect($translated['nodes']['aside']['style'])->toMatchArray([
            'position' => ['lg' => 'sticky'],
            'top' => ['lg' => 'header'],
            'alignSelf' => ['lg' => 'left'],
        ]);
    });

    it('recovers hug/fill sizing for hidden auto-layout children coerced to FIXED by Figma', function () {
        $hiddenText = [
            'type' => 'TEXT',
            'visible' => false,
            'layoutSizingHorizontal' => 'FIXED',
            'layoutSizingVertical' => 'FIXED',
            'layoutAlign' => 'INHERIT',
            'style' => ['textAutoResize' => 'HEIGHT'],
            'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 200, 'height' => 40],
        ];
        $hiddenFrame = [
            'type' => 'FRAME',
            'visible' => false,
            'layoutMode' => 'HORIZONTAL',
            'primaryAxisSizingMode' => 'AUTO',
            'counterAxisSizingMode' => 'AUTO',
            'layoutSizingHorizontal' => 'FIXED',
            'layoutSizingVertical' => 'FIXED',
            'layoutGrow' => 1,
            'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 100, 'height' => 40],
        ];

        $textSize = Normalize::size($hiddenText, ['x' => 0, 'y' => 0], 'VERTICAL');
        $frameSize = Normalize::size($hiddenFrame, ['x' => 0, 'y' => 0], 'HORIZONTAL');

        expect($textSize['h']['sizing'])->toBe('fill')
            ->and($textSize['v']['sizing'])->toBe('hug')
            ->and($frameSize['h']['sizing'])->toBe('hug')
            ->and($frameSize['v']['sizing'])->toBe('hug');
    });

    it('translates a wrapping flex row with a 2+1 odd full-width C6 list to grid-cols-2 + odd:last:col-span-full', function () {
        $structure = [
            'schema' => 'figma-structure@1',
            'handle' => 'for-who',
            'name' => 'For who',
            'source' => ['fileKey' => 'f', 'fileName' => 'F', 'nodeId' => '1:1', 'rootName' => 'For who', 'variant' => 'Default', 'image' => ''],
            'versions' => ['lg' => '1:1'],
            'root' => 'section',
            'nodes' => [
                [
                    'id' => 'section',
                    'label' => 'Cards',
                    'role' => 'container',
                    'tag' => 'div',
                    'parent' => null,
                    'children' => ['card'],
                    'figmaId' => ['lg' => '1:1'],
                    'layout' => [
                        'lg' => [
                            'mode' => 'flex',
                            'direction' => 'row',
                            'gap' => 20.0,
                            'crossGap' => 20.0,
                            'wrap' => true,
                            'padding' => [0.0, 0.0, 0.0, 0.0],
                            'justify' => 'start',
                            'align' => 'start',
                            'clips' => false,
                            'variables' => ['gap' => 'v:space-20', 'crossGap' => 'v:space-20'],
                        ],
                    ],
                    'size' => [
                        'lg' => ['h' => ['sizing' => 'fixed', 'px' => 1000.0], 'v' => ['sizing' => 'hug', 'px' => 400.0], 'grow' => false, 'alignSelf' => 'auto', 'absolute' => false, 'box' => ['x' => 0.0, 'y' => 0.0, 'w' => 1000.0, 'h' => 400.0]],
                    ],
                    'paint' => ['lg' => ['fills' => [], 'strokes' => [], 'strokeWidths' => [0, 0, 0, 0], 'radius' => [0, 0, 0, 0], 'effects' => [], 'opacity' => 1.0]],
                ],
                [
                    'id' => 'card',
                    'label' => 'Card',
                    'role' => 'container',
                    'tag' => 'div',
                    'parent' => 'section',
                    'children' => [],
                    'figmaId' => ['lg' => '1:2'],
                    'size' => [
                        'lg' => ['h' => ['sizing' => 'fixed', 'px' => 490.0], 'v' => ['sizing' => 'hug', 'px' => 180.0], 'grow' => false, 'alignSelf' => 'auto', 'absolute' => false, 'box' => ['x' => 0.0, 'y' => 0.0, 'w' => 490.0, 'h' => 180.0]],
                    ],
                    'paint' => ['lg' => ['fills' => [], 'strokes' => [], 'strokeWidths' => [0, 0, 0, 0], 'radius' => [0, 0, 0, 0], 'effects' => [], 'opacity' => 1.0]],
                    'list' => [
                        'id' => 'cards',
                        'label' => 'Cards',
                        'items' => [
                            ['figmaId' => '1:2', 'content' => [], 'boxes' => ['card' => ['lg' => ['x' => 0.0, 'y' => 0.0, 'w' => 490.0, 'h' => 180.0]]]],
                            ['figmaId' => '1:3', 'content' => [], 'boxes' => ['card' => ['lg' => ['x' => 510.0, 'y' => 0.0, 'w' => 490.0, 'h' => 180.0]]]],
                            ['figmaId' => '1:4', 'content' => [], 'boxes' => ['card' => ['lg' => ['x' => 0.0, 'y' => 200.0, 'w' => 1000.0, 'h' => 180.0]]]],
                        ],
                    ],
                ],
            ],
            'issues' => [],
        ];

        $translated = fl_pr4_translator()->translate($structure);
        expect($translated['nodes']['section']['style'])->toMatchArray([
            'containerDisplay' => ['lg' => 'grid'],
            'gridCols' => ['lg' => '2'],
        ])
            ->and($translated['nodes']['card']['style'])->not->toHaveKey('imageWidth')
            ->and($translated['nodes']['card']['style']['colSpan'] ?? null)->toBe(['lg:oddLast' => 'full']);
    });

    it('gives tab triggers and -px overlapping siblings focus-visible z-10', function () {
        $byId = [
            'list' => ['id' => 'list', 'parent' => null, 'role' => 'container', 'tag' => 'div', 'children' => ['tab1']],
            'tab1' => ['id' => 'tab1', 'parent' => 'list', 'role' => 'container', 'tag' => 'div', 'tab' => ['trigger' => 1], 'children' => []],
        ];
        $nodes = [
            'list' => ['profile' => 'tag:div', 'style' => ['spaceX' => '-px'], 'ref' => null, 'controls' => [], 'decisions' => []],
            'tab1' => ['profile' => 'tag:div', 'style' => [], 'ref' => null, 'controls' => [], 'decisions' => []],
        ];

        $out = Keyboard::apply(fl_pr4_registry(), $nodes, $byId);
        expect($out['tab1']['style']['zIndex'] ?? null)->toBe(['focus' => '10']);
    });
});
