<?php

use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\FigmaFoundations;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\TextTokens;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;
use celo4ever\fieldslibrary\figma\build\PackageBuilder;
use celo4ever\fieldslibrary\figma\extract\FigmaSource;
use celo4ever\fieldslibrary\figma\extract\SnapshotBuilder;
use celo4ever\fieldslibrary\figma\interpret\Interpreter;
use celo4ever\fieldslibrary\figma\model\Modeler;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use celo4ever\fieldslibrary\figma\translate\Translator;
use celo4ever\fieldslibrary\figma\translate\Vocabulary;

// Helpers of the Figma importer tests (docs/internal/figma/PLAN.md §2). The fixtures are real Figma snapshots,
// tests/fixtures/figma/<name>/snapshot.json, frozen from figma/pull, run against the foundations and map they were
// installed with; the synthetic snapshots of the module tests are of the test file 'k', whose foundations are
// fl_fg_foundations(), over the default Brand, so no golden moves with this site's Brand.

// Pre:  none
// Post: returns the registry built from src/controls with the default token sets, built once
function fl_fg_registry(): Registry
{
    static $registry = null;

    return $registry ??= RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls'), TokenSets::defaults());
}

// Text sizes the synthetic texts use, each with a text style of its own in fl_fg_foundations() ('Test/Size <n>',
// its size variable 'size/<n>' the same in every mode); 16 is Typography/Body/Normal's and 56 Heading 1's.
const FL_FG_SIZES = [12, 14, 18, 20, 24, 30, 32, 36, 40, 47, 48];

// The spacing and radius variables of fl_fg_foundations(), by px: 'space/<n>' (id V:s<n>) and 'radius/<n>' (V:r<n>),
// with radius/full at 9999 (V:rfull).
const FL_FG_SPACING = [4, 8, 12, 16, 24, 25, 32, 40, 48, 52, 64, 254, 412];

const FL_FG_RADII = [8, 10, 16, 24];

// The colour variables of fl_fg_foundations(): id => [name, hex].
const FL_FG_COLORS = [
    'V:ink' => ['black/ink', '#051b1d'],
    'V:black' => ['black', '#000000'],
    'V:white' => ['white', '#ffffff'],
    'V:grey' => ['neutral/100', '#e6e6e6'],
    'V:mist' => ['neutral/200', '#d9dbe3'],
];

