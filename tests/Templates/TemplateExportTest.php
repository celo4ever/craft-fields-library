<?php

use celo4ever\fieldslibrary\presets\BatchReport;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetExport;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\templates\TemplateExport;

require_once __DIR__ . '/support.php';

// A template file (docs/specs/PAGE-TEMPLATES.md §4.1): the templates and every preset they use, so another site imports a
// template whole. The import brings the presets in first, then the templates, each keeping its uid.

// Pre:  $uids are preset uids
// Post: returns PresetExport::of() over the fixture presets they name, as the service passes it to export()
function fl_tple_presets(array $uids): array
{
    $presets = fl_tpl_presets();

    return PresetExport::of(array_values(array_filter(array_map(static fn (string $uid): ?Preset => $presets[$uid] ?? null, $uids))), static fn (string $uid): ?Preset => $presets[$uid] ?? null, 'Craft Base', '2026-11-29T10:00:00Z', '2.26.0');
}

// Pre:  $file is a template file
// Post: returns a preset import that reports one 'create' per preset of $file and records the call in $calls
function fl_tple_importer(array &$calls, bool $ok = true): Closure
{
    return static function (mixed $file, bool $dryRun) use (&$calls, $ok): BatchReport {
        $calls[] = [count($file['presets'] ?? []), $dryRun];
        $report = new BatchReport('import', $dryRun);
        foreach ($file['presets'] ?? [] as $n => $preset) {
            $report->add(['action' => $ok ? 'create' : 'invalid', 'component' => $preset['component'], 'handle' => $preset['handle'], 'uid' => $preset['uid'], 'path' => "presets[{$n}]"]);
        }

        return $report;
    };
}

it('writes the templates and every preset they use, each once', function () {
    [$manager] = fl_tpl_manager();
    $manager->save(fl_tpl_body());
    $manager->save(fl_tpl_body(['handle' => 'landing', 'name' => 'Landing']));
    $export = $manager->export(null, fl_tple_presets(...));

    expect($export['file']['schema'])->toBe(TemplateExport::SCHEMA)
        ->and($export['file']['site'])->toBe('Craft Base')
        ->and($export['file']['schemaVersion'])->toBe('2.26.0')
        ->and(array_column($export['file']['templates'], 'handle'))->toBe(['home', 'landing'])
        ->and(array_keys($export['file']['templates'][0]))->toBe(['uid', 'handle', 'name', 'sortOrder', 'sections'])
        ->and(array_column($export['file']['presets'], 'uid'))->toBe([FL_TPL_SECTION, FL_TPL_HERO]);
});

