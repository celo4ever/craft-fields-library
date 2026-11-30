<?php

namespace celo4ever\fieldslibrary\templates;

/**
 * What a linked page must be (docs/specs/PAGE-TEMPLATES.md §4.6, decision 2): its Sections and blocks fill the template's
 * slots in order, each block on its slot's component and naming its slot in its preset field. Pure, so the save guard,
 * Link and the template's own guard share it.
 *
 * @internal
 */
final class LinkCheck
{
    // Pre:  $sections are a page's Sections in order, disabled ones included: [{value: its preset field's stored value,
    //       modules: [{component: the block's component handle ('' for none), value}]}]
    // Post: returns why the page does not fill $template's slots, one sentence each; [] when it does
    public static function problems(Template $template, array $sections): array
    {
        $slots = $template->sections;
        if (count($sections) !== count($slots)) {
            return [sprintf('it has %d Sections where the template has %d', count($sections), count($slots))];
        }
        $problems = [];
        foreach ($slots as $i => $slot) {
            $n = $i + 1;
            if (($sections[$i]['value'] ?? null) !== TemplateSlots::ref($template->uid, $slot['id'])) {
                $problems[] = "Section {$n} does not fill the template's Section {$n}";
            }
            $modules = $sections[$i]['modules'] ?? [];
            if (count($modules) !== count($slot['modules'])) {
                $problems[] = sprintf('Section %d has %d blocks where the template has %d', $n, count($modules), count($slot['modules']));
                continue;
            }
            foreach ($slot['modules'] as $j => $module) {
                $m = $j + 1;
                if (($modules[$j]['component'] ?? '') !== $module['component']) {
                    $problems[] = "block {$m} of Section {$n} is not the template's {$module['component']}";
                } elseif (($modules[$j]['value'] ?? null) !== TemplateSlots::ref($template->uid, $module['id'])) {
                    $problems[] = "block {$m} of Section {$n} does not fill the template's block {$m}";
                }
            }
        }

        return $problems;
    }

    // Pre:  none
    // Post: returns the slots a linked page fills, without their presets: [[Section id, [[block id, component], …]], …];
    //       two templates of the same shape take the same pages
    public static function shape(Template $template): array
    {
        return array_map(
            static fn (array $section): array => [$section['id'], array_map(static fn (array $module): array => [$module['id'], $module['component']], $section['modules'])],
            $template->sections,
        );
    }

    // Pre:  $sections as problems() takes, read from a free page
    // Post: returns whether the page has the template's shape: as many Sections, each with its slot's blocks on their
    //       components in order (its presets aside), so Link may make it follow the template
    public static function fits(Template $template, array $sections): bool
    {
        if (count($sections) !== count($template->sections)) {
            return false;
        }
        foreach ($template->sections as $i => $slot) {
            $components = array_map(static fn (array $module): string => (string) ($module['component'] ?? ''), $sections[$i]['modules'] ?? []);
            if ($components !== array_column($slot['modules'], 'component')) {
                return false;
            }
        }

        return true;
    }
}
