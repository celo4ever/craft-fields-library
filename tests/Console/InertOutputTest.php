<?php

use celo4ever\fieldslibrary\console\TerminalText;

// A console command shows the text a person or a Figma editor wrote as text (SECURITY-REVIEW-2026-11.md F6): every
// control character but the line feed and the tab, DEL and C1 reach the terminal as U+FFFD, so stored text cannot
// move the cursor, rewrite or conceal a report's lines, add a link or write the clipboard. The command's own colours
// stay.

const FL_IO_PAYLOAD = "Spacing.\x1B[1A\x1B[2K\r  problems: 0 open\x1B]8;;https://dummy.invalid/\x1B\\click\x07\x1B[8m \u{009B}2K \u{009D}52;c;eA==\u{009C}\tend";

// Pre:  $colour asks the child to colour its output
// Post: returns [stdout, stderr] of tests/Console/Support/inert-child.php given FL_IO_PAYLOAD
function fl_io_run(bool $colour): array
{
    $process = proc_open([PHP_BINARY, __DIR__ . '/Support/inert-child.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['FL_COLOR' => $colour ? '1' : '0', 'PATH' => getenv('PATH')]);
    fwrite($pipes[0], FL_IO_PAYLOAD);
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    proc_close($process);

    return [$out, $err];
}

describe('the console exit', function () {
    it('turns every control character but the line feed and the tab, DEL and C1 into U+FFFD', function () {
        expect(TerminalText::inert("a\x00b\x1Bc\rd\x7Fe\u{0085}f\u{009B}g\nh\ti"))->toBe("a\u{FFFD}b\u{FFFD}c\u{FFFD}d\u{FFFD}e\u{FFFD}f\u{FFFD}g\nh\ti");
    });

    it('writes stored text through stdout, stderr, confirm and note with no control byte of its own', function () {
        [$out, $err] = fl_io_run(false);

        expect($out)->toContain('out: Spacing.')
            ->and($out)->toContain('ask: Spacing.')
            ->and($out)->toContain('note: Spacing.')
            ->and($err)->toContain('err: Spacing.')
            ->and(preg_match('/[\x00-\x08\x0B-\x1F\x7F]|\xC2[\x80-\x9F]/', $out . $err))->toBe(0);
    });

    it('keeps the command\'s own colours', function () {
        [$out] = fl_io_run(true);
        $withoutColour = preg_replace('/\x1B\[[0-9;]*m/', '', $out);

        expect($out)->toContain("\x1B[32m")
            ->and(preg_match('/[\x00-\x08\x0B-\x1F\x7F]|\xC2[\x80-\x9F]/', (string) $withoutColour))->toBe(0);
    });

    it('is the output of every console command but the connector\'s, which speaks JSON-RPC', function () {
        foreach (glob(dirname(__DIR__, 2) . '/src/console/controllers/*Controller.php') ?: [] as $file) {
            $source = (string) file_get_contents($file);
            $uses = str_contains($source, "\n    use InertOutput;\n");
            expect($uses)->toBe(basename($file) !== 'McpController.php', basename($file));
        }
    });
});
