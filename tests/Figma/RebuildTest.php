<?php

use celo4ever\fieldslibrary\controllers\EditorController;
use celo4ever\fieldslibrary\figma\FormPlacementApi;
use celo4ever\fieldslibrary\figma\ImportRemovalApi;
use celo4ever\fieldslibrary\figma\ImportSteps;
use celo4ever\fieldslibrary\figma\Pipeline;
use celo4ever\fieldslibrary\figma\Rebuild;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once __DIR__ . '/support.php';

// Rebuild (src/figma/Rebuild.php): an import's plan and build, and a form's place marked on it, as figma/plan,
// figma/build and figma/form run them and the preset editor's «Form» section asks for (FormPlacementApi), over the
// area-footer fixture copied into a temporary site.

// Pre:  $conflicts are the site's own objects the content model would collide with
// Post: returns [the rebuild over a temporary site whose workspace holds the area-footer fixture, built once without a
//       form, its root]
function fl_rb_site(array $conflicts = []): array
{
    $root = fl_fg_temp();
    $workspace = "{$root}/workspaces/area-footer";
    mkdir($workspace, 0775, true);
    mkdir("{$root}/migrations", 0775, true);
    foreach (['snapshot.json', 'images', 'fills'] as $entry) {
        $from = fl_fg_fixture('area-footer') . "/{$entry}";
        is_dir($from) ? fl_rb_copy($from, "{$workspace}/{$entry}") : copy($from, "{$workspace}/{$entry}");
    }
    $context = fl_fg_system(fl_fg_fixture_case('area-footer')[2]);
    $rebuild = new Rebuild(
        new Pipeline($context['vocabulary'], $context['mapping'], $context['figma']),
        "{$root}/packages",
        "{$root}/migrations",
        "{$root}/workspaces",
        static fn (array $model): array => $conflicts,
        static fn (string $handle): bool => false,
    );
    expect($rebuild->plan('area-footer', null, 'Area · Footer')['failed'])->toBeFalse()
        ->and($rebuild->build('area-footer')['refused'])->toBeNull();

    return [$rebuild, $root];
}

// Pre:  none
// Post: returns [the rebuild over a temporary site whose workspace holds the home-header fixture (a header with the
//       Style options «On hero», its default, and «Bar»), planned and built once, its root, its workspace]
function fl_rb_header(): array
{
    $root = fl_fg_temp();
    $workspace = "{$root}/workspaces/home-header";
    mkdir($workspace, 0775, true);
    mkdir("{$root}/migrations", 0775, true);
    foreach (['snapshot.json', 'images', 'icons'] as $entry) {
        $from = fl_fg_fixture('home-header') . "/{$entry}";
        is_dir($from) ? fl_rb_copy($from, "{$workspace}/{$entry}") : copy($from, "{$workspace}/{$entry}");
    }
    $context = fl_fg_system(fl_fg_fixture_case('home-header')[2]);
    $rebuild = new Rebuild(new Pipeline($context['vocabulary'], $context['mapping'], $context['figma']), "{$root}/packages", "{$root}/migrations", "{$root}/workspaces", static fn (array $model): array => [], static fn (string $handle): bool => false);
    expect($rebuild->plan('home-header', null, 'Home · Header')['failed'])->toBeFalse()
        ->and($rebuild->build('home-header')['refused'])->toBeNull();

    return [$rebuild, $root, $workspace];
}

// Pre:  $from is a directory
// Post: $to holds a copy of it
function fl_rb_copy(string $from, string $to): void
{
    mkdir($to, 0775, true);
    foreach (scandir($from) ?: [] as $item) {
        if ($item !== '.' && $item !== '..') {
            is_dir("{$from}/{$item}") ? fl_rb_copy("{$from}/{$item}", "{$to}/{$item}") : copy("{$from}/{$item}", "{$to}/{$item}");
        }
    }
}

