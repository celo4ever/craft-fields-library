<?php

// The structure fixtures (tests/fixtures/structure/<case>/structure.json): one document per case, and the package its
// writers give in expected/.

use celo4ever\fieldslibrary\packages\structure\StructureApi;
use celo4ever\fieldslibrary\packages\structure\StructurePreview;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Structure\Support\FakeStructureSite;

require_once __DIR__ . '/../Packages/support.php';

const FL_STRUCTURE_FIXTURES = __DIR__ . '/../fixtures/structure';

// Pre:  none
// Post: returns each fixture's case name, sorted, as a Pest dataset
function fl_sd_cases(): array
{
    $cases = array_map('basename', glob(FL_STRUCTURE_FIXTURES . '/*', GLOB_ONLYDIR) ?: []);
    sort($cases);

    return array_combine($cases, array_map(static fn (string $case): array => [$case], $cases));
}

// Pre:  $case names a fixture
// Post: returns its structure document, decoded
function fl_sd_fixture(string $case): array
{
    return json_decode((string) file_get_contents(FL_STRUCTURE_FIXTURES . "/{$case}/structure.json"), true, 512, JSON_THROW_ON_ERROR);
}

// Pre:  $path is a folder under $base whose name starts with $prefix
// Post: it is deleted with everything in it; any other path throws instead, so a wrong argument deletes nothing else
function fl_sd_remove(string $path, string $base, string $prefix): void
{
    if (dirname($path) !== rtrim($base, '/') || !str_starts_with(basename($path), $prefix)) {
        throw new LogicException("fl_sd_remove() refuses {$path}.");
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($path);
}

// Pre:  none
// Post: returns a new empty temporary folder named fl-st-…
function fl_st_root(): string
{
    $root = sys_get_temp_dir() . '/fl-st-' . bin2hex(random_bytes(6));
    mkdir("{$root}/_fl", 0775, true);
    mkdir("{$root}/migrations", 0775, true);
    mkdir("{$root}/scratch", 0775, true);

    return $root;
}

// Pre:  $root is fl_st_root()'s
// Post: returns the API over it: components in <root>/_fl, migrations in <root>/migrations, drafts in <root>/scratch
function fl_st_api(string $root, ?FakeStructureSite $site = null): StructureApi
{
    $preview = new StructurePreview("{$root}/scratch", RenderHarness::registry(), static fn (string $handle, string $dir): RenderEngine => fl_pk_harness($dir)->engine);

    return new StructureApi($site ?? new FakeStructureSite(), $preview, RenderHarness::registry(), "{$root}/_fl", "{$root}/migrations", static fn (): DateTimeImmutable => new DateTimeImmutable('2026-11-26 12:00:00'));
}

// Pre:  $response is an API answer
// Post: returns its first error's code
function fl_st_code(array $response): ?string
{
    return $response['body']['errors'][0]['code'] ?? null;
}
