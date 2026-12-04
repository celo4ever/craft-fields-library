<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * Parses preset payloads. An import/validate payload is a single preset object, a list of presets, or
 * {"presets": [...]}; each preset is {component, variant, handle, name, settings, uid?, sortOrder?,
 * settingsVersion?, isDefault?}. Structural problems become errors at 'presets[<n>].<field>'; settings
 * content is left to the validator. single() reads one preset object (API create/update bodies) with
 * the required fields chosen by the caller.
 *
 * @internal
 */
final class PresetPayload
{
    public const REQUIRED_STRINGS = ['component', 'variant', 'handle', 'name'];

    public const OPTIONAL_STRINGS = ['uid'];

    public const OPTIONAL_INTS = ['sortOrder', 'settingsVersion'];

    public const OPTIONAL_BOOLS = ['isDefault'];

    // Pre:  $data is the decoded JSON payload
    // Post: returns ['entries' => list of ['path' => 'presets[<n>]', 'data' => array, 'errors' => list],
    //       'errors' => payload-level errors, 'keepEdited' => whether a {"presets": [...]} payload asks to keep the
    //       presets the site edited since their import (a figma/styles file), 'schemaVersion' => the plugin schema a {"presets": [...]} payload
    //       says it was exported at (PresetExport), else null]; an entry with errors must not be saved, and a
    //       schemaVersion that is no version is a payload-level error
    public static function parse(mixed $data): array
    {
        $schema = null;
        $keepEdited = false;
        if (is_array($data) && !array_is_list($data) && array_key_exists('presets', $data)) {
            $schema = $data['schemaVersion'] ?? null;
            $keepEdited = ($data['keepEdited'] ?? false) === true;
            if ($schema !== null && (!is_string($schema) || preg_match('/^\d+\.\d+\.\d+$/D', $schema) !== 1)) {
                return ['entries' => [], 'errors' => [ValidationOutcome::error('schemaVersion', PresetManager::E_INVALID_TYPE, "'schemaVersion' must be a plugin schema version, such as \"2.18.0\".")], 'schemaVersion' => null];
            }
            $data = $data['presets'];
            if (!is_array($data) || !array_is_list($data)) {
                return ['entries' => [], 'errors' => [ValidationOutcome::error('presets', PresetManager::E_INVALID_TYPE, "'presets' must be a list.")], 'schemaVersion' => null];
            }
        } elseif (is_array($data) && !array_is_list($data)) {
            $data = [$data];
        }

        if (!is_array($data) || $data === []) {
            return ['entries' => [], 'errors' => [ValidationOutcome::error('', PresetManager::E_INVALID_TYPE, 'Expected a preset object, a list of presets or {"presets": [...]}.')], 'schemaVersion' => null];
        }

        $entries = [];
        foreach ($data as $n => $preset) {
            $parsed = self::single($preset, self::REQUIRED_STRINGS, true);
            $entries[] = ['path' => "presets[{$n}]", 'data' => $parsed['data'], 'errors' => $parsed['errors']];
        }

        return ['entries' => $entries, 'errors' => [], 'schemaVersion' => $schema, 'keepEdited' => $keepEdited];
    }

    // Pre:  $required lists the REQUIRED_STRINGS keys that must be present; $requireSettings says whether
    //       'settings' must be present
    // Post: returns ['data' => the present, well-typed fields, 'errors' => structural errors with paths
    //       relative to the preset]: required strings must be non-empty strings, optional strings non-empty
    //       strings or null, settings an object, sortOrder/settingsVersion integers, isDefault a boolean; a
    //       non-required string that is present is type-checked the same way
    public static function single(mixed $preset, array $required = self::REQUIRED_STRINGS, bool $requireSettings = true): array
    {
        if (!is_array($preset) || ($preset !== [] && array_is_list($preset))) {
            return ['data' => [], 'errors' => [ValidationOutcome::error('', PresetManager::E_INVALID_TYPE, 'A preset must be an object.')]];
        }

        $errors = [];
        $data = [];
        foreach (self::REQUIRED_STRINGS as $key) {
            $present = array_key_exists($key, $preset) && $preset[$key] !== null;
            if (!$present) {
                if (in_array($key, $required, true)) {
                    $errors[] = ValidationOutcome::error($key, PresetManager::E_REQUIRED, "'{$key}' must be a non-empty string.");
                }
                continue;
            }
            if (!is_string($preset[$key]) || trim($preset[$key]) === '') {
                $errors[] = ValidationOutcome::error($key, PresetManager::E_REQUIRED, "'{$key}' must be a non-empty string.");
            } else {
                $data[$key] = $preset[$key];
            }
        }

        if (!array_key_exists('settings', $preset) || $preset['settings'] === null) {
            if ($requireSettings) {
                $errors[] = ValidationOutcome::error('settings', PresetManager::E_REQUIRED, "'settings' must be an object.");
            }
        } elseif (!is_array($preset['settings']) || ($preset['settings'] !== [] && array_is_list($preset['settings']))) {
            $errors[] = ValidationOutcome::error('settings', PresetManager::E_INVALID_TYPE, "'settings' must be an object.");
        } else {
            $data['settings'] = $preset['settings'];
        }

        foreach (self::OPTIONAL_STRINGS as $key) {
            if (isset($preset[$key])) {
                if (is_string($preset[$key]) && $preset[$key] !== '') {
                    $data[$key] = $preset[$key];
                } else {
                    $errors[] = ValidationOutcome::error($key, PresetManager::E_INVALID_TYPE, "'{$key}' must be a non-empty string or null.");
                }
            }
        }
        foreach (self::OPTIONAL_INTS as $key) {
            if (isset($preset[$key])) {
                if (is_int($preset[$key])) {
                    $data[$key] = $preset[$key];
                } else {
                    $errors[] = ValidationOutcome::error($key, PresetManager::E_INVALID_TYPE, "'{$key}' must be an integer.");
                }
            }
        }
        foreach (self::OPTIONAL_BOOLS as $key) {
            if (isset($preset[$key])) {
                if (is_bool($preset[$key])) {
                    $data[$key] = $preset[$key];
                } else {
                    $errors[] = ValidationOutcome::error($key, PresetManager::E_INVALID_TYPE, "'{$key}' must be a boolean.");
                }
            }
        }

        return ['data' => $data, 'errors' => $errors];
    }
}
