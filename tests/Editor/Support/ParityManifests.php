<?php

namespace celo4ever\fieldslibrary\tests\Editor\Support;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\ManifestLoader;

/**
 * The demo components the editor's parity fixtures (scripts/build-editor-fixtures-*.php) hold cases of where
 * no shipped component has what a rule reads: an item (P10), a node taking every settings field, a tabs
 * component (J6) and a styled node outside the modules and globals (P9). A case carries its demo manifest as
 * the API serves it, so the editor reads the same one.
 */
final class ParityManifests
{
    // Pre:  none
    // Post: returns a module whose list item 'card' holds a styled button, a title and 'badge', a text that
    //       takes a style preset, a background image and another tag, so one node holds every settings field
    public static function cards(Registry $registry): ComponentDefinition
    {
        return self::load($registry, 'demo-cards', 'Demo cards', 'modules', [
            ['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
                ['id' => 'card', 'label' => 'Card', 'tag' => 'div', 'item' => true, 'children' => [
                    ['use' => 'button', 'id' => 'button', 'label' => 'Button'],
                    ['id' => 'title', 'label' => 'Title', 'tag' => 'p'],
                    ['id' => 'badge', 'label' => 'Badge', 'tag' => 'h3', 'background' => true, 'styleRef' => ['button-style']],
                ]],
            ]],
        ]);
    }

    // Pre:  none
    // Post: returns a tabs module (editor.tabs), whose nodes may take the active looks
    public static function tabs(Registry $registry): ComponentDefinition
    {
        return self::load($registry, 'demo-tabs', 'Demo tabs', 'modules', [
            ['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
                ['id' => 'tab', 'label' => 'Tab', 'tag' => 'p'],
            ]],
        ], ['tabs' => true]);
    }

    // Pre:  none
    // Post: returns a section (category sections) with a styled button, a node that may take a style preset
    //       where the component hover is not allowed
    public static function band(Registry $registry): ComponentDefinition
    {
        return self::load($registry, 'demo-band', 'Demo band', 'sections', [
            ['id' => 'root', 'label' => 'Root', 'tag' => 'div', 'children' => [
                ['use' => 'button', 'id' => 'button', 'label' => 'Button'],
            ]],
        ]);
    }

    // Pre:  $nodes is the default variant's node tree; $editor the manifest's editor section, or null
    // Post: returns the loaded component; throws the loader's ManifestException for an invalid one
    private static function load(Registry $registry, string $handle, string $name, string $category, array $nodes, ?array $editor = null): ComponentDefinition
    {
        $manifest = [
            'handle' => $handle,
            'name' => $name,
            'category' => $category,
            'settingsVersion' => 1,
            'variants' => ['default' => ['label' => 'Default', 'nodes' => $nodes]],
        ];
        if ($editor !== null) {
            $manifest['editor'] = $editor;
        }

        return (new ManifestLoader())->fromArray($manifest, $registry);
    }
}
