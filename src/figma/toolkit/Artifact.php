<?php

namespace celo4ever\fieldslibrary\figma\toolkit;

/**
 * The files the importer's modules hand each other (docs/figma/CONTRACTS.md): one JSON document per
 * artifact, tagged with its schema ('figma-snapshot@1', …) under the key 'schema'. Maps are written with
 * sorted keys and lists in their order, so two runs over the same input write the same bytes and a diff
 * between runs shows only what changed. A module holds a document as PHP arrays, where an empty map and an empty
 * list are both []: MAPS declares each schema's map-typed fields, so an empty one is written {} (CONTRACTS §1).
 *
 * @internal
 */
final class Artifact
{
    private const FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;

    // Schema => the paths of its map-typed fields, as regular expressions over a field's path: its keys from the
    // document's root joined by '/', a list's index as its number (#: \d+). A field whose map is keyed by data (node
    // ids, breakpoints, handles) is declared here; a record (fixed keys) never is empty, and a value whose type is
    // its own (a placeholder, a decision's measure, an issue's data values) is not declared. A snapshot's trees
    // are Figma's REST nodes, decoded as arrays and kept as they are: their empty objects stay [], so a pulled
    // snapshot keeps its identity (hash()).
    public const MAPS = [
        'figma-snapshot@1' => ['root/(properties|definitions)', 'variants/\d+/properties', '(styles|components|componentSets|fills|itemHovers)'],
        'figma-structure@1' => [
            'source/(images|hoverImages|tabImages(/[^/]+)?|itemHoverImages(/[^/]+)?)', 'versions', 'properties', 'style/properties',
            'nodes/\d+/(figmaId|size|layout|text|paint|position|modes(/[^/]+)?|flip|references|order|rotation|icons|look|scrolled)',
            // A list's items, and the items of the lists inside them, keyed by the template's node ids.
            'nodes/\d+/list/items/\d+(/lists/[^/]+/\d+)*/(figmaId|content|boxes(/[^/]+)?|texts(/[^/]+)?|looks(/[^/]+)?|lists|links)',
            'issues/\d+/data',
        ],
        'figma-styles@1' => ['nodes', 'nodes/[^/]+/(style|stateRefs)', 'presets', 'presets/[^/]+/(properties|versions|nodes)', 'presets/[^/]+/nodes/[^/]+/(style|stateRefs)', 'issues/\d+/data'],
        'figma-content@1' => [
            // The props, a list prop's sub-props, and each item object of a list's placeholder (an inner list's
            // objects inside each outer one), keyed by prop keys.
            'props', 'props/[^/]+(/items/[^/]+)*/items', 'props/[^/]+(/items/[^/]+)*/placeholder/\d+(/[^/]+/\d+)*',
            'issues/\d+/data',
        ],
        'figma-lock@1' => ['source/(images|hoverImages|tabImages(/[^/]+)?|itemHoverImages(/[^/]+)?)', 'nodes(/[^/]+)?', 'lists', 'lists/[^/]+/\d+', 'presets(/[^/]+)?', 'since'],
        'figma-map@1' => ['components', 'versions'],
        'figma-verify@1' => ['widths', 'images', 'hoverImages', 'tabImages(/[^/]+)?', 'itemHoverImages(/[^/]+)?', 'presets', 'presets/[^/]+/images'],
    ];

    // Pre:  $data is JSON-encodable
    // Post: returns $data as pretty JSON with every map's keys sorted (lists keep their order) and a trailing
    //       newline; an empty array at a map-typed path of its schema (MAPS) is written {}, any other empty array []
    public static function encode(array $data): string
    {
        return json_encode(self::sorted($data, self::maps((string) ($data['schema'] ?? ''))), self::FLAGS) . "\n";
    }

    // Pre:  none
    // Post: returns the decoded document when it is a map whose 'schema' is $schema; throws
    //       \InvalidArgumentException naming the problem otherwise
    public static function decode(string $json, string $schema): array
    {
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || ($data['schema'] ?? null) !== $schema) {
            $found = is_array($data) ? json_encode($data['schema'] ?? null) : gettype($data);
            throw new \InvalidArgumentException("Expected a {$schema} document, found schema {$found}.");
        }

        return $data;
    }

    // Pre:  the directory of $path can be created
    // Post: $path holds encode($data), its directory created when missing
    public static function write(string $path, array $data): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create {$dir}.");
        }
        file_put_contents($path, self::encode($data));
    }

    // Pre:  none
    // Post: returns decode() of the file at $path; throws \InvalidArgumentException when it is missing
    public static function read(string $path, string $schema): array
    {
        if (!is_file($path)) {
            throw new \InvalidArgumentException("Missing {$schema} document {$path}.");
        }

        return self::decode((string) file_get_contents($path), $schema);
    }

    // Pre:  none
    // Post: returns the sha1 of encode($data), the identity of a document's content
    public static function hash(array $data): string
    {
        return sha1(self::encode($data));
    }

    // Pre:  $maps is maps()' pattern of the document's schema, or null; $path is $value's path (MAPS' form)
    // Post: returns $value with every map's keys sorted recursively and lists in their order; an empty array at a
    //       path $maps matches becomes a stdClass, which encodes as {}
    private static function sorted(mixed $value, ?string $maps, string $path = ''): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if ($value === []) {
            return $maps !== null && preg_match($maps, $path) === 1 ? new \stdClass() : [];
        }
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        $out = [];
        foreach ($value as $key => $item) {
            $out[$key] = self::sorted($item, $maps, ($path === '' ? '' : "{$path}/") . str_replace('/', '%2F', (string) $key));
        }

        return $out;
    }

    // Pre:  none
    // Post: returns one regular expression of the map-typed paths MAPS declares for $schema, or null for a schema
    //       it declares none of
    private static function maps(string $schema): ?string
    {
        static $compiled = [];

        return $compiled[$schema] ??= isset(self::MAPS[$schema]) ? '#^(?:' . implode('|', self::MAPS[$schema]) . ')$#D' : null;
    }
}
