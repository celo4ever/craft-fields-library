<?php

namespace celo4ever\fieldslibrary\packages\structure;

use craft\base\Field;
use craft\helpers\StringHelper;
use craft\validators\HandleValidator;
use celo4ever\fieldslibrary\figma\model\Modeler;
use celo4ever\fieldslibrary\figma\toolkit\Naming;
use celo4ever\fieldslibrary\manifest\ManifestLoader;

/**
 * The structure document, `structure.json` (docs/specs/STRUCTURE-MODE.md §4.1): the source of a component Structure mode
 * makes, from which its manifest, template, content model and starting preset are written. It is data only, read and
 * validated whole on every read and write, so what reaches a writer is known good. Pure.
 *
 * @internal
 */
final class StructureDocument
{
    public const SCHEMA = 'fields-library-structure@1';

    public const ENGINES = ['modules', 'sections'];

    // The palette (spec §4.2): each kind and the tags it takes, its default first; an image and a button take their
    // fragment's element, and a list its item's.
    public const KINDS = [
        'box' => ['div', 'section', 'article', 'header', 'footer', 'aside'],
        'title' => ['h2', 'h1', 'h3', 'h4', 'h5', 'h6', 'p'],
        'text' => ['p', 'span'],
        'longText' => ['p'],
        'richText' => ['div'],
        'inlineText' => ['p', 'span'],
        'image' => [],
        'button' => [],
        'list' => [],
    ];

    public const CODES = ['structure.schema', 'structure.field', 'structure.handle', 'structure.root', 'structure.kind', 'structure.tag', 'structure.id', 'structure.duplicate_id', 'structure.label', 'structure.depth', 'structure.size', 'structure.nested_list'];

    public const MAX_ELEMENTS = 120;

    public const MAX_DEPTH = 8;

    public const MAX_LABEL = 60;

    public const PREVIEW_MIN = 1;

    public const PREVIEW_MAX = 8;

    public const PREVIEW_DEFAULT = 3;

    // Craft's handles hold 64 characters: the longest derived from these, <entryType><Id> for a list's field and item
    // type, stays within it.
    public const MAX_HANDLE = 32;

    public const MAX_ID = 24;

    // One camelCase word: an element's id names its node, and a content element's its field's handle, so a dot (a
    // fragment's part) is not one.
    private const ID = '/^[a-z][a-zA-Z0-9]*$/D';

    // A name a person reads: letters, digits, spaces and basic punctuation, nothing that is markup or a template's. The
    // source is shared with the editor (StructureBoot), which builds the same expression with the u flag.
    public const LABEL_SOURCE = "^[\\p{L}\\p{N}][\\p{L}\\p{N} .,:;!?'’()&/+-]*$";

    private const LABEL = '~' . self::LABEL_SOURCE . '~uD';

    private const SENTENCES = [
        'structure.schema' => 'The structure document has another schema.',
        'structure.field' => 'A property is missing, unknown or of the wrong type.',
        'structure.handle' => 'The handle must be lowercase words joined by hyphens, 32 characters at most.',
        'structure.root' => 'The root of a component must be a box.',
        'structure.kind' => 'That element is not in the palette.',
        'structure.tag' => 'That element cannot take this tag.',
        'structure.id' => 'An element’s id must be one camelCase word of 24 characters at most that Craft does not reserve.',
        'structure.duplicate_id' => 'Two elements share an id.',
        'structure.label' => 'A name must be 1 to 60 letters, digits, spaces or basic punctuation.',
        'structure.depth' => 'Elements can nest eight levels deep at most.',
        'structure.size' => 'A component can hold 120 elements at most.',
        'structure.nested_list' => 'A list cannot hold another list.',
    ];

    // Pre:  none
    // Post: returns $document validated and in canonical form: its keys in the schema's order, a list's preview filled
    //       (PREVIEW_DEFAULT) and retired lists ([]) when left out; throws StructureException with the first rule it
    //       breaks and where
    public static function read(array $document): array
    {
        if (($document['schema'] ?? null) !== self::SCHEMA) {
            throw new StructureException('structure.schema', 'schema');
        }
        self::keys($document, ['schema', 'handle', 'name', 'engine', 'root'], ['retired'], '');
        if (!is_string($document['handle']) || strlen($document['handle']) > self::MAX_HANDLE || preg_match(ManifestLoader::HANDLE, $document['handle']) !== 1) {
            throw new StructureException('structure.handle', 'handle');
        }
        self::label($document['name'], 'name');
        if (!in_array($document['engine'], self::ENGINES, true)) {
            throw new StructureException('structure.field', 'engine');
        }
        if (!is_array($document['root']) || ($document['root']['kind'] ?? null) !== 'box') {
            throw new StructureException('structure.root', 'root');
        }
        $ids = [];
        $count = 0;
        $root = self::element($document['root'], 'root', 1, false, $ids, $count);

        return [
            'schema' => self::SCHEMA,
            'handle' => $document['handle'],
            'name' => $document['name'],
            'engine' => $document['engine'],
            'root' => $root,
            'retired' => self::retired($document['retired'] ?? [], $ids),
        ];
    }

