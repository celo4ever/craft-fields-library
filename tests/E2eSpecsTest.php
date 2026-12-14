<?php

// The browser specs take Playwright's test from tests/e2e/test.ts, whose fixture answers Google Fonts from a copy on
// the disk, so a page's load never waits on the internet (the fixture site's Brand loads its fonts from Google); a
// context a spec opens itself is not the fixture's, so it takes the same through serveGoogleFonts(). Every file a spec
// or helper writes goes to the run's output folder (the config's outputDir, FL_E2E_OUTPUT, which the release suite
// points outside the site's synced tree), never to a test-results path of its own.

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

it('writes into the run\'s output folder only, never a test-results path of its own', function () {
    $files = [...(glob(__DIR__ . '/e2e/*.ts') ?: []), ...(glob(__DIR__ . '/e2e/specs/*.ts') ?: [])];
    $literal = array_values(array_filter($files, static fn (string $file): bool => preg_match('#[\'"`](?:\.\./)*test-results#', (string) file_get_contents($file)) === 1));

    expect(array_map('basename', $literal))->toBe([]);
});
