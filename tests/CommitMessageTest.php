<?php

// The commit-msg hook (.githooks/commit-msg), which git runs on every commit and CI's Commits job on every pull
// request's: a public message carries no attribution trailer and no private roadmap card number. Each case writes a
// message to a temporary file and runs the hook on it with sh, as git and the job do.

// Pre:  $message is the whole text of a commit message file
// Post: returns the hook's exit code and what it wrote to stderr; the file is gone
function fl_cm_hook(string $message): array
{
    $file = (string) tempnam(sys_get_temp_dir(), 'fl-commit-msg-');
    file_put_contents($file, $message);
    $hook = dirname(__DIR__) . '/.githooks/commit-msg';
    $process = proc_open(['sh', $hook, $file], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    $code = proc_close($process);
    unlink($file);

    return [$code, $err];
}

it('refuses a number written the way the roadmap names its cards', function (string $message, string $number) {
    [$code, $err] = fl_cm_hook($message);

    expect($code)->toBe(1)->and($err)->toContain($number);
})->with([
    'bare, mid-sentence' => ["The card link #123 gives each card one link\n", '#123'],
    'in brackets, possessive' => ["Its proof (#456's run) is green\n", '#456'],
    'after a word that is no kind' => ["As roadmap #789 asked\n", '#789'],
    'a list' => ["Two cards (#12, #34)\n", '#34'],
    'the second of a pair whose first is declared' => ["PR #12 and #345\n", '#345'],
    'a keyword inside a longer word' => ["A suffix #12 is no closing keyword\n", '#12'],
    'a digits-only colour of three' => ["From #333 to #444\n", '#444'],
    'a line that starts with it' => ["Subject\n\n#123 starts this paragraph\n", '#123'],
    'in the body' => ["Subject\n\nThe body names #99.\n", '#99'],
]);

it('passes a declared number, a colour, another repository\'s reference and git\'s own lines', function (string $message) {
    expect(fl_cm_hook($message))->toBe([0, '']);
})->with([
    'a pull request' => ["See PR #412\n"],
    'pull requests, any case' => ["Pull Request #7 and PRs #12\n"],
    'an issue' => ["issue #12\n"],
    'closing keywords, any case' => ["Fixes #412, closes #7, Resolved: #99, fix #8, CLOSED #10\n"],
    'a URL' => ["https://github.com/celo4ever/craft-fields-library/pull/412#issuecomment-123\n"],
    'hex colours' => ["#1199ff, #0e12f1, #092c4c, #051b1d, #10162b and #1af\n"],
    'a digits-only colour in full' => ["#333333 and #33333380\n"],
    'one or four digits' => ["<id>#2, #1 and upstream's (#4523)\n"],
    'another repository' => ["twigphp/Twig#45 and yiisoft/yii2#2023\n"],
    'an HTML entity' => ["It&#39;s quoted\n"],
    'git\'s comment lines' => ["Subject\n\n# On branch main\n#\tmodified: #12.json\n#\n"],
    'a verbose commit\'s diff' => [
        "Subject\n# ------------------------ >8 ------------------------\n+  color: #333;\n",
    ],
]);

it('refuses an attribution trailer, as before', function (string $message) {
    [$code, $err] = fl_cm_hook($message);

    expect($code)->toBe(1)->and($err)->toContain('attribution trailer');
})->with([
    'a co-author' => ["Subject\n\nCo-Authored-By: Someone <someone@example.test>\n"],
    'a tool\'s line' => ["Subject\n\nGenerated with [Claude Code](https://example.test)\n"],
]);
