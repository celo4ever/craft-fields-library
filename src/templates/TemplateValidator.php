<?php

namespace celo4ever\fieldslibrary\templates;

use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetHandle;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\ValidationOutcome;

/**
 * A template's rules (docs/specs/PAGE-TEMPLATES.md §4.1), pure: a name and a handle no other template holds; Sections
 * on Section presets, each holding module blocks, each a component the modules engine renders on one of its own
 * presets; every id a uuid, once in the template, a missing one given. The error codes are the preset domain's
 * (PresetManager::E_*), at field paths ('sections.1.modules.0.preset').
 *
 * @internal
 */
final class TemplateValidator
{
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';

    // The engine of the blocks a Section holds (ComponentDefinition::craft()['engine']).
    private const MODULES = 'modules';

    // Pre:  $presetByUid(uid) returns the stored preset holding uid, or null; $engineOf(component) returns the
    //       component's engine ('' when it has none), or null when no component has that handle; $others are the
    //       stored templates; $uidFactory() returns a fresh uuid
    // Post: the validator is ready
    public function __construct(
        private readonly \Closure $presetByUid,
        private readonly \Closure $engineOf,
        private readonly array $others,
        private readonly \Closure $uidFactory,
    ) {
    }

    // Pre:  none
    // Post: returns invalid with every error of $body; else valid with {handle, name, sections} (and sortOrder when
    //       $body gives an int), each Section {id, preset, modules} and each block {id, component, preset}, other keys
    //       dropped and missing ids given. A handle taken by a template other than $body's uid is 'handle_taken'.
    //       Without $identity the name and the handle are not checked (a draft previewed before it is named)
    public function validate(mixed $body, bool $identity = true): ValidationOutcome
    {
        if (!is_array($body)) {
            return ValidationOutcome::invalid([ValidationOutcome::error('', PresetManager::E_INVALID_TYPE, 'The body must be an object with a template.')]);
        }
        $errors = [];
        // A template's uid is its Project Config key: anything but a uuid would write another path.
        if (isset($body['uid']) && $body['uid'] !== '' && (!is_string($body['uid']) || preg_match(self::UUID, $body['uid']) !== 1)) {
            $errors[] = ValidationOutcome::error('uid', PresetManager::E_INVALID, 'A template\'s uid must be a uuid.');
        }
        $name = trim((string) ($body['name'] ?? ''));
        $handle = (string) ($body['handle'] ?? '');
        if ($identity) {
            if ($name === '') {
                $errors[] = ValidationOutcome::error('name', PresetManager::E_REQUIRED, 'A name is required.');
            }
            $errors = [...$errors, ...PresetHandle::errors($handle)];
            $uid = is_string($body['uid'] ?? null) ? $body['uid'] : '';
            foreach ($this->others as $other) {
                if ($other->handle === $handle && $other->uid !== $uid) {
                    $errors[] = ValidationOutcome::error('handle', PresetManager::E_UNIQUE, "The template “{$other->name}” already has the handle “{$handle}”.");
                }
            }
        }

        $ids = [];
        $sections = [];
        $list = $body['sections'] ?? [];
        if (!is_array($list) || !array_is_list($list)) {
            $errors[] = ValidationOutcome::error('sections', PresetManager::E_INVALID_TYPE, 'The Sections must be a list.');
            $list = [];
        }
        foreach ($list as $i => $section) {
            $at = "sections.{$i}";
            $section = is_array($section) ? $section : [];
            $id = $this->id($section['id'] ?? null, $at, $ids, $errors);
            $preset = $this->preset($section['preset'] ?? null, "{$at}.preset", $errors);
            if ($preset !== null && $preset->component !== 'section') {
                $errors[] = ValidationOutcome::error("{$at}.preset", PresetManager::E_INVALID, "The preset “{$preset->name}” is a {$preset->component} preset, not a Section preset.");
            }
            $modules = [];
            $blocks = $section['modules'] ?? [];
            if (!is_array($blocks) || !array_is_list($blocks)) {
                $errors[] = ValidationOutcome::error("{$at}.modules", PresetManager::E_INVALID_TYPE, 'A Section\'s blocks must be a list.');
                $blocks = [];
            }
            foreach ($blocks as $j => $module) {
                $modules[] = $this->module(is_array($module) ? $module : [], "{$at}.modules.{$j}", $ids, $errors);
            }
            $sections[] = ['id' => $id, 'preset' => (string) ($section['preset'] ?? ''), 'modules' => $modules];
        }

        if ($errors !== []) {
            return ValidationOutcome::invalid($errors);
        }
        $normalized = ['handle' => $handle, 'name' => $name, 'sections' => $sections];
        if (is_int($body['sortOrder'] ?? null)) {
            $normalized['sortOrder'] = $body['sortOrder'];
        }

        return ValidationOutcome::valid($normalized);
    }

