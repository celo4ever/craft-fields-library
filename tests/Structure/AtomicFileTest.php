<?php

use celo4ever\fieldslibrary\packages\structure\AtomicFile;

// How Structure mode writes a package file (docs/specs/STRUCTURE-MODE.md §4.5): beside its target, then renamed over it,
// so a failed write never leaves the target truncated; a PHP file is dropped from OPcache, so the same request reads
// what was written; a failed write leaves no file of its own behind.

require_once __DIR__ . '/support.php';

it('writes a file whole, renamed over its target, and drops a PHP file from OPcache', function () {
    $root = fl_st_root();
    $invalidated = [];
    $record = static function (string $path) use (&$invalidated): void {
        $invalidated[] = basename($path);
    };
    file_put_contents("{$root}/component.php", "<?php return ['old' => true];\n");

    expect(AtomicFile::write("{$root}/component.php", "<?php return [];\n", $record))->toBeTrue()
        ->and(AtomicFile::write("{$root}/structure.json", "{}\n", $record))->toBeTrue()
        ->and((string) file_get_contents("{$root}/component.php"))->toBe("<?php return [];\n")
        ->and($invalidated)->toBe(['component.php'])
        ->and(glob("{$root}/*.fl-tmp-*") ?: [])->toBe([]);
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('answers false and leaves the target and no file of its own when it cannot write', function () {
    $root = fl_st_root();
    file_put_contents("{$root}/kept.json", "{\"kept\":true}\n");
    mkdir("{$root}/kept.json.dir");

    expect(AtomicFile::write("{$root}/missing/structure.json", "{}\n"))->toBeFalse()
        ->and(AtomicFile::write("{$root}/kept.json.dir", "{}\n"))->toBeFalse()
        ->and((string) file_get_contents("{$root}/kept.json"))->toBe("{\"kept\":true}\n")
        ->and(glob("{$root}/*.fl-tmp-*") ?: [])->toBe([]);
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});
