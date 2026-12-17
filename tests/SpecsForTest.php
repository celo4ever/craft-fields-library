<?php

// specs-for chooses a change's browser proof from its diff, through the map tests/e2e/surfaces.json, and checks that a
// run folder proves it (the maintain workflow's rule): a merge without the owner's «sube» rests on both, so each choice
// and each refusal is pinned here. Each case runs tests/e2e/scripts/specs-for.mjs in a git repository of its own under
// the system's temporary folder, with a small map: a full surface (frame), the tabs and hero components, the tabs
// runtime, the importer (whose changes reach the specs through the seed) and the seed; specs that read them, one of
// them a write spec and one every component; engines.json listing the tabs spec; and inert docs and Pest tests.

// Pre:  $command is a list of arguments
// Post: returns [exit code, stdout, stderr] of $command run in $cwd
function fl_sf_run(array $command, string $cwd): array
{
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);

    return [proc_close($process), $out, $err];
}

// Pre:  $path is the repository fl_sf_repo() made, or a file inside it
// Post: $path no longer exists
function fl_sf_remove(string $path): void
{
    if (is_dir($path) && !is_link($path)) {
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
            fl_sf_remove("{$path}/{$entry}");
        }
        rmdir($path);
    } elseif (file_exists($path) || is_link($path)) {
        unlink($path);
    }
}

// Pre:  $repo is fl_sf_repo()'s; $files maps a repository path to its content
// Post: the files are written and committed; returns the new commit's sha
function fl_sf_commit(string $repo, array $files): string
{
    foreach ($files as $path => $content) {
        is_dir(dirname("{$repo}/{$path}")) || mkdir(dirname("{$repo}/{$path}"), 0777, true);
        file_put_contents("{$repo}/{$path}", $content);
    }
    $git = ['git', '-c', 'user.name=Specs For Test', '-c', 'user.email=test@example.invalid', '-c', 'core.hooksPath=/dev/null', '-c', 'commit.gpgsign=false'];
    fl_sf_run([...$git, 'add', '-A'], $repo);
    fl_sf_run([...$git, 'commit', '-q', '-m', 'a change'], $repo);

    return trim(fl_sf_run(['git', 'rev-parse', 'HEAD'], $repo)[1]);
}

// The fixture's site commit and notes the stub's fixture.json pins.
const FL_SF_SITE = '1111111111111111111111111111111111111111';
const FL_SF_NOTES = '2222222222222222222222222222222222222222';
const FL_SF_FIXTURES = '3333333333333333333333333333333333333333';

