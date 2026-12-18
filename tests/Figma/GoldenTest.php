<?php

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use celo4ever\fieldslibrary\figma\verify\SampleAssetSource;
use celo4ever\fieldslibrary\figma\verify\VerifyMeta;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\packages\SampleAssets;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;

require_once __DIR__ . '/support.php';
require_once dirname(__DIR__) . '/Render/support.php';

// The importer's module goldens (docs/internal/figma/PLAN.md §2): each fixture through every module, each output
// compared with tests/fixtures/figma/<name>/expected/: structure.json (Interpret), styles.json
// (Translate), content.json (Model) and package/<handle>/ (Build). A module change shows up as a diff of
// its own golden only, and a diff in a later module's golden says how far it travels.
//
//   FL_UPDATE_GOLDENS=1 ./vendor/bin/pest tests/Figma/GoldenTest.php
// rewrites them, and deletes those the run no longer writes; review the diff before committing.

// The cases are the fixtures' fixture.json (fl_fg_cases()), each read by its declarations (D11) with the
// foundations and map its design system was installed with (fl_fg_system()), so their packages are the site's:
// - ilumnia-*: the prepared Ilumnia copy's imports (aBO6tKTGKPyZFnKAWRG9Vn, pulled 2026-10-21);
// - kit-*: cases on the copy's page «Kit / Contract cases», covering what the home does not: a section's own hover
//   with a button changing style on it and an uppercase text style (Hover banner), a wrapping list and radii by
//   variable (Tags), and a gradient overlay bound to a colour variable over an image (Overlay); since 2026-11-10 the
//   rules no import exercised: a quarter turn, a line, paintless shapes and two strokes (Shapes), justified, truncated
//   and soft-broken text (Text), an icon per version, a list whose first item is Desktop only and a rich item (List
//   versions), and a tab panel's switch (Tab switches); not installed;
// - area-*: the «Area» design system's home (KrkP1G5sLn8BNfmwEgMTyo, pulled 2026-10-24): icons, switches that
//   start off, lists inside lists, strokes over the content;
// - home-*: fields-library-web's own home page, from the «Fields Library — Editor style guide» file (8VW2gunA28l3ZGMtMl1Y9X,
//   pulled 2026-11-09), the design system editor-style-guide. Its Pricing breaks the contract: it is a contract case
//   (ContractCasesTest.php), not a fixture.
dataset('fl_fg_cases', array_map(static fn (string $name): array => [$name], array_combine(array_keys(fl_fg_cases()), array_keys(fl_fg_cases()))));

// Pre:  $dir is a fixture's expected/ directory
// Post: returns the paths, relative to $dir and sorted, of every golden file under it; a hidden file (an OS's
//       .DS_Store, which git ignores) is no golden
function fl_fg_goldens(string $dir): array
{
    $paths = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $item) {
        if ($item->isFile() && !str_starts_with($item->getFilename(), '.')) {
            $paths[] = substr($item->getPathname(), strlen($dir) + 1);
        }
    }
    sort($paths);

    return $paths;
}

// Pre:  $name is a key of fl_fg_cases()
// Post: returns every module's output for that fixture, run once per test process
function fl_fg_case(string $name): array
{
    static $runs = [];

    return $runs[$name] ??= fl_fg_run($name, fl_fg_fixture_case($name)[0], fl_fg_fixture_case($name)[1]);
}

