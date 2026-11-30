<?php

use celo4ever\fieldslibrary\packages\MigrationWriter;
use celo4ever\fieldslibrary\packages\SampleAssets;

// A removed package's sample images on every environment (launch decision 15): removing a package deletes its sample
// assets where it runs, and writes a content migration that deletes them, by their stable uids, wherever it runs next.

// Pre:  none
// Post: returns a new empty directory under the system's temporary one
function fl_rm_dir(): string
{
    $dir = sys_get_temp_dir() . '/fl-removal-' . bin2hex(random_bytes(4));
    mkdir($dir, 0777, true);

    return $dir;
}

it('names each sample image of a package by its stable uid, and none without samples', function () {
    $dir = fl_rm_dir();
    mkdir("{$dir}/samples");
    touch("{$dir}/samples/heroImage.png");
    touch("{$dir}/samples/logo.svg");

    expect(SampleAssets::uids('home-hero', $dir))->toBe([SampleAssets::uid('home-hero', 'heroImage'), SampleAssets::uid('home-hero', 'logo')])
        ->and(SampleAssets::uids('home-hero', fl_rm_dir()))->toBe([]);
});

it('writes a removal migration holding the uids, which lints and which the package\'s own migrations leave out', function () {
    $dir = fl_rm_dir();
    $uids = [SampleAssets::uid('home-hero', 'heroImage')];

    $file = MigrationWriter::removal($dir, 'home-hero', $uids, new DateTimeImmutable('2026-11-27 10:20:30'));
    $source = (string) file_get_contents("{$dir}/{$file}");
    exec('php -l ' . escapeshellarg("{$dir}/{$file}") . ' 2>&1', $lint, $code);

    expect($file)->toBe('m261127_102030_fl_remove_home_hero.php')
        ->and($source)->toContain("'{$uids[0]}'")
        ->and($source)->toContain('SampleAssets::deleteUids(')
        ->and($code)->toBe(0)
        ->and(MigrationWriter::files($dir, 'home-hero'))->toBe([])
        ->and(MigrationWriter::removal($dir, 'home-hero', [], new DateTimeImmutable()))->toBeNull();
});

it('refuses to write a value that is no uid into a migration', function () {
    MigrationWriter::removal(fl_rm_dir(), 'home-hero', ["x'); exit; //"], new DateTimeImmutable());
})->throws(InvalidArgumentException::class);
