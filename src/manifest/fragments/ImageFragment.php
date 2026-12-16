<?php

namespace celo4ever\fieldslibrary\manifest\fragments;

use celo4ever\fieldslibrary\manifest\Fragment;
use celo4ever\fieldslibrary\manifest\InvalidParamException;

// An <img> styled by the registry 'tag:img' profile: its width, height, fit, position, style and effects
// are groups of the one node. 'sample' names the component sample the CP preview renders in it.
// As a prop it is a single asset whose preview stand-in is that sample.
//
// A slot whose field also takes a video ('video' => true, the kit's fl_image_video) plays one as a muted loop
// (resources/runtime/HOOKS.md §10): the node is then the video's box, which places its pause control and clips it to
// its corners, '$id.video' the video that fills it, '$id.video.pause' the pause control WCAG 2.2.2 asks for, at its
// bottom-right corner, dark and round, with the media ring of a control over a video (Registry::MEDIA_RING), and '$id.video.pauseIcon' and '$id.video.resumeIcon' its icons, which show by the
// mark the runtime sets on a pressed control (data-fl-paused).
//
// A slot whose block also takes an animation ('animation' => true, the kit's fl_animation; docs/specs/ANIMATIONS.md) draws
// the scene pasted there instead of the image, in a capsule of its own (resources/runtime/HOOKS.md §20): the node is
// then its box, which places its pause control, '$id.animation' the capsule that fills it and centres the scene down it,
// and the marqueeControl
// fragment's nodes under '$id.animation' its pause control (WCAG 2.2.2), with the media ring over the scene, and that
// control's icons, at the box's bottom-right corner.
/** @internal */
final class ImageFragment implements Fragment
{
    // Pre:  none
    // Post: returns 'image'
    public static function name(): string
    {
        return 'image';
    }

    // Pre:  none
    // Post: returns the parameter defaults
    public static function params(): array
    {
        return [
            'label' => 'Image',
            'controls' => null,         // adjustments or an explicit list over the 'tag:img' profile
            'sample' => null,           // component sample name shown in the CP preview
            'viewport' => null,
            'initial' => null,          // what a new preset starts with on the node: {style, extra}
            'video' => false,           // true: the slot's field also takes a video, which plays as a loop
            'animation' => false,       // true: the slot's block also takes an animation, drawn instead of the image
        ];
    }

    // What the loop's pause control takes besides the universal groups (its place and layer): its paint, its size and
    // shape, its row, its effects.
    private const PAUSE_CONTROLS = [
        'bgColor', 'textColor', 'imageWidth', 'imageHeight', 'borderRadius', 'borderWidth', 'borderStyle', 'borderColor',
        'boxShadow', 'outlineStyle', 'opacity', 'scale', 'containerDisplay', 'alignItems', 'justifyContent',
        'transition', 'transitionDuration', 'transitionEase', 'transitionDelay',
    ];

    // Where an animation's pause control sits in its box: the video loop's corner.
    private const ANIMATION_PAUSE_PLACE = ['bottom' => '3', 'right' => '3'];

    // Pre:  as Fragment::expand()
    // Post: as Fragment::expand(); one node '$id', one 'asset' prop '$id' previewed with the sample; with 'video', the
    //       node is the video's box and holds '$id.video' and its pause control '$id.video.pause' with its two icons,
    //       whose Paused and Inside a paused control states it declares; with 'animation', the node is the scene's box
    //       and holds the capsule '$id.animation' and its pause control '$id.animation.pause' with its two icons, whose
    //       states it declares too
    public static function expand(string $id, array $params): array
    {
        $sample = FragmentParams::name($params['sample'], 'sample');
        foreach (['video', 'animation'] as $flag) {
            if (!is_bool($params[$flag])) {
                throw new InvalidParamException($flag, 'Expected a boolean.');
            }
        }
        $initial = $params['initial'];
        $node = [
            'id' => $id,
            'label' => $params['label'],
            'tag' => 'img',
            'profile' => 'tag:img',
            'controls' => FragmentParams::controls($params['controls']),
            'sample' => $sample,
            'viewport' => FragmentParams::viewport($params['viewport']),
            'initial' => $initial,
        ];
        $states = [];
        $initial = is_array($initial) ? $initial : [];
        if ($params['video'] || $params['animation']) {
            // The box places the pause control; the video and the capsule fill it at its corners, so the box takes no
            // overflow, which would change the slot's image or SVG the same node draws (TemplateLooksUpgrade::videoSlot()).
            $node['initial'] = ['style' => ['position' => 'relative'] + (is_array($initial['style'] ?? null) ? $initial['style'] : [])] + $initial;
            $node['children'] = [];
        }
        if ($params['video']) {
            $icon = ['size' => '4', 'svgFill' => 'current'];
            $node['children'] = [
                ['id' => "{$id}.video", 'label' => 'Video', 'tag' => 'video', 'profile' => 'tag:video', 'controls' => ['+containerDisplay'], 'initial' => ['style' => ['containerDisplay' => 'block', 'size' => 'full', 'borderRadius' => 'inherit']]],
                [
                    'id' => "{$id}.video.pause", 'label' => 'Pause control', 'tag' => 'button', 'profile' => 'button', 'controls' => self::PAUSE_CONTROLS,
                    'initial' => ['style' => [
                        'position' => 'absolute', 'bottom' => '3', 'right' => '3', 'zIndex' => '10', 'containerDisplay' => 'inline', 'alignItems' => 'center', 'justifyContent' => 'center',
                        'imageWidth' => '10', 'imageHeight' => '10', 'borderRadius' => 'full', 'bgColor' => 'black', 'textColor' => 'white',
                    ], 'focusRing' => 'media'],
                    'children' => [
                        ['id' => "{$id}.video.pauseIcon", 'label' => 'Pause icon', 'tag' => 'svg', 'controls' => ['containerDisplay', 'textColor', 'opacity'], 'initial' => ['style' => $icon + ['containerDisplay' => ['inPaused' => 'none']]]],
                        ['id' => "{$id}.video.resumeIcon", 'label' => 'Play icon', 'tag' => 'svg', 'controls' => ['containerDisplay', 'textColor', 'opacity'], 'initial' => ['style' => $icon + ['containerDisplay' => ['base' => 'none', 'inPaused' => 'block']]]],
                    ],
                ],
            ];
            $states = ['paused' => ["{$id}.video.pause"], 'inPaused' => ["{$id}.video.pauseIcon", "{$id}.video.resumeIcon"]];
        }
        if ($params['animation']) {
            $control = MarqueeControlFragment::expand("{$id}.animation", ['place' => self::ANIMATION_PAUSE_PLACE, 'focusRing' => 'media']);
            // The capsule fills the box and centres its scene down it, so a scene shorter than the box sits in its middle.
            $node['children'][] = ['id' => "{$id}.animation", 'label' => 'Animation', 'tag' => 'div', 'controls' => ['+containerDisplay', '+sceneTrigger'], 'initial' => ['style' => ['containerDisplay' => 'flex', 'flexDirection' => 'column', 'justifyContent' => 'center', 'size' => 'full', 'borderRadius' => 'inherit']]];
            $node['children'] = [...$node['children'], ...$control['nodes']];
            $states = array_merge_recursive($states, $control['states']);
        }

        return [
            'nodes' => [$node],
            'toggles' => [],
            'props' => [$id => ['type' => 'asset', 'source' => null, 'sample' => $sample]],
            'states' => $states,
        ];
    }
}
