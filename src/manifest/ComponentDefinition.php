<?php

namespace celo4ever\fieldslibrary\manifest;

use celo4ever\fieldslibrary\controls\Registry;

// A loaded, validated component manifest (docs/specs/P2-CONTRACTS.md §1.4). ManifestLoader is the only
// producer; the data is already normalized, so every accessor is a plain read.
//
// Node shape (every key always present): id, label, tag, profile, controls, hidden, initial (null, or {style,
// extra}: what a new preset starts with on the node), background, item (P10: a card whose hover the nodes
// inside it may follow), styleRef, defaultStyle, sample, viewport, fragment (name of the fragment that
// produced it, or null), allowedGroups (resolved list), children (same shape). variants() and variant() keep
// the tree; nodes() flattens it in tree (pre-)order, the order settings nodes are canonicalized in.
/** @internal */
final class ComponentDefinition
{
    // The Craft icon a component whose manifest declares none (a site's own, an import) is listed with, by category.
    public const CATEGORY_ICONS = ['modules' => 'cube', 'sections' => 'layer-group', 'globals' => 'earth-americas', 'styles' => 'palette'];

    // The top-level keys of toArray() whose value is a name-keyed map, encoded as JSON objects even when
    // empty.
    private const MAP_KEYS = ['props', 'toggles', 'options', 'refs', 'samples', 'variants'];

    // The tags a text may take instead of its manifest's (P12, docs/specs/P12-HEADING-TAGS.md): every heading
    // level and the paragraph. All are blocks with the same reset, so a choice changes the page's outline and
    // never the look.
    public const TEXT_TAGS = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p'];

    // The phrasing elements a text may hold as child nodes and still take another of TEXT_TAGS (P12): every
    // heading level and the paragraph take phrasing content only, so the FAQ question's heading, which holds
    // its toggle button, is as free to change level as a plain text.
    public const PHRASING_TAGS = ['a', 'abbr', 'b', 'br', 'button', 'code', 'em', 'i', 'img', 'input', 'label', 'mark', 'picture', 'small', 'span', 'strong', 'sub', 'sup', 'svg', 'time'];

    // The bundled field («Title tag») through which a block chooses its component's main heading's tag (P12);
    // empty keeps the preset's.
    public const HEADING_FIELD = 'fl_heading_tag';

    /** @var array<string, array<string, array>> variant => node id => flat node (no children, plus 'parent') */
    private array $index = [];

    /** @var array<string, array<string, list<string>>> variant => id of every node with children => their tags */
    private array $childTags = [];

    // Pre:  $data is the normalized manifest ManifestLoader builds: handle, name, description, category, icon,
    //       settingsVersion, craft, props, toggles, options, refs, samples, variants, editor, heading
    // Post: the definition holds $data unchanged and indexes every variant's nodes by id
    public function __construct(private readonly array $data, private readonly ?string $dir = null)
    {
        foreach ($data['variants'] as $variant => $def) {
            $this->index[$variant] = [];
            $this->indexNodes((string) $variant, $def['nodes'], null);
        }
    }

    // Pre:  none
    // Post: returns the kebab-case component handle
    public function handle(): string
    {
        return $this->data['handle'];
    }

    // Pre:  none
    // Post: returns the display name
    public function name(): string
    {
        return $this->data['name'];
    }

    // Pre:  none
    // Post: returns the one-sentence description of what the component shows, or null when the manifest gives none
    public function description(): ?string
    {
        return $this->data['description'] ?? null;
    }

    // Pre:  none
    // Post: returns 'modules', 'sections', 'globals' or 'styles'
    public function category(): string
    {
        return $this->data['category'];
    }

    // Pre:  none
    // Post: returns the icon name (the handle when the manifest gives none)
    public function icon(): string
    {
        return $this->data['icon'];
    }

    // Pre:  none
    // Post: returns the Craft icon the manifest declares for the CP's sidebar (a name of Craft's icon set), or null
    public function cpIcon(): ?string
    {
        return $this->data['cpIcon'] ?? null;
    }

    // Pre:  none
    // Post: returns the Craft icon the CP's sidebar lists the component with: its cpIcon(), else its category's
    //       (CATEGORY_ICONS), else the modules'
    public function sidebarIcon(): string
    {
        return $this->cpIcon() ?? self::CATEGORY_ICONS[$this->category()] ?? self::CATEGORY_ICONS['modules'];
    }

