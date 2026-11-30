<?php

use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\packages\structure\StructureApi;
use celo4ever\fieldslibrary\packages\structure\StructurePreview;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Structure\Support\FakeStructureSite;

// Apply (docs/specs/STRUCTURE-MODE.md §4.5): a structure component's draft written over its package after the checks,
// in order: the document and its hash, the content guard, the generated package validated in a scratch folder, the
// files overwritten in place (restored on a failed write), the stored presets kept valid, then the migration.

require_once __DIR__ . '/support.php';

// Pre:  $root is fl_st_root()'s; $site the fake site; $write the file writer (file_put_contents by default)
// Post: returns the API over $root, its package checks fl_pk_check()'s
function fl_sa_api(string $root, FakeStructureSite $site, ?Closure $write = null): StructureApi
{
    $preview = new StructurePreview("{$root}/scratch", RenderHarness::registry(), static fn (string $handle, string $dir): RenderEngine => fl_pk_harness($dir)->engine);

    return new StructureApi($site, $preview, RenderHarness::registry(), "{$root}/_fl", "{$root}/migrations", static fn (): DateTimeImmutable => new DateTimeImmutable('2026-11-26 13:00:00'), $write);
}

// Pre:  $root is fl_st_root()'s
// Post: returns [the fake site, the applied document, its hash] after creating the list fixture's component there
//       and storing its default preset in the fake site
function fl_sa_setup(string $root): array
{
    $site = new FakeStructureSite(check: static fn (string $dir): array => fl_pk_check($dir));
    $document = fl_sd_fixture('list');
    fl_st_api($root, $site)->create(['handle' => 'pricing-cards', 'name' => 'Pricing cards', 'engine' => 'modules']);
    $files = \celo4ever\fieldslibrary\packages\structure\StructurePackage::files(\celo4ever\fieldslibrary\packages\structure\StructureDocument::read($document), RenderHarness::registry());
    foreach ($files as $path => $bytes) {
        file_put_contents("{$root}/_fl/pricing-cards/{$path}", $bytes);
    }
    $plan = \celo4ever\fieldslibrary\packages\MigrationWriter::plan("{$root}/migrations", 'pricing-cards', \celo4ever\fieldslibrary\packages\MigrationWriter::packageFiles("{$root}/_fl/pricing-cards"), new DateTimeImmutable('2026-11-26 12:30:00'), \celo4ever\fieldslibrary\packages\MigrationWriter::COMPONENT);
    \celo4ever\fieldslibrary\packages\MigrationWriter::apply("{$root}/migrations", $plan);
    $preset = json_decode($files['presets/default.json'], true);
    $site->stored = [new Preset('u-1', 'pricing-cards', 'default', 'default', 'Default', 1, $preset['settings'], isDefault: true)];

    return [$site, $document, sha1($files['structure.json'])];
}

