<?php

// The front-end runtime sets state attributes, and presets style those states (docs/specs/P15-EVERY-VALUE.md): it writes
// no class and no inline style, except the measurements MECHANISMS names, which no designer chooses. The writes still
// in the runtime are frozen in tests/fixtures/p15/runtime-looks.json, which may only shrink; P15's phase 2 empties it.

const FL_P15_RUNTIME_INVENTORY = __DIR__ . '/../fixtures/p15/runtime-looks.json';

// The measured values the runtime may write: a sticky nav's height, kept out of anchor jumps and given to sticky
// elements below the header (on <html>, scroll-padding-top and --fl-header-offset), the offset that lines a form's
// inline submit up with its field, the height a text swap's layers travel, and a staggered item's place among those
// that come into view with it (motion.js), and how far the page has scrolled, which the Brand's scroll indicator draws
// (progress.js); dom.js's inlineStyle() is the helper the first two write through.
const FL_P15_MECHANISMS = ["'scroll-padding-top'", 'inlineStyle(doc.documentElement)', '(HEADER_OFFSET', '(OFFSET', 'export function inlineStyle(', 'setProperty(TRAVEL', 'setProperty(INDEX', 'setProperty(CURSOR_', 'setProperty(PROGRESS'];

// Pre:  none
// Post: returns 'file: code' => count for every class or inline style the runtime writes (classList add, remove,
//       toggle or replace, className, a style property, cssText, setProperty, removeProperty, dom.js's inlineStyle(),
//       a style attribute), MECHANISMS aside
function fl_p15_runtime_looks(): array
{
    $found = [];
    foreach (glob(dirname(__DIR__, 2) . '/resources/runtime/*.js') ?: [] as $path) {
        foreach (file($path) ?: [] as $line) {
            $code = trim($line);
            if (str_starts_with($code, '//') || str_starts_with($code, '*') || str_starts_with($code, '/*')) {
                continue;
            }
            $writes = preg_match('/classList\.(add|remove|toggle|replace)\(|className\s*=[^=]|\bstyle\.[\w]+\s*(=[^=]|\+=)|\.style\.cssText|setProperty\(|removeProperty\(|inlineStyle\(|setAttribute\([\'"]style|Object\.assign\([^,]*\.style\b/', $code) === 1;
            $mechanism = array_filter(FL_P15_MECHANISMS, static fn (string $allowed): bool => str_contains($code, $allowed)) !== [];
            if ($writes && !$mechanism) {
                $key = basename($path) . ': ' . (string) preg_replace('/\s+/', ' ', $code);
                $found[$key] = ($found[$key] ?? 0) + 1;
            }
        }
    }
    ksort($found);

    return $found;
}

it('writes no class or inline style from the runtime beyond the frozen ones, which only shrink', function () {
    $found = fl_p15_runtime_looks();
    if (getenv('FL_UPDATE_P15_INVENTORY') === '1') {
        @mkdir(dirname(FL_P15_RUNTIME_INVENTORY), 0775, true);
        file_put_contents(FL_P15_RUNTIME_INVENTORY, json_encode($found, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    }
    $frozen = json_decode((string) file_get_contents(FL_P15_RUNTIME_INVENTORY), true, flags: JSON_THROW_ON_ERROR);
    $new = array_filter($found, static fn (int $count, string $key): bool => $count > ($frozen[$key] ?? 0), ARRAY_FILTER_USE_BOTH);
    $fixed = array_filter($frozen, static fn (int $count, string $key): bool => $count > ($found[$key] ?? 0), ARRAY_FILTER_USE_BOTH);

    expect(array_keys($new))->toBe([], 'The runtime writes a look: set a state attribute and let the preset style it.')
        ->and(array_keys($fixed))->toBe([], 'Remove the fixed writes from tests/fixtures/p15/runtime-looks.json (FL_UPDATE_P15_INVENTORY=1).');
});