    // Pre:  $taken are the ids already in the document
    // Post: returns a new element id from $label: its words in plain ASCII as one camelCase word, 'element' first when
    //       it would start with a digit or be empty, cut to MAX_ID; a handle Craft reserves renamed as the importer
    //       renames it (Modeler::RENAMES), else with 'Field' after it, cut to fit; then the next free number when it is
    //       taken, the id cut so the number fits
    public static function id(string $label, array $taken): string
    {
        $words = array_values(array_filter(preg_split('/[^A-Za-z0-9]+/', StringHelper::toAscii($label, 'en')) ?: [], static fn (string $word): bool => $word !== ''));
        $id = implode('', array_map(static fn (int $i, string $word): string => $i === 0 ? strtolower($word) : ucfirst(strtolower($word)), array_keys($words), $words));
        if ($id === '' || ctype_digit($id[0])) {
            $id = 'element' . ucfirst($id);
        }
        $id = substr($id, 0, self::MAX_ID);
        $id = Modeler::RENAMES[$id] ?? (self::reserved($id) ? substr($id, 0, self::MAX_ID - 5) . 'Field' : $id);
        $lower = array_map('strtolower', $taken);
        $base = $id;
        for ($n = 2; in_array(strtolower($id), $lower, true); $n++) {
            $id = substr($base, 0, self::MAX_ID - strlen((string) $n)) . $n;
        }

        return $id;
    }

    // Pre:  $code is one of CODES
    // Post: returns its sentence, the message a person reads (the plugin's translation catalogue holds each)
    public static function sentence(string $code): string
    {
        return self::SENTENCES[$code] ?? $code;
    }

    // Pre:  $document is read()'s
    // Post: returns every element in document order, the root first, each as {element, parent: its parent's id or
    //       null, list: the id of the list whose item holds it or null, depth: 1 for the root}
    public static function walk(array $document): array
    {
        $out = [];
        $visit = static function (array $element, ?string $parent, ?string $list, int $depth) use (&$visit, &$out): void {
            $out[] = ['element' => $element, 'parent' => $parent, 'list' => $list, 'depth' => $depth];
            if ($element['kind'] === 'list') {
                $visit($element['item'], $element['id'], $element['id'], $depth + 1);
            }
            foreach ($element['children'] ?? [] as $child) {
                $visit($child, $element['id'], $list, $depth + 1);
            }
        };
        $visit($document['root'], null, null, 1);

        return $out;
    }

    // Pre:  $element is at $path, at $depth (the root is 1); $inList when a list's item holds it; $ids the ids met so
    //       far, lowercase, as keys; $count the elements counted so far
    // Post: returns it in canonical form, its children read; throws StructureException at the first broken rule
    private static function element(mixed $element, string $path, int $depth, bool $inList, array &$ids, int &$count): array
    {
        if (!is_array($element)) {
            throw new StructureException('structure.field', $path);
        }
        $kind = $element['kind'] ?? null;
        if (!is_string($kind)) {
            throw new StructureException('structure.field', "{$path}.kind");
        }
        if (!array_key_exists($kind, self::KINDS)) {
            throw new StructureException('structure.kind', "{$path}.kind");
        }
        $isList = $kind === 'list';
        if ($isList && $inList) {
            throw new StructureException('structure.nested_list', $path);
        }
        if ($depth > self::MAX_DEPTH) {
            throw new StructureException('structure.depth', $path);
        }
        // Counted as it is met, so a huge document stops here instead of being read whole.
        if (++$count > self::MAX_ELEMENTS) {
            throw new StructureException('structure.size', $path);
        }
        $required = match ($kind) {
            'box' => ['id', 'kind', 'tag', 'label', 'children'],
            'image', 'button' => ['id', 'kind', 'label'],
            'list' => ['id', 'kind', 'label', 'item'],
            default => ['id', 'kind', 'tag', 'label'],
        };
        self::keys($element, $required, $isList ? ['preview'] : [], $path);
        $id = $element['id'];
        if (!is_string($id) || strlen($id) > self::MAX_ID || preg_match(self::ID, $id) !== 1 || ($kind !== 'box' && self::reserved($id))) {
            throw new StructureException('structure.id', "{$path}.id");
        }
        if (isset($ids[strtolower($id)])) {
            throw new StructureException('structure.duplicate_id', "{$path}.id");
        }
        $ids[strtolower($id)] = true;
        self::label($element['label'], "{$path}.label");
        $out = ['id' => $id, 'kind' => $kind];
        $tags = self::KINDS[$kind];
        if ($tags !== []) {
            if (!in_array($element['tag'], $tags, true)) {
                throw new StructureException('structure.tag', "{$path}.tag");
            }
            $out['tag'] = $element['tag'];
        }
        $out['label'] = $element['label'];
        if ($isList) {
            $preview = $element['preview'] ?? self::PREVIEW_DEFAULT;
            if (!is_int($preview) || $preview < self::PREVIEW_MIN || $preview > self::PREVIEW_MAX) {
                throw new StructureException('structure.field', "{$path}.preview");
            }
            $out['preview'] = $preview;
            if (!is_array($element['item']) || ($element['item']['kind'] ?? null) !== 'box') {
                throw new StructureException('structure.kind', "{$path}.item.kind");
            }
            $out['item'] = self::element($element['item'], "{$path}.item", $depth + 1, true, $ids, $count);
        }
        if ($kind === 'box') {
            if (!is_array($element['children']) || !array_is_list($element['children'])) {
                throw new StructureException('structure.field', "{$path}.children");
            }
            $out['children'] = [];
            foreach ($element['children'] as $i => $child) {
                $out['children'][] = self::element($child, "{$path}.children.{$i}", $depth + 1, $inList, $ids, $count);
            }
        }

        return $out;
    }

