<?php

use celo4ever\fieldslibrary\controllers\EditorController;
use celo4ever\fieldslibrary\figma\model\Modeler;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\packages\structure\StructureBoot;
use celo4ever\fieldslibrary\packages\structure\StructureDocument;
use celo4ever\fieldslibrary\packages\structure\StructurePackage;
use celo4ever\fieldslibrary\packages\structure\PresetWriter;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Structure\Support\FakeStructureSite;

// What the editor gets to run Structure mode (docs/specs/STRUCTURE-MODE.md §4.6): the applied document and its hash, and
// the rules it would otherwise copy (the palette, Craft's reserved handles, the importer's renames, the limits), only
// for a package Structure mode made and behind the gate; the draft preview merging new elements' starting looks; and
// New component installing its default preset.

require_once __DIR__ . '/support.php';

it('gives the editor the applied document, its hash and the rules, for a structure package behind the gate', function () {
    $root = fl_st_root();
    fl_st_api($root)->create(['handle' => 'news-cards', 'name' => 'News cards', 'engine' => 'modules']);
    $dir = "{$root}/_fl/news-cards";
    $boot = StructureBoot::of($dir, true, 'https://cp.test/admin/utilities/migrations');

    expect($boot['document'])->toBe(StructureDocument::read(json_decode((string) file_get_contents("{$dir}/structure.json"), true)))
        ->and($boot['hash'])->toBe(sha1((string) file_get_contents("{$dir}/structure.json")))
        ->and(array_keys($boot['palette']))->toBe(array_keys(StructureDocument::KINDS))
        ->and($boot['palette']['title'])->toBe(['label' => 'Title', 'tags' => StructureDocument::KINDS['title']])
        ->and($boot['reserved'])->toContain('title')
        ->and($boot['renames'])->toBe(Modeler::RENAMES)
        ->and($boot['limits'])->toBe(['elements' => 120, 'depth' => 8, 'label' => 60, 'previewMin' => 1, 'previewMax' => 8, 'labelPattern' => StructureDocument::LABEL_SOURCE, 'handle' => 32, 'id' => 24])
        ->and($boot['migrationsUrl'])->toBe('https://cp.test/admin/utilities/migrations');
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('gives nothing outside the gate, or for a package Structure mode did not make', function () {
    $root = fl_st_root();
    fl_st_api($root)->create(['handle' => 'news-cards', 'name' => 'News cards', 'engine' => 'modules']);
    mkdir("{$root}/_fl/by-hand", 0775, true);

    expect(StructureBoot::of("{$root}/_fl/news-cards", false))->toBeNull()
        ->and(StructureBoot::of("{$root}/_fl/by-hand", true))->toBeNull()
        ->and(StructureBoot::of("{$root}/_fl/missing", true))->toBeNull();
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('carries the structure payload in the editor page\'s boot', function () {
    $boot = EditorController::pageBoot(['urls' => []], 'https://cp.test/imports', [], structure: ['hash' => 'abc']);

    expect($boot['structure'])->toBe(['hash' => 'abc'])
        ->and(EditorController::pageBoot(['urls' => []], 'https://cp.test/imports', [])['structure'])->toBeNull();
});

it('previews a draft\'s new elements on their starting look, merged into the preset\'s settings', function () {
    $root = fl_st_root();
    $site = new FakeStructureSite();
    $document = fl_sd_fixture('list');
    foreach (StructurePackage::files(StructureDocument::read($document), RenderHarness::registry()) as $path => $bytes) {
        if (!is_dir(dirname("{$root}/_fl/pricing-cards/{$path}"))) {
            mkdir(dirname("{$root}/_fl/pricing-cards/{$path}"), 0775, true);
        }
        file_put_contents("{$root}/_fl/pricing-cards/{$path}", $bytes);
    }
    $settings = PresetWriter::preset(StructureDocument::read($document), RenderHarness::registry())['settings'];
    $document['root']['children'][] = ['id' => 'note', 'kind' => 'text', 'tag' => 'p', 'label' => 'Note'];
    $merged = fl_st_api($root, $site)->preview(['component' => 'pricing-cards', 'document' => $document, 'settings' => $settings]);
    $bare = fl_st_api($root, $site)->preview(['document' => $document, 'settings' => $settings]);

    expect($merged['body']['data']['html'])->toMatch('/<p class="[^"]*fl-text-body-md[^"]*"[^>]*data-fl-node="note"/')
        ->and($bare['body']['data']['html'])->toMatch('/<p data-fl-node="note"/');
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});

it('installs a new component\'s default preset and answers its uid, so the editor opens it', function () {
    $root = fl_st_root();
    $site = new FakeStructureSite();
    $response = fl_st_api($root, $site)->create(['handle' => 'news-cards', 'name' => 'News cards', 'engine' => 'modules']);

    expect($site->installed)->toBe(['news-cards'])
        ->and($response['body']['data']['preset'])->toBe(StableUid::forComponentPreset('news-cards', 'default'));
    fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
});
