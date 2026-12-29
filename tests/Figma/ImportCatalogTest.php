<?php

use celo4ever\fieldslibrary\console\controllers\FigmaController;
use celo4ever\fieldslibrary\figma\build\Detach;
use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\build\PackageBuilder;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;

require_once __DIR__ . '/support.php';

// The import catalogue (figma\build\ImportCatalog): the site packages' locks read back into imports by Figma
// file, over fake package directories and over the installed Ilumnia imports' golden packages, which are the
// site's byte for byte; and figma/list, which reads them through it.

// Pre:  $root is a directory; $source overrides the lock's source fields (null drops one); $lock overrides the
//       lock's other fields; $raw, when given, is written as the lock instead
// Post: returns the package {handle, category, dir} of a new <root>/<handle> holding that figma.lock.json
function fl_ic_package(string $root, string $handle, string $category, array $source = [], array $lock = [], ?string $raw = null): array
{
    $dir = "{$root}/{$handle}";
    mkdir($dir, 0775, true);
    $base = ['fileKey' => 'aBO6tKTGKPyZFnKAWRG9Vn', 'fileName' => 'Ilumnia', 'nodeId' => '1:2', 'lastModified' => '2026-10-21T18:49:26Z', 'rootName' => 'X', 'variant' => 'Breakpoint=Desktop', 'version' => '1'];
    $data = $lock + ['schema' => PackageBuilder::LOCK_SCHEMA, 'handle' => $handle, 'source' => array_filter($source + $base, static fn ($v): bool => $v !== null), 'snapshot' => 'x', 'nodes' => []];
    file_put_contents("{$dir}/" . ImportCatalog::LOCK, $raw ?? Artifact::encode($data));

    return ['handle' => $handle, 'category' => $category, 'dir' => $dir];
}

// Pre:  $root is a directory
// Post: returns the package {handle, category, dir} of a new <root>/<handle> with no lock, a hand-made component
function fl_ic_handmade(string $root, string $handle, string $category): array
{
    mkdir("{$root}/{$handle}", 0775, true);

    return ['handle' => $handle, 'category' => $category, 'dir' => "{$root}/{$handle}"];
}

