<?php

use celo4ever\fieldslibrary\packages\structure\StructureDocument;
use celo4ever\fieldslibrary\packages\structure\StructureException;
use celo4ever\fieldslibrary\packages\structure\StructurePreview;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

// The draft preview (docs/specs/STRUCTURE-MODE.md §4.4): a structure document rendered before anything is applied, its
// generated files in a scratch folder of their own and rendered by the engine a package that is not installed renders
// with; neither Craft nor a package is written.

require_once __DIR__ . '/support.php';
require_once __DIR__ . '/../Packages/support.php';

// Pre:  $root is a scratch folder
// Post: returns a StructurePreview over it, rendering through the package tests' harness
function fl_spv(string $root): StructurePreview
{
    return new StructurePreview($root, RenderHarness::registry(), static fn (string $handle, string $dir): RenderEngine => fl_pk_harness($dir)->engine);
}

// Pre:  none
// Post: returns a new empty scratch folder
function fl_spv_root(): string
{
    $root = sys_get_temp_dir() . '/fl-spv-' . bin2hex(random_bytes(6));
    mkdir($root, 0775, true);

    return $root;
}

it('renders a draft with its labels as placeholders, and its notes', function () {
    $root = fl_spv_root();
    $result = fl_spv($root)->render(fl_sd_fixture('list'), []);

    expect(substr_count($result['html'], 'Plan name</p>'))->toBe(3)
        ->and($result['html'])->toContain('data-fl-node="plans"')
        ->and($result['notes'])->toBeArray();
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-spv-');
});

it('renders an edited draft at once, writing only into its scratch folder', function () {
    $root = fl_spv_root();
    $document = fl_sd_fixture('texts');
    $document['root']['children'][] = ['id' => 'extra', 'kind' => 'text', 'tag' => 'p', 'label' => 'A new line'];
    $result = fl_spv($root)->render($document, []);
    $written = array_map(static fn (string $path): string => substr($path, strlen($root) + 1), glob("{$root}/*/_fl/text-kinds/component.php") ?: []);

    expect($result['html'])->toContain('A new line</p>')
        ->and($written)->toHaveCount(1);
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-spv-');
});

it('keys each draft\'s folder by its files, so another draft gets another folder and the same draft the same', function () {
    $root = fl_spv_root();
    $preview = fl_spv($root);
    $first = $preview->folder(StructureDocument::read(fl_sd_fixture('texts')));
    $edited = fl_sd_fixture('texts');
    $edited['root']['children'][0]['tag'] = 'h3';

    expect($preview->folder(StructureDocument::read(fl_sd_fixture('texts'))))->toBe($first)
        ->and($preview->folder(StructureDocument::read($edited)))->not->toBe($first)
        ->and(basename($first))->toBe('text-kinds');
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-spv-');
});

it('refuses an invalid draft with its code, writing nothing', function () {
    $root = fl_spv_root();
    $document = fl_sd_fixture('texts');
    $document['root']['children'][0]['kind'] = 'embed';

    expect(fn () => fl_spv($root)->render($document, []))->toThrow(StructureException::class)
        ->and(glob("{$root}/*") ?: [])->toBe([]);
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-spv-');
});

it('removes draft folders older than a day, keeping newer ones and anything that is no draft folder', function () {
    $root = fl_spv_root();
    $old = sha1('old');
    $recent = sha1('recent');
    foreach ([$old, $recent, 'notes'] as $name) {
        mkdir("{$root}/{$name}/_fl/x", 0775, true);
    }
    touch("{$root}/{$old}", time() - 2 * 86400);
    touch("{$root}/notes", time() - 2 * 86400);
    fl_spv($root)->render(fl_sd_fixture('blank'), []);

    expect(is_dir("{$root}/{$old}"))->toBeFalse()
        ->and(is_dir("{$root}/{$recent}"))->toBeTrue()
        ->and(is_dir("{$root}/notes"))->toBeTrue();
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-spv-');
});

it('keeps only the newest draft folders, however recent the others are', function () {
    $root = fl_spv_root();
    foreach (range(1, 25) as $n) {
        mkdir("{$root}/" . sha1("draft {$n}") . '/_fl/x', 0775, true);
        touch("{$root}/" . sha1("draft {$n}"), time() - 3600 + $n);
    }
    fl_spv($root)->render(fl_sd_fixture('blank'), []);
    $left = array_values(array_filter(scandir($root) ?: [], static fn (string $name): bool => preg_match('/^[0-9a-f]{40}$/D', $name) === 1));

    // The newest KEEP, and the one in use.
    expect($left)->toHaveCount(StructurePreview::KEEP + 1)
        ->and(in_array(sha1('draft 25'), $left, true))->toBeTrue()
        ->and(in_array(sha1('draft 1'), $left, true))->toBeFalse();
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-spv-');
});

it('never follows a link named like a draft folder', function () {
    $root = fl_spv_root();
    $target = "{$root}/kept";
    mkdir($target);
    file_put_contents("{$target}/precious.txt", 'kept');
    touch($target, time() - 2 * 86400);
    $link = "{$root}/" . sha1('a link');
    symlink($target, $link);
    fl_spv($root)->render(fl_sd_fixture('blank'), []);

    expect(is_file("{$target}/precious.txt"))->toBeTrue()
        ->and(is_link($link))->toBeTrue();
    unlink($link);
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-spv-');
});
