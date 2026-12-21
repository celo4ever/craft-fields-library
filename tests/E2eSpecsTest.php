<?php

// The browser specs take Playwright's test from tests/e2e/test.ts, whose fixture answers Google Fonts and CKEditor's
// import-map shim from a copy on the disk, so a page never waits on the internet nor loses its looks to it (the fixture
// site's Brand loads its fonts from Google, an entry editor's CKEditor field its shim from jspm; the CP preview's
// Tailwind script ships with the plugin); a context a spec opens itself is not the fixture's, so it takes
// the same through serveRemoteCopies(). Every page a spec opens, and the global setup's sign-in, retries once a
// navigation Chromium aborts when the host's network changes (network-change.ts), so a Wi-Fi roam fails no spec: the
// fixture's context does it, and a context a spec opens itself through retryNetworkChanges(). Every file a spec or
// helper writes goes to the run's output folder (the config's outputDir, FL_E2E_OUTPUT, which the release suite points
// outside the site's synced tree), never to a test-results path of its own. db.sh's restore writes back, from the
// restored database, the files a write spec rewrites besides it: Project Config's, and the Brand's stylesheet that
// loading a Brand writes. The seed installs the version's shipped presets before its content script, which makes the
// fixture's own presets as copies of shipped ones and installs none itself, so a copy is of the plugin under test.
// H-focus reads how much of a focus ring is cut with Verify's own cutIn(), so the browser suite
// and the importer's check measure it one way. A change's browser proof runs the specs the map tests/e2e/surfaces.json
// says read what it touched (scripts/specs-for.mjs), so the map is held whole here: every spec declared with every
// surface its pages, the files it names and its tier need, no inert path a spec or the seed reads, and a run records
// the commits it ran, where the proof reads them. The suite runs only on an E2E fixture site: site.ts is the one place
// that reads which, and refuses another, and every script that writes a site refuses one not named <site>-e2e, so no
// run reaches the site whose plugins/fields-library holds this checkout.

$specs = glob(__DIR__ . '/e2e/specs/*.spec.ts') ?: [];

it('finds the browser specs', function () use ($specs) {
    expect(count($specs))->toBeGreaterThan(40);
});

it('has every browser spec take Playwright from tests/e2e/test.ts', function () use ($specs) {
    $direct = array_values(array_filter($specs, static fn (string $spec): bool => str_contains((string) file_get_contents($spec), "from '@playwright/test'")));

    expect(array_map('basename', $direct))->toBe([]);
});

it('has every context a spec opens itself serve the remote files from the copy and retry a network change', function () use ($specs) {
    $unserved = array_values(array_filter($specs, static function (string $spec): bool {
        $source = (string) file_get_contents($spec);
        $opened = preg_match_all('/\bbrowser\.new(?:Context|Page)\(/', $source);

        return $opened > 0 && min(substr_count($source, 'serveRemoteCopies('), substr_count($source, 'retryNetworkChanges(')) < $opened;
    }));

    expect(array_map('basename', $unserved))->toBe([]);
});

// Playwright compiles a spec without checking its types, so a type error showed only when the spec ran: the specs and
// their helpers are type-checked strictly, by their own script, which CI's Editor job runs.
it('type-checks the specs and their helpers, by a script CI runs', function () {
    $tsconfig = json_decode((string) file_get_contents(__DIR__ . '/e2e/tsconfig.json'), true, 512, JSON_THROW_ON_ERROR);
    $scripts = json_decode((string) file_get_contents(dirname(__DIR__) . '/package.json'), true, 512, JSON_THROW_ON_ERROR)['scripts'];
    $ci = (string) file_get_contents(dirname(__DIR__) . '/.github/workflows/ci.yml');

    expect($tsconfig['compilerOptions'])->toMatchArray(['strict' => true, 'isolatedModules' => true, 'allowJs' => true, 'noEmit' => true])
        ->and($tsconfig['include'])->toBe(['*.ts', 'specs/**/*.ts'])
        ->and($scripts['typecheck:e2e'] ?? null)->toBe('tsc --noEmit -p tests/e2e')
        ->and($ci)->toContain('npm ci --prefix tests/e2e')
        ->and($ci)->toContain('npm run typecheck:e2e');
});

