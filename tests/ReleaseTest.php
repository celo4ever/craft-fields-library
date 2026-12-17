<?php

// bin/release tags the site at a commit a branch of the site's origin holds, so a canary's update branch, clean and
// pushed, takes the site's tag as main does. A publish that stopped after the plugin's tag is finished by running it
// again: with the version's tag on the plugin's origin it runs no check and tags nothing of the plugin, reads the GitHub
// release and Packagist, and makes the site's tag, at the commit the notes' dump row names, and the dump only where
// they are missing. The evidence of a step counts at a commit whose Composer archive holds the candidate's files: one since
// the last version in the candidate's history first, else one outside it that descends from that version and is present
// here, the integration head a gate ran on before its pull requests reached main by rebase, which writes new commits.
// Each case loads bin/release as a module in a tree of its own under the system's temporary folder: a site repository
// and its bare origin, the plugin inside it with its own bare origin and the notes' UPGRADES.md, a PATH whose gh is a
// stub, and Packagist a stub of urlopen, so no case reaches GitHub, Packagist or DDEV.

// Pre:  $command is a list of arguments; $env the whole environment, or null for this process's
// Post: returns [exit code, stdout, stderr] of $command run in $cwd
function fl_rl_run(array $command, string $cwd, ?array $env = null): array
{
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, $env);
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);

    return [proc_close($process), $out, $err];
}

// Pre:  $path is the tree fl_rl_tree() made, or a file or link inside it
// Post: $path no longer exists; a link is removed, never followed
function fl_rl_remove(string $path): void
{
    if (is_dir($path) && !is_link($path)) {
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
            fl_rl_remove("{$path}/{$entry}");
        }
        rmdir($path);
    } elseif (file_exists($path) || is_link($path)) {
        unlink($path);
    }
}

// Pre:  $cwd is a repository of the tree, or the tree's root for a clone or a bare init
// Post: returns git's stdout, trimmed; the case fails when git does
function fl_rl_git(string $cwd, string ...$args): string
{
    [$code, $out, $err] = fl_rl_run(['git', ...$args], $cwd);
    expect($code)->toBe(0, 'git ' . implode(' ', $args) . ": {$err}");

    return trim($out);
}

// Pre:  $repository is a repository of the tree
// Post: the repository commits as a test identity, unsigned and without hooks, whatever this host's git config says
function fl_rl_identity(string $repository): void
{
    foreach (['user.name' => 'Release Test', 'user.email' => 'release@example.invalid', 'core.hooksPath' => '/dev/null', 'commit.gpgsign' => 'false', 'tag.gpgsign' => 'false'] as $key => $value) {
        fl_rl_git($repository, 'config', $key, $value);
    }
}