// Pre:  none
// Post: returns a git repository at one commit holding specs-for.mjs, the small map, engines.json, the specs and
//       fixture.json pinning FL_SF_SITE and FL_SF_NOTES's FL_SF_FIXTURES
function fl_sf_repo(): string
{
    $repo = sys_get_temp_dir() . '/fl-specs-for-' . bin2hex(random_bytes(6));
    mkdir($repo, 0777, true);
    fl_sf_run(['git', 'init', '-q'], $repo);
    $surfaces = [
        'frame' => ['paths' => ['src/frame/**'], 'why' => 'every preview', 'full' => true],
        'component:tabs' => ['paths' => ['src/components/tabs/**'], 'why' => 'tabs'],
        'component:hero' => ['paths' => ['src/components/hero/**'], 'why' => 'hero'],
        'runtime:tabs' => ['paths' => ['resources/runtime/tabs.js'], 'why' => 'tabs'],
        'importer' => ['paths' => ['src/figma/**'], 'why' => 'imports'],
        'seed' => ['paths' => ['tests/e2e/scripts/seed-*'], 'why' => 'the fixture', 'full' => true],
    ];
    $specs = [
        'S-tabs.spec.ts' => ['surfaces' => ['component:tabs', 'runtime:tabs'], 'tier' => 'public'],
        'S-hero.spec.ts' => ['surfaces' => ['component:hero'], 'tier' => 'public'],
        'S-write-hero.spec.ts' => ['surfaces' => ['component:hero'], 'tier' => 'public'],
        'F-import.spec.ts' => ['surfaces' => ['importer'], 'tier' => 'licensed'],
        'V-all.spec.ts' => ['surfaces' => ['component:*'], 'tier' => 'public'],
    ];
    $map = [
        'surfaces' => $surfaces,
        'reseed' => [['path' => 'src/figma/**', 'why' => 'the seed builds the imports']],
        'inert' => [['path' => '*.md', 'why' => 'docs'], ['path' => 'tests/**/*.php', 'why' => 'Pest']],
        'tiers' => ['site' => ['urls' => [], 'names' => []], 'licensed' => ['urls' => [], 'names' => [], 'requires' => []]],
        'prefixes' => [],
        'specs' => $specs,
    ];
    $files = [
        'tests/e2e/scripts/specs-for.mjs' => (string) file_get_contents(__DIR__ . '/e2e/scripts/specs-for.mjs'),
        'tests/e2e/surfaces.json' => json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        'tests/e2e/engines.json' => json_encode(['crossEngine' => [['file' => 'S-tabs.spec.ts', 'why' => 'tabs']]]),
        'tests/e2e/scripts/seed-fixture-site.sh' => "exit 0\n",
        'tests/e2e/fixture.json' => json_encode(['site' => FL_SF_SITE, 'notes' => ['commit' => FL_SF_NOTES, 'fixtures' => FL_SF_FIXTURES]]),
        'README.md' => "the plugin\n",
        'src/frame/frame.twig' => "<body></body>\n",
        'src/components/tabs/default.twig' => "<div></div>\n",
        'src/components/hero/default.twig' => "<div></div>\n",
        'resources/runtime/tabs.js' => "export {};\n",
        'src/figma/Build.php' => "<?php\n",
    ];
    foreach (array_keys($specs) as $spec) {
        $files["tests/e2e/specs/{$spec}"] = "// a stub\n";
    }
    fl_sf_commit($repo, $files);

    return $repo;
}

// Pre:  $repo is fl_sf_repo()'s; $base and $head commits in it
// Post: returns specs-for's selection of $base..$head as its --json output, decoded
function fl_sf_select(string $repo, string $base, string $head): array
{
    [$code, $out, $err] = fl_sf_run(['node', 'tests/e2e/scripts/specs-for.mjs', $base, $head, '--json'], $repo);
    expect($code)->toBe(0, $err);

    return json_decode($out, true, 512, JSON_THROW_ON_ERROR);
}

// Pre:  $runs maps a spec file to the engines and the status ('expected', 'unexpected', 'flaky') each ran with;
//       $sha is the commit both checkouts held, $dirty whether a tracked file differed; $fixture overrides the
//       fixture's site and notes the run recorded, the pinned ones by default
// Post: returns a Playwright JSON report of those runs, with the commits the run recorded (playwright.config.ts)
function fl_sf_report(array $runs, string $sha, bool $dirty = false, array $fixture = []): string
{
    $suites = [];
    foreach ($runs as $file => $engines) {
        $tests = [];
        foreach ($engines as $engine => $status) {
            $tests[] = ['projectName' => $engine, 'status' => $status];
        }
        $suites[] = ['file' => $file, 'specs' => [['file' => $file, 'tests' => $tests]], 'suites' => []];
    }
    $checkout = ['sha' => $sha, 'dirty' => $dirty];

    $metadata = ['specsSha' => $checkout, 'siteSha' => $checkout, 'fixtureSite' => FL_SF_SITE, 'fixtureNotes' => ['sha' => FL_SF_NOTES, 'fixtures' => FL_SF_FIXTURES, 'dirty' => false]];

    return (string) json_encode(['config' => ['metadata' => array_replace($metadata, $fixture)], 'suites' => $suites]);
}

// Pre:  $repo is fl_sf_repo()'s; $files maps a run folder's file name to its content, written in this order, each a
//       second after the one before
// Post: returns [exit code, output] of specs-for's --proof of $base..$head on that folder
function fl_sf_proof(string $repo, string $base, string $head, array $files): array
{
    $folder = "{$repo}/.run";
    is_dir($folder) || mkdir($folder);
    $time = time() - 100;
    foreach ($files as $name => $content) {
        file_put_contents("{$folder}/{$name}", $content);
        touch("{$folder}/{$name}", $time++);
    }
    [$code, $out, $err] = fl_sf_run(['node', 'tests/e2e/scripts/specs-for.mjs', $base, $head, '--proof', $folder], $repo);

    return [$code, $out . $err];
}