it('has the global setup\'s sign-in retry a network change, with a new impersonation token', function () {
    $setup = (string) file_get_contents(__DIR__ . '/e2e/global-setup.ts');
    $structure = (string) file_get_contents(__DIR__ . '/e2e/specs/S-write-structure.spec.ts');

    // Craft deletes an impersonation token once used, so its retry goes through gotoFresh(), which mints another.
    expect($setup)->toContain('retryNetworkChange(page, ')
        ->and($setup)->toContain("await gotoFresh(page, impersonation, 'the impersonation URL', record);")
        ->and($structure)->toContain("await gotoFresh(page, impersonation, 'the impersonation URL', annotate);")
        ->and($setup)->toMatch('/const impersonation = \(\): string => \{[^}]*users\/impersonate/')
        ->and($structure)->toMatch('/const impersonation = \(\): string => \{[^}]*users\/impersonate/');
});

it('signs each worker in on a CP session of its own, through the global setup\'s sign-in', function () {
    $setup = (string) file_get_contents(__DIR__ . '/e2e/global-setup.ts');
    $test = (string) file_get_contents(__DIR__ . '/e2e/test.ts');

    // PHP locks a session's file while a request holds it: workers sharing one session would wait on each other.
    expect($setup)->toContain('export async function signIn(project: FullProject, path: string, record: (event: string) => void)')
        ->and($setup)->toContain('await signIn(project, ')
        ->and($test)->toContain("import { signIn } from './global-setup';")
        ->and($test)->toContain('.worker-${workerInfo.parallelIndex}.json`')
        ->and($test)->toContain('await signIn(workerInfo.project, path, ')
        ->and($test)->toContain("{ scope: 'worker' },")
        ->and($test)->toContain('storageState: async ({ workerSession }, use) => {');
});

it('writes into the run\'s output folder only, never a test-results path of its own', function () {
    $files = [...(glob(__DIR__ . '/e2e/*.ts') ?: []), ...(glob(__DIR__ . '/e2e/specs/*.ts') ?: [])];
    $literal = array_values(array_filter($files, static fn (string $file): bool => preg_match('#[\'"`](?:\.\./)*test-results#', (string) file_get_contents($file)) === 1));

    expect(array_map('basename', $literal))->toBe([]);
});

it('has db.sh\'s restore write back Project Config\'s files, then the Brand\'s stylesheet, from the restored database', function () {
    preg_match('/^\s*restore\)\s*(.+?)\s*;;$/m', (string) file_get_contents(__DIR__ . '/e2e/scripts/db.sh'), $restore);

    expect(preg_split('/\s*&&\s*/', $restore[1] ?? ''))->toBe([
        'ddev snapshot restore e2e-pre',
        'ddev craft project-config/write',
        'ddev craft fields-library/brand/export',
    ]);
});

it('installs the version\'s shipped presets before the content seed copies any into the fixture\'s own', function () {
    $lines = preg_split('/\R/', (string) file_get_contents(__DIR__ . '/e2e/scripts/seed-fixture-site.sh')) ?: [];
    $install = array_search('ddev craft fields-library/presets/install', $lines, true);
    $content = array_search('ddev exec php "/var/www/html/plugins/fields-library/tests/e2e/scripts/seed-fixture-content.php"', $lines, true);

    expect($install)->toBeInt()
        ->and($content)->toBeInt()
        ->and($install < $content)->toBeTrue();
});

it('leaves the shipped presets\' install to the seed script, never inside the content seed', function () {
    $code = '';
    foreach (token_get_all((string) file_get_contents(__DIR__ . '/e2e/scripts/seed-fixture-content.php')) as $token) {
        $code .= !is_array($token) ? $token : (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]);
    }

    expect($code)->not->toContain('installComponent(')
        ->and($code)->not->toContain('->install(');
});

it('has H-focus measure a ring\'s cut with Verify\'s cutIn() and its contrast with ringContrast(), and read no overflow of its own', function () {
    $source = (string) file_get_contents(__DIR__ . '/e2e/specs/H-focus.spec.ts');

    expect($source)->toContain("import { RING_CONTRAST, cutIn, ringContrast } from '../../../resources/figma/fidelity.js';")
        ->and($source)->toContain('page.evaluate(cutIn, ')
        ->and($source)->toContain('ringContrast({ focused: ')
        ->and($source)->not->toMatch('/\.overflow[XY]?\b/');
});

