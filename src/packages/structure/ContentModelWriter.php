<?php

namespace celo4ever\fieldslibrary\packages\structure;

use celo4ever\fieldslibrary\packages\PackageModel;
use celo4ever\fieldslibrary\packages\Scaffold;

/**
 * A structure package's content model, content-model.json (`content-model@1`, docs/specs/STRUCTURE-MODE.md §4.3): the
 * block's entry type and PresetField, an instance of the kit's field per content element, and a Matrix field and item
 * entry type per list, named as a package names them. Uids are left to PackageModel::complete(). Pure.
 *
 * @internal
 */
final class ContentModelWriter
{
    // Each content kind and the kit's field its element's content takes (PackageModel::KIT).
    public const KITS = ['title' => 'inlineText', 'inlineText' => 'inlineText', 'text' => 'text', 'longText' => 'longText', 'richText' => 'richText', 'image' => 'image', 'button' => 'link'];

    // Pre:  $document is StructureDocument::read()'s
    // Post: returns the content model: the engine, group «Custom», entry type, PresetField, fields (the Title tag first
    //       when the block has a heading, then each element outside a list in document order, a list as its Matrix
    //       field), lists (left out without one) and retired (left out when empty)
    public static function model(array $document): array
    {
        $entryType = Scaffold::entryType($document['handle']);
        $walked = StructureDocument::walk($document);
        $fields = [];
        $lists = [];
        if (isset(ManifestWriter::manifest($document)['heading'])) {
            $fields[] = self::field('headingTag', PackageModel::KIT['headingTag'], 'Title tag');
        }
        foreach ($walked as $at) {
            $element = $at['element'];
            if ($at['list'] !== null || $element['kind'] === 'box') {
                continue;
            }
            if ($element['kind'] === 'list') {
                $field = ManifestWriter::listHandle($document['handle'], $element['id']);
                $fields[] = ['kit' => PackageModel::LIST, 'field' => $field, 'label' => $element['label']];
                $lists[] = [
                    'prop' => $element['id'],
                    'field' => ['handle' => $field, 'name' => "{$document['name']} · {$element['label']}"],
                    'entryType' => ['handle' => ManifestWriter::listHandle($document['handle'], $element['item']['id']), 'name' => "{$document['name']} · {$element['item']['label']}"],
                    'fields' => self::contentFields(array_values(array_filter($walked, static fn (array $item): bool => $item['list'] === $element['id']))),
                ];
                continue;
            }
            $fields = [...$fields, ...self::contentFields([$at])];
        }
        $model = [
            'schema' => PackageModel::SCHEMA,
            'engine' => $document['engine'],
            'group' => Scaffold::GROUP,
            'entryType' => ['handle' => $entryType, 'name' => $document['name']],
            'presetField' => ['handle' => "{$entryType}Preset", 'name' => "{$document['name']} Style"],
            'fields' => $fields,
        ];
        if ($lists !== []) {
            $model['lists'] = $lists;
        }
        if ($document['retired'] !== []) {
            $model['retired'] = $document['retired'];
        }

        return $model;
    }

    // Pre:  $walked are walk() entries
    // Post: returns the field of each content element among them, an image's animation right after it
    private static function contentFields(array $walked): array
    {
        $fields = [];
        foreach ($walked as $at) {
            $element = $at['element'];
            $kit = self::KITS[$element['kind']] ?? null;
            if ($kit === null) {
                continue;
            }
            $fields[] = self::field($kit, PackageModel::KIT[$kit], $element['label'], $element['id']);
            if ($element['kind'] === 'image') {
                $fields[] = self::field('animation', PackageModel::KIT['animation'], "{$element['label']} animation", "{$element['id']}Animation");
            }
        }

        return $fields;
    }

    // Pre:  $kit is a PackageModel::KIT key and $field its field
    // Post: returns the field spec {kit, field, handle, label}, its handle the field's own when none is given
    private static function field(string $kit, string $field, string $label, ?string $handle = null): array
    {
        return ['kit' => $kit, 'field' => $field, 'handle' => $handle ?? $field, 'label' => $label];
    }
}
