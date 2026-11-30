<?php

namespace celo4ever\fieldslibrary\presets;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\SettingsForm;

/**
 * Brings preset settings read back from storage into the stored canonical form of docs/specs/P2-CONTRACTS.md §2
 * without validating them: the five sections in fixed order, nodes and names in manifest order, style groups
 * in registry order, style-map keys in Registry::styleKeys() order, and the omission rules (unset node fields,
 * a tag equal to the manifest's and empty nodes are dropped). It never throws and never drops a key it does
 * not know, so the Project Config handlers can use it on data read back from YAML, which Craft ksorts and
 * strips of empty arrays. Unknown keys keep their input order after the known ones.
 *
 * Writes go through manifest\SettingsValidator, whose output is already canonical: on settings that validate,
 * this gives the same result, so a preset reads back as it was written. The lists of the shape are
 * manifest\SettingsForm's.
 *
 * @internal
 */
final class SettingsCanonicalizer
{
    // Pre:  $registry orders style groups and style-map keys; null keeps their input order
    // Post: the canonicalizer is ready
    public function __construct(private readonly ?Registry $registry = null)
    {
    }

    // Pre:  $settings is a settings object, possibly with sections or node fields missing; $view and
    //       $variant give the manifest order and tags, and with either null the input order is kept and every
    //       tag too
    // Post: returns the canonical settings: the five SettingsForm::SECTIONS always present (as possibly empty
    //       maps) and first, then any unknown top-level keys; idempotent
    public function canonicalize(array $settings, ?ComponentView $view = null, ?string $variant = null): array
    {
        $nodeOrder = [];
        $manifestTags = [];
        if ($view !== null && $variant !== null) {
            foreach ($view->nodes($variant) as $node) {
                $nodeOrder[] = (string) $node['id'];
                $manifestTags[(string) $node['id']] = $node['tag'];
            }
        }

        $result = [
            'nodes' => $this->nodes(self::asMap($settings['nodes'] ?? []), $nodeOrder, $manifestTags),
            'toggles' => self::named(self::asMap($settings['toggles'] ?? []), array_keys($view->toggles ?? []), false),
            'options' => self::named(self::asMap($settings['options'] ?? []), array_keys($view->options ?? []), true),
            'refs' => self::named(self::asMap($settings['refs'] ?? []), array_keys($view->refs ?? []), true),
            'samples' => self::named(self::asMap($settings['samples'] ?? []), array_keys($view->samples ?? []), true),
        ];
        foreach ($settings as $key => $value) {
            if (!in_array((string) $key, SettingsForm::SECTIONS, true)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    // Pre:  $settings is a settings object (§2), canonical or not
    // Post: returns it as a JSON value whose §2 maps are \stdClass, so an empty one encodes as {} rather
    //       than []: the settings object, the five SettingsForm::SECTIONS, each node object and its style,
    //       style-group and bg maps. An array at one of those positions becomes an object unless it is a
    //       non-empty list, and every other value (lists, unknown keys' values, scalars) is kept as it is
    public static function jsonValue(array $settings): \stdClass
    {
        $result = [];
        foreach ($settings as $key => $value) {
            if ($key === 'nodes' && is_array($value)) {
                $value = self::jsonMap(array_map(static fn ($node) => is_array($node) ? self::jsonNode($node) : $node, $value));
            } elseif (in_array((string) $key, SettingsForm::SECTIONS, true)) {
                $value = self::jsonMap($value);
            }
            $result[$key] = $value;
        }

        return (object) $result;
    }

    // Pre:  $node is a node object
    // Post: returns it with the node, its style map, each style-group map and its bg map as objects (see
    //       jsonMap()); other keys unchanged
    private static function jsonNode(array $node): mixed
    {
        if (isset($node['style']) && is_array($node['style'])) {
            $node['style'] = self::jsonMap(array_map(static fn ($group) => self::jsonMap($group), $node['style']));
        }
        if (isset($node['bg'])) {
            $node['bg'] = self::jsonMap($node['bg']);
        }

        return self::jsonMap($node);
    }

    // Pre:  none
    // Post: returns $value as a \stdClass when it is an array that is empty or not a list, else unchanged
    private static function jsonMap(mixed $value): mixed
    {
        return (is_array($value) && ($value === [] || !array_is_list($value))) ? (object) $value : $value;
    }

    // Pre:  $nodes maps node id => node object; $order is the manifest node order; $manifestTags maps the
    //       manifest's node ids to their tags
    // Post: returns the canonical nodes in $order, then unknown ids in input order; nodes left with
    //       nothing set are omitted; non-array node values are kept unchanged
    private function nodes(array $nodes, array $order, array $manifestTags): array
    {
        $result = [];
        foreach (self::ordered($nodes, $order) as $id => $node) {
            if (!is_array($node)) {
                $result[$id] = $node;
                continue;
            }
            $canonical = $this->node($node, $manifestTags[(string) $id] ?? null);
            if ($canonical !== []) {
                $result[$id] = $canonical;
            }
        }

        return $result;
    }

    // Pre:  $node is a node object; $manifestTag is the manifest's tag of the node, or null when unknown
    // Post: returns it as SettingsForm::NODE_KEYS (each only when set), then unknown keys; style is omitted when
    //       empty, extra when '' or null, ref when null or '', stateRefs when it names no uid (its keys in the
    //       registry's key order), bg when both slots are null or '', tag when null, '' or $manifestTag
    private function node(array $node, ?string $manifestTag): array
    {
        $result = [];

        if (isset($node['style']) && is_array($node['style'])) {
            $style = $this->style($node['style']);
            if ($style !== []) {
                $result['style'] = $style;
            }
        } elseif (isset($node['style'])) {
            $result['style'] = $node['style'];
        }

        if (isset($node['extra']) && $node['extra'] !== '') {
            $result['extra'] = $node['extra'];
        }
        if (isset($node['ref']) && $node['ref'] !== '') {
            $result['ref'] = $node['ref'];
        }
        if (isset($node['stateRefs']) && is_array($node['stateRefs'])) {
            $stateRefs = [];
            foreach (self::ordered($node['stateRefs'], $this->registry?->keyOrder() ?? []) as $key => $uid) {
                if ($uid !== null && $uid !== '') {
                    $stateRefs[$key] = $uid;
                }
            }
            if ($stateRefs !== []) {
                $result['stateRefs'] = $stateRefs;
            }
        }

        if (isset($node['bg']) && is_array($node['bg'])) {
            $bg = [];
            foreach (SettingsForm::BG_SLOTS as $slot) {
                $value = $node['bg'][$slot] ?? null;
                $bg[$slot] = ($value === '') ? null : $value;
            }
            foreach ($node['bg'] as $slot => $value) {
                if (!in_array((string) $slot, SettingsForm::BG_SLOTS, true)) {
                    $bg[$slot] = $value;
                }
            }
            if (array_filter($bg, static fn ($v) => $v !== null) !== []) {
                $result['bg'] = $bg;
            }
        } elseif (isset($node['bg'])) {
            $result['bg'] = $node['bg'];
        }
        if (isset($node['tag']) && $node['tag'] !== '' && $node['tag'] !== $manifestTag) {
            $result['tag'] = $node['tag'];
        }

        foreach ($node as $key => $value) {
            if (!in_array((string) $key, SettingsForm::NODE_KEYS, true)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    // Pre:  $style maps group => scalar value key or map of style-map key => value key
    // Post: returns the style with null/'' entries and emptied groups dropped, a map holding only 'base'
    //       collapsed to its scalar, map keys in Registry::styleKeys() order and groups in registry order
    //       (unknown groups and keys after the known ones, in input order)
    private function style(array $style): array
    {
        $groupOrder = $this->registry?->order() ?? [];
        $result = [];
        foreach (self::ordered($style, $groupOrder) as $group => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (is_array($value)) {
                $keyOrder = $this->registry?->styleKeys((string) $group) ?? [];
                $map = [];
                foreach (self::ordered($value, $keyOrder) as $key => $valueKey) {
                    if ($valueKey !== null && $valueKey !== '') {
                        $map[$key] = $valueKey;
                    }
                }
                if ($map === []) {
                    continue;
                }
                $value = (array_keys($map) === [Registry::BASE]) ? $map[Registry::BASE] : $map;
            }
            $result[$group] = $value;
        }

        return $result;
    }

    // Pre:  $map is a name => value map; $order is the manifest name order
    // Post: returns $map in $order then input order; null values dropped, and '' values too when $dropEmpty
    private static function named(array $map, array $order, bool $dropEmpty): array
    {
        $result = [];
        foreach (self::ordered($map, $order) as $name => $value) {
            if ($value === null || ($dropEmpty && $value === '')) {
                continue;
            }
            $result[$name] = $value;
        }

        return $result;
    }

    // Pre:  $map is any map; $order is a list of keys
    // Post: returns $map's entries whose key is in $order (in $order), then the others in input order
    private static function ordered(array $map, array $order): array
    {
        $result = [];
        foreach ($order as $key) {
            if (array_key_exists($key, $map)) {
                $result[$key] = $map[$key];
            }
        }
        foreach ($map as $key => $value) {
            if (!array_key_exists($key, $result)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    // Pre:  none
    // Post: returns $value when it is an array, else []
    private static function asMap(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
