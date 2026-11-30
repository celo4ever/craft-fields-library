<?php

// The importer's losses (docs/figma/CONTRACTS.md §12): every place a module drops or fuses what Figma declares is a
// row whose handling is a code it emits or a choice a section documents, so no loss is silent. Batches 1 to 4
// (PLAN.md §32–§35) closed the table: a loss found later enters it with its handling.

require_once __DIR__ . '/support.php';

// Pre:  none
// Post: returns the rows of CONTRACTS.md §12, each [id, part, lost, when, handling], in its order
function fl_losses(): array
{
    $contracts = (string) file_get_contents(dirname(__DIR__, 2) . '/docs/figma/CONTRACTS.md');
    $section = substr($contracts, (int) strpos($contracts, "\n## 12. Losses"));
    preg_match_all('/^\| (L-[A-Z]-\d{2}) \| (.+?) \| (.+?) \| (.+?) \| (.+?) \|$/m', $section, $m, PREG_SET_ORDER);

    return array_map(static fn (array $row): array => array_slice($row, 1), $m);
}

it('lists every loss once, under an id of its module', function () {
    $rows = fl_losses();
    $ids = array_column($rows, 0);

    // A floor that proves the table parses: fixed losses leave it.
    expect(count($rows))->toBeGreaterThan(100)
        ->and(array_values(array_unique(array_diff_assoc($ids, array_unique($ids)))))->toBe([], 'ids listed twice')
        ->and(array_values(array_filter($rows, static fn (array $row): bool => !str_starts_with($row[1], ['I' => 'Interpret', 'T' => 'Translate', 'M' => 'Model', 'S' => '`figma/styles`'][$row[0][2]] ?? '?'))))->toBe([], 'rows whose id is not their module\'s');
});

it('gives every loss a handling: a code the importer emits or a documented choice, never an open one', function () {
    $catalogue = fl_fgc_catalogue();
    $emitted = fl_fgc_emitted();
    $contracts = (string) file_get_contents(dirname(__DIR__, 2) . '/docs/figma/CONTRACTS.md');
    $wrong = [];
    foreach (fl_losses() as [$id, , , , $handling]) {
        $ok = match (true) {
            preg_match('/^`([a-z_.]+)`$/D', $handling, $code) === 1 => in_array($code[1], $catalogue, true) && in_array($code[1], $emitted, true),
            preg_match('/^design §(\d+(?:\.\d+)?)$/D', $handling, $ref) === 1 => str_contains($contracts, "\n## {$ref[1]}. ") || str_contains($contracts, "\n## {$ref[1]} "),
            default => false,
        };
        if (!$ok) {
            $wrong[] = "{$id}: {$handling}";
        }
    }

    expect($wrong)->toBe([]);
});