    // Pre:  $at is the block's path; $ids holds the ids seen so far
    // Post: returns the block normalized {id, component, preset}, adding to $errors an unknown component, a component
    //       that is no module, and a preset that is missing or of another component
    private function module(array $module, string $at, array &$ids, array &$errors): array
    {
        $id = $this->id($module['id'] ?? null, $at, $ids, $errors);
        $component = (string) ($module['component'] ?? '');
        $engine = $component === '' ? null : ($this->engineOf)($component);
        if ($engine === null) {
            $errors[] = ValidationOutcome::error("{$at}.component", PresetManager::E_UNKNOWN_COMPONENT, $component === '' ? 'A block needs a component.' : "There is no component “{$component}”.");
        } elseif ($engine !== self::MODULES) {
            $errors[] = ValidationOutcome::error("{$at}.component", PresetManager::E_INVALID, "“{$component}” is no module: a Section holds modules only.");
        }
        $preset = $this->preset($module['preset'] ?? null, "{$at}.preset", $errors);
        if ($preset !== null && $engine !== null && $preset->component !== $component) {
            $errors[] = ValidationOutcome::error("{$at}.preset", PresetManager::E_INVALID, "The preset “{$preset->name}” is a {$preset->component} preset, not a {$component} preset.");
        }

        return ['id' => $id, 'component' => $component, 'preset' => (string) ($module['preset'] ?? '')];
    }

    // Pre:  $at is the slot's path; $ids holds the ids seen so far
    // Post: returns $value when it is a uuid seen nowhere else in the template, else adds an error and returns it as
    //       given; a missing id is a fresh one. Every id returned is added to $ids
    private function id(mixed $value, string $at, array &$ids, array &$errors): string
    {
        if ($value === null || $value === '') {
            $value = ($this->uidFactory)();
        } elseif (!is_string($value) || preg_match(self::UUID, $value) !== 1) {
            $errors[] = ValidationOutcome::error("{$at}.id", PresetManager::E_INVALID, 'A slot\'s id must be a uuid.');

            return is_string($value) ? $value : '';
        }
        $key = strtolower($value);
        if (isset($ids[$key])) {
            $errors[] = ValidationOutcome::error("{$at}.id", PresetManager::E_DUPLICATE, 'Another slot of the template has this id.');
        }
        $ids[$key] = true;

        return $value;
    }

    // Pre:  $at is the preset reference's path
    // Post: returns the stored preset $value names; null after adding 'required' for none and 'not_found' for a uid
    //       no preset holds
    private function preset(mixed $value, string $at, array &$errors): ?Preset
    {
        if (!is_string($value) || $value === '') {
            $errors[] = ValidationOutcome::error($at, PresetManager::E_REQUIRED, 'A preset is required.');

            return null;
        }
        $preset = ($this->presetByUid)($value);
        if ($preset === null) {
            $errors[] = ValidationOutcome::error($at, PresetManager::E_NOT_FOUND, "There is no preset {$value}.");
        }

        return $preset;
    }
}
