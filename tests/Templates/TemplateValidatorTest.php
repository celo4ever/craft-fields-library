<?php

use celo4ever\fieldslibrary\presets\PresetManager;

require_once __DIR__ . '/support.php';

// A template's rules (docs/specs/PAGE-TEMPLATES.md §4.1): a handle and a name; Sections on Section presets, each holding
// module blocks, each a modules-engine component on one of its own presets; every id a uuid, once in the template.

// Pre:  $body is a template body
// Post: returns the error codes of validating $body by path, [] when it is valid
function fl_tplv_errors(mixed $body): array
{
    [$manager] = fl_tpl_manager();
    $codes = [];
    foreach ($manager->validate($body)->errors() as $error) {
        $codes[$error['path']] = $error['code'];
    }

    return $codes;
}

it('accepts a Section holding a Hero, and a popup Section with no blocks', function () {
    expect(fl_tplv_errors(fl_tpl_body()))->toBe([])
        ->and(fl_tplv_errors(fl_tpl_body(['sections' => [['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_POPUP]]])))->toBe([])
        ->and(fl_tplv_errors(fl_tpl_body(['sections' => []])))->toBe([]);
});

it('refuses a body that is no object, and asks for a name and a valid handle', function () {
    expect(fl_tplv_errors('home'))->toBe(['' => PresetManager::E_INVALID_TYPE])
        ->and(fl_tplv_errors(fl_tpl_body(['name' => '  '])))->toBe(['name' => PresetManager::E_REQUIRED])
        ->and(fl_tplv_errors(fl_tpl_body(['handle' => ''])))->toBe(['handle' => PresetManager::E_REQUIRED])
        ->and(fl_tplv_errors(fl_tpl_body(['handle' => 'Home Page'])))->toBe(['handle' => PresetManager::E_INVALID]);
});

it('refuses a uid that is no uuid, which would write another Project Config path, and takes a missing one', function () {
    expect(fl_tplv_errors(fl_tpl_body(['uid' => 'a.b'])))->toBe(['uid' => PresetManager::E_INVALID])
        ->and(fl_tplv_errors(fl_tpl_body(['uid' => 7])))->toBe(['uid' => PresetManager::E_INVALID])
        ->and(fl_tplv_errors(fl_tpl_body(['uid' => '66666666-6666-4666-8666-666666666666'])))->toBe([])
        ->and(fl_tplv_errors(fl_tpl_body(['uid' => ''])))->toBe([]);
});

it('refuses a handle another template holds, but not the template\'s own', function () {
    [$manager] = fl_tpl_manager();
    $saved = $manager->save(fl_tpl_body())->data;
    $codes = static fn ($outcome): array => array_column($outcome->errors(), 'code', 'path');

    expect($codes($manager->validate(fl_tpl_body(['name' => 'Other']))))->toBe(['handle' => PresetManager::E_UNIQUE])
        ->and($codes($manager->validate(fl_tpl_body(['uid' => $saved->uid, 'name' => 'Renamed']))))->toBe([]);
});

it('refuses a Section on a preset that is missing or of another component', function () {
    expect(fl_tplv_errors(fl_tpl_body(['sections' => [['id' => FL_TPL_SLOT_A, 'preset' => '99999999-9999-4999-8999-999999999999']]])))->toBe(['sections.0.preset' => PresetManager::E_NOT_FOUND])
        ->and(fl_tplv_errors(fl_tpl_body(['sections' => [['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_HERO]]])))->toBe(['sections.0.preset' => PresetManager::E_INVALID]);
});

it('refuses a block that is no module, an unknown component, and a preset of another component', function () {
    $block = static fn (array $module): array => fl_tpl_body(['sections' => [['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_SECTION, 'modules' => [['id' => FL_TPL_SLOT_B] + $module]]]]);

    expect(fl_tplv_errors($block(['component' => 'nav', 'preset' => FL_TPL_NAV])))->toBe(['sections.0.modules.0.component' => PresetManager::E_INVALID])
        ->and(fl_tplv_errors($block(['component' => 'section', 'preset' => FL_TPL_SECTION])))->toBe(['sections.0.modules.0.component' => PresetManager::E_INVALID])
        ->and(fl_tplv_errors($block(['component' => 'gallery', 'preset' => FL_TPL_HERO])))->toBe(['sections.0.modules.0.component' => PresetManager::E_UNKNOWN_COMPONENT])
        ->and(fl_tplv_errors($block(['component' => 'key-figures', 'preset' => FL_TPL_HERO])))->toBe(['sections.0.modules.0.preset' => PresetManager::E_INVALID])
        ->and(fl_tplv_errors($block(['component' => 'hero', 'preset' => ''])))->toBe(['sections.0.modules.0.preset' => PresetManager::E_REQUIRED]);
});

it('refuses ids that are no uuid or appear twice, and gives a missing id one', function () {
    [$manager] = fl_tpl_manager();
    $twice = fl_tpl_body(['sections' => [
        ['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_SECTION, 'modules' => [['id' => FL_TPL_SLOT_A, 'component' => 'hero', 'preset' => FL_TPL_HERO]]],
    ]]);
    $missing = $manager->validate(fl_tpl_body(['sections' => [['preset' => FL_TPL_SECTION, 'modules' => [['component' => 'hero', 'preset' => FL_TPL_HERO]]]]]));

    expect(fl_tplv_errors(fl_tpl_body(['sections' => [['id' => 'slot-1', 'preset' => FL_TPL_SECTION]]])))->toBe(['sections.0.id' => PresetManager::E_INVALID])
        ->and(fl_tplv_errors($twice))->toBe(['sections.0.modules.0.id' => PresetManager::E_DUPLICATE])
        ->and($missing->ok())->toBeTrue()
        ->and($missing->normalized()['sections'][0]['id'])->toBe('00000001-0000-4000-8000-000000000001')
        ->and($missing->normalized()['sections'][0]['modules'][0]['id'])->toBe('00000002-0000-4000-8000-000000000002');
});

it('checks only the Sections and blocks of a draft to preview, whatever its name and handle', function () {
    [$manager] = fl_tpl_manager();
    $manager->save(fl_tpl_body());

    expect($manager->validateSections(fl_tpl_body(['name' => '', 'handle' => 'home']))->ok())->toBeTrue()
        ->and(array_column($manager->validateSections(fl_tpl_body(['name' => '', 'sections' => [['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_HERO]]]))->errors(), 'path'))->toBe(['sections.0.preset']);
});

it('refuses lists that are no lists, and keeps only the keys a template stores', function () {
    [$manager] = fl_tpl_manager();
    $extra = $manager->validate(fl_tpl_body(['colour' => 'red', 'sections' => [['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_SECTION, 'anchor' => 'top']]]));

    expect(fl_tplv_errors(fl_tpl_body(['sections' => ['a' => []]])))->toBe(['sections' => PresetManager::E_INVALID_TYPE])
        ->and(fl_tplv_errors(fl_tpl_body(['sections' => [['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_SECTION, 'modules' => 'hero']]])))->toBe(['sections.0.modules' => PresetManager::E_INVALID_TYPE])
        ->and($extra->normalized())->toBe(['handle' => 'home', 'name' => 'Home', 'sections' => [['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_SECTION, 'modules' => []]]]);
});
