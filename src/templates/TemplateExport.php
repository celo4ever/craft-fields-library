<?php

namespace celo4ever\fieldslibrary\templates;

/**
 * The template file that takes page templates to another site (docs/specs/PAGE-TEMPLATES.md §4.1): the templates, each
 * with its uid, and the preset file (presets\PresetExport) of every preset they use, so a template arrives with its
 * presets and its references hold. The preset import reads the same file ('presets', 'schemaVersion'), so
 * TemplateManager::import() hands it on whole.
 *
 * @internal
 */
final class TemplateExport
{
    public const SCHEMA = 'fields-library-templates@1';

    // Pre:  $templates are stored templates; $presetExport is PresetExport::of() over the presets they use
    // Post: returns ['file' => {schema, savedAt, site, schemaVersion, templates, presets}, 'warnings' => the preset
    //       export's warnings]: each template {uid, handle, name, sortOrder, sections}, in order; the stamp and the
    //       presets are the preset export's
    public static function of(array $templates, array $presetExport): array
    {
        $presets = $presetExport['file'];

        return [
            'file' => [
                'schema' => self::SCHEMA,
                'savedAt' => $presets['savedAt'],
                'site' => $presets['site'],
                'schemaVersion' => $presets['schemaVersion'],
                'templates' => array_map(static fn (Template $template): array => ['uid' => $template->uid] + $template->toConfig(), array_values($templates)),
                'presets' => $presets['presets'],
            ],
            'warnings' => $presetExport['warnings'],
        ];
    }
}
