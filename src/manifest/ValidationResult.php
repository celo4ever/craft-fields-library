<?php

namespace celo4ever\fieldslibrary\manifest;

// The outcome of SettingsValidator::validate() (docs/specs/P2-CONTRACTS.md §1.4): every error found, as
// ['path', 'code', 'message'] with paths relative to the settings object ('nodes.title.style.textSize'),
// the canonical settings (§2) when there is none, and the value the registry lacks where a group failed on one, by
// which a preset tells a token of a Brand that is not active from a wrong value (docs/specs/P4-BRAND.md §9).
/** @internal */
final class ValidationResult
{
    // Pre:  $errors is a list of ['path' => string, 'code' => string, 'message' => string]; $normalized
    //       is the canonical settings when $errors is empty, else null; $unknown maps an error's path to the value key
    //       the registry lacks there
    // Post: the result holds the given values unchanged
    public function __construct(private readonly array $errors, private readonly ?array $normalized, private readonly array $unknown = [])
    {
    }

    // Pre:  none
    // Post: returns true when there are no errors, and normalized() is then the canonical settings
    /** @phpstan-assert-if-true !null $this->normalized() */
    public function ok(): bool
    {
        return $this->errors === [];
    }

    // Pre:  none
    // Post: returns the errors in the order they were found (empty when ok())
    public function errors(): array
    {
        return $this->errors;
    }

    // Pre:  none
    // Post: returns the canonical settings when ok(), else null
    public function normalized(): ?array
    {
        return $this->normalized;
    }

    // Pre:  none
    // Post: returns error path => the value key the registry lacks, for every error that failed on an unknown value
    public function unknownValues(): array
    {
        return $this->unknown;
    }
}
