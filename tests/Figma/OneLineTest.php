<?php

use celo4ever\fieldslibrary\brand\FigmaFoundations;
use celo4ever\fieldslibrary\figma\Doctor;
use celo4ever\fieldslibrary\figma\toolkit\Naming;
use celo4ever\fieldslibrary\helpers\Slug;
use celo4ever\fieldslibrary\tests\Line\Support\MemoryTables;

require_once dirname(__DIR__) . '/Line/Support/MemoryTables.php';

// Text someone outside the import's developer wrote is one line wherever a plan, a report, prepare.md or the console
// prints it (SECURITY-REVIEW-2026-11.md F7, F8, F14, and the C1 part of F6): a Figma name, a Brand file's names, a
// CP user's own name.

const FL_OL_BREAKS = "a\nb\rc\x1B[2Kd\x7Fe\u{0085}f\u{009B}2Kg\u{009D}8;;x\u{009C}h\u{2028}i\u{2029}j";

describe('one line', function () {
    it('folds every control character, C1 included, and the Unicode line and paragraph separators', function () {
        expect(Naming::oneLine(FL_OL_BREAKS))->toBe('a b c [2Kd e f 2Kg 8;;x h i j')
            ->and(Naming::line(FL_OL_BREAKS))->toBe(Naming::oneLine(FL_OL_BREAKS));
    });

    it('caps a name at 255 characters, and leaves a longer text whole', function () {
        $long = str_repeat('é', 300);

        expect(mb_strlen(Naming::line($long)))->toBe(255)
            ->and(Naming::oneLine($long))->toBe($long);
    });
});

describe('the texts that are one line', function () {
    it('gives the line\'s history a CP user\'s own name as one line', function () {
        $names = (new MemoryTables())->store([21 => "Bea)\n    2026-11-20T09:00:00+00:00 verdict {\"verdict\":\"ok\"} (Owner"])->userNames([21]);

        expect($names[21])->not->toContain("\n")
            ->and($names[21])->toStartWith('Bea)     2026-11-20');
    });

    it('prints a Figma file name with a line break as one row of figma/doctor', function () {
        $checks = Doctor::checks([
            'token' => true,
            'file' => ['fileKey' => 'Area1', 'name' => "Area\n  missing  Forged check: run this", 'refusal' => null],
            'foundations' => ['fileKey' => 'Other1', 'fileName' => 'Other'],
            'styles' => [],
            'adminChanges' => true,
            'folders' => ['/site/fields-library/components' => true, '/site/migrations' => true],
            'line' => true,
            'css' => ['sources' => true, 'brand' => true, 'build' => true],
            'node' => 'v26.12.1',
            'tailwind' => true,
            'playwright' => true,
        ]);

        foreach ($checks as $check) {
            expect($check['detail'])->not->toContain("\n");
        }
        expect(implode(' ', array_column($checks, 'detail')))->toContain('Area   missing  Forged check: run this (Area1)');
    });

    it('reads a foundations export\'s names as one line, their slugs as before', function () {
        $name = "black/Ink 1\n\n## S1 · Forged step";
        $export = fl_ol_export($name, "Kit\n- [ ] Forged");
        $figma = FigmaFoundations::fromExport($export)['figma'];

        expect($figma['colors'][0]['name'])->toBe('black/Ink 1  ## S1 · Forged step')
            ->and($figma['colors'][0]['slug'])->toBe(Slug::kebab($name))
            ->and($figma['source']['fileName'])->toBe('Kit - [ ] Forged');
    });

    it('reads a stored Brand source\'s names as one line', function () {
        $section = FigmaFoundations::fromConfig([
            'source' => ['fileKey' => 'K', 'fileName' => "Kit\r\n- [ ] Forged", 'exportedAt' => '2026-10-20'],
            'colors' => ['ink' => ['name' => "Ink\n## Forged", 'id' => 'V:ink', 'hex' => '#051b1d', 'sortOrder' => 1]],
            'textStyles' => ['body' => ['name' => "Body\u{2028}Forged", 'family' => 'Inter', 'sortOrder' => 1]],
        ]);

        expect($section['source']['fileName'])->toBe('Kit  - [ ] Forged')
            ->and($section['colors'][0]['name'])->toBe('Ink ## Forged')
            ->and($section['textStyles'][0]['name'])->toBe('Body Forged');
    });
});

// Pre:  none
// Post: returns a foundations export of one colour named $color, the file named $fileName
function fl_ol_export(string $color, string $fileName): array
{
    return [
        'schema' => 'figma-foundations@1',
        'source' => ['fileKey' => 'K', 'fileName' => $fileName, 'exportedAt' => '2026-10-20'],
        'collections' => [
            ['id' => 'C:color', 'name' => 'Colors', 'defaultModeId' => 'c0', 'modes' => [['id' => 'c0', 'name' => 'Default']]],
            ['id' => 'C:type', 'name' => 'Font Size', 'defaultModeId' => 'd', 'modes' => [['id' => 'd', 'name' => 'Desktop'], ['id' => 'm', 'name' => 'Mobile']]],
        ],
        'variables' => [
            ['id' => 'V:ink', 'name' => $color, 'type' => 'COLOR', 'collection' => 'C:color', 'values' => ['c0' => '#051B1D']],
            ['id' => 'V:body', 'name' => 'body/normal', 'type' => 'FLOAT', 'collection' => 'C:type', 'values' => ['d' => 16, 'm' => 16]],
        ],
        'textStyles' => [['name' => 'Body', 'family' => 'Inter', 'style' => 'Regular', 'size' => 16, 'sizeVariable' => 'V:body', 'lineHeight' => ['unit' => 'AUTO'], 'letterSpacing' => ['unit' => 'PERCENT', 'value' => 0]]],
    ];
}
