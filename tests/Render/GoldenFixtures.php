<?php

namespace celo4ever\fieldslibrary\tests\Render;

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\manifest\SubProps;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\render\resolvers\EntriesResolver;
use celo4ever\fieldslibrary\tests\Render\Support\FakeAsset;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use Twig\Markup;

/**
 * The site-mode content of the render goldens (tests/Render/GoldenTest.php), built from each component's
 * manifest: every prop's source path holds the prop's preview placeholder (the variant's override first) as
 * Craft-shaped content, so a site golden shows the same text as its preview golden, read through the real
 * site path (renderBlock, renderGlobal, or the testimonials → card item call).
 * - text, color and custom props keep the placeholder value; richText becomes a <p>; a link becomes a
 *   LinkData stand-in (a plain string is the label of a '#' link, as in the preview);
 * - asset props take their placeholder image (a declared picture becomes the fixed /uploads/golden/picture-<n>.jpg,
 *   as a site has a real asset where the preview draws the plugin's picture), else a fixed /uploads/golden/ image
 *   when they declare a sample; a contentBackground is switched on with such an image;
 * - lists take their placeholder items, as many as the editor repeat default for the repeat prop; an
 *   'entries' resolver list is served by an EntriesResolver over those items;
 * - list items also carry the item fields of the components they reference (testimonials → card), which
 *   re-resolve the same item.
 * Element ids are fixed: BLOCK_ID for the block (or the global set holding the component's preset), the
 * items from BLOCK_ID + 1 in build order, the other global sets from GLOBAL_SET_ID.
 */
final class GoldenFixtures
{
    public const BLOCK_ID = 100;
    public const GLOBAL_SET_ID = 900;
    public const ENTRIES_SECTION = 'golden';
    public const ASSET_WIDTH = 1200;
    public const ASSET_HEIGHT = 800;

    private const GLOBAL_PREFIX = '@global:';

    private int $nextId = self::BLOCK_ID + 1;

    /** @var array<string, \ArrayObject> global set handle => its field tree */
    private array $globals = [];

    /** @var array<string, list<FakeElement>> resolver name => the items it returns */
    private array $resolved = [];

    // Pre:  $definition is a component of $library
    // Post: a builder for $definition's content
    private function __construct(private readonly ComponentLibrary $library, private readonly ComponentDefinition $definition)
    {
    }

    // Pre:  $preset is a stored preset of a component of $library
    // Post: returns null when the component renders on the site only inside other components' markup
    //       through style references (no entry type, no global and no component references it:
    //       button-style, link-style); else ['options' => RenderHarness::make() options (globals,
    //       listResolvers), 'render' => fn(RenderEngine): string, the site render of $preset over that content]
    public static function site(ComponentLibrary $library, Preset $preset): ?array
    {
        $definition = $library->get($preset->component);
        if ($definition === null) {
            return null;
        }
        $builder = new self($library, $definition);
        $craft = $definition->craft();

        if ($craft['entryType'] !== null) {
            $fields = $builder->fields(array_keys(self::topLevel($definition->props())), '', null, $preset->variant);
            $fields[$craft['presetField']] = $preset->uid;
            $block = self::element(self::BLOCK_ID, $craft['entryType'], $fields);
            $render = static fn (RenderEngine $engine): string => (string) $engine->renderBlock($block);
        } elseif ($craft['global'] !== null) {
            $builder->fields(array_keys(self::topLevel($definition->props())), '', null, $preset->variant);
            [$set, $field] = explode('.', $craft['global'], 2);
            $builder->globalTree($set)[$field] = $preset->uid;
            $component = $definition->handle();
            $render = static fn (RenderEngine $engine): string => (string) $engine->renderGlobal($component);
        } elseif ($builder->isReferenced()) {
            $list = self::firstList($definition->props());
            if ($list === null) {
                return null;
            }
            $item = $builder->item($list, SubProps::itemPlaceholders($list, $definition->props())[0] ?? [], null, $definition->props(), false);
            $component = $definition->handle();
            $render = static fn (RenderEngine $engine): string => (string) $engine->renderPreset($component, $preset, ['mode' => RenderEngine::MODE_SITE, 'item' => $item]);
        } else {
            return null;
        }

        $globals = [];
        $setId = self::GLOBAL_SET_ID;
        $own = $craft['global'] === null ? null : explode('.', $craft['global'], 2)[0];
        foreach ($builder->globals as $handle => $tree) {
            $globals[$handle] = self::element($handle === $own ? self::BLOCK_ID : $setId++, null, $tree->getArrayCopy());
        }
        $resolvers = [];
        foreach ($builder->resolved as $name => $items) {
            $resolvers[$name] = new EntriesResolver(static fn (string $section, int $limit, array $with): array => array_slice($items, 0, $limit));
        }

        return ['options' => ['globals' => $globals, 'listResolvers' => $resolvers], 'render' => $render];
    }

