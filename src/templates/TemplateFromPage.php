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
    // Pre:  $sections are a free page's Sections as LinkCheck reads them; $defaultOf(component) returns the uid of the
    //       component's default preset, or null; $taken lists the template handles in use
    // Post: returns the body TemplateManager::save() takes: $name, a handle from it that no template has (PresetHandle's
    //       rules), and one slot per Section and block (their ids left to the validator), each on its stored preset, else
    //       its component's default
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
            ], $sections),
        ];
    }
}