// Pre:  bin/release is this checkout's
// Post: returns the tree's paths (root, site, siteOrigin, plugin, pluginOrigin, bin): the site a repository on main,
//       pushed to siteOrigin; the plugin a repository inside it holding bin/release, pushed to pluginOrigin with its tag
//       1.0.0; the notes' records/UPGRADES.md beside it with no dump row yet; bin the stub of gh, which reads every
//       version's GitHub release as made
function fl_rl_tree(): array
{
    $root = sys_get_temp_dir() . '/fl-release-' . bin2hex(random_bytes(6));
    $site = "{$root}/site";
    $plugin = "{$site}/plugins/fields-library";
    mkdir("{$plugin}/bin", 0777, true);
    mkdir("{$plugin}/docs/internal/records", 0777, true);
    mkdir("{$site}/storage/upgrade-replay", 0777, true);
    mkdir("{$root}/bin");

    fl_rl_git($root, 'init', '-q', '--bare', '-b', 'main', 'site.git');
    fl_rl_git($root, 'init', '-q', '--bare', '-b', 'main', 'plugin.git');
    fl_rl_git($site, 'init', '-q', '-b', 'main');
    fl_rl_identity($site);
    file_put_contents("{$site}/.gitignore", "/plugins/\n/storage/\n");
    file_put_contents("{$site}/composer.json", "{}\n");
    fl_rl_git($site, 'add', '-A');
    fl_rl_git($site, 'commit', '-q', '-m', 'the site');
    fl_rl_git($site, 'remote', 'add', 'origin', "{$root}/site.git");
    fl_rl_git($site, 'push', '-q', 'origin', 'main');

    copy(dirname(__DIR__) . '/bin/release', "{$plugin}/bin/release");
    file_put_contents("{$plugin}/.gitignore", "/docs/internal/\n");
    file_put_contents("{$plugin}/docs/internal/records/UPGRADES.md", "## 2. The databases\n\n| Dump | Schema | Craft | Taken | Site commit |\n|---|---|---|---|---|\n");
    fl_rl_git($plugin, 'init', '-q', '-b', 'main');
    fl_rl_identity($plugin);
    fl_rl_git($plugin, 'add', '-A');
    fl_rl_git($plugin, 'commit', '-q', '-m', 'the plugin');
    fl_rl_git($plugin, 'tag', '-a', '1.0.0', '-m', 'Fields Library 1.0.0');
    fl_rl_git($plugin, 'remote', 'add', 'origin', "{$root}/plugin.git");
    fl_rl_git($plugin, 'push', '-q', 'origin', 'main', '1.0.0');

    file_put_contents("{$root}/bin/gh", "#!/bin/sh\n[ \"\$1 \$2\" = 'release view' ] && printf '{\"tagName\": \"%s\", \"isPrerelease\": false}' \"\$3\"\n");
    chmod("{$root}/bin/gh", 0755);

    return ['root' => $root, 'site' => $site, 'siteOrigin' => "{$root}/site.git", 'plugin' => $plugin, 'pluginOrigin' => "{$root}/plugin.git", 'bin' => "{$root}/bin"];
}

// Pre:  $tree is fl_rl_tree()'s; $row a site commit, or null
// Post: the notes' UPGRADES.md lists v<version>'s dump at $row (none when null), and the site holds v<version>'s dump
function fl_rl_dump(array $tree, string $version, ?string $row): void
{
    if ($row !== null) {
        file_put_contents("{$tree['plugin']}/docs/internal/records/UPGRADES.md", "| `v{$version}` | 2.27.0 | 5.12.6 | 2026-12-16 08:39 | `" . substr($row, 0, 7) . "` |\n", FILE_APPEND);
    }
    file_put_contents("{$tree['site']}/storage/upgrade-replay/v{$version}.sql.gz", 'a dump');
}

// Pre:  $tree is fl_rl_tree()'s; $code Python run with `release`, the tree's bin/release loaded as a module, and
//       `args`, the arguments after it
// Post: returns [exit code, stdout, stderr] of $code, with the tree's stub gh first on the PATH and Packagist's
//       urlopen a stub listing every version it is asked for
function fl_rl_python(array $tree, string $code, string ...$args): array
{
    $prelude = <<<'PY'
        import importlib.machinery, importlib.util, io, json, sys
        loader = importlib.machinery.SourceFileLoader('release', sys.argv[1])
        release = importlib.util.module_from_spec(importlib.util.spec_from_loader('release', loader))
        loader.exec_module(release)
        args = sys.argv[2:]
        release.urllib.request.urlopen = lambda url, timeout=0: io.BytesIO(json.dumps({'packages': {release.REPO: [{'version': v} for v in args]}}).encode())

        PY;

    return fl_rl_run(['python3', '-c', $prelude . $code, "{$tree['plugin']}/bin/release", ...$args], $tree['plugin'], [
        'PATH' => $tree['bin'] . ':' . getenv('PATH'),
        'HOME' => $tree['root'],
    ]);
}

// Pre:  $tree is fl_rl_tree()'s
// Post: returns what --publish <version> printed and its exit code, check() and publish() replaced by a failure, so
//       a run that reached either fails
function fl_rl_publish(array $tree, string $version): array
{
    $stubs = "def never(*_):\n    raise SystemExit('reached ' + sys._getframe(1).f_code.co_name)\n"
        . "release.check = lambda *_: never()\nrelease.publish = lambda *_: never()\n"
        . "sys.exit(release.main(['bin/release', args[0], '--publish']))\n";

    return fl_rl_python($tree, $stubs, $version);
}