// Pre:  none
// Post: returns the Figma foundations section of the test file 'k' (FigmaFoundations, J3), built once: the colours
//       of FL_FG_COLORS; a type collection with Desktop and Mobile modes (heading/h1 56/36, body/normal 16, and
//       size/<n> for FL_FG_SIZES); the spacing variables of FL_FG_SPACING (412 px beyond the Tailwind scale); the
//       radius variables of FL_FG_RADII and radius/full, scoped to corners; and the text styles Heading 1, Normal,
//       Eyebrow (body/normal, upper case), Plain (22 px, no size variable) and Test/Size <n>
function fl_fg_foundations(): array
{
    static $figma = null;
    if ($figma !== null) {
        return $figma;
    }
    $variables = [];
    foreach (FL_FG_COLORS as $id => [$name, $hex]) {
        $variables[] = ['id' => $id, 'name' => $name, 'type' => 'COLOR', 'collection' => 'C:color', 'values' => ['c0' => $hex]];
    }
    $variables[] = ['id' => 'V:h1', 'name' => 'heading/h1', 'type' => 'FLOAT', 'collection' => 'C:type', 'values' => ['d' => 56, 'm' => 36]];
    $variables[] = ['id' => 'V:body', 'name' => 'body/normal', 'type' => 'FLOAT', 'collection' => 'C:type', 'values' => ['d' => 16, 'm' => 16]];
    $styles = [
        ['name' => 'Typography/Headings/Heading 1', 'family' => 'Manrope', 'style' => 'Bold', 'size' => 56, 'sizeVariable' => 'V:h1', 'lineHeight' => ['unit' => 'PERCENT', 'value' => 110], 'letterSpacing' => ['unit' => 'PERCENT', 'value' => 0]],
        ['name' => 'Typography/Body/Normal', 'family' => 'Manrope', 'style' => 'Regular', 'size' => 16, 'sizeVariable' => 'V:body', 'lineHeight' => ['unit' => 'PERCENT', 'value' => 140], 'letterSpacing' => ['unit' => 'PERCENT', 'value' => 0]],
        ['name' => 'Typography/Body/Eyebrow', 'family' => 'Manrope', 'style' => 'Bold', 'size' => 16, 'sizeVariable' => 'V:body', 'lineHeight' => ['unit' => 'PERCENT', 'value' => 140], 'letterSpacing' => ['unit' => 'PERCENT', 'value' => 0], 'textCase' => 'UPPER'],
        ['name' => 'Typography/Brand/Plain', 'family' => 'Manrope', 'style' => 'Regular', 'size' => 22, 'sizeVariable' => null, 'lineHeight' => ['unit' => 'AUTO'], 'letterSpacing' => ['unit' => 'PERCENT', 'value' => 0]],
    ];
    foreach (FL_FG_SIZES as $px) {
        $variables[] = ['id' => "V:size{$px}", 'name' => "size/{$px}", 'type' => 'FLOAT', 'collection' => 'C:type', 'values' => ['d' => $px, 'm' => $px]];
        $styles[] = ['name' => "Test/Size {$px}", 'family' => 'Inter', 'style' => 'Regular', 'size' => $px, 'sizeVariable' => "V:size{$px}", 'lineHeight' => ['unit' => 'AUTO'], 'letterSpacing' => ['unit' => 'PERCENT', 'value' => 0]];
    }
    foreach (FL_FG_SPACING as $px) {
        $variables[] = ['id' => "V:s{$px}", 'name' => "space/{$px}", 'type' => 'FLOAT', 'collection' => 'C:space', 'scopes' => ['GAP'], 'values' => ['s0' => $px]];
    }
    foreach ([...FL_FG_RADII, 'full'] as $px) {
        $variables[] = ['id' => "V:r{$px}", 'name' => "radius/{$px}", 'type' => 'FLOAT', 'collection' => 'C:radius', 'scopes' => ['CORNER_RADIUS'], 'values' => ['r0' => $px === 'full' ? 9999 : $px]];
    }

    return $figma = FigmaFoundations::fromExport([
        'schema' => FigmaFoundations::SCHEMA,
        'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'exportedAt' => '2026-10-20'],
        'collections' => [
            ['id' => 'C:color', 'name' => 'Colors', 'defaultModeId' => 'c0', 'modes' => [['id' => 'c0', 'name' => 'Default']]],
            ['id' => 'C:type', 'name' => 'Font Size', 'defaultModeId' => 'd', 'modes' => [['id' => 'd', 'name' => 'Desktop'], ['id' => 'm', 'name' => 'Mobile']]],
            ['id' => 'C:space', 'name' => 'Spacing', 'defaultModeId' => 's0', 'modes' => [['id' => 's0', 'name' => 'Mode 1']]],
            ['id' => 'C:radius', 'name' => 'Radius', 'defaultModeId' => 'r0', 'modes' => [['id' => 'r0', 'name' => 'Default']]],
        ],
        'variables' => $variables,
        'textStyles' => $styles,
    ])['figma'];
}

// Pre:  none
// Post: returns the registry built from src/controls with fl_fg_foundations()' tokens, built once
function fl_fg_figma_registry(): Registry
{
    static $registry = null;

    return $registry ??= RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls'), TokenSets::fromBrand(TextTokens::sectionModel(fl_fg_foundations())));
}

// Pre:  none
// Post: returns a vocabulary whose registry and Brand variables hold fl_fg_foundations()' tokens
function fl_fg_figma_vocabulary(): Vocabulary
{
    static $vocabulary = null;

    return $vocabulary ??= new Vocabulary(fl_fg_figma_registry(), BrandCss::vars(TextTokens::sectionModel(fl_fg_foundations())));
}