it('selects nothing for a change to inert paths only', function () {
    $repo = fl_sf_repo();
    try {
        $base = trim(fl_sf_run(['git', 'rev-parse', 'HEAD'], $repo)[1]);
        $head = fl_sf_commit($repo, ['README.md' => "more\n", 'tests/Unit/ThingTest.php' => "<?php\n"]);

        expect(fl_sf_select($repo, $base, $head))->toMatchArray(['full' => false, 'reseed' => false, 'specs' => []]);
    } finally {
        fl_sf_remove($repo);
    }
});

it('selects every spec, as a full proof, for a path no surface claims, a full surface or the seed', function (string $path) {
    $repo = fl_sf_repo();
    try {
        $base = trim(fl_sf_run(['git', 'rev-parse', 'HEAD'], $repo)[1]);
        $head = fl_sf_commit($repo, [$path => "changed\n"]);
        $selection = fl_sf_select($repo, $base, $head);

        expect($selection['full'])->toBeTrue()
            ->and(array_column($selection['specs'], 'file'))->toHaveCount(5);
    } finally {
        fl_sf_remove($repo);
    }
})->with(['an unclaimed path' => 'src/New.php', 'a full surface' => 'src/frame/frame.twig', 'the seed' => 'tests/e2e/scripts/seed-fixture-site.sh']);

it('selects the specs that declare a surface, a family included, in the engines engines.json names', function () {
    $repo = fl_sf_repo();
    try {
        $base = trim(fl_sf_run(['git', 'rev-parse', 'HEAD'], $repo)[1]);
        $head = fl_sf_commit($repo, ['src/components/tabs/default.twig' => "<div role=\"tablist\"></div>\n"]);
        $selection = fl_sf_select($repo, $base, $head);

        expect($selection['full'])->toBeFalse()
            ->and(array_column($selection['specs'], 'engines', 'file'))->toBe([
                'S-tabs.spec.ts' => ['chromium', 'firefox', 'webkit'],
                'V-all.spec.ts' => ['chromium'],
            ]);
    } finally {
        fl_sf_remove($repo);
    }
});

it('selects a changed spec itself, and asks for a reseed when the change reaches the specs through the seed', function () {
    $repo = fl_sf_repo();
    try {
        $base = trim(fl_sf_run(['git', 'rev-parse', 'HEAD'], $repo)[1]);
        $spec = fl_sf_commit($repo, ['tests/e2e/specs/S-hero.spec.ts' => "// changed\n"]);
        $importer = fl_sf_commit($repo, ['src/figma/Build.php' => "<?php // changed\n"]);

        expect(array_column(fl_sf_select($repo, $base, $spec)['specs'], 'file'))->toBe(['S-hero.spec.ts'])
            ->and(fl_sf_select($repo, $spec, $importer))->toMatchArray(['full' => false, 'reseed' => true])
            ->and(array_column(fl_sf_select($repo, $spec, $importer)['specs'], 'file'))->toBe(['F-import.spec.ts']);
    } finally {
        fl_sf_remove($repo);
    }
});

it('accepts a run at the head of every selected spec in its engines with no failure, and prints the block a PR carries', function () {
    $repo = fl_sf_repo();
    try {
        $base = trim(fl_sf_run(['git', 'rev-parse', 'HEAD'], $repo)[1]);
        $head = fl_sf_commit($repo, ['src/components/tabs/default.twig' => "<div role=\"tablist\"></div>\n"]);
        $runs = ['S-tabs.spec.ts' => ['chromium' => 'expected', 'firefox' => 'expected', 'webkit' => 'expected'], 'V-all.spec.ts' => ['chromium' => 'expected']];
        [$code, $out] = fl_sf_proof($repo, $base, $head, ['read-chromium.json' => fl_sf_report($runs, $head)]);

        expect($code)->toBe(0, $out)
            ->and($out)->toContain('selection: 2 spec files')
            ->and($out)->toContain("specsSha: {$head}")
            ->and($out)->toContain('chromium: 2 passed, 0 failed, 0 flaky, 0 skipped')
            ->and($out)->toContain('webkit: 1 passed, 0 failed, 0 flaky, 0 skipped');
    } finally {
        fl_sf_remove($repo);
    }
});

