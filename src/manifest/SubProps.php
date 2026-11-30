<?php

namespace celo4ever\fieldslibrary\manifest;

// The sub-prop convention of docs/specs/P3-CONTRACTS.md §3.3, shared by the manifest loader (placeholder
// rule) and the P3 renderer (item views).
//
// A list prop ('blocks', 'entries', 'links', 'assets') named L declares the fields of one item as props
// 'L.<name>', whose source is relative to one item. A prop belongs to its nearest list ancestor: in
// 'items.children.label', with 'items' and 'items.children' both lists, the owner is 'items.children' and
// the local name is 'label'. A key whose prefixes are not lists (a heading fragment's 'heading.title') is
// a top-level prop.
//
// Preview data: a top-level list's placeholder is a list of objects keyed by local name; a nested list's
// item objects are the lists found under its local name in its parent's item objects, flattened.
/** @internal */
final class SubProps
{
    public const LIST_TYPES = ['blocks', 'entries', 'links', 'assets'];

    // Pre:  $props maps prop key => normalized prop (at least 'type' and 'placeholder')
    // Post: returns the key of the nearest proper prefix of $key that is a list prop of $props, or null
    public static function listParent(string $key, array $props): ?string
    {
        $parts = explode('.', $key);
        for ($i = count($parts) - 1; $i >= 1; $i--) {
            $prefix = implode('.', array_slice($parts, 0, $i));
            if (isset($props[$prefix]) && self::isList($props[$prefix])) {
                return $prefix;
            }
        }

        return null;
    }

    // Pre:  $prop is a normalized prop
    // Post: returns true if its type is one of LIST_TYPES
    public static function isList(array $prop): bool
    {
        return in_array($prop['type'] ?? null, self::LIST_TYPES, true);
    }

    // Pre:  $props maps prop key => normalized prop
    // Post: returns the keys of $props whose list parent is $listKey, in $props order
    public static function children(string $listKey, array $props): array
    {
        $children = [];
        foreach (array_keys($props) as $key) {
            $key = (string) $key;
            if (self::listParent($key, $props) === $listKey) {
                $children[] = $key;
            }
        }

        return $children;
    }

    // Pre:  $key is a key of $props or of one of its sub-props
    // Post: returns $key relative to its list parent ('items.title' => 'title'), or $key when it has none
    public static function localName(string $key, array $props): string
    {
        $parent = self::listParent($key, $props);

        return $parent === null ? $key : substr($key, strlen($parent) + 1);
    }

    // Pre:  $listKey is a list prop of $props
    // Post: returns the preview item objects of $listKey: its own placeholder when that is a list, else the
    //       lists found under its local name in its list parent's item objects, flattened; [] when none
    public static function itemPlaceholders(string $listKey, array $props): array
    {
        $own = $props[$listKey]['placeholder'] ?? null;
        if (is_array($own) && array_is_list($own)) {
            return $own;
        }
        $parent = self::listParent($listKey, $props);
        if ($parent === null) {
            return [];
        }
        $local = substr($listKey, strlen($parent) + 1);
        $items = [];
        foreach (self::itemPlaceholders($parent, $props) as $object) {
            [$found, $value] = self::lookup($object, $local);
            if ($found && is_array($value) && array_is_list($value)) {
                array_push($items, ...$value);
            }
        }

        return $items;
    }

    // Pre:  $key is a sub-prop key of $props whose list parent is already in $props
    // Post: returns true if at least one preview item object of its list parent carries its local name
    public static function hasItemPlaceholder(string $key, array $props): bool
    {
        $parent = self::listParent($key, $props);
        if ($parent === null) {
            return false;
        }
        $local = substr($key, strlen($parent) + 1);
        foreach (self::itemPlaceholders($parent, $props) as $object) {
            if (self::lookup($object, $local)[0]) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $local is a local name, possibly dotted ('heading.title')
    // Post: returns [found, value]: the value under the exact key $local when $object is a map holding it,
    //       else the value at the dot path $local through nested maps; [false, null] when absent
    public static function lookup(mixed $object, string $local): array
    {
        if (!is_array($object)) {
            return [false, null];
        }
        if (array_key_exists($local, $object)) {
            return [true, $object[$local]];
        }
        $current = $object;
        foreach (explode('.', $local) as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return [false, null];
            }
            $current = $current[$segment];
        }

        return [true, $current];
    }
}
