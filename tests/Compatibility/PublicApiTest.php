<?php

require_once __DIR__ . '/Support/public-api.php';

// The public surface, pinned (docs/guide/reference/compatibility.md): a change to it fails here until its golden is
// rewritten (FL_UPDATE_GOLDENS=1) and the diff read for the version it calls for.

const FL_API_GOLDEN = __DIR__ . '/../golden/public-api.json';

it('keeps the public surface as pinned', function () {
    $text = json_encode(fl_api_surface(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    if (getenv('FL_UPDATE_GOLDENS') === '1') {
        file_put_contents(FL_API_GOLDEN, $text);
    }

    expect(is_file(FL_API_GOLDEN))->toBeTrue('tests/golden/public-api.json is missing: run with FL_UPDATE_GOLDENS=1')
        ->and($text)->toBe((string) file_get_contents(FL_API_GOLDEN));
});

it('finds every public file format declared in the code', function () {
    expect(fl_api_formats())->toBe(FL_PUBLIC_FORMATS);
});
