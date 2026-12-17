<?php

namespace celo4ever\fieldslibrary\manifest\fragments;

use celo4ever\fieldslibrary\manifest\Fragment;

// A video slot (resources/runtime/HOOKS.md §video, docs/figma/MEDIA-ASSETS.md): the <video>, or a YouTube or Vimeo
// embed's box, styled by the registry 'tag:video' profile, the groups of an image, since it is sized and fitted as
// one; its loop's pause control, '$id.pause', and its embed's play control, '$id.play', buttons whose look a preset
// gives (they start dark and round, 40 and 64 px wide, with the media ring of a control over a picture,
// Registry::MEDIA_RING, since they sit on the video). The fragment template, _fragments/video.twig, renders a
// player, a loop or an embed. 'sample' names the component sample the CP preview renders in it, the poster. As a prop
// it is the slot's video with, beside it, its poster, its captions, its mode («Plays as») and its link.
/** @internal */
final class VideoFragment implements Fragment
{
    // Pre:  none
    // Post: returns 'video'
    public static function name(): string
    {
        return 'video';
    }

    // Pre:  none
    // Post: returns the parameter defaults
    public static function params(): array
    {
        return [
            'label' => 'Video',
            'controls' => null,         // adjustments or an explicit list over the 'tag:video' profile
            'sample' => null,           // component sample name shown in the CP preview: the poster
            'viewport' => null,
        ];
    }

    // Pre:  as Fragment::expand()
    // Post: as Fragment::expand(); the nodes '$id' (the video), '$id.pause' (its pause control) and '$id.play' (its
    //       embed's play control), siblings; the props '$id' and '$id.poster' (assets previewed with the sample, or
    //       with none), '$id.captions' (an asset), '$id.mode' (a text, empty in a preview) and '$id.link' (an embed,
    //       none in a preview), each read beside the use's source
    public static function expand(string $id, array $params): array
    {
        $sample = FragmentParams::name($params['sample'], 'sample');
        // An empty placeholder previews nothing: no poster without a sample, no captions, the design's mode.
        $preview = $sample === null ? ['placeholder' => ''] : ['sample' => $sample];

        return [
            'nodes' => [
                [
                    'id' => $id,
                    'label' => $params['label'],
                    'tag' => 'video',
                    'profile' => 'tag:video',
                    'controls' => FragmentParams::controls($params['controls']),
                    'sample' => $sample,
                    'viewport' => FragmentParams::viewport($params['viewport']),
                ],
                [
                    'id' => "{$id}.pause",
                    'label' => 'Pause',
                    'tag' => 'button',
                    'profile' => 'button',
                    'initial' => ['style' => ['bgColor' => 'black', 'textColor' => 'white', 'borderRadius' => 'full', 'imageWidth' => '10', 'imageHeight' => '10'], 'focusRing' => 'media'],
                ],
                [
                    'id' => "{$id}.play",
                    'label' => 'Play',
                    'tag' => 'button',
                    'profile' => 'button',
                    'initial' => ['style' => ['bgColor' => 'black', 'textColor' => 'white', 'borderRadius' => 'full', 'imageWidth' => '16', 'imageHeight' => '16'], 'focusRing' => 'media'],
                ],
            ],
            'toggles' => [],
            'props' => [
                $id => ['type' => 'asset', 'source' => null] + $preview,
                "{$id}.poster" => ['type' => 'asset', 'source' => 'poster'] + $preview,
                "{$id}.captions" => ['type' => 'asset', 'source' => 'captions', 'placeholder' => ''],
                "{$id}.mode" => ['type' => 'text', 'source' => 'mode', 'placeholder' => ''],
                "{$id}.link" => ['type' => 'embed', 'source' => 'link', 'placeholder' => ''],
            ],
        ];
    }
}
