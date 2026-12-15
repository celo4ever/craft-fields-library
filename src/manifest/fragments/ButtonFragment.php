<?php

namespace celo4ever\fieldslibrary\manifest\fragments;

use celo4ever\fieldslibrary\manifest\Fragment;
use celo4ever\fieldslibrary\manifest\InvalidParamException;

// A call-to-action element (Hero, CTA, Columns, Content, Feature, Entries, Nav CTA). One node '<id>' with the
// registry 'button' profile, which may reference a button-style or link-style preset and falls back to the
// default button style unless the use sets defaultStyle false; 'initial' gives the values a new preset starts
// with on it, and without the default style the focus ring every focusable element starts with (Registry::FOCUS_RING),
// since its look is then its own; 'item' marks a button drawn once per link of a list (a CTA's buttons), which then takes the list item
// looks and a style after the first (Registry::NOT_FIRST). As a prop it is a single link.
/** @internal */
final class ButtonFragment implements Fragment
{
    private const TAGS = ['a', 'button'];

    // Pre:  none
    // Post: returns 'button'
    public static function name(): string
    {
        return 'button';
    }

    // Pre:  none
    // Post: returns the parameter defaults: an <a> with the button profile, both style kinds and the
    //       default button style
    public static function params(): array
    {
        return [
            'label' => 'Button',
            'tag' => 'a',               // 'button' for an action that is no link
            'controls' => null,         // adjustments or an explicit list over the 'button' profile
            'styleRef' => ['button-style', 'link-style'],
            'defaultStyle' => true,
            'viewport' => null,
            'initial' => null,          // what a new preset starts with on the node: {style, extra}
            'item' => false,            // drawn once per link of a list
            'placeholder' => ['label' => 'Learn more', 'url' => '#'],
        ];
    }

    // Pre:  as Fragment::expand()
    // Post: as Fragment::expand(); one node '$id', one 'link' prop '$id'
    public static function expand(string $id, array $params): array
    {
        if (!in_array($params['tag'], self::TAGS, true)) {
            throw new InvalidParamException('tag', "Expected 'a' or 'button'.");
        }

        return [
            'nodes' => [[
                'id' => $id,
                'label' => $params['label'],
                'tag' => $params['tag'],
                'profile' => 'button',
                'controls' => FragmentParams::controls($params['controls']),
                'styleRef' => $params['styleRef'],
                'defaultStyle' => $params['defaultStyle'],
                'viewport' => FragmentParams::viewport($params['viewport']),
                'initial' => $params['defaultStyle'] === true ? $params['initial'] : ($params['initial'] ?? []) + ['focusRing' => 'outside'],
                'item' => $params['item'] === true,
            ]],
            'toggles' => [],
            'props' => [$id => ['type' => 'link', 'source' => null, 'placeholder' => FragmentParams::link($params['placeholder'])]],
        ];
    }
}
