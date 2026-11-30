<?php

namespace celo4ever\fieldslibrary\presets;

use celo4ever\fieldslibrary\manifest\SettingsValidator;

/**
 * The preset file that takes presets to another site, read back by the import (PresetPayload). It holds the
 * presets asked for and every preset their references reach, so a Hero arrives with its button styles. It leaves
 * isDefault out, so an import never changes which preset is the other site's default, and it records the plugin
 * schema, so the import knows which of the upgrades only a migration runs the presets still need
 * (SettingsUpgrades::SINCE).
 *
 * @internal
 */
final class PresetExport
{
    public const SCHEMA = 'fields-library-presets@1';

    // A background image or a preview sample names an asset of this site, which another site lacks.
    public const W_ASSET_REFS = 'asset_refs';

    // The keys PresetPayload reads, in the order the import's own payloads write them.
    private const KEYS = ['component', 'variant', 'handle', 'name', 'uid', 'sortOrder', 'settingsVersion', 'settings'];

    // Pre:  $presets are stored presets; $byUid maps a uid to the stored preset holding it, or null;
    //       $schemaVersion is the plugin's schema version
    // Post: returns ['file' => {schema, savedAt, site, schemaVersion, presets}, 'warnings' => list]: the presets in
    //       their order, then each preset their references reach (References::in(), followed to its end), every
    //       preset once, each entry the KEYS of Preset::toArray(); a 'dangling_ref' warning for a reference to no
    //       preset, and an 'asset_refs' one for each preset whose background or sample names an asset
    public static function of(array $presets, \Closure $byUid, string $site, string $savedAt, string $schemaVersion): array
    {
        $queue = array_values($presets);
        $seen = [];
        $entries = [];
        $warnings = [];
        while ($queue !== []) {
            $preset = array_shift($queue);
            if (isset($seen[$preset->uid])) {
                continue;
            }
            $seen[$preset->uid] = true;
            $entries[] = array_intersect_key($preset->toArray(), array_flip(self::KEYS));
            foreach (References::in($preset->settings) as $reference) {
                $target = $byUid($reference['uid']);
                if ($target === null) {
                    $warnings[] = ValidationOutcome::warning(self::describe($preset) . ".{$reference['path']}", PresetManager::W_DANGLING_REF, "References preset {$reference['uid']}, which does not exist.");
                } elseif (!isset($seen[$target->uid])) {
                    $queue[] = $target;
                }
            }
            if (self::namesAssets($preset->settings)) {
                $warnings[] = ValidationOutcome::warning(self::describe($preset), self::W_ASSET_REFS, "The {$preset->component} preset '{$preset->handle}' uses images of this site's assets, which another site doesn't have.");
            }
        }
        $entries = array_map(static fn (array $entry): array => array_merge(array_flip(self::KEYS), $entry), $entries);

        return [
            'file' => ['schema' => self::SCHEMA, 'savedAt' => $savedAt, 'site' => $site, 'schemaVersion' => $schemaVersion, 'presets' => $entries],
            'warnings' => $warnings,
        ];
    }

    // Pre:  $file is of()'s file
    // Post: returns it ready for JSON, each preset's settings maps as objects (ApiEnvelope::settingsValue()), so an
    //       empty one is written {} as the stored presets hold it
    public static function jsonValue(array $file): array
    {
        $file['presets'] = array_map(static fn (array $entry): array => array_merge($entry, ['settings' => ApiEnvelope::settingsValue($entry['settings'])]), $file['presets']);

        return $file;
    }

    // Pre:  none
    // Post: returns '<component>.<handle>', the place a warning names
    private static function describe(Preset $preset): string
    {
        return "{$preset->component}.{$preset->handle}";
    }

    // Pre:  $settings are preset settings
    // Post: returns whether a node's background (image or hover) or a sample names an asset uid; a sample that is
    //       no uid, such as a form's handle, names none
    private static function namesAssets(array $settings): bool
    {
        foreach (is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [] as $node) {
            if (is_array($node) && array_filter(is_array($node['bg'] ?? null) ? $node['bg'] : [], 'is_string') !== []) {
                return true;
            }
        }
        foreach (is_array($settings['samples'] ?? null) ? $settings['samples'] : [] as $sample) {
            if (is_string($sample) && preg_match(SettingsValidator::UID, $sample) === 1) {
                return true;
            }
        }

        return false;
    }
}