it('matches the golden of every module', function (string $name) {
    [$handle, , $system] = fl_fg_fixture_case($name);
    $expected = fl_fg_fixture($name) . '/expected';
    $run = fl_fg_case($name);
    $files = [
        'structure.json' => Artifact::encode($run['structure']),
        'styles.json' => Artifact::encode($run['styles']),
        'content.json' => Artifact::encode($run['content']),
    ];
    foreach ($run['package'] as $path => $body) {
        $files["package/{$handle}/{$path}"] = $body;
    }

    foreach ($files as $path => $body) {
        $file = "{$expected}/{$path}";
        if (fl_fg_updating()) {
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0775, true);
            }
            file_put_contents($file, $body);
        }
        expect(is_file($file))->toBeTrue("Missing golden {$path}: run FL_UPDATE_GOLDENS=1.")
            ->and($body)->toBe((string) file_get_contents($file), "{$name}: {$path} changed");
    }
    // A golden the run no longer writes is an output that went away (a dropped preset or sample), not one that
    // still matches.
    $orphans = array_values(array_diff(fl_fg_goldens($expected), array_keys($files)));
    if (fl_fg_updating()) {
        foreach ($orphans as $path) {
            unlink("{$expected}/{$path}");
            for ($at = dirname($path); $at !== '.' && (scandir("{$expected}/{$at}") ?: []) === ['.', '..']; $at = dirname($at)) {
                rmdir("{$expected}/{$at}");
            }
        }
        $orphans = [];
    }
    expect($orphans)->toBe([], "{$name}: goldens the run no longer writes; FL_UPDATE_GOLDENS=1 deletes them.");
})->with('fl_fg_cases');

// Pre:  $value is a decoded JSON value (objects as stdClass) at $path (Artifact::MAPS' form, an index as '#' and a
//       map's key as '*' where its map is $maps'); $maps the pattern of its schema's map-typed paths
// Post: $kinds holds, for every normalized path under it, the kinds found there: 'map' for an object, 'empty' for []
function fl_fg_kinds(mixed $value, string $path, ?string $maps, array &$kinds): void
{
    // A value whose type is its own: a prop's placeholder is its kind's (a text, a link, a list of objects), a
    // decision's figma and measure what its rule measures, an issue's data values whatever it reports.
    if (preg_match('#(^|/)placeholder$|/decisions/\#/(figma|measure)$|^issues/\#/data/#', $path) !== 1) {
        if ($value instanceof stdClass) {
            $kinds[$path]['map'] = true;
        } elseif ($value === []) {
            $kinds[$path]['empty'] = true;
        }
    }
    $real = str_replace(['#', '*'], ['0', 'k'], $path);
    $isMap = $value instanceof stdClass && $maps !== null && preg_match($maps, $real) === 1;
    foreach (is_array($value) || $value instanceof stdClass ? (array) $value : [] as $key => $item) {
        $segment = is_array($value) ? '#' : ($isMap ? '*' : str_replace('/', '%2F', (string) $key));
        fl_fg_kinds($item, ($path === '' ? '' : "{$path}/") . $segment, $maps, $kinds);
    }
}

it('writes every map-typed field as an object, an empty one as {} (CONTRACTS §1)', function () {
    $kinds = [];
    foreach (array_keys(fl_fg_cases()) as $name) {
        $dir = fl_fg_fixture($name) . '/expected';
        foreach (['structure.json', 'styles.json', 'content.json', ...array_map(static fn (string $f): string => 'package/' . fl_fg_fixture_case($name)[0] . "/{$f}", ['content-model.json', 'figma.lock.json'])] as $file) {
            $document = json_decode((string) file_get_contents("{$dir}/{$file}"));
            $patterns = Artifact::MAPS[$document->schema] ?? [];
            $maps = $patterns === [] ? null : '#^(?:' . implode('|', $patterns) . ')$#D';
            $kinds[$document->schema] ??= [];
            fl_fg_kinds($document, '', $maps, $kinds[$document->schema]);
        }
    }
    // A path that is an object in one document and [] in another is a map an empty one of which is written as a
    // list: its schema must declare it.
    $mixed = [];
    foreach ($kinds as $schema => $paths) {
        foreach ($paths as $path => $found) {
            if (isset($found['map'], $found['empty'])) {
                $mixed[] = "{$schema} {$path}";
            }
        }
    }

    expect($mixed)->toBe([])
        ->and(array_keys($kinds))->toEqualCanonicalizing(['figma-structure@1', 'figma-styles@1', 'figma-content@1', 'figma-content-model@1', 'figma-lock@1']);
});

