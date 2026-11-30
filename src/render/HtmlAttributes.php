<?php

namespace celo4ever\fieldslibrary\render;

use celo4ever\fieldslibrary\controls\Compiler;

// HTML attribute rendering for fl.attrs() and the inline SVG of the image fragment. Pure PHP, so templates
// render the same in Craft and in the host tests.
/** @internal */
final class HtmlAttributes
{
    // Pre:  none
    // Post: returns $value escaped for a double-quoted attribute, as Twig's html strategy does
    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    // Pre:  none
    // Post: returns the tokens of every argument (split on ASCII whitespace) joined by one space, the
    //       first occurrence of each kept
    public static function classes(?string ...$lists): string
    {
        $tokens = [];
        foreach ($lists as $list) {
            foreach (Compiler::splitTokens((string) $list) as $token) {
                $tokens[$token] = true;
            }
        }

        return implode(' ', array_keys($tokens));
    }

    // Pre:  none
    // Post: returns the non-empty declaration lists of $parts joined into one style value; a single part
    //       is returned unchanged
    public static function style(?string ...$parts): string
    {
        $parts = array_values(array_filter(array_map(static fn (?string $p): string => trim((string) $p), $parts), static fn (string $p): bool => $p !== ''));
        if (count($parts) <= 1) {
            return $parts[0] ?? '';
        }

        return implode(' ', array_map(static fn (string $p): string => str_ends_with($p, ';') ? $p : $p . ';', $parts));
    }

    // Pre:  $attributes maps name => value; values are scalars, Stringables, null, booleans, or (for 'data'
    //       and 'aria') maps of sub-name => value
    // Post: returns the attribute string in $attributes order: null, false and an empty 'class'/'style'
    //       are skipped, true renders a bare attribute, 'data'/'aria' maps render data-*/aria-* attributes;
    //       names and values are escaped
    public static function render(array $attributes): string
    {
        $out = [];
        foreach ($attributes as $name => $value) {
            $name = (string) $name;
            if (($name === 'data' || $name === 'aria') && is_array($value)) {
                $prefixed = [];
                foreach ($value as $sub => $subValue) {
                    $prefixed[$name . '-' . $sub] = $subValue;
                }
                $rendered = self::render($prefixed);
                if ($rendered !== '') {
                    $out[] = $rendered;
                }
                continue;
            }
            if ($value === null || $value === false || is_array($value)) {
                continue;
            }
            if (($name === 'class' || $name === 'style') && trim((string) $value) === '') {
                continue;
            }
            $out[] = $value === true ? self::escape($name) : self::escape($name) . '="' . self::escape((string) $value) . '"';
        }

        return implode(' ', $out);
    }

    // Pre:  $svg is SVG markup holding an <svg> start tag
    // Post: returns $svg with $attributes rendered on its first <svg> start tag: 'class' tokens are added
    //       to the tag's own class, 'data-fl-static' tokens too (the tag's own class is static markup),
    //       every other attribute replaces the tag's attribute of that name; $svg unchanged when it holds
    //       no <svg> tag
    public static function onSvg(string $svg, array $attributes): string
    {
        if (!preg_match('/<svg\b[^>]*>/i', $svg, $match, PREG_OFFSET_CAPTURE)) {
            return $svg;
        }
        [$tag, $offset] = $match[0];
        $selfClosing = str_ends_with($tag, '/>');
        $inner = substr($tag, 4, $selfClosing ? -2 : -1);

        $existing = [];
        preg_match_all('/([^\s=\/>]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?/', $inner, $pairs, PREG_SET_ORDER);
        foreach ($pairs as $pair) {
            $value = $pair[2] ?? '';
            if (($pair[3] ?? '') !== '') {
                $value = $pair[3];
            } elseif (($pair[4] ?? '') !== '') {
                $value = $pair[4];
            }
            $existing[$pair[1]] = isset($pair[2]) || isset($pair[3]) || isset($pair[4]) ? html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8') : true;
        }

        $classKey = self::findKey($existing, 'class');
        $ownClass = $classKey !== null && is_string($existing[$classKey]) ? $existing[$classKey] : '';
        $merged = $existing;
        foreach ($attributes as $name => $value) {
            $name = (string) $name;
            $key = self::findKey($merged, $name) ?? $name;
            $merged[$key] = match (strtolower($name)) {
                'class' => self::classes(is_string($merged[$key] ?? null) ? $merged[$key] : '', (string) $value),
                'data-fl-static' => self::classes($ownClass, (string) $value),
                default => $value,
            };
        }
        $rendered = self::render($merged);
        $newTag = '<svg' . ($rendered === '' ? '' : ' ' . $rendered) . ($selfClosing ? '/>' : '>');

        return substr($svg, 0, $offset) . $newTag . substr($svg, $offset + strlen($tag));
    }

    // Pre:  none
    // Post: returns the key of $map equal to $name ignoring ASCII case (SVG attribute names keep their case,
    //       HTML ones do not matter), or null
    private static function findKey(array $map, string $name): ?string
    {
        foreach (array_keys($map) as $key) {
            if (strcasecmp((string) $key, $name) === 0) {
                return (string) $key;
            }
        }

        return null;
    }
}