    // Pre:  none
    // Post: returns the settings schema version (>= 1)
    public function settingsVersion(): int
    {
        return $this->data['settingsVersion'];
    }

    // Pre:  none
    // Post: returns ['entryType', 'engine', 'presetField', 'global'], each a string or null
    public function craft(): array
    {
        return $this->data['craft'];
    }

    // Pre:  none
    // Post: returns the directory the manifest was loaded from, or null for an in-memory manifest
    public function dir(): ?string
    {
        return $this->dir;
    }

    // Pre:  none
    // Post: returns variant name => ['label', 'nodes' => node tree, 'blocks'] in manifest order
    public function variants(): array
    {
        return $this->data['variants'];
    }

    // Pre:  none
    // Post: returns the variant names in manifest order
    public function variantNames(): array
    {
        return array_map('strval', array_keys($this->data['variants']));
    }

    // Pre:  none
    // Post: returns true if $name is a variant of this component
    public function hasVariant(string $name): bool
    {
        return isset($this->index[$name]);
    }

    // Pre:  none
    // Post: returns the Twig blocks variant $name declares, the ones a site template extending it through
    //       _fl-original may override (P3-CONTRACTS §1); [] for an unknown variant
    public function blocks(string $variant): array
    {
        return $this->data['variants'][$variant]['blocks'] ?? [];
    }

    // Pre:  none
    // Post: returns true when variant $name is drawn on a layer above the page, out of its flow (a popup): it takes no
    //       place in the page's image order and no Table of contents lists it; false otherwise and for an unknown one
    public function isLayer(string $variant): bool
    {
        return ($this->data['variants'][$variant]['layer'] ?? false) === true;
    }

    // Pre:  none
    // Post: returns ['label', 'nodes' => node tree, 'blocks', 'layer', 'icon', 'cpIcon'] of variant $name, or null if there
    //       is no such variant
    public function variant(string $name): ?array
    {
        return $this->data['variants'][$name] ?? null;
    }

    // Pre:  none
    // Post: returns the nodes of $variant flattened in tree pre-order, each without 'children' and with
    //       'parent' (the parent node id, null for a root); [] for an unknown variant
    /** @return list<array> */
    public function nodes(string $variant): array
    {
        return array_values($this->index[$variant] ?? []);
    }

    // Pre:  none
    // Post: returns the node ids of $variant in tree pre-order; [] for an unknown variant
    public function nodeIds(string $variant): array
    {
        return array_map('strval', array_keys($this->index[$variant] ?? []));
    }

    // Pre:  none
    // Post: returns node $id of $variant as in nodes() (flat, with 'parent'), or null if the variant or
    //       node is unknown
    public function node(string $variant, string $id): ?array
    {
        return $this->index[$variant][$id] ?? null;
    }

    // Pre:  none
    // Post: returns the tags node $id of $variant may take (TEXT_TAGS): a text (choosableText()); [] for any
    //       other node (a rich text's div, a link, a wrapper), whose tag is fixed, or an unknown one
    public function tagChoices(string $variant, string $id): array
    {
        $node = $this->index[$variant][$id] ?? null;

        return $node !== null && self::choosableText($node['tag'], $this->childTags[$variant][$id] ?? []) ? self::TEXT_TAGS : [];
    }

    // Pre:  $nodes are a variant's nodes as nodes() gives them (flattened, each with 'tag' and 'parent')
    // Post: returns whether the variant renders one element: a single root, it and every node under it a phrasing
    //       element (PHRASING_TAGS), as a button or a link style is with its icon (P13), so the listing shows it as
    //       that element rather than as a page
    public static function rendersElement(array $nodes): bool
    {
        $roots = array_filter($nodes, static fn (mixed $node): bool => is_array($node) && ($node['parent'] ?? null) === null);
        $phrasing = array_filter($nodes, static fn (mixed $node): bool => is_array($node) && in_array($node['tag'] ?? null, self::PHRASING_TAGS, true));

        return count($roots) === 1 && count($phrasing) === count($nodes);
    }

    // Pre:  $childTags are the tags of the node's child nodes
    // Post: returns true for a text that may take another tag (P12): its tag is one of TEXT_TAGS and each of
    //       its child nodes, if any, is a phrasing element (PHRASING_TAGS), which every one of them may hold
    public static function choosableText(?string $tag, array $childTags): bool
    {
        return in_array($tag, self::TEXT_TAGS, true) && array_diff($childTags, self::PHRASING_TAGS) === [];
    }

