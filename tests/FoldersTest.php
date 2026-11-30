<?php

use celo4ever\fieldslibrary\helpers\Folders;

// Whether a folder the plugin writes into can be written (helpers\Folders), as figma/doctor asks it of the components
// and migrations folders: a missing one counts when the plugin can create it, as it does before writing.

// Pre:  none
// Post: returns a new, empty, writable temporary directory
function fl_fo_root(): string
{
    $root = sys_get_temp_dir() . '/fl-folders-' . bin2hex(random_bytes(4));
    mkdir($root);

    return $root;
}

it('counts a folder that exists and can be written', function () {
    $root = fl_fo_root();

    expect(Folders::writable($root))->toBeTrue();

    rmdir($root);
});

it('counts a missing folder whose parent can be written, since the plugin creates it', function () {
    $root = fl_fo_root();

    expect(Folders::writable("{$root}/migrations"))->toBeTrue();

    rmdir($root);
});

it('counts a missing folder several levels below a folder that can be written', function () {
    $root = fl_fo_root();

    expect(Folders::writable("{$root}/fields-library/components"))->toBeTrue();

    rmdir($root);
});

it('does not count a missing folder whose nearest existing parent cannot be written', function () {
    $root = fl_fo_root();
    chmod($root, 0555);

    expect(Folders::writable("{$root}/fields-library/components"))->toBeFalse();

    chmod($root, 0775);
    rmdir($root);
});

it('does not count a folder that exists and cannot be written', function () {
    $root = fl_fo_root();
    chmod($root, 0555);

    expect(Folders::writable($root))->toBeFalse();

    chmod($root, 0775);
    rmdir($root);
});
