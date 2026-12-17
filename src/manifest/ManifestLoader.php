<?php

namespace celo4ever\fieldslibrary\manifest;

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\InvalidValueException;
use celo4ever\fieldslibrary\controls\Normalizer;
use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\manifest\fragments\BackgroundVideoFragment;
use celo4ever\fieldslibrary\manifest\fragments\ButtonFragment;
use celo4ever\fieldslibrary\manifest\fragments\CarouselControlsFragment;
use celo4ever\fieldslibrary\manifest\fragments\FormFragment;
use celo4ever\fieldslibrary\manifest\fragments\HeadingFragment;
use celo4ever\fieldslibrary\manifest\fragments\ImageFragment;
use celo4ever\fieldslibrary\manifest\fragments\LinksFragment;
use celo4ever\fieldslibrary\manifest\fragments\MarqueeControlFragment;
use celo4ever\fieldslibrary\manifest\fragments\VideoFragment;

// Reads a component manifest (docs/specs/P2-CONTRACTS.md §1), expands its fragments, fills in defaults,
// validates it against the control registry and computes every node's allowed groups. Pure PHP: Pest
// runs it on the host and services\Components wraps it for Craft.
//
// Allowed groups of a node (§1.1): the base is its 'controls' list when that list is explicit, else its
// profile ('tag:<tag>' unless 'profile' says otherwise); '+g' / '-g' adjustments then apply in order
// ('+' appends a group the base lacks, '-' removes one it has, both no-ops otherwise), and the result keeps
// only registry groups, in base order. A group marked '?' ('?textStyle', '+?textStyle') is one only some
// registries have, as the Figma text styles exist only while the Brand has Figma foundations (J3): it is left
// out where the registry lacks it, as the profiles leave it out, instead of failing as an unknown group.
// The registry's universal groups (P8: visibility) are appended to every node that allows any group, and after its own
// groups the focus ring's (Registry::FOCUS_RING_GROUPS) to every node a visitor can focus (WCAG 2.4.7), and the box
// shadow too where that ring has two tones, whose band it draws: a node whose initial ring is a media ring
// (Registry::MEDIA_RING_NAMES) and a style's root (Registry::STYLE_ROOTS), which draws one over an image.
//
// Fragment-declared toggles join the component's toggles unless the manifest declares that name itself,
// in which case the manifest's definition wins; the first fragment declaration wins among fragments.
//
// Owners (P8, docs/specs/P8-VISIBILITY.md): every toggle, option and ref belongs to the nodes its 'node' names
// (one id or a list, each in at least one variant), by default the root nodes of the variants; the editor
// offers it only while one of them is selected. A node shows or hides through its own visibility group;
// 'hidden' marks the nodes a new preset starts hidden, and 'initial' gives the style values and extra tokens a
// new preset starts with on a node (ComponentDefinition::initialSettings()), the look a template would
// otherwise draw itself; its groups must be the node's, and its 'focusRing' ('outside' or 'inside', or 'media' or
// 'media-inside' on a control over a photo, a video or a scene) the focus ring of a node a visitor can focus, from
// Registry::focusRing(), so every manifest states the same ring once. 'item' marks
// a node that hovers as one, a list's item or a card (P10): the nodes inside it may use the item hover, and the
// renderer gives it system.itemGroup when they do. 'focusable' marks a node its template or runtime puts in the tab
// order by a tabindex (a tab panel, a scroll area), which takes the focus look and the ring's groups as a button does. 'display' declares the layout its template always draws it with
// (a containerDisplay value: the button fragment's inline flex row, P13), which the editor reads as the node's own
// containerDisplay while its settings leave it unset, so the controls that layout takes (the gap) show; a template
// that only makes a node flex for itself declares nothing, and offers none of them (P11).
/** @internal */
final class ManifestLoader
{
    public const DEFAULT_FRAGMENTS = [HeadingFragment::class, ButtonFragment::class, ImageFragment::class, LinksFragment::class, FormFragment::class, VideoFragment::class, BackgroundVideoFragment::class, CarouselControlsFragment::class, MarqueeControlFragment::class];

    public const CATEGORIES = ['modules', 'sections', 'globals', 'styles'];

    public const ENGINES = ['modules', 'sections'];

    public const PROP_TYPES = ['text', 'richText', 'link', 'links', 'asset', 'assets', 'entries', 'blocks', 'contentBackground', 'color', 'custom', 'form', 'embed', 'address', 'date', 'animation'];

    // Sample kinds: an asset the preview shows in an asset or background prop, or the form a form prop previews.
    public const SAMPLE_ASSET = 'asset';

    public const SAMPLE_FORM = 'form';

    public const SAMPLE_KINDS = [self::SAMPLE_ASSET, self::SAMPLE_FORM];

    public const VIEWPORTS = ['mobile', 'desktop'];

    // Component handles and variant names: kebab-case.
    public const HANDLE = '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D';

    // Node ids and prop keys; a dot separates a fragment use id from the fragment's local id.
    public const NODE_ID = '/^[a-z][a-zA-Z0-9]*(\.[a-z][a-zA-Z0-9]*)*$/D';

    // Toggle, option, ref, sample, resolver and preview-state names.
    public const NAME = '/^[a-z][a-zA-Z0-9]*$/D';

    public const TAG = '/^[a-z][a-z0-9]*$/D';

    // A dot path from the block entry, or '@global:<globalSetHandle>.<fieldHandle>[.<subField>...]'.
    public const SOURCE = '/^(?:@global:[A-Za-z][A-Za-z0-9_]*\.)?[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*$/D';

    // Craft entry type and field handles.
    public const CRAFT_HANDLE = '/^[A-Za-z_][A-Za-z0-9_]*$/D';

    // craft.global: '<globalSetHandle>.<fieldHandle>'.
    public const GLOBAL_FIELD = '/^[A-Za-z_][A-Za-z0-9_]*\.[A-Za-z_][A-Za-z0-9_]*$/D';

    private const TOP_KEYS = ['handle', 'name', 'description', 'category', 'icon', 'cpIcon', 'settingsVersion', 'craft', 'props', 'toggles', 'options', 'refs', 'samples', 'variants', 'editor', 'heading'];

    private const REQUIRED_TOP_KEYS = ['handle', 'name', 'category', 'settingsVersion', 'variants'];

    private const CRAFT_KEYS = ['entryType', 'engine', 'presetField', 'global'];

    private const NODE_KEYS = ['id', 'label', 'tag', 'profile', 'controls', 'hidden', 'initial', 'background', 'item', 'field', 'focusable', 'media', 'styleRef', 'defaultStyle', 'sample', 'viewport', 'display', 'children'];

    private const INITIAL_KEYS = ['style', 'extra', 'focusRing'];

    private const PROP_KEYS = ['type', 'label', 'source', 'placeholder', 'sample', 'resolver', 'node'];

    private const TOGGLE_KEYS = ['label', 'default', 'section', 'node'];

    private const OPTION_KEYS = ['label', 'values', 'default', 'section', 'node', 'custom', 'visibleWhen'];

    // What an option may take beside its values: 'svg', an icon drawing of its own (StyleIcons::custom()).
    public const OPTION_CUSTOM = ['svg'];

    private const REF_KEYS = ['label', 'component', 'overridableBy', 'node'];

    private const VARIANT_KEYS = ['label', 'nodes', 'blocks', 'layer', 'icon', 'cpIcon'];

    // A declared Twig block's name (P3-CONTRACTS §1): camelCase.
    private const BLOCK_NAME = '/^[a-z][a-zA-Z0-9]*$/D';

    private const EDITOR_KEYS = ['previewStates', 'repeat', 'variants', 'serverNodes', 'tabs', 'active', 'states'];

    private const EDITOR_VARIANT_KEYS = ['repeat', 'placeholders'];

    private const PREVIEW_STATE_KEYS = ['key', 'label', 'reveals', 'states'];

    private const PREVIEW_STATE_REQUIRED = ['key', 'label'];

    private const REPEAT_KEYS = ['prop', 'default', 'min', 'max'];

    /** @var array<string, class-string<Fragment>> fragment name => class */
    private array $fragments = [];

    private Registry $registry;

    /** @var list<array{path: string, code: string, message: string}> errors of the load in progress */
    private array $errors = [];

    /** the id of the root node of the style the load in progress is (Registry::STYLE_ROOTS), else null */
    private ?string $styleRoot = null;

    /** @var array<string, array{spec: mixed, path: string}> toggles declared by fragments, first wins */
    private array $fragmentToggles = [];

    /** @var list<string> server nodes declared by fragments (Fragment::expand()'s 'serverNodes') */
    private array $fragmentServerNodes = [];

    /** @var list<mixed> preview states declared by fragments (Fragment::expand()'s 'previewStates'), checked as the manifest's */
    private array $fragmentPreviewStates = [];

    /** @var array<string, list<string>> runtime state => node ids declared by fragments (Fragment::expand()'s 'states') */
    private array $fragmentStates = [];

    // Pre:  $fragments lists extra Fragment class names; one whose name() equals a built-in replaces it
    // Post: the loader expands DEFAULT_FRAGMENTS plus $fragments; throws \InvalidArgumentException for a
    //       class that does not implement Fragment
    public function __construct(array $fragments = [])
    {
        foreach ([...self::DEFAULT_FRAGMENTS, ...$fragments] as $class) {
            if (!is_string($class) || !is_subclass_of($class, Fragment::class)) {
                throw new \InvalidArgumentException('Not a ' . Fragment::class . ': ' . var_export($class, true));
            }
            $this->fragments[$class::name()] = $class;
        }
    }

