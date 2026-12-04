<?php

// figma-prepare's checklist of what an existing design gets wrong (docs/figma/claude-skills/figma-prepare/references/
// existing-design-checklist.md): every row says what reports it, a code the importer emits, Verify's range check or
// a judgement with its reason, so an agent preparing a file reads prepare.md for the coded rows instead of checking
// them by hand, and a code renamed or dropped cannot leave the checklist pointing at nothing.

require_once __DIR__ . '/support.php';

// Pre:  none
// Post: returns the checklist's rows, each [number, reported by], in its order
function fl_checklist(): array
{
    $file = (string) file_get_contents(dirname(__DIR__, 2) . '/docs/figma/claude-skills/figma-prepare/references/existing-design-checklist.md');
    preg_match_all('/^\| (\d+) \| .+? \| .+? \| .+? \| (.+?) \|$/m', $file, $m, PREG_SET_ORDER);

    return array_map(static fn (array $row): array => [(int) $row[1], $row[2]], $m);
}

it('lists every row once, each with what reports it', function () {
    $numbers = array_column(fl_checklist(), 0);
    sort($numbers);

    expect($numbers)->toBe(range(1, 58));
});

it('names only codes the catalogue holds and the importer emits, and gives a judgement its reason', function () {
    $catalogue = fl_fgc_catalogue();
    $emitted = fl_fgc_emitted();
    $wrong = [];
    foreach (fl_checklist() as [$number, $cell]) {
        preg_match_all('/`([a-z]+(?:\.[a-z0-9_]+)+)`/', $cell, $codes);
        foreach ($codes[1] as $code) {
            if (!in_array($code, $catalogue, true) || !in_array($code, $emitted, true)) {
                $wrong[] = "{$number}: {$code}";
            }
        }
        if ($codes[1] === [] && preg_match('/^(?:Verify: .+|judgement: .{10,})$/D', $cell) !== 1) {
            $wrong[] = "{$number}: {$cell}";
        }
    }

    expect($wrong)->toBe([]);
});
