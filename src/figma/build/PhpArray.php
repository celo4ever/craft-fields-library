<?php

namespace celo4ever\fieldslibrary\figma\build;

/**
 * A deterministic writer of the data-only PHP arrays a component manifest is: short array syntax, single
 * quoted strings, four-space indent, a list of scalars on one line and every map key on its own line, so
 * a rebuilt manifest diffs line by line.
 *
 * @internal
 */
final class PhpArray
{
    // Pre:  $value is a handle, a file key or a node id, for a generated file's header comment
    // Post: returns it with only letters, digits, ':', '_' and '-': nothing that can end a PHP or Twig comment
    public static function inert(string $value): string
    {
        return (string) preg_replace('/[^A-Za-z0-9:_-]/', '', $value);
    }

    // Pre:  $value holds only arrays, strings, ints, floats, bools and nulls
    // Post: returns its PHP source at $depth indent levels (the first line unindented)
    public static function export(mixed $value, int $depth = 0): string
    {
        if (!is_array($value)) {
            return self::scalar($value);
        }
        if ($value === []) {
            return '[]';
        }
        $pad = str_repeat('    ', $depth + 1);
        $end = str_repeat('    ', $depth);
        if (array_is_list($value)) {
            if (array_filter($value, 'is_array') === []) {
                return '[' . implode(', ', array_map(self::scalar(...), $value)) . ']';
            }
            $lines = array_map(static fn (mixed $item): string => $pad . self::export($item, $depth + 1) . ',', $value);

            return "[\n" . implode("\n", $lines) . "\n{$end}]";
        }
        $lines = [];
        foreach ($value as $key => $item) {
            $lines[] = $pad . self::scalar((string) $key) . ' => ' . self::export($item, $depth + 1) . ',';
        }

        return "[\n" . implode("\n", $lines) . "\n{$end}]";
    }

    // Pre:  $value is a scalar or null
    // Post: returns its PHP literal
    private static function scalar(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value) => (string) $value,
            is_float($value) => var_export($value, true),
            default => "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], (string) $value) . "'",
        };
    }
}