    // Pre:  none
    // Post: returns fragment name => class for every fragment this loader expands
    public function fragments(): array
    {
        return $this->fragments;
    }

    // Pre:  $dir is a component directory; its basename is the component handle
    // Post: returns the definition built from $dir/component.php; throws ManifestException (code
    //       load_failed when the file is missing or returns no array, handle_mismatch when 'handle' is
    //       not the directory name, any other code for an invalid manifest)
    public function load(string $dir, Registry $registry): ComponentDefinition
    {
        $dir = rtrim($dir, '/');
        $file = $dir . '/component.php';
        if (!is_file($file)) {
            throw new ManifestException([['path' => 'component.php', 'code' => 'load_failed', 'message' => "No component.php in {$dir}."]]);
        }
        $data = (static fn (string $path): mixed => require $path)($file);
        if (!is_array($data)) {
            throw new ManifestException([['path' => 'component.php', 'code' => 'load_failed', 'message' => "{$file} must return an array."]]);
        }

        return $this->build($data, $registry, $dir, basename($dir));
    }

    // Pre:  $manifest is a manifest array as a component.php would return it
    // Post: as load(), without the file and directory checks; $dir is only recorded on the definition
    public function fromArray(array $manifest, Registry $registry, ?string $dir = null): ComponentDefinition
    {
        return $this->build($manifest, $registry, $dir, null);
    }

    // Pre:  $expectedHandle is the directory name when loading from disk
    // Post: returns the definition of $m; throws ManifestException with every error found
    private function build(array $m, Registry $registry, ?string $dir, ?string $expectedHandle): ComponentDefinition
    {
        $this->registry = $registry;
        $this->errors = [];
        $this->fragmentToggles = [];
        $this->fragmentServerNodes = [];
        $this->fragmentPreviewStates = [];
        $this->fragmentStates = [];

        $this->checkKeys($m, self::TOP_KEYS, '', self::REQUIRED_TOP_KEYS);
        $handle = $this->string($m['handle'] ?? null, 'handle', self::HANDLE, 'invalid_id');
        $this->styleRoot = Registry::STYLE_ROOTS[(string) $handle] ?? null;
        if ($handle !== null && $expectedHandle !== null && $handle !== $expectedHandle) {
            $this->error('handle', 'handle_mismatch', "Handle '{$handle}' must equal its directory name '{$expectedHandle}'.");
        }
        $name = $this->string($m['name'] ?? null, 'name');
        $description = $this->string($m['description'] ?? null, 'description', nullable: true);
        $category = $this->enum($m['category'] ?? null, 'category', self::CATEGORIES);
        $icon = $this->string($m['icon'] ?? $handle ?? 'component', 'icon');
        $cpIcon = $this->iconName($m['cpIcon'] ?? null, 'cpIcon');
        $settingsVersion = $m['settingsVersion'] ?? null;
        if (!is_int($settingsVersion) || $settingsVersion < 1) {
            $this->error('settingsVersion', 'invalid_type', 'Expected an integer >= 1.');
        }

        $craft = $this->craft($m['craft'] ?? [], 'craft');
        $samples = $this->samples($m['samples'] ?? [], 'samples');
        $toggles = $this->toggles($m['toggles'] ?? [], 'toggles');
        $options = $this->options($m['options'] ?? [], 'options');
        $this->checkOptionConditions($options, $toggles);

        $expanded = $this->expandVariants($m['variants'] ?? null, 'variants');
        foreach ($this->fragmentToggles as $toggleName => $declared) {
            if (!array_key_exists($toggleName, $toggles)) {
                $toggle = $this->toggle($declared['spec'], $declared['path']);
                if ($toggle !== null) {
                    $toggles[$toggleName] = $toggle;
                }
            }
        }
        $variants = [];
        foreach ($expanded as $variant => [$label, $wrappers, $blocks, $layer, $variantIcon, $variantCpIcon]) {
            $ids = [];
            $variants[$variant] = ['label' => $label, 'nodes' => $this->nodes($wrappers, $samples, $ids), 'blocks' => $blocks, 'layer' => $layer, 'icon' => $variantIcon, 'cpIcon' => $variantCpIcon];
        }

        $props = $this->props($m['props'] ?? [], 'props', $samples);
        $this->checkPropNodes($props, $variants);
        $refs = $this->refs($m['refs'] ?? [], 'refs', $props);
        $toggles = $this->resolveOwners($toggles, 'toggles', $variants);
        $options = $this->resolveOwners($options, 'options', $variants);
        $refs = $this->resolveOwners($refs, 'refs', $variants);
        $editor = $this->editor($m['editor'] ?? [], 'editor', $props, $variants);
        $heading = $this->heading($m['heading'] ?? null, 'heading', $variants);

        if ($this->errors !== []) {
            throw new ManifestException($this->errors, $handle);
        }

        return new ComponentDefinition([
            'handle' => $handle,
            'name' => $name,
            'description' => $description,
            'category' => $category,
            'icon' => $icon,
            'cpIcon' => $cpIcon,
            'settingsVersion' => $settingsVersion,
            'craft' => $craft,
            'props' => $props,
            'toggles' => $toggles,
            'options' => $options,
            'refs' => $refs,
            'samples' => $samples,
            'variants' => $variants,
            'editor' => $editor,
            'heading' => $heading,
        ], $dir);
    }

    // Pre:  $variants are the normalized variants
    // Post: returns the main heading's node id (P12), or null when none is given; records an error unless it
    //       names, in some variant, a text whose tag a block may choose (ComponentDefinition::choosableText())
    private function heading(mixed $spec, string $path, array $variants): ?string
    {
        if ($spec === null) {
            return null;
        }
        $id = $this->string($spec, $path, self::NODE_ID, 'invalid_id');
        if ($id === null) {
            return null;
        }
        // Pre:  $nodes is a normalized node list
        // Post: returns whether it holds, at any depth, node $id as a text that may take another tag
        $found = static function (array $nodes) use (&$found, $id): bool {
            foreach ($nodes as $node) {
                if ($node['id'] === $id) {
                    return ComponentDefinition::choosableText($node['tag'], array_column($node['children'], 'tag'));
                }
                if ($found($node['children'])) {
                    return true;
                }
            }

            return false;
        };
        foreach ($variants as $variant) {
            if ($found($variant['nodes'])) {
                return $id;
            }
        }
        $this->error($path, 'invalid_heading', "Heading '{$id}' names no text whose tag can be chosen (" . implode(', ', ComponentDefinition::TEXT_TAGS) . ', with no child node).');

        return null;
    }

    // Pre:  none
    // Post: returns the normalized craft map (every CRAFT_KEYS key, null when unset); records errors
    private function craft(mixed $spec, string $path): array
    {
        $craft = array_fill_keys(self::CRAFT_KEYS, null);
        if (!$this->isMap($spec, $path)) {
            return $craft;
        }
        $this->checkKeys($spec, self::CRAFT_KEYS, $path);
        $craft['entryType'] = $this->string($spec['entryType'] ?? null, "{$path}.entryType", self::CRAFT_HANDLE, 'invalid_value', true);
        $craft['engine'] = $this->enum($spec['engine'] ?? null, "{$path}.engine", self::ENGINES, true);
        $craft['presetField'] = $this->string($spec['presetField'] ?? null, "{$path}.presetField", self::CRAFT_HANDLE, 'invalid_value', true);
        $craft['global'] = $this->string($spec['global'] ?? null, "{$path}.global", self::GLOBAL_FIELD, 'invalid_value', true);

        return $craft;
    }

    // Pre:  none
    // Post: returns name => ['label', 'kind'] for every valid sample, its kind SAMPLE_ASSET unless it says another of
    //       SAMPLE_KINDS; records errors
    private function samples(mixed $spec, string $path): array
    {
        $samples = [];
        foreach ($this->namedMap($spec, $path) as $name => $sample) {
            $at = "{$path}.{$name}";
            if ($this->isMap($sample, $at)) {
                $this->checkKeys($sample, ['label', 'kind'], $at, ['label']);
                $samples[$name] = [
                    'label' => $this->string($sample['label'] ?? null, "{$at}.label"),
                    'kind' => $this->enum($sample['kind'] ?? self::SAMPLE_ASSET, "{$at}.kind", self::SAMPLE_KINDS) ?? self::SAMPLE_ASSET,
                ];
            }
        }

        return $samples;
    }

    // Pre:  none
    // Post: returns name => normalized toggle for every valid toggle; records errors
    private function toggles(mixed $spec, string $path): array
    {
        $toggles = [];
        foreach ($this->namedMap($spec, $path) as $name => $toggle) {
            $normalized = $this->toggle($toggle, "{$path}.{$name}");
            if ($normalized !== null) {
                $toggles[$name] = $normalized;
            }
        }

        return $toggles;
    }

