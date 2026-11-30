<?php

namespace celo4ever\fieldslibrary\console;

/**
 * Text a console command prints that someone else may have written: a problem's message or a note, a preset's, a
 * Brand entry's or an entry's name, an extra token, a Figma name (SECURITY-REVIEW-2026-11.md F6). A terminal acts on
 * control characters, so every one but the line feed and the tab becomes U+FFFD before it is written.
 *
 * @internal
 */
final class TerminalText
{
    // Pre:  none
    // Post: returns $text with every C0 control but \t and \n, DEL and every C1 control (U+0080-U+009F, as UTF-8)
    //       replaced by U+FFFD; byte-wise, so it holds for any string
    public static function inert(string $text): string
    {
        return (string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]|\xC2[\x80-\x9F]/', "\u{FFFD}", $text);
    }
}