it('refuses a run with a flaky or failed test, a missing engine, a rerun or uncommitted changes', function (array $runs, string $report, bool $dirty, string $refusal) {
    $repo = fl_sf_repo();
    try {
        $base = trim(fl_sf_run(['git', 'rev-parse', 'HEAD'], $repo)[1]);
        $head = fl_sf_commit($repo, ['src/components/tabs/default.twig' => "<div role=\"tablist\"></div>\n"]);
        [$code, $out] = fl_sf_proof($repo, $base, $head, [$report => fl_sf_report($runs, $head, $dirty)]);

        expect($code)->toBe(1, $out)
            ->and($out)->toContain($refusal);
    } finally {
        fl_sf_remove($repo);
    }
})->with([
    'a flaky test' => [['S-tabs.spec.ts' => ['chromium' => 'flaky', 'firefox' => 'expected', 'webkit' => 'expected'], 'V-all.spec.ts' => ['chromium' => 'expected']], 'read-chromium.json', false, 'refused: chromium: 0 failed and 1 flaky'],
    'a failed test' => [['S-tabs.spec.ts' => ['chromium' => 'expected', 'firefox' => 'unexpected', 'webkit' => 'expected'], 'V-all.spec.ts' => ['chromium' => 'expected']], 'read-chromium.json', false, 'refused: firefox: 1 failed'],
    'a missing engine' => [['S-tabs.spec.ts' => ['chromium' => 'expected'], 'V-all.spec.ts' => ['chromium' => 'expected']], 'read-chromium.json', false, 'refused: S-tabs.spec.ts did not run in firefox, webkit'],
    'a missing spec' => [['S-tabs.spec.ts' => ['chromium' => 'expected', 'firefox' => 'expected', 'webkit' => 'expected']], 'read-chromium.json', false, 'refused: V-all.spec.ts did not run in chromium'],
    'a rerun that passed' => [['S-tabs.spec.ts' => ['chromium' => 'expected', 'firefox' => 'expected', 'webkit' => 'expected'], 'V-all.spec.ts' => ['chromium' => 'expected']], 'read-again-chromium.json', false, 'refused: a spec failed its first run and was run again (read-again-chromium.json)'],
    'a rerun that failed again' => [['S-tabs.spec.ts' => ['chromium' => 'unexpected', 'firefox' => 'expected', 'webkit' => 'expected'], 'V-all.spec.ts' => ['chromium' => 'expected']], 'read-again-chromium.json', false, 'refused: a spec failed its first run and was run again (read-again-chromium.json)'],
    'uncommitted changes' => [['S-tabs.spec.ts' => ['chromium' => 'expected', 'firefox' => 'expected', 'webkit' => 'expected'], 'V-all.spec.ts' => ['chromium' => 'expected']], 'read-chromium.json', true, "refused: specsSha's checkout had uncommitted changes"],
]);

it('takes a run at another commit only when what differs from the head selects nothing', function () {
    $repo = fl_sf_repo();
    try {
        $base = trim(fl_sf_run(['git', 'rev-parse', 'HEAD'], $repo)[1]);
        $ran = fl_sf_commit($repo, ['src/components/hero/default.twig' => "<header></header>\n"]);
        $docs = fl_sf_commit($repo, ['README.md' => "more\n"]);
        $code = fl_sf_commit($repo, ['src/components/hero/default.twig' => "<header><h1></h1></header>\n"]);
        $runs = ['S-hero.spec.ts' => ['chromium' => 'expected'], 'V-all.spec.ts' => ['chromium' => 'expected'], 'S-write-hero.spec.ts' => ['chromium' => 'expected']];
        $folder = ['read-chromium.json' => fl_sf_report($runs, $ran), 'db.log' => "snapshot\nrestore\n"];

        [$accepted, $out] = fl_sf_proof($repo, $base, $docs, $folder);
        expect($accepted)->toBe(0, $out)
            ->and($out)->toContain('what differs from ' . substr($docs, 0, 7) . ' selects nothing');

        [$refused, $out] = fl_sf_proof($repo, $base, $code, $folder);
        expect($refused)->toBe(1, $out)
            ->and($out)->toContain('refused: it ran at ' . substr($ran, 0, 7) . ', and what differs from the head selects S-hero.spec.ts, S-write-hero.spec.ts, V-all.spec.ts');

        // A run at a later commit tested another tree: what it adds may be what makes the head pass.
        [$later, $out] = fl_sf_proof($repo, $base, $ran, ['read-chromium.json' => fl_sf_report($runs, $code), 'db.log' => "snapshot\nrestore\n"]);
        expect($later)->toBe(1, $out)
            ->and($out)->toContain('refused: it ran at ' . substr($code, 0, 7) . ', and what differs from the head selects');
    } finally {
        fl_sf_remove($repo);
    }
});

