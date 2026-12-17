<?php

namespace celo4ever\fieldslibrary\figma\styles;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\translate\Mapping;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetManager;

/**
 * The keyboard looks of the button and link styles a site imported before an import gave them (figma/keyboard-looks):
 * each style preset map.json names that figma/styles imported takes the looks StylePresetBuilder::keyboardLooks() gives
 * a new one, only where it sets nothing. KeyboardLooks::apply() on its own writes its ring and press over a person's
 * Focus and Pressed looks and drops a box shadow ring, which is right for a design that draws none, not for a style
 * the site may have edited: here a stored value wins wherever it is, and nothing is removed.
 *
 * @internal
 */
final class StyleLooks
{
    // What a style of the run is: it takes looks it lacked; it lacks none; map.json names a preset the site does not
    // store; the stored preset is the library's or the site's own, not an import, so it is left as it is; its save
    // failed.
    public const ADDS = 'adds';

    public const COMPLETE = 'complete';

    public const MISSING = 'missing';

    public const NOT_IMPORTED = 'not_imported';

    public const ERROR = 'error';

    // Pre:  $mapping is the site's map.json; $manager the site's presets
    // Post: returns {readOnly, items}. readOnly: a run that is not $dryRun while the manager cannot edit, and then items
    //       is [] and nothing is written. items: one per preset $mapping's style entries name (Mapping::stylePresets()),
    //       in its order, each {uid, component, handle, name, status, added, errors}:
    //       - ADDS with the looks it lacked (lacking()), saved through PresetManager::save() unless $dryRun; its
    //         shippedHash follows when it was as imported, so importing its file again still updates it, else it is
    //         kept, so the import still keeps it (edited_kept);
    //       - COMPLETE when it lacks none, and it is not saved;
    //       - MISSING when the site stores no such preset of that component;
    //       - NOT_IMPORTED for a stored preset whose source is not import, left as it is;
    //       - ERROR with the messages of a save that failed
    public static function run(PresetManager $manager, Mapping $mapping, bool $dryRun): array
    {
        if (!$dryRun && !$manager->canEdit()) {
            return ['readOnly' => true, 'items' => []];
        }
        $catalog = $manager->catalog();
        $items = [];
        foreach ($mapping->stylePresets(array_keys(StylePresetBuilder::COMPONENTS)) as $uid => $component) {
            $preset = $manager->byUid((string) $uid);
            $item = ['uid' => (string) $uid, 'component' => $component, 'handle' => $preset?->handle, 'name' => $preset?->name, 'status' => self::COMPLETE, 'added' => [], 'errors' => []];
            $definition = $catalog->component($component)?->definition();
            if ($preset === null || $preset->component !== $component || $definition === null) {
                $items[] = ['status' => self::MISSING] + $item;
                continue;
            }
            if ($preset->source !== Preset::SOURCE_IMPORT) {
                $items[] = ['status' => self::NOT_IMPORTED] + $item;
                continue;
            }
            $allowed = [];
            foreach ($definition->nodeIds($preset->variant) as $id) {
                $allowed[$id] = $definition->allowedGroups($preset->variant, $id) ?? [];
            }
            [$nodes, $added] = self::lacking($catalog->registry(), $component, is_array($preset->settings['nodes'] ?? null) ? $preset->settings['nodes'] : [], $allowed);
            if ($added === []) {
                $items[] = $item;
                continue;
            }
            $item = ['status' => self::ADDS, 'added' => $added] + $item;
            $errors = $dryRun ? [] : self::save($manager, $preset, $nodes);
            $items[] = $errors === [] ? $item : ['status' => self::ERROR, 'errors' => $errors] + $item;
        }

        return ['readOnly' => false, 'items' => $items];
    }

    // Pre:  $nodes are a stored $component style preset's nodes (node id => ['style' => registry style]); $allowed the
    //       groups each node takes (node id => groups)
    // Post: returns [$nodes with each look StylePresetBuilder::keyboardLooks() gives where the node sets nothing at that
    //       group and state key, added: [node, group, state key, value] each, in the looks' order]: a value $nodes hold
    //       is kept wherever it is and none is removed, a group that held a plain value keeps it under 'base'; a node
    //       whose box shadow already draws a ring under Focus takes no outline under Focus, so it never draws two, and
    //       no media ring under Focus over an image, nor does one that has a ring's look there already
    public static function lacking(Registry $registry, string $component, array $nodes, array $allowed): array
    {
        $added = [];
        foreach (StylePresetBuilder::keyboardLooks($registry, $component, $nodes, $allowed) as $id => $node) {
            $style = is_array($nodes[$id]['style'] ?? null) ? $nodes[$id]['style'] : [];
            $ringed = self::shadowRing($style);
            $mediaRinged = $ringed || self::holds($style, Registry::MEDIA_RING['outside'], Registry::MEDIA_FOCUS);
            $before = count($added);
            foreach ($node['style'] as $group => $value) {
                foreach (is_array($value) ? $value : ['base' => $value] as $key => $at) {
                    $map = self::map($style[$group] ?? null);
                    if (isset($map[$key]) || ($ringed && self::isState((string) $key, 'focus') && isset(Registry::FOCUS_RING['outside'][$group])) || ($mediaRinged && self::isState((string) $key, Registry::MEDIA_FOCUS) && isset(Registry::MEDIA_RING['outside'][$group]))) {
                        continue;
                    }
                    $map[$key] = $at;
                    $style[$group] = array_keys($map) === ['base'] ? $map['base'] : $map;
                    $added[] = [(string) $id, (string) $group, (string) $key, $at];
                }
            }
            if (count($added) > $before) {
                $nodes[$id]['style'] = $style;
            }
        }

        return [$nodes, $added];
    }

