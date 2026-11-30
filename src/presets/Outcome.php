<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The outcome of a service operation the API answers (the Brand save, a review, the editor bootstrap, a
 * version check): its data on success, or errors as [{path, code, message}] with the data a refusal carries
 * (the current state, on a version conflict); warnings in either case. Services return it and never an HTTP
 * status: ApiEnvelope::fromOutcome() is the one mapping to a response. A preset write has its own
 * WriteResult, which carries the preset and the usage that refuses it.
 *
 * @internal
 */
final class Outcome
{
    // Pre:  $ok is true exactly when $errors is empty
    // Post: the outcome holds the given values unchanged
    private function __construct(
        public readonly bool $ok,
        public readonly mixed $data,
        public readonly array $errors,
        public readonly array $warnings,
    ) {
    }

    // Pre:  $warnings are ValidationOutcome::warning() entries (or entries of the same shape)
    // Post: returns a successful outcome with $data
    public static function success(mixed $data = null, array $warnings = []): self
    {
        return new self(true, $data, [], $warnings);
    }

    // Pre:  $errors is a non-empty list of ValidationOutcome::error() entries
    // Post: returns a failed outcome; $data is what the refusal carries, or null
    public static function failure(array $errors, array $warnings = [], mixed $data = null): self
    {
        return new self(false, $data, $errors, $warnings);
    }
}