// Pre:  none
// Post: returns the snapshot styles map of the test file's text styles: style id => {name, type TEXT}, S:h1
//       Heading 1, S:body Normal, S:eyebrow Eyebrow, S:plain Plain and S:<n> Test/Size <n>
function fl_fg_style_map(): array
{
    $map = ['S:h1' => 'Typography/Headings/Heading 1', 'S:body' => 'Typography/Body/Normal', 'S:eyebrow' => 'Typography/Body/Eyebrow', 'S:plain' => 'Typography/Brand/Plain'];
    foreach (FL_FG_SIZES as $px) {
        $map["S:{$px}"] = "Test/Size {$px}";
    }

    return array_map(static fn (string $name): array => ['name' => $name, 'type' => 'TEXT'], $map);
}

// Pre:  $node is a REST node of the test file
// Post: returns it declared as the design contract asks (C4), recursively: each solid fill and stroke of one of
//       FL_FG_COLORS bound to its variable; a node with no boundVariables of its own gets its paddings and gaps of
//       FL_FG_SPACING (a 1 px gap is a hairline) and its corner radii of FL_FG_RADII, or 9999, bound to their
//       variables; a text with no styles of its own takes the text style of its size (fl_fg_style_map()). What a
//       test leaves undeclared on purpose (a boundVariables or styles key of its own, a value without a variable)
//       stays so
function fl_fg_declare(array $node): array
{
    $hexes = array_flip(array_column(FL_FG_COLORS, 1));
    $ids = array_keys(FL_FG_COLORS);
    foreach (['fills', 'strokes'] as $key) {
        foreach (is_array($node[$key] ?? null) ? $node[$key] : [] as $i => $paint) {
            if (is_array($paint) && ($paint['type'] ?? null) === 'SOLID' && !isset($paint['boundVariables']) && is_array($paint['color'] ?? null)) {
                $hex = \celo4ever\fieldslibrary\figma\interpret\Normalize::hex($paint['color']);
                if (isset($hexes[$hex])) {
                    $node[$key][$i]['boundVariables'] = ['color' => ['type' => 'VARIABLE_ALIAS', 'id' => $ids[$hexes[$hex]]]];
                }
            }
        }
    }
    if (!array_key_exists('boundVariables', $node)) {
        $bound = [];
        foreach (['paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'itemSpacing', 'counterAxisSpacing', 'gridColumnGap', 'gridRowGap'] as $key) {
            $px = $node[$key] ?? null;
            if ((is_int($px) || is_float($px)) && in_array($px, FL_FG_SPACING, false)) {
                $bound[$key] = ['type' => 'VARIABLE_ALIAS', 'id' => 'V:s' . (int) $px];
            }
        }
        $radii = is_array($node['rectangleCornerRadii'] ?? null) ? $node['rectangleCornerRadii'] : array_fill(0, 4, $node['cornerRadius'] ?? 0);
        foreach (['topLeftRadius', 'topRightRadius', 'bottomRightRadius', 'bottomLeftRadius'] as $i => $key) {
            $px = $radii[$i] ?? 0;
            if ($px == 9999 || in_array($px, FL_FG_RADII, false)) {
                $bound[$key] = ['type' => 'VARIABLE_ALIAS', 'id' => $px == 9999 ? 'V:rfull' : 'V:r' . (int) $px];
            }
        }
        if ($bound !== []) {
            $node['boundVariables'] = $bound;
        }
    }
    if (($node['type'] ?? null) === 'TEXT' && !array_key_exists('styles', $node)) {
        $size = $node['style']['fontSize'] ?? 16;
        $style = match (true) {
            $size == 16 => 'S:body',
            $size == 56 => 'S:h1',
            in_array($size, FL_FG_SIZES, false) => 'S:' . (int) $size,
            default => null,
        };
        if ($style !== null) {
            $node['styles'] = ['text' => $style];
        }
    }
    foreach (is_array($node['children'] ?? null) ? $node['children'] : [] as $i => $child) {
        if (is_array($child)) {
            $node['children'][$i] = fl_fg_declare($child);
        }
    }

    return $node;
}

// The fixtures frozen from bought or Community design kits (Ilumnia, Area, and the kit cases built on Ilumnia's
// foundations) and their design systems' files: their licences forbid redistributing them, so the makers' private
// repository holds them, cloned at docs/internal/, under fixtures/figma/. So do the plugin website's six imports
// frozen after its first public ones: most of their images hold others' work (a kit's art, stock photos, Figma's
// logo), and the public ones are what the tests of an installed site's imports list.
const FL_FG_PRIVATE = '~^(ilumnia-|area-|kit-|home-(branding|figma|intro|modular|reuse|templates)(/|$)|(foundations|map|presets)-(ilumnia|area)\.json|brands/(ilumnia|area)\.json|styles/|sync/)~';

// Pre:  $name is a path, or a glob pattern, under the Figma fixtures
// Post: returns it in tests/fixtures/figma, or for a kit's fixture (FL_FG_PRIVATE) in the private repository's
//       docs/internal/fixtures/figma; a running test that names a kit's fixture where that repository is not cloned
//       is skipped
function fl_fg_fixture(string $name): string
{
    if (preg_match(FL_FG_PRIVATE, $name) !== 1) {
        return dirname(__DIR__) . '/fixtures/figma/' . $name;
    }
    $private = dirname(__DIR__, 2) . '/docs/internal/fixtures/figma';
    if (!is_dir($private) && \Pest\TestSuite::getInstance()->test instanceof \PHPUnit\Framework\TestCase) {
        test()->markTestSkipped('It reads a design kit\'s fixture, which only the makers\' private repository holds (docs/internal/).');
    }

    return "{$private}/{$name}";
}

// Pre:  $name is a fixture of fl_fg_cases(), or a kit's fixture
// Post: returns its [handle, display name, design system]; a running test is skipped where a kit's fixture is not
//       cloned (fl_fg_fixture())
function fl_fg_fixture_case(string $name): array
{
    fl_fg_fixture($name);

    return fl_fg_cases()[$name];
}

// Pre:  $pattern is a glob pattern under the Figma fixtures, matching public and private ones alike
// Post: returns its matches among the public fixtures, then among the private ones where they are cloned
function fl_fg_glob(string $pattern): array
{
    return [...glob(dirname(__DIR__) . '/fixtures/figma/' . $pattern) ?: [], ...glob(dirname(__DIR__, 2) . '/docs/internal/fixtures/figma/' . $pattern) ?: []];
}

// Pre:  as fl_fg_fixture()
// Post: returns its snapshot
function fl_fg_snapshot(string $name): array
{
    return Artifact::read(fl_fg_fixture($name) . '/snapshot.json', SnapshotBuilder::SCHEMA);
}

// Pre:  none
// Post: returns the fixture cases, name => [handle, display name, design system], read from every fixture's
//       fixture.json (figma-fixture@1), sorted by name; the bench reads the same files
function fl_fg_cases(): array
{
    static $cases = null;
    if ($cases === null) {
        $cases = [];
        foreach (fl_fg_glob('*/fixture.json') as $file) {
            $fixture = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $cases[basename(dirname($file))] = [$fixture['handle'], $fixture['name'], $fixture['system']];
        }
        ksort($cases);
    }

    return $cases;
}

// Pre:  $system names a design system whose fixtures are frozen here: foundations-<system>.json and
//       map-<system>.json
// Post: returns the context its fixtures run in, as the site imports them, built once: 'figma', its foundations
//       (the file the Brand is loaded from, BRAND-TOKENS §5); 'registry' and 'vocabulary', holding the tokens of the
//       default Brand loaded with them (TextTokens::sectionModel());
//       'mapping', the site's map.json frozen with the fixtures (the button and link sets' style presets, J8)
function fl_fg_system(string $system): array
{
    static $contexts = [];
    if (!isset($contexts[$system])) {
        $figma = FigmaFoundations::fromExport(json_decode((string) file_get_contents(fl_fg_fixture("foundations-{$system}.json")), true, 512, JSON_THROW_ON_ERROR))['figma'];
        $model = TextTokens::sectionModel($figma);
        $registry = RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls'), TokenSets::fromBrand($model));
        $contexts[$system] = [
            'figma' => $figma,
            'registry' => $registry,
            'vocabulary' => new Vocabulary($registry, BrandCss::vars($model)),
            'mapping' => \celo4ever\fieldslibrary\figma\Pipeline::mapping(fl_fg_fixture("map-{$system}.json")),
        ];
    }

    return $contexts[$system];
}

// Pre:  none
// Post: returns the context the prepared Ilumnia copy's fixtures (ilumnia-*, kit-*) run in (fl_fg_system())
function fl_fg_ilumnia(): array
{
    return fl_fg_system('ilumnia');
}

// Pre:  as fl_fg_fixture(), a fixture of fl_fg_cases(); $handle and $display name the component; $snapshot, when
//       given, replaces the fixture's (its images and icons still the fixture's); $overrides is an overrides.json
//       document's corrections ({interpret?, model?})
// Post: returns every module's output for the fixture, read by its declarations (D11) in the context of its design
//       system (fl_fg_system()): structure, styles, content and package (path => contents)
function fl_fg_run(string $name, string $handle, string $display, ?array $snapshot = null, array $overrides = []): array
{
    $snapshot ??= fl_fg_snapshot($name);
    $context = fl_fg_system(fl_fg_cases()[$name][2] ?? 'ilumnia');
    $pipeline = new \celo4ever\fieldslibrary\figma\Pipeline($context['vocabulary'], $context['mapping'], $context['figma']);
    // Build reads the plan's documents as Pipeline::plan() writes them (keys sorted), as the site's build does.
    $plan = array_map(static fn (array $doc): array => json_decode(Artifact::encode($doc), true, 512, JSON_THROW_ON_ERROR), $pipeline->run($snapshot, $handle, $display, $overrides));
    $dir = fl_fg_fixture($name);
    $read = static fn (string $path): ?string => is_file("{$dir}/{$path}") ? (string) file_get_contents("{$dir}/{$path}") : null;
    $samples = \celo4ever\fieldslibrary\figma\build\SampleImages::of($plan['structure'], $snapshot, $read);
    $icons = \celo4ever\fieldslibrary\figma\build\Icons::of($plan['structure'], $snapshot, $read);

    return $plan + ['package' => PackageBuilder::build($plan['structure'], $plan['styles'], $plan['content'], Artifact::hash($snapshot), $samples, $icons)];
}

// Pre:  none
// Post: returns true when FL_UPDATE_GOLDENS=1 asks to rewrite the goldens
function fl_fg_updating(): bool
{
    return getenv('FL_UPDATE_GOLDENS') === '1';
}

// Pre:  none
// Post: returns the path of a new temporary directory (not created yet), which is deleted with everything in it when
//       the test process ends
function fl_fg_temp(): string
{
    static $dirs = null;
    if ($dirs === null) {
        $dirs = new ArrayObject();
        register_shutdown_function(static function () use ($dirs): void {
            foreach ($dirs as $dir) {
                fl_fg_remove_tree($dir);
            }
        });
    }
    $dir = sys_get_temp_dir() . '/fl-figma-' . bin2hex(random_bytes(6));
    $dirs[] = $dir;

    return $dir;
}

// Pre:  none
// Post: $dir and everything under it are deleted, when it exists
function fl_fg_remove_tree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($dir);
}