describe('the import catalogue', function () {
    it('groups the packages by Figma file, sorted by name then file key, each with its components and newest change', function () {
        $root = fl_fg_temp();
        $catalog = ImportCatalog::build([
            fl_ic_package($root, 'ilumnia-nav', 'globals', ['nodeId' => '60:8481', 'lastModified' => '2026-10-22T14:16:43Z', 'fileName' => 'Ilumnia (renamed)']),
            fl_ic_package($root, 'ilumnia-hero', 'modules', ['nodeId' => '251:917']),
            fl_ic_handmade($root, 'promo', 'modules'),
            fl_ic_package($root, 'zeta-card', 'modules', ['fileKey' => 'K2', 'fileName' => 'alpha kit', 'nodeId' => '9:9', 'lastModified' => '']),
            fl_ic_package($root, 'beta-card', 'modules', ['fileKey' => 'K1', 'fileName' => 'Alpha kit', 'nodeId' => '8:8', 'lastModified' => 'not a date']),
            ['handle' => 'in-memory', 'category' => 'modules', 'dir' => null],
        ]);

        expect($catalog->imports())->toBe([
            ['fileKey' => 'K1', 'name' => 'Alpha kit', 'lastModified' => null, 'components' => [['handle' => 'beta-card', 'nodeId' => '8:8', 'category' => 'modules']]],
            ['fileKey' => 'K2', 'name' => 'alpha kit', 'lastModified' => null, 'components' => [['handle' => 'zeta-card', 'nodeId' => '9:9', 'category' => 'modules']]],
            ['fileKey' => 'aBO6tKTGKPyZFnKAWRG9Vn', 'name' => 'Ilumnia (renamed)', 'lastModified' => '2026-10-22T14:16:43Z', 'components' => [
                ['handle' => 'ilumnia-hero', 'nodeId' => '251:917', 'category' => 'modules'],
                ['handle' => 'ilumnia-nav', 'nodeId' => '60:8481', 'category' => 'globals'],
            ]],
        ])
            ->and($catalog->import('aBO6tKTGKPyZFnKAWRG9Vn')['name'])->toBe('Ilumnia (renamed)')
            ->and($catalog->import('nope'))->toBeNull()
            ->and($catalog->importOf('ilumnia-hero'))->toBe('aBO6tKTGKPyZFnKAWRG9Vn')
            ->and($catalog->importOf('beta-card'))->toBe('K1')
            ->and($catalog->importOf('promo'))->toBeNull()
            ->and($catalog->importOf('in-memory'))->toBeNull()
            ->and($catalog->warnings())->toBe([]);
    });

    it('keeps the name of the most recently changed component, the first by handle when none is dated', function () {
        $root = fl_fg_temp();
        $dated = ImportCatalog::build([
            fl_ic_package($root, 'a-old', 'modules', ['fileName' => 'Old name', 'lastModified' => '2026-10-01T00:00:00Z']),
            fl_ic_package($root, 'b-new', 'modules', ['fileName' => 'New name', 'lastModified' => '2026-10-02T00:00:00Z']),
            fl_ic_package($root, 'c-undated', 'modules', ['fileName' => 'Undated name', 'lastModified' => null]),
        ]);
        $undated = ImportCatalog::build([
            fl_ic_package($root . '/u', 'b-two', 'modules', ['fileName' => 'Second', 'lastModified' => '']),
            fl_ic_package($root . '/u', 'a-one', 'modules', ['fileName' => 'First', 'lastModified' => '']),
        ]);

        expect($dated->imports()[0]['name'])->toBe('New name')
            ->and($dated->imports()[0]['lastModified'])->toBe('2026-10-02T00:00:00Z')
            ->and(array_column($dated->imports()[0]['components'], 'handle'))->toBe(['a-old', 'b-new', 'c-undated'])
            ->and($undated->imports()[0]['name'])->toBe('First')
            ->and($undated->imports()[0]['lastModified'])->toBeNull();
    });

    it('lists no import, and warns, for a lock that is there but cannot be read; never throws', function () {
        $root = fl_fg_temp();
        $catalog = ImportCatalog::build([
            fl_ic_package($root, 'not-json', 'modules', raw: '{"schema": "figma-lock@1",'),
            fl_ic_package($root, 'other-schema', 'modules', lock: ['schema' => 'figma-map@1']),
            fl_ic_package($root, 'a-list', 'modules', raw: '[1, 2]'),
            fl_ic_package($root, 'renamed', 'modules', lock: ['handle' => 'original']),
            fl_ic_package($root, 'no-key', 'modules', ['fileKey' => null]),
            fl_ic_package($root, 'bad-key', 'modules', ['fileKey' => 'a/b?c']),
            fl_ic_package($root, 'no-name', 'modules', ['fileName' => '  ']),
            fl_ic_package($root, 'no-node', 'modules', ['nodeId' => null]),
            fl_ic_package($root, 'no-source', 'modules', lock: ['source' => 'x']),
            fl_ic_package($root, 'good', 'globals'),
        ]);
        $warnings = $catalog->warnings();

        expect(array_column($catalog->imports(), 'fileKey'))->toBe(['aBO6tKTGKPyZFnKAWRG9Vn'])
            ->and(array_column($catalog->imports()[0]['components'], 'handle'))->toBe(['good'])
            ->and($catalog->importOf('renamed'))->toBeNull()
            ->and($warnings)->toHaveCount(9)
            ->and($warnings[0])->toStartWith("The Figma lock {$root}/not-json/figma.lock.json cannot be read, so 'not-json' is not listed as an import: ")
            ->and($warnings[1])->toEndWith('Expected a figma-lock@1 document, found schema "figma-map@1".')
            ->and($warnings[2])->toEndWith('Expected a figma-lock@1 document, found schema null.')
            ->and($warnings[3])->toEndWith('it is the lock of "original".')
            ->and($warnings[4])->toEndWith('its source has no Figma file key.')
            ->and($warnings[5])->toEndWith('its source has no Figma file key.')
            ->and($warnings[6])->toEndWith('its source has no file name.')
            ->and($warnings[7])->toEndWith('its source has no Figma node.')
            ->and($warnings[8])->toEndWith('its source has no Figma file key.');
    });

    it('reads the installed Home imports as one file of four modules and three globals', function () {
        $packages = [];
        foreach (glob(fl_fg_fixture('home-*/expected/package/*'), GLOB_ONLYDIR) ?: [] as $dir) {
            $manifest = require "{$dir}/component.php";
            $packages[] = ['handle' => basename($dir), 'category' => $manifest['category'], 'dir' => $dir];
        }
        $catalog = ImportCatalog::build($packages);
        $import = $catalog->import('8VW2gunA28l3ZGMtMl1Y9X');
        $categories = array_count_values(array_column($import['components'], 'category'));

        expect($catalog->imports())->toHaveCount(1)
            ->and($catalog->warnings())->toBe([])
            ->and($import['name'])->toBe('Fields Library — Editor style guide')
            ->and($import['lastModified'])->toBe('2026-12-05T13:05:31Z')
            ->and(array_column($import['components'], 'handle'))->toBe(['home-closing-cta', 'home-code', 'home-entries', 'home-footer', 'home-header', 'home-hero', 'home-nav', 'home-teaser'])
            ->and($categories)->toBe(['modules' => 5, 'globals' => 3])
            ->and(array_column($import['components'], 'nodeId', 'handle')['home-hero'])->toBe('92:30');
    });
});

