<?php

namespace celo4ever\fieldslibrary\packages\structure;

use celo4ever\fieldslibrary\figma\build\PhpArray;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\packages\Scaffold;

/**
 * A structure package's manifest (docs/specs/STRUCTURE-MODE.md §4.2, §4.3): the block's binding as components/create
 * makes it, a prop per content element, the element tree as the variant's nodes, each node starting on the palette's
 * look (its 'initial', which a new preset and a node added to stored presets both take). component.php is the manifest
 * written as data by PhpArray, under a fixed comment. Pure.
 *
 * @internal
 */
final class ManifestWriter
{
    // The palette's starting looks, from values every Brand has; the root follows the layout contract (LAYOUT.md).
    private const LOOKS = [
        'root' => ['containerDisplay' => 'flex', 'flexDirection' => 'column', 'gap' => 'lg', 'paddingX' => 'section', 'maxWidth' => 'section', 'centerX' => 'auto'],
        'box' => ['containerDisplay' => 'flex', 'flexDirection' => 'column', 'gap' => 'md'],
        'item' => ['containerDisplay' => 'flex', 'flexDirection' => 'column', 'gap' => 'sm'],
        'list' => ['containerDisplay' => 'grid', 'gridCols' => ['base' => '1', 'md' => '3'], 'gap' => 'lg'],
        'title' => ['textStyle' => 'h2', 'textColor' => 'ink'],
        'text' => ['textStyle' => 'body-md', 'textColor' => 'ink-body'],
        'image' => ['imageWidth' => 'full'],
    ];

    // A box is a container whatever its tag, so every box takes the div's controls (the registry has no header or aside
    // profile, and a section's would differ).
    private const BOX_PROFILE = 'tag:div';

    // The kinds whose element shows a text, and the prop type each reads.
    private const TEXT_PROPS = ['title' => 'richText', 'inlineText' => 'richText', 'richText' => 'richText', 'text' => 'text', 'longText' => 'text'];

    // Pre:  $document is StructureDocument::read()'s
    // Post: returns the manifest as data: handle, name, category (the engine), cpIcon, settingsVersion, craft, heading
    //       (the first title outside a list; left out without one), props, samples (one per image; left out without
    //       one), the default variant's nodes and the editor's repeat over the first list
    public static function manifest(array $document): array
    {
        $entryType = Scaffold::entryType($document['handle']);
        $walked = StructureDocument::walk($document);
        $manifest = [
            'handle' => $document['handle'],
            'name' => $document['name'],
            'category' => $document['engine'],
            'cpIcon' => ComponentDefinition::CATEGORY_ICONS[$document['engine']] ?? ComponentDefinition::CATEGORY_ICONS['modules'],
            'settingsVersion' => 1,
            'craft' => ['entryType' => $entryType, 'engine' => $document['engine'], 'presetField' => "{$entryType}Preset", 'global' => null],
        ];
        foreach ($walked as $at) {
            if ($at['element']['kind'] === 'title' && $at['list'] === null) {
                $manifest['heading'] = $at['element']['id'];
                break;
            }
        }
        $manifest['props'] = self::props($document, $walked);
        $samples = [];
        foreach ($walked as $at) {
            if ($at['element']['kind'] === 'image') {
                $samples[$at['element']['id']] = ['label' => $at['element']['label']];
            }
        }
        if ($samples !== []) {
            $manifest['samples'] = $samples;
        }
        $manifest['variants'] = ['default' => ['label' => 'Default', 'nodes' => [self::node($document['root'], true)]]];
        $first = null;
        foreach ($walked as $at) {
            if ($at['element']['kind'] === 'list') {
                $first = $at['element'];
                break;
            }
        }
        $manifest['editor'] = ['previewStates' => [], 'repeat' => $first === null ? null : ['prop' => $first['id'], 'default' => $first['preview'], 'min' => StructureDocument::PREVIEW_MIN, 'max' => StructureDocument::PREVIEW_MAX]];

        return $manifest;
    }

    // Pre:  as manifest()
    // Post: returns component.php: a fixed comment naming the handle (PhpArray::inert()), then the manifest as data
    public static function source(array $document): string
    {
        $handle = PhpArray::inert($document['handle']);

        return "<?php\n\n// {$handle}: generated from structure.json by Structure mode (docs/specs/STRUCTURE-MODE.md). Change it in the\n"
            . "// preset editor's Structure mode, never by hand: every Apply writes it again.\n"
            . 'return ' . PhpArray::export(self::manifest($document)) . ";\n";
    }

