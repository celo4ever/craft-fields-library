<?php

namespace celo4ever\fieldslibrary\figma\toolkit;

/**
 * The HTML tag a Figma name declares (docs/figma/DESIGN-CONTRACT.md C7, C11, C17): a mark `#<tag>` in a layer's or a
 * component set's name. A text's layer marks its tag (`Title #h2`); a global's set marks its landmark (`Footer
 * #footer`); a layer with a media fill marks a video slot (`Media #video`). The mark is a declaration, not part of
 * the name: every name the importer derives from (an id, a label, a handle, a display name) is read without it. The
 * one reader of the marks, for every module. Pure.
 *
 * @internal
 */
final class TagMark
{
    // The marks a layer may carry (C7): a heading level, a paragraph, an inline span, a block.
    public const TEXT = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'span', 'div'];

    // The marks a global's component set may carry (C11): the landmark its root renders as.
    public const LANDMARKS = ['nav', 'header', 'footer'];

    // The marks a layer with a media fill may carry (C17): a video slot with no play control, which plays as a loop.
    public const MEDIA = ['video'];

    private const MARK = '/\s*#(h[1-6]|p|span|div|nav|header|footer|video)\b/i';

    // Pre:  none
    // Post: returns the tag $name's first mark declares, in lower case, or null when it has none
    public static function of(string $name): ?string
    {
        return preg_match(self::MARK, $name, $m) === 1 ? strtolower($m[1]) : null;
    }

    // Pre:  none
    // Post: returns $name without its marks, trimmed
    public static function strip(string $name): string
    {
        return trim((string) preg_replace(self::MARK, '', $name));
    }
}
