<?php

namespace celo4ever\fieldslibrary\manifest\fragments;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\Fragment;
use celo4ever\fieldslibrary\manifest\InvalidParamException;

// The pause control of what moves or updates on its own (WCAG 2.2.2): a marquee (resources/runtime/HOOKS.md §14) of
// Brands › Scroll and the Testimonials scroll and vertical variants, and a Countdown (§16). Each renders this button,
// '$id.pause', that pauses and plays it; 'place' sets or replaces the values that place it in the variant. It starts as a 32 px round button in the ink tokens, so it reads on any Background tone, laid over the strip
// where the variant's 'place' puts it, with its 'focusRing': the focus ring every focusable element starts with
// (Registry::FOCUS_RING) on the page's ground, the media ring over a scene (an image slot's animation). Its icons, '$id.pauseIcon' and '$id.playIcon',
// show by the mark the runtime sets on a pressed control (data-fl-paused): the pause icon while it plays, the play icon
// while it is paused.
/** @internal */
final class MarqueeControlFragment implements Fragment
{
    // What a round control takes: its paint, its size and shape, its effects (CarouselControlsFragment's controls).
    private const CONTROLS = [
        'bgColor', 'textColor', 'imageWidth', 'imageHeight', 'borderRadius', 'borderRadiusTopLeft', 'borderRadiusTopRight',
        'borderRadiusBottomRight', 'borderRadiusBottomLeft', 'borderWidth', 'borderWidthY', 'borderWidthX', 'borderWidthTop',
        'borderWidthRight', 'borderWidthBottom', 'borderWidthLeft', 'borderStyle', 'borderColor', 'boxShadow', 'outlineStyle', 'opacity', 'scale',
        'marginY', 'marginX', 'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
    ];

    // What an icon takes besides the universal groups (its place, size and fill): whether it shows.
    private const ICON_CONTROLS = ['containerDisplay', 'textColor', 'opacity'];

    private const INITIAL = ['style' => [
        'position' => 'absolute',
        'zIndex' => '10',
        'cursor' => 'pointer',
        'bgColor' => ['base' => 'ink-surface', 'hover' => 'ink-surface-accent'],
        'textColor' => 'ink-strong',
        'imageWidth' => '32px',
        'imageHeight' => '32px',
        'borderRadius' => 'full',
        'borderWidth' => 'thin',
        'borderColor' => 'ink-muted',
        'transition' => 'auto',
        'transitionDuration' => 'fast',
        'transitionEase' => 'brand-out',
    ]];

    // An icon fills the middle half of the control.
    private const ICON = ['position' => 'absolute', 'top' => '1/4', 'left' => '1/4', 'size' => '1/2', 'svgFill' => 'current'];

    // Pre:  none
    // Post: returns 'marqueeControl'
    public static function name(): string
    {
        return 'marqueeControl';
    }

    // Pre:  none
    // Post: returns the parameter defaults: 'place', the style values that place the control in the variant; 'focusRing',
    //       its ring's name (Registry::focusRing())
    public static function params(): array
    {
        return ['place' => [], 'focusRing' => 'outside'];
    }

    // Pre:  as Fragment::expand()
    // Post: as Fragment::expand(); the nodes '$id.pause', '$id.pauseIcon' and '$id.playIcon', the control's Paused
    //       state and its icons' Inside a paused control; no toggles or props
    public static function expand(string $id, array $params): array
    {
        if (!is_array($params['place']) || ($params['place'] !== [] && array_is_list($params['place']))) {
            throw new InvalidParamException('place', 'Expected a map of style group => value.');
        }
        if (!is_string($params['focusRing']) || Registry::focusRing($params['focusRing']) === null) {
            throw new InvalidParamException('focusRing', "Expected 'outside', 'inside', 'media' or 'media-inside'.");
        }

        return [
            'nodes' => [
                [
                    'id' => "{$id}.pause", 'label' => 'Pause control', 'tag' => 'button', 'profile' => 'button', 'controls' => self::CONTROLS,
                    'initial' => ['style' => array_replace(self::INITIAL['style'], $params['place']), 'focusRing' => $params['focusRing']],
                    'children' => [
                        ['id' => "{$id}.pauseIcon", 'label' => 'Pause icon', 'tag' => 'svg', 'controls' => self::ICON_CONTROLS, 'initial' => ['style' => self::ICON + ['containerDisplay' => ['inPaused' => 'none']]]],
                        ['id' => "{$id}.playIcon", 'label' => 'Play icon', 'tag' => 'svg', 'controls' => self::ICON_CONTROLS, 'initial' => ['style' => self::ICON + ['containerDisplay' => ['base' => 'none', 'inPaused' => 'block']]]],
                    ],
                ],
            ],
            'toggles' => [],
            'props' => [],
            'states' => ['paused' => ["{$id}.pause"], 'inPaused' => ["{$id}.pauseIcon", "{$id}.playIcon"]],
        ];
    }
}