it('builds a package the plugin loads, whose preset validates and whose tree is the structure and the parts Translate styles', function (string $name) {
    [$handle, , $system] = fl_fg_fixture_case($name);
    $library = new ComponentLibrary(fl_fg_system($system)['registry'], [fl_fg_fixture($name) . "/expected/package/{$handle}"]);
    $run = fl_fg_case($name);
    $preset = json_decode($run['package']['presets/default.json'], true, 512, JSON_THROW_ON_ERROR);
    $definition = $library->get($handle);
    // Pre:  $props are content props keyed by their path below $prefix
    // Post: returns their paths in order, each list's item props (and theirs, a list in a list) after it
    $paths = static function (array $props, string $prefix = '') use (&$paths): array {
        $out = [];
        foreach ($props as $key => $prop) {
            $out = [...$out, "{$prefix}{$key}", ...$paths($prop['items'] ?? [], "{$prefix}{$key}.")];
        }

        return $out;
    };
    $props = $paths($run['content']['props']);
    $structure = array_column($run['structure']['nodes'], 'id');
    $tree = $definition->nodeIds('default');

    // Beside the structure's nodes, in their order, the tree holds the elements Build writes for them (a list's
    // element, a drawing, a video's controls, P15), each one a node Translate gives its values.
    expect(array_values(array_intersect($tree, $structure)))->toBe($structure)
        ->and(array_diff($tree, $structure, array_keys($run['styles']['nodes'])))->toBe([])
        ->and($library->validate($handle, 'default', $preset['settings'])->errors())->toBe([])
        ->and(array_keys($definition->props()))->toBe($props);
    foreach (preg_grep('#^presets/#', array_keys($run['package'])) as $file) {
        $settings = json_decode($run['package'][$file], true, 512, JSON_THROW_ON_ERROR)['settings'];
        expect($library->validate($handle, 'default', $settings)->errors())->toBe([], "{$file} does not validate");
    }
})->with('fl_fg_cases');

it('renders its default preset in preview with no DB, every node in the tree but those their switch hides in every item', function (string $name) {
    [$handle, , $system] = fl_fg_fixture_case($name);
    $run = fl_fg_case($name);
    $html = fl_fg_preview($handle, $run['package'], [], fl_fg_system($system)['registry']);
    preg_match_all('/data-fl-node="([^"]+)"/', $html, $m);
    // A layer a BOOLEAN switches off in the design (C3) previews where an item switches it on, as Figma shows it.
    $shownSomewhere = [];
    foreach ($run['structure']['nodes'] as $node) {
        foreach ($node['list']['items'] ?? [] as $item) {
            foreach ($item['shown'] ?? [] as $id => $shown) {
                $shownSomewhere[$id] = ($shownSomewhere[$id] ?? false) || $shown;
            }
        }
    }
    // A layer inside a switched one (the badge's label) renders wherever that switch shows its layer.
    $byId = array_column($run['structure']['nodes'], null, 'id');
    $switched = static function (string $id) use ($byId): ?string {
        for ($at = $id; $at !== null; $at = $byId[$at]['parent'] ?? null) {
            if (isset($byId[$at]['references']['visible'])) {
                return $at;
            }
        }

        return null;
    };
    $expected = array_values(array_filter(array_keys($byId), static function (string $id) use ($byId, $shownSomewhere, $switched): bool {
        $switch = $switched($id);

        return ($byId[$id]['shown'] ?? true) !== false || ($shownSomewhere[$id] ?? false) || ($switch !== null && ($shownSomewhere[$switch] ?? false));
    }));

    // Which nodes render; a switched node first renders in the first item that shows it (Area's cross, in the second
    // column), so the order is the tree's only up to the switches, which the package test checks.
    // The elements Build writes for a node (a drawing, a list, a video's controls, P15) render as nodes of their own.
    $rendered = array_values(array_unique($m[1]));
    expect($html)->toContain("data-fl-component=\"{$handle}\"")
        ->and(array_values(array_intersect($rendered, array_keys($byId))))->toEqualCanonicalizing($expected)
        ->and(array_values(array_diff($rendered, array_keys($byId), array_keys($run['styles']['nodes']))))->toBe([]);
})->with('fl_fg_cases');

