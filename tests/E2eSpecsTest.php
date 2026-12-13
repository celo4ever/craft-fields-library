<?php

// The browser specs take Playwright's test from tests/e2e/test.ts, whose fixture answers Google Fonts from a copy on
// the disk, so a page's load never waits on the internet (the fixture site's Brand loads its fonts from Google); a
// context a spec opens itself is not the fixture's, so it takes the same through serveGoogleFonts().

$specs = glob(__DIR__ . '/e2e/specs/*.spec.ts') ?: [];

it('finds the browser specs', function () use ($specs) {
    expect(count($specs))->toBeGreaterThan(40);
});

it('has every browser spec take Playwright from tests/e2e/test.ts', function () use ($specs) {
    $direct = array_values(array_filter($specs, static fn (string $spec): bool => str_contains((string) file_get_contents($spec), "from '@playwright/test'")));

    expect(array_map('basename', $direct))->toBe([]);
});

it('has every context a spec opens itself serve Google Fonts from the copy', function () use ($specs) {
    $unserved = array_values(array_filter($specs, static function (string $spec): bool {
        $source = (string) file_get_contents($spec);
        $opened = preg_match_all('/\bbrowser\.new(?:Context|Page)\(/', $source);

        return $opened > 0 && substr_count($source, 'serveGoogleFonts(') < $opened;
    }));

    expect(array_map('basename', $unserved))->toBe([]);
});