// Pre:  $tree is fl_rl_tree()'s
// Post: returns the commits of the plugin (stable, gated, merged, candidate): main and the branch integration each hold
//       one commit after the tag 1.0.0, writing the same file, so gated (integration's) and merged (main's) have the same
//       tree and neither is an ancestor of the other; candidate, main's HEAD, adds an empty commit after merged
function fl_rl_evidence(array $tree): array
{
    $plugin = $tree['plugin'];
    fl_rl_git($plugin, 'switch', '-q', '-c', 'integration');
    foreach (['integration' => 'the change, on the integration head', 'main' => 'the change, merged by rebase'] as $branch => $message) {
        fl_rl_git($plugin, 'switch', '-q', $branch);
        // A switch to main takes away the folder the integration commit added.
        is_dir("{$plugin}/src") || mkdir("{$plugin}/src");
        file_put_contents("{$plugin}/src/Shipped.php", "<?php // the change\n");
        fl_rl_git($plugin, 'add', '-A');
        fl_rl_git($plugin, 'commit', '-q', '-m', $message);
    }
    $merged = fl_rl_git($plugin, 'rev-parse', 'HEAD');
    fl_rl_git($plugin, 'commit', '-q', '--allow-empty', '-m', 'a tests-only change');

    return [
        'stable' => fl_rl_git($plugin, 'rev-parse', '1.0.0^{commit}'),
        'gated' => fl_rl_git($plugin, 'rev-parse', 'integration'),
        'merged' => $merged,
        'candidate' => fl_rl_git($plugin, 'rev-parse', 'HEAD'),
    ];
}

// Pre:  $tree is fl_rl_tree()'s; $passing the commits whose browser record passes, each written beside the test sites
// Post: returns [exit code, stdout, stderr] of evidence() at the plugin's HEAD since 1.0.0, given the commits the
//       browser records name, printed as JSON [found, at(found, HEAD)]
function fl_rl_found(array $tree, string ...$passing): array
{
    is_dir("{$tree['root']}/test-sites") || mkdir("{$tree['root']}/test-sites");
    foreach ($passing as $commit) {
        file_put_contents("{$tree['root']}/test-sites/browser-{$commit}.json", '{"ok": true}');
    }
    $code = "sha = release.git('rev-parse', 'HEAD')\n"
        . "suite = lambda c: release.read_json(release.os.path.join(release.SITES, f'browser-{c}.json'))\n"
        . "found = release.evidence(sha, '1.0.0', lambda c: bool(suite(c).get('ok')), release.record_commits('browser-'))\n"
        . "print(json.dumps([found, release.at(found, sha)]))\n";

    return fl_rl_python($tree, $code);
}

afterEach(function () {
    if (isset($this->tree)) {
        fl_rl_remove($this->tree['root']);
    }
});

describe('the site tag', function () {
    it('is ready on a site commit a branch of its origin holds, main or not', function () {
        $this->tree = fl_rl_tree();
        fl_rl_git($this->tree['site'], 'switch', '-q', '-c', 'fl-1-10-0');
        fl_rl_git($this->tree['site'], 'commit', '-q', '--allow-empty', '-m', 'the update');
        fl_rl_git($this->tree['site'], 'push', '-q', 'origin', 'fl-1-10-0');

        [$code, $out, $err] = fl_rl_python($this->tree, "print(json.dumps(release.site_ready(release.git('rev-parse', 'HEAD', cwd=release.SITE))))");

        expect($code)->toBe(0, $err)->and(json_decode($out, true))->toBe([true, '']);
    });

    it('is not ready on a site commit no branch of its origin holds', function () {
        $this->tree = fl_rl_tree();
        fl_rl_git($this->tree['site'], 'commit', '-q', '--allow-empty', '-m', 'not pushed');

        [$code, $out, $err] = fl_rl_python($this->tree, "print(json.dumps(release.site_ready(release.git('rev-parse', 'HEAD', cwd=release.SITE))))");

        expect($code)->toBe(0, $err);
        [$ready, $why] = json_decode($out, true);
        expect($ready)->toBeFalse()->and($why)->toContain('unpushed');
    });

    it('is not ready while the site has a change to a tracked file', function () {
        $this->tree = fl_rl_tree();
        file_put_contents("{$this->tree['site']}/composer.json", "{\"changed\": true}\n");

        [$code, $out, $err] = fl_rl_python($this->tree, "print(json.dumps(release.site_ready(release.git('rev-parse', 'HEAD', cwd=release.SITE))))");

        expect($code)->toBe(0, $err);
        [$ready, $why] = json_decode($out, true);
        expect($ready)->toBeFalse()->and($why)->toContain('uncommitted');
    });
});