    // Pre:  $handle is a structure document's handle; $id a list's or its item's id
    // Post: returns the handle of the list's Matrix field, or of its item's entry type: the block's entry type and the
    //       id, as a package names them (key-figures: keyFiguresFigures, keyFiguresFigure)
    public static function listHandle(string $handle, string $id): string
    {
        return Scaffold::entryType($handle) . ucfirst($id);
    }

    // Pre:  $document is read()'s; $walked its walk()
    // Post: returns the props in document order: a content element's under its id, a list's element's under
    //       '<list>.<id>' with no placeholder (the list's objects hold it), an image's animation under '<id>Animation'
    private static function props(array $document, array $walked): array
    {
        $props = [];
        foreach ($walked as $at) {
            $element = $at['element'];
            $id = $element['id'];
            $label = $element['label'];
            $inList = $at['list'] !== null;
            $key = $inList ? "{$at['list']}.{$id}" : $id;
            switch ($element['kind']) {
                case 'box':
                    break;
                case 'list':
                    $props[$id] = ['type' => 'blocks', 'label' => $label, 'source' => self::listHandle($document['handle'], $id), 'placeholder' => array_fill(0, $element['preview'], self::itemPlaceholder($walked, $id))];
                    break;
                case 'button':
                    $props[$key] = ['use' => 'button', 'source' => $id, 'label' => $label] + ($inList ? [] : ['placeholder' => ['label' => $label, 'url' => '#']]);
                    break;
                case 'image':
                    $props[$key] = ['type' => 'asset', 'label' => $label, 'source' => $id] + ($inList ? [] : ['placeholder' => ['picture' => 1]]) + ['sample' => $id];
                    $props["{$key}Animation"] = ['type' => 'animation', 'label' => "{$label} animation", 'source' => "{$id}Animation"];
                    break;
                default:
                    $props[$key] = ['type' => self::TEXT_PROPS[$element['kind']], 'label' => $label, 'source' => $id] + ($inList ? [] : ['placeholder' => $label]);
            }
        }

        return $props;
    }

    // Pre:  $walked is a document's walk(); $list a list's id
    // Post: returns one item of the list's placeholder: each content element of its item under its id, a text its
    //       label, a button {label, url}, an image a stand-in picture
    private static function itemPlaceholder(array $walked, string $list): array
    {
        $item = [];
        foreach ($walked as $at) {
            if ($at['list'] !== $list) {
                continue;
            }
            $element = $at['element'];
            $item += match ($element['kind']) {
                'box', 'list' => [],
                'button' => [$element['id'] => ['label' => $element['label'], 'url' => '#']],
                'image' => [$element['id'] => ['picture' => 1]],
                default => [$element['id'] => $element['label']],
            };
        }

        return $item;
    }

    // Pre:  $element is a read() element; $root for the document's root
    // Post: returns its manifest node: a box its children, a list its container holding its item (marked item), an
    //       image and a button their fragment's use, each with its starting look
    private static function node(array $element, bool $root = false): array
    {
        $id = $element['id'];
        $label = $element['label'];
        $initial = static fn (string $look): array => ['initial' => ['style' => self::LOOKS[$look]]];

        return match ($element['kind']) {
            'box' => ['id' => $id, 'label' => $label, 'tag' => $element['tag'], 'profile' => self::BOX_PROFILE] + $initial($root ? 'root' : 'box') + ['children' => array_map(static fn (array $child): array => self::node($child), $element['children'])],
            'list' => ['id' => $id, 'label' => $label, 'tag' => 'div'] + $initial('list') + ['children' => [self::item($element['item'])]],
            'image' => ['use' => 'image', 'id' => $id, 'label' => $label, 'sample' => $id, 'video' => true, 'animation' => true] + $initial('image'),
            'button' => ['use' => 'button', 'id' => $id, 'label' => $label],
            'title' => ['id' => $id, 'label' => $label, 'tag' => $element['tag']] + $initial('title'),
            default => ['id' => $id, 'label' => $label, 'tag' => $element['tag']] + $initial('text'),
        };
    }

    // Pre:  $item is a list's item box
    // Post: returns its node, marked item, so it may take a look of its own while hovered (P10)
    private static function item(array $item): array
    {
        return ['id' => $item['id'], 'label' => $item['label'], 'tag' => $item['tag'], 'profile' => self::BOX_PROFILE, 'item' => true] + ['initial' => ['style' => self::LOOKS['item']]]
            + ['children' => array_map(static fn (array $child): array => self::node($child), $item['children'])];
    }
}