it('refuses write specs run outside db.sh snapshot and restore, and a full selection proved by a run of a few specs', function () {
    $repo = fl_sf_repo();
    try {
        $base = trim(fl_sf_run(['git', 'rev-parse', 'HEAD'], $repo)[1]);
        $hero = fl_sf_commit($repo, ['src/components/hero/default.twig' => "<header></header>\n"]);
        $runs = ['S-hero.spec.ts' => ['chromium' => 'expected'], 'V-all.spec.ts' => ['chromium' => 'expected'], 'S-write-hero.spec.ts' => ['chromium' => 'expected']];
        [$unguarded, $out] = fl_sf_proof($repo, $base, $hero, ['read-chromium.json' => fl_sf_report($runs, $hero)]);
        expect($unguarded)->toBe(1, $out)
            ->and($out)->toContain('refused: the write specs did not run between db.sh snapshot and restore');

        $frame = fl_sf_commit($repo, ['src/frame/frame.twig' => "<body><main></main></body>\n"]);
        [$partial, $out] = fl_sf_proof($repo, $hero, $frame, ['read-chromium.json' => fl_sf_report($runs, $frame)]);
        expect($partial)->toBe(1, $out)
            ->and($out)->toContain('refused: the change reaches every spec: its proof is release-suite.sh from a clean fixture');
    } finally {
        fl_sf_remove($repo);
    }
});

it('takes a reseeded selection only from a fixture reset and seeded at the head before the run', function () {
    $repo = fl_sf_repo();
    try {
        $base = trim(fl_sf_run(['git', 'rev-parse', 'HEAD'], $repo)[1]);
        $head = fl_sf_commit($repo, ['src/figma/Build.php' => "<?php // changed\n"]);
        $report = fl_sf_report(['F-import.spec.ts' => ['chromium' => 'expected']], $head);

        [$unseeded, $out] = fl_sf_proof($repo, $base, $head, ['read-chromium.json' => $report]);
        expect($unseeded)->toBe(1, $out)
            ->and($out)->toContain('refused: the change is read through the seed');

        fl_sf_remove("{$repo}/.run");
        [$seeded, $out] = fl_sf_proof($repo, $base, $head, ['seed.sha' => "{$head}\n", 'reset.log' => '', 'seed.log' => '', 'read-chromium.json' => $report]);
        expect($seeded)->toBe(0, $out)
            ->and($out)->toContain('selection: 1 spec files, on a fixture seeded at the head');
    } finally {
        fl_sf_remove($repo);
    }
});

it('refuses a run whose fixture site or notes were not the head\'s pins, or whose reports record neither', function (array $fixture, string $refusal) {
    $repo = fl_sf_repo();
    try {
        $base = trim(fl_sf_run(['git', 'rev-parse', 'HEAD'], $repo)[1]);
        $head = fl_sf_commit($repo, ['src/components/tabs/default.twig' => "<div role=\"tablist\"></div>\n"]);
        $runs = ['S-tabs.spec.ts' => ['chromium' => 'expected', 'firefox' => 'expected', 'webkit' => 'expected'], 'V-all.spec.ts' => ['chromium' => 'expected']];
        [$code, $out] = fl_sf_proof($repo, $base, $head, ['read-chromium.json' => fl_sf_report($runs, $head, false, $fixture)]);

        expect($code)->toBe(1, $out)
            ->and($out)->toContain($refusal);
    } finally {
        fl_sf_remove($repo);
    }
})->with([
    'another site commit' => [['fixtureSite' => str_repeat('4', 40)], 'refused: the fixture site ran at 4444444, not at the 1111111 tests/e2e/fixture.json pins'],
    'another fixtures tree' => [['fixtureNotes' => ['sha' => str_repeat('5', 40), 'fixtures' => str_repeat('6', 40), 'dirty' => false]], "refused: the notes' fixtures/ tree 6666666 is not the 3333333 tests/e2e/fixture.json pins"],
    'uncommitted fixtures' => [['fixtureNotes' => ['sha' => FL_SF_NOTES, 'fixtures' => FL_SF_FIXTURES, 'dirty' => true]], "refused: the notes' fixtures/ had uncommitted changes"],
    'no record of them' => [['fixtureSite' => null, 'fixtureNotes' => null], 'refused: the reports do not record one fixture site commit: null'],
]);

