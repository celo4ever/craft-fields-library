<?php

namespace celo4ever\fieldslibrary\line;

use celo4ever\fieldslibrary\figma\interpret\Versions;
use celo4ever\fieldslibrary\helpers\StableUid;

/**
 * Where a problem is (docs/figma/ASSEMBLY-LINE.md §2), read from the plan's structure and the package's lock:
 * an importer node's label, its Figma layer at a breakpoint (the structure's figmaId, else the lock's), the
 * layer of a list's n-th item (the verify report's '<id>#<n>' keys), and the preset a problem is seen in.
 *
 * @internal
 */
final class Places
{
    // The default preset's handle in an imported package (CONTRACTS §6).
    public const DEFAULT_PRESET = 'default';

    /** @var array<string, array> importer node id => structure node */
    private array $nodes = [];

    // Pre:  $structure is a figma-structure@1 document of component $handle (its nodes are read; [] for none);
    //       $lockNodes is the package lock's nodes, importer node => breakpoint => Figma layer
    // Post: the places of that structure and lock
    public function __construct(private readonly string $handle, array $structure, private readonly array $lockNodes = [])
    {
        foreach ($structure['nodes'] ?? [] as $node) {
            if (is_array($node) && is_string($node['id'] ?? null)) {
                $this->nodes[$node['id']] = $node;
            }
        }
    }

    // Pre:  $key is a node key, '<id>' or '<id>#<n>'
    // Post: returns the importer node id
    public function idOf(string $key): string
    {
        return explode('#', $key, 2)[0];
    }

    // Pre:  none
    // Post: returns whether the structure or the lock has importer node $id
    public function has(string $id): bool
    {
        return isset($this->nodes[$id]) || isset($this->lockNodes[$id]);
    }

    // Pre:  none
    // Post: returns whether $key is a node key of these places: '<id>' or '<id>#<n>' (n a list item's number) of a node
    //       the structure or the lock has
    public function isKey(string $key): bool
    {
        return preg_match('/^[^#\s]+(?:#\d{1,4})?$/D', $key) === 1 && $this->has($this->idOf($key));
    }

    // Pre:  $key is a node key ('<id>' or '<id>#<n>')
    // Post: returns the key of its parent node (keeping '#<n>' when inside the same list template), or null at root / unknown
    public function parentKey(string $key): ?string
    {
        $parts = explode('#', $key, 2);
        $id = $parts[0];
        $node = $this->nodes[$id] ?? null;
        if ($node === null) {
            return null;
        }
        $parent = $node['parent'] ?? null;
        if (!is_string($parent) || $parent === '') {
            return null;
        }
        $suffix = isset($parts[1]) && $parts[1] !== '' ? "#{$parts[1]}" : '';
        if ($suffix !== '' && !is_array($node['list'] ?? null)) {
            return $parent . $suffix;
        }

        return $parent;
    }

    // Pre:  none
    // Post: returns whether importer node $id is a button or a link of a style preset (role button, CONTRACTS §3), whose
    //       look, its focus ring included, is that preset's
    public function isButton(?string $id): bool
    {
        return $id !== null && ($this->nodes[$id]['role'] ?? null) === 'button';
    }

    // Pre:  none
    // Post: returns how many importer nodes the structure and the lock have together
    public function size(): int
    {
        return count($this->nodes + $this->lockNodes);
    }

    // Pre:  none
    // Post: returns the label of importer node $id in the structure, else the id itself, '?' for null
    public function label(?string $id): string
    {
        if ($id === null) {
            return '?';
        }

        return is_string($this->nodes[$id]['label'] ?? null) && $this->nodes[$id]['label'] !== '' ? $this->nodes[$id]['label'] : $id;
    }

    // Pre:  $key is a node key ('<id>' or '<id>#<n>') or null
    // Post: returns the Figma layer name of that importer node, its structure label (the layer's name without its tag
    //       mark, CONTRACTS §3), or null when the structure does not name it
    public function layerName(?string $key): ?string
    {
        $label = $key === null ? null : ($this->nodes[$this->idOf($key)]['label'] ?? null);

        return is_string($label) && $label !== '' ? $label : null;
    }

    // Pre:  $key is a node key ('<id>' or '<id>#<n>') or null; $breakpoint a breakpoint or null
    // Post: returns the Figma layer of that node at $breakpoint (pick()): for a list's n-th item from the second on,
    //       the layer of that item (the list template's or the one holding the node); else the structure node's
    //       figmaId, else the lock's; null when neither names it
    public function figmaId(?string $key, ?string $breakpoint): ?string
    {
        if ($key === null) {
            return null;
        }
        $id = $this->idOf($key);
        $item = (int) (explode('#', $key, 2)[1] ?? 1);
        if ($item > 1) {
            $list = $this->listOf($id);
            $found = self::pick($list['items'][$item - 1]['figmaId'] ?? null, $breakpoint);
            if ($found !== null) {
                return $found;
            }
        }

        return self::pick($this->nodes[$id]['figmaId'] ?? null, $breakpoint) ?? self::pick($this->lockNodes[$id] ?? null, $breakpoint);
    }

    // Pre:  $id is an importer node or null; $preset a preset handle of the package (a style variant's), or null
    // Post: returns the uid of the preset a problem is seen in: $preset's when given, else the default preset's
    //       when the problem names a node, else null
    public function presetUid(?string $id, ?string $preset): ?string
    {
        if ($preset !== null) {
            return StableUid::forComponentPreset($this->handle, $preset);
        }

        return $id === null ? null : self::defaultPresetUid($this->handle);
    }

    // Pre:  none
    // Post: returns the uid of the default preset of imported component $handle, as Build gives it
    //       (StableUid::forComponentPreset(<handle>, 'default'), CONTRACTS §6)
    public static function defaultPresetUid(string $handle): string
    {
        return StableUid::forComponentPreset($handle, self::DEFAULT_PRESET);
    }

    // Pre:  none
    // Post: returns the Figma layer $ids names at $breakpoint: $ids itself when it is a string; for a map
    //       breakpoint => layer, its $breakpoint entry, else its widest version's (Versions::BREAKPOINT_ORDER); null
    //       for anything else
    public static function pick(mixed $ids, ?string $breakpoint): ?string
    {
        if (is_string($ids) && $ids !== '') {
            return $ids;
        }
        if (!is_array($ids) || $ids === []) {
            return null;
        }
        if ($breakpoint !== null && is_string($ids[$breakpoint] ?? null)) {
            return $ids[$breakpoint];
        }
        foreach (array_reverse(Versions::BREAKPOINT_ORDER) as $bp) {
            if (is_string($ids[$bp] ?? null)) {
                return $ids[$bp];
            }
        }

        return null;
    }

    // Pre:  none
    // Post: returns the list of the nearest node holding $id that is a list template (itself included), or null
    private function listOf(string $id): ?array
    {
        for ($at = $id; $at !== null && isset($this->nodes[$at]); $at = $this->nodes[$at]['parent'] ?? null) {
            if (is_array($this->nodes[$at]['list'] ?? null)) {
                return $this->nodes[$at]['list'];
            }
        }

        return null;
    }
}