// Pre:  none
// Post: returns every file under $dir, relative path => contents
function fl_rb_files(string $dir): array
{
    $files = [];
    foreach (Rebuild::filesIn($dir) as $path) {
        $files[$path] = (string) file_get_contents("{$dir}/{$path}");
    }

    return $files;
}

describe('placeForm', function () {
    it('marks the form\'s place, rebuilds the package with its node and field, and writes a migration in place of the import\'s', function () {
        [$rebuild, $root] = fl_rb_site();
        $before = fl_rb_files("{$root}/migrations");
        $report = $rebuild->placeForm('area-footer', 'content', 'start');
        $migrations = Rebuild::filesIn("{$root}/migrations");

        expect($report['refused'])->toBeNull()
            ->and($report['form'])->toBe(['node' => 'content', 'place' => 'start'])
            ->and($rebuild->formOf('area-footer'))->toBe(['node' => 'content', 'place' => 'start'])
            ->and(json_decode((string) file_get_contents("{$root}/packages/area-footer/overrides.json"), true)['model']['form'])->toBe(['node' => 'content', 'place' => 'start'])
            ->and((string) file_get_contents("{$root}/packages/area-footer/component.php"))->toContain("'use' => 'form'")
            ->and($report['build']['written'])->toBeTrue()
            ->and($migrations)->toHaveCount(1)
            // A migration of the new identity (named for the second it is written in).
            ->and(fl_rb_files("{$root}/migrations"))->not->toBe($before)
            ->and((string) file_get_contents("{$root}/migrations/{$migrations[0]}"))->toContain("PackageInstaller::install('area-footer'");
    });

    it('moves the form to another place with one migration, and takes it out back to the import\'s package', function () {
        [$rebuild, $root] = fl_rb_site();
        $import = fl_rb_files("{$root}/packages/area-footer");
        $rebuild->placeForm('area-footer', 'content', 'start');
        $moved = $rebuild->placeForm('area-footer', 'links', 'end');
        $removed = $rebuild->placeForm('area-footer', null);
        $package = fl_rb_files("{$root}/packages/area-footer");

        expect($moved['refused'])->toBeNull()
            ->and($moved['form'])->toBe(['node' => 'links', 'place' => 'end'])
            ->and($removed['refused'])->toBeNull()
            ->and($removed['form'])->toBeNull()
            ->and($rebuild->formOf('area-footer'))->toBeNull()
            ->and(Rebuild::filesIn("{$root}/migrations"))->toHaveCount(1)
            // Taking the form out leaves an overrides.json with nothing in it, and the package as the import built it.
            ->and(json_decode($package['overrides.json'], true))->toBe(['schema' => 'figma-overrides@1'])
            ->and(array_diff_key($package, ['overrides.json' => true]))->toBe($import);
    });

    it('refuses a node that is no container outside the lists, or a place that is neither start nor end, and writes nothing', function () {
        [$rebuild, $root] = fl_rb_site();
        $site = [fl_rb_files("{$root}/packages"), fl_rb_files("{$root}/migrations")];
        $node = $rebuild->placeForm('area-footer', 'logo', 'start');
        $place = $rebuild->placeForm('area-footer', 'content', 'middle');

        expect($node['refused'])->toBe(['reason' => 'node', 'messages' => ['Name a container of area-footer for the form: section, content, links, credits, text'], 'places' => ['section', 'content', 'links', 'credits', 'text']])
            ->and($place['refused']['reason'])->toBe('place')
            ->and([fl_rb_files("{$root}/packages"), fl_rb_files("{$root}/migrations")])->toBe($site)
            ->and($rebuild->formPlaces('area-footer'))->toBe(['section', 'content', 'links', 'credits', 'text']);
    });

    it('refuses while the workspace holds a pull the package was not built from, which it would build unreviewed', function () {
        [$rebuild, $root] = fl_rb_site();
        $site = [fl_rb_files("{$root}/packages"), fl_rb_files("{$root}/migrations")];
        $file = "{$root}/workspaces/area-footer/snapshot.json";
        $snapshot = json_decode((string) file_get_contents($file), true);
        $snapshot['source']['version'] = 'newer';
        file_put_contents($file, json_encode($snapshot));
        $structure = (string) file_get_contents("{$root}/workspaces/area-footer/structure.json");
        $report = $rebuild->placeForm('area-footer', 'content', 'start');

        expect($report['refused']['reason'])->toBe('snapshot')
            ->and($report['refused']['messages'][0])->toBe("The workspace of area-footer holds a pull its package was not built from, so placing the form would build that pull unreviewed: plan and build it first (php craft fields-library/figma/plan area-footer, then php craft fields-library/figma/build area-footer), then place the form.")
            ->and([fl_rb_files("{$root}/packages"), fl_rb_files("{$root}/migrations")])->toBe($site)
            ->and((string) file_get_contents("{$root}/workspaces/area-footer/structure.json"))->toBe($structure)
            ->and(FormPlacementApi::respond($rebuild, 'area-footer', ['node' => 'content'], true, true)['status'])->toBe(409);
    });

    it('puts overrides.json and the plan back when the import cannot be built, and builds nothing', function () {
        [, $root] = fl_rb_site();
        $context = fl_fg_system(fl_fg_fixture_case('area-footer')[2]);
        $rebuild = new Rebuild(new Pipeline($context['vocabulary'], $context['mapping'], $context['figma']), "{$root}/packages", "{$root}/migrations", "{$root}/workspaces", static fn (array $model): array => ['field form: the site has its own'], static fn (string $handle): bool => false);
        $site = [fl_rb_files("{$root}/packages"), fl_rb_files("{$root}/migrations")];
        $structure = (string) file_get_contents("{$root}/workspaces/area-footer/structure.json");
        $report = $rebuild->placeForm('area-footer', 'content', 'start');

        expect($report['refused'])->toBe(['reason' => 'plan', 'messages' => ['field form: the site has its own']])
            ->and([fl_rb_files("{$root}/packages"), fl_rb_files("{$root}/migrations")])->toBe($site)
            ->and((string) file_get_contents("{$root}/workspaces/area-footer/structure.json"))->toBe($structure);
    });
});

