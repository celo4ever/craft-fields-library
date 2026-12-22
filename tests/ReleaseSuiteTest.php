<?php

// The release suite refuses a Mac on battery or in Low Power Mode, which slow it enough to miss its timeouts (1.9.4's
// first gate), and writes the host's power and load to its run's host.log at the start and the end, however the run
// ends, sampling the load and the fixture's PHP-FPM workers every 5 s between; and each of its Playwright steps writes
// its output to a folder of its run's, outside the site's synced tree; its summary lists every navigation a run retried
// after the host's network changed, from the specs' reports and the global setup's log, beside the address, interface
// and default-route changes route's monitor logged while the run lasted.
// Each case runs tests/e2e/scripts/release-suite.sh in a tree of its own under the system's temporary folder: a plugin
// repository with the script, stubs of the reset, the seed and db.sh, two read specs, a write spec and the performance
// spec, engines.json listing the first read one and alone.json the other; a site whose plugin is a clone of it; and a
// PATH of only the commands the script runs, with stubs of pmset, of route, which prints two dated messages and waits,
// of docker, which prints one idle worker, and of npx, which records each step's output folder and its arguments and
// gives the report and the log the case left for it under reports/, else a report of no test, so no case reaches a
// real site, a browser, ddev or docker.

const FL_RS_COMMANDS = ['bash', 'dirname', 'git', 'python3', 'awk', 'date', 'mkdir', 'uptime', 'sed', 'ls', 'grep', 'tr', 'sleep', 'cat'];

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
//       is its lowpowermode; $resets says whether the reset succeeds; $declaredFixtures, when given, is the notes'
//       fixtures tree fixture.json declares in place of the pinned commit's own; $siteSchema is the plugin schema the
//       site's Project Config expects
// Post: returns the tree's paths (root, plugin, site, sites, bin, outputs, reports, notes), the plugin's commit (sha),
//       the site's and the notes' (siteSha, notesSha) and the closure that commits a folder (commit): the site a git
//       repository at one commit (a DDEV name and a Project Config expecting $siteSchema), the notes one at one commit (a fixture and a
//       record), the plugin a git repository at one commit holding release-suite.sh, a BaseFields.php of schema 2.28.0,
//       fixture.json pinning both, a
//       reset-fixture-site.sh that exits 0 when $resets else 1, a seed that exits 0, a db.sh that appends its
//       FL_E2E_SITE_ROOT and argument to db-calls, specs S-read, S-alone, S-write-thing and P-performance, engines.json
//       listing S-read and alone.json S-alone; the site's plugin its clone, with the notes cloned in its docs/internal and the vendor link;
//       bin the PATH, with a pmset stub that prints $power and $lowPower unless $power is null, a route stub unless
//       $route is false, which answers `-n monitor` with an address removed from en0 at 18:17:02 and a host route
//       deleted at 18:17:03 and then sleeps until killed, a docker stub that prints one idle PHP-FPM worker, and an npx
//       stub that appends FL_E2E_OUTPUT to outputs and the step's name and arguments to calls, writes
//       reports/<step>.json as the step's report, else a report of no test, and prints reports/<step>.log when there is
//       one
function fl_rs_tree(?string $power, int $lowPower = 0, bool $resets = false, bool $route = true, ?string $declaredFixtures = null, string $siteSchema = '2.28.0'): array
{
    $root = sys_get_temp_dir() . '/fl-release-suite-' . bin2hex(random_bytes(6));
    $plugin = "{$root}/plugin";
    $site = "{$root}/site";
    $bin = "{$root}/bin";
    mkdir("{$plugin}/tests/e2e/scripts", 0777, true);
    mkdir("{$plugin}/tests/e2e/specs");
    mkdir("{$plugin}/src");
    file_put_contents("{$plugin}/src/BaseFields.php", "<?php\nclass BaseFields\n{\n    public string \$schemaVersion = '2.28.0';\n}\n");
    mkdir("{$site}/plugins", 0777, true);
    mkdir("{$site}/vendor/celo4ever", 0777, true);
    mkdir("{$site}/.ddev", 0777, true);
    mkdir("{$root}/sites");
    mkdir($bin);

    copy(__DIR__ . '/e2e/scripts/release-suite.sh', "{$plugin}/tests/e2e/scripts/release-suite.sh");
    $scripts = [
        'reset-fixture-site.sh' => $resets ? "exit 0\n" : "echo 'the reset fails' >&2\nexit 1\n",
        'seed-fixture-site.sh' => "exit 0\n",
        'db.sh' => "echo \"\$FL_E2E_SITE_ROOT \$1\" >> '{$root}/db-calls'\n",
    ];
    foreach ($scripts as $name => $body) {
        file_put_contents("{$plugin}/tests/e2e/scripts/{$name}", "#!/usr/bin/env bash\n{$body}");
        chmod("{$plugin}/tests/e2e/scripts/{$name}", 0755);
    }
    foreach (['S-read.spec.ts', 'S-alone.spec.ts', 'S-write-thing.spec.ts', 'P-performance.spec.ts'] as $spec) {
        file_put_contents("{$plugin}/tests/e2e/specs/{$spec}", "// a stub: npx is stubbed\n");
    }
    file_put_contents("{$plugin}/tests/e2e/engines.json", "{\"crossEngine\": [{\"file\": \"S-read.spec.ts\"}]}\n");
    file_put_contents("{$plugin}/tests/e2e/alone.json", "{\"alone\": [{\"file\": \"S-alone.spec.ts\"}]}\n");
    $git = ['git', '-c', 'user.name=Release Suite Test', '-c', 'user.email=test@example.invalid', '-c', 'core.hooksPath=/dev/null', '-c', 'commit.gpgsign=false'];
    $commit = function (string $dir, string $message) use ($git): string {
        foreach ([['add', '-A'], ['commit', '-q', '-m', $message]] as $step) {
            [$code, , $err] = fl_rs_run([...$git, ...$step], $dir);
            expect($code)->toBe(0, $err);
        }

        return trim(fl_rs_run(['git', 'rev-parse', 'HEAD'], $dir)[1]);
    };
    // The site and the notes the plugin's fixture.json pins: a site commit with a DDEV name and a Project Config, and a
    // notes commit with a fixture and a record.
    mkdir("{$site}/config/project", 0777, true);
    file_put_contents("{$site}/.ddev/config.yaml", "name: fake\n");
    file_put_contents("{$site}/config/project/project.yaml", "dateModified: 1\nplugins:\n  ckeditor:\n    schemaVersion: 4.0.0\n  fields-library:\n    enabled: true\n    schemaVersion: {$siteSchema}\n    settings: {  }\nsystem:\n  schemaVersion: 5.12.0\n");
    file_put_contents("{$site}/.gitignore", "/plugins/\n/vendor/\n");
    fl_rs_run([...$git, 'init', '-q'], $site);
    $siteSha = $commit($site, 'the fixture site');
    $notesOrigin = "{$root}/notes";
    mkdir("{$notesOrigin}/fixtures/figma", 0777, true);
    mkdir("{$notesOrigin}/records");
    file_put_contents("{$notesOrigin}/fixtures/figma/area.json", "{}\n");
    file_put_contents("{$notesOrigin}/records/ROADMAP.md", "the roadmap\n");
    fl_rs_run([...$git, 'init', '-q'], $notesOrigin);
    $notesSha = $commit($notesOrigin, 'the notes');
    $fixturesTree = trim(fl_rs_run(['git', 'rev-parse', 'HEAD:fixtures'], $notesOrigin)[1]);
    file_put_contents("{$plugin}/tests/e2e/fixture.json", json_encode(['site' => $siteSha, 'notes' => ['commit' => $notesSha, 'fixtures' => $declaredFixtures ?? $fixturesTree]]) . "\n");
    file_put_contents("{$plugin}/.gitignore", "/docs/internal/\n");
    fl_rs_run([...$git, 'init', '-q'], $plugin);
    $commit($plugin, 'the suite under test');
    [, $sha] = fl_rs_run(['git', 'rev-parse', 'HEAD'], $plugin);
    [$code, , $err] = fl_rs_run(['git', 'clone', '-q', $plugin, "{$site}/plugins/fields-library"], $root);
    expect($code)->toBe(0, $err);
    symlink("{$site}/plugins/fields-library", "{$site}/vendor/celo4ever/craft-fields-library");
    [$code, , $err] = fl_rs_run(['git', 'clone', '-q', $notesOrigin, "{$site}/plugins/fields-library/docs/internal"], $root);
    expect($code)->toBe(0, $err);

    foreach (FL_RS_COMMANDS as $command) {
        [$code, $path] = fl_rs_run(['/bin/sh', '-c', 'command -v ' . $command], $root);
        expect($code)->toBe(0, "{$command} is not on this host's PATH");
        symlink(trim($path), "{$bin}/{$command}");
    }
    if ($power !== null) {
        file_put_contents("{$bin}/pmset", "#!/bin/sh\ncase \"\$*\" in\n  '-g batt') echo \"Now drawing from '{$power}'\"; echo ' -InternalBattery-0 (id=1)\t97%; charging; present: true' ;;\n  '-g') echo 'System-wide power settings:'; echo ' lowpowermode         {$lowPower}' ;;\nesac\n");
        chmod("{$bin}/pmset", 0755);
    }
    if ($route) {
        file_put_contents("{$bin}/route", <<<SH
            #!/bin/sh
            [ "\$*" = '-n monitor' ] || exit 2
            printf '%s\n' '' 'got message of size 96 on Wed Dec 16 18:17:02 2026' 'RTM_DELADDR: address being removed from iface: len 96, metric 0, flags:<CLONING>' 'sockaddrs: <NETMASK,IFP,IFA>' ' ffff:ffff:ffff:ffff:: index: 11 en0:56.d.45.8c.ff.4b fdbc:b648:9763:4c38:1cac:2ec0:df8:75bb'
            printf '%s\n' '' 'got message of size 140 on Wed Dec 16 18:17:03 2026' 'RTM_DELETE: Delete Route: len 140, pid: 0, seq 0, errno 0, flags:<HOST,LOCAL,CONDEMNED>' 'sockaddrs: <DST,GATEWAY>' ' fdbc:b648:9763:4c38:1cac:2ec0:df8:75bb index: 11 56.d.45.8c.ff.4b'
            exec '{$bin}/sleep' 300

            SH);
        chmod("{$bin}/route", 0755);
    }
    file_put_contents("{$bin}/docker", "#!/bin/sh\necho '  PID STAT     ELAPSED     TIME WCHAN                    COMMAND'\necho '  101 S          00:10 00:00:01 skb_wait_for_more_packet php-fpm: pool www'\n");
    chmod("{$bin}/docker", 0755);
    mkdir("{$root}/reports");
    file_put_contents("{$bin}/npx", <<<SH
        #!/bin/sh
        echo "\$FL_E2E_OUTPUT" >> '{$root}/outputs'
        step="\${FL_E2E_OUTPUT##*/}"
        echo "\$step \$*" >> '{$root}/calls'
        if [ -f "{$root}/reports/\$step.json" ]; then cat "{$root}/reports/\$step.json"; else printf '{"suites": []}'; fi > "\$PLAYWRIGHT_JSON_OUTPUT_NAME"
        if [ -f "{$root}/reports/\$step.log" ]; then cat "{$root}/reports/\$step.log"; fi
        exit 0

        SH);
    chmod("{$bin}/npx", 0755);

    return ['root' => $root, 'plugin' => $plugin, 'site' => $site, 'sites' => "{$root}/sites", 'bin' => $bin, 'outputs' => "{$root}/outputs", 'reports' => "{$root}/reports", 'sha' => trim($sha),
        'notes' => "{$site}/plugins/fields-library/docs/internal", 'siteSha' => $siteSha, 'notesSha' => $notesSha, 'commit' => $commit];
}

