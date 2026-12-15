<?php

// bin/test-sites syncs each file it writes on the host before a command in the container reads it: under Mutagen,
// DDEV's default on macOS, a host write reaches the container only once synced, which can take seconds while the
// container's own writes sync back (a create-project's vendor), so a site's script read at once was not there yet.
// The case runs bin/test-sites in a tree of its own under the system's temporary folder: a plugin repository holding
// the script and a matrix of two sites (one in two languages, one updated from a tag), and a PATH of the commands it
// runs, with stubs of curl, node and ddev. The ddev stub plays Mutagen: a container command sees a host file only as
// the last `ddev mutagen sync` left it, and fails as PHP does on a file it cannot open otherwise; no case reaches DDEV,
// Docker, Composer or a browser.

const FL_TS_COMMANDS = ['bash', 'dirname', 'git', 'python3', 'mkdir', 'rm', 'cat', 'tail', 'tr', 'cut', 'cp', 'tar', 'grep', 'openssl', 'tee', 'head', 'printf', 'shasum', 'find', 'sort', 'awk', 'xargs'];

// Pre:  $command is a list of arguments; $env the whole environment, or null for this process's
// Post: returns [exit code, stdout, stderr] of $command run in $cwd
function fl_ts_run(array $command, string $cwd, ?array $env = null): array
{
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, $env);
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);

    return [proc_close($process), $out, $err];
}

// Pre:  $path is the tree fl_ts_tree() made, or a file or link inside it
// Post: $path no longer exists; a link is removed, never followed
function fl_ts_remove(string $path): void
{
    if (is_dir($path) && !is_link($path)) {
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
            fl_ts_remove("{$path}/{$entry}");
        }
        rmdir($path);
    } elseif (file_exists($path) || is_link($path)) {
        unlink($path);
    }
}

