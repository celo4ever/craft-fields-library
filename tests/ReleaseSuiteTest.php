<?php

// The release suite refuses a Mac on battery or in Low Power Mode, which slow it enough to miss its timeouts (1.9.4's
// first gate), and writes the host's power and load to its run's host.log at the start and the end, however the run
// ends. Each case runs tests/e2e/scripts/release-suite.sh in a tree of its own under the system's temporary folder: a
// plugin repository with the script, a reset that fails and an empty engines.json; a site whose plugin is a clone of it;
// and a PATH of only the commands the script runs up to its reset, so no case reaches a real site, ddev or docker.

const FL_RS_COMMANDS = ['bash', 'dirname', 'git', 'python3', 'awk', 'date', 'mkdir', 'uptime', 'sed'];

// Pre:  $command is a list of arguments; $env the whole environment, or null for this process's
// Post: returns [exit code, stdout, stderr] of $command run in $cwd
function fl_rs_run(array $command, string $cwd, ?array $env = null): array
{
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, $env);
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);

    return [proc_close($process), $out, $err];
}

// Pre:  $path is the tree fl_rs_tree() made, or a file or link inside it
// Post: $path no longer exists; a link is removed, never followed
function fl_rs_remove(string $path): void
{
    if (is_dir($path) && !is_link($path)) {
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
            fl_rs_remove("{$path}/{$entry}");
        }
        rmdir($path);
    } elseif (file_exists($path) || is_link($path)) {
        unlink($path);
    }
}

// Pre:  $power is pmset's power source ('AC Power', 'Battery Power'), or null for a host without pmset; $lowPower
//       is its lowpowermode
// Post: returns the tree's paths (root, plugin, site, sites, bin) and the plugin's commit (sha): the plugin a git
//       repository at one commit holding release-suite.sh, a reset-fixture-site.sh that exits 1 and engines.json with
//       no spec file; the site its clone with the vendor link and a DDEV name; bin the PATH, with a pmset stub that
//       prints $power and $lowPower unless $power is null
function fl_rs_tree(?string $power, int $lowPower = 0): array
{
    $root = sys_get_temp_dir() . '/fl-release-suite-' . bin2hex(random_bytes(6));
    $plugin = "{$root}/plugin";
    $site = "{$root}/site";
    $bin = "{$root}/bin";
    mkdir("{$plugin}/tests/e2e/scripts", 0777, true);
    mkdir("{$site}/plugins", 0777, true);
    mkdir("{$site}/vendor/celo4ever", 0777, true);
    mkdir("{$site}/.ddev", 0777, true);
    mkdir("{$root}/sites");
    mkdir($bin);

    copy(__DIR__ . '/e2e/scripts/release-suite.sh', "{$plugin}/tests/e2e/scripts/release-suite.sh");
    file_put_contents("{$plugin}/tests/e2e/scripts/reset-fixture-site.sh", "#!/usr/bin/env bash\necho 'the reset fails' >&2\nexit 1\n");
    chmod("{$plugin}/tests/e2e/scripts/reset-fixture-site.sh", 0755);
    file_put_contents("{$plugin}/tests/e2e/engines.json", "{\"crossEngine\": []}\n");
    $git = ['git', '-c', 'user.name=Release Suite Test', '-c', 'user.email=test@example.invalid', '-c', 'core.hooksPath=/dev/null', '-c', 'commit.gpgsign=false'];
    foreach ([['init', '-q'], ['add', '-A'], ['commit', '-q', '-m', 'the suite under test']] as $step) {
        [$code, , $err] = fl_rs_run([...$git, ...$step], $plugin);
        expect($code)->toBe(0, $err);
    }
    [, $sha] = fl_rs_run(['git', 'rev-parse', 'HEAD'], $plugin);
    [$code, , $err] = fl_rs_run(['git', 'clone', '-q', $plugin, "{$site}/plugins/fields-library"], $root);
    expect($code)->toBe(0, $err);
    symlink("{$site}/plugins/fields-library", "{$site}/vendor/celo4ever/craft-fields-library");
    file_put_contents("{$site}/.ddev/config.yaml", "name: fake\n");

    foreach (FL_RS_COMMANDS as $command) {
        [$code, $path] = fl_rs_run(['/bin/sh', '-c', 'command -v ' . $command], $root);
        expect($code)->toBe(0, "{$command} is not on this host's PATH");
        symlink(trim($path), "{$bin}/{$command}");
    }
    if ($power !== null) {
        file_put_contents("{$bin}/pmset", "#!/bin/sh\ncase \"\$*\" in\n  '-g batt') echo \"Now drawing from '{$power}'\"; echo ' -InternalBattery-0 (id=1)\t97%; charging; present: true' ;;\n  '-g') echo 'System-wide power settings:'; echo ' lowpowermode         {$lowPower}' ;;\nesac\n");
        chmod("{$bin}/pmset", 0755);
    }

    return ['root' => $root, 'plugin' => $plugin, 'site' => $site, 'sites' => "{$root}/sites", 'bin' => $bin, 'sha' => trim($sha)];
}

