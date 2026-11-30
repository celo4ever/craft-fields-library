<?php

require_once __DIR__ . '/Support/public-surface.php';

// The public surface (docs/guide/reference/compatibility.md): every class under src/ is public, on one list, or
// marked @internal, so a site's developer knows what may change in a minor version.

it('marks every class under src/ but the public ones @internal', function () {
    $unmarked = [];
    foreach (fl_compat_declared() as $class => $path) {
        if (!in_array($class, FL_PUBLIC_CLASSES, true) && !fl_compat_is_internal($path)) {
            $unmarked[] = $class;
        }
    }

    expect($unmarked)->toBe([]);
});

it('lists public classes that exist and are not marked @internal', function () {
    $declared = fl_compat_declared();
    foreach (FL_PUBLIC_CLASSES as $class) {
        expect($declared)->toHaveKey($class)
            ->and(fl_compat_is_internal($declared[$class]))->toBeFalse($class);
    }
});