describe('the catalogue\'s lookups', function () {
    it('takes the components outside the library as packages, asking only their category', function () {
        $asked = [];
        $packages = ImportCatalog::sitePackages(
            ['hero' => '/p/src/components/hero', 'ilumnia-hero' => '/site/components/ilumnia-hero', 'broken' => '/site/components/broken', 'promo' => '/site/components/promo'],
            '/p/src/components/',
            static function (string $handle) use (&$asked): ?string {
                $asked[] = $handle;

                return $handle === 'broken' ? null : 'modules';
            },
        );

        expect($packages)->toBe([
            ['handle' => 'ilumnia-hero', 'category' => 'modules', 'dir' => '/site/components/ilumnia-hero'],
            ['handle' => 'promo', 'category' => 'modules', 'dir' => '/site/components/promo'],
        ])
            ->and($asked)->toBe(['ilumnia-hero', 'broken', 'promo']);
    });

    it('gives a lock\'s import fingerprint, null for a lock built without one (docs/figma/ASSEMBLY-LINE.md §4)', function () {
        $root = fl_fg_temp();
        $catalog = ImportCatalog::build([
            fl_ic_package($root, 'printed', 'modules', ['fingerprint' => 'f00d']),
            fl_ic_package($root, 'blank', 'modules', ['fingerprint' => '']),
            fl_ic_package($root, 'older', 'modules'),
        ]);

        expect($catalog->sourceOf('printed')['fingerprint'])->toBe('f00d')
            ->and($catalog->sourceOf('blank')['fingerprint'])->toBeNull()
            ->and($catalog->sourceOf('older')['fingerprint'])->toBeNull()
            ->and($catalog->imports()[0]['components'][0])->toBe(['handle' => 'blank', 'nodeId' => '1:2', 'category' => 'modules']);
    });

    it('maps each imported component to its file, gives its lock\'s source and lists the imported components', function () {
        $root = fl_fg_temp();
        $catalog = ImportCatalog::build([
            fl_ic_package($root, 'zeta', 'modules', ['fileKey' => 'K2', 'rootName' => 'Zeta / Card', 'fingerprint' => '0449fcb1:' . str_repeat('a', 40)]),
            fl_ic_package($root, 'alpha', 'globals', ['rootName' => null]),
            fl_ic_handmade($root, 'promo', 'modules'),
        ]);

        expect($catalog->fileKeys())->toBe(['alpha' => 'aBO6tKTGKPyZFnKAWRG9Vn', 'zeta' => 'K2'])
            ->and($catalog->sourceOf('zeta'))->toBe(['fileKey' => 'K2', 'fileName' => 'Ilumnia', 'nodeId' => '1:2', 'rootName' => 'Zeta / Card', 'lastModified' => '2026-10-21T18:49:26Z', 'fingerprint' => '0449fcb1:' . str_repeat('a', 40), 'build' => sha1('')])
            ->and($catalog->sourceOf('alpha')['rootName'])->toBe('')
            // A lock built before the line: its import fingerprint is unknown.
            ->and($catalog->sourceOf('alpha')['fingerprint'])->toBeNull()
            ->and($catalog->sourceOf('promo'))->toBeNull()
            ->and($catalog->handles())->toBe(['alpha', 'zeta']);
    });

    it('reads a lock 1.11.0\'s importer wrote as an import', function () {
        $catalog = ImportCatalog::build([['handle' => 'home-teaser', 'category' => 'modules', 'dir' => dirname(__DIR__) . '/fixtures/keyboard-looks/1.11.0/home-teaser']]);

        expect($catalog->handles())->toBe(['home-teaser'])
            ->and($catalog->warnings())->toBe([]);
    });
});