it('writes one template by its uid, and nothing for a uid no template holds', function () {
    [$manager] = fl_tpl_manager();
    $home = $manager->save(fl_tpl_body())->data;
    $manager->save(fl_tpl_body(['handle' => 'landing', 'name' => 'Landing', 'sections' => [['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_POPUP]]]));

    expect(array_column($manager->export($home->uid, fl_tple_presets(...))['file']['templates'], 'handle'))->toBe(['home'])
        ->and($manager->export('66666666-6666-4666-8666-666666666666', fl_tple_presets(...)))->toBeNull();
});

it('imports the presets first, then the templates with their uids, and reads back the same templates', function () {
    [$source] = fl_tpl_manager();
    $source->save(fl_tpl_body(['uid' => '55555555-5555-4555-8555-555555555555']));
    $file = $source->export(null, fl_tple_presets(...))['file'];
    [$target] = fl_tpl_manager();
    $calls = [];
    $report = $target->import($file, fl_tple_importer($calls), false);

    expect($report->ok())->toBeTrue()
        ->and($calls)->toBe([[2, false]])
        ->and(array_column($report->items(), 'action', 'path'))->toBe(['presets[0]' => 'create', 'presets[1]' => 'create', 'templates[0]' => 'create'])
        ->and($target->byUid('55555555-5555-4555-8555-555555555555')?->sections)->toBe($source->byUid('55555555-5555-4555-8555-555555555555')->sections)
        ->and(array_column($target->import($file, fl_tple_importer($calls), false)->items(), 'action', 'path')['templates[0]'])->toBe('update');
});

it('validates the templates against the file\'s own presets in a dry run, and writes nothing', function () {
    [$source] = fl_tpl_manager();
    $source->save(fl_tpl_body());
    $file = $source->export(null, fl_tple_presets(...))['file'];
    $file['presets'][] = ['component' => 'hero', 'variant' => 'default', 'handle' => 'new', 'name' => 'New', 'uid' => '99999999-9999-4999-8999-999999999999', 'settings' => []];
    $file['templates'][0]['sections'][0]['modules'][0]['preset'] = '99999999-9999-4999-8999-999999999999';
    [$target, $store] = fl_tpl_manager();
    $calls = [];
    $report = $target->import($file, fl_tple_importer($calls), true);

    expect($report->ok())->toBeTrue()
        ->and($report->dryRun)->toBeTrue()
        ->and($calls)->toBe([[3, true]])
        ->and(array_column($report->items(), 'action', 'path')['templates[0]'])->toBe('create')
        ->and($store->writes)->toBe([]);
});

it('stops before the templates when the presets do not import, and refuses a file of another kind', function () {
    [$source] = fl_tpl_manager();
    $source->save(fl_tpl_body());
    $file = $source->export(null, fl_tple_presets(...))['file'];
    [$target, $store] = fl_tpl_manager();
    $calls = [];
    $failed = $target->import($file, fl_tple_importer($calls, false), false);
    $other = $target->import(['schema' => PresetExport::SCHEMA, 'presets' => []], fl_tple_importer($calls), false);

    expect($failed->ok())->toBeFalse()
        ->and(array_column($failed->items(), 'path'))->toBe(['presets[0]', 'presets[1]'])
        ->and($store->writes)->toBe([])
        ->and($other->ok())->toBeFalse()
        ->and($other->errors()[0]['code'])->toBe(PresetManager::E_INVALID_TYPE);
});

it('imports nothing, not even the presets, when a template does not validate, and reports its errors at its path', function () {
    [$source] = fl_tpl_manager();
    $source->save(fl_tpl_body());
    $file = $source->export(null, fl_tple_presets(...))['file'];
    $file['templates'][0]['sections'][0]['modules'][0]['component'] = 'nav';
    [$target, $store] = fl_tpl_manager();
    $calls = [];
    $report = $target->import($file, fl_tple_importer($calls), false);
    $item = $report->items()[0];

    expect($report->ok())->toBeFalse()
        ->and($calls)->toBe([])
        ->and($store->writes)->toBe([])
        ->and($item['action'])->toBe('invalid')
        ->and($item['path'])->toBe('templates[0]')
        ->and(array_column($item['errors'], 'path'))->toContain('sections.0.modules.0.component');
});

it('imports templates that use only the site\'s own presets, from a file with no presets, without the preset import', function () {
    [$manager] = fl_tpl_manager();
    $calls = [];
    $report = $manager->import(['schema' => TemplateExport::SCHEMA, 'templates' => [fl_tpl_body()], 'presets' => []], fl_tple_importer($calls), false);

    expect($report->ok())->toBeTrue()
        ->and($calls)->toBe([])
        ->and(array_column($report->items(), 'action', 'path'))->toBe(['templates[0]' => 'create'])
        ->and(array_map(static fn ($t): string => $t->handle, $manager->all()))->toBe(['home']);
});

it('refuses an import while read-only, before the presets', function () {
    [$manager] = fl_tpl_manager(canEdit: false);
    $calls = [];
    $report = $manager->import(['schema' => TemplateExport::SCHEMA, 'templates' => [], 'presets' => []], fl_tple_importer($calls), false);

    expect($report->errors()[0]['code'])->toBe(PresetManager::E_READ_ONLY)
        ->and($calls)->toBe([]);
});
