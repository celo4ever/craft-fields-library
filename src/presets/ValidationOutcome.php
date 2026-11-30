<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * The result of validating preset settings or a whole preset: errors as [{path, code, message}],
 * the normalized settings when valid, and non-blocking warnings in the same shape.
 *
 * @internal
 */
final class ValidationOutcome
{
    // Pre:  $errors and $warnings are lists of ['path' => string, 'code' => string, 'message' => string];
    //       $normalized is the normalized settings when $errors is empty, else null
    // Post: the outcome holds the given values unchanged
    public function __construct(
        private readonly array $errors,
        private readonly ?array $normalized,
        private readonly array $warnings = [],
    ) {
    }

    // Pre:  $normalized is canonical settings
    // Post: returns a passing outcome carrying $normalized and $warnings
    public static function valid(array $normalized, array $warnings = []): self
    {
        return new self([], $normalized, $warnings);
    }

    // Pre:  $errors is a non-empty list of error() entries
    // Post: returns a failing outcome with no normalized settings
    public static function invalid(array $errors, array $warnings = []): self
    {
        return new self($errors, null, $warnings);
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

    // Pre:  $prefix is a path segment such as 'settings' (no trailing dot); $except lists paths that are
    //       not under it (e.g. 'component', 'variant')
    // Post: returns a copy whose error and warning paths are '<prefix>.<path>', or '<prefix>' for an empty
    //       path, except for paths in $except, which are kept
    public function withPathPrefix(string $prefix, array $except = []): self
    {
        $prefixed = static fn (array $e) => [
            'path' => in_array((string) ($e['path'] ?? ''), $except, true) ? (string) $e['path'] : self::joinPath($prefix, (string) ($e['path'] ?? '')),
            'code' => (string) ($e['code'] ?? PresetManager::E_INVALID),
            'message' => (string) ($e['message'] ?? ''),
        ];

        return new self(array_map($prefixed, $this->errors), $this->normalized, array_map($prefixed, $this->warnings));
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