describe('figma/list', function () {
    it('lists the imports by file then handle, leaves a hand-made package out and warns of a bad lock, going on', function () {
        $root = fl_fg_temp();
        fl_ic_package($root, 'ilumnia-nav', 'globals', ['nodeId' => '60:8481', 'rootName' => 'Navigation / Header #nav']);
        fl_ic_package($root, 'ilumnia-hero', 'modules', ['nodeId' => '251:917', 'rootName' => '01']);
        fl_ic_package($root, 'kit-tags', 'modules', ['fileKey' => 'Kit1', 'fileName' => 'Agency kit', 'nodeId' => '9:1', 'rootName' => 'Kit / Tags']);
        fl_ic_package($root, 'broken', 'modules', raw: 'not json');
        fl_ic_handmade($root, 'promo', 'modules');
        $report = FigmaController::listReport($root, static fn (string $handle): bool => $handle === 'ilumnia-hero');

        expect($report['lines'])->toBe([
            'kit-tags: Agency kit node 9:1 (“Kit / Tags”), no workspace',
            'ilumnia-hero: Ilumnia node 251:917 (“01”), workspace',
            'ilumnia-nav: Ilumnia node 60:8481 (“Navigation / Header #nav”), no workspace',
        ])
            ->and($report['warnings'])->toHaveCount(1)
            ->and($report['warnings'][0])->toStartWith("The Figma lock {$root}/broken/figma.lock.json cannot be read, so 'broken' is not listed as an import: ");
    });

    it('says when nothing is imported, a bad lock still warned of', function () {
        $root = fl_fg_temp();
        mkdir($root, 0775, true);
        $empty = FigmaController::listReport($root, static fn (): bool => false);
        fl_ic_package($root, 'broken', 'modules', lock: ['handle' => 'other']);
        $broken = FigmaController::listReport($root, static fn (): bool => false);

        expect($empty)->toBe(['lines' => ["No component imported from Figma yet ({$root})."], 'warnings' => []])
            ->and($broken['lines'])->toBe(["No component imported from Figma yet ({$root})."])
            ->and($broken['warnings'][0])->toEndWith('it is the lock of "other".');
    });

    it('prints the warnings as warnings and exits OK', function () {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/console/controllers/FigmaController.php');
        $action = substr($source, (int) strpos($source, 'public function actionList(): int'), 700);

        expect($action)->toContain('$this->stderr("Warning: {$warning}\\n", Console::FG_YELLOW);')
            ->and($action)->toContain('return ExitCode::OK;')
            ->and($action)->not->toContain('Artifact::read');
    });
});

describe('what a cleanup must not take', function () {
    it('names the other imports of the same Figma set, which keep its review on the line', function () {
        $root = fl_fg_temp();
        $catalog = ImportCatalog::build([
            fl_ic_package($root, 'hero-a', 'modules', ['nodeId' => '2087:4348']),
            fl_ic_package($root, 'hero-b', 'modules', ['nodeId' => '2087:4348']),
            fl_ic_package($root, 'nav', 'globals', ['nodeId' => '60:8481']),
            fl_ic_package($root, 'hero-k2', 'modules', ['fileKey' => 'K2', 'nodeId' => '2087:4348']),
        ]);

        expect($catalog->sharing('hero-a'))->toBe(['hero-b'])
            ->and($catalog->sharing('nav'))->toBe([])
            ->and($catalog->sharing('promo'))->toBe([]);
    });

    it('reads every package folder\'s lock on disk, whatever its manifest, and warns of one it cannot read', function () {
        $root = fl_fg_temp();
        fl_ic_package($root, 'area-hero', '', ['fileKey' => 'Krk1', 'nodeId' => '1:1']);
        fl_ic_package($root, 'broken', '', [], [], '{ not json');
        fl_ic_handmade($root, 'promo', 'modules');
        $disk = ImportCatalog::onDisk($root);

        expect(array_values($disk->fileKeys()))->toBe(['Krk1'])
            ->and($disk->warnings())->toHaveCount(1)
            ->and($disk->warnings()[0])->toContain('broken');
    });
});