it('ships a Figma image as the sample its presets preview with, at a uid every site shares (I4h)', function () {
    $run = fl_fg_case('ilumnia-about');
    $uid = \celo4ever\fieldslibrary\packages\SampleAssets::uid('ilumnia-about', 'image');
    $html = fl_fg_preview('ilumnia-about', $run['package'], [$uid => new \celo4ever\fieldslibrary\render\views\AssetView('/samples/image.png', null, 1440, 859)], fl_fg_ilumnia()['registry']);

    expect($run['package']['samples/image.png'])->toBe((string) file_get_contents(fl_fg_fixture('ilumnia-about') . '/fills/06c9e357cf65a292eae6a405790cd57cf5860ecb.png'))
        ->and(json_decode($run['package']['presets/default.json'], true)['settings']['samples'])->toBe(['image' => $uid])
        ->and($html)->toMatch('#<img [^>]*src="/samples/image.png"[^>]*data-fl-node="image"#');
});

it('ships each list item\'s own image as a sample of its own, which its preview and demo content name', function () {
    // Area's features: four cards, each with its own icon. The template's is the icon's sample; the three others are
    // samples of their own, which each item's placeholder names.
    $run = fl_fg_case('area-features');
    $sample = static fn (string $key): string => \celo4ever\fieldslibrary\packages\SampleAssets::uid('area-features', $key);
    $views = [];
    foreach (['icon', 'iconItem2', 'iconItem3', 'iconItem4'] as $key) {
        $views[$sample($key)] = new \celo4ever\fieldslibrary\render\views\AssetView("/samples/{$key}.png", null, 40, 40);
    }
    $html = fl_fg_preview('area-features', $run['package'], $views, fl_fg_system('area')['registry']);
    $features = array_column(array_column($run['structure']['nodes'], null, 'id')['feature']['list']['items'], 'images');
    preg_match_all('#<img [^>]*src="(/samples/icon[^"]*)"[^>]*data-fl-node="icon"#', $html, $m);

    expect(count(array_unique(array_column($features, 'icon'))))->toBe(4)
        ->and(array_keys(array_filter($run['package'], static fn (string $path): bool => str_starts_with($path, 'samples/icon'), ARRAY_FILTER_USE_KEY)))->toBe(['samples/icon.png', 'samples/iconItem2.png', 'samples/iconItem3.png', 'samples/iconItem4.png'])
        ->and(array_keys(json_decode($run['package']['presets/default.json'], true)['settings']['samples']))->toContain('iconItem2', 'iconItem3', 'iconItem4')
        ->and($m[1])->toBe(['/samples/icon.png', '/samples/iconItem2.png', '/samples/iconItem3.png', '/samples/iconItem4.png']);
    // An item whose own sample is not installed previews the template's.
    $fallback = fl_fg_preview('area-features', $run['package'], [$sample('icon') => $views[$sample('icon')]], fl_fg_system('area')['registry']);
    preg_match_all('#<img [^>]*src="(/samples/icon[^"]*)"[^>]*data-fl-node="icon"#', $fallback, $f);
    expect($f[1])->toBe(array_fill(0, 4, '/samples/icon.png'));
});

// A control an import draws over a video takes the two-tone media ring, one of whose tones reads on every pixel of a
// video (Keyboard::apply()): an image's video pause, a video slot's pause and play, a box's background video pause,
// the play control a design draws over its slot. It names that ring in Translate's styles, and every preset of its
// package holds its values.
it('gives every control over a video the media ring, in its styles and in each preset of its package', function (string $name) {
    $run = fl_fg_case($name);
    $nodes = $run['styles']['nodes'];
    $media = array_filter($nodes, static fn (array $node): bool => isset(Registry::MEDIA_RING_NAMES[$node['focusRing'] ?? '']));
    $presets = array_map(static fn (string $body): array => json_decode($body, true, 512, JSON_THROW_ON_ERROR), array_intersect_key($run['package'], array_flip(preg_grep('#^presets/#', array_keys($run['package'])))));

    expect(array_values(array_diff(preg_grep('#\.(video\.(pause|play)|background\.pause)$#', array_keys($nodes)), array_keys($media))))->toBe([], "{$name}: controls over a video that name no media ring");
    foreach ($media as $id => $node) {
        $ring = Registry::MEDIA_RING[Registry::MEDIA_RING_NAMES[$node['focusRing']]];
        $holding = array_filter($presets, static fn (array $preset): bool => isset($preset['settings']['nodes'][$id]));
        expect($holding)->not->toBe([], "{$name}: no preset styles {$id}");
        foreach ($holding as $file => $preset) {
            foreach ($ring as $group => $value) {
                expect($preset['settings']['nodes'][$id]['style'][$group]['focus'] ?? null)->toBe($value, "{$name}: {$id}'s {$group} under Focus in {$file}");
            }
        }
    }
})->with('fl_fg_cases');

