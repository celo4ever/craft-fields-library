<?php

namespace celo4ever\fieldslibrary\manifest\fragments;

use celo4ever\fieldslibrary\manifest\Fragment;
use celo4ever\fieldslibrary\manifest\InvalidParamException;

// A carousel's controls (docs/specs/CAROUSEL.md, resources/runtime/HOOKS.md §3), the elements a preset styles: the
// rotation control ('$id.rotation', its pause and play icons), the previous and next arrows ('$id.prev' and '$id.next',
// each with its icon), the row of dots ('$id.dots'), each dot's 24 px target ('$id.dotButton', WCAG 2.5.8, which also
// draws its focus ring, since a preset may fade the dot) and the dot ('$id.dot', the mark inside it). They start as the
// carousels always looked: white round arrows of 44 px over the picture, laid at its sides, the rotation control at its
// bottom left corner, dots of 10 px under it, a quarter of their colour but the current slide's; or, for a carousel
// that fills its parent ('fill'), the dots and the rotation control inside it, above its bottom edge. Each control
// fades while it is pressed and while it is disabled (an end of the slides without loop), with the focus ring every
// focusable element starts with (Registry::FOCUS_RING), on the stacking layer 'layer': the controls come before the track in the DOM, and the track the library moves
// paints over what precedes it, so a control needs a layer of its own. The row of dots spans the carousel's width on that
// layer, over the rotation control and the slide in the fill layout, so it lets a click through and only its dots take one.
/** @internal */
final class CarouselControlsFragment implements Fragment
{
    // What a round control over the picture takes: its paint, its size and shape, its effects.
    private const BUTTON_CONTROLS = [
        'bgColor', 'textColor', 'imageWidth', 'imageHeight', 'borderRadius', 'borderRadiusTopLeft', 'borderRadiusTopRight',
        'borderRadiusBottomRight', 'borderRadiusBottomLeft', 'borderWidth', 'borderWidthY', 'borderWidthX', 'borderWidthTop',
        'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'borderStyle', 'borderColor', 'boxShadow', 'outlineStyle', 'opacity', 'scale',
        'translateX', 'translateY', 'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
    ];

    // What an icon takes besides the universal groups (its place, size and fill): whether it shows, its colour.
    private const ICON_CONTROLS = ['containerDisplay', 'textColor', 'opacity'];

    private const BUTTON = [
        'position' => 'absolute',
        'cursor' => 'pointer',
        'bgColor' => ['base' => 'white/75', 'hover' => 'white'],
        'textColor' => 'neutral-900',
        'imageWidth' => '44px',
        'imageHeight' => '44px',
        'borderRadius' => 'full',
        'opacity' => ['pressed' => '60', 'disabled' => '30'],
        'pointerEvents' => ['disabled' => 'none'],
    ];

    // An icon fills the middle three fifths of its control.
    private const ICON = ['position' => 'absolute', 'top' => '1/5', 'left' => '1/5', 'size' => '3/5', 'svgFill' => 'current'];

    // Pre:  none
    // Post: returns 'carouselControls'
    public static function name(): string
    {
        return 'carouselControls';
    }

    // Pre:  none
    // Post: returns the parameter defaults: 'fill' (the carousel fills its parent, so its dots and rotation control sit
    //       inside it) and 'layer' (the controls' z-index value)
    public static function params(): array
    {
        return ['fill' => false, 'layer' => '10'];
    }

