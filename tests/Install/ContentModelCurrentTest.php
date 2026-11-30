<?php

// The bundled content model is generated from this site's config/project (scripts/build-content-model.php);
// it must match it byte for byte, as schemas/controls.json does (P5 verifier defect 1).
it('ships a content model that matches the reference site', function () {
    $root = dirname(__DIR__, 2);
    if (!is_dir(dirname($root, 2) . '/config/project')) {
        $this->markTestSkipped('No reference site around the plugin.');
    }
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/scripts/build-content-model.php') . ' --check 2>&1', $output, $status);

    expect($status)->toBe(0, implode("\n", $output));
});
