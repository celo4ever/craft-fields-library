<?php

namespace celo4ever\fieldslibrary\brand;

/**
 * The fingerprint of a figma-foundations@1 export (docs/figma/J3-FOUNDATIONS.md). Figma's REST API gives variables
 * only on Enterprise, so the figma-prepare skill's exportFoundations runs in Figma and Claude Code writes what it
 * returns into foundations.json by hand: the snippet puts this fingerprint on the export, and figma/foundations
 * recomputes it from the file, so a file that is not what Figma gave is refused before the Brand takes it.
 *
 * It reads the content only (collections, variables, textStyles, paintStyles), never how the JSON is written: keys
 * sorted, a number as its whole ten-thousandths (a float's noise, 0.30000001192092896, reads as 0.3), a string with
 * its length, an empty object as an empty list (PHP decodes both alike). FNV-1a, 32 bits, over the code points of
 * that canonical text. The snippet's JavaScript (snippets.js, foundationsFingerprint) is the same, character for
 * character, and the tests hold both to one value.
 *
 * @internal
 */
final class FoundationsFingerprint
{
    public const SECTIONS = ['collections', 'variables', 'textStyles', 'paintStyles'];

    // Pre:  $export is a decoded foundations export (any of its sections may be missing)
    // Post: returns the fingerprint of its four sections, eight lowercase hex digits
    public static function of(array $export): string
    {
        $content = [];
        foreach (self::SECTIONS as $section) {
            $content[$section] = $export[$section] ?? [];
        }
        $hash = 0x811C9DC5;
        foreach (mb_str_split(self::canonical($content)) as $char) {
            $hash = (($hash ^ mb_ord($char)) * 0x01000193) & 0xFFFFFFFF;
        }

        return sprintf('%08x', $hash);
    }

    // Pre:  $value is a decoded JSON value
    // Post: returns its canonical text (the class's docblock)
    private static function canonical(mixed $value): string
    {
        if ($value instanceof \stdClass) {
            $value = (array) $value;
        }

        return match (true) {
            $value === null => 'n',
            $value === true => 't',
            $value === false => 'f',
            is_int($value), is_float($value) => 'd' . (int) floor($value * 10000 + 0.5),
            is_string($value) => 's' . mb_strlen($value) . ':' . $value,
            is_array($value) && array_is_list($value) => '[' . implode('', array_map(self::canonical(...), $value)) . ']',
            is_array($value) => self::object($value),
            default => 'n',
        };
    }

    // Pre:  $value is an associative array (a JSON object)
    // Post: returns its canonical text: its keys in byte order, each with its value
    private static function object(array $value): string
    {
        $keys = array_map('strval', array_keys($value));
        sort($keys, SORT_STRING);
        $out = '{';
        foreach ($keys as $key) {
            $out .= 's' . mb_strlen($key) . ':' . $key . self::canonical($value[$key]);
        }

        return $out . '}';
    }
}
