<?php

namespace celo4ever\fieldslibrary\manifest\fragments;

use celo4ever\fieldslibrary\manifest\Fragment;
use celo4ever\fieldslibrary\manifest\InvalidParamException;
use celo4ever\fieldslibrary\manifest\ManifestLoader;

// A list of text links: a list wrapper and its repeated link item (the footer's column lists and privacy
// nav). The wrapper is '<id>', a <ul> by default: a <ul> or <ol> holds its links in <li>s and takes the box
// controls of a div (profile tag:div, the registry has no list profile), any other tag its own profile and
// the links directly. The repeated item '<id>.<item>' (profile 'link') may reference a button-style or
// link-style preset and has no default style. As a prop it is the 'links' collection.
/** @internal */
final class LinksFragment implements Fragment
{
    // The list tags, whose links the template wraps in <li>s.
    public const LIST_TAGS = ['ul', 'ol'];

    // Pre:  none
    // Post: returns 'links'
    public static function name(): string
    {
        return 'links';
    }

    // Pre:  none
    // Post: returns the parameter defaults
    public static function params(): array
    {
        return [
            'label' => 'Links',
            'tag' => 'ul',
            'controls' => null,         // over the wrapper's profile
            'item' => 'link',           // local id of the repeated link node
            'itemLabel' => 'Link',
            'itemControls' => null,     // over the 'link' profile
            'styleRef' => ['button-style', 'link-style'],
            'viewport' => null,
            'placeholder' => [
                ['label' => 'First link', 'url' => '#'],
                ['label' => 'Second link', 'url' => '#'],
                ['label' => 'Third link', 'url' => '#'],
            ],
        ];
    }

    // Pre:  as Fragment::expand()
    // Post: as Fragment::expand(); wrapper '$id' holding the item '$id.<item>', one 'links' prop '$id'
    public static function expand(string $id, array $params): array
    {
        if (!is_string($params['item']) || preg_match(ManifestLoader::NAME, $params['item']) !== 1) {
            throw new InvalidParamException('item', 'Expected a local node id matching ' . ManifestLoader::NAME . '.');
        }
        if (!array_is_list($params['placeholder']) || $params['placeholder'] === []) {
            throw new InvalidParamException('placeholder', 'Expected a non-empty list of link placeholders.');
        }
        foreach ($params['placeholder'] as $link) {
            FragmentParams::link($link);
        }
        $viewport = FragmentParams::viewport($params['viewport']);

        return [
            'nodes' => [[
                'id' => $id,
                'label' => $params['label'],
                'tag' => $params['tag'],
                'profile' => in_array($params['tag'], self::LIST_TAGS, true) ? 'tag:div' : null,
                'controls' => FragmentParams::controls($params['controls']),
                'viewport' => $viewport,
                'children' => [[
                    'id' => "{$id}.{$params['item']}",
                    'label' => $params['itemLabel'],
                    'tag' => 'a',
                    'profile' => 'link',
                    'controls' => FragmentParams::controls($params['itemControls'], 'itemControls'),
                    'initial' => ['focusRing' => 'outside'],
                    'styleRef' => $params['styleRef'],
                    'viewport' => $viewport,
                ]],
            ]],
            'toggles' => [],
            'props' => [$id => ['type' => 'links', 'source' => null, 'placeholder' => $params['placeholder']]],
        ];
    }
}