it('writes an added element over the package, keeps every stored preset valid with its look, and writes a migration', function () {
    $root = fl_st_root();
    [$site, $document, $hash] = fl_sa_setup($root);
    $document['root']['children'][] = ['id' => 'note', 'kind' => 'text', 'tag' => 'p', 'label' => 'Note'];
    $response = fl_sa_api($root, $site)->apply('pricing-cards', ['document' => $document, 'expectedHash' => $hash]);
    $written = json_decode((string) file_get_contents("{$root}/_fl/pricing-cards/structure.json"), true);

    expect($response['status'])->toBe(200)
        ->and($response['body']['data']['files'])->toBe(['component.php', 'templates/default.twig', 'content-model.json', 'presets/default.json', 'structure.json'])
        ->and($response['body']['data']['migration'])->toBe('m261126_130000_fl_component_pricing_cards.php')
        ->and($response['body']['data']['apply'])->toBeTrue()
        ->and($response['body']['data']['presets'])->toBe(['default'])
        ->and(end($written['root']['children'])['id'])->toBe('note')
        ->and($site->saved[0]->settings['nodes']['note'])->toBe(['style' => ['textStyle' => 'body-md', 'textColor' => 'ink-body']])
        ->and($site->reloads)->toBe(1)
        ->and(fl_pk_check("{$root}/_fl/pricing-cards"))->toBe([]);
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('writes no migration for a change the content model does not see: a tag, a box', function () {
    $root = fl_st_root();
    [$site, $document, $hash] = fl_sa_setup($root);
    $document['root']['children'][0]['tag'] = 'h3';
    $document['root']['children'][] = ['id' => 'spacer', 'kind' => 'box', 'tag' => 'div', 'label' => 'Spacer', 'children' => []];
    $response = fl_sa_api($root, $site)->apply('pricing-cards', ['document' => $document, 'expectedHash' => $hash]);

    expect($response['status'])->toBe(200)
        ->and($response['body']['data']['files'])->toBe(['component.php', 'templates/default.twig', 'presets/default.json', 'structure.json'])
        ->and($response['body']['data']['migration'])->toBeNull()
        ->and($response['body']['data']['apply'])->toBeFalse();
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('refuses a stale draft, a package Structure mode did not make, and a change of handle or engine, writing nothing', function () {
    $root = fl_st_root();
    [$site, $document, $hash] = fl_sa_setup($root);
    $api = fl_sa_api($root, $site);
    mkdir("{$root}/_fl/by-hand", 0775, true);
    file_put_contents("{$root}/_fl/by-hand/component.php", "<?php return [];\n");
    $engine = $document;
    $engine['engine'] = 'sections';
    $before = (string) file_get_contents("{$root}/_fl/pricing-cards/structure.json");

    expect([$api->apply('pricing-cards', ['document' => $document, 'expectedHash' => 'stale'])['status'], fl_st_code($api->apply('pricing-cards', ['document' => $document, 'expectedHash' => 'stale']))])->toBe([409, 'version_conflict'])
        ->and(fl_st_code($api->apply('by-hand', ['document' => $document, 'expectedHash' => $hash])))->toBe('not_structure')
        ->and(fl_st_code($api->apply('missing', ['document' => $document, 'expectedHash' => $hash])))->toBe('not_found')
        ->and(fl_st_code($api->apply('pricing-cards', ['document' => $engine, 'expectedHash' => $hash])))->toBe('structure.field')
        ->and((string) file_get_contents("{$root}/_fl/pricing-cards/structure.json"))->toBe($before);
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('refuses to drop an element or a list whose field holds content, naming where, writing nothing', function () {
    $root = fl_st_root();
    [$site, $document, $hash] = fl_sa_setup($root);
    $site->places = [['elementId' => 7, 'kind' => 'entry', 'title' => 'Pricing', 'cpUrl' => 'https://example.test/admin/entries/pages/7']];
    array_pop($document['root']['children']);
    $before = (string) file_get_contents("{$root}/_fl/pricing-cards/structure.json");
    $response = fl_sa_api($root, $site)->apply('pricing-cards', ['document' => $document, 'expectedHash' => $hash]);

    expect($response['status'])->toBe(409)
        ->and(fl_st_code($response))->toBe('in_use')
        ->and($response['body']['data']['places'])->toBe($site->places)
        ->and($site->asked[0][1])->toBe([StableUid::forFigmaImport('pricing-cards', 'list:plans')])
        ->and($site->asked[0][2])->toBe([StableUid::forFigmaImport('pricing-cards', 'list:plans:entryType')])
        ->and((string) file_get_contents("{$root}/_fl/pricing-cards/structure.json"))->toBe($before)
        ->and($site->saved)->toBe([]);
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('retires a list it drops when no content holds it, declaring it in the written document', function () {
    $root = fl_st_root();
    [$site, $document, $hash] = fl_sa_setup($root);
    array_pop($document['root']['children']);
    $response = fl_sa_api($root, $site)->apply('pricing-cards', ['document' => $document, 'expectedHash' => $hash]);

    expect($response['status'])->toBe(200)
        ->and($response['body']['data']['retired'])->toBe([['prop' => 'plans']])
        ->and(json_decode((string) file_get_contents("{$root}/_fl/pricing-cards/content-model.json"), true)['retired'])->toBe([['prop' => 'plans']]);
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('refuses a package its validator finds wrong, before writing anything', function () {
    $root = fl_st_root();
    [$site, $document, $hash] = fl_sa_setup($root);
    $site->check = static fn (string $dir): array => [['code' => 'manifest.props', 'path' => 'component.php: props', 'message' => 'Broken.']];
    $document['root']['children'][] = ['id' => 'note', 'kind' => 'text', 'tag' => 'p', 'label' => 'Note'];
    $response = fl_sa_api($root, $site)->apply('pricing-cards', ['document' => $document, 'expectedHash' => $hash]);

    expect($response['status'])->toBe(400)
        ->and(fl_st_code($response))->toBe('invalid_package')
        ->and($response['body']['errors'][0]['path'])->toBe('component.php: props')
        ->and(json_decode((string) file_get_contents("{$root}/_fl/pricing-cards/structure.json"), true))->toBe(\celo4ever\fieldslibrary\packages\structure\StructureDocument::read(fl_sd_fixture('list')));
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('writes every file back as it was when a write throws, as devMode\'s error handler makes it, the failing one included', function () {
    $root = fl_st_root();
    [$site, $document, $hash] = fl_sa_setup($root);
    $dir = "{$root}/_fl/pricing-cards";
    $before = array_map(static fn (string $path): string => (string) file_get_contents("{$dir}/{$path}"), ['component.php' => 'component.php', 'templates/default.twig' => 'templates/default.twig', 'content-model.json' => 'content-model.json', 'structure.json' => 'structure.json']);
    $writes = 0;
    $failing = static function (string $path, string $bytes) use (&$writes): bool {
        if (++$writes === 3) {
            file_put_contents($path, 'trunc');

            throw new ErrorException('file_put_contents(): Only 5 of 900 bytes written, possibly out of free disk space');
        }

        return file_put_contents($path, $bytes) !== false;
    };
    $document['root']['children'][] = ['id' => 'note', 'kind' => 'text', 'tag' => 'p', 'label' => 'Note'];
    $response = fl_sa_api($root, $site, $failing)->apply('pricing-cards', ['document' => $document, 'expectedHash' => $hash]);

    expect($response['status'])->toBe(500)
        ->and(fl_st_code($response))->toBe('write_failed')
        ->and(array_map(static fn (string $path): string => (string) file_get_contents("{$dir}/{$path}"), array_combine(array_keys($before), array_keys($before))))->toBe($before)
        ->and($site->saved)->toBe([]);
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('asks for an elevated session to apply', function () {
    $root = fl_st_root();
    [$site, $document, $hash] = fl_sa_setup($root);
    $site->elevatedSession = false;

    expect(fl_st_code(fl_sa_api($root, $site)->apply('pricing-cards', ['document' => $document, 'expectedHash' => $hash])))->toBe('elevated_session');
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('refuses when Craft\'s installed layout would lose content the file on disk no longer shows, writing nothing', function () {
    $root = fl_st_root();
    [$site, $document, $hash] = fl_sa_setup($root);
    $site->removedPlaces = [['elementId' => 9, 'kind' => 'entry', 'title' => 'Plans page', 'cpUrl' => null]];
    $document['root']['children'][0]['tag'] = 'h3';
    $before = (string) file_get_contents("{$root}/_fl/pricing-cards/structure.json");
    $response = fl_sa_api($root, $site)->apply('pricing-cards', ['document' => $document, 'expectedHash' => $hash]);

    expect($response['status'])->toBe(409)
        ->and(fl_st_code($response))->toBe('in_use')
        ->and($response['body']['data']['places'])->toBe($site->removedPlaces)
        ->and((string) file_get_contents("{$root}/_fl/pricing-cards/structure.json"))->toBe($before);
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('applies under the component\'s lock, and answers busy while another Apply holds it, writing nothing', function () {
    $root = fl_st_root();
    [$site, $document, $hash] = fl_sa_setup($root);
    $document['root']['children'][0]['tag'] = 'h3';
    $before = (string) file_get_contents("{$root}/_fl/pricing-cards/structure.json");
    $site->lockFree = false;
    $busy = fl_sa_api($root, $site)->apply('pricing-cards', ['document' => $document, 'expectedHash' => $hash]);
    $site->lockFree = true;
    $site->locks = [];
    $done = fl_sa_api($root, $site)->apply('pricing-cards', ['document' => $document, 'expectedHash' => $hash]);

    expect([$busy['status'], fl_st_code($busy)])->toBe([409, 'busy'])
        ->and($done['status'])->toBe(200)
        ->and($site->locks)->toBe(['lock fields-library:structure:pricing-cards', 'unlock fields-library:structure:pricing-cards'])
        ->and($before)->not->toBe((string) file_get_contents("{$root}/_fl/pricing-cards/structure.json"));
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('refuses a package folder that holds a symlink, writing nothing through it', function () {
    $root = fl_st_root();
    [$site, $document, $hash] = fl_sa_setup($root);
    $outside = "{$root}/outside";
    mkdir($outside);
    rename("{$root}/_fl/pricing-cards/templates", "{$outside}/templates");
    symlink("{$outside}/templates", "{$root}/_fl/pricing-cards/templates");
    $twig = (string) file_get_contents("{$outside}/templates/default.twig");
    $document['root']['children'][0]['tag'] = 'h3';
    $response = fl_sa_api($root, $site)->apply('pricing-cards', ['document' => $document, 'expectedHash' => $hash]);

    expect([$response['status'], fl_st_code($response)])->toBe([409, 'unsafe_path'])
        ->and((string) file_get_contents("{$outside}/templates/default.twig"))->toBe($twig);
    unlink("{$root}/_fl/pricing-cards/templates");
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('refuses a structure.json that names another component', function () {
    $root = fl_st_root();
    [$site, $document, $hash] = fl_sa_setup($root);
    mkdir("{$root}/_fl/other-cards/templates", 0775, true);
    foreach (['component.php', 'structure.json', 'content-model.json', 'templates/default.twig'] as $path) {
        copy("{$root}/_fl/pricing-cards/{$path}", "{$root}/_fl/other-cards/{$path}");
    }
    $response = fl_sa_api($root, $site)->apply('other-cards', ['document' => $document, 'expectedHash' => $hash]);

    expect([$response['status'], fl_st_code($response)])->toBe([409, 'not_structure']);
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('says which earlier migration of the package an Apply replaced', function () {
    $root = fl_st_root();
    [$site, $document, $hash] = fl_sa_setup($root);
    $earlier = array_values(array_filter(scandir("{$root}/migrations") ?: [], static fn (string $file): bool => str_ends_with($file, '.php')));
    $document['root']['children'][] = ['id' => 'note', 'kind' => 'text', 'tag' => 'p', 'label' => 'Note'];
    $response = fl_sa_api($root, $site)->apply('pricing-cards', ['document' => $document, 'expectedHash' => $hash]);

    expect($response['body']['data']['removed'])->toBe($earlier)
        ->and($earlier)->not->toBe([]);
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});
