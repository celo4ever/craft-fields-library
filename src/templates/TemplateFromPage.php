<?php

namespace celo4ever\fieldslibrary\templates;

use celo4ever\fieldslibrary\presets\PresetHandle;

/**
 * A page saved as a template (docs/specs/PAGE-TEMPLATES.md §4.6, «Create a template from this page»): its Sections and
 * blocks become the template's slots, each on the preset it draws now, so the page can follow the template at once and
 * look the same.
 *
 * @internal
 */
final class TemplateFromPage
{
    // Pre:  $sections are a free page's Sections as PageLinks::structure() reads them (a missing `enabled` shows);
    //       $defaultOf(component) returns the uid of the component's default preset, or null; $taken lists the template
    //       handles in use
    // Post: returns the body TemplateManager::save() takes: $name, a handle from it that no template has (PresetHandle's
    //       rules), and one slot per Section and block that shows (their ids left to the validator), a hidden Section
    //       leaving with its blocks, each on its stored preset, else its component's default
    public static function body(string $name, array $sections, \Closure $defaultOf, array $taken): array
    {
        $preset = static fn (mixed $value, string $component): string => is_string($value) && TemplateSlots::parse($value) === null && $value !== ''
            ? $value
            : (string) ($defaultOf($component) ?? '');

        return [
            'handle' => PresetHandle::free(PresetHandle::fromName($name), static fn (string $handle): bool => in_array($handle, $taken, true)),
            'name' => $name,
            'sections' => array_map(static fn (array $section): array => [
                'preset' => $preset($section['value'] ?? null, 'section'),
                'modules' => array_map(static fn (array $module): array => [
                    'component' => (string) ($module['component'] ?? ''),
                    'preset' => $preset($module['value'] ?? null, (string) ($module['component'] ?? '')),
                ], $section['modules'] ?? []),
            ], self::showing($sections)),
        ];
    }

    // Pre:  $sections as body() takes
    // Post: returns how many Sections, and blocks of the Sections that show, are hidden (a hidden Section counts once)
    public static function hidden(array $sections): int
    {
        $hidden = 0;
        foreach ($sections as $section) {
            $hidden += ($section['enabled'] ?? true) ? count($section['modules'] ?? []) - count(self::showing($section['modules'] ?? [])) : 1;
        }

        return $hidden;
    }

    // Pre:  $entries are Sections or blocks as body() takes
    // Post: returns those that show, a Section's hidden blocks left out, in order
    private static function showing(array $entries): array
    {
        $shown = array_values(array_filter($entries, static fn (array $entry): bool => $entry['enabled'] ?? true));

        return array_map(static fn (array $entry): array => isset($entry['modules']) ? ['modules' => self::showing($entry['modules'])] + $entry : $entry, $shown);
    }
}
