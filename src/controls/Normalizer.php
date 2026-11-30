<?php

namespace celo4ever\fieldslibrary\controls;

// Brings a node's `style` map into the canonical form of docs/specs/P1-CONTRACTS.md §3. The TS twin in
// resources/editor/src/core/normalize.ts must return the same map, key order included.
// An all-digit group name or map key is always an error because the registry never defines one, but when
// an input holds such a key next to another offending entry the TS twin may report a different first
// error, since JS enumerates integer-like keys before all others while PHP keeps insertion order.
/** @internal */
final class Normalizer
{
    // Pre:  none
    // Post: the normalizer validates and orders style maps against $registry
    public function __construct(private readonly Registry $registry)
    {
    }

    // Pre:  $style maps group name => value key (string) or map of style-map key => value key; an empty
    //       PHP array stands for an empty map
    // Post: returns the canonical style: null/'' entries dropped, groups left empty dropped, aliases
    //       resolved, custom values in canonical form (Registry::canonicalCustom()), a range group reduced to the keys where its value changes (from the neutral value
    //       below base), a map holding only 'base' collapsed to its scalar, map keys in Registry::styleKeys()
    //       order, groups in registry order; throws InvalidValueException at the first offending entry in
    //       input order — 'style.<g>' for an unknown group or an unknown scalar value, 'style.<g>.<key>'
    //       for a disallowed key or an unknown value under that key
    public function normalizeStyle(array $style): array
    {
        $canonical = [];
        foreach ($style as $group => $value) {
            $group = (string) $group;
            $path = "style.{$group}";
            if ($this->registry->group($group) === null) {
                throw new InvalidValueException($path, "Unknown group '{$group}'.");
            }
            $normalized = $this->normalizeValue($group, $value, $path);
            if ($normalized !== null) {
                $canonical[$group] = $normalized;
            }
        }

        $ordered = [];
        foreach ($this->registry->order() as $group) {
            if (array_key_exists($group, $canonical)) {
                $ordered[$group] = $canonical[$group];
            }
        }

        return $ordered;
    }

    // Pre:  $group is a known group; $path is 'style.<group>'
    // Post: returns null when the value is null, '' or a map with no remaining entries; otherwise the
    //       canonical scalar or ordered map; throws InvalidValueException as described on normalizeStyle()
    private function normalizeValue(string $group, mixed $value, string $path): string|array|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_array($value)) {
            $resolved = $this->resolve($group, $value, $path);

            return $resolved === $this->registry->neutralValue($group) ? null : $resolved;
        }

        $allowed = $this->registry->styleKeys($group) ?? [];
        $entries = [];
        foreach ($value as $key => $valueKey) {
            $key = (string) $key;
            $at = "{$path}.{$key}";
            if (!in_array($key, $allowed, true)) {
                throw new InvalidValueException($at, "Key '{$key}' is not allowed for group '{$group}'.");
            }
            if ($valueKey === null || $valueKey === '') {
                continue;
            }
            $entries[$key] = $this->resolve($group, $valueKey, $at);
        }

        $ordered = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $entries)) {
                $ordered[$key] = $entries[$key];
            }
        }
        if ($this->registry->group($group)['ranges'] ?? false) {
            $ordered = $this->changes($group, $ordered);
        }
        if ($ordered === []) {
            return null;
        }

        return array_keys($ordered) === [Registry::BASE] ? $ordered[Registry::BASE] : $ordered;
    }

    // Pre:  $group is a range group; $ordered maps its breakpoint keys to value keys, in breakpoint order
    // Post: returns the entries whose value differs from the one in force below them (the neutral value
    //       below base), in the same order
    private function changes(string $group, array $ordered): array
    {
        $previous = $this->registry->neutralValue($group);
        $kept = [];
        foreach ($ordered as $key => $value) {
            if ($value !== $previous) {
                $kept[$key] = $value;
                $previous = $value;
            }
        }

        return $kept;
    }

    // Pre:  $group is a known group; $value is neither null nor ''
    // Post: returns the value key $value stands for (itself, its alias target, or its canonical form as a
    //       custom value of the group); throws InvalidValueException at $path if $value is not a string naming
    //       a value key or alias of $group, or a custom value of its kind
    private function resolve(string $group, mixed $value, string $path): string
    {
        $resolved = is_string($value) ? $this->registry->resolveValue($group, $value) : null;
        if ($resolved === null) {
            throw new InvalidValueException($path, 'Unknown value ' . json_encode($value, Registry::JSON_FLAGS) . " for group '{$group}'.", is_string($value) ? $value : null);
        }

        return $resolved;
    }
}
