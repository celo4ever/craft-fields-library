<?php

namespace celo4ever\fieldslibrary\render;

/**
 * A headline split for the motion system's entrance (docs/specs/MOTION-SYSTEM.md §6): its letters or words each in a span
 * with its index, which the Brand's CSS steps one after another, hidden from assistive technology beside a visually
 * hidden copy of the headline as it was, so the heading reads as one phrase. Written on the server, so the entrance
 * plays at first paint with no script. Pure: no Craft. resources/editor/src/brand/split.ts is its twin
 * (tests/fixtures/brand/headline-split.json).
 *
 * @internal
 */
final class HeadlineSplit
{
    public const MODES = ['chars', 'words'];

    // Pre:  $html is inline HTML (FlHelper::inline()'s text: phrasing elements and text); $mode is one of MODES
    // Post: returns $html unchanged when it holds no text; else <span class="fl-sys-split" aria-hidden="true"> holding
    //       it with each text run split, then <span class="fl-sys-sr"> holding $html as it was. Every element keeps its
    //       place, its text split inside it. 'chars': each word a .fl-sys-w span of .fl-sys-c spans, one per grapheme;
    //       'words': each word a .fl-sys-w span. Each indexed span carries --fl-sys-i, counted across the whole headline
    //       from 0, a run of HTML whitespace (space, tab, line feed, carriage return, form feed) not counted and kept as one
    //       space; a no-break space stays inside its word, so the words it binds never part
    public static function split(string $html, string $mode): string
    {
        if (trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\f") === '') {
            return $html;
        }
        $index = 0;
        $out = '';
        foreach (preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if (str_starts_with($part, '<')) {
                $out .= $part;
                continue;
            }
            $text = html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            foreach (preg_split('/([ \t\n\r\f]+)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $chunk) {
                if (preg_match('/^[ \t\n\r\f]+$/', $chunk) === 1) {
                    $out .= ' ';
                } elseif ($mode === 'words') {
                    $out .= '<span class="fl-sys-w" style="--fl-sys-i:' . $index++ . '">' . self::escape($chunk) . '</span>';
                } else {
                    preg_match_all('/\X/u', $chunk, $graphemes);
                    $letters = '';
                    foreach ($graphemes[0] as $grapheme) {
                        $letters .= '<span class="fl-sys-c" style="--fl-sys-i:' . $index++ . '">' . self::escape($grapheme) . '</span>';
                    }
                    $out .= '<span class="fl-sys-w">' . $letters . '</span>';
                }
            }
        }

        return '<span class="fl-sys-split" aria-hidden="true">' . $out . '</span><span class="fl-sys-sr">' . $html . '</span>';
    }

    // Pre:  none
    // Post: returns $text with HTML's special characters escaped
    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');
    }
}