    // Pre:  $keys are keys of $props (top-level when $listKey is '', else children of list $listKey);
    //       $object is the item's placeholder object (null for the block); $variant the rendered variant (null
    //       for an item); $props are the built component's own props when null
    // Post: returns the element fields (field handle => value, ContentBlocks as nested \ArrayObject trees)
    //       that hold every key's content at its source path; '@global:' sources go to the global trees
    private function fields(array $keys, string $listKey, mixed $object, ?string $variant, ?array $props = null): array
    {
        $own = $props === null;
        $props ??= $this->definition->props();
        $overrides = $variant === null ? [] : $this->definition->editorFor($variant)['placeholders'];
        $repeat = $variant === null ? null : $this->definition->editorFor($variant)['repeat'];
        $tree = new \ArrayObject();
        foreach ($keys as $key) {
            $prop = $props[$key];
            if (!is_string($prop['source'])) {
                continue;
            }
            $local = $listKey === '' ? $key : substr($key, strlen($listKey) + 1);
            if ($object === null) {
                $raw = array_key_exists($key, $overrides) ? $overrides[$key] : $prop['placeholder'];
                $objects = SubProps::isList($prop) ? (is_array($raw) && array_is_list($raw) ? $raw : SubProps::itemPlaceholders($key, $props)) : [];
            } else {
                [$found, $raw] = SubProps::lookup($object, $local);
                $raw = $found ? $raw : $prop['placeholder'];
                $objects = $found && is_array($raw) && array_is_list($raw) ? $raw : [];
            }
            $count = $repeat !== null && $repeat['prop'] === $key ? (int) $repeat['default'] : count($objects);
            $value = $this->value($key, $props, $raw, $objects, $count, $own && $object === null);

            $source = $prop['source'];
            if (str_starts_with($source, self::GLOBAL_PREFIX)) {
                $path = explode('.', substr($source, strlen(self::GLOBAL_PREFIX)));
                self::put($this->globalTree((string) array_shift($path)), $path, $value);
            } elseif ($prop['resolver'] !== null) {
                $this->resolved[$prop['resolver']] = $value;
                self::put($tree, explode('.', $source), self::ENTRIES_SECTION);
                $tree[EntriesResolver::MODE_FIELD] = false;
            } else {
                self::put($tree, explode('.', $source), $value);
            }
        }

        return $tree->getArrayCopy();
    }

    // Pre:  $key is a prop of $props; $raw its placeholder value; $objects its list item objects; $count
    //       the list length to build; $withRefs is true for the built component's own top-level props
    // Post: returns the site content of the prop: a scalar, Markup, FakeLink, FakeQuery, a background
    //       \ArrayObject, or (for a resolver list) the list of item elements
    private function value(string $key, array $props, mixed $raw, array $objects, int $count, bool $withRefs): mixed
    {
        $prop = $props[$key];
        $objects = self::cycle($objects, $count);

        return match ($prop['type']) {
            'text', 'color' => is_scalar($raw) && !is_bool($raw) ? (string) $raw : null,
            'richText' => is_string($raw) && trim($raw) !== '' ? new Markup('<p>' . htmlspecialchars($raw, ENT_QUOTES) . '</p>', 'UTF-8') : null,
            'link' => self::link($raw),
            'links' => new FakeQuery(array_map(fn (mixed $link): FakeElement => self::element($this->nextId++, null, [$props["{$key}.link"]['source'] ?? 'fl_link' => self::link($link)]), $objects)),
            'asset' => new FakeQuery(array_values(array_filter([self::asset($raw) ?? ($prop['sample'] !== null ? $this->golden($key) : null)]))),
            'assets' => new FakeQuery($objects !== []
                ? array_values(array_filter(array_map(static fn (mixed $object): ?FakeAsset => self::asset($object), $objects)))
                : ($prop['sample'] !== null ? array_map(fn (int $i): FakeAsset => $this->golden("{$key}.{$i}"), range(1, max(1, $count))) : [])),
            'blocks', 'entries' => $this->items($key, $props, $objects, $prop['resolver'] !== null, $withRefs),
            'contentBackground' => new \ArrayObject(['fl_image_video' => new FakeQuery([$this->golden($key)])]),
            'form' => is_string($raw) ? $raw : null,
            default => $raw,
        };
    }

    // Pre:  $key is a 'blocks' or 'entries' list of $props; $objects its item objects
    // Post: returns the list's items as a FakeQuery of elements (a plain list for a resolver list)
    private function items(string $key, array $props, array $objects, bool $resolver, bool $withRefs): FakeQuery|array
    {
        $items = array_map(fn (mixed $object): FakeElement => $this->item($key, $object, null, $props, $withRefs), $objects);

        return $resolver ? $items : new FakeQuery($items);
    }

    // Pre:  $listKey is a list prop of $props; $object one of its item objects
    // Post: returns the item element holding the list's sub-props and, when $withRefs, the item sub-props of
    //       every component the built component references; its type handle comes from a 'type.handle'
    //       source, else it is $type
    private function item(string $listKey, mixed $object, ?string $type, array $props, bool $withRefs): FakeElement
    {
        $fields = $this->fields(SubProps::children($listKey, $props), $listKey, $object, null, $props);
        foreach ($withRefs ? $this->definition->refs() : [] as $ref) {
            $other = $this->library->get($ref['component']);
            $otherList = $other === null ? null : self::firstList($other->props());
            if ($otherList !== null) {
                $fields = $this->fields(SubProps::children($otherList, $other->props()), $otherList, $object, null, $other->props()) + $fields;
            }
        }
        $typeTree = $fields['type'] ?? null;
        if ($typeTree instanceof \ArrayObject) {
            $type = is_string($typeTree['handle'] ?? null) ? $typeTree['handle'] : $type;
            unset($fields['type']);
        }

        return self::element($this->nextId++, $type, $fields);
    }

