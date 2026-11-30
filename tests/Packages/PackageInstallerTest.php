<?php

use celo4ever\fieldslibrary\packages\PackageInstaller;

// Which path a site package's migration takes (src/packages/PackageInstaller.php): on production, where admin changes
// are off, it writes no Project Config, even while `craft up` runs its content migrations with Craft's readOnly flag
// lifted (MigrateController lifts it while YAML changes are pending and never restores it).

it('writes no Project Config where admin changes are off, whatever Craft\'s readOnly flag reads', function () {
    expect(PackageInstaller::readOnlyFor(false, false))->toBeTrue()
        ->and(PackageInstaller::readOnlyFor(false, true))->toBeTrue();
});

it('writes no Project Config where Craft marks it read-only, and writes it in development', function () {
    expect(PackageInstaller::readOnlyFor(true, true))->toBeTrue()
        ->and(PackageInstaller::readOnlyFor(true, false))->toBeFalse();
});