    // Pre:  $retired is the document's retired lists; $ids every id of its elements, lowercase, as keys
    // Post: returns them in canonical form; throws StructureException for a malformed entry, a bad id or one a live
    //       element takes
    private static function retired(mixed $retired, array $ids): array
    {
        if (!is_array($retired) || !array_is_list($retired)) {
            throw new StructureException('structure.field', 'retired');
        }
        if (count($retired) > self::MAX_ELEMENTS) {
            throw new StructureException('structure.size', 'retired');
        }
        $seen = $ids;
        $out = [];
        foreach ($retired as $i => $entry) {
            if (!is_array($entry)) {
                throw new StructureException('structure.field', "retired.{$i}");
            }
            self::keys($entry, ['prop'], [], "retired.{$i}");
            if (!is_string($entry['prop']) || strlen($entry['prop']) > self::MAX_ID || preg_match(self::ID, $entry['prop']) !== 1) {
                throw new StructureException('structure.id', "retired.{$i}.prop");
            }
            if (isset($seen[strtolower($entry['prop'])])) {
                throw new StructureException('structure.duplicate_id', "retired.{$i}.prop");
            }
            $seen[strtolower($entry['prop'])] = true;
            $out[] = ['prop' => $entry['prop']];
        }

        return $out;
    }

    // Pre:  $value is at $path
    // Post: throws StructureException unless it is a name: 1 to MAX_LABEL characters of LABEL
    private static function label(mixed $value, string $path): void
    {
        if (!is_string($value) || mb_strlen($value) > self::MAX_LABEL || preg_match(self::LABEL, $value) !== 1) {
            throw new StructureException('structure.label', $path);
        }
    }

    // Pre:  $object is at $path
    // Post: throws StructureException (structure.field) at the first required key it lacks or the first key neither
    //       required nor optional
    private static function keys(array $object, array $required, array $optional, string $path): void
    {
        $at = static fn (string $key): string => $path === '' ? $key : "{$path}.{$key}";
        foreach ($required as $key) {
            if (!array_key_exists($key, $object)) {
                throw new StructureException('structure.field', $at($key));
            }
        }
        foreach (array_keys($object) as $key) {
            if (!in_array($key, [...$required, ...$optional], true)) {
                throw new StructureException('structure.field', $at((string) $key));
            }
        }
    }

    // Pre:  none
    // Post: returns the handles Craft reserves for a field, lowercase, sorted and unique: the running Craft's and those a
    //       later Craft 5 reserves (Naming::RESERVED_SINCE_5_12_6), so an id given now stays valid when the site updates Craft
    public static function reservedHandles(): array
    {
        static $reserved = null;
        if ($reserved === null) {
            $reserved = array_values(array_unique(array_map('strtolower', array_merge(Field::RESERVED_HANDLES, HandleValidator::$baseReservedWords, Naming::RESERVED_SINCE_5_12_6))));
            sort($reserved);
        }

        return $reserved;
    }

    // Pre:  none
    // Post: returns whether Craft reserves $handle for a field, whatever its case
    private static function reserved(string $handle): bool
    {
        return in_array(strtolower($handle), self::reservedHandles(), true);
    }
}
