<?php

// The editor's parity fixtures (resources/editor/tests/core/fixtures, and the Brand page's in tests/brand/fixtures) are
// what PHP gives for the shipped presets, the synthetic cases and three Brands; the editor's tests compare its compiler,
// canonical form and Brand CSS with them, so a stale
// fixture would let the two drift apart unseen. Each must match its script's output byte for byte, as
// schemas/controls.json does.

// Pre:  $script is a scripts/ file taking <plugin root> <out file>
// Post: returns [exit status, output, what it wrote]; the temp file is removed
function fl_ef_generate(string $script): array
{
    $root = dirname(__DIR__, 2);
    $out = tempnam(sys_get_temp_dir(), 'fl-ef-');
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("{$root}/scripts/{$script}") . ' ' . escapeshellarg($root) . ' ' . escapeshellarg($out) . ' 2>&1', $output, $status);
    $written = (string) file_get_contents($out);
    unlink($out);

    return [$status, implode("\n", $output), $written];
}

describe('each editor parity fixture', function () {
    it('is current: the committed fixture is what its script writes', function (string $script, string $fixture) {
        [$status, $output, $written] = fl_ef_generate($script);

        expect($status)->toBe(0, $output)
            ->and($written)->toBe(file_get_contents(dirname(__DIR__, 2) . "/resources/editor/tests/{$fixture}"), "Run php scripts/{$script} . resources/editor/tests/{$fixture}");
    })->with([
        'node classes' => ['build-editor-fixtures-node-classes.php', 'core/fixtures/node-classes.json'],
        'canonical presets' => ['build-editor-fixtures-canonical.php', 'core/fixtures/canonical-presets.json'],
        'brands' => ['build-editor-fixtures-brand.php', 'brand/fixtures/brand-v2.json'],
    ]);
});