describe('a published version', function () {
    it('reads the site commit of its dump row, and none for a version without one', function () {
        $this->tree = fl_rl_tree();
        fl_rl_dump($this->tree, '1.0.0', fl_rl_git($this->tree['site'], 'rev-parse', 'HEAD'));

        [$code, $out, $err] = fl_rl_python($this->tree, "print(json.dumps([release.dump_commit('1.0.0'), release.dump_commit('1.0.1')]))");

        expect($code)->toBe(0, $err)->and(json_decode($out, true))->toBe([substr(fl_rl_git($this->tree['site'], 'rev-parse', 'HEAD'), 0, 7), null]);
    });

    it('is known by its tag on the plugin\'s origin', function () {
        $this->tree = fl_rl_tree();

        [$code, $out, $err] = fl_rl_python($this->tree, "print(json.dumps([release.published('1.0.0'), release.published('1.0.1')]))");

        expect($code)->toBe(0, $err)->and(json_decode($out, true))->toBe([true, false]);
    });

    it('is caught up without a check or a plugin tag: the site tagged at its dump row\'s commit, not at HEAD', function () {
        $this->tree = fl_rl_tree();
        $row = fl_rl_git($this->tree['site'], 'rev-parse', 'HEAD');
        fl_rl_dump($this->tree, '1.0.0', $row);
        fl_rl_git($this->tree['site'], 'commit', '-q', '--allow-empty', '-m', 'after the release');
        $pluginTags = fl_rl_git($this->tree['pluginOrigin'], 'tag', '--list');

        [$code, $out, $err] = fl_rl_publish($this->tree, '1.0.0');

        expect($code)->toBe(0, $out . $err)
            ->and(strtok($out, "\n"))->toBe('1.0.0 is already published: catch-up only (GitHub release, Packagist read; site tag and dump only if missing)')
            ->and($out)->toContain('PASS  GitHub release')->toContain('PASS  Packagist')->toContain('PASS  site tag: 1.0.0 at ' . substr($row, 0, 7))->toContain('PASS  dump')
            ->and(fl_rl_git($this->tree['siteOrigin'], 'rev-parse', '1.0.0^{commit}'))->toBe($row)
            ->and(fl_rl_git($this->tree['pluginOrigin'], 'tag', '--list'))->toBe($pluginTags);
    });

    it('leaves the site tag and the dump it finds as they are', function () {
        $this->tree = fl_rl_tree();
        $row = fl_rl_git($this->tree['site'], 'rev-parse', 'HEAD');
        fl_rl_dump($this->tree, '1.0.0', $row);
        fl_rl_git($this->tree['site'], 'tag', '-a', '1.0.0', '-m', 'the site at the release');
        fl_rl_git($this->tree['site'], 'push', '-q', 'origin', '1.0.0');
        $tag = fl_rl_git($this->tree['siteOrigin'], 'rev-parse', '1.0.0');

        [$code, $out, $err] = fl_rl_publish($this->tree, '1.0.0');

        expect($code)->toBe(0, $out . $err)
            ->and($out)->toContain('PASS  site tag: 1.0.0 exists')->toContain('PASS  dump: storage/upgrade-replay/v1.0.0.sql.gz exists')
            ->and(fl_rl_git($this->tree['siteOrigin'], 'rev-parse', '1.0.0'))->toBe($tag);
    });

    it('makes no site tag at a dump row\'s commit no branch of the site\'s origin holds, and names that commit', function () {
        $this->tree = fl_rl_tree();
        fl_rl_git($this->tree['site'], 'commit', '-q', '--allow-empty', '-m', 'not pushed');
        $row = fl_rl_git($this->tree['site'], 'rev-parse', 'HEAD');
        fl_rl_dump($this->tree, '1.0.0', $row);

        [$code, $out, $err] = fl_rl_publish($this->tree, '1.0.0');

        expect($code)->toBe(70, $out . $err)
            ->and($out)->toContain('FAIL  site tag: the site commit ' . substr($row, 0, 7) . ' is on no branch of its origin')
            ->and(fl_rl_git($this->tree['siteOrigin'], 'tag', '--list'))->toBe('');
    });

    it('makes no site tag without a dump row, and names the version', function () {
        $this->tree = fl_rl_tree();
        fl_rl_dump($this->tree, '1.0.0', null);

        [$code, $out, $err] = fl_rl_publish($this->tree, '1.0.0');

        expect($code)->toBe(70, $out . $err)
            ->and($out)->toContain('FAIL  site tag: UPGRADES.md §2 has no row for v1.0.0')
            ->and(fl_rl_git($this->tree['siteOrigin'], 'tag', '--list'))->toBe('');
    });
});

