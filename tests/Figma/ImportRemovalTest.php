<?php

use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\build\PackageBuilder;
use celo4ever\fieldslibrary\figma\ImportRemoval;
use celo4ever\fieldslibrary\figma\ImportRemovalApi;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once __DIR__ . '/support.php';

// Removing imports from the CP's Imports pages (src/figma/ImportRemovalApi.php over src/figma/ImportRemoval.php, the
// steps figma/remove runs): the preset domain checks every import before any goes, and each removal runs figma/remove's
// steps in order. The library's hero and cta components stand for imports here: their PresetFields are placed in the
// harness, and their packages are locks in a temporary folder.

const FL_IR_FILE = 'aBO6tKTGKPyZFnKAWRG9Vn';

// Pre:  $imports is handle => its Figma node in FL_IR_FILE; $calls collects what the removal's steps were asked
// Post: returns a removal over the harness's presets and a catalogue of those imports, its steps recorded in $calls
function fl_ir_removal(Harness $h, array $imports, array &$calls): ImportRemoval
{
    $root = fl_fg_temp();
    $packages = [];
    foreach ($imports as $handle => $nodeId) {
        mkdir("{$root}/{$handle}", 0775, true);
        file_put_contents("{$root}/{$handle}/" . ImportCatalog::LOCK, Artifact::encode([
            'schema' => PackageBuilder::LOCK_SCHEMA,
            'handle' => $handle,
            'source' => ['fileKey' => FL_IR_FILE, 'fileName' => 'Test', 'nodeId' => $nodeId, 'lastModified' => '2026-12-07T08:00:00Z', 'rootName' => 'X', 'variant' => 'Breakpoint=Desktop', 'version' => '1'],
            'snapshot' => 'x',
            'nodes' => [],
        ]));
        $packages[] = ['handle' => $handle, 'category' => 'modules', 'dir' => "{$root}/{$handle}"];
    }

    return new ImportRemoval(
        $h->manager(),
        ImportCatalog::build($packages),
        static fn (string $handle): string => "{$root}/{$handle}",
        static function (string $handle, \Closure $log) use (&$calls): bool {
            $calls[] = "remove {$handle}";
            $log('removed the presets');

            return true;
        },
        static function (string $handle, array $source) use (&$calls): array {
            $calls[] = "forget {$handle}";

            return ['items' => 1, 'problems' => 2, 'events' => 1];
        },
        static function (array $source) use (&$calls): ?string {
            $calls[] = "unlink {$source['nodeId']}";

            return null;
        },
        static function (string $handle, \Closure $log) use (&$calls): void {
            $calls[] = "files {$handle}";
            $log("removed fields-library/components/{$handle}");
        },
    );
}

// Pre:  none
// Post: returns a harness with the shipped presets installed and the hero and cta PresetFields placed in layouts 1 and 6
function fl_ir_harness(): Harness
{
    $h = Harness::real();
    expect($h->service->install()->ok())->toBeTrue();
    $h->place('hero', '33333333-4444-4555-8666-777777777777', 'fl_hero_dropdown', 'Hero', 1);
    $h->place('cta', '44444444-5555-4666-8777-888888888888', 'fl_cta_dropdown', 'CTA', 6);

    return $h;
}

describe('removing an import', function () {
    it('is an admin\'s action, and asks for an elevated session since it cannot be undone', function () {
        $calls = [];
        $removal = fl_ir_removal(fl_ir_harness(), ['hero' => '1:2'], $calls);
        $user = ImportRemovalApi::removeImport($removal, 'hero', false, true);
        $plain = ImportRemovalApi::removeImport($removal, 'hero', true, false);

        expect([$user['status'], $user['body']['errors'][0]['code']])->toBe([403, 'forbidden'])
            ->and([$plain['status'], $plain['body']['errors'][0]['code']])->toBe([403, 'elevated_session'])
            ->and(ImportRemovalApi::removeImport($removal, 'cta', true, true)['status'])->toBe(404)
            ->and($calls)->toBe([]);
    });

    it('runs figma/remove\'s steps in order for an import nothing uses', function () {
        $calls = [];
        $response = ImportRemovalApi::removeImport(fl_ir_removal(fl_ir_harness(), ['hero' => '1:2'], $calls), 'hero', true, true);

        expect($response['status'])->toBe(200)
            ->and($calls)->toBe(['remove hero', 'forget hero', 'unlink 1:2', 'files hero'])
            ->and($response['body']['data'])->toBe([
                'removed' => ['hero'],
                'lines' => ['hero: removed the presets', 'hero: forgot its review on the line (2 problems, 1 event)', 'hero: removed fields-library/components/hero'],
            ]);
    });

    it('refuses an import content holds, with what uses it, and removes nothing', function () {
        $h = fl_ir_harness();
        $h->element(100, 1);
        $calls = [];
        $response = ImportRemovalApi::removeImport(fl_ir_removal($h, ['hero' => '1:2'], $calls), 'hero', true, true);

        expect($response['status'])->toBe(409)
            ->and($response['body']['errors'][0]['code'])->toBe('in_use')
            ->and($response['body']['data'])->not->toBeNull()
            ->and($calls)->toBe([]);
    });
});

describe('removing every import of a Figma file', function () {
    it('removes none while one is in use, and names it with what uses it', function () {
        $h = fl_ir_harness();
        $h->element(200, 6);
        $calls = [];
        $response = ImportRemovalApi::removeFileImports(fl_ir_removal($h, ['hero' => '1:2', 'cta' => '1:3'], $calls), FL_IR_FILE, true, true);

        expect($response['status'])->toBe(409)
            ->and(array_keys($response['body']['data']['components']))->toBe(['cta'])
            ->and(array_unique(array_column($response['body']['errors'], 'path')))->toBe(['cta'])
            ->and($calls)->toBe([]);
    });

    it('removes each import of the file in turn once none is in use', function () {
        $calls = [];
        $removal = fl_ir_removal(fl_ir_harness(), ['hero' => '1:2', 'cta' => '1:3'], $calls);
        $response = ImportRemovalApi::removeFileImports($removal, FL_IR_FILE, true, true);

        expect($response['status'])->toBe(200)
            ->and($response['body']['data']['removed'])->toBe(['cta', 'hero'])
            ->and($calls)->toBe(['remove cta', 'forget cta', 'unlink 1:3', 'files cta', 'remove hero', 'forget hero', 'unlink 1:2', 'files hero'])
            ->and(ImportRemovalApi::removeFileImports($removal, 'zzzOtherFileKey', true, true)['status'])->toBe(404);
    });
});