// Pre:  $files are PackageBuilder::build()'s files of component $handle
// Post: returns a new temporary directory <tmp>/<handle> holding them, as a site package would (fl_fg_temp())
function fl_fg_write_package(string $handle, array $files): string
{
    $dir = fl_fg_temp() . '/' . $handle;
    foreach ($files as $path => $body) {
        if (!is_dir(dirname("{$dir}/{$path}"))) {
            mkdir(dirname("{$dir}/{$path}"), 0775, true);
        }
        file_put_contents("{$dir}/{$path}", $body);
    }

    return $dir;
}

// Pre:  $files are PackageBuilder::build()'s files of component $handle; $assets maps an asset uid to its
//       AssetView (a sample image's, as SampleAssets installs it); $registry is the one it was imported against
//       (fl_fg_figma_registry() by default)
// Post: returns its default preset rendered in preview mode with no DB: the package as the only component
//       (its templates under _fl/, as the site's template root has them, in a temporary directory deleted when it
//       is rendered), its preset the only one
function fl_fg_preview(string $handle, array $files, array $assets = [], ?Registry $registry = null): string
{
    $root = fl_fg_temp();
    foreach ($files as $path => $body) {
        $file = "{$root}/_fl/{$handle}/{$path}";
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0775, true);
        }
        file_put_contents($file, $body);
    }
    $entry = json_decode($files['presets/default.json'], true, 512, JSON_THROW_ON_ERROR);
    $preset = new \celo4ever\fieldslibrary\presets\Preset($entry['uid'], $handle, $entry['variant'], $entry['handle'], $entry['name'], 1, $entry['settings'], $entry['sortOrder'], \celo4ever\fieldslibrary\presets\Preset::SOURCE_DEFAULT, null, isDefault: true);
    $harness = \celo4ever\fieldslibrary\tests\Render\Support\RenderHarness::make([
        'presets' => new \celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource([$preset]),
        'library' => new \celo4ever\fieldslibrary\manifest\ComponentLibrary($registry ?? fl_fg_figma_registry(), ["{$root}/_fl/{$handle}"]),
        'overrideDir' => $root,
        'assets' => new \celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource($assets),
    ]);

    $html = (string) $harness->engine->renderPreset($handle, $preset, ['mode' => 'preview']);
    fl_fg_remove_tree($root);

    return $html;
}

