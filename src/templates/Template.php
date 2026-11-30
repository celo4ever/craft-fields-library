<?php

namespace celo4ever\fieldslibrary\templates;

use celo4ever\fieldslibrary\controls\Registry;

/**
 * A page template (docs/specs/PAGE-TEMPLATES.md §4.1): an ordered list of Sections, each on a Section preset and holding
 * module blocks, each a component on one of its presets. It lives in Project Config at CONFIG_ROOT.<uid>, one map
 * Craft writes a file per template from. Its ids are the slots a linked page names (§4.6). It references presets by
 * uid only, so the delete guard counts it as a user of each (services\Usage).
 *
 * @internal
 */
final class Template
{
    public const CONFIG_ROOT = 'fieldsLibrary.templates';

    // Pre:  $sections is a list of {id, preset, modules: list of {id, component, preset}}, as TemplateValidator
    //       normalizes it
    // Post: the template holds them
    public function __construct(
        public readonly string $uid,
        public readonly string $handle,
        public readonly string $name,
        public readonly int $sortOrder,
        public readonly array $sections,
    ) {
    }

    // Pre:  $config is a template's Project Config payload as read back from Craft (keys sorted, empty lists dropped,
    //       so any key may be missing)
    // Post: returns the template, every Section and block in the normalized key order, a Section without blocks
    //       holding an empty list, missing scalars '' or 0
    public static function fromConfig(string $uid, array $config): self
    {
        $sections = [];
        foreach (is_array($config['sections'] ?? null) ? $config['sections'] : [] as $section) {
            $modules = [];
            foreach (is_array($section['modules'] ?? null) ? $section['modules'] : [] as $module) {
                $modules[] = ['id' => (string) ($module['id'] ?? ''), 'component' => (string) ($module['component'] ?? ''), 'preset' => (string) ($module['preset'] ?? '')];
            }
            $sections[] = ['id' => (string) ($section['id'] ?? ''), 'preset' => (string) ($section['preset'] ?? ''), 'modules' => $modules];
        }

        return new self($uid, (string) ($config['handle'] ?? ''), (string) ($config['name'] ?? ''), (int) ($config['sortOrder'] ?? 0), $sections);
    }

    // Pre:  none
    // Post: returns the Project Config payload {handle, name, sortOrder, sections}
    public function toConfig(): array
    {
        return ['handle' => $this->handle, 'name' => $this->name, 'sortOrder' => $this->sortOrder, 'sections' => $this->sections];
    }

    // Pre:  none
    // Post: returns 'fieldsLibrary.templates.<uid>'
    public function path(): string
    {
        return self::CONFIG_ROOT . '.' . $this->uid;
    }

    // Pre:  none
    // Post: returns the opaque version a write sends back as expectedVersion: the sha1 of the canonical JSON of
    //       toConfig(), so it survives a Project Config round trip and changes with every stored change
    public function version(): string
    {
        return sha1(Registry::canonicalJson($this->toConfig()));
    }

    // Pre:  none
    // Post: returns one {uid, path} per preset reference, in order: each Section's preset ('sections.<i>.preset'),
    //       then its blocks' ('sections.<i>.modules.<j>.preset')
    public function presetUids(): array
    {
        $uids = [];
        foreach ($this->sections as $i => $section) {
            $uids[] = ['uid' => $section['preset'], 'path' => "sections.{$i}.preset"];
            foreach ($section['modules'] as $j => $module) {
                $uids[] = ['uid' => $module['preset'], 'path' => "sections.{$i}.modules.{$j}.preset"];
            }
        }

        return $uids;
    }

    // Pre:  none
    // Post: returns {component, preset} of the slot $id: a Section's ('section' and its preset) or a block's; null when no
    //       slot has that id
    public function slot(string $id): ?array
    {
        foreach ($this->sections as $section) {
            if ($section['id'] === $id) {
                return ['component' => 'section', 'preset' => $section['preset']];
            }
            foreach ($section['modules'] as $module) {
                if ($module['id'] === $id) {
                    return ['component' => $module['component'], 'preset' => $module['preset']];
                }
            }
        }

        return null;
    }

    // Pre:  none
    // Post: returns the API payload: {uid, handle, name, sortOrder, sections, version}
    public function toArray(): array
    {
        return ['uid' => $this->uid] + $this->toConfig() + ['version' => $this->version()];
    }
}
