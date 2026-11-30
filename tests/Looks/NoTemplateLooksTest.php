<?php

// Every look a component renders is a preset value the editor edits (docs/specs/P15-EVERY-VALUE.md): a component template
// or fragment writes its elements through fl.attrs(c, '<node>') and no class, style or class-carrying argument of its
// own. The looks still in the templates are frozen in tests/fixtures/p15/template-looks.json, which may only shrink: a
// new one fails, and so does a fixed one left in the file. P15's phase 3 empties it.

const FL_P15_INVENTORY = __DIR__ . '/../fixtures/p15/template-looks.json';

require_once __DIR__ . '/support.php';

it('writes no look of its own in a component template or fragment beyond the frozen ones, which only shrink', function () {
    $found = fl_p15_template_looks();
    if (getenv('FL_UPDATE_P15_INVENTORY') === '1') {
        @mkdir(dirname(FL_P15_INVENTORY), 0775, true);
        file_put_contents(FL_P15_INVENTORY, json_encode($found, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    }
    $frozen = json_decode((string) file_get_contents(FL_P15_INVENTORY), true, flags: JSON_THROW_ON_ERROR);
    $new = array_filter($found, static fn (int $count, string $key): bool => $count > ($frozen[$key] ?? 0), ARRAY_FILTER_USE_BOTH);
    $fixed = array_filter($frozen, static fn (int $count, string $key): bool => $count > ($found[$key] ?? 0), ARRAY_FILTER_USE_BOTH);

    expect(array_keys($new))->toBe([], 'A template writes a look of its own: make it a node value instead.')
        ->and(array_keys($fixed))->toBe([], 'Remove the fixed looks from tests/fixtures/p15/template-looks.json (FL_UPDATE_P15_INVENTORY=1).');
});
