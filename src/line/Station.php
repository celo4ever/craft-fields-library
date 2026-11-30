<?php

namespace celo4ever\fieldslibrary\line;

use celo4ever\fieldslibrary\figma\extract\SetFingerprint;

/**
 * The stations of the import assembly line (docs/figma/ASSEMBLY-LINE.md §1) and the effective station of an
 * item, which is computed, never stored: from the item's Figma status and fingerprint at its last sync, the
 * package's import fingerprint (its lock) and the person's verdict with the import fingerprint it was given
 * on, and whether a problem of the item is unresolved. Pure: nothing here reads storage.
 *
 * @internal
 */
final class Station
{
    public const DESIGN = 'design';

    public const READY = 'ready';

    public const CHECK = 'check';

    public const REVIEW = 'review';

    public const OK = 'ok';

    // The stations in line order, with their labels (translated by the caller).
    public const LABELS = [
        self::DESIGN => 'In design',
        self::READY => 'Ready to import',
        self::CHECK => 'To check',
        self::REVIEW => 'Review',
        self::OK => 'Ok',
    ];

    // The Figma Dev Mode statuses a sync records (fieldslibrary_import_items.figmaStatus): none marked, Ready for
    // dev, Completed, or not read yet.
    public const FIGMA_NONE = 'none';

    public const FIGMA_READY = 'ready';

    public const FIGMA_COMPLETED = 'completed';

    public const FIGMA_UNKNOWN = 'unknown';

    public const FIGMA_STATUSES = [self::FIGMA_NONE, self::FIGMA_READY, self::FIGMA_COMPLETED, self::FIGMA_UNKNOWN];

    // The verdicts a person gives on an import.
    public const VERDICT_OK = 'ok';

    public const VERDICT_REVIEW = 'review';

    public const VERDICTS = [self::VERDICT_OK, self::VERDICT_REVIEW];

    // Pre:  $figmaStatus is the item's Figma status at its last sync (one of FIGMA_STATUSES, or null for an item
    //       no sync has read); $figmaHash its Figma fingerprint at that sync, or null; $imported says whether a
    //       package's lock names the item; $importHash is that lock's import fingerprint, or null when the lock
    //       has none (built before the line); $verdict is null or one of VERDICTS, given on $verdictHash (the
    //       import fingerprint then, null when it was unknown); $unresolved says whether a problem of the item is
    //       open or sent
    // Post: returns the effective station, the first rule that applies (§1):
    //       1. no package: READY when Figma says Ready for dev, else DESIGN;
    //       2. a package whose Figma fingerprint is known and differs from its import fingerprint, also known:
    //          READY when Figma says Ready for dev, else DESIGN (the design moved on);
    //       3. a verdict given on the current import (its fingerprint equal to the import's, an unknown one equal
    //          to an unknown one): OK when the verdict is ok and no problem is unresolved, else REVIEW;
    //       4. otherwise CHECK
    public static function of(?string $figmaStatus, ?string $figmaHash, bool $imported, ?string $importHash, ?string $verdict, ?string $verdictHash, bool $unresolved, ?string $buildHash = null): string
    {
        $markedReady = $figmaStatus === self::FIGMA_READY ? self::READY : self::DESIGN;
        if (!$imported) {
            return $markedReady;
        }
        if (SetFingerprint::differs($importHash, $figmaHash) === true) {
            return $markedReady;
        }
        if ($verdict !== null && $verdictHash === ($buildHash ?? $importHash)) {
            return $verdict === self::VERDICT_OK && !$unresolved ? self::OK : self::REVIEW;
        }

        return self::CHECK;
    }

    // Pre:  none
    // Post: returns the stations in line order
    public static function all(): array
    {
        return array_keys(self::LABELS);
    }
}