// Pre:  none
// Post: returns the codes of the catalogue, docs/figma/CONTRACTS.md §11, in its order
function fl_fgc_catalogue(): array
{
    $contracts = (string) file_get_contents(dirname(__DIR__, 2) . '/docs/figma/CONTRACTS.md');
    $section = substr($contracts, (int) strpos($contracts, "\n## 11. Issue codes"));
    $section = substr($section, 0, strpos($section, "\n## 12.") ?: null);
    preg_match_all('/^\| `([a-z]+(?:\.[a-z0-9_]+)+)` \|/m', $section, $m);

    return $m[1];
}

// Pre:  none
// Post: returns the sorted, unique codes the PHP sources under src/figma hold as string literals (comments left
//       out): '<module>.<topic>.<what>' of a module that reports, or 'contract.<rule>'
function fl_fgc_emitted(): array
{
    $codes = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src/figma', FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
            if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) {
                $value = substr($token[1], 1, -1);
                if (preg_match('/^(?:(?:interpret|translate|model|styles)\.[a-z0-9_]+\.[a-z0-9_]+|contract\.[a-z_]+)$/D', $value) === 1) {
                    $codes[$value] = true;
                }
            }
        }
    }
    $codes = array_keys($codes);
    sort($codes);

    return $codes;
}