describe('a detached import', function () {
    // Pre:  $root is a directory; $origin overrides the record's fields; $raw, when given, is written instead
    // Post: returns the package {handle, category, dir} of a new <root>/<handle> holding that figma.origin.json
    $detached = static function (string $root, string $handle, array $origin = [], ?string $raw = null): array {
        mkdir("{$root}/{$handle}", 0775, true);
        $data = $origin + Detach::origin($handle, ['fileKey' => '8VW2gunA28l3ZGMtMl1Y9X', 'fileName' => 'Editor style guide', 'nodeId' => '98:113'], '2026-11-09');
        file_put_contents("{$root}/{$handle}/" . ImportCatalog::ORIGIN, $raw ?? Artifact::encode($data));

        return ['handle' => $handle, 'category' => 'modules', 'dir' => "{$root}/{$handle}"];
    };

    it('is no import, but keeps the Figma file it came from', function () use ($detached) {
        $root = fl_fg_temp();
        $catalog = ImportCatalog::build([$detached($root, 'home-pricing'), fl_ic_package($root, 'ilumnia-hero', 'modules'), fl_ic_handmade($root, 'key-figures', 'modules')]);

        expect($catalog->importOf('home-pricing'))->toBeNull()
            ->and($catalog->handles())->toBe(['ilumnia-hero'])
            ->and(array_column($catalog->imports(), 'fileKey'))->toBe(['aBO6tKTGKPyZFnKAWRG9Vn'])
            ->and($catalog->originOf('home-pricing'))->toBe(['fileKey' => '8VW2gunA28l3ZGMtMl1Y9X', 'fileName' => 'Editor style guide', 'nodeId' => '98:113', 'detached' => true])
            ->and($catalog->originOf('ilumnia-hero'))->toBe(['fileKey' => 'aBO6tKTGKPyZFnKAWRG9Vn', 'fileName' => 'Ilumnia', 'nodeId' => '1:2', 'detached' => false])
            ->and($catalog->originOf('key-figures'))->toBeNull()
            ->and($catalog->warnings())->toBe([]);
    });

    it('names an unreadable record in a warning and keeps no origin for it', function (array $origin, ?string $raw, string $why) use ($detached) {
        $root = fl_fg_temp();
        $catalog = ImportCatalog::build([$detached($root, 'home-pricing', $origin, $raw)]);

        expect($catalog->originOf('home-pricing'))->toBeNull()
            ->and($catalog->warnings())->toBe([])
            ->and($catalog->originWarnings())->toHaveCount(1)
            ->and($catalog->originWarnings()[0])->toContain($why);
    })->with([
        'not JSON' => [[], 'nope', 'cannot be read'],
        'another handle' => [['handle' => 'home-hero'], null, 'it is the record of "home-hero"'],
        'no file key' => [['source' => ['fileName' => 'X', 'nodeId' => '1:2']], null, 'no Figma file key'],
    ]);

    it('stays out of what the import line reads: onDisk() names no broken record among its warnings', function () use ($detached) {
        $root = fl_fg_temp();
        $detached($root, 'home-pricing-2', ['handle' => 'home-pricing']);
        $catalog = ImportCatalog::onDisk($root);

        expect($catalog->warnings())->toBe([])
            ->and($catalog->originWarnings())->toHaveCount(1)
            ->and($catalog->imports())->toBe([]);
    });

    it('reads no record behind a lock that cannot be read: the lock\'s warning stands, and no origin', function () use ($detached) {
        $root = fl_fg_temp();
        $package = fl_ic_package($root, 'home-pricing', 'modules', raw: 'not a lock');
        Artifact::write("{$root}/home-pricing/" . ImportCatalog::ORIGIN, Detach::origin('home-pricing', ['fileKey' => '8VW2gunA28l3ZGMtMl1Y9X', 'fileName' => 'Editor style guide', 'nodeId' => '98:113'], '2026-11-09'));
        $catalog = ImportCatalog::build([$package]);

        expect($catalog->warnings())->toHaveCount(1)
            ->and($catalog->warnings()[0])->toContain('The Figma lock')
            ->and($catalog->originOf('home-pricing'))->toBeNull()
            ->and($catalog->originWarnings())->toBe([]);
    });

    it('takes the lock when a package holds both, since it is still an import', function () use ($detached) {
        $root = fl_fg_temp();
        $package = fl_ic_package($root, 'home-pricing', 'modules', ['fileKey' => 'KrkP1G5sLn8BNfmwEgMTyo', 'fileName' => 'Area']);
        file_put_contents("{$root}/home-pricing/" . ImportCatalog::ORIGIN, Artifact::encode(Detach::origin('home-pricing', ['fileKey' => '8VW2gunA28l3ZGMtMl1Y9X', 'fileName' => 'Editor style guide', 'nodeId' => '98:113'], '2026-11-09')));
        $catalog = ImportCatalog::build([$package]);

        expect($catalog->importOf('home-pricing'))->toBe('KrkP1G5sLn8BNfmwEgMTyo')
            ->and($catalog->originOf('home-pricing')['detached'])->toBeFalse();
    });
});

