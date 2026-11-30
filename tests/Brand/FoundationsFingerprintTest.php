<?php

use celo4ever\fieldslibrary\brand\FigmaFoundations;
use celo4ever\fieldslibrary\brand\FoundationsExport;
use celo4ever\fieldslibrary\brand\FoundationsFingerprint;

// The fingerprint of a figma-foundations@1 export (src/brand/FoundationsFingerprint.php), which the figma-prepare
// skill's exportFoundations computes in Figma and figma/foundations and the Brand page recompute from the file Claude
// Code wrote (FoundationsExport), so a file that is not what Figma gave is refused. tests/Figma/foundationsFingerprint.test.mjs holds the snippet's
// JavaScript to the same value (FL_FP_EDITOR).

const FL_FP_EDITOR = 'd452a850';

// Pre:  none
// Post: returns the frozen export of the Editor style guide's foundations
function fl_fp_export(): array
{
    return json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/figma/foundations-editor-style-guide.json'), true, 512, JSON_THROW_ON_ERROR);
}

it('gives a frozen export its pinned fingerprint, the same the snippet\'s JavaScript gives', function () {
    expect(FoundationsFingerprint::of(fl_fp_export()))->toBe(FL_FP_EDITOR);
});

it('reads only the export\'s content: its formatting, its key order, its schema, source and fingerprint never change it', function () {
    $export = fl_fp_export();
    $reordered = array_reverse($export, true);
    $reordered['source'] = ['fileKey' => 'other', 'exportedAt' => 'later'];
    $reordered['fingerprint'] = 'anything';
    $roundTrip = json_decode(json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), true);

    expect(FoundationsFingerprint::of($reordered))->toBe(FL_FP_EDITOR)
        ->and(FoundationsFingerprint::of($roundTrip))->toBe(FL_FP_EDITOR);
});

it('changes with any value, name or entry, and keeps a float\'s noise below a ten-thousandth', function () {
    $export = fl_fp_export();
    $value = $export;
    $value['variables'][0]['name'] .= ' ';
    $dropped = $export;
    array_pop($dropped['textStyles']);
    $noise = ['variables' => [['values' => ['1:0' => 0.30000001192092896]]]];
    $plain = ['variables' => [['values' => ['1:0' => 0.3]]]];

    expect(FoundationsFingerprint::of($value))->not->toBe(FL_FP_EDITOR)
        ->and(FoundationsFingerprint::of($dropped))->not->toBe(FL_FP_EDITOR)
        ->and(FoundationsFingerprint::of($noise))->toBe(FoundationsFingerprint::of($plain))
        ->and(FoundationsFingerprint::of(['collections' => []]))->toBe(FoundationsFingerprint::of(['collections' => (object) []]));
});

describe('reading an export for a load (FoundationsExport)', function () {
    it('reads a file with the export\'s fingerprint, and prints what it read', function () {
        $export = fl_fp_export() + ['fingerprint' => FL_FP_EDITOR];
        $check = FoundationsExport::check($export);

        expect($check['refused'])->toBeFalse()
            ->and($check['fingerprint'])->toBe(FL_FP_EDITOR)
            ->and($check['lines'])->toBe([
                'read: ' . count($export['collections']) . ' collections, ' . count($export['variables']) . ' variables, ' . count($export['textStyles']) . ' text styles, ' . count($export['paintStyles']) . ' paint styles',
                'fingerprint: ' . FL_FP_EDITOR . ', as exported',
            ]);
    });

    it('refuses a file whose content is not the one its fingerprint was taken of', function () {
        $export = fl_fp_export() + ['fingerprint' => FL_FP_EDITOR];
        $export['variables'][0]['name'] .= 'x';
        $check = FoundationsExport::check($export);
        $read = FoundationsExport::read($export);

        expect($check['refused'])->toBeTrue()
            ->and($check['fingerprint'])->toBe(FoundationsFingerprint::of($export))
            ->and($check['lines'][1])->toContain('is not the export Figma gave')
            ->and($check['lines'][1])->toContain(FL_FP_EDITOR)
            // A refused file is not read at all.
            ->and($read)->toBe($check + ['section' => null, 'errors' => []]);
    });

    it('reads a file without a fingerprint, saying so', function () {
        $check = FoundationsExport::check(fl_fp_export());

        expect($check['refused'])->toBeFalse()
            ->and($check['fingerprint'])->toBe(FL_FP_EDITOR)
            ->and($check['lines'][1])->toBe('fingerprint: none in the file (written by hand, or exported before the fingerprint); its content\'s is ' . FL_FP_EDITOR);
    });

    it('gives a file it takes as its FigmaFoundations section, the check\'s answer beside it', function () {
        $export = fl_fp_export() + ['fingerprint' => FL_FP_EDITOR];
        $read = FoundationsExport::read($export);

        expect(array_intersect_key($read, FoundationsExport::check($export)))->toBe(FoundationsExport::check($export))
            ->and($read['errors'])->toBe([])
            ->and($read['section'])->toBe(FigmaFoundations::fromExport($export)['figma'])
            ->and($read['section']['source']['fileKey'])->toBe($export['source']['fileKey']);
    });

    it('gives the reasons a file with its fingerprint does not read, and no section', function () {
        $export = fl_fp_export();
        $export['schema'] = 'figma-foundations@0';
        $read = FoundationsExport::read($export);

        expect($read['refused'])->toBeFalse()
            ->and($read['section'])->toBeNull()
            ->and($read['errors'])->toBe(['The foundations file is not figma-foundations@1.']);
    });
});