describe('FormPlacementApi', function () {
    it('answers the form\'s place, the new migration and the files written, and whether a migration waits', function () {
        [$rebuild, $root] = fl_rb_site();
        $result = FormPlacementApi::respond($rebuild, 'area-footer', ['node' => 'content', 'place' => 'start'], true, true);
        $data = $result['body']['data'];

        expect($result['status'])->toBe(200)
            ->and($data['form'])->toBe(['node' => 'content', 'place' => 'start'])
            ->and($data['migration'])->toBe(Rebuild::filesIn("{$root}/migrations")[0])
            ->and($data['files'])->toContain('component.php', 'content-model.json')
            ->and($data['apply'])->toBeTrue()
            ->and(FormPlacementApi::respond($rebuild, 'area-footer', ['node' => 'content', 'place' => 'start'], true, true)['body']['data'])->toMatchArray(['migration' => null, 'files' => [], 'apply' => false]);
    });

    it('refuses a user who is not an admin, a component that is no import, and a bad node with the places it may take', function () {
        [$rebuild] = fl_rb_site();
        $bad = FormPlacementApi::respond($rebuild, 'area-footer', ['node' => 'logo'], true, true);

        expect(FormPlacementApi::respond($rebuild, 'area-footer', ['node' => 'content'], false, true)['status'])->toBe(403)
            ->and(FormPlacementApi::respond($rebuild, 'hero', ['node' => 'content'], true, false)['status'])->toBe(404)
            ->and($bad['status'])->toBe(400)
            ->and($bad['body']['errors'][0]['code'])->toBe('form_node')
            ->and($bad['body']['data']['places'])->toBe(['section', 'content', 'links', 'credits', 'text'])
            ->and(FormPlacementApi::respond($rebuild, 'area-footer', 'not an object', true, true)['body']['errors'][0]['code'])->toBe('form_node');
    });
});

