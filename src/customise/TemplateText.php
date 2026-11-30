<?php

namespace celo4ever\fieldslibrary\customise;

/**
 * What a component template's text declares, read without compiling it (P3-CONTRACTS §1): the Twig blocks it defines
 * at its own level, the template it extends, and the elements it renders. An embed's blocks are its embedded
 * template's, not the template's own, and a comment declares nothing. Pure.
 *
 * @internal
 */
final class TemplateText
{
    // Pre:  none
    // Post: returns $twig without its comments and its {% embed %}…{% endembed %} bodies
    private static function ownLevel(string $twig): string
    {
        $twig = (string) preg_replace('/\{#.*?#\}/s', '', $twig);

        return (string) preg_replace('/\{%-?\s*embed\b.*?\{%-?\s*endembed\s*-?%\}/s', '', $twig);
    }

    // Pre:  none
    // Post: returns the names of the blocks $twig defines at its own level, in order of appearance
    public static function blocks(string $twig): array
    {
        preg_match_all('/\{%-?\s*block\s+([A-Za-z_][A-Za-z0-9_]*)/', self::ownLevel($twig), $m);

        return array_values(array_unique($m[1]));
    }

    // Pre:  none
    // Post: returns the name of the template $twig extends, when it extends one by a literal name, else null
    public static function extends(string $twig): ?string
    {
        return preg_match('/\{%-?\s*extends\s+([\'"])([^\'"]+)\1/', self::ownLevel($twig), $m) === 1 ? $m[2] : null;
    }

    // Pre:  none
    // Post: returns the ids of the elements $twig renders, by a literal id: fl.attrs(c, '<id>'), fl.cls(c, '<id>')
    //       and a fragment's id: '<id>', in order of appearance
    public static function nodeIds(string $twig): array
    {
        preg_match_all('/fl\.(?:attrs|cls)\(\s*c\s*,\s*\'([A-Za-z0-9_.-]+)\'|\bid:\s*\'([A-Za-z0-9_.-]+)\'/', self::ownLevel($twig), $m, PREG_SET_ORDER);

        return array_values(array_unique(array_map(static fn (array $hit): string => ($hit[2] ?? '') !== '' ? $hit[2] : ($hit[1] ?? ''), $m)));
    }
}