    // Pre:  none
    // Post: returns ['label', 'default' (bool, default true), 'section' (registry section id, default
    //       'default'), 'node' (owner ids as given, null for the variant roots; resolveOwners() resolves
    //       it)] or null if $spec is not a map; records errors
    private function toggle(mixed $spec, string $path): ?array
    {
        if (!$this->isMap($spec, $path)) {
            return null;
        }
        $this->checkKeys($spec, self::TOGGLE_KEYS, $path, ['label']);
        $default = $spec['default'] ?? true;
        if (!is_bool($default)) {
            $this->error("{$path}.default", 'invalid_type', 'Expected a boolean.');
        }

        return [
            'label' => $this->string($spec['label'] ?? null, "{$path}.label"),
            'default' => $default === true,
            'section' => $this->section($spec['section'] ?? 'default', "{$path}.section"),
            'node' => $this->owners($spec['node'] ?? null, "{$path}.node"),
        ];
    }

    // Pre:  none
    // Post: returns null for null, else the owner node ids of $spec (one id or a non-empty list of distinct
    //       ids matching NODE_ID); records errors
    private function owners(mixed $spec, string $path): ?array
    {
        if ($spec === null) {
            return null;
        }
        $ids = is_string($spec) ? [$spec] : $spec;
        if (!is_array($ids) || !array_is_list($ids) || $ids === []) {
            $this->error($path, 'invalid_type', 'Expected a node id or a non-empty list of node ids.');

            return null;
        }
        $owners = [];
        foreach ($ids as $i => $id) {
            $id = $this->string($id, is_string($spec) ? $path : "{$path}[{$i}]", self::NODE_ID, 'invalid_id');
            if ($id !== null && in_array($id, $owners, true)) {
                $this->error("{$path}[{$i}]", 'invalid_value', "Duplicate node '{$id}'.");
            } elseif ($id !== null) {
                $owners[] = $id;
            }
        }

        return $owners;
    }

    // Pre:  $entries are normalized toggles, options or refs (their 'node' from owners()) found at $path;
    //       $variants are the normalized variants
    // Post: returns $entries with every 'node' a list of owner ids: the given ids, each of a node of some
    //       variant, or for null the root node ids of every variant (distinct, in variant order); records an
    //       unknown_node error for an id no variant has
    private function resolveOwners(array $entries, string $path, array $variants): array
    {
        $roots = [];
        foreach ($variants as $variant) {
            foreach ($variant['nodes'] as $root) {
                $roots[$root['id']] = true;
            }
        }
        $all = self::nodeIds($variants);
        foreach ($entries as $name => $entry) {
            if ($entry['node'] === null) {
                $entries[$name]['node'] = array_map('strval', array_keys($roots));
                continue;
            }
            foreach ($entry['node'] as $id) {
                if (!isset($all[$id])) {
                    $this->error("{$path}.{$name}.node", 'unknown_node', "No variant has a node '{$id}'.");
                }
            }
        }

        return $entries;
    }

    // Pre:  $props are the normalized props; $variants the normalized variants
    // Post: records an unknown_node error for each id a manifest's own prop's 'node' names that no variant has, and
    //       for each id a fragment's prop names outside its use's namespace (the prop key's first segment). A fragment's
    //       prop names the node its fragment draws, which a use may leave out of every variant: then nothing draws
    //       the prop, so it is never read
    private function checkPropNodes(array $props, array $variants): void
    {
        $all = self::nodeIds($variants);
        foreach ($props as $key => $prop) {
            $use = explode('.', (string) $key)[0];
            foreach ($prop['node'] ?? [] as $id) {
                $known = $prop['fragment'] !== null ? $id === $use || str_starts_with($id, "{$use}.") : isset($all[$id]);
                if (!$known) {
                    $this->error("props.{$key}.node", 'unknown_node', "No variant has a node '{$id}'.");
                }
            }
        }
    }

    // Pre:  $variants are the normalized variants
    // Post: returns node id => true for every node of every variant
    private static function nodeIds(array $variants): array
    {
        $all = [];
        foreach ($variants as $variant) {
            $stack = $variant['nodes'];
            while ($stack !== []) {
                $node = array_pop($stack);
                $all[$node['id']] = true;
                array_push($stack, ...$node['children']);
            }
        }

        return $all;
    }

    // Pre:  none
    // Post: returns name => ['label', 'values' => list<['value', 'label']>, 'default' (a value, default the
    //       first), 'section' (default 'default'), 'node' (as toggle()), and 'custom' when the option declares one
    //       (OPTION_CUSTOM: what it takes beside its values)] for every valid option; records errors
    private function options(mixed $spec, string $path): array
    {
        $options = [];
        foreach ($this->namedMap($spec, $path) as $name => $option) {
            $at = "{$path}.{$name}";
            if (!$this->isMap($option, $at)) {
                continue;
            }
            $this->checkKeys($option, self::OPTION_KEYS, $at, ['label', 'values']);
            $values = [];
            $list = $option['values'] ?? null;
            if (!is_array($list) || !array_is_list($list) || $list === []) {
                $this->error("{$at}.values", 'invalid_type', 'Expected a non-empty list of values.');
                $list = [];
            }
            foreach ($list as $i => $entry) {
                $entryPath = "{$at}.values[{$i}]";
                if (!$this->isMap($entry, $entryPath)) {
                    continue;
                }
                $this->checkKeys($entry, ['value', 'label'], $entryPath, ['value', 'label']);
                $value = $this->string($entry['value'] ?? null, "{$entryPath}.value");
                if ($value !== null && in_array($value, array_column($values, 'value'), true)) {
                    $this->error("{$entryPath}.value", 'invalid_value', "Duplicate option value '{$value}'.");
                }
                $values[] = ['value' => $value, 'label' => $this->string($entry['label'] ?? null, "{$entryPath}.label")];
            }
            $default = $option['default'] ?? ($values[0]['value'] ?? null);
            if ($values !== [] && !in_array($default, array_column($values, 'value'), true)) {
                $this->error("{$at}.default", 'invalid_value', 'The default must be one of the option values.');
            }
            $options[$name] = [
                'label' => $this->string($option['label'] ?? null, "{$at}.label"),
                'values' => $values,
                'default' => $default,
                'section' => $this->section($option['section'] ?? 'default', "{$at}.section"),
                'node' => $this->owners($option['node'] ?? null, "{$at}.node"),
            ];
            if (array_key_exists('visibleWhen', $option)) {
                $options[$name]['visibleWhen'] = $option['visibleWhen'];
            }
            if (array_key_exists('custom', $option)) {
                if (!in_array($option['custom'], self::OPTION_CUSTOM, true)) {
                    $this->error("{$at}.custom", 'invalid_value', 'Expected one of: ' . implode(', ', self::OPTION_CUSTOM) . '.');
                } else {
                    $options[$name]['custom'] = $option['custom'];
                }
            }
        }

        return $options;
    }

    // Pre:  $options and $toggles are the component's normalized options and toggles
    // Post: records an error for each option whose 'visibleWhen' is not one map {option|toggle: {name: [values]}} naming
    //       another option with values of its own, or a toggle with true and false (2026-11-28: a setting that only acts
    //       with another's value, such as a popup's delay with Opens «After a delay», shows only then)
    private function checkOptionConditions(array $options, array $toggles): void
    {
        foreach ($options as $name => $option) {
            if (!array_key_exists('visibleWhen', $option)) {
                continue;
            }
            $at = "options.{$name}.visibleWhen";
            $rule = $option['visibleWhen'];
            $kind = is_array($rule) && count($rule) === 1 ? (string) array_key_first($rule) : null;
            if (!in_array($kind, ['option', 'toggle'], true) || !is_array($rule[$kind]) || $rule[$kind] === [] || array_is_list($rule[$kind])) {
                $this->error($at, 'invalid_type', 'Expected one map {option|toggle: {name: [values]}}.');
                continue;
            }
            foreach ($rule[$kind] as $other => $values) {
                $known = $kind === 'option'
                    ? (isset($options[$other]) && $other !== $name ? array_column($options[$other]['values'], 'value') : null)
                    : (isset($toggles[$other]) ? [true, false] : null);
                if ($known === null) {
                    $this->error("{$at}.{$kind}.{$other}", 'unknown_' . $kind, "No other {$kind} named '{$other}'.");
                } elseif (!is_array($values) || !array_is_list($values) || $values === [] || array_diff(array_map('json_encode', $values), array_map('json_encode', $known)) !== []) {
                    $this->error("{$at}.{$kind}.{$other}", 'invalid_value', 'Expected a non-empty list of ' . ($kind === 'option' ? "{$other}'s values." : 'true or false.'));
                }
            }
        }
    }

    // Pre:  $props are the normalized props
    // Post: returns name => ['label', 'component', 'overridableBy', 'node' (as toggle())] for every valid
    //       ref; records errors
    private function refs(mixed $spec, string $path, array $props): array
    {
        $refs = [];
        foreach ($this->namedMap($spec, $path) as $name => $ref) {
            $at = "{$path}.{$name}";
            if (!$this->isMap($ref, $at)) {
                continue;
            }
            $this->checkKeys($ref, self::REF_KEYS, $at, ['label', 'component']);
            $overridableBy = $this->string($ref['overridableBy'] ?? null, "{$at}.overridableBy", self::NODE_ID, 'invalid_value', true);
            if ($overridableBy !== null && !array_key_exists($overridableBy, $props)) {
                $this->error("{$at}.overridableBy", 'unknown_prop', "No prop '{$overridableBy}'.");
            }
            $refs[$name] = [
                'label' => $this->string($ref['label'] ?? null, "{$at}.label"),
                'component' => $this->string($ref['component'] ?? null, "{$at}.component", self::HANDLE),
                'overridableBy' => $overridableBy,
                'node' => $this->owners($ref['node'] ?? null, "{$at}.node"),
            ];
        }

        return $refs;
    }

