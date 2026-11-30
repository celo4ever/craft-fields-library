<?php

// The importer's issue codes (docs/figma/CONTRACTS.md §1, §11): every code src/figma emits is in the catalogue, and
// the catalogue lists no code nothing emits, so a report, prepare.md and the bench count only documented codes.

require_once __DIR__ . '/support.php';

it('documents every issue code the importer emits, once, and no code it does not', function () {
    $catalogue = fl_fgc_catalogue();
    $emitted = fl_fgc_emitted();

    expect(array_values(array_diff($emitted, $catalogue)))->toBe([], 'codes emitted but missing from CONTRACTS.md §11')
        ->and(array_values(array_diff($catalogue, $emitted)))->toBe([], 'codes in CONTRACTS.md §11 that nothing emits')
        ->and(array_values(array_unique(array_diff_assoc($catalogue, array_unique($catalogue)))))->toBe([], 'codes listed twice')
        ->and(count($emitted))->toBeGreaterThan(60);
});

// The validator builds its codes from its rule names at run time, so the literal scan above sees them only through
// ContractValidator::CODES: CODES must hold exactly the codes its add() calls and findings emit.
it('declares in CODES exactly the codes the validator emits, each one its source names', function () {
    $validator = fl_fgc_validator_codes();

    expect($validator['checked'])->toBe($validator['calls'], 'a $this->add( in ContractValidator names its rule neither with a literal nor as a relayed finding, so its code cannot be checked')
        ->and($validator['codes'])->toEqualCanonicalizing(\celo4ever\fieldslibrary\figma\validate\ContractValidator::CODES, 'ContractValidator emits a code CODES does not declare, or declares one it does not emit');
});
