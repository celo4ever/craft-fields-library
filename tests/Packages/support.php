<?php

use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\packages\PackageValidator;
use celo4ever\fieldslibrary\packages\Scaffold;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

// Helpers of the package tests: a package written to a temporary site templates folder, as fl_fg_preview() does for
// an import (the package at <root>/_fl/<handle>/, the folder the site's _fl root plays), checked and rendered on the
// host.

// Pre:  $files are a package's files, relative path => contents
// Post: returns the package directory, <a new temporary folder>/_fl/<handle>, holding $files
function fl_pk_write(string $handle, array $files): string
{
    $dir = sys_get_temp_dir() . '/fl-pk-' . bin2hex(random_bytes(6)) . "/_fl/{$handle}";
    foreach ($files as $path => $body) {
        if (!is_dir(dirname("{$dir}/{$path}"))) {
            mkdir(dirname("{$dir}/{$path}"), 0775, true);
        }
        file_put_contents("{$dir}/{$path}", $body);
    }

    return $dir;
}

// Pre:  $dir is fl_pk_write()'s
// Post: its temporary folder is deleted; a path fl_pk_write() did not make (outside the system's temporary folder, or
//       not named fl-pk-…) throws instead, so a wrong argument can never delete anything else
function fl_pk_remove(string $dir): void
{
    $root = dirname($dir, 2);
    if (!str_starts_with(basename($root), 'fl-pk-') || dirname($root) !== rtrim(sys_get_temp_dir(), '/')) {
        throw new LogicException("fl_pk_remove() deletes only fl_pk_write()'s folders, not {$root}.");
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($root);
}

// Pre:  $dir is fl_pk_write()'s
// Post: returns a harness rendering the package of $dir over the plugin's own components and fragments
function fl_pk_harness(string $dir): RenderHarness
{
    $library = new ComponentLibrary(RenderHarness::registry(), [...ComponentLibrary::discover(dirname(__DIR__, 2) . '/src/components'), $dir]);

    return RenderHarness::make(['library' => $library, 'overrideDir' => dirname($dir, 2), 'presets' => new ShippedPresetSource([])]);
}

// Pre:  $dir is fl_pk_write()'s; $waiting, when given, is as PackageValidator's
// Post: returns a PackageValidator of the package that renders each preset with fl_pk_harness()
function fl_pk_validator(string $dir, ?Closure $waiting = null): PackageValidator
{
    $engine = fl_pk_harness($dir)->engine;
    $render = static function (string $variant, array $settings) use ($engine, $dir): void {
        $engine->renderPreset(basename($dir), null, ['mode' => RenderEngine::MODE_PREVIEW, 'variant' => $variant, 'settings' => $settings]);
    };

    return new PackageValidator(RenderHarness::registry(), new ManifestLoader(), $render, $waiting);
}

// Pre:  $dir is fl_pk_write()'s
// Post: returns PackageValidator::check() of the package, rendering each preset with fl_pk_harness()
function fl_pk_check(string $dir): array
{
    return fl_pk_validator($dir)->check($dir);
}

// Pre:  $dir is fl_pk_write()'s holding presets/default.json
// Post: returns its default preset rendered in $mode
function fl_pk_render(string $dir, string $mode = RenderEngine::MODE_PREVIEW): string
{
    $entry = json_decode((string) file_get_contents("{$dir}/presets/default.json"), true, 512, JSON_THROW_ON_ERROR);
    $preset = new Preset('d2a5c7e0-0000-4000-8000-0000000000aa', basename($dir), $entry['variant'], $entry['handle'], $entry['name'], 1, $entry['settings']);

    return (string) fl_pk_harness($dir)->engine->renderPreset(basename($dir), $preset, ['mode' => $mode]);
}

// Pre:  none
// Post: returns Scaffold::files() for $handle, with $changes merged over it (a null value removes the file)
function fl_pk_scaffold(string $handle = 'key-figures', string $engine = 'modules', array $changes = []): array
{
    return array_filter([...Scaffold::files($handle, Scaffold::name($handle), $engine), ...$changes], static fn (?string $body): bool => $body !== null);
}