    // Pre:  none
    // Post: returns the id of the component's main heading (P12), whose tag a block may choose
    //       (fl_heading_tag), or null when the manifest names none
    public function heading(): ?string
    {
        return $this->data['heading'] ?? null;
    }

    // Pre:  none
    // Post: returns whether the manifest marks node $id of $variant 'item' itself (a list item, a card: the node that
    //       takes the first and last item looks, Registry::POSITION_STATES)
    public function isItem(string $variant, string $id): bool
    {
        return ($this->index[$variant][$id]['item'] ?? false) === true;
    }

    // Pre:  none
    // Post: returns the id of the closest node strictly above node $id of $variant that the manifest marks
    //       'item' (P10: the item whose hover the node's item hover follows), or null when there is none
    public function itemOf(string $variant, string $id): ?string
    {
        for ($at = $this->index[$variant][$id]['parent'] ?? null; $at !== null; $at = $this->index[$variant][$at]['parent'] ?? null) {
            if ($this->index[$variant][$at]['item'] ?? false) {
                return (string) $at;
            }
        }

        return null;
    }

    // Pre:  none
    // Post: returns the ids of the nodes strictly above node $id of $variant, the closest first ([] for a root or an
    //       unknown node)
    public function ancestorsOf(string $variant, string $id): array
    {
        $ids = [];
        for ($at = $this->index[$variant][$id]['parent'] ?? null; $at !== null; $at = $this->index[$variant][$at]['parent'] ?? null) {
            $ids[] = (string) $at;
        }

        return $ids;
    }

    // Pre:  none
    // Post: returns the id of the closest node strictly above node $id of $variant that the manifest marks 'field' (a
    //       form field, whose field states the node's values follow, Registry::FIELD_STATES), or null when there is none
    public function fieldOf(string $variant, string $id): ?string
    {
        for ($at = $this->index[$variant][$id]['parent'] ?? null; $at !== null; $at = $this->index[$variant][$at]['parent'] ?? null) {
            if ($this->index[$variant][$at]['field'] ?? false) {
                return (string) $at;
            }
        }

        return null;
    }

    // Pre:  none
    // Post: returns the control groups node $id of $variant allows, in priority order; null if the
    //       variant or node is unknown
    public function allowedGroups(string $variant, string $id): ?array
    {
        return $this->index[$variant][$id]['allowedGroups'] ?? null;
    }

    // Pre:  none
    // Post: returns the raw settings a new preset of $variant starts from: every node's initial style and extra
    //       tokens, and the visibility of every node the manifest marks 'hidden' set to hidden (P8); nothing
    //       else; [] for an unknown variant or one with neither
    public function initialSettings(string $variant): array
    {
        $nodes = [];
        foreach ($this->index[$variant] ?? [] as $id => $node) {
            $style = $node['initial']['style'] ?? [];
            if ($node['hidden']) {
                $style['visibility'] = 'hidden';
            }
            $settings = $style === [] ? [] : ['style' => $style];
            if (($node['initial']['extra'] ?? null) !== null) {
                $settings['extra'] = $node['initial']['extra'];
            }
            if ($settings !== []) {
                $nodes[$id] = $settings;
            }
        }

        return $nodes === [] ? [] : ['nodes' => $nodes];
    }

    // Pre:  none
    // Post: returns name => ['label', 'default' (bool), 'section', 'node' (owner node ids)] in manifest
    //       order, fragment-declared toggles after the manifest's own
    public function toggles(): array
    {
        return $this->data['toggles'];
    }

    // Pre:  none
    // Post: returns toggle name => default value, in toggles() order
    public function toggleDefaults(): array
    {
        return array_map(static fn (array $toggle): bool => $toggle['default'], $this->data['toggles']);
    }

    // Pre:  none
    // Post: returns name => ['label', 'values' => list<['value', 'label']>, 'default', 'section', 'node']
    public function options(): array
    {
        return $this->data['options'];
    }

    // Pre:  none
    // Post: returns name => ['label', 'component', 'overridableBy', 'node']
    public function refs(): array
    {
        return $this->data['refs'];
    }

    // Pre:  none
    // Post: returns name => ['label']
    public function samples(): array
    {
        return $this->data['samples'];
    }

