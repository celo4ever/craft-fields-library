<?php

namespace celo4ever\fieldslibrary\manifest\fragments;

use celo4ever\fieldslibrary\manifest\Fragment;

// A block's own background video (resources/runtime/HOOKS.md §10, _fragments/background-video.twig): a CSS background
// cannot play a video, so the entry's background video plays as a muted loop under the block's content. '$id' is that
// layer: it fills the node that holds it, behind its children (that node's stacking context), and lets clicks through.
// The entry's background image is drawn there too, as an <img>, where that node covers its box with it once
// (NodeClasses::bgLayer(), docs/specs/PERFORMANCE.md §4).
// '$id.pause' is the pause control WCAG 2.2.2 asks for, dark and round at the bottom-right corner, over the video, so
// with the media ring (Registry::MEDIA_RING), its 'focusRing' ('media-inside' where the block's edges may be the screen's), and
// '$id.pauseIcon' and '$id.resumeIcon' its icons, which show by the mark the runtime sets on a pressed control
// (data-fl-paused).
/** @internal */
final class BackgroundVideoFragment implements Fragment
{
    // The layer's tag, which only the layer among the fragment's nodes has: the renderer finds the layer by it.
    public const LAYER_TAG = 'video';

    // What the pause control takes besides the universal groups (its place and layer): its paint, its size and shape,
    // its row, its effects.
    private const PAUSE_CONTROLS = [
        'bgColor', 'textColor', 'imageWidth', 'imageHeight', 'borderRadius', 'borderWidth', 'borderStyle', 'borderColor',
        'boxShadow', 'outlineStyle', 'opacity', 'scale', 'containerDisplay', 'alignItems', 'justifyContent',
        'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
    ];

    // Pre:  none
    // Post: returns 'backgroundVideo'
    public static function name(): string
    {
        return 'backgroundVideo';
    }

    // Pre:  none
    // Post: returns the parameter defaults: the pause control's media ring outside it
    public static function params(): array
    {
        return [
            'focusRing' => 'media',     // the pause control's focus ring (Registry::MEDIA_RING_NAMES)
        ];
    }

    // Pre:  as Fragment::expand()
    // Post: as Fragment::expand(); the nodes '$id' (the layer) and '$id.pause' (its control, with '$id.pauseIcon' and
    //       '$id.resumeIcon'), siblings, the control's Paused state and its icons' Inside a paused control; no toggles
    //       or props (the video is the block's background prop)
    public static function expand(string $id, array $params): array
    {
        $icon = ['size' => '4', 'svgFill' => 'current'];

        return [
            'nodes' => [
                [
                    'id' => $id, 'label' => 'Background media', 'tag' => self::LAYER_TAG, 'profile' => 'tag:video', 'controls' => ['+containerDisplay'],
                    'initial' => ['style' => ['position' => 'absolute', 'insetAll' => '0', 'zIndex' => '-10', 'size' => 'full', 'objectFit' => 'cover', 'pointerEvents' => 'none']],
                ],
                [
                    'id' => "{$id}.pause", 'label' => 'Pause control', 'tag' => 'button', 'profile' => 'button', 'controls' => self::PAUSE_CONTROLS,
                    'initial' => ['style' => [
                        'position' => 'absolute', 'bottom' => '3', 'right' => '3', 'zIndex' => '10', 'containerDisplay' => 'inline', 'alignItems' => 'center', 'justifyContent' => 'center',
                        'imageWidth' => '10', 'imageHeight' => '10', 'borderRadius' => 'full', 'bgColor' => 'black', 'textColor' => 'white',
                    ], 'focusRing' => $params['focusRing']],
                    'children' => [
                        ['id' => "{$id}.pauseIcon", 'label' => 'Pause icon', 'tag' => 'svg', 'controls' => ['containerDisplay', 'textColor', 'opacity'], 'initial' => ['style' => $icon + ['containerDisplay' => ['inPaused' => 'none']]]],
                        ['id' => "{$id}.resumeIcon", 'label' => 'Play icon', 'tag' => 'svg', 'controls' => ['containerDisplay', 'textColor', 'opacity'], 'initial' => ['style' => $icon + ['containerDisplay' => ['base' => 'none', 'inPaused' => 'block']]]],
                    ],
                ],
            ],
            'toggles' => [],
            'props' => [],
            'states' => ['paused' => ["{$id}.pause"], 'inPaused' => ["{$id}.pauseIcon", "{$id}.resumeIcon"]],
        ];
    }
}