    // Pre:  as Fragment::expand()
    // Post: as Fragment::expand(); the nodes '$id.rotation' (with '$id.rotationPause' and '$id.rotationPlay'),
    //       '$id.prev' and '$id.next' (each with its icon), and '$id.dots' (with '$id.dotButton' and '$id.dot' in it),
    //       the rotation control's Paused state and its icons' Inside a paused control; no toggles or props
    public static function expand(string $id, array $params): array
    {
        if (!is_bool($params['fill'])) {
            throw new InvalidParamException('fill', 'Expected a boolean.');
        }
        if (!is_string($params['layer'])) {
            throw new InvalidParamException('layer', 'Expected a zIndex value.');
        }
        $fill = $params['fill'];
        $button = static fn (array $place): array => ['style' => self::BUTTON + $place + ['zIndex' => $params['layer']], 'focusRing' => 'outside'];
        $icon = static fn (string $node, string $label, array $style = []): array => ['id' => $node, 'label' => $label, 'tag' => 'svg', 'controls' => self::ICON_CONTROLS, 'initial' => ['style' => self::ICON + $style]];
        $control = static fn (string $node, string $label, array $place, array $icons): array => [
            'id' => $node, 'label' => $label, 'tag' => 'button', 'profile' => 'button', 'controls' => self::BUTTON_CONTROLS, 'initial' => $button($place), 'children' => $icons,
        ];

        return [
            'nodes' => [
                $control("{$id}.rotation", 'Rotation control', $fill ? ['bottom' => '6', 'left' => '6'] : ['bottom' => '2.5', 'left' => '2.5'], [
                    $icon("{$id}.rotationPause", 'Pause icon', ['containerDisplay' => ['inPaused' => 'none']]),
                    $icon("{$id}.rotationPlay", 'Play icon', ['containerDisplay' => ['base' => 'none', 'inPaused' => 'block']]),
                ]),
                $control("{$id}.prev", 'Previous arrow', ['top' => '1/2', 'left' => '2.5', 'translateY' => '-1/2'], [$icon("{$id}.prevIcon", 'Arrow icon')]),
                $control("{$id}.next", 'Next arrow', ['top' => '1/2', 'right' => '2.5', 'translateY' => '-1/2'], [$icon("{$id}.nextIcon", 'Arrow icon')]),
                [
                    'id' => "{$id}.dots",
                    'label' => 'Dots',
                    'tag' => 'div',
                    'profile' => 'tag:div',
                    'controls' => ['gap', 'gapX', 'gapY', 'containerDisplay', 'flexWrap', 'justifyContent', 'marginTop', 'marginBottom'],
                    'initial' => ['style' => [
                        'position' => 'absolute', 'insetX' => '0', 'containerDisplay' => 'flex', 'flexWrap' => 'wrap', 'justifyContent' => 'center', 'gap' => '0.5', 'zIndex' => $params['layer'],
                        'pointerEvents' => 'none',
                    ] + ($fill ? ['bottom' => '6'] : ['top' => 'full', 'marginTop' => '2'])],
                    'children' => [
                        [
                            'id' => "{$id}.dotButton",
                            'label' => 'Dot target',
                            'tag' => 'button',
                            'profile' => 'button',
                            'controls' => ['containerDisplay', 'placeItems', 'imageWidth', 'imageHeight', 'borderRadius', 'boxShadow', 'outlineStyle'],
                            'initial' => ['style' => [
                                'containerDisplay' => 'grid', 'size' => '6', 'cursor' => 'pointer', 'placeItems' => 'center', 'borderRadius' => 'full', 'pointerEvents' => 'auto',
                            ], 'focusRing' => 'outside'],
                            'children' => [
                                [
                                    'id' => "{$id}.dot",
                                    'label' => 'Dot',
                                    'tag' => 'span',
                                    'profile' => 'carousel:dot',
                                    'initial' => ['style' => [
                                        'bgColor' => 'neutral-900',
                                        'opacity' => ['base' => '25', 'currentSlide' => '100'],
                                        'imageWidth' => '10px',
                                        'imageHeight' => '10px',
                                        'borderRadius' => 'full',
                                    ]],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'toggles' => [],
            'props' => [],
            'states' => ['paused' => ["{$id}.rotation"], 'inPaused' => ["{$id}.rotationPause", "{$id}.rotationPlay"]],
        ];
    }
}
