<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * Outcome of a preset write (save, delete, duplicate): the resulting preset on success, or errors as
 * [{path, code, message}]; warnings in either case. A write refused because the preset is in use also
 * carries that usage ({content, presets}, UsageSource), so each caller can list the users.
 *
 * @internal
 */
final class WriteResult
{
    // Pre:  $ok is true exactly when $errors is empty; $usage is set only on an 'in_use' refusal
    // Post: the result holds the given values unchanged
    public function __construct(
        public readonly bool $ok,
        public readonly ?Preset $preset,
        public readonly array $errors = [],
        public readonly array $warnings = [],
        public readonly ?array $usage = null,
    ) {
    }

    // Pre:  none
    // Post: returns a successful result for $preset
    public static function success(Preset $preset, array $warnings = []): self
    {
        return new self(true, $preset, [], $warnings);
    }

    // Pre:  $errors is a non-empty list of ValidationOutcome::error() entries
    // Post: returns a failed result
    public static function failure(array $errors, array $warnings = []): self
    {
        return new self(false, null, $errors, $warnings);
    }

    // Pre:  $error is a ValidationOutcome::error() entry with code PresetManager::E_IN_USE; $usage is the
    //       usage that refuses the write
    // Post: returns a failed result carrying $usage
    public static function inUse(array $error, array $usage): self
    {
        return new self(false, null, [$error], [], $usage);
    }

    // Pre:  none
    // Post: returns true if any error carries $code
    public function hasErrorCode(string $code): bool
    {
        foreach ($this->errors as $error) {
            if (($error['code'] ?? null) === $code) {
                return true;
            }
        }

        return false;
    }
}
