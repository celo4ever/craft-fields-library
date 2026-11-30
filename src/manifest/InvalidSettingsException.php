<?php

namespace celo4ever\fieldslibrary\manifest;

// Preset settings that SettingsValidator::canonicalize() cannot bring into canonical form because they
// do not validate. Carries the same errors ValidationResult::errors() would.
/** @internal */
final class InvalidSettingsException extends \InvalidArgumentException
{
    // Pre:  $errors is a non-empty list of ['path', 'code', 'message'] string maps
    // Post: the message names $component/$variant and lists every error as '<path>: <message>'
    public function __construct(private readonly array $errors, string $component, string $variant)
    {
        $lines = array_map(static fn (array $e): string => "- {$e['path']}: {$e['message']}", $errors);

        parent::__construct("Settings for '{$component}' ({$variant}) are invalid:\n" . implode("\n", $lines));
    }

    // Pre:  none
    // Post: returns the errors in the order they were found
    public function errors(): array
    {
        return $this->errors;
    }
}