it('holds the map of what each browser spec reads whole (specs-for.mjs --lint)', function () {
    $process = proc_open(['node', __DIR__ . '/e2e/scripts/specs-for.mjs', '--lint', '--json'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    $code = proc_close($process);

    expect($err)->toBe('')
        ->and(json_decode($out, true, 512, JSON_THROW_ON_ERROR))->toBe([])
        ->and($code)->toBe(0);
});

it('records in a run\'s report the commits it ran, the fixture\'s site and notes included, and refuses a focused test', function () {
    $config = (string) file_get_contents(__DIR__ . '/e2e/playwright.config.ts');

    expect($config)->toContain("    specsSha: checkout(resolve(here, '../..')),\n    siteSha: sitePluginRoot ? checkout(sitePluginRoot) : null,\n    fixtureSite: checkout(siteRoot)?.sha ?? null,\n    fixtureNotes: sitePluginRoot ? notesCheckout(join(sitePluginRoot, 'docs/internal')) : null,\n")
        ->and($config)->toContain("fixtures: git('rev-parse', 'HEAD:fixtures'), dirty: git('status', '--porcelain', '--', 'fixtures') !== ''")
        ->and($config)->toContain('forbidOnly: true,')
        ->and($config)->toContain("'status', '--porcelain', '--untracked-files=no'");
});

it('names the site it runs on only in site.ts, with no way back to the site that holds this checkout', function () {
    $e2e = __DIR__ . '/e2e';
    $files = [...(glob("{$e2e}/*.{ts,mjs}", GLOB_BRACE) ?: []), ...(glob("{$e2e}/specs/*.ts") ?: []), ...(glob("{$e2e}/scripts/*.{mjs,sh}", GLOB_BRACE) ?: [])];
    $found = [];
    foreach ($files as $file) {
        $name = substr($file, strlen($e2e) + 1);
        $code = (string) file_get_contents($file);
        if ($name !== 'site.ts' && str_ends_with($name, '.ts') && preg_match('/process\.env\.FL_E2E_(SITE_ROOT|BASE_URL)/', $code)) {
            $found[] = "{$name} reads the site's variables itself";
        }
        if (str_contains($code, 'fields-library.ddev.site')) {
            $found[] = "{$name} names fields-library-web's URL";
        }
        if (str_contains($code, '"$(dirname "$0")/../../../../.."')) {
            $found[] = "{$name} finds the site from the checkout it sits in";
        }
    }
    $site = (string) file_get_contents("{$e2e}/site.ts");

    expect($found)->toBe([])
        ->and($site)->toContain("if (!name.endsWith('-e2e'))")
        ->and($site)->toContain('new URL(url).hostname !== `${name}.ddev.site`');
});

// The private fixtures a spec reads are the fixture's notes, whose fixtures/ tree fixture.json pins and every run
// records; the notes of the checkout that runs the specs are neither, and a worktree may have none (the gate of
// 2026-12-17 failed E-write-brand-figma so).
it('reads the private fixtures only from the fixture site\'s notes, through siteRoot', function () {
    $e2e = __DIR__ . '/e2e';
    $found = [];
    foreach ([...(glob("{$e2e}/*.ts") ?: []), ...(glob("{$e2e}/specs/*.ts") ?: [])] as $file) {
        foreach (file($file) ?: [] as $i => $line) {
            if (preg_match('/[\'"`][^\'"`]*docs\/internal\//', $line) && !str_contains($line, 'siteRoot')) {
                $found[] = substr($file, strlen($e2e) + 1) . ':' . ($i + 1);
            }
        }
    }

    expect($found)->toBe([])
        ->and((string) file_get_contents("{$e2e}/specs/E-write-brand-figma.spec.ts"))->toContain("join(siteRoot, 'plugins/fields-library/docs/internal/fixtures/figma/foundations-area.json')");
});

it('refuses, in every script that writes a site, one that is not an E2E fixture\'s own', function (string $script) {
    $code = (string) file_get_contents(__DIR__ . "/e2e/scripts/{$script}");

    expect($code)->toContain('SITE_ROOT="${FL_E2E_SITE_ROOT:?set FL_E2E_SITE_ROOT to the E2E fixture site checkout}"')
        ->and($code)->toContain("  *-e2e) ;;\n  *) echo \"Refusing: \${SITE_ROOT} is the DDEV project «\${name}», not an E2E fixture site's own (<site>-e2e).\" >&2; exit 1 ;;");
})->with(['db.sh', 'reset-fixture-site.sh', 'seed-fixture-site.sh', 'template-apply-check.sh', 'fixture-composer.sh']);
