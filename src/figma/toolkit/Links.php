<?php

namespace celo4ever\fieldslibrary\figma\toolkit;

/**
 * The links a design may carry into the CMS (SECURITY-REVIEW-2026-11.md F22): a Figma text's hyperlink is the
 * designer's, and the importer writes it into rich text, link placeholders and demo content, which the CP preview and
 * the site render as an href. Only a web, mail or phone link, or one relative to the site, is kept.
 *
 * @internal
 */
final class Links
{
    public const SCHEMES = ['http', 'https', 'mailto', 'tel'];

    // Pre:  none
    // Post: returns $url when it is a link of one of SCHEMES or relative (no scheme: a path, '?…', '#…' or '//host'),
    //       else null. The scheme is read as a browser reads it, with the ASCII whitespace and control characters it
    //       ignores taken out and letter case aside, so 'Java\tScript:' is no relative link
    public static function safe(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        $probe = preg_replace('/[\x00-\x20\x7F]+/', '', $url) ?? '';
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $probe, $scheme) !== 1) {
            return $url;
        }

        return in_array(strtolower($scheme[1]), self::SCHEMES, true) ? $url : null;
    }
}