it('has a public fixture whose image holds a video, so every checkout\'s suite reads its pause', function () {
    $owners = [];
    foreach (array_keys(fl_fg_cases()) as $name) {
        if (preg_match(FL_FG_PRIVATE, $name) === 1) {
            continue;
        }
        $run = fl_fg_case($name);
        foreach ($run['structure']['nodes'] as $node) {
            if (($node['role'] ?? null) === 'image' && isset($run['styles']['nodes']["{$node['id']}.video.pause"])) {
                $owners[] = "{$name} › {$node['id']}";
            }
        }
    }

    expect($owners)->toContain('home-code › codeScreenshot', 'home-code › logo');
});

// Verify draws the render again with a video in each image and loop a site may fill with one (VerifyMeta::loops()),
// so its focus walk reaches their pause controls, which its render of the samples as images never draws.
it('lists the samples a site may fill with a looping video, and gives Verify their page only where there are some (Verify)', function () {
    $loops = static fn (string $name): array => VerifyMeta::loops(fl_fg_case($name)['structure']);
    $meta = static fn (string $name): array => VerifyMeta::of(fl_fg_fixture_case($name)[0], fl_fg_case($name)['structure'], fl_fg_case($name)['styles'], fl_fg_snapshot($name));

    // home-teaser's slot plays as a player, its play control the design's; home-hero's picture is its box's own fill,
    // which plays a video as a loop behind the box's content.
    expect($loops('home-code'))->toBe(['logo', 'codeScreenshot'])
        ->and($loops('home-teaser'))->toBe([])
        ->and($loops('home-hero'))->toBe(['productDemo'])
        ->and($meta('home-code')['video'] ?? null)->toBe(['html' => 'render.video.html'])
        ->and($meta('home-teaser'))->not->toHaveKey('video')
        ->and($meta('home-hero')['video'] ?? null)->toBe(['html' => 'render.video.html']);
});

it('draws on the video page each image as a loop with its pause control and its media ring, hidden until the bench shows it as the runtime does (Verify)', function () {
    [$handle, , $system] = fl_fg_fixture_case('home-code');
    $run = fl_fg_case('home-code');
    $dir = fl_fg_temp();
    mkdir("{$dir}/samples", 0775, true);
    foreach (preg_grep('#^samples/#', array_keys($run['package'])) as $path) {
        file_put_contents("{$dir}/{$path}", $run['package'][$path]);
    }
    $loops = VerifyMeta::loops($run['structure']);
    $source = new SampleAssetSource($handle, $dir, "package/{$handle}", new ArrayAssetSource(), $loops);
    $assets = $source->find(array_map(static fn (string $key): string => SampleAssets::uid($handle, $key), $loops));
    $dom = fl_rd_dom(fl_fg_preview($handle, $run['package'], $assets, fl_fg_system($system)['registry']));
    $pauses = iterator_to_array($dom->query('//button[@data-fl-video-pause]'));
    $classes = array_map(static fn (DOMElement $pause): array => explode(' ', $pause->getAttribute('class')), $pauses);

    expect(array_map(static fn (DOMElement $pause): string => $pause->getAttribute('data-fl-node'), $pauses))->toBe(['logo.video.pause', 'logo.video.pause', 'codeScreenshot.video.pause'])
        ->and(array_filter($pauses, static fn (DOMElement $pause): bool => !$pause->hasAttribute('hidden')))->toBe([])
        ->and(array_map(static fn (DOMElement $video): string => $video->getAttribute('data-fl-video-src'), iterator_to_array($dom->query('//video[@data-fl-video="loop"]'))))->toBe(["package/{$handle}/samples/logo.png", "package/{$handle}/samples/logo.png", "package/{$handle}/samples/codeScreenshot.png"])
        ->and($dom->query('//img[@data-fl-node="logo" or @data-fl-node="codeScreenshot"]')->length)->toBe(0);
    foreach ($classes as $pause) {
        expect($pause)->toContain('focus-visible:outline-black', 'focus-visible:shadow-[0px_0px_0px_2px_#ffffff]');
    }
});

