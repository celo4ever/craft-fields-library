<?php

namespace celo4ever\fieldslibrary\line;

use celo4ever\fieldslibrary\figma\toolkit\Issues;

/**
 * The plain explanation of each message code a problem can carry, in the user guide's words (docs/guide/figma/
 * messages.md): what is wrong and what to do. problem-texts.json is generated from that page by
 * scripts/build-problem-texts.php, so a review leads with the guide's words and keeps the importer's message as its
 * details.
 *
 * @internal
 */
final class ProblemTexts
{
    /** @var array<string, array{what: string, fix: ?string, warning: ?string}>|null */
    private static ?array $texts = null;

    // Pre:  $severity is the problem's (Issues::ERROR, WARNING, INFO or null)
    // Post: returns the code's {what, fix} (fix null where the guide gives none), what being the guide's warning case
    //       for a warning of a code the guide explains apart as one; null for no code or a code the guide does not
    //       explain (a person's problem has none)
    public static function of(?string $code, ?string $severity = null): ?array
    {
        if ($code === null) {
            return null;
        }
        if (self::$texts === null) {
            $decoded = json_decode((string) file_get_contents(__DIR__ . '/problem-texts.json'), true);
            self::$texts = is_array($decoded) ? $decoded : [];
        }

        $text = self::$texts[$code] ?? null;
        if ($text === null) {
            return null;
        }

        return ['what' => $severity === Issues::WARNING && $text['warning'] !== null ? $text['warning'] : $text['what'], 'fix' => $text['fix']];
    }
}