// Pre:  none
// Post: returns {codes, calls, checked} of src/figma/validate/ContractValidator.php (comments left out): the sorted,
//       unique codes it emits, 'contract.' and the literal rule of each $this->add( or the literal 'code' of each
//       finding it passes to find(), since it builds them at run time and fl_fgc_emitted() sees no literal of them;
//       how many $this->add( calls it makes, and how many of them the codes account for: a literal rule, or
//       $finding['code'], flush() relaying a finding whose code is one of those literals
function fl_fgc_validator_codes(): array
{
    $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/figma/validate/ContractValidator.php');
    $tokens = array_values(array_filter(token_get_all($source), static fn (mixed $t): bool => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    $literal = static fn (mixed $t): bool => is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING;
    $codes = [];
    $calls = 0;
    $checked = 0;
    foreach ($tokens as $i => $token) {
        $call = is_array($token) && $token[1] === '$this' && is_array($tokens[$i + 1] ?? null) && $tokens[$i + 1][0] === T_OBJECT_OPERATOR
            && is_array($tokens[$i + 2] ?? null) && $tokens[$i + 2][1] === 'add' && ($tokens[$i + 3] ?? null) === '(';
        if ($call) {
            $calls++;
            if ($literal($tokens[$i + 4] ?? null) && ($tokens[$i + 5] ?? null) === ',') {
                $checked++;
                $codes['contract.' . substr($tokens[$i + 4][1], 1, -1)] = true;
            } elseif (is_array($tokens[$i + 4] ?? null) && $tokens[$i + 4][1] === '$finding' && ($tokens[$i + 5] ?? null) === '['
                && is_array($tokens[$i + 6] ?? null) && $tokens[$i + 6][1] === "'code'" && ($tokens[$i + 7] ?? null) === ']' && ($tokens[$i + 8] ?? null) === ',') {
                $checked++;
            }
        }
        if ($literal($token) && $token[1] === "'code'" && is_array($tokens[$i + 1] ?? null) && $tokens[$i + 1][0] === T_DOUBLE_ARROW && $literal($tokens[$i + 2] ?? null)) {
            $codes['contract.' . substr($tokens[$i + 2][1], 1, -1)] = true;
        }
    }
    $codes = array_keys($codes);
    sort($codes);

    return ['codes' => $codes, 'calls' => $calls, 'checked' => $checked];
}

/**
 * A FigmaSource over recorded payloads of one file, for the tests that run Extract or the sync without the network:
 * its nodes entries by id and its GET /v1/files payload. It renders no image and has no image fill, and it records
 * every call, so a test can count them. Another file key is a 404, as Figma answers it.
 */
final class FlFgSource implements FigmaSource
{
    /** @var list<array{0: string, 1: string, 2: mixed}> [method, fileKey, ids or depth] per call, in order */
    public array $calls = [];

    // Pre:  $entries maps a node id to its REST nodes entry ({document, components?, componentSets?, styles?}), or to
    //       null for a node the file does not have; $file is the file's GET /v1/files payload ({name, version,
    //       lastModified, document?, componentSets?}), whatever depth it was recorded at; $svgs maps a node id to
    //       its SVG markup
    // Post: the source answers for file $fileKey
    public function __construct(private readonly array $entries, private readonly array $file = [], private readonly string $fileKey = 'k', private readonly array $svgs = [])
    {
    }

    // Pre:  as FigmaSource::svgs()
    // Post: returns each id's SVG of $svgs that it has, recording the call
    public function svgs(string $fileKey, array $ids): array
    {
        $this->calls[] = ['svgs', $fileKey, $ids];
        $this->known($fileKey);

        return array_intersect_key($this->svgs, array_flip($ids));
    }

    // Pre:  as FigmaSource::nodes()
    // Post: as FigmaSource::nodes(): each id's entry, null for one the file does not have
    public function nodes(string $fileKey, array $ids): array
    {
        $this->calls[] = ['nodes', $fileKey, $ids];
        $this->known($fileKey);

        return [
            'name' => $this->file['name'] ?? 'File',
            'version' => $this->file['version'] ?? '1',
            'lastModified' => $this->file['lastModified'] ?? '2026-10-22T10:00:00Z',
            'nodes' => array_combine($ids, array_map(fn (string $id): ?array => $this->entries[$id] ?? null, $ids)),
        ];
    }

    // Pre:  as FigmaSource::images()
    // Post: returns [], recording the call
    public function images(string $fileKey, array $ids, float $scale): array
    {
        $this->calls[] = ['images', $fileKey, $ids];
        $this->known($fileKey);

        return [];
    }

    // Pre:  as FigmaSource::fills()
    // Post: returns [], recording the call
    public function fills(string $fileKey, array $refs): array
    {
        $this->calls[] = ['fills', $fileKey, $refs];
        $this->known($fileKey);

        return [];
    }

    // Pre:  as FigmaSource::file()
    // Post: returns the recorded file payload, recording the call and its depth
    public function file(string $fileKey, int $depth): array
    {
        $this->calls[] = ['file', $fileKey, $depth];
        $this->known($fileKey);

        return $this->file;
    }

    // Pre:  none
    // Post: throws \RuntimeException, as RestFigmaSource does on a 404, for a file key other than the source's
    private function known(string $fileKey): void
    {
        if ($fileKey !== $this->fileKey) {
            throw new \RuntimeException("Figma has no file {$fileKey} (404).");
        }
    }
}
