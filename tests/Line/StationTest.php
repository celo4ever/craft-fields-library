<?php

use celo4ever\fieldslibrary\line\Station;

require_once __DIR__ . '/support.php';

// The effective station of an item (docs/figma/ASSEMBLY-LINE.md §1): computed from the Figma status and
// fingerprint of the last sync, the package's import fingerprint and the verdict with the fingerprint it was given
// on, and whether a problem is unresolved; each rule in its order, the first that applies winning.

// Pre:  $over replaces the named inputs of an imported item at check (no sync, an unknown import fingerprint, no
//       verdict, nothing unresolved)
// Post: returns Station::of() of those inputs
function fl_st_of(array $over = []): string
{
    $in = $over + ['figmaStatus' => null, 'figmaHash' => null, 'imported' => true, 'importHash' => null, 'verdict' => null, 'verdictHash' => null, 'unresolved' => false];

    return Station::of($in['figmaStatus'], $in['figmaHash'], $in['imported'], $in['importHash'], $in['verdict'], $in['verdictHash'], $in['unresolved']);
}

describe('the stations', function () {
    it('are five, in line order, each with its label', function () {
        expect(Station::all())->toBe(['design', 'ready', 'check', 'review', 'ok'])
            ->and(Station::LABELS)->toBe(['design' => 'In design', 'ready' => 'Ready to import', 'check' => 'To check', 'review' => 'Review', 'ok' => 'Ok'])
            ->and(Station::FIGMA_STATUSES)->toBe(['none', 'ready', 'completed', 'unknown'])
            ->and(Station::VERDICTS)->toBe(['ok', 'review']);
    });
});

describe('rule 1: no package', function () {
    it('is ready when Figma says Ready for dev, else in design, whatever else is known', function () {
        expect(fl_st_of(['imported' => false, 'figmaStatus' => 'ready']))->toBe('ready')
            ->and(fl_st_of(['imported' => false, 'figmaStatus' => 'none']))->toBe('design')
            ->and(fl_st_of(['imported' => false, 'figmaStatus' => 'completed']))->toBe('design')
            ->and(fl_st_of(['imported' => false, 'figmaStatus' => 'unknown']))->toBe('design')
            ->and(fl_st_of(['imported' => false]))->toBe('design')
            ->and(fl_st_of(['imported' => false, 'figmaStatus' => 'ready', 'verdict' => 'ok', 'verdictHash' => null]))->toBe('ready');
    });
});

describe('rule 2: the design moved on since the import', function () {
    it('runs the line again when both fingerprints are known and differ: ready when marked, else in design', function () {
        $moved = ['figmaHash' => FL_FP_2, 'importHash' => FL_FP_1, 'verdict' => 'ok', 'verdictHash' => FL_FP_1];

        expect(fl_st_of($moved + ['figmaStatus' => 'ready']))->toBe('ready')
            ->and(fl_st_of($moved + ['figmaStatus' => 'none']))->toBe('design')
            ->and(fl_st_of($moved + ['figmaStatus' => 'completed']))->toBe('design');
    });

    it('waits while either fingerprint is unknown: no sync yet, or a lock built before the line', function () {
        expect(fl_st_of(['figmaHash' => null, 'importHash' => FL_FP_1, 'figmaStatus' => 'ready']))->toBe('check')
            ->and(fl_st_of(['figmaHash' => FL_FP_2, 'importHash' => null, 'figmaStatus' => 'ready']))->toBe('check')
            ->and(fl_st_of(['figmaHash' => FL_FP_1, 'importHash' => FL_FP_1, 'figmaStatus' => 'ready']))->toBe('check');
    });

    it('comes before a verdict: an approved import whose design changed leaves ok', function () {
        expect(fl_st_of(['figmaHash' => FL_FP_1, 'importHash' => FL_FP_1, 'verdict' => 'ok', 'verdictHash' => FL_FP_1]))->toBe('ok')
            ->and(fl_st_of(['figmaHash' => FL_FP_2, 'importHash' => FL_FP_1, 'verdict' => 'ok', 'verdictHash' => FL_FP_1]))->toBe('design');
    });
});

describe('rule 3: a verdict on the current import', function () {
    it('is ok when the verdict is ok and no problem is open or sent, else review', function () {
        $current = ['importHash' => FL_FP_1, 'verdictHash' => FL_FP_1];

        expect(fl_st_of($current + ['verdict' => 'ok']))->toBe('ok')
            ->and(fl_st_of($current + ['verdict' => 'ok', 'unresolved' => true]))->toBe('review')
            ->and(fl_st_of($current + ['verdict' => 'review']))->toBe('review')
            ->and(fl_st_of($current + ['verdict' => 'review', 'unresolved' => true]))->toBe('review');
    });

    it('counts a verdict given while the import fingerprint was unknown for an import whose fingerprint is still unknown', function () {
        expect(fl_st_of(['verdict' => 'ok']))->toBe('ok')
            ->and(fl_st_of(['verdict' => 'review']))->toBe('review');
    });

    it('does not count a verdict on another import: a rebuild starts at check', function () {
        expect(fl_st_of(['importHash' => FL_FP_2, 'verdict' => 'ok', 'verdictHash' => FL_FP_1]))->toBe('check')
            ->and(fl_st_of(['importHash' => FL_FP_2, 'verdict' => 'review', 'verdictHash' => FL_FP_1]))->toBe('check')
            ->and(fl_st_of(['importHash' => FL_FP_1, 'verdict' => 'ok', 'verdictHash' => null]))->toBe('check')
            ->and(fl_st_of(['importHash' => null, 'verdict' => 'ok', 'verdictHash' => FL_FP_1]))->toBe('check');
    });
});

describe('rule 4: otherwise', function () {
    it('is check: imported, no verdict on it, whatever its problems and its Figma status', function () {
        expect(fl_st_of())->toBe('check')
            ->and(fl_st_of(['unresolved' => true]))->toBe('check')
            ->and(fl_st_of(['figmaStatus' => 'ready', 'figmaHash' => FL_FP_1, 'importHash' => FL_FP_1]))->toBe('check')
            ->and(fl_st_of(['figmaStatus' => 'none', 'figmaHash' => FL_FP_1, 'importHash' => FL_FP_1]))->toBe('check');
    });
});

describe('a verdict holds for the build it was given on (launch decision 14)', function () {
    it('goes back to To check after a rebuild of the same Figma set, whose design is unchanged', function () {
        $given = ['importHash' => FL_FP_1, 'verdict' => 'ok', 'verdictHash' => 'build-a'];

        expect(Station::of(null, null, true, FL_FP_1, 'ok', 'build-a', false, 'build-a'))->toBe('ok')
            ->and(Station::of(null, null, true, FL_FP_1, 'ok', 'build-a', false, 'build-b'))->toBe('check')
            ->and(Station::of('ready', FL_FP_2, true, FL_FP_1, 'ok', 'build-a', false, 'build-a'))->toBe('ready')
            ->and(fl_st_of($given))->toBe('check');
    });
});