it('names a package\'s build by the files a reviewer judges, not by its lock, overrides or measurements (launch decision 14)', function () {
    $dir = sys_get_temp_dir() . '/fl-build-' . bin2hex(random_bytes(4));
    mkdir("{$dir}/templates", 0777, true);
    mkdir("{$dir}/verify");
    file_put_contents("{$dir}/component.php", '<?php return [];');
    file_put_contents("{$dir}/templates/default.twig", '<div></div>');
    $first = ImportCatalog::buildOf($dir);
    file_put_contents("{$dir}/figma.lock.json", '{}');
    file_put_contents("{$dir}/overrides.json", '{}');
    file_put_contents("{$dir}/verify/fidelity.json", '{}');
    $same = ImportCatalog::buildOf($dir);
    file_put_contents("{$dir}/templates/default.twig", '<section></section>');

    expect($same)->toBe($first)
        ->and(ImportCatalog::buildOf($dir))->not->toBe($first);
});

it('caches buildOf() by file mtime and size across requests and invalidates when files change', function () {
    require_once dirname(__DIR__, 2) . '/vendor/yiisoft/yii2/Yii.php';
    $cache = new class () extends \yii\caching\ArrayCache {
        public int $sets = 0;

        protected function setValue($key, $value, $duration): bool
        {
            $this->sets++;

            return parent::setValue($key, $value, $duration);
        }
    };
    $dir = fl_fg_temp() . '/cached-pkg';
    mkdir("{$dir}/samples", 0777, true);
    file_put_contents("{$dir}/component.php", '<?php return [];');
    $sample = "{$dir}/samples/hero.png";
    file_put_contents($sample, 'PNG_BYTES_1');
    $mtime = filemtime($sample);

    ImportCatalog::resetBuildCache();
    $first = ImportCatalog::buildOf($dir, $cache);
    expect($cache->sets)->toBe(1);

    // Overwrite with identical size and restore identical mtime: a new request hits the cache without re-hashing.
    file_put_contents($sample, 'PNG_BYTES_2');
    touch($sample, (int) $mtime);
    clearstatcache(true, $sample);
    ImportCatalog::resetBuildCache();
    expect(ImportCatalog::buildOf($dir, $cache))->toBe($first)
        ->and($cache->sets)->toBe(1);

    // Changing mtime invalidates the cache and recomputes the hash.
    touch($sample, (int) $mtime + 2);
    clearstatcache(true, $sample);
    ImportCatalog::resetBuildCache();
    $afterMtime = ImportCatalog::buildOf($dir, $cache);
    expect($afterMtime)->not->toBe($first)
        ->and($cache->sets)->toBe(2);

    // Changing size invalidates the cache too.
    file_put_contents($sample, 'PNG_BYTES_LONGER');
    ImportCatalog::resetBuildCache();
    expect(ImportCatalog::buildOf($dir, $cache))->not->toBe($afterMtime)
        ->and($cache->sets)->toBe(3);
});