describe('the editor\'s form placement', function () {
    it('gives the «Form» section the form\'s place, the containers that may hold it and the Migrations utility, and nothing without a plan', function () {
        [$rebuild] = fl_rb_site();
        $rebuild->placeForm('area-footer', 'content', 'start');

        expect(EditorController::formPlacement($rebuild, 'area-footer', '/admin/utilities/migrations'))->toBe([
            'form' => ['node' => 'content', 'place' => 'start'],
            'places' => ['section', 'content', 'links', 'credits', 'text'],
            'migrationsUrl' => '/admin/utilities/migrations',
        ])
            ->and(EditorController::formPlacement($rebuild, 'area-hero', '/admin/utilities/migrations'))->toBeNull();
    });
});

it('leaves a package with no lock alone: a component of the site\'s own, made by hand or detached', function () {
    [$rebuild, $root] = fl_rb_site();
    $before = fl_rb_files("{$root}/packages/area-footer");
    unlink("{$root}/packages/area-footer/figma.lock.json");
    $build = $rebuild->build('area-footer');
    $form = $rebuild->placeForm('area-footer', 'content');

    expect($build['refused']['reason'])->toBe('own')
        ->and($build['refused']['messages'][0])->toContain("'area-footer' is a component of the site's own")
        ->and($form['refused']['reason'])->toBe('own')
        ->and(fl_rb_files("{$root}/packages/area-footer"))->toBe(array_diff_key($before, ['figma.lock.json' => true]));
});

it('counts a new preset file as a preset to install, as it counts a changed one, and an unchanged rebuild as none', function () {
    $root = fl_fg_temp();
    mkdir("{$root}/workspaces/area-footer", 0775, true);
    mkdir("{$root}/migrations", 0775, true);
    foreach (['snapshot.json', 'images', 'fills'] as $entry) {
        $from = fl_fg_fixture('area-footer') . "/{$entry}";
        is_dir($from) ? fl_rb_copy($from, "{$root}/workspaces/area-footer/{$entry}") : copy($from, "{$root}/workspaces/area-footer/{$entry}");
    }
    $context = fl_fg_system(fl_fg_fixture_case('area-footer')[2]);
    $rebuild = new Rebuild(new Pipeline($context['vocabulary'], $context['mapping'], $context['figma']), "{$root}/packages", "{$root}/migrations", "{$root}/workspaces", static fn (array $model): array => [], static fn (string $handle): bool => false);
    $rebuild->plan('area-footer', null, 'Area · Footer');
    $first = $rebuild->build('area-footer');
    $again = $rebuild->build('area-footer');

    expect($first['files']['presets/default.json'])->toBe('new')
        ->and($first['presetsChanged'])->toBeTrue()
        ->and($again['presetsChanged'])->toBeFalse()
        ->and(ImportSteps::installable(true))->toBe(['php craft db/backup', 'php craft up', 'php craft fields-library/presets/install', 'php craft project-config/diff', 'php craft fields-library/css/export'])
        ->and(ImportSteps::installable())->not->toContain('php craft fields-library/presets/install')
        ->and([...ImportSteps::installable(), ...ImportSteps::frontEnd()])->toBe(ImportSteps::install());
});

it('keeps which build each node came in: a node the earlier lock lacks comes in at the next settings version, and an unchanged rebuild writes the same bytes', function () {
    [$rebuild, $root] = fl_rb_site();
    $dir = "{$root}/packages/area-footer";
    $lock = json_decode((string) file_get_contents("{$dir}/figma.lock.json"), true);

    expect($lock)->not->toHaveKey('version')
        ->and($lock)->not->toHaveKey('since')
        ->and((string) file_get_contents("{$dir}/component.php"))->toContain("'settingsVersion' => 1,");

    // The build before lacked one node, which the design has gained since.
    $node = (string) array_key_last($lock['nodes']);
    unset($lock['nodes'][$node]);
    file_put_contents("{$dir}/figma.lock.json", json_encode($lock));
    $grown = $rebuild->build('area-footer');
    $after = json_decode((string) file_get_contents("{$dir}/figma.lock.json"), true);

    expect([$grown['added'], $grown['settingsVersion']])->toBe([[$node], 2])
        ->and([$after['version'], $after['since']])->toBe([2, [$node => 2]])
        ->and($grown['files']['component.php'])->toBe('changed')
        ->and((string) file_get_contents("{$dir}/component.php"))->toContain("'settingsVersion' => 2,");

    $again = $rebuild->build('area-footer');

    expect([$again['added'], $again['settingsVersion']])->toBe([[], 2])
        ->and(array_values(array_unique($again['files'])))->toBe(['unchanged']);
});

