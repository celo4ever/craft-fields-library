<?php

use celo4ever\fieldslibrary\packages\MigrationWriter;
use celo4ever\fieldslibrary\packages\structure\StructureApi;
use celo4ever\fieldslibrary\packages\structure\StructurePreview;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Structure\Support\FakeStructureSite;

// The Structure mode API (docs/specs/STRUCTURE-MODE.md §4.4, §4.5, §7): the gate on every endpoint, the draft preview and
// a new component made from a blank canvas, each answering the plugin's envelope.

require_once __DIR__ . '/support.php';
require_once __DIR__ . '/../Packages/support.php';

describe('the gate', function () {
    it('refuses someone who is not an admin, on every endpoint', function () {
        $root = fl_st_root();
        $api = fl_st_api($root, new FakeStructureSite(admin: false));

        expect($api->preview(['document' => fl_sd_fixture('blank')])['status'])->toBe(403)
            ->and(fl_st_code($api->preview(['document' => fl_sd_fixture('blank')])))->toBe('forbidden')
            ->and(fl_st_code($api->create(['handle' => 'news-cards', 'name' => 'News cards', 'engine' => 'modules'])))->toBe('forbidden');
        fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
    });

    it('refuses outside a development environment', function () {
        $root = fl_st_root();
        $api = fl_st_api($root, new FakeStructureSite(dev: false));

        expect(fl_st_code($api->preview(['document' => fl_sd_fixture('blank')])))->toBe('dev_only')
            ->and(fl_st_code($api->create(['handle' => 'news-cards', 'name' => 'News cards', 'engine' => 'modules'])))->toBe('dev_only');
        fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
    });

    it('asks for an elevated session to write files, not to preview', function () {
        $root = fl_st_root();
        $api = fl_st_api($root, new FakeStructureSite(elevatedSession: false));
        $create = $api->create(['handle' => 'news-cards', 'name' => 'News cards', 'engine' => 'modules']);

        expect($create['status'])->toBe(403)
            ->and(fl_st_code($create))->toBe('elevated_session')
            ->and($api->preview(['document' => fl_sd_fixture('blank')])['status'])->toBe(200)
            ->and(is_dir("{$root}/_fl/news-cards"))->toBeFalse();
        fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
    });

    it('routes its endpoints through the API\'s gate as writes that only answer POST', function () {
        foreach (['structure-preview', 'structure-create', 'structure-apply'] as $action) {
            expect(ApiEnvelope::WRITE_ACTIONS)->toContain($action)
                ->and(ApiEnvelope::POST_ACTIONS)->toContain($action);
        }
    });
});

describe('structure/preview', function () {
    it('answers a draft\'s html and notes', function () {
        $root = fl_st_root();
        $response = fl_st_api($root)->preview(['document' => fl_sd_fixture('list'), 'settings' => []]);

        expect($response['status'])->toBe(200)
            ->and($response['body']['data']['html'])->toContain('data-fl-node="plans"')
            ->and($response['body']['data']['notes'])->toBeArray();
        fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
    });

    it('refuses a draft far larger than any component before reading it', function () {
        $document = fl_sd_fixture('blank');
        $document['root']['children'] = array_map(static fn (int $i): array => ['id' => "image{$i}", 'kind' => 'image', 'label' => "Image {$i}"], range(1, 8000));
        $response = fl_st_api(fl_st_root())->preview(['document' => $document]);

        expect([$response['status'], fl_st_code($response)])->toBe([413, 'too_large']);
    });

    it('refuses an invalid draft with its code and where', function () {
        $root = fl_st_root();
        $document = fl_sd_fixture('texts');
        $document['root']['children'][0]['tag'] = 'script';
        $response = fl_st_api($root)->preview(['document' => $document]);

        expect($response['status'])->toBe(400)
            ->and(fl_st_code($response))->toBe('structure.tag')
            ->and($response['body']['errors'][0]['path'])->toBe('root.children.0.tag');
        fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
    });
});

