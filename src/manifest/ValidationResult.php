<?php

namespace celo4ever\fieldslibrary\manifest;

// The outcome of SettingsValidator::validate() (docs/specs/P2-CONTRACTS.md §1.4): every error found, as
// ['path', 'code', 'message'] with paths relative to the settings object ('nodes.title.style.textSize'),
// and the canonical settings (§2) when there is none.
/** @internal */
final class ValidationResult
{
    // Pre:  $errors is a list of ['path' => string, 'code' => string, 'message' => string]; $normalized
    //       is the canonical settings when $errors is empty, else null
    // Post: the result holds the given values unchanged
    public function __construct(private readonly array $errors, private readonly ?array $normalized)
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
}