// Pre:  $script is the bin/test-sites under test
// Post: returns the tree's paths (root, plugin, sites, bin, log) and the plugin's commit (sha): the plugin a git
//       repository holding $script, the site and content scripts and a matrix of fl-a (two languages) and fl-b
//       (updated from the tag 1.0.0 the repository's first commit carries); bin the PATH, with stubs of curl (every
//       page 200), node (an empty smoke) and ddev, which appends each call to log and plays Mutagen for the files the
//       script writes on the host (.env, .fl-archive, .fl-test-sites.php, .fl-test-content.php): `mutagen sync`
//       records their state, and a container command that reads one (craft reads .env, composer's candidate
//       .fl-archive, `exec php <file>` its file) fails unless it is as last synced
function fl_ts_tree(string $script): array
{
    $root = sys_get_temp_dir() . '/fl-test-sites-' . bin2hex(random_bytes(6));
    $plugin = "{$root}/plugin";
    $bin = "{$root}/bin";
    mkdir("{$plugin}/bin", 0777, true);
    mkdir("{$plugin}/tests/e2e", 0777, true);
    mkdir("{$root}/sites");
    mkdir($bin);

    copy($script, "{$plugin}/bin/test-sites");
    chmod("{$plugin}/bin/test-sites", 0755);
    file_put_contents("{$plugin}/bin/test-sites-sites.php", "<?php // the sites, in the stub's container\n");
    file_put_contents("{$plugin}/bin/test-sites-content.php", "<?php // the content, in the stub's container\n");
    file_put_contents("{$plugin}/tests/e2e/smoke-site.mjs", "// node is stubbed\n");
    file_put_contents("{$plugin}/bin/test-sites.json", json_encode([
        'fl-a' => ['about' => 'two languages', 'php' => '8.5', 'database' => 'mysql:8.4', 'plugins' => [['craftcms/ckeditor', 'ckeditor']], 'sites' => [['es', 'es-ES']]],
        'fl-b' => ['about' => 'an update', 'php' => '8.4', 'database' => 'mysql:8.4', 'plugins' => [['craftcms/ckeditor', 'ckeditor']], 'upgrade' => true],
    ]));
    $git = ['git', '-c', 'user.name=Test Sites Test', '-c', 'user.email=test@example.invalid', '-c', 'core.hooksPath=/dev/null', '-c', 'commit.gpgsign=false', '-c', 'tag.gpgsign=false'];
    foreach ([['init', '-q'], ['add', '-A'], ['commit', '-q', '-m', 'the script under test'], ['tag', '1.0.0'], ['commit', '-q', '--allow-empty', '-m', 'the candidate']] as $step) {
        [$code, , $err] = fl_ts_run([...$git, ...$step], $plugin);
        expect($code)->toBe(0, $err);
    }
    [, $sha] = fl_ts_run(['git', 'rev-parse', 'HEAD'], $plugin);

    foreach (FL_TS_COMMANDS as $command) {
        [$code, $path] = fl_ts_run(['/bin/sh', '-c', 'command -v ' . $command], $root);
        expect($code)->toBe(0, "{$command} is not on this host's PATH");
        symlink(trim($path), "{$bin}/{$command}");
    }
    file_put_contents("{$bin}/curl", "#!/bin/sh\nwhile [ \$# -gt 0 ]; do [ \"\$1\" = -o ] && : > \"\$2\"; shift; done\nprintf 200\n");
    file_put_contents("{$bin}/node", "#!/bin/sh\necho '{}'\n");
    file_put_contents("{$bin}/ddev", <<<SH
        #!/bin/bash
        echo "\$*" >> '{$root}/ddev.log'
        state() { for f in .env .fl-test-sites.php .fl-test-content.php; do [ -f "\$f" ] && echo "\$f \$(shasum < "\$f")"; done
          [ -d .fl-archive ] && echo ".fl-archive \$(cd .fl-archive && find . -type f | sort | xargs shasum | shasum)"; }
        seen() { [ "\$(state | grep "^\$1 ")" = "\$(grep "^\$1 " .stub-synced 2>/dev/null)" ] || { echo "Could not open input file: \$1"; exit 1; }; }
        case "\$1 \$2" in
          'describe -j') exit 1 ;;
          'config '*) mkdir -p .ddev && echo "name: \$2" > .ddev/config.yaml ;;
          'mutagen sync') state > .stub-synced ;;
          'composer create-project') echo 'CRAFT_ENVIRONMENT=dev' > .env.example.dev ;;
          'composer require') case "\$*" in *dev-candidate*) seen .fl-archive ;; esac ;;
          'exec php') seen "\$3"; [ "\$3" = .fl-test-content.php ] && echo '{"paths": [{"path": "/"}]}' ;;
          'craft '*) seen .env
            case "\$2" in
              setup/keys) echo 'CRAFT_SECURITY_KEY=stub' >> .env; state > .stub-synced ;;
              project-config/diff) echo 'No pending project config YAML changes' ;;
            esac ;;
        esac
        exit 0

        SH);
    foreach (['curl', 'node', 'ddev'] as $stub) {
        chmod("{$bin}/{$stub}", 0755);
    }

    return ['root' => $root, 'plugin' => $plugin, 'sites' => "{$root}/sites", 'bin' => $bin, 'log' => "{$root}/ddev.log", 'sha' => trim($sha)];
}

// Pre:  $tree is fl_ts_tree()'s
// Post: returns [exit code, stdout, stderr] of the tree's bin/test-sites, run by the tree's bash with only the tree's PATH
function fl_ts_sites(array $tree): array
{
    return fl_ts_run(["{$tree['bin']}/bash", "{$tree['plugin']}/bin/test-sites"], $tree['root'], [
        'PATH' => $tree['bin'],
        'HOME' => $tree['root'],
        'FL_TEST_SITES_ROOT' => $tree['sites'],
    ]);
}

beforeEach(function () {
    $this->tree = fl_ts_tree(dirname(__DIR__) . '/bin/test-sites');
});

afterEach(function () {
    fl_ts_remove($this->tree['root']);
});

it('syncs each file it writes on the host before the container reads it, so every site passes', function () {
    [$code, $out, $err] = fl_ts_sites($this->tree);

    $report = json_decode((string) file_get_contents("{$this->tree['sites']}/report-{$this->tree['sha']}.json"), true);
    expect($code)->toBe(0, $out . $err . (string) file_get_contents($this->tree['log']))
        ->and(array_map(fn (array $site): bool => $site['ok'], $report['sites']))->toBe(['fl-a' => true, 'fl-b' => true]);
});
