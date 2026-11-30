<?php

namespace celo4ever\fieldslibrary\templates;

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\render\views\PreviewBlock;

/**
 * A template as a page holds it (docs/specs/PAGE-TEMPLATES.md §4.2), for RenderEngine::renderBlocks(): each Section an
 * in-memory block that the renderer reads in site mode (render\SiteReader reads plain objects), typed and bound as the
 * Section's manifest says, so its spacing, background and dividers are the real ones and its heading, with no text, is
 * left out as on a page; its blocks render\views\PreviewBlock values, drawn in preview from their presets' placeholders.
 *
 * @internal
 */
final class TemplatePage
{
    // Pre:  $section is the Section component's definition (its craft.entryType and craft.presetField set, its modules a
    //       'blocks' prop with a source)
    // Post: returns one object per Section of $template, in order: {id: its slot, type: {handle: entry type}, <preset
    //       field>: its preset's uid, <modules field>: its PreviewBlocks in order, each with its slot}
    public static function blocks(Template $template, ComponentDefinition $section): array
    {
        $craft = $section->craft();
        $modules = (string) ($section->props()['modules']['source'] ?? '');

        return array_map(static fn (array $slot): object => (object) [
            'id' => $slot['id'],
            'type' => (object) ['handle' => (string) $craft['entryType']],
            (string) $craft['presetField'] => $slot['preset'],
            $modules => array_map(static fn (array $module): PreviewBlock => new PreviewBlock($module['component'], $module['preset'], $module['id']), $slot['modules']),
        ], $template->sections);
    }
}