// Pre:  $tree is fl_rs_tree()'s; $args are release-suite.sh's arguments
// Post: returns [exit code, stderr, stdout] of the tree's release-suite.sh, run by the tree's bash with only the tree's PATH
function fl_rs_suite(array $tree, array $args = []): array
{
    [$code, $out, $err] = fl_rs_run(["{$tree['bin']}/bash", "{$tree['plugin']}/tests/e2e/scripts/release-suite.sh", ...$args], $tree['root'], [
        'PATH' => $tree['bin'],
        'HOME' => $tree['root'],
        'FL_E2E_SITE_ROOT' => $tree['site'],
        'FL_TEST_SITES_ROOT' => $tree['sites'],
    ]);

    return [$code, $err, $out];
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

it('gives each Playwright step its own output folder in the run folder, outside the plugin and the site', function () {
    $this->tree = fl_rs_tree('AC Power', 0, true);

    [$code, $err] = fl_rs_suite($this->tree);
    $runs = glob("{$this->tree['sites']}/browser-{$this->tree['sha']}/*-gate") ?: [];

    expect($code)->toBe(0, $err)
        ->and($runs)->toHaveCount(1)
        ->and(file($this->tree['outputs'], FILE_IGNORE_NEW_LINES))->toBe(array_map(
            static fn (string $label): string => "{$runs[0]}/{$label}",
            ['read-chromium', 'alone-chromium', 'read-webkit', 'write-chromium', 'performance'],
        ))
        // db.sh restores the site FL_E2E_SITE_ROOT names, which it inherits from the suite's own environment.
        ->and(file("{$this->tree['root']}/db-calls", FILE_IGNORE_NEW_LINES))->toBe(["{$this->tree['site']} snapshot", "{$this->tree['site']} restore"]);
});

it('runs Chromium and WebKit, never Firefox: every spec in Chromium, engines.json\'s files in WebKit, and every spec in both with --full', function (array $args, string $mode, array $steps, array|string $webkit, string $summary) {
    $this->tree = fl_rs_tree('AC Power', 0, true);

    [$code, $err, $out] = fl_rs_suite($this->tree, $args);
    $runs = glob("{$this->tree['sites']}/browser-{$this->tree['sha']}/*-{$mode}") ?: [];
    $record = json_decode((string) @file_get_contents("{$this->tree['sites']}/browser-{$this->tree['sha']}.json"), true);

    expect($code)->toBe(0, $err)
        ->and($runs)->toHaveCount(1)
        ->and(file($this->tree['outputs'], FILE_IGNORE_NEW_LINES))->toBe(array_map(static fn (string $label): string => "{$runs[0]}/{$label}", $steps))
        ->and(array_keys($record['engines'] ?? []))->toBe(['chromium', 'webkit'])
        ->and($record['specs'] ?? null)->toBe(['chromium' => 'every spec', 'webkit' => $webkit])
        ->and($out)->toContain($summary)
        ->and(strtolower($out . $err))->not->toContain('firefox');
})->with([
    'the gate' => [[], 'gate', ['read-chromium', 'alone-chromium', 'read-webkit', 'write-chromium', 'performance'], ['S-read.spec.ts'], 'the gate run: Chromium every spec, WebKit the 1 spec files of engines.json'],
    'the full run' => [['--full'], 'full', ['read-chromium', 'alone-chromium', 'read-webkit', 'alone-webkit', 'write-chromium', 'write-webkit', 'performance'], 'every spec', 'the full run: Chromium every spec, WebKit every spec'],
]);

it('runs the read-only specs on 4 workers, then the ones alone.json lists on one, and the write specs and the budgets on one', function () {
    $this->tree = fl_rs_tree('AC Power', 0, true);

    [$code, $err] = fl_rs_suite($this->tree);

    expect($code)->toBe(0, $err)
        ->and(file("{$this->tree['root']}/calls", FILE_IGNORE_NEW_LINES))->toBe([
            'read-chromium playwright test --project=chromium --workers=4 specs/S-read.spec.ts --reporter=json',
            'alone-chromium playwright test --project=chromium --workers=1 specs/S-alone.spec.ts --reporter=json',
            'read-webkit playwright test --project=webkit --workers=4 specs/S-read.spec.ts --reporter=json',
            'write-chromium playwright test --project=chromium --workers=1 specs/S-write-thing.spec.ts --reporter=json',
            'performance playwright test --project=chromium --workers=1 specs/P-performance.spec.ts --reporter=json',
        ]);
});

it('refuses an alone.json that lists a write spec, and makes no run', function () {
    $this->tree = fl_rs_tree('AC Power', 0, true);
    file_put_contents("{$this->tree['plugin']}/tests/e2e/alone.json", "{\"alone\": [{\"file\": \"S-write-thing.spec.ts\"}]}\n");
    $sha = ($this->tree['commit'])($this->tree['plugin'], 'a write spec alone');
    // The fixture's plugin at the candidate, as the suite asks before it reads the lists.
    foreach ([['fetch', '-q', 'origin'], ['checkout', '-q', '--detach', $sha]] as $step) {
        [$code, , $err] = fl_rs_run(['git', ...$step], "{$this->tree['site']}/plugins/fields-library");
        expect($code)->toBe(0, $err);
    }

    [$code, $err] = fl_rs_suite($this->tree);

    expect($code)->toBe(65, $err)
        ->and($err)->toContain('alone.json lists spec files that are not read-only specs: S-write-thing.spec.ts')
        ->and(file_exists("{$this->tree['root']}/calls"))->toBeFalse();
});

it('samples the load and the fixture\'s PHP-FPM workers while a run lasts, and stops sampling when it ends', function () {
    $this->tree = fl_rs_tree('AC Power', 0, true);

    [$code, $err] = fl_rs_suite($this->tree);
    $runs = glob("{$this->tree['sites']}/browser-{$this->tree['sha']}/*-gate") ?: [];
    $script = "{$this->tree['plugin']}/tests/e2e/scripts/release-suite.sh";
    $left = [];
    for ($try = 0; $try < 20; $try++) {
        [, $processes] = fl_rs_run(['ps', '-eo', 'args'], $this->tree['root']);
        $left = array_values(array_filter(explode("\n", $processes), static fn (string $line): bool => str_contains($line, $script)));
        if ($left === []) {
            break;
        }
        usleep(50_000);
    }

    expect($code)->toBe(0, $err)
        ->and($runs)->toHaveCount(1)
        ->and((string) @file_get_contents("{$runs[0]}/host-samples.log"))->toMatch('/^== \d\d:\d\d:\d\d .+\n +101 S .+skb_wait_for_more_packet php-fpm: pool www$/m')
        ->and($left)->toBe([]);
});

it('lists every navigation a run retried after the host\'s network changed, from the reports and the global setup\'s log', function () {
    $this->tree = fl_rs_tree('AC Power', 0, true);
    $removed = ['time' => '2026-12-16T18:17:02', 'kind' => 'RTM_DELADDR', 'iface' => 'en0'];
    $retried = 'net::ERR_NETWORK_CHANGED on /docs at 18:17:05: the navigation was retried once';
    $report = ['suites' => [['title' => 'smoke.spec.ts', 'file' => 'smoke.spec.ts', 'specs' => [[
        'title' => 'the CP opens logged in',
        'file' => 'smoke.spec.ts',
        'tests' => [[
            'projectName' => 'chromium',
            'status' => 'expected',
            'annotations' => [['type' => 'environment', 'description' => $retried]],
            'results' => [['status' => 'passed', 'annotations' => [['type' => 'environment', 'description' => $retried]]]],
        ]],
    ]], 'suites' => []]]];
    file_put_contents("{$this->tree['reports']}/read-chromium.json", json_encode($report));
    file_put_contents("{$this->tree['reports']}/write-chromium.log", "environment, global setup in webkit: net::ERR_NETWORK_CHANGED on /admin/dashboard: the navigation was retried once\n");

    [$code, $err, $out] = fl_rs_suite($this->tree);
    $record = json_decode((string) @file_get_contents("{$this->tree['sites']}/browser-{$this->tree['sha']}.json"), true);

    expect($code)->toBe(0, $err)
        ->and($record['environment'] ?? null)->toBe([
            ['run' => 'read-chromium', 'engine' => 'chromium', 'file' => 'smoke.spec.ts', 'test' => 'the CP opens logged in', 'description' => $retried, 'networkNear' => [$removed]],
            ['run' => 'write-chromium', 'engine' => 'webkit', 'file' => 'global-setup.ts', 'test' => 'global setup', 'description' => 'net::ERR_NETWORK_CHANGED on /admin/dashboard: the navigation was retried once', 'networkNear' => null],
        ])
        ->and($out)->toContain("environment, not a gate: 2 events\n  read-chromium: smoke.spec.ts › the CP opens logged in: {$retried} (network within 10 s: 18:17:02 RTM_DELADDR en0)\n  write-chromium: global-setup.ts › global setup in webkit: net::ERR_NETWORK_CHANGED on /admin/dashboard: the navigation was retried once\n");
});

it('logs the host\'s network changes while a run lasts, and stops route\'s monitor when it ends, passed or failed', function (bool $resets) {
    $this->tree = fl_rs_tree('AC Power', 0, $resets);
    $removed = ['time' => '2026-12-16T18:17:02', 'kind' => 'RTM_DELADDR', 'iface' => 'en0'];

    [$code, $err, $out] = fl_rs_suite($this->tree);
    $runs = glob("{$this->tree['sites']}/browser-{$this->tree['sha']}/*-gate") ?: [];
    $monitor = "{$this->tree['bin']}/sleep 300";
    $left = [];
    for ($try = 0; $try < 20; $try++) {
        [, $processes] = fl_rs_run(['ps', '-eo', 'args'], $this->tree['root']);
        $left = array_values(array_filter(explode("\n", $processes), static fn (string $line): bool => str_contains($line, $monitor)));
        if ($left === []) {
            break;
        }
        usleep(50_000);
    }

    expect($code)->toBe($resets ? 0 : 70, $err)
        ->and($runs)->toHaveCount(1)
        ->and((string) @file_get_contents("{$runs[0]}/network.log"))->toContain('got message of size 96 on Wed Dec 16 18:17:02 2026')
        ->and($left)->toBe([]);
    if ($resets) {
        $record = json_decode((string) @file_get_contents("{$this->tree['sites']}/browser-{$this->tree['sha']}.json"), true);
        expect($record['network'] ?? null)->toBe(['changes' => [$removed], 'other' => 1])
            ->and($out)->toContain("network, not a gate: 1 changes, 1 other messages\n  18:17:02 RTM_DELADDR en0\n");
    }
})->with(['a run that passes' => true, 'a run whose reset fails' => false]);

it('runs where route is missing, its network not logged', function () {
    $this->tree = fl_rs_tree('AC Power', 0, true, false);

    [$code, $err, $out] = fl_rs_suite($this->tree);
    $record = json_decode((string) @file_get_contents("{$this->tree['sites']}/browser-{$this->tree['sha']}.json"), true);

    expect($code)->toBe(0, $err)
        ->and($record)->toHaveKey('network')
        ->and($record['network'])->toBeNull()
        ->and($out)->toContain("network, not a gate: not logged\n");
});

// The fixture's site and notes are the ones tests/e2e/fixture.json pins: a run refuses either elsewhere before it makes a
// run folder, prints the checkout that fixes it, and moves neither itself.
it('refuses a fixture site at another commit than fixture.json pins, and makes no run folder', function () {
    $this->tree = fl_rs_tree('AC Power');
    file_put_contents("{$this->tree['site']}/config/project/project.yaml", "dateModified: 2\n");
    ($this->tree['commit'])($this->tree['site'], 'a later site commit');

    [$code, $err] = fl_rs_suite($this->tree);

    expect($code)->toBe(65)
        ->and($err)->toContain("The fixture site is not at the commit tests/e2e/fixture.json pins: git -C {$this->tree['site']} checkout --detach {$this->tree['siteSha']}")
        ->and(glob("{$this->tree['sites']}/browser-*"))->toBe([]);
});

// A fresh install from the pinned Project Config refuses a plugin of another schema, so the run refuses that pin before
// the reset drops the site's database.
it('refuses a site pin whose Project Config expects another plugin schema than the candidate\'s, and makes no run folder', function () {
    $this->tree = fl_rs_tree('AC Power', siteSchema: '2.27.0');

    [$code, $err] = fl_rs_suite($this->tree);

    expect($code)->toBe(65)
        ->and($err)->toContain("The fixture site's pinned Project Config expects Fields Library schema 2.27.0, the candidate's is 2.28.0: a fresh install refuses it.")
        ->and(glob("{$this->tree['sites']}/browser-*"))->toBe([]);
});

it('refuses notes whose fixtures tree is not the pinned one, or whose fixtures have uncommitted changes', function (bool $commit) {
    $this->tree = fl_rs_tree('AC Power');
    file_put_contents("{$this->tree['notes']}/fixtures/figma/area.json", "{\"changed\": true}\n");
    if ($commit) {
        ($this->tree['commit'])($this->tree['notes'], 'a fixture changed');
    }

    [$code, $err] = fl_rs_suite($this->tree);

    expect($code)->toBe(65)
        ->and($err)->toContain($commit
            ? "The fixture site's notes do not hold the fixtures tests/e2e/fixture.json pins: git -C {$this->tree['notes']} fetch && git -C {$this->tree['notes']} checkout --detach {$this->tree['notesSha']}"
            : "The fixture site's notes have uncommitted changes")
        ->and(glob("{$this->tree['sites']}/browser-*"))->toBe([]);
})->with(['a commit that changes them' => true, 'an uncommitted change' => false]);

it('refuses a fixture.json whose notes commit does not hold the fixtures tree it declares, or that declares none', function (string $declared, string $refusal) {
    $this->tree = fl_rs_tree('AC Power', declaredFixtures: $declared);

    [$code, $err] = fl_rs_suite($this->tree);

    expect($code)->toBe(65)
        ->and($err)->toContain(str_replace('<notes>', $this->tree['notesSha'], $refusal));
})->with([
    'another tree' => [str_repeat('0', 40), "tests/e2e/fixture.json's notes commit <notes> does not hold the fixtures tree it declares."],
    'an empty one' => ['', 'tests/e2e/fixture.json declares no site commit or notes pin.'],
]);

it('runs on notes whose records moved past the pin and a site whose tree holds the seed\'s changes', function () {
    $this->tree = fl_rs_tree('AC Power');
    file_put_contents("{$this->tree['notes']}/records/ROADMAP.md", "the roadmap, a day later\n");
    ($this->tree['commit'])($this->tree['notes'], 'a record moved');
    file_put_contents("{$this->tree['site']}/config/project/project.yaml", "dateModified: 3\n");

    [$code, $err] = fl_rs_suite($this->tree);

    expect($code)->toBe(70)
        ->and($err)->toContain('The reset failed')
        ->and(glob("{$this->tree['sites']}/browser-{$this->tree['sha']}/*-gate"))->toHaveCount(1);
});