it('counts the parts Build adds under a node, and reads a lock written before it kept them from its preset files', function () {
    [$rebuild, $root] = fl_rb_site();
    $dir = "{$root}/packages/area-footer";
    $lock = json_decode((string) file_get_contents("{$dir}/figma.lock.json"), true);
    $pause = ['logo.video.pause', 'logo.video.pauseIcon', 'logo.video.resumeIcon'];

    expect($lock['parts'])->toBe(['logo.video', ...$pause]);

    // A lock written before it kept its parts, beside the preset files of its own build: no part is new.
    unset($lock['parts']);
    file_put_contents("{$dir}/figma.lock.json", json_encode($lock));
    $quiet = $rebuild->build('area-footer');

    expect([$quiet['added'], $quiet['settingsVersion']])->toBe([[], 1])
        ->and(json_decode((string) file_get_contents("{$dir}/figma.lock.json"), true)['parts'])->toBe(['logo.video', ...$pause]);

    // The same lock beside preset files built before the frame's video had its pause control: the control's parts are new.
    file_put_contents("{$dir}/figma.lock.json", json_encode($lock));
    foreach (glob("{$dir}/presets/*.json") as $file) {
        $preset = json_decode((string) file_get_contents($file), true);
        $preset['settings']['nodes'] = array_diff_key($preset['settings']['nodes'], array_flip($pause));
        file_put_contents($file, json_encode($preset));
    }
    $grown = $rebuild->build('area-footer');
    $after = json_decode((string) file_get_contents("{$dir}/figma.lock.json"), true);

    expect([$grown['added'], $grown['settingsVersion']])->toBe([$pause, 2])
        ->and([$after['version'], $after['since']])->toBe([2, array_fill_keys($pause, 2)]);
});

