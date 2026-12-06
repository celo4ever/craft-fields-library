<?php

use celo4ever\fieldslibrary\presets\BatchReport;
use celo4ever\fieldslibrary\presets\ImportRenames;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

// An import's preset follows its Figma style option when the option is renamed (src/presets/ImportRenames.php): the
// install keeps a stored name, so the names the lock keeps say which stored names were Figma's.

// Pre:  $names is the lock's names; $files is preset handle => [uid, name] as the package's files hold them
// Post: returns a package directory holding them
function fl_ir_package(array $names, array $files): string
{
    $dir = sys_get_temp_dir() . '/fl-import-renames-' . bin2hex(random_bytes(4));
    mkdir("{$dir}/presets", 0775, true);
    file_put_contents("{$dir}/figma.lock.json", json_encode(['handle' => 'hero'] + ($names === [] ? [] : ['names' => $names])));
    foreach ($files as $handle => [$uid, $name]) {
        file_put_contents("{$dir}/presets/{$handle}.json", json_encode(['uid' => $uid, 'name' => $name]));
    }

    return $dir;
}

// Two stored presets stand for an import's: hero «Split» and «Centered».
const FL_IR_SPLIT = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
const FL_IR_CENTERED = 'd327fb60-cea4-4fdd-b90a-47e60576bb93';

it('renames a stored preset whose name is one its Figma option had, and keeps a name the site gave it', function () {
    $h = Harness::real();
    expect($h->service->install()->ok())->toBeTrue();
    $dir = fl_ir_package(['split' => ['Split'], 'centered' => ['Middle']], ['split' => [FL_IR_SPLIT, 'Split screen'], 'centered' => [FL_IR_CENTERED, 'Middle aligned']]);
    $report = new BatchReport('install', false);
    ImportRenames::follow($h->manager(), $dir, 'hero', $report);

    expect($h->manager()->byUid(FL_IR_SPLIT)->name)->toBe('Split screen')
        ->and($h->manager()->byUid(FL_IR_CENTERED)->name)->toBe('Centered')
        ->and($report->items())->toBe([['action' => 'rename', 'component' => 'hero', 'handle' => 'split', 'uid' => FL_IR_SPLIT, 'reason' => '«Split» → «Split screen», as in Figma']])
        ->and($report->ok())->toBeTrue();
});

it('says what a dry run would rename and writes nothing, and does nothing for a package whose lock keeps no names', function () {
    $h = Harness::real();
    expect($h->service->install()->ok())->toBeTrue();
    $dry = new BatchReport('install', true);
    ImportRenames::follow($h->manager(), fl_ir_package(['split' => ['Split']], ['split' => [FL_IR_SPLIT, 'Split screen']]), 'hero', $dry);
    $none = new BatchReport('install', false);
    ImportRenames::follow($h->manager(), fl_ir_package([], ['split' => [FL_IR_SPLIT, 'Split screen']]), 'hero', $none);

    expect(array_column($dry->items(), 'action'))->toBe(['rename'])
        ->and($h->manager()->byUid(FL_IR_SPLIT)->name)->toBe('Split')
        ->and($none->items())->toBe([]);
});
