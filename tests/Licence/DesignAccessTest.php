<?php

use celo4ever\fieldslibrary\licence\DesignAccess;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use craft\enums\LicenseKeyStatus;

// The licence lock (docs/guide/reference/compatibility.md, roadmap licence-readonly-editor): on a production domain,
// in the CP, a licence Craft reports as trial, invalid, mismatched or astray makes the design tools read-only; the
// site, the content and the console never lock.

it('locks only a CP request on a production domain whose licence is trial, invalid, mismatched or astray', function () {
    $locked = [];
    foreach (LicenseKeyStatus::cases() as $status) {
        foreach ([true, false] as $testDomain) {
            foreach ([true, false] as $web) {
                if (DesignAccess::lockedFor($status, $testDomain, $web)) {
                    $locked[] = $status->value;
                }
            }
        }
    }

    expect($locked)->toBe(['trial', 'invalid', 'mismatched', 'astray']);
});

it('never lets a locked site write design data, whatever allowAdminChanges says', function () {
    expect(DesignAccess::allowedFor(true, false))->toBeTrue()
        ->and(DesignAccess::allowedFor(true, true))->toBeFalse()
        ->and(DesignAccess::allowedFor(false, false))->toBeFalse()
        ->and(DesignAccess::allowedFor(false, true))->toBeFalse();
});

it('refuses every design write of the API with 403 unlicensed while the licence locks, reads and validations never', function () {
    $reason = 'Fields Library isn’t licensed for this site.';
    $code = static fn (?array $gate): ?string => $gate === null ? null : $gate['body']['errors'][0]['code'];

    expect($code(ApiEnvelope::gate('update', true, true, false, false, $reason)))->toBe('unlicensed')
        ->and(ApiEnvelope::gate('update', true, true, false, false, $reason)['status'])->toBe(403)
        ->and($code(ApiEnvelope::gate('line-verdict', true, true, true, false, $reason)))->toBe('unlicensed')
        ->and($code(ApiEnvelope::gate('review', true, true, true, false, $reason)))->toBe('unlicensed')
        ->and(ApiEnvelope::gate('bootstrap', false, true, false, false, $reason))->toBeNull()
        ->and(ApiEnvelope::gate('validate', true, true, false, false, $reason))->toBeNull()
        ->and(ApiEnvelope::gate('import', true, true, false, true, $reason))->toBeNull()
        ->and($code(ApiEnvelope::gate('update', true, true, false)))->toBe('read_only')
        ->and(ApiEnvelope::gate('line-verdict', true, true, true))->toBeNull()
        ->and(ApiEnvelope::unlicensed('save', true, $reason))->not->toBeNull()
        ->and(ApiEnvelope::unlicensed('validate', true, $reason, ['validate']))->toBeNull()
        ->and(ApiEnvelope::unlicensed('save', true, null))->toBeNull()
        ->and(ApiEnvelope::statusFor([['path' => '', 'code' => 'unlicensed', 'message' => $reason]]))->toBe(403);
});
