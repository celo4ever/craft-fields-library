<?php

namespace celo4ever\fieldslibrary\figma\validate;

use celo4ever\fieldslibrary\figma\toolkit\Issues;

/**
 * The foundations check of the design contract (C4 · F1, docs/figma/CONTRACTS.md §4 and §9): Translate reads a
 * file's variables and text styles through the Brand's mirror of that file's foundations (J3), so a snapshot of
 * any other file cannot be translated, and its plan says so with the error contract.foundations. Pure.
 *
 * @internal
 */
final class FoundationsCheck
{
    public const CODE = 'contract.foundations';

    // Pre:  $snapshot is a figma-snapshot@1 document; $foundations the Brand's Figma foundations section
    //       (brand\FigmaFoundations), or null when the Brand has none
    // Post: returns whether $foundations are the snapshot's file's: the only file whose variables and text styles
    //       Translate can read (D11, C4)
    public static function reads(array $snapshot, ?array $foundations): bool
    {
        return $foundations !== null && ($snapshot['source']['fileKey'] ?? null) === ($foundations['source']['fileKey'] ?? null);
    }

    // Pre:  as reads(), which is false
    // Post: returns the error CODE (C4 · F1) for the snapshot: the Brand was loaded from no Figma file, or from another,
    //       so no colour, text style or spacing of the snapshot's file can be read; its data names both
    //       files and holds the rule, the step and the instruction prepare.md gives
    public static function issue(array $snapshot, ?array $foundations): array
    {
        $file = sprintf('“%s” (%s)', $snapshot['source']['fileName'] ?? '?', $snapshot['source']['fileKey'] ?? '?');
        $fix = "Export the foundations of {$file} into fields-library/figma/foundations.json with the figma-prepare skill's exportFoundations, then run php craft fields-library/figma/foundations.";
        $message = $foundations === null
            ? "C4 · F1: the Brand was loaded from no Figma file, so the variables and text styles of {$file} cannot be read and nothing is translated: export them and run php craft fields-library/figma/foundations."
            : sprintf('C4 · F1: the Brand was loaded from “%s” (%s), not from %s, so its variables and text styles cannot be read and nothing is translated: export this file\'s foundations and run php craft fields-library/figma/foundations, or pull the component from “%s”.', $foundations['source']['fileName'], $foundations['source']['fileKey'], $file, $foundations['source']['fileName']);
        $issues = new Issues();
        $issues->add(self::CODE, Issues::ERROR, null, $message, ['rule' => 'C4', 'step' => 'F1', 'fix' => $fix, 'figmaId' => null, 'fileKey' => $snapshot['source']['fileKey'] ?? null, 'foundations' => $foundations['source']['fileKey'] ?? null]);

        return $issues->all()[0];
    }

    // Pre:  $structure is a figma-structure@1 document
    // Post: returns its CODE issues: one when its snapshot's file is not the foundations' (the plan is not
    //       translated), else none
    public static function of(array $structure): array
    {
        return array_values(array_filter($structure['issues'], static fn (array $issue): bool => $issue['code'] === self::CODE));
    }
}