// A box's own image fill (J6) is drawn by the video fragment, as the library's block background is: an image as the
// image fragment drew it before, a video as a decorative loop behind the box's content, with its pause control a child
// of the box, at its bottom-right corner above that content.
it('draws a box\'s own background image as the image fragment did, and its video as a loop with its pause control on top (J6)', function () {
    [$handle, , $system] = fl_fg_fixture_case('home-hero');
    $run = fl_fg_case('home-hero');
    $registry = fl_fg_system($system)['registry'];
    $dir = fl_fg_temp();
    mkdir("{$dir}/samples", 0775, true);
    foreach (preg_grep('#^samples/#', array_keys($run['package'])) as $path) {
        file_put_contents("{$dir}/{$path}", $run['package'][$path]);
    }
    $uid = SampleAssets::uid($handle, 'productDemo');
    $render = static function (array $package, array $videos) use ($handle, $dir, $uid, $registry): DOMXPath {
        $assets = (new SampleAssetSource($handle, $dir, "package/{$handle}", new ArrayAssetSource(), $videos))->find([$uid]);

        return fl_rd_dom(fl_fg_preview($handle, $package, $assets, $registry));
    };
    $box = static fn (DOMXPath $dom): string => (string) $dom->document->saveHTML($dom->query('//*[@data-fl-node="productDemo"]')->item(0));
    $include = "{% include '_fl/_fragments/video.twig' with {c: c, fl: fl, meta: meta, id: 'productDemo.background', name: 'productDemo-background', video: p.productDemo, mode: 'loop', layer: true, decorative: true, dims: false} only %}";
    $before = $run['package'];
    $before['templates/default.twig'] = str_replace($include, "{% include '_fl/_fragments/image.twig' with {c: c, fl: fl, meta: meta, id: 'productDemo.background', asset: p.productDemo, alt: '', dims: false} only %}", $before['templates/default.twig']);

    expect($run['package']['templates/default.twig'])->toContain($include)
        ->and($box($render($run['package'], [])))->toBe($box($render($before, [])));

    $dom = $render($run['package'], ['productDemo']);
    $video = $dom->query('//*[@data-fl-node="productDemo"]/*[1]')->item(0);
    $pause = $dom->query('//*[@data-fl-node="productDemo"]/button[@data-fl-node="productDemo.background.pause"]')->item(0);

    expect($video?->nodeName)->toBe('video')
        ->and($video->getAttribute('data-fl-node'))->toBe('productDemo.background')
        ->and($video->getAttribute('data-fl-video'))->toBe('loop')
        ->and($video->getAttribute('aria-hidden'))->toBe('true')
        ->and($video->getAttribute('tabindex'))->toBe('-1')
        ->and($video->hasAttribute('controls'))->toBeFalse()
        ->and($dom->query('//*[@data-fl-node="productDemo"]//img')->length)->toBe(0)
        ->and($pause?->getAttribute('aria-label'))->toBe('Pause background video')
        ->and($pause->getAttribute('aria-controls'))->toBe($video->getAttribute('id'))
        ->and($pause->hasAttribute('hidden'))->toBeTrue()
        ->and(explode(' ', $pause->getAttribute('class')))->toContain('absolute', 'bottom-3', 'right-3', 'z-10', 'focus-visible:outline-black', 'focus-visible:shadow-[0px_0px_0px_2px_#ffffff]');
});