it('keeps a preset whose style option is renamed in Figma: its file and uid, its new name, and the names it had in the lock', function () {
    [$rebuild, $root, $workspace] = fl_rb_header();
    $preset = static fn (string $file): array => json_decode((string) file_get_contents("{$root}/packages/home-header/presets/{$file}"), true);
    $lock = static fn (): array => json_decode((string) file_get_contents("{$root}/packages/home-header/figma.lock.json"), true);
    // The designer renames the Style options in Figma: each variant keeps its node id.
    $rename = static function (array $names) use ($workspace): void {
        $snapshot = json_decode((string) file_get_contents("{$workspace}/snapshot.json"), true);
        $snapshot['root']['properties']['Style'] = array_map(static fn (string $o): string => $names[$o] ?? $o, $snapshot['root']['properties']['Style']);
        foreach ($snapshot['variants'] as $i => $variant) {
            $option = $variant['properties']['Style'];
            $snapshot['variants'][$i]['properties']['Style'] = $names[$option] ?? $option;
            $snapshot['variants'][$i]['name'] = $snapshot['variants'][$i]['tree']['name'] = str_replace("Style={$option}", 'Style=' . ($names[$option] ?? $option), $variant['name']);
        }
        file_put_contents("{$workspace}/snapshot.json", json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    };

    $bar = $preset('bar.json');
    expect($lock())->not->toHaveKey('names');

    $rename(['Bar' => 'Solid', 'On hero' => 'Transparent']);
    $rebuild->plan('home-header', null, 'Home · Header');
    $renamed = $rebuild->build('home-header');

    expect($renamed['files'])->not->toHaveKey('presets/solid.json')
        ->and($renamed['files']['presets/bar.json'])->toBe('changed')
        ->and($renamed['dropped'])->toBe([])
        ->and($preset('bar.json')['uid'])->toBe($bar['uid'])
        ->and($preset('bar.json')['name'])->toBe('Solid')
        ->and($preset('default.json')['name'])->toBe('Transparent')
        ->and($lock()['names'])->toBe(['bar' => ['Bar'], 'default' => ['On hero']]);

    // A second build before the site installs it keeps where each name came from.
    $rename(['Solid' => 'Dark']);
    $rebuild->plan('home-header', null, 'Home · Header');
    $rebuild->build('home-header');

    expect($preset('bar.json')['name'])->toBe('Dark')
        ->and($lock()['names'])->toBe(['bar' => ['Bar', 'Solid'], 'default' => ['On hero']]);
});

describe('dropPreset', function () {
    it('takes a style preset out of the import for good: overrides.json drops it, its file and lock entry go, and a rebuild leaves it out', function () {
        [$rebuild, $root] = fl_rb_header();
        $dir = "{$root}/packages/home-header";
        $uid = json_decode((string) file_get_contents("{$dir}/presets/bar.json"), true)['uid'];
        $report = $rebuild->dropPreset('home-header', 'bar');
        $lock = json_decode((string) file_get_contents("{$dir}/figma.lock.json"), true);

        expect($report['refused'])->toBeNull()
            ->and($report['uid'])->toBe($uid)
            ->and($report['build']['dropped'])->toBe(['presets/bar.json' => $uid])
            ->and(json_decode((string) file_get_contents("{$dir}/overrides.json"), true)['interpret']['presets'])->toBe(['bar' => ['drop' => true]])
            ->and(is_file("{$dir}/presets/bar.json"))->toBeFalse()
            ->and($lock)->not->toHaveKey('presets');

        $rebuild->plan('home-header', null, 'Home · Header');
        expect($rebuild->build('home-header')['files'])->not->toHaveKey('presets/bar.json');
    });

    it('refuses the default preset, one the import does not hold, and a pull not built yet, changing nothing', function () {
        [$rebuild, $root, $workspace] = fl_rb_header();
        $dir = "{$root}/packages/home-header";
        $default = $rebuild->dropPreset('home-header', 'default');
        $unknown = $rebuild->dropPreset('home-header', 'solid');
        $snapshot = json_decode((string) file_get_contents("{$workspace}/snapshot.json"), true);
        $snapshot['source']['version'] = 'newer';
        file_put_contents("{$workspace}/snapshot.json", json_encode($snapshot));
        $pulled = $rebuild->dropPreset('home-header', 'bar');

        expect([$default['refused']['reason'], $unknown['refused']['reason'], $pulled['refused']['reason']])->toBe(['default', 'not_found', 'snapshot'])
            ->and(is_file("{$dir}/overrides.json"))->toBeFalse()
            ->and(is_file("{$dir}/presets/bar.json"))->toBeTrue();
    });

    it('answers the CP: an admin\'s action on an import, refused with what uses a preset in use', function () {
        $root = fl_fg_temp();
        mkdir("{$root}/packages/hero/presets", 0775, true);
        // The hero «Split» preset stands for an import's, used by content.
        file_put_contents("{$root}/packages/hero/presets/split.json", json_encode(['uid' => 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7']));
        $context = fl_fg_system(fl_fg_fixture_case('home-header')[2]);
        $rebuild = new Rebuild(new Pipeline($context['vocabulary'], $context['mapping'], $context['figma']), "{$root}/packages", "{$root}/migrations", "{$root}/workspaces", static fn (array $model): array => [], static fn (string $handle): bool => false);
        $h = Harness::real();
        expect($h->service->install()->ok())->toBeTrue();
        $h->place('hero', '33333333-4444-4555-8666-777777777777', 'fl_hero_dropdown', 'Hero', 1);
        $h->element(100, 1, ['fl_hero_dropdown' => 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7']);
        $inUse = ImportRemovalApi::dropPreset($rebuild, $h->manager(), 'hero', 'split', true, true);

        expect(ImportRemovalApi::dropPreset($rebuild, $h->manager(), 'hero', 'split', false, true)['status'])->toBe(403)
            ->and(ImportRemovalApi::dropPreset($rebuild, $h->manager(), 'hero', 'split', true, false)['status'])->toBe(404)
            ->and([$inUse['status'], $inUse['body']['errors'][0]['code']])->toBe([409, 'in_use'])
            ->and($inUse['body']['data'])->not->toBeNull()
            ->and(is_file("{$root}/packages/hero/overrides.json"))->toBeFalse();
    });
});

describe('a handle another Figma set was imported under', function () {
    it('refuses to build another set under it, so the import it names stays as it is', function () {
        [$rebuild, $root] = fl_rb_site();
        $before = [fl_rb_files("{$root}/packages"), fl_rb_files("{$root}/migrations")];
        $file = "{$root}/workspaces/area-footer/snapshot.json";
        $snapshot = json_decode((string) file_get_contents($file), true);
        $snapshot['source']['nodeId'] = '999:1';
        file_put_contents($file, json_encode($snapshot));
        $rebuild->plan('area-footer');
        $build = $rebuild->build('area-footer');

        expect($build['refused'])->toBe(['reason' => 'handle', 'messages' => ["'area-footer' is the import of another Figma set, “Footer #footer” (KrkP1G5sLn8BNfmwEgMTyo/64:1064): importing KrkP1G5sLn8BNfmwEgMTyo/999:1 under it would replace that import. Choose another --handle."]])
            ->and([fl_rb_files("{$root}/packages"), fl_rb_files("{$root}/migrations")])->toBe($before);
    });

    it('lets a pull take it for the same set, refuses another set or file, and names the other handles a set is imported under', function () {
        [$rebuild, $root] = fl_rb_site();
        fl_rb_copy("{$root}/packages/area-footer", "{$root}/packages/area-bottom");
        $lock = json_decode((string) file_get_contents("{$root}/packages/area-bottom/figma.lock.json"), true);
        file_put_contents("{$root}/packages/area-bottom/figma.lock.json", json_encode(['handle' => 'area-bottom'] + $lock));

        expect($rebuild->setProblem('area-footer', 'KrkP1G5sLn8BNfmwEgMTyo', '64:1064'))->toBeNull()
            ->and($rebuild->setProblem('new-footer', 'KrkP1G5sLn8BNfmwEgMTyo', '999:1'))->toBeNull()
            ->and($rebuild->setProblem('area-footer', 'KrkP1G5sLn8BNfmwEgMTyo', '999:1'))->toContain("importing KrkP1G5sLn8BNfmwEgMTyo/999:1 under it would replace that import")
            ->and($rebuild->setProblem('area-footer', 'OtherFile0000000000000000', '64:1064'))->toContain('Choose another --handle.')
            ->and($rebuild->importedAs('KrkP1G5sLn8BNfmwEgMTyo', '64:1064', 'new-footer'))->toBe(['area-bottom', 'area-footer'])
            ->and($rebuild->importedAs('KrkP1G5sLn8BNfmwEgMTyo', '64:1064', 'area-footer'))->toBe(['area-bottom'])
            ->and($rebuild->importedAs('KrkP1G5sLn8BNfmwEgMTyo', '999:1', 'new-footer'))->toBe([]);
    });
});

it('refuses a component handle whose PresetField would be longer than the 64 characters a Craft handle takes', function () {
    $longest = str_repeat('a', 52);
    $longer = str_repeat('a', 53);

    expect(Rebuild::handleProblem($longest, false))->toBeNull()
        ->and(Rebuild::handleProblem($longer, false))->toBe("'{$longer}' is 53 characters: its PresetField, fl_{$longer}_dropdown, would be longer than the 64 characters a Craft handle takes. Pass a shorter --handle.")
        ->and(Rebuild::handleProblem('Not-kebab', false))->toContain('is not a component handle');
});

describe('the import\'s name', function () {
    // Pre:  none
    // Post: returns [a rebuild over a temporary site whose workspace holds the area-footer fixture, planned never and
    //       built never, the workspace's path]
    $site = static function (): array {
        $root = fl_fg_temp();
        $workspace = "{$root}/workspaces/area-footer";
        mkdir($workspace, 0775, true);
        mkdir("{$root}/migrations", 0775, true);
        foreach (['snapshot.json', 'images', 'fills'] as $entry) {
            $from = fl_fg_fixture('area-footer') . "/{$entry}";
            is_dir($from) ? fl_rb_copy($from, "{$workspace}/{$entry}") : copy($from, "{$workspace}/{$entry}");
        }
        $context = fl_fg_system(fl_fg_fixture_case('area-footer')[2]);

        return [new Rebuild(
            new Pipeline($context['vocabulary'], $context['mapping'], $context['figma']),
            "{$root}/packages",
            "{$root}/migrations",
            "{$root}/workspaces",
            static fn (array $model): array => [],
            static fn (string $handle): bool => false,
        ), $workspace];
    };
    $planned = static fn (string $workspace): string => json_decode((string) file_get_contents("{$workspace}/structure.json"), true)['name'];

    it('keeps the name a plan was given through the plans after it, as figma/prepare runs one, until the build', function () use ($site, $planned) {
        [$rebuild, $workspace] = $site();
        $rebuild->plan('area-footer', null, 'Area · Footer');
        $rebuild->plan('area-footer');

        expect($planned($workspace))->toBe('Area · Footer')
            ->and($rebuild->build('area-footer')['refused'])->toBeNull()
            ->and(json_decode((string) file_get_contents(dirname($workspace, 2) . '/packages/area-footer/content-model.json'), true)['globalSet']['name'])->toBe('Area · Footer');
    });

    it('lets a re-run of the last plan (figma/prepare) keep a new name over the installed one, and a plain plan take the installed one', function () use ($site, $planned) {
        [$rebuild, $workspace] = $site();
        $rebuild->plan('area-footer', null, 'Area · Footer');
        $rebuild->build('area-footer');
        $rebuild->plan('area-footer', null, 'Area · Bottom');
        $rebuild->plan('area-footer', null, null, true);
        $replanned = $planned($workspace);
        $rebuild->plan('area-footer');

        expect($replanned)->toBe('Area · Bottom')
            ->and($planned($workspace))->toBe('Area · Footer');
    });

    it('never keeps a name nobody gave: a set renamed in Figma takes its new name', function () use ($site, $planned) {
        [$rebuild, $workspace] = $site();
        $rebuild->plan('area-footer');
        $snapshot = json_decode((string) file_get_contents("{$workspace}/snapshot.json"), true);
        $snapshot['root']['name'] = 'Footer / Bottom bar';
        file_put_contents("{$workspace}/snapshot.json", json_encode($snapshot));
        $rebuild->plan('area-footer');

        expect($planned($workspace))->toBe(Rebuild::defaultName($snapshot));
    });

    it('takes the set\'s own name when the workspace now holds another set, and a new name when one is given', function () use ($site, $planned) {
        [$rebuild, $workspace] = $site();
        $rebuild->plan('area-footer', null, 'Area · Footer');
        $snapshot = json_decode((string) file_get_contents("{$workspace}/snapshot.json"), true);
        $snapshot['source']['nodeId'] = '999:1';
        file_put_contents("{$workspace}/snapshot.json", json_encode($snapshot));
        $rebuild->plan('area-footer');
        $other = $planned($workspace);
        $rebuild->plan('area-footer', null, 'Area · Bottom');

        expect($other)->toBe(Rebuild::defaultName($snapshot))
            ->and($planned($workspace))->toBe('Area · Bottom');
    });
});