    // Pre:  none
    // Post: returns true if another component's refs name this component
    private function isReferenced(): bool
    {
        foreach ($this->library->all() as $other) {
            foreach ($other->refs() as $ref) {
                if ($ref['component'] === $this->definition->handle()) {
                    return true;
                }
            }
        }

        return false;
    }

    // Pre:  none
    // Post: returns the field tree of global set $handle, created empty on first use
    private function globalTree(string $handle): \ArrayObject
    {
        return $this->globals[$handle] ??= new \ArrayObject();
    }

    // Pre:  $name identifies the image within the component
    // Post: returns the fixed golden image of the component's $name
    private function golden(string $name): FakeAsset
    {
        return new FakeAsset('/uploads/golden/' . $this->definition->handle() . '-' . str_replace('.', '-', $name) . '.jpg', null, null, self::ASSET_WIDTH, self::ASSET_HEIGHT);
    }

    // Pre:  $props are a component's props
    // Post: returns the props that are not sub-props of a list
    private static function topLevel(array $props): array
    {
        return array_filter($props, static fn (string $key): bool => SubProps::listParent($key, $props) === null, ARRAY_FILTER_USE_KEY);
    }

    // Pre:  $props are a component's props
    // Post: returns the key of the first top-level 'blocks' or 'entries' list, or null
    private static function firstList(array $props): ?string
    {
        foreach (self::topLevel($props) as $key => $prop) {
            if (in_array($prop['type'], ['blocks', 'entries'], true)) {
                return (string) $key;
            }
        }

        return null;
    }

    // Pre:  $objects is a list
    // Post: returns $objects cycled (or cut) to $count items; [] when $objects is empty
    private static function cycle(array $objects, int $count): array
    {
        if ($objects === []) {
            return [];
        }
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = $objects[$i % count($objects)];
        }

        return $out;
    }

    // Pre:  $raw is a link placeholder: ['label', 'url', 'target'?] or a label string
    // Post: returns its LinkData stand-in, or null for anything else
    private static function link(mixed $raw): ?FakeLink
    {
        if (is_string($raw) && $raw !== '') {
            return new FakeLink('#', $raw);
        }
        if (!is_array($raw) || !is_string($raw['label'] ?? null)) {
            return null;
        }
        $url = is_string($raw['url'] ?? null) && $raw['url'] !== '' ? $raw['url'] : '#';

        return new FakeLink($url, $raw['label'], is_string($raw['target'] ?? null) ? $raw['target'] : null);
    }

    // Pre:  $raw is an image placeholder: a URL string, ['url', 'alt'?, 'width'?, 'height'?] or ['picture', 'alt'?]
    // Post: returns its asset stand-in (a picture's the fixed golden image of its number), or null when it has neither
    private static function asset(mixed $raw): ?FakeAsset
    {
        if (is_string($raw) && $raw !== '') {
            return new FakeAsset($raw);
        }
        if (is_array($raw) && is_int($raw['picture'] ?? null)) {
            return new FakeAsset("/uploads/golden/picture-{$raw['picture']}.jpg", is_string($raw['alt'] ?? null) ? $raw['alt'] : null, null, self::ASSET_WIDTH, self::ASSET_HEIGHT);
        }
        if (!is_array($raw) || !is_string($raw['url'] ?? null) || $raw['url'] === '') {
            return null;
        }

        return new FakeAsset(
            $raw['url'],
            is_string($raw['alt'] ?? null) ? $raw['alt'] : null,
            null,
            is_int($raw['width'] ?? null) ? $raw['width'] : null,
            is_int($raw['height'] ?? null) ? $raw['height'] : null,
        );
    }

    // Pre:  $path is a non-empty list of field handles
    // Post: $tree holds $value at $path, intermediate ContentBlocks created as \ArrayObject trees
    private static function put(\ArrayObject $tree, array $path, mixed $value): void
    {
        $last = (string) array_pop($path);
        $node = $tree;
        foreach ($path as $segment) {
            if (!(($node[$segment] ?? null) instanceof \ArrayObject)) {
                $node[$segment] = new \ArrayObject();
            }
            $node = $node[$segment];
        }
        $node[$last] = $value;
    }

    // Pre:  $fields maps field handle => value, nested \ArrayObject trees for ContentBlocks
    // Post: returns the element, every nested tree an id-less FakeElement
    private static function element(?int $id, ?string $type, array $fields): FakeElement
    {
        foreach ($fields as $handle => $value) {
            if ($value instanceof \ArrayObject) {
                $fields[$handle] = self::element(null, null, $value->getArrayCopy());
            }
        }

        return new FakeElement($id, $type, $fields);
    }
}