// Pre:  $tree is fl_rs_tree()'s
// Post: returns [exit code, stderr] of the tree's release-suite.sh, run by the tree's bash with only the tree's PATH
function fl_rs_suite(array $tree): array
{
    [$code, , $err] = fl_rs_run(["{$tree['bin']}/bash", "{$tree['plugin']}/tests/e2e/scripts/release-suite.sh"], $tree['root'], [
        'PATH' => $tree['bin'],
        'HOME' => $tree['root'],
        'FL_E2E_SITE_ROOT' => $tree['site'],
        'FL_TEST_SITES_ROOT' => $tree['sites'],
    ]);

    return [$code, $err];
}

// Pre:  $tree is fl_rs_tree()'s, its suite run
// Post: returns the lines of each run folder's host.log, by folder
function fl_rs_host_logs(array $tree): array
{
    $logs = [];
    foreach (glob("{$tree['sites']}/browser-{$tree['sha']}/*-gate") ?: [] as $run) {
        $logs[basename($run)] = is_file("{$run}/host.log") ? file("{$run}/host.log", FILE_IGNORE_NEW_LINES) : [];
    }

    return $logs;
}

afterEach(function () {
    if (isset($this->tree)) {
        fl_rs_remove($this->tree['root']);
    }
});

it('refuses a Mac on battery before anything else, and makes no run folder', function () {
    $this->tree = fl_rs_tree('Battery Power');

    [$code, $err] = fl_rs_suite($this->tree);

    expect($code)->toBe(75, $err)
        ->and($err)->toContain('The Mac is on battery: plug it in.')
        ->and(array_diff(scandir($this->tree['sites']) ?: [], ['.', '..']))->toBe([]);
});

it('refuses a Mac in Low Power Mode, and makes no run folder', function () {
    $this->tree = fl_rs_tree('AC Power', 1);

    [$code, $err] = fl_rs_suite($this->tree);

    expect($code)->toBe(75, $err)
        ->and($err)->toContain('Low Power Mode is on: turn it off')
        ->and(array_diff(scandir($this->tree['sites']) ?: [], ['.', '..']))->toBe([]);
});

it('runs on mains with Low Power Mode off, and logs the host at the start and at the end of a run whose reset fails', function () {
    $this->tree = fl_rs_tree('AC Power', 0);

    [$code, $err] = fl_rs_suite($this->tree);
    $logs = fl_rs_host_logs($this->tree);

    expect($code)->toBe(70, $err)
        ->and($err)->toContain('The reset failed')
        ->and($logs)->toHaveCount(1);
    $lines = array_values($logs)[0];
    expect($lines)->toHaveCount(2)
        ->and($lines[0])->toMatch('/^start \d{4}-\d\d-\d\dT\d\d:\d\d:\d\d power: AC Power, lowpowermode 0, load \d/')
        ->and($lines[1])->toMatch('/^end \d{4}-\d\d-\d\dT\d\d:\d\d:\d\d power: AC Power, lowpowermode 0, load \d/');
});

it('runs where pmset is missing, its power unknown in the host log', function () {
    $this->tree = fl_rs_tree(null);

    [$code, $err] = fl_rs_suite($this->tree);
    $logs = fl_rs_host_logs($this->tree);

    expect($code)->toBe(70, $err)
        ->and($logs)->toHaveCount(1);
    $lines = array_values($logs)[0];
    expect($lines)->toHaveCount(2)
        ->and($lines[0])->toStartWith('start ')->toContain('power: unknown, lowpowermode unknown, load ')
        ->and($lines[1])->toStartWith('end ')->toContain('power: unknown, lowpowermode unknown, load ');
});