describe('the evidence of a step', function () {
    it('is taken at a commit outside the candidate\'s history whose archive holds the same files, and named so', function () {
        $this->tree = fl_rl_tree();
        $commits = fl_rl_evidence($this->tree);
        // What lies beside the records and is no commit's record: a run's folder, a release's record, a name that is no SHA.
        mkdir("{$this->tree['root']}/test-sites/browser-{$commits['candidate']}", 0777, true);
        file_put_contents("{$this->tree['root']}/test-sites/release-1.0.1-{$commits['candidate']}.json", '{"ok": true}');
        file_put_contents("{$this->tree['root']}/test-sites/browser-latest.json", '{"ok": true}');

        [$code, $out, $err] = fl_rl_found($this->tree, $commits['gated']);

        expect($code)->toBe(0, $err)->and(json_decode($out, true))
            ->toBe([$commits['gated'], ', at ' . substr($commits['gated'], 0, 7) . ", outside the candidate's history, which ships the same files"]);
    });

    it('is not taken outside the history when one shipped file differs from the candidate\'s', function () {
        $this->tree = fl_rl_tree();
        $commits = fl_rl_evidence($this->tree);
        file_put_contents("{$this->tree['plugin']}/src/Shipped.php", "<?php // a review fix after the gate\n");
        fl_rl_git($this->tree['plugin'], 'commit', '-q', '-am', 'a review fix');

        [$code, $out, $err] = fl_rl_found($this->tree, $commits['gated']);

        expect($code)->toBe(0, $err)->and(json_decode($out, true))->toBe([null, '']);
    });

    it('is not taken at a commit this checkout lacks, or at a record named after a branch, and nothing fails on it', function () {
        $this->tree = fl_rl_tree();
        fl_rl_evidence($this->tree);

        [$code, $out, $err] = fl_rl_found($this->tree, str_repeat('ab', 20), 'integration');

        expect($code)->toBe(0, $err)->and(json_decode($out, true))->toBe([null, '']);
    });

    it('is taken in the candidate\'s history first, then outside it', function () {
        $this->tree = fl_rl_tree();
        $commits = fl_rl_evidence($this->tree);

        [$code, $out, $err] = fl_rl_found($this->tree, $commits['gated'], $commits['merged']);

        expect($code)->toBe(0, $err)->and(json_decode($out, true))
            ->toBe([$commits['merged'], ', at ' . substr($commits['merged'], 0, 7) . ', which ships the same files']);
    });

    it('is not taken at a commit that does not descend from the last version, though its files are the candidate\'s', function () {
        $this->tree = fl_rl_tree();
        fl_rl_evidence($this->tree);
        $orphan = fl_rl_git($this->tree['plugin'], 'commit-tree', 'HEAD^{tree}', '-m', 'the same files, with no history');

        [$code, $out, $err] = fl_rl_found($this->tree, $orphan);

        expect($code)->toBe(0, $err)->and(json_decode($out, true))->toBe([null, '']);
    });
});