    // Pre:  none
    // Post: returns variant => [label, wrappers from expandNodes(), blocks, layer, icon, cpIcon] in manifest order, layer
    //       true for a variant drawn on a layer above the page, out of its flow (a popup), icon and cpIcon the skeleton and
    //       the Craft icon a layer variant is listed with apart from its component (null when it declares none); records
    //       errors
    private function expandVariants(mixed $spec, string $path): array
    {
        if (!is_array($spec) || $spec === [] || array_is_list($spec)) {
            if ($spec !== null) {
                $this->error($path, 'invalid_type', 'Expected a non-empty map of variant name => variant.');
            }

            return [];
        }
        $variants = [];
        foreach ($spec as $name => $variant) {
            $at = "{$path}.{$name}";
            if (preg_match(self::HANDLE, (string) $name) !== 1) {
                $this->error($at, 'invalid_id', 'Variant names are kebab-case.');
                continue;
            }
            if (!$this->isMap($variant, $at)) {
                continue;
            }
            $this->checkKeys($variant, self::VARIANT_KEYS, $at, ['label', 'nodes']);
            $label = $this->string($variant['label'] ?? null, "{$at}.label");
            $nodes = $variant['nodes'] ?? [];
            if ($nodes === []) {
                $this->error("{$at}.nodes", 'invalid_type', 'Expected a non-empty list of nodes.');
            }
            $layer = $variant['layer'] ?? false;
            if (!is_bool($layer)) {
                $this->error("{$at}.layer", 'invalid_type', 'Expected true or false.');
                $layer = false;
            }
            $variantIcon = isset($variant['icon']) ? $this->string($variant['icon'], "{$at}.icon") : null;
            $variants[(string) $name] = [$label, $this->expandNodes($nodes, "{$at}.nodes"), $this->blocks($variant['blocks'] ?? [], "{$at}.blocks"), $layer, $variantIcon, $this->iconName($variant['cpIcon'] ?? null, "{$at}.cpIcon")];
        }

        return $variants;
    }