    // Pre:  $items are run()'s, of a run that was not read-only
    // Post: returns the lines figma/keyboard-looks prints for them: each style with what it is, each look it takes under
    //       it, then the totals; the same lines for a dry run and the run that writes them
    public static function lines(array $items): array
    {
        $lines = [];
        foreach ($items as $item) {
            $who = $item['handle'] === null ? "  {$item['uid']}" : "  {$item['handle']}  “{$item['name']}”  {$item['uid']}";
            $lines[] = $who . '  ' . match ($item['status']) {
                self::ADDS => 'takes ' . count($item['added']) . ' keyboard look(s):',
                self::COMPLETE => 'has every keyboard look',
                self::MISSING => "not stored: map.json names this {$item['component']} preset, the site has none",
                self::NOT_IMPORTED => 'left as it is: the library\'s or the site\'s own, not an import',
                default => 'not saved: ' . implode(' ', $item['errors']),
            };
            foreach ($item['status'] === self::ADDS ? $item['added'] : [] as [$node, $group, $key, $value]) {
                $lines[] = "    + {$node}  {$group}  {$key}  {$value}";
            }
        }
        $count = static fn (string $status): int => count(array_filter($items, static fn (array $item): bool => $item['status'] === $status));
        $lines[] = "  {$count(self::ADDS)} take looks, {$count(self::COMPLETE)} have them, {$count(self::MISSING)} not stored, {$count(self::NOT_IMPORTED)} left as they are" . ($count(self::ERROR) > 0 ? ", {$count(self::ERROR)} not saved" : '');

        return $lines;
    }

    // Pre:  $preset is a stored import preset; $nodes its nodes with the looks it lacked
    // Post: saves it with $nodes through PresetManager::save() under $message, its shippedHash the hash of the settings
    //       stored when it was as imported (Preset::isModified() false), so importing it again still updates it, else
    //       kept, so an edit stays one; returns the errors' messages, [] when it was saved (ImportRings saves this way)
    public static function save(PresetManager $manager, Preset $preset, array $nodes, ?string $message = null): array
    {
        $next = $preset->with(['settings' => ['nodes' => $nodes] + $preset->settings]);
        if ($preset->isModified() === false) {
            $prepared = $manager->prepare($next)->preset;
            $next = $prepared?->with(['shippedHash' => $prepared->settingsHash()]) ?? $next;
        }
        $result = $manager->save($next, $message ?? "Give the “{$preset->name}” {$preset->component} preset the library's keyboard looks");

        return $result->ok ? [] : array_map(static fn (array $error): string => (string) $error['message'], $result->errors);
    }

    // Pre:  $style is a node's registry style
    // Post: returns whether its box shadow draws under a Focus key ('focus', 'lg:focus'): a ring of its own
    private static function shadowRing(array $style): bool
    {
        return self::holds($style, ['boxShadow' => true], 'focus');
    }

    // Pre:  $style is a node's registry style; $groups is keyed by group; $state a state key
    // Post: returns whether one of $groups holds a value under $state, at any breakpoint
    private static function holds(array $style, array $groups, string $state): bool
    {
        foreach (array_intersect_key($style, $groups) as $value) {
            foreach (is_array($value) ? array_keys($value) : [] as $key) {
                if (self::isState((string) $key, $state)) {
                    return true;
                }
            }
        }

        return false;
    }

    // Pre:  $key is a style key ('focus', 'lg:focus', 'hover'); $state a state key
    // Post: returns whether its state is $state
    private static function isState(string $key, string $state): bool
    {
        return $key === $state || str_ends_with($key, ':' . $state);
    }

    // Pre:  $value is a group's stored value (a key, a style map or null)
    // Post: returns it as a style map: a plain value under 'base', none as []
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : ($value === null ? [] : ['base' => $value]);
    }
}