describe('structure/create', function () {
    it('makes a component from a blank canvas: its package, which validates, and its migration', function () {
        $root = fl_st_root();
        $response = fl_st_api($root)->create(['handle' => 'news-cards', 'name' => 'News cards', 'engine' => 'modules']);
        $dir = "{$root}/_fl/news-cards";

        expect($response['status'])->toBe(200)
            ->and($response['body']['data']['handle'])->toBe('news-cards')
            ->and($response['body']['data']['files'])->toBe(['component.php', 'templates/default.twig', 'content-model.json', 'presets/default.json', 'structure.json'])
            ->and($response['body']['data']['migration'])->toBe('m261126_120000_fl_component_news_cards.php')
            ->and($response['body']['data']['apply'])->toBeTrue()
            ->and(fl_pk_check($dir))->toBe([])
            ->and(is_file("{$root}/migrations/m261126_120000_fl_component_news_cards.php"))->toBeTrue()
            ->and(json_decode((string) file_get_contents("{$dir}/structure.json"), true)['root'])->toBe(['id' => 'root', 'kind' => 'box', 'tag' => 'div', 'label' => 'Section', 'children' => []]);
        fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
    });

    it('roots a section\'s blank canvas in a section', function () {
        $root = fl_st_root();
        fl_st_api($root)->create(['handle' => 'news-band', 'name' => 'News band', 'engine' => 'sections']);

        expect(json_decode((string) file_get_contents("{$root}/_fl/news-band/structure.json"), true)['root']['tag'])->toBe('section');
        fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
    });

    it('refuses a handle a component or a folder takes, and objects another uid holds', function () {
        $root = fl_st_root();
        mkdir("{$root}/_fl/used-folder", 0775, true);
        $taken = fl_st_api($root, new FakeStructureSite(taken: ['hero']))->create(['handle' => 'hero', 'name' => 'Hero', 'engine' => 'modules']);
        $folder = fl_st_api($root)->create(['handle' => 'used-folder', 'name' => 'Used folder', 'engine' => 'modules']);
        $conflict = fl_st_api($root, new FakeStructureSite(conflictMessages: ['The entry type newsCards is another component\'s.']))->create(['handle' => 'news-cards', 'name' => 'News cards', 'engine' => 'modules']);

        expect([$taken['status'], fl_st_code($taken)])->toBe([409, 'handle_taken'])
            ->and([$folder['status'], fl_st_code($folder)])->toBe([409, 'handle_taken'])
            ->and([$conflict['status'], fl_st_code($conflict)])->toBe([409, 'conflicts'])
            ->and(is_dir("{$root}/_fl/news-cards"))->toBeFalse()
            ->and(glob("{$root}/migrations/*") ?: [])->toBe([]);
        fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
    });

    it('refuses a handle whose migration files remain, naming them and removing none', function () {
        $root = fl_st_root();
        $left = 'm261101_000000_fl_component_news_cards.php';
        file_put_contents("{$root}/migrations/{$left}", "<?php\n");
        $response = fl_st_api($root)->create(['handle' => 'news-cards', 'name' => 'News cards', 'engine' => 'modules']);

        expect([$response['status'], fl_st_code($response)])->toBe([409, 'handle_taken'])
            ->and($response['body']['errors'][0]['message'])->toContain($left)
            ->and(is_file("{$root}/migrations/{$left}"))->toBeTrue()
            ->and(is_dir("{$root}/_fl/news-cards"))->toBeFalse();
        fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
    });

    it('refuses a bad handle, name or engine with the document\'s code', function () {
        $root = fl_st_root();
        $api = fl_st_api($root);

        expect(fl_st_code($api->create(['handle' => '../x', 'name' => 'X', 'engine' => 'modules'])))->toBe('structure.handle')
            ->and(fl_st_code($api->create(['handle' => 'news-cards', 'name' => '<b>', 'engine' => 'modules'])))->toBe('structure.label')
            ->and(fl_st_code($api->create(['handle' => 'news-cards', 'name' => 'News', 'engine' => 'globals'])))->toBe('structure.field')
            ->and(glob("{$root}/_fl/*") ?: [])->toBe([]);
        fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
    });

    it('writes its migration with the component kind, as components/migration does', function () {
        $root = fl_st_root();
        fl_st_api($root)->create(['handle' => 'news-cards', 'name' => 'News cards', 'engine' => 'modules']);
        $source = (string) file_get_contents("{$root}/migrations/m261126_120000_fl_component_news_cards.php");

        expect($source)->toContain('PackageInstaller')
            ->and(MigrationWriter::plan("{$root}/migrations", 'news-cards', MigrationWriter::packageFiles("{$root}/_fl/news-cards"), new DateTimeImmutable(), MigrationWriter::COMPONENT)['source'])->toBeNull();
        fl_sd_remove($root, sys_get_temp_dir(), 'fl-st-');
    });
});
