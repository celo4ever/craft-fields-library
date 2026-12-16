<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The result of validating preset settings or a whole preset: errors as [{path, code, message}],
 * the normalized settings when valid, non-blocking warnings in the same shape, and the value the registry lacks where
 * an error failed on one (a token of a Brand that is not active, or a wrong value: docs/specs/P4-BRAND.md §9).
 *
 * @internal
 */
final class ValidationOutcome
{
    // Pre:  $errors and $warnings are lists of ['path' => string, 'code' => string, 'message' => string];
    //       $normalized is the normalized settings when $errors is empty, else null; $unknown maps an error's path to
    //       the value key the registry lacks there
    // Post: the outcome holds the given values unchanged
    public function __construct(
        private readonly array $errors,
        private readonly ?array $normalized,
        private readonly array $warnings = [],
        private readonly array $unknown = [],
    ) {
    }

    // Pre:  $normalized is canonical settings
    // Post: returns a passing outcome carrying $normalized and $warnings
    public static function valid(array $normalized, array $warnings = []): self
    {
        return new self([], $normalized, $warnings);
    }

    // Pre:  $errors is a non-empty list of error() entries; $unknown is as the constructor's
    // Post: returns a failing outcome with no normalized settings
    public static function invalid(array $errors, array $warnings = [], array $unknown = []): self
    {
        return new self($errors, null, $warnings, $unknown);
    }

    // Pre:  none
    // Post: returns one error entry in the API shape ['path', 'code', 'message']
    public static function error(string $path, string $code, string $message): array
    {
        return ['path' => $path, 'code' => $code, 'message' => $message];
    }

    // Pre:  none
    // Post: returns one warning entry, in the same ['path', 'code', 'message'] shape as error()
    public static function warning(string $path, string $code, string $message): array
    {
        return self::error($path, $code, $message);
    }

    // Pre:  none
    // Post: returns true when there are no errors, and normalized() is then the settings
    /** @phpstan-assert-if-true !null $this->normalized() */
    public function ok(): bool
    {
        return $this->errors === [];
    }

    // Pre:  none
    // Post: returns the error list (empty when ok())
    public function errors(): array
    {
        return $this->errors;
    }

    // Pre:  none
    // Post: returns the normalized settings when ok(), else null
    public function normalized(): ?array
    {
        return $this->normalized;
    }

    // Pre:  none
    // Post: returns the warning list
    public function warnings(): array
    {
        return $this->warnings;
    }

    // Pre:  none
    // Post: returns error path => the value key the registry lacks, for every error that failed on an unknown value
    public function unknownValues(): array
    {
        return $this->unknown;
    }

    // Pre:  $prefix is a path segment such as 'settings' (no trailing dot); $except lists paths that are
    //       not under it (e.g. 'component', 'variant')
    // Post: returns a copy whose error and warning paths, and the unknown values' keys, are '<prefix>.<path>', or
    //       '<prefix>' for an empty path, except for paths in $except, which are kept
    public function withPathPrefix(string $prefix, array $except = []): self
    {
        $path = static fn (string $p): string => in_array($p, $except, true) ? $p : self::joinPath($prefix, $p);
        $prefixed = static fn (array $e) => [
            'path' => $path((string) ($e['path'] ?? '')),
            'code' => (string) ($e['code'] ?? PresetManager::E_INVALID),
            'message' => (string) ($e['message'] ?? ''),
        ];
        $unknown = [];
        foreach ($this->unknown as $at => $value) {
            $unknown[$path((string) $at)] = $value;
        }

        return new self(array_map($prefixed, $this->errors), $this->normalized, array_map($prefixed, $this->warnings), $unknown);
    }

    // Pre:  none
    // Post: returns '<prefix>.<path>', '<prefix>' when $path is empty, '<prefix><path>' when $path starts with '['
    public static function joinPath(string $prefix, string $path): string
    {
        if ($path === '') {
            return $prefix;
        }
        if ($prefix === '') {
            return $path;
        }

        return str_starts_with($path, '[') ? $prefix . $path : $prefix . '.' . $path;
    }
}
