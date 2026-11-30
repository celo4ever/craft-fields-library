<?php

use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\templates\Template;

require_once __DIR__ . '/support.php';

// A template's writes (docs/specs/PAGE-TEMPLATES.md §4.1): Project Config at fieldsLibrary.templates, one map Craft writes
// a file per template from, each template with an opaque version that a write sends back as expectedVersion.

it('creates a template in Project Config, with a new uid, the next sort order and its version', function () {
    [$manager, $store] = fl_tpl_manager();
    $first = $manager->save(fl_tpl_body());
    $second = $manager->save(fl_tpl_body(['handle' => 'landing', 'name' => 'Landing']));

    expect($first->ok)->toBeTrue()
        ->and($first->data->uid)->toBe('00000001-0000-4000-8000-000000000001')
        ->and($second->data->sortOrder)->toBe(2)
        ->and($store->get(Template::CONFIG_ROOT)[$first->data->uid])->toBe([
            'handle' => 'home',
            'name' => 'Home',
            'sections' => [['id' => FL_TPL_SLOT_A, 'modules' => [['component' => 'hero', 'id' => FL_TPL_SLOT_B, 'preset' => FL_TPL_HERO]], 'preset' => FL_TPL_SECTION]],
            'sortOrder' => 1,
        ])
        ->and(array_map(static fn (Template $t): string => $t->handle, $manager->all()))->toBe(['home', 'landing'])
        ->and($first->data->version())->toMatch('/^[0-9a-f]{40}$/');
});

it('keeps a uid the body gives, as an import does', function () {
    [$manager] = fl_tpl_manager();

    expect($manager->save(fl_tpl_body(['uid' => '55555555-5555-4555-8555-555555555555']))->data->uid)->toBe('55555555-5555-4555-8555-555555555555');
});

it('reads a template back as it wrote it: the same sections and the same version', function () {
    [$manager] = fl_tpl_manager();
    $saved = $manager->save(fl_tpl_body(['sections' => [['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_POPUP]]]))->data;
    $read = $manager->byUid($saved->uid);

    expect($read->sections)->toBe([['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_POPUP, 'modules' => []]])
        ->and($read->version())->toBe($saved->version());
});

it('updates a template at the version it was read at, and refuses a stale one with the current template', function () {
    [$manager] = fl_tpl_manager();
    $saved = $manager->save(fl_tpl_body())->data;
    $renamed = $manager->save(fl_tpl_body(['uid' => $saved->uid, 'name' => 'Home page', PresetVersion::FIELD => $saved->version()]));
    $stale = $manager->save(fl_tpl_body(['uid' => $saved->uid, 'name' => 'Front', PresetVersion::FIELD => $saved->version()]));

    expect($renamed->ok)->toBeTrue()
        ->and($renamed->data->name)->toBe('Home page')
        ->and($renamed->data->sortOrder)->toBe($saved->sortOrder)
        ->and($stale->ok)->toBeFalse()
        ->and($stale->errors[0]['code'])->toBe(PresetVersion::E_CONFLICT)
        ->and($stale->data->name)->toBe('Home page');
});

it('writes nothing while read-only or when the body does not validate', function () {
    [$readOnly, $store] = fl_tpl_manager(canEdit: false);
    [$manager, $other] = fl_tpl_manager();

    expect($readOnly->save(fl_tpl_body())->errors[0]['code'])->toBe(PresetManager::E_READ_ONLY)
        ->and($store->writes)->toBe([])
        ->and($manager->save(fl_tpl_body(['name' => '']))->ok)->toBeFalse()
        ->and($other->writes)->toBe([]);
});

it('deletes a template at its version, and removes the map with the last one', function () {
    [$manager, $store] = fl_tpl_manager();
    $home = $manager->save(fl_tpl_body())->data;
    $landing = $manager->save(fl_tpl_body(['handle' => 'landing', 'name' => 'Landing']))->data;

    expect($manager->delete($home->uid, 'f00')->errors[0]['code'])->toBe(PresetVersion::E_CONFLICT)
        ->and($manager->delete('66666666-6666-4666-8666-666666666666')->errors[0]['code'])->toBe(PresetManager::E_NOT_FOUND)
        ->and($manager->delete($home->uid, $home->version())->ok)->toBeTrue()
        ->and(array_keys($store->get(Template::CONFIG_ROOT)))->toBe([$landing->uid])
        ->and($manager->delete($landing->uid)->ok)->toBeTrue()
        ->and($store->get(Template::CONFIG_ROOT))->toBeNull();
});

it('refuses a delete while read-only', function () {
    [$manager] = fl_tpl_manager(canEdit: false);

    expect($manager->delete(FL_TPL_SLOT_A)->errors[0]['code'])->toBe(PresetManager::E_READ_ONLY);
});

it('lists every preset a template uses, with its path, for the delete guard', function () {
    [$manager] = fl_tpl_manager();

    expect($manager->save(fl_tpl_body())->data->presetUids())->toBe([
        ['uid' => FL_TPL_SECTION, 'path' => 'sections.0.preset'],
        ['uid' => FL_TPL_HERO, 'path' => 'sections.0.modules.0.preset'],
    ]);
});
