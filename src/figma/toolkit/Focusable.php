<?php

namespace celo4ever\fieldslibrary\figma\toolkit;

/**
 * The structure nodes the keyboard reaches though their tag is no control's (docs/figma/CONTRACTS.md §4, §6): Build
 * renders them as a link, a button or an element with a tabindex, so their manifest node declares itself focusable and
 * Translate gives them the library's focus ring. The one reader of that fact, for every module. Pure.
 *
 * @internal
 */
final class Focusable
{
    // Pre:  $node is a structure node
    // Post: returns whether Build renders it as an element the keyboard reaches: a text's hyperlink ('link', the link
    //       fragment's <a>), a link box ('href', C20), a play control ('play', C17) and a menu toggle (C16), each a
    //       <button>, a tab trigger or panel (the tabs runtime's tabindex, resources/runtime/HOOKS.md §9) and a box
    //       that scrolls in some version (its tabindex 0, WCAG 2.1.1)
    public static function declared(array $node): bool
    {
        return isset($node['link']) || isset($node['href']) || isset($node['play']) || isset($node['tab']['trigger']) || isset($node['tab']['panel'])
            || (($node['menu']['toggle'] ?? false) === true && $node['role'] === 'icon')
            || array_intersect(array_column((array) ($node['layout'] ?? []), 'scroll'), ['x', 'y', 'both']) !== [];
    }
}
