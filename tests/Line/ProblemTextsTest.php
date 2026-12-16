<?php

namespace Tests\Line;

use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\line\Ingest;
use celo4ever\fieldslibrary\line\Problem;
use celo4ever\fieldslibrary\line\ProblemTexts;

// A problem leads with its code's explanation in the user guide's words (roadmap #247): src/line/problem-texts.json,
// generated from docs/guide/figma/messages.md by scripts/build-problem-texts.php.

/**
 * @pre none.
 * @post Returns every code a problem of the line can carry: the importer's issues (the scan IssueCodesTest holds to
 *       CONTRACTS §11) and the line's measuring codes.
 */
function fl_pt_codes(): array
{
    require_once __DIR__ . '/../Figma/support.php';
    $ingest = new \ReflectionClass(Ingest::class);

    return array_values(array_unique([...fl_fgc_emitted(), $ingest->getConstant('FIDELITY_OFF'), $ingest->getConstant('FIDELITY_MISSING'), $ingest->getConstant('FIDELITY_SHOWN'), ...array_values($ingest->getConstant('LOOK_CODES')), ...array_values($ingest->getConstant('RANGE_CODES')), $ingest->getConstant('FOCUS_OFF'), $ingest->getConstant('FOCUS_CUT')]));
}

it('is the file the guide gives', function () {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/scripts/build-problem-texts.php') . ' --check 2>&1', $output, $status);

    expect($status)->toBe(0, implode("\n", $output));
});

it('explains every code a problem can carry in a whole sentence', function () {
    $missing = array_values(array_filter(fl_pt_codes(), static function (string $code): bool {
        $text = ProblemTexts::of($code);

        return $text === null || $text['what'] === '' || str_ends_with($text['what'], ':');
    }));

    expect(count(fl_pt_codes()))->toBeGreaterThan(120)
        ->and($missing)->toBe([]);
});

it('reads a heading\'s first paragraph and its fix, and a table row\'s two cells or one', function () {
    expect(ProblemTexts::of('contract.tree'))->toBe([
        'what' => "A version's layers differ from the widest version's. A layer is missing, added, renamed, moved into another parent or of another kind. All the versions become one HTML tree, so they need the same layers.",
        'fix' => "Make every version the same tree, and hide in a version what it doesn't show instead of deleting it (steps S9 and S10).",
    ])
        ->and(ProblemTexts::of('contract.content_width'))->toBe([
            'what' => "No frame of the widest version has its maximum width bound to `content-width`, so the content keeps growing on wide screens. Or the capped frame is placed so the content still doesn't line up, for example inside a frame with side padding.",
            'fix' => 'Put the content in a centred `Container` capped at `content-width`, with the page margin as its side padding (step S2).',
        ])
        ->and(ProblemTexts::of('fidelity.box.missing'))->toBe(['what' => "An element doesn't render at a breakpoint where Figma has it.", 'fix' => null])
        // A list the paragraph introduces joins it; a link keeps its text.
        ->and(ProblemTexts::of('contract.menu')['what'])->toContain('That happens when any of these is true: the options aren\'t `Closed` then `Open`;')
        ->and(ProblemTexts::of('contract.foundations')['fix'])->toContain('as Importing by hand explains')->not->toContain('](');
});

it('gives a warning the guide\'s warning case of its code, and an error the code\'s first paragraph', function () {
    expect(ProblemTexts::of('contract.layout', Issues::WARNING)['what'])->toStartWith("It's a warning in two other cases.")->toContain('a maximum width')
        ->and(ProblemTexts::of('contract.layout', Issues::ERROR)['what'])->toStartWith('A frame, component or instance with children has no auto layout')->not->toContain("It's a warning")
        ->and(ProblemTexts::of('contract.icon', Issues::ERROR)['what'])->toBe("An icon holds an image fill, which its SVG can't carry, so the build can't render it.")
        ->and(ProblemTexts::of('contract.icon', Issues::WARNING)['what'])->toStartWith("It's a warning when an icon has more than one colour")
        ->and(ProblemTexts::of('contract.tree', Issues::WARNING))->toBe(ProblemTexts::of('contract.tree', Issues::ERROR));
});

it('has none for a person\'s problem or a code the guide does not explain', function () {
    $row = ['id' => 1, 'itemId' => 1, 'source' => 'manual', 'code' => null, 'severity' => null, 'message' => 'The badge reads too small.', 'fix' => null, 'target' => 'figma', 'status' => 'open'];

    expect(ProblemTexts::of(null))->toBeNull()
        ->and(ProblemTexts::of('contract.nothing'))->toBeNull()
        ->and(Problem::payload($row)['plain'])->toBeNull()
        ->and(Problem::payload(['source' => 'contract', 'code' => 'contract.layout', 'severity' => 'warning'] + $row)['plain'])->toBe(ProblemTexts::of('contract.layout', Issues::WARNING));
});