it('takes a run at another notes commit whose fixtures tree is the pinned one', function () {
    $repo = fl_sf_repo();
    try {
        $base = trim(fl_sf_run(['git', 'rev-parse', 'HEAD'], $repo)[1]);
        $head = fl_sf_commit($repo, ['src/components/tabs/default.twig' => "<div role=\"tablist\"></div>\n"]);
        $runs = ['S-tabs.spec.ts' => ['chromium' => 'expected', 'firefox' => 'expected', 'webkit' => 'expected'], 'V-all.spec.ts' => ['chromium' => 'expected']];
        $later = ['fixtureNotes' => ['sha' => str_repeat('7', 40), 'fixtures' => FL_SF_FIXTURES, 'dirty' => false]];
        [$code, $out] = fl_sf_proof($repo, $base, $head, ['read-chromium.json' => fl_sf_report($runs, $head, false, $later)]);

        expect($code)->toBe(0, $out)
            ->and($out)->toContain('fixtureSite: ' . FL_SF_SITE)
            ->and($out)->toContain('fixtureNotes: ' . str_repeat('7', 40) . ', fixtures/ ' . FL_SF_FIXTURES);
    } finally {
        fl_sf_remove($repo);
    }
});

it('finds a file a spec reads through a relative path, and holds it to the inert rule', function () {
    $repo = fl_sf_repo();
    try {
        fl_sf_commit($repo, [
            'tests/perf/budgets.json' => "{}\n",
            'tests/e2e/specs/S-hero.spec.ts' => "const budgets = readFileSync(resolve(here, '../../perf/budgets.json'), 'utf8');\nconst up = resolve(here, '../..');\n",
        ]);
        $map = json_decode((string) file_get_contents("{$repo}/tests/e2e/surfaces.json"), true);
        $map['inert'][] = ['path' => 'tests/perf/**', 'why' => 'Vitest'];
        fl_sf_commit($repo, ['tests/e2e/surfaces.json' => json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)]);
        [, $out, $err] = fl_sf_run(['node', 'tests/e2e/scripts/specs-for.mjs', '--lint'], $repo);

        expect($out . $err)->toContain('tests/e2e/specs/S-hero.spec.ts names tests/perf/budgets.json, which is inert')
            ->and($out . $err)->not->toContain('names tests/e2e/');
    } finally {
        fl_sf_remove($repo);
    }
});

it('selects P-performance, in this repository\'s map, for a change to the performance budgets alone', function () {
    $repo = fl_sf_repo();
    try {
        $files = [
            'tests/e2e/surfaces.json' => (string) file_get_contents(__DIR__ . '/e2e/surfaces.json'),
            'tests/e2e/engines.json' => (string) file_get_contents(__DIR__ . '/e2e/engines.json'),
            'tests/perf/budgets.json' => "{\"pages\": {}}\n",
        ];
        foreach (glob(__DIR__ . '/e2e/specs/*.spec.ts') ?: [] as $spec) {
            $files['tests/e2e/specs/' . basename($spec)] = "// a stub\n";
        }
        $base = fl_sf_commit($repo, $files);
        $head = fl_sf_commit($repo, ['tests/perf/budgets.json' => "{\"pages\": {\"/fixture-kit\": {\"queries\": 166}}}\n"]);
        $selection = fl_sf_select($repo, $base, $head);

        expect($selection['full'])->toBeFalse()
            ->and(array_column($selection['specs'], 'file'))->toBe(['P-performance.spec.ts']);
    } finally {
        fl_sf_remove($repo);
    }
});