    // Pre:  none
    // Post: returns prop key => ['type', 'label', 'source', 'placeholder', 'sample', 'resolver',
    //       'fragment'], fragment uses expanded in place
    public function props(): array
    {
        return $this->data['props'];
    }

    // Pre:  none
    // Post: returns the normalized editor block: 'previewStates' => list<['key', 'label']>, 'repeat' =>
    //       null|['prop', 'default', 'min', 'max'], 'variants' => variant => ['repeat'?, 'placeholders'?],
    //       'serverNodes' => list<node id>, 'tabs' => bool, 'active' => list<node id>, 'states' => runtime state =>
    //       list<node id>
    public function editor(): array
    {
        return $this->data['editor'];
    }

    // Pre:  none
    // Post: returns whether the component is a tabs component (docs/figma/J6-TABS.md): its nodes may use the
    //       active states (Registry::TABS_STATES)
    public function tabs(): bool
    {
        return ($this->data['editor']['tabs'] ?? false) === true;
    }

    // Pre:  $state is one of Registry::TABS_STATES
    // Post: returns whether node $nodeId may use $state: 'activeTab' (inside the active tab) in a tabs component only;
    //       'active' in a tabs component, or on a node its runtime marks active (editor.active, a pricing block's
    //       switch buttons)
    public function takesActiveState(string $state, string $nodeId): bool
    {
        return $this->tabs() || ($state === Registry::ACTIVE && in_array($nodeId, $this->data['editor']['active'] ?? [], true));
    }

    // Pre:  $state is one of Registry::RUNTIME_STATES
    // Post: returns whether node $nodeId may use $state: the manifest's editor.states names it for that state
    public function takesRuntimeState(string $state, string $nodeId): bool
    {
        return in_array($nodeId, $this->data['editor']['states'][$state] ?? [], true);
    }

    // Pre:  none
    // Post: returns the editor values that apply to $variant (MAN1): 'previewStates' (the component's),
    //       'repeat' (the variant's merged repeat when it declares one, else the component's) and
    //       'placeholders' (prop key => preview value the variant overrides, [] when none)
    public function editorFor(string $variant): array
    {
        $editor = $this->data['editor'];
        $own = $editor['variants'][$variant] ?? [];

        return [
            'previewStates' => $editor['previewStates'],
            'repeat' => array_key_exists('repeat', $own) ? $own['repeat'] : $editor['repeat'],
            'placeholders' => $own['placeholders'] ?? [],
        ];
    }

    // Pre:  none
    // Post: returns the preview state names in manifest order
    public function previewStateKeys(): array
    {
        return array_column($this->data['editor']['previewStates'], 'key');
    }

    // Pre:  none
    // Post: returns true when node $id's markup depends on its own compiled classes (editor.serverNodes),
    //       so a style change on it needs a server render
    public function isServerNode(string $id): bool
    {
        return in_array($id, $this->data['editor']['serverNodes'], true);
    }

    // Pre:  none
    // Post: returns the normalized manifest as plain PHP arrays (variants keep the node tree); feeding it
    //       back to ManifestLoader::fromArray() is not supported, since nodes carry derived keys
    public function toArray(): array
    {
        return $this->data;
    }

    // Pre:  none
    // Post: returns toArray() with the name-keyed maps (MAP_KEYS, and editor.variants and editor.states) as \stdClass,
    //       so json_encode() writes an empty one as {} rather than []
    public function toJsonValue(): \stdClass
    {
        $value = $this->data;
        foreach (self::MAP_KEYS as $key) {
            $value[$key] = (object) $value[$key];
        }
        $value['editor']['variants'] = (object) $value['editor']['variants'];
        $value['editor']['states'] = (object) $value['editor']['states'];

        return (object) $value;
    }

    // Pre:  $nodes is a normalized node list of $variant; $parent is their parent id
    // Post: every node of $nodes and their descendants is in $this->index[$variant], in pre-order
    private function indexNodes(string $variant, array $nodes, ?string $parent): void
    {
        foreach ($nodes as $node) {
            $flat = $node;
            unset($flat['children']);
            if ($node['children'] !== []) {
                $this->childTags[$variant][$node['id']] = array_column($node['children'], 'tag');
            }
            $flat['parent'] = $parent;
            $this->index[$variant][$node['id']] = $flat;
            $this->indexNodes($variant, $node['children'], $node['id']);
        }
    }
}
