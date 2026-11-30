<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * Reads the shipped default presets, src/components/<component>/presets/*.json. One file holds one
 * preset: {handle?, name, variant, settings, sortOrder?, uid?, isDefault?}. The handle defaults to the
 * file name without '.json', sortOrder to the file's position among its component's files (sorted by
 * name), and uid to StableUid::forComponentPreset(component, handle) at install time. A 'component' key,
 * when present, must match the directory.
 *
 * @internal
 */
final class ShippedPresets
{
    // Pre:  $componentsDir is the directory holding one sub-directory per component
    // Post: returns one entry per JSON file, ordered by component then file name:
    //       ['file', 'component', 'handle', 'name', 'variant', 'settings', 'sortOrder', 'uid', 'isDefault',
    //       'errors'], where 'errors' lists ValidationOutcome::error() entries for an unreadable or
    //       malformed file (the other keys are then best effort)
    public static function load(string $componentsDir): array
    {
        $componentsDir = rtrim($componentsDir, '/');
        $files = [];
        foreach (glob($componentsDir . '/*/presets/*.json') ?: [] as $file) {
            $files[substr($file, strlen($componentsDir) + 1)] = $file;
        }

        return self::entries($files);
    }

    // Pre:  $dirs are component directories (each named after its component)
    // Post: returns load()'s entries for the presets/*.json of $dirs, ordered by component then file name; each
    //       entry's 'file' is '<component>/presets/<name>.json'
    public static function loadDirs(array $dirs): array
    {
        $files = [];
        foreach ($dirs as $dir) {
            foreach (glob(rtrim((string) $dir, '/') . '/presets/*.json') ?: [] as $file) {
                $files[basename((string) $dir) . '/presets/' . basename($file)] = $file;
            }
        }

        return self::entries($files);
    }

    // Pre:  $files maps each file's path below its components directory ('<component>/presets/<name>.json') to the file
    // Post: returns one entry per file, ordered by that path
    private static function entries(array $files): array
    {
        ksort($files, SORT_STRING);
        $entries = [];
        $positions = [];
        foreach ($files as $relative => $file) {
            $component = basename(dirname($file, 2));
            $position = $positions[$component] = ($positions[$component] ?? -1) + 1;
            $entries[] = self::entry($file, (string) $relative, $component, $position);
        }

        return $entries;
    }

    // Pre:  $file exists; $relative is its path below the components directory; $position is its index
    //       among $component's files
    // Post: returns the entry described on load()
    private static function entry(string $file, string $relative, string $component, int $position): array
    {
        $entry = [
            'file' => $relative,
            'component' => $component,
            'handle' => basename($file, '.json'),
            'name' => '',
            'variant' => '',
            'settings' => [],
            'sortOrder' => $position,
            'uid' => null,
            'isDefault' => false,
            'errors' => [],
        ];

        $raw = @file_get_contents($file);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data) || array_is_list($data)) {
            $entry['errors'][] = ValidationOutcome::error('', PresetManager::E_INVALID_TYPE, 'The file is not a JSON object.');

            return $entry;
        }

        if (isset($data['component']) && $data['component'] !== $component) {
            $entry['errors'][] = ValidationOutcome::error('component', PresetManager::E_INVALID, "The file declares component '{$data['component']}' but lives under '{$component}'.");
        }
        if (array_key_exists('handle', $data)) {
            $entry['handle'] = is_string($data['handle']) ? $data['handle'] : '';
        }
        foreach (['name', 'variant'] as $key) {
            if (!isset($data[$key]) || !is_string($data[$key]) || $data[$key] === '') {
                $entry['errors'][] = ValidationOutcome::error($key, PresetManager::E_REQUIRED, "'{$key}' must be a non-empty string.");
            } else {
                $entry[$key] = $data[$key];
            }
        }
        if (!isset($data['settings']) || !is_array($data['settings'])) {
            $entry['errors'][] = ValidationOutcome::error('settings', PresetManager::E_REQUIRED, "'settings' must be an object.");
        } else {
            $entry['settings'] = $data['settings'];
        }
        if (array_key_exists('sortOrder', $data)) {
            if (is_int($data['sortOrder'])) {
                $entry['sortOrder'] = $data['sortOrder'];
            } else {
                $entry['errors'][] = ValidationOutcome::error('sortOrder', PresetManager::E_INVALID_TYPE, "'sortOrder' must be an integer.");
            }
        }
        if (array_key_exists('isDefault', $data)) {
            if (is_bool($data['isDefault'])) {
                $entry['isDefault'] = $data['isDefault'];
            } else {
                $entry['errors'][] = ValidationOutcome::error('isDefault', PresetManager::E_INVALID_TYPE, "'isDefault' must be a boolean.");
            }
        }
        if (isset($data['uid'])) {
            if (is_string($data['uid']) && $data['uid'] !== '') {
                $entry['uid'] = $data['uid'];
            } else {
                $entry['errors'][] = ValidationOutcome::error('uid', PresetManager::E_INVALID_TYPE, "'uid' must be a non-empty string.");
            }
        }

        return $entry;
    }
}