    // Pre:  $path locates $value
    // Post: returns $value when it names a Craft icon (kebab-case, the form of Craft's icon set), null when it is null;
    //       records an error and returns null for anything else
    private function iconName(mixed $value, string $path): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || preg_match(self::HANDLE, $value) !== 1) {
            $this->error($path, 'invalid_type', 'Expected the name of a Craft icon, kebab-case.');

            return null;
        }

        return $value;
    }

    // Pre:  $spec is a variant's 'blocks'; $path locates it
    // Post: returns the variant's declared Twig blocks (the names a site template that extends its template through
    //       _fl-original may override, P3-CONTRACTS §1), in order; records an error for a value that is not a list of
    //       distinct camelCase names
    private function blocks(mixed $spec, string $path): array
    {
        if (!is_array($spec) || !array_is_list($spec)) {
            $this->error($path, 'invalid_type', 'Expected a list of block names.');

            return [];
        }
        $blocks = [];
        foreach ($spec as $i => $name) {
            if (!is_string($name) || preg_match(self::BLOCK_NAME, $name) !== 1) {
                $this->error("{$path}[{$i}]", 'invalid_id', 'A block name is camelCase.');
            } elseif (in_array($name, $blocks, true)) {
                $this->error("{$path}[{$i}]", 'duplicate_id', "Block '{$name}' is declared twice.");
            } else {
                $blocks[] = $name;
            }
        }

        return $blocks;
    }

    // Pre:  $fragment is null for manifest-authored specs, else ['name', 'id', 'path'] of the use whose
    //       expand() returned $specs
    // Post: returns a list of ['spec' (node without children), 'path', 'fragment' (name or null),
    //       'children' (same shape)] with every 'use' replaced by its fragment's nodes; records errors and
    //       the fragments' toggles
    private function expandNodes(mixed $specs, string $path, ?array $fragment = null): array
    {
        if (!is_array($specs) || !array_is_list($specs)) {
            $this->error($path, $fragment === null ? 'invalid_type' : 'fragment_output', 'Expected a list of nodes.');

            return [];
        }
        $wrappers = [];
        foreach ($specs as $i => $spec) {
            $at = $fragment === null ? "{$path}[{$i}]" : $fragment['path'] . '(' . (is_array($spec) && is_string($spec['id'] ?? null) ? $spec['id'] : "#{$i}") . ')';
            if (!$this->isMap($spec, $at)) {
                continue;
            }
            if (array_key_exists('use', $spec)) {
                if ($fragment !== null) {
                    $this->error($at, 'fragment_output', "Fragment '{$fragment['name']}' returned a node that uses another fragment.");
                    continue;
                }
                array_push($wrappers, ...$this->expandUse($spec, $at));
                continue;
            }
            if ($fragment !== null && is_string($spec['id'] ?? null) && $spec['id'] !== $fragment['id'] && !str_starts_with($spec['id'], $fragment['id'] . '.')) {
                $this->error($at, 'fragment_output', "Fragment '{$fragment['name']}' returned node '{$spec['id']}' outside its namespace '{$fragment['id']}'.");
                continue;
            }
            $children = $spec['children'] ?? [];
            unset($spec['children']);
            $wrappers[] = [
                'spec' => $spec,
                'path' => $at,
                'fragment' => $fragment['name'] ?? null,
                'children' => $children === [] ? [] : $this->expandNodes($children, $fragment === null ? "{$at}.children" : $path, $fragment),
            ];
        }

        return $wrappers;
    }

    // Pre:  $spec is a map holding 'use'; $path locates it
    // Post: returns the wrappers of the fragment's nodes (empty on error); records errors and the
    //       fragment's toggles
    private function expandUse(array $spec, string $path): array
    {
        $out = $this->callFragment($spec, $path, ['use', 'id'], $spec['id'] ?? null, "{$path}.id");
        if ($out === null) {
            return [];
        }
        [$fragment, $result] = $out;
        if (!is_array($result['toggles'] ?? null)) {
            $this->error($path, 'fragment_output', "Fragment '{$fragment['name']}' returned no toggles map.");
        } else {
            foreach ($result['toggles'] as $name => $toggle) {
                if (preg_match(self::NAME, (string) $name) !== 1) {
                    $this->error("{$path}(toggles.{$name})", 'fragment_output', 'Toggle names match ' . self::NAME . '.');
                    continue;
                }
                $this->fragmentToggles[(string) $name] ??= ['spec' => $toggle, 'path' => "{$path}(toggles.{$name})"];
            }
        }
        $serverNodes = $result['serverNodes'] ?? [];
        if (!is_array($serverNodes) || !array_is_list($serverNodes)) {
            $this->error($path, 'fragment_output', "Fragment '{$fragment['name']}' returned serverNodes that are no list of node ids.");
        } else {
            foreach ($serverNodes as $id) {
                if (!is_string($id) || ($id !== $fragment['id'] && !str_starts_with($id, $fragment['id'] . '.'))) {
                    $this->error($path, 'fragment_output', "Fragment '{$fragment['name']}' returned server node " . json_encode($id) . " outside its namespace '{$fragment['id']}'.");
                } elseif (!in_array($id, $this->fragmentServerNodes, true)) {
                    $this->fragmentServerNodes[] = $id;
                }
            }
        }

        $previewStates = $result['previewStates'] ?? [];
        if (!is_array($previewStates) || !array_is_list($previewStates)) {
            $this->error($path, 'fragment_output', "Fragment '{$fragment['name']}' returned previewStates that are no list.");
        } else {
            array_push($this->fragmentPreviewStates, ...$previewStates);
        }

        $states = $result['states'] ?? [];
        if (!is_array($states) || ($states !== [] && array_is_list($states))) {
            $this->error($path, 'fragment_output', "Fragment '{$fragment['name']}' returned states that are no map of runtime state => node ids.");
        } else {
            foreach ($states as $state => $ids) {
                foreach (is_array($ids) ? $ids : [$ids] as $id) {
                    if (!is_string($id) || ($id !== $fragment['id'] && !str_starts_with($id, $fragment['id'] . '.'))) {
                        $this->error($path, 'fragment_output', "Fragment '{$fragment['name']}' returned a {$state} node " . json_encode($id) . " outside its namespace '{$fragment['id']}'.");
                    } elseif (!in_array($id, $this->fragmentStates[$state] ?? [], true)) {
                        $this->fragmentStates[$state][] = $id;
                    }
                }
            }
        }

        return $this->expandNodes($result['nodes'] ?? null, $path, $fragment);
    }

    // Pre:  $spec holds 'use'; $reserved are its keys that are not fragment params; $id is the use id
    //       found at $idPath
    // Post: returns [['name', 'id', 'path'], expand() result] or null after recording the error
    private function callFragment(array $spec, string $path, array $reserved, mixed $id, string $idPath): ?array
    {
        $name = $spec['use'];
        if (!is_string($name) || !isset($this->fragments[$name])) {
            $this->error("{$path}.use", 'unknown_fragment', 'Unknown fragment ' . json_encode($name) . '; known: ' . implode(', ', array_keys($this->fragments)) . '.');

            return null;
        }
        if (!is_string($id) || preg_match(self::NODE_ID, $id) !== 1) {
            $this->error($idPath, $id === null ? 'missing_key' : 'invalid_id', 'Expected an id matching ' . self::NODE_ID . '.');

            return null;
        }
        $class = $this->fragments[$name];
        $defaults = $class::params();
        $given = array_diff_key($spec, array_flip($reserved));
        $valid = true;
        foreach ($given as $param => $value) {
            if (!array_key_exists($param, $defaults)) {
                $this->error("{$path}.{$param}", 'unknown_param', "Fragment '{$name}' has no parameter '{$param}'; known: " . implode(', ', array_keys($defaults)) . '.');
                $valid = false;
            } elseif ($defaults[$param] !== null && get_debug_type($value) !== get_debug_type($defaults[$param])) {
                $this->error("{$path}.{$param}", 'invalid_param', 'Expected ' . get_debug_type($defaults[$param]) . ', got ' . get_debug_type($value) . '.');
                $valid = false;
            }
        }
        if (!$valid) {
            return null;
        }
        try {
            $result = $class::expand($id, array_replace($defaults, $given));
        } catch (InvalidParamException $e) {
            $this->error("{$path}.{$e->param}", 'invalid_param', $e->getMessage());

            return null;
        }

        return [['name' => $name, 'id' => $id, 'path' => $path], $result];
    }

    // Pre:  $wrappers come from expandNodes(); $samples is the final component map; $ids maps every id
    //       already used in the variant to its path
    // Post: returns the normalized nodes in order; records errors
    private function nodes(array $wrappers, array $samples, array &$ids): array
    {
        $nodes = [];
        foreach ($wrappers as $wrapper) {
            $node = $this->node($wrapper, $samples, $ids);
            if ($node !== null) {
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    // Pre:  as nodes(), for one wrapper
    // Post: returns the normalized node (every NODE_KEYS key plus 'fragment' and 'allowedGroups', children
    //       normalized recursively) or null when its id is unusable; records errors
    private function node(array $wrapper, array $samples, array &$ids): ?array
    {
        $spec = $wrapper['spec'];
        $path = $wrapper['path'];
        $this->checkKeys($spec, array_diff(self::NODE_KEYS, ['children']), $path, ['id', 'label', 'tag']);

        $id = $this->string($spec['id'] ?? null, "{$path}.id", self::NODE_ID, 'invalid_id');
        if ($id === null) {
            return null;
        }
        if (isset($ids[$id])) {
            $this->error("{$path}.id", 'duplicate_id', "Node id '{$id}' is already used at {$ids[$id]}.");
        } else {
            $ids[$id] = $path;
        }

        $tag = $this->string($spec['tag'] ?? null, "{$path}.tag", self::TAG);
        $sample = $this->string($spec['sample'] ?? null, "{$path}.sample", self::NAME, 'invalid_value', true);
        if ($sample !== null && !array_key_exists($sample, $samples)) {
            $this->error("{$path}.sample", 'unknown_sample', "No sample '{$sample}'.");
        }
        $styleRef = $this->styleRef($spec['styleRef'] ?? null, "{$path}.styleRef");
        $defaultStyle = $this->bool($spec['defaultStyle'] ?? false, "{$path}.defaultStyle");
        if ($defaultStyle && !in_array('button-style', $styleRef ?? [], true)) {
            $this->error("{$path}.defaultStyle", 'invalid_value', "defaultStyle needs 'button-style' in styleRef.");
        }
        [$profile, $allowed] = $this->allowedGroups($tag, $spec, $path);

        return [
            'id' => $id,
            'label' => $this->string($spec['label'] ?? null, "{$path}.label"),
            'tag' => $tag,
            'profile' => $profile,
            'controls' => is_array($spec['controls'] ?? null) ? array_values($spec['controls']) : null,
            'hidden' => $this->bool($spec['hidden'] ?? false, "{$path}.hidden"),
            'initial' => $this->initial($spec['initial'] ?? null, $allowed, self::ringState($tag, $profile, $spec), "{$path}.initial"),
            'background' => $this->bool($spec['background'] ?? false, "{$path}.background"),
            'item' => $this->bool($spec['item'] ?? false, "{$path}.item"),
            'field' => $this->bool($spec['field'] ?? false, "{$path}.field"),
            'focusable' => $this->bool($spec['focusable'] ?? false, "{$path}.focusable"),
            'media' => $this->bool($spec['media'] ?? false, "{$path}.media"),
            'styleRef' => $styleRef,
            'defaultStyle' => $defaultStyle,
            'sample' => $sample,
            'viewport' => $this->enum($spec['viewport'] ?? null, "{$path}.viewport", self::VIEWPORTS, true),
            'display' => $this->enum($spec['display'] ?? null, "{$path}.display", array_column($this->registry->group('containerDisplay')['values'] ?? [], 'value'), true),
            'fragment' => $wrapper['fragment'],
            'allowedGroups' => $allowed,
            'children' => $this->nodes($wrapper['children'], $samples, $ids),
        ];
    }

    // Pre:  $allowed are the node's allowed groups; $ringState is the state its focus ring answers (ringState()), null
    //       when it draws none
    // Post: returns null for null, else ['style' => the style map in canonical form, 'extra' => the extra
    //       tokens or null], with 'focusRing' => its ring's name where it names one: what a new preset starts with on
    //       the node, its focusRing's values (Registry::focusRing()) set in $ringState; records errors for a focusRing
    //       that is not a ring's name or is on a node that draws no ring
    //       (invalid_value), a group the node does not allow (disallowed_group) and a value the registry rejects
    //       (invalid_value)
    private function initial(mixed $spec, array $allowed, ?string $ringState, string $path): ?array
    {
        if ($spec === null) {
            return null;
        }
        if (!$this->isMap($spec, $path)) {
            return null;
        }
        $this->checkKeys($spec, self::INITIAL_KEYS, $path);
        $style = $spec['style'] ?? [];
        if (!$this->isMap($style, "{$path}.style")) {
            $style = [];
        }
        $ring = $spec['focusRing'] ?? null;
        $values = is_string($ring) ? Registry::focusRing($ring) : null;
        if ($ring !== null && $values === null) {
            $this->error("{$path}.focusRing", 'invalid_value', "Expected 'outside', 'inside', 'media' or 'media-inside'.");
            $ring = null;
        } elseif ($ring !== null && $ringState === null) {
            $this->error("{$path}.focusRing", 'invalid_value', 'A focus ring is for a node a visitor can focus: a link, a button, a node marked focusable or a form option.');
            $ring = null;
        } elseif ($values !== null) {
            foreach ($values as $group => $value) {
                $own = $style[$group] ?? [];
                $style[$group] = (is_array($own) ? $own : ['base' => $own]) + [$ringState => $value];
            }
        }
        foreach (array_keys($style) as $group) {
            if (!in_array((string) $group, $allowed, true)) {
                $this->error("{$path}.style.{$group}", 'disallowed_group', "The node does not allow the group '{$group}'.");
                unset($style[$group]);
            }
        }
        try {
            $style = (new Normalizer($this->registry))->normalizeStyle($style);
        } catch (InvalidValueException $e) {
            $this->error("{$path}.{$e->path}", 'invalid_value', $e->getMessage());
            $style = [];
        }
        $extra = $spec['extra'] ?? null;
        if ($extra !== null && !is_string($extra)) {
            $this->error("{$path}.extra", 'invalid_type', 'Expected null or a string of class tokens.');
            $extra = null;
        }
        $extra = $extra === null ? null : implode(' ', Compiler::splitTokens($extra));

        return ['style' => $style, 'extra' => $extra === '' ? null : $extra] + ($ring === null ? [] : ['focusRing' => $ring]);
    }

    // Pre:  none
    // Post: returns null for null or [], else the list of distinct component handles; records errors
    private function styleRef(mixed $spec, string $path): ?array
    {
        if ($spec === null || $spec === []) {
            return null;
        }
        if (!is_array($spec) || !array_is_list($spec)) {
            $this->error($path, 'invalid_type', 'Expected null or a list of component handles.');

            return null;
        }
        $handles = [];
        foreach ($spec as $i => $handle) {
            $handle = $this->string($handle, "{$path}[{$i}]", self::HANDLE);
            if ($handle !== null && in_array($handle, $handles, true)) {
                $this->error("{$path}[{$i}]", 'invalid_value', "Duplicate component '{$handle}'.");
            } elseif ($handle !== null) {
                $handles[] = $handle;
            }
        }

        return $handles;
    }

    // Pre:  $spec is the raw node; $tag its validated tag (null if invalid)
    // Post: returns [profile name or null, allowed groups] per the rules in the class comment (the focus ring's groups
    //       then the universal groups last, unless already allowed); the profile
    //       is null when it was only defaulted from the tag, the registry lacks it and 'controls' is an
    //       explicit list; records errors
    private function allowedGroups(?string $tag, array $spec, string $path): array
    {
        $profileGiven = array_key_exists('profile', $spec) && $spec['profile'] !== null;
        $profile = $profileGiven
            ? $this->string($spec['profile'], "{$path}.profile")
            : ($tag === null ? null : "tag:{$tag}");
        $profileGroups = $profile === null ? null : $this->registry->profile($profile);

        $controls = $spec['controls'] ?? null;
        $entries = [];
        if ($controls !== null) {
            if (!is_array($controls) || !array_is_list($controls) || $controls === []) {
                $this->error("{$path}.controls", 'invalid_type', 'Expected null or a non-empty list of group names.');

                return [$profile, []];
            }
            foreach ($controls as $i => $entry) {
                if (!is_string($entry) || $entry === '') {
                    $this->error("{$path}.controls[{$i}]", 'invalid_type', 'Expected a group name, optionally prefixed with + or - and then ?.');

                    return [$profile, []];
                }
                $sign = in_array($entry[0], ['+', '-'], true) ? $entry[0] : '';
                $group = $sign === '' ? $entry : substr($entry, 1);
                $optional = str_starts_with($group, '?');
                $group = $optional ? substr($group, 1) : $group;
                if ($group === '' || ($this->registry->group($group) === null && !$optional)) {
                    $this->error("{$path}.controls[{$i}]", 'unknown_group', "Unknown control group '{$group}'.");
                }
                $entries[] = [$sign, $group, $i];
            }
            $signed = count(array_filter($entries, static fn (array $e): bool => $e[0] !== ''));
            if ($signed !== 0 && $signed !== count($entries)) {
                $this->error("{$path}.controls", 'mixed_controls', 'Use either an explicit list or +/- adjustments, not both.');

                return [$profile, []];
            }
        }

        if ($entries !== [] && $entries[0][0] === '') {
            if ($profileGroups === null && $profileGiven) {
                $this->error("{$path}.profile", 'unknown_profile', "No registry profile '{$profile}'.");
            } elseif ($profileGroups === null) {
                $profile = null;
            }
            $base = [];
            foreach ($entries as [, $group, $i]) {
                if (in_array($group, $base, true)) {
                    $this->error("{$path}.controls[{$i}]", 'duplicate_group', "Group '{$group}' is listed twice.");
                }
                $base[] = $group;
            }
        } else {
            if ($profileGroups === null) {
                if ($profile !== null) {
                    $this->error($profileGiven ? "{$path}.profile" : "{$path}.tag", 'unknown_profile', "No registry profile '{$profile}'; set 'profile' or give an explicit 'controls' list.");
                }

                return [$profile, []];
            }
            $base = $profileGroups;
            foreach ($entries as [$sign, $group]) {
                if ($sign === '+' && !in_array($group, $base, true)) {
                    $base[] = $group;
                } elseif ($sign === '-') {
                    $base = array_values(array_filter($base, static fn (string $g): bool => $g !== $group));
                }
            }
        }

        $allowed = array_values(array_unique(array_filter($base, fn (string $g): bool => $this->registry->group($g) !== null)));
        if ($allowed === []) {
            $this->error($controls === null ? $path : "{$path}.controls", 'empty_groups', 'The node allows no control group.');

            return [$profile, []];
        }

        $ring = [];
        if (self::ringState($tag, $profile, $spec) !== null) {
            $ring = Registry::FOCUS_RING_GROUPS;
            $initial = is_array($spec['initial'] ?? null) ? $spec['initial'] : [];
            // A ring in two tones draws its band as a box shadow: a media ring, and a style root's over an image.
            if (isset(Registry::MEDIA_RING_NAMES[(string) ($initial['focusRing'] ?? '')]) || ($this->styleRoot !== null && ($spec['id'] ?? null) === $this->styleRoot)) {
                $ring[] = 'boxShadow';
            }
            $ring = array_filter($ring, fn (string $g): bool => $this->registry->group($g) !== null);
        }

        return [$profile, array_values(array_unique([...$allowed, ...$ring, ...$this->registry->universalGroups()]))];
    }

    // Pre:  $tag is the node's validated tag (null if invalid); $profile its profile name or null; $spec the raw node
    // Post: returns the state the node's focus ring answers: 'focus' for a node a visitor can focus, 'optionFocus' for a
    //       form option, whose own control the forms plugin may hide; null for a node that draws no ring
    private static function ringState(?string $tag, ?string $profile, array $spec): ?string
    {
        if ($tag === null) {
            return null;
        }
        foreach (['focus', 'optionFocus'] as $state) {
            if (Registry::takesControlState($state, (string) $profile, $tag, ($spec['focusable'] ?? false) === true)) {
                return $state;
            }
        }

        return null;
    }

    // Pre:  $samples are the normalized samples
    // Post: returns key => normalized prop in manifest order, fragment uses expanded in place; records errors
    private function props(mixed $spec, string $path, array $samples): array
    {
        if (!is_array($spec) || ($spec !== [] && array_is_list($spec))) {
            $this->error($path, 'invalid_type', 'Expected a map of prop key => prop.');

            return [];
        }
        $props = [];
        foreach ($spec as $key => $prop) {
            $key = (string) $key;
            $at = "{$path}.{$key}";
            if (preg_match(self::NODE_ID, $key) !== 1) {
                $this->error($at, 'invalid_id', 'Prop keys match ' . self::NODE_ID . '.');
                continue;
            }
            if (!$this->isMap($prop, $at)) {
                continue;
            }
            $entries = array_key_exists('use', $prop) ? $this->expandPropUse($key, $prop, $at) : [$key => [$prop, $at, null]];
            foreach ($entries as $propKey => [$propSpec, $propPath, $fragment]) {
                if (array_key_exists($propKey, $props)) {
                    $this->error($propPath, 'duplicate_id', "Prop '{$propKey}' is declared twice.");
                    continue;
                }
                $normalized = $this->prop($propSpec, $propPath, $samples, $fragment, $propKey, $props);
                if ($normalized !== null) {
                    $props[$propKey] = $normalized;
                }
            }
        }

        return $props;
    }

    // Pre:  $spec holds 'use' and optionally 'source'; $key is its prop key
    // Post: returns propKey => [spec with the joined source, path, fragment name] for the fragment's props;
    //       records errors
    private function expandPropUse(string $key, array $spec, string $path): array
    {
        $base = $this->string($spec['source'] ?? null, "{$path}.source", self::SOURCE, 'invalid_value', true);
        $out = $this->callFragment($spec, $path, ['use', 'source'], $key, $path);
        if ($out === null) {
            return [];
        }
        [$fragment, $result] = $out;
        $props = $result['props'] ?? null;
        if (!is_array($props) || $props === [] || array_is_list($props)) {
            $this->error($path, 'fragment_output', "Fragment '{$fragment['name']}' provides no props.");

            return [];
        }
        $entries = [];
        foreach ($props as $propKey => $prop) {
            $propKey = (string) $propKey;
            $propPath = "{$path}({$propKey})";
            if ($propKey !== $key && !str_starts_with($propKey, "{$key}.")) {
                $this->error($propPath, 'fragment_output', "Fragment '{$fragment['name']}' returned prop '{$propKey}' outside its namespace '{$key}'.");
                continue;
            }
            if (is_array($prop)) {
                $relative = $prop['source'] ?? null;
                $prop['source'] = $relative === null || $relative === '' ? $base : ($base === null ? $relative : "{$base}.{$relative}");
            }
            $entries[$propKey] = [$prop, $propPath, $fragment['name']];
        }

        return $entries;
    }

    // Pre:  $samples are the normalized samples; $fragment names the fragment that produced $spec, if any;
    //       $key is the prop key and $props the props normalized before it, in manifest order
    // Post: returns ['type', 'label', 'source', 'placeholder', 'sample', 'resolver', 'fragment', 'node'] or null if
    //       $spec is not a map; records errors. 'node' lists the nodes that draw a top-level prop (null: read always;
    //       checkPropNodes() checks the ids once the variants are known). A prop with neither placeholder nor sample is valid only as
    //       a sub-prop whose list parent (declared before it) has a preview item object carrying its local
    //       name (P3-CONTRACTS §3.3). A form prop's sample is a form sample, and only a form prop's is
    private function prop(mixed $spec, string $path, array $samples, ?string $fragment, string $key = '', array $props = []): ?array
    {
        if (!$this->isMap($spec, $path)) {
            return null;
        }
        $this->checkKeys($spec, self::PROP_KEYS, $path, ['type']);
        $sample = $this->string($spec['sample'] ?? null, "{$path}.sample", self::NAME, 'invalid_value', true);
        $isForm = ($spec['type'] ?? null) === 'form';
        if ($sample !== null && !array_key_exists($sample, $samples)) {
            $this->error("{$path}.sample", 'unknown_sample', "No sample '{$sample}'.");
        } elseif ($sample !== null && ($samples[$sample]['kind'] === self::SAMPLE_FORM) !== $isForm) {
            $this->error("{$path}.sample", 'invalid_value', $isForm ? "A form prop previews a form sample; '{$sample}' is not one." : "Sample '{$sample}' is a form sample, which only a form prop previews.");
        }
        $placeholder = $spec['placeholder'] ?? null;
        // An animation is a block's own content, which no preset previews: its slot previews the image sample.
        $previewed = ($spec['type'] ?? null) !== 'animation';
        if ($previewed && $placeholder === null && $sample === null && !SubProps::hasItemPlaceholder($key, $props)) {
            $this->error($path, 'missing_placeholder', 'Every prop needs a placeholder, a sample, or both; a sub-prop may instead take it from its list\'s placeholder objects.');
        }
        $node = $this->owners($spec['node'] ?? null, "{$path}.node");
        if ($node !== null && SubProps::listParent($key, $props) !== null) {
            if ($fragment === null) {
                $this->error("{$path}.node", 'invalid_value', 'A list\'s sub-prop is read with its list: only a top-level prop names the nodes that draw it.');
            }
            $node = null;
        }

        return [
            'type' => $this->enum($spec['type'] ?? null, "{$path}.type", self::PROP_TYPES),
            'label' => $this->string($spec['label'] ?? null, "{$path}.label", null, 'invalid_value', true),
            'source' => $this->string($spec['source'] ?? null, "{$path}.source", self::SOURCE, 'invalid_value', true),
            'placeholder' => $placeholder,
            'sample' => $sample,
            'resolver' => $this->string($spec['resolver'] ?? null, "{$path}.resolver", self::NAME, 'invalid_value', true),
            'fragment' => $fragment,
            'node' => $node,
        ];
    }

    // Pre:  $props are the normalized props; $variants the normalized variants
    // Post: returns the normalized editor block (P4-CONTRACTS §3.2):
    //       - 'previewStates': list of ['key', 'label', 'reveals', 'states'], from names (label derived:
    //         'dropdownOpen' → 'Dropdown open', no reveals) or ['key', 'label', 'reveals'?, 'states'?] maps (MAN3);
    //         reveals lists the node ids whose selection turns the state on in the editor (P7), states the edit
    //         states whose editing does; the manifest's, then those its fragments declare;
    //       - 'repeat': null or ['prop', 'default', 'min', 'max'];
    //       - 'variants': variant => overrides (MAN1): 'repeat' (the variant's keys merged over the
    //         component repeat, so it is complete) and/or 'placeholders' (prop key => preview value), each
    //         present only when the variant declares it;
    //       - 'serverNodes': ids of nodes whose markup depends on their own compiled classes, so the
    //         editor re-renders them on the server (P4-CONTRACTS §4.2): the manifest's, then those its fragments
    //         declare;
    //       - 'tabs': whether the component is a tabs component (docs/figma/J6-TABS.md), whose nodes may use
    //         the active states (Registry::TABS_STATES); false by default;
    //       - 'active': the ids of the nodes its runtime marks active (data-active) without being tabs, such as a
    //         pricing block's switch buttons, which may use the state 'active' too (a list of node ids of some
    //         variant); none by default;
    //       - 'states': runtime state => the ids of the nodes that may use it (Registry::RUNTIME_STATES, in that
    //         order, each with a non-empty list of node ids of some variant): the nodes the runtime marks, or that sit
    //         inside one it marks, such as a nav's toggle, its chevron and the panel it opens, joined with the ones
    //         its fragments declare; none by default;
    //       records errors
    private function editor(mixed $spec, string $path, array $props, array $variants): array
    {
        $editor = ['previewStates' => [], 'repeat' => null, 'variants' => [], 'serverNodes' => [], 'tabs' => false, 'active' => [], 'states' => []];
        if (!$this->isMap($spec, $path)) {
            return $editor;
        }
        $this->checkKeys($spec, self::EDITOR_KEYS, $path);
        $declared = $spec['previewStates'] ?? [];
        $editor['previewStates'] = $this->previewStates(is_array($declared) && array_is_list($declared) ? [...$declared, ...$this->fragmentPreviewStates] : $declared, "{$path}.previewStates", $variants);
        $repeat = $spec['repeat'] ?? null;
        if ($repeat !== null && $this->isMap($repeat, "{$path}.repeat")) {
            $this->checkKeys($repeat, self::REPEAT_KEYS, "{$path}.repeat", self::REPEAT_KEYS);
            $editor['repeat'] = $this->repeat($repeat, "{$path}.repeat", $props);
        }

        $overrides = $spec['variants'] ?? [];
        foreach ($this->namedVariantMap($overrides, "{$path}.variants") as $variant => $override) {
            $at = "{$path}.variants.{$variant}";
            if (!array_key_exists($variant, $variants)) {
                $this->error($at, 'unknown_variant', "No variant '{$variant}'.");
                continue;
            }
            if (!$this->isMap($override, $at)) {
                continue;
            }
            $this->checkKeys($override, self::EDITOR_VARIANT_KEYS, $at);
            $normalized = [];
            if (array_key_exists('repeat', $override)) {
                if ($this->isMap($override['repeat'], "{$at}.repeat")) {
                    $this->checkKeys($override['repeat'], self::REPEAT_KEYS, "{$at}.repeat");
                    $base = $editor['repeat'] ?? [];
                    $normalized['repeat'] = $this->repeat(array_replace($base, $override['repeat']), "{$at}.repeat", $props);
                }
            }
            if (array_key_exists('placeholders', $override)) {
                $placeholders = $override['placeholders'];
                if (!is_array($placeholders) || $placeholders === [] || array_is_list($placeholders)) {
                    $this->error("{$at}.placeholders", 'invalid_type', 'Expected a non-empty map of prop key => placeholder.');
                } else {
                    foreach (array_keys($placeholders) as $key) {
                        if (!array_key_exists((string) $key, $props)) {
                            $this->error("{$at}.placeholders.{$key}", 'unknown_prop', "No prop '{$key}'.");
                        }
                    }
                    $normalized['placeholders'] = $placeholders;
                }
            }
            if ($normalized !== []) {
                $editor['variants'][$variant] = $normalized;
            }
        }

        $serverNodes = $spec['serverNodes'] ?? [];
        if (!is_array($serverNodes) || !array_is_list($serverNodes)) {
            $this->error("{$path}.serverNodes", 'invalid_type', 'Expected a list of node ids.');
        } else {
            $ids = [];
            foreach ($variants as $variant) {
                array_push($ids, ...self::treeIds($variant['nodes']));
            }
            foreach ($serverNodes as $i => $id) {
                $id = $this->string($id, "{$path}.serverNodes[{$i}]", self::NODE_ID, 'invalid_id');
                if ($id !== null && !in_array($id, $ids, true)) {
                    $this->error("{$path}.serverNodes[{$i}]", 'unknown_node', "No variant has a node '{$id}'.");
                } elseif ($id !== null && !in_array($id, $editor['serverNodes'], true)) {
                    $editor['serverNodes'][] = $id;
                }
            }
        }
        foreach ($this->fragmentServerNodes as $id) {
            if (!in_array($id, $editor['serverNodes'], true)) {
                $editor['serverNodes'][] = $id;
            }
        }
        $tabs = $spec['tabs'] ?? false;
        if (!is_bool($tabs)) {
            $this->error("{$path}.tabs", 'invalid_type', 'Expected a boolean.');
        } else {
            $editor['tabs'] = $tabs;
        }
        $editor['active'] = $this->reveals($spec['active'] ?? [], "{$path}.active", $variants);
        $declared = $spec['states'] ?? [];
        if (is_array($declared) && ($declared === [] || !array_is_list($declared))) {
            foreach ($this->fragmentStates as $state => $ids) {
                $declared[$state] = array_values(array_unique([...(is_array($declared[$state] ?? null) ? $declared[$state] : []), ...$ids]));
            }
        }
        $editor['states'] = $this->runtimeStates($declared, "{$path}.states", $variants);

        return $editor;
    }

    // Pre:  $variants are the normalized variants
    // Post: returns runtime state => node ids, in Registry::RUNTIME_STATES order, each list non-empty; records errors (a
    //       map keyed by runtime states, each a list of known node ids)
    private function runtimeStates(mixed $spec, string $path, array $variants): array
    {
        if (!is_array($spec) || ($spec !== [] && array_is_list($spec))) {
            $this->error($path, 'invalid_type', 'Expected a map of runtime state => node ids.');

            return [];
        }
        foreach (array_keys($spec) as $state) {
            if (!in_array($state, Registry::RUNTIME_STATES, true)) {
                $this->error("{$path}.{$state}", 'unknown_state', 'Expected one of ' . implode(', ', Registry::RUNTIME_STATES) . '.');
            }
        }
        $states = [];
        foreach (Registry::RUNTIME_STATES as $state) {
            $ids = array_key_exists($state, $spec) ? $this->reveals($spec[$state], "{$path}.{$state}", $variants) : [];
            if ($ids !== []) {
                $states[$state] = $ids;
            }
        }

        return $states;
    }

    // Pre:  $variants are the normalized variants
    // Post: returns the preview states as a list of ['key', 'label', 'reveals']: a string entry is a state
    //       name whose label is derived from it and that reveals nothing, a map entry gives key and label and
    //       optionally reveals (a list of node ids of some variant); records errors (names match NAME, keys
    //       unique, reveals known ids)
    private function previewStates(mixed $spec, string $path, array $variants): array
    {
        if (!is_array($spec) || !array_is_list($spec)) {
            $this->error($path, 'invalid_type', 'Expected a list of state names or {key, label} maps.');

            return [];
        }
        $states = [];
        foreach ($spec as $i => $state) {
            $at = "{$path}[{$i}]";
            $reveals = [];
            $editStates = [];
            if (is_array($state)) {
                $this->checkKeys($state, self::PREVIEW_STATE_KEYS, $at, self::PREVIEW_STATE_REQUIRED);
                $key = $this->string($state['key'] ?? null, "{$at}.key", self::NAME);
                $label = $this->string($state['label'] ?? null, "{$at}.label");
                $reveals = $this->reveals($state['reveals'] ?? [], "{$at}.reveals", $variants);
                $editStates = $this->editStates($state['states'] ?? [], "{$at}.states");
            } else {
                $key = $this->string($state, $at, self::NAME);
                $label = $key === null ? null : self::humanize($key);
            }
            if ($key === null) {
                continue;
            }
            if (in_array($key, array_column($states, 'key'), true)) {
                $this->error($at, 'invalid_value', "Duplicate preview state '{$key}'.");
                continue;
            }
            $states[] = ['key' => $key, 'label' => $label ?? $key, 'reveals' => $reveals, 'states' => $editStates];
        }

        return $states;
    }

    // Pre:  none
    // Post: returns the registry state keys of $spec, unique and in order (a preview state's edit states: the editor
    //       turns it on while one of them is edited); records errors for a non-list or an unknown state
    private function editStates(mixed $spec, string $path): array
    {
        if (!is_array($spec) || !array_is_list($spec)) {
            $this->error($path, 'invalid_type', 'Expected a list of state keys.');

            return [];
        }
        $keys = array_column($this->registry->states(), 'key');
        $states = [];
        foreach ($spec as $i => $state) {
            if (!is_string($state) || !in_array($state, $keys, true)) {
                $this->error("{$path}[{$i}]", 'invalid_value', 'Expected a registry state, one of ' . implode(', ', $keys) . '.');
            } elseif (!in_array($state, $states, true)) {
                $states[] = $state;
            }
        }

        return $states;
    }

    // Pre:  $variants are the normalized variants
    // Post: returns the unique node ids of $spec that some variant has, in order (a preview state's reveals, the
    //       nodes a runtime marks active); records errors for a non-list, an invalid id or an unknown node
    private function reveals(mixed $spec, string $path, array $variants): array
    {
        if (!is_array($spec) || !array_is_list($spec)) {
            $this->error($path, 'invalid_type', 'Expected a list of node ids.');

            return [];
        }
        $ids = [];
        foreach ($variants as $variant) {
            array_push($ids, ...self::treeIds($variant['nodes']));
        }
        $reveals = [];
        foreach ($spec as $i => $id) {
            $id = $this->string($id, "{$path}[{$i}]", self::NODE_ID, 'invalid_id');
            if ($id !== null && !in_array($id, $ids, true)) {
                $this->error("{$path}[{$i}]", 'unknown_node', "No variant has a node '{$id}'.");
            } elseif ($id !== null && !in_array($id, $reveals, true)) {
                $reveals[] = $id;
            }
        }

        return $reveals;
    }

    // Pre:  $repeat is a map with any of REPEAT_KEYS; $props are the normalized props
    // Post: returns ['prop', 'default', 'min', 'max'] when every key is present and valid (prop an existing
    //       prop; integers with 0 <= min <= default <= max); records errors and returns what it has otherwise
    private function repeat(array $repeat, string $path, array $props): array
    {
        foreach (self::REPEAT_KEYS as $key) {
            if (!array_key_exists($key, $repeat)) {
                $this->error("{$path}.{$key}", 'missing_key', "Missing key '{$key}'; the component declares no repeat to merge over.");
            }
        }
        $prop = $this->string($repeat['prop'] ?? null, "{$path}.prop", self::NODE_ID);
        if ($prop !== null && !array_key_exists($prop, $props)) {
            $this->error("{$path}.prop", 'unknown_prop', "No prop '{$prop}'.");
        }
        [$min, $default, $max] = [$repeat['min'] ?? null, $repeat['default'] ?? null, $repeat['max'] ?? null];
        if (!is_int($min) || !is_int($default) || !is_int($max) || $min < 0 || $min > $default || $default > $max) {
            $this->error($path, 'invalid_value', 'Expected integers with 0 <= min <= default <= max.');
        }

        return ['prop' => $prop, 'default' => $default, 'min' => $min, 'max' => $max];
    }

    // Pre:  none
    // Post: returns $spec's entries when it is a map (or []) keyed by variant names (HANDLE); records errors
    private function namedVariantMap(mixed $spec, string $path): array
    {
        if (!is_array($spec) || ($spec !== [] && array_is_list($spec))) {
            $this->error($path, 'invalid_type', 'Expected a map of variant name => overrides.');

            return [];
        }
        $entries = [];
        foreach ($spec as $name => $value) {
            if (preg_match(self::HANDLE, (string) $name) !== 1) {
                $this->error("{$path}.{$name}", 'invalid_id', 'Variant names are kebab-case.');
                continue;
            }
            $entries[(string) $name] = $value;
        }

        return $entries;
    }

    // Pre:  $nodes is a normalized node list
    // Post: returns the ids of $nodes and their descendants, in pre-order
    private static function treeIds(array $nodes): array
    {
        $ids = [];
        foreach ($nodes as $node) {
            $ids[] = $node['id'];
            array_push($ids, ...self::treeIds($node['children']));
        }

        return $ids;
    }

    // Pre:  $name matches NAME
    // Post: returns $name as a sentence-case label: camelCase words split, first letter upper-cased
    //       ('mobileMenuOpen' → 'Mobile menu open')
    private static function humanize(string $name): string
    {
        return ucfirst(strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', $name)));
    }

    // Pre:  none
    // Post: returns $value if it is a registry section id; records unknown_section and returns it otherwise
    private function section(mixed $value, string $path): ?string
    {
        $value = $this->string($value, $path);
        if ($value !== null && !in_array($value, array_column($this->registry->sections(), 'id'), true)) {
            $this->error($path, 'unknown_section', "No registry section '{$value}'.");
        }

        return $value;
    }

    // Pre:  none
    // Post: returns $spec's entries when it is a map (or []) whose keys match NAME; records errors and
    //       skips bad keys
    private function namedMap(mixed $spec, string $path): array
    {
        if (!is_array($spec) || ($spec !== [] && array_is_list($spec))) {
            $this->error($path, 'invalid_type', 'Expected a map of name => definition.');

            return [];
        }
        $entries = [];
        foreach ($spec as $name => $value) {
            if (preg_match(self::NAME, (string) $name) !== 1) {
                $this->error("{$path}.{$name}", 'invalid_id', 'Names match ' . self::NAME . '.');
                continue;
            }
            $entries[(string) $name] = $value;
        }

        return $entries;
    }

    // Pre:  none
    // Post: returns true if $value is a non-list array (an empty array counts as a map); records
    //       invalid_type at $path otherwise
    private function isMap(mixed $value, string $path): bool
    {
        if (is_array($value) && ($value === [] || !array_is_list($value))) {
            return true;
        }
        $this->error($path, 'invalid_type', 'Expected a map.');

        return false;
    }

    // Pre:  none
    // Post: records unknown_key for each key of $map outside $allowed and missing_key for each $required
    //       key $map lacks, at '<path>.<key>'
    private function checkKeys(array $map, array $allowed, string $path, array $required = []): void
    {
        foreach (array_keys($map) as $key) {
            if (!in_array((string) $key, $allowed, true)) {
                $this->error(self::join($path, (string) $key), 'unknown_key', "Unknown key '{$key}'; allowed: " . implode(', ', $allowed) . '.');
            }
        }
        foreach ($required as $key) {
            if (!array_key_exists($key, $map)) {
                $this->error(self::join($path, $key), 'missing_key', "Missing key '{$key}'.");
            }
        }
    }

    // Pre:  $pattern is null or a PCRE pattern; $code is the error code of a pattern mismatch
    // Post: returns $value when it is a non-empty string matching $pattern, null when it is null and
    //       $nullable; records invalid_type / $code and returns null otherwise
    private function string(mixed $value, string $path, ?string $pattern = null, string $code = 'invalid_value', bool $nullable = false): ?string
    {
        if ($value === null && $nullable) {
            return null;
        }
        if (!is_string($value) || $value === '') {
            $this->error($path, 'invalid_type', $nullable ? 'Expected null or a non-empty string.' : 'Expected a non-empty string.');

            return null;
        }
        if ($pattern !== null && preg_match($pattern, $value) !== 1) {
            $this->error($path, $code, "'{$value}' does not match {$pattern}.");

            return null;
        }

        return $value;
    }

    // Pre:  none
    // Post: returns $value when it is in $allowed (or null and $nullable); records invalid_value and
    //       returns null otherwise
    private function enum(mixed $value, string $path, array $allowed, bool $nullable = false): ?string
    {
        if ($value === null && $nullable) {
            return null;
        }
        if (!in_array($value, $allowed, true)) {
            $this->error($path, 'invalid_value', 'Expected ' . ($nullable ? 'null or ' : '') . 'one of: ' . implode(', ', $allowed) . '.');

            return null;
        }

        return $value;
    }

    // Pre:  none
    // Post: returns $value when it is a boolean; records invalid_type and returns false otherwise
    private function bool(mixed $value, string $path): bool
    {
        if (!is_bool($value)) {
            $this->error($path, 'invalid_type', 'Expected a boolean.');

            return false;
        }

        return $value;
    }

    // Pre:  none
    // Post: appends ['path', 'code', 'message'] to the errors of the load in progress, unless $path already
    //       has a missing_key error (a missing required key is reported once, not again by its type check)
    private function error(string $path, string $code, string $message): void
    {
        $path = $path === '' ? '(root)' : $path;
        foreach ($this->errors as $error) {
            if ($error['path'] === $path && $error['code'] === 'missing_key') {
                return;
            }
        }
        $this->errors[] = ['path' => $path, 'code' => $code, 'message' => $message];
    }

    // Pre:  none
    // Post: returns '<path>.<key>', or $key alone when $path is empty
    private static function join(string $path, string $key): string
    {
        return $path === '' ? $key : "{$path}.{$key}";
    }
}
