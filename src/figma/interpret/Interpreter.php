<?php

namespace celo4ever\fieldslibrary\figma\interpret;

use celo4ever\fieldslibrary\figma\extract\SetFingerprint;
use celo4ever\fieldslibrary\figma\toolkit\Box;
use celo4ever\fieldslibrary\figma\toolkit\CmsDeclaration;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\toolkit\Links;
use celo4ever\fieldslibrary\figma\toolkit\Naming;
use celo4ever\fieldslibrary\figma\toolkit\TagMark;
use celo4ever\fieldslibrary\figma\translate\Mapping;

/**
 * Interpret (docs/figma/CONTRACTS.md §3): a figma-snapshot@1 → a figma-structure@1 document, the node tree
 * the component will have. It picks the variants that are the component's versions (Versions), keeps the layers
 * that will be nodes (Layers), aligns the versions into one tree (LayerTree), gives each node an id, a role and a
 * tag, and keeps its Figma properties normalized per breakpoint (Normalize). Then it records the looks the design
 * declares on that tree: the component's hover (ComponentHover), a card's own hover (ItemHovers) and the active
 * tab (Tabs), and collapses the lists (Lists). Pure.
 *
 * Versions: a variant property named Breakpoint (or Device, Viewport, Screen) gives one version per option,
 * Mobile → base, Tablet → md, Laptop and Desktop → lg, Wide → xl (docs/internal/figma/PLAN.md D7), and Desktop → xl beside a
 * Laptop (DESIGN-CONTRACT §5.1); every other property stays at its first option. Without one, the default variant
 * is the only version, at base. The versions' layers are matched by their path (LayerPaths); the tree is the union,
 * in the order of the widest version. A node keeps a Figma layer and its properties for each breakpoint it exists
 * in; where it is missing, Translate hides it.
 *
 * Roles: container, text, button (an instance of a button or link component, which its set's description
 * declares, CMS: button or CMS: link, or map.json maps: C5), image (a shape with an image fill) and shape (a
 * rectangle or ellipse with a plain or gradient fill: a decorative element with no content). Any other instance is a
 * container, walked like a frame. One whose set is named like a button stops the plan (interpret.button.unmapped)
 * until its set declares what it is (a button, a link, an icon, or CMS: container) or the import's overrides give it
 * the role container: its name decides nothing but that question. A layer named like media that draws a stand-in and
 * holds no media fill is reported too (interpret.media.undeclared), its name changing nothing else.
 *
 * Overrides (overrides.json 'interpret.nodes', keyed by Figma layer id, any version's) set a node's id,
 * label, role ('container', 'text', 'button', 'image', 'shape', or 'drop' to leave the layer out) or tag.
 *
 * @internal
 */
final class Interpreter
{
    public const SCHEMA = 'figma-structure@1';

    public const ROOT_ID = 'section';

    // A set or component name that reads like a button's or a link's. It never makes a button, which only its
    // description's CMS line or map.json declares (C5, Mapping::declaresButton()): an instance so named that declares
    // neither that nor CMS: container is the error interpret.button.unmapped, since silence would import a menu's
    // links as texts.
    public const BUTTON_NAME = '/\b(button|btn|cta|link)\b/i';

    // A layer name that reads like media. It never makes a media field, which only an image or video fill declares
    // (C3): a layer so named that paints a stand-in and holds no such fill gets the warning interpret.media.undeclared.
    public const MEDIA_NAME = '/\b(video|image|img|photo|picture|poster|thumbnail|media|illustration|screenshot|mockup|placeholder|avatar|logo)s?\b/i';

    // The shapes an image fill loses the outline of, by the name a report gives them: an image draws in its box,
    // which only a rectangle's outline is, or an ellipse's (Paint's paint.ellipse rounds it).
    private const SHAPE_NAMES = ['VECTOR' => 'vector', 'STAR' => 'star', 'BOOLEAN_OPERATION' => 'boolean shape', 'REGULAR_POLYGON' => 'polygon', 'LINE' => 'line'];

    // The version names, map.json's over the contract's (D7).
    private readonly Versions $versions;

    // map.json, which declares the instances that are buttons and links (C5).
    private readonly Mapping $mapping;

    private readonly Layers $layers;

    private readonly ItemHovers $itemHovers;

    private readonly Tabs $tabs;

    private readonly Menu $menu;

    private readonly Scroll $scroll;

    // Pre:  $versions maps a design system's version option names to registry breakpoints (map.json's
    //       'versions', D7), or [] for Versions::VERSION_BREAKPOINTS alone; $mapping is map.json (none by default)
    // Post: the interpreter reads versions through them (Versions), and takes as buttons the instances $mapping
    //       declares
    public function __construct(array $versions = [], ?Mapping $mapping = null)
    {
        $this->versions = new Versions($versions);
        $this->mapping = $mapping ?? new Mapping();
        $this->layers = new Layers($this->mapping);
        $this->itemHovers = new ItemHovers($this->layers);
        $this->tabs = new Tabs($this->versions, $this->layers);
        $this->menu = new Menu($this->versions, $this->layers, $this->tabs);
        $this->scroll = new Scroll($this->versions, $this->layers);
    }

    // Pre:  $snapshot is a figma-snapshot@1 document; $handle is the component handle and $name its display
    //       name; $overrides is overrides.json's 'interpret' section ({nodes: {<figmaId>: {…}}}) or []
    //       $style is a style combination of styleVariants() ({<property>: option}), or [] for the default
    // Post: returns the figma-structure@1 document: {schema, handle, name, source, versions {<bp>: nodeId},
    //       root, nodes (pre-order), issues}: source.fingerprint is the snapshot's, or SetFingerprint::of() it
    //       when it has none; with 'style' {name, properties} when the component has style properties (I4i); a header that scrolls (C19) has 'scroll' {property, options, hide} and its root 'scrolled' (Scroll); a global laid over the first section (C21) 'overlay' true (overlay()); a node that changes in the component's hover variant has 'hover', and the
    //       document 'hover' {transition {type, ms, easing}} when the version's prototype animates into it; a set
    //       with no variant (no component in it) has no version and no node, and the error interpret.versions.none
    public function interpret(array $snapshot, string $handle, string $name, array $overrides = [], array $style = []): array
    {
        $issues = new Issues();
        $nodeOverrides = is_array($overrides['nodes'] ?? null) ? $overrides['nodes'] : [];
        // The import fingerprint is the pulled set's, taken before show() reveals the item hovers in its trees; a
        // snapshot pulled before the fingerprint existed, or under another scheme, gets it here (ASSEMBLY-LINE §4).
        $stored = $snapshot['source']['fingerprint'] ?? null;
        $fingerprint = is_string($stored) && str_starts_with($stored, SetFingerprint::scheme() . ':') ? $stored : SetFingerprint::of($snapshot);
        if ($snapshot['variants'] === []) {
            // A set with no component in it: no version to read, so the plan has no node and stops at its error.
            $issues->add('interpret.versions.none', Issues::ERROR, null, "“{$snapshot['root']['name']}” holds no component, so it has no version to import: add its variants in Figma, or point the import at a component.");

            return ['schema' => self::SCHEMA, 'handle' => $handle, 'name' => $name, 'source' => array_replace($snapshot['source'], ['fingerprint' => $fingerprint]) + ['rootName' => $snapshot['root']['name']], 'versions' => [], 'root' => self::ROOT_ID, 'nodes' => [], 'issues' => $issues->all()];
        }
        $snapshot = $this->itemHovers->show($snapshot);
        [$versions, $hovers] = $this->versions->choose($snapshot, $style, $issues);

        // Each version's kept layers, keyed by path, in pre-order; the same for each version's hover variant,
        // walked quietly: ComponentHover::mark() reports how they differ.
        $layers = [];
        foreach ($versions as $bp => $variant) {
            $layers[$bp] = $this->layers->of($variant, $snapshot, $nodeOverrides, $bp, count($versions) > 1, $issues);
        }
        $hoverLayers = array_map(fn (array $variant): array => $this->layers->of($variant, $snapshot, $nodeOverrides, 'hover', false, null), $hovers);
        [$layers, $hoverOnly] = ComponentHover::reveal($layers, $hoverLayers);
        // A Scrolled variant compares with its version as Figma draws both, before a menu's panel joins the version.
        $drawn = $layers;
        $tabs = $this->tabs->read($snapshot, $style, $nodeOverrides, $layers, $issues);
        $layers = $tabs['layers'] ?? $layers;
        $menu = $this->menu->read($snapshot, $style, $nodeOverrides, $layers, $issues);
        $layers = $menu['layers'] ?? $layers;
        $scroll = $this->scroll->read($snapshot, $style, $nodeOverrides, $drawn, $issues);
        $overlay = self::overlay($snapshot, $versions, $issues);
        $reference = (string) array_key_last($versions);
        // The widest version's whole tree, hidden layers included, orders the union as Figma does: a layer only a
        // narrower version shows (a phone's menu) keeps its place among its siblings.
        $order = array_values(array_filter(
            Layers::union($layers + ['tree' => Layers::tree($versions[$reference]['tree'])], 'tree'),
            static fn (string $path): bool => array_filter($layers, static fn (array $version): bool => isset($version[$path])) !== [],
        ));
        [$nodes, $ids] = $this->nodes($order, $layers, $reference, $name, $snapshot, $issues, $menu['panel'] ?? null);
        $nodes = self::versionOrder($nodes, $layers, $ids);
        $tree = new LayerTree($layers, $order, $ids);
        foreach (array_keys($hoverOnly) as $path) {
            $nodes[$ids[$path]]['hoverOnly'] = true;
        }
        $nodes = ComponentHover::mark($nodes, $tree, $hoverLayers, $snapshot, $issues);
        $nodes = $this->itemHovers->mark($nodes, $tree, $snapshot, $nodeOverrides, $issues);
        if ($tabs !== null) {
            $nodes = Tabs::mark($nodes, $tree, $tabs, $snapshot, $issues);
        }
        if ($menu !== null) {
            $nodes = Menu::mark($nodes, $tree, $menu, $snapshot);
        }
        if ($scroll !== null) {
            $nodes = Scroll::mark($nodes, $tree, $scroll, $snapshot, $issues);
        }
        $nodes = Lists::collapse($nodes, $issues);
        $nodes = LanguageSwitcher::collapse($nodes, $snapshot);
        $nodes = Menu::mirror($nodes, $issues);
        Menu::rows($nodes, $issues);
        $this->unmappedButtons($nodes, $snapshot, $nodeOverrides, $issues);
        $nodes = self::videoSlots($nodes, $issues);
        $nodes = self::linkBoxes($nodes, $issues);
        self::undeclaredMedia($nodes, $issues);
        // A panel list's item k shows only in tab k: in the default version (tab 1) the others are hidden, so
        // they have no box to verify there.
        foreach ($nodes as $id => $node) {
            if (isset($node['tab']['panel']) && is_array($node['list'] ?? null)) {
                foreach (array_keys($node['list']['items']) as $i) {
                    if ($i > 0) {
                        $nodes[$id]['list']['items'][$i]['boxes'] = [];
                    }
                }
            }
        }
        $nodes = self::tagged($nodes, $issues);

        $chosen = $versions[$reference];
        // The component's own hover is timed by its prototype (C9): the version's change into its hover variant.
        $hoverTransition = ComponentHover::transition($versions, $hovers);

        return [
            'schema' => self::SCHEMA,
            'handle' => $handle,
            'name' => $name,
            'source' => array_replace($snapshot['source'], ['fingerprint' => $fingerprint]) + [
                'rootName' => $snapshot['root']['name'],
                'variant' => $chosen['name'],
                'image' => $chosen['image'],
                'images' => array_map(static fn (array $variant): string => $variant['image'], $versions),
            ] + ($hovers === [] ? [] : ['hoverImages' => array_map(static fn (array $variant): string => $variant['image'], $hovers)])
                + (($tabs['images'] ?? []) === [] ? [] : ['tabImages' => $tabs['images']])
                + (($menu['images'] ?? []) === [] ? [] : ['menuImages' => $menu['images']])
                + (($items = ItemHovers::images($nodes)) === [] ? [] : ['itemHoverImages' => $items]),
            'versions' => array_map(static fn (array $variant): string => $variant['nodeId'], $versions),
        ] + self::styleOf($snapshot, $style) + self::properties($snapshot) + ($tabs === null ? [] : ['tabs' => ['property' => $tabs['property'], 'options' => $tabs['options'], 'activation' => $tabs['activation']] + ($tabs['transition'] === null ? [] : ['transition' => $tabs['transition']])])
            + ($menu === null ? [] : ['menu' => ['property' => $menu['property'], 'options' => $menu['options']] + array_filter(['transition' => $menu['transition'], 'closing' => $menu['closing']], static fn (?array $animation): bool => $animation !== null)])
            + ($scroll === null ? [] : ['scroll' => ['property' => $scroll['property'], 'options' => $scroll['options'], 'hide' => $scroll['hide']]])
            + ($overlay ? ['overlay' => true] : [])
            + ($hoverTransition === null ? [] : ['hover' => ['transition' => $hoverTransition]])
            + (self::isGlobal($snapshot) ? ['global' => true] : []) + [
            'root' => self::ROOT_ID,
            'nodes' => array_values($nodes),
            'issues' => $issues->all(),
        ];
    }

    // Pre:  $snapshot is a figma-snapshot@1 document
    // Post: returns the tag the component's root renders as: a global's landmark, which its component set's name
    //       marks (DESIGN-CONTRACT C11: «Footer #footer», one of TagMark::LANDMARKS), else div: a module's root is
    //       the block's box inside the Section block's <section>, and a global without its landmark a box too. A
    //       mark the root may not take is the validator's contract.landmark
    public static function rootTag(array $snapshot): string
    {
        $mark = TagMark::of((string) $snapshot['root']['name']);

        return self::isGlobal($snapshot) && in_array($mark, TagMark::LANDMARKS, true) ? $mark : 'div';
    }

    // Pre:  $snapshot is a figma-snapshot@1 document
    // Post: returns whether its component declares itself a site global (the header, the footer) in its
    //       description, a line 'CMS: global' (DESIGN-CONTRACT C11, CmsDeclaration)
    public static function isGlobal(array $snapshot): bool
    {
        return CmsDeclaration::declares($snapshot['root']['description'] ?? null, CmsDeclaration::GLOBAL);
    }

    // Pre:  $snapshot is a figma-snapshot@1 document; $kept are the handles its presets already have, the presets of the
    //       import's figma.lock.json (handle => {<breakpoint>: the variant's node id})
    // Post: returns every combination of its style properties (the variant properties that name neither the
    //       versions nor a state, I4i) that a variant has, but the default one (each at its first option), in
    //       variant order: [{handle, name, properties {<property>: option}}]; the name joins the options with
    //       ' · '. A combination whose variants include every variant of a kept handle keeps that handle, since a
    //       variant keeps its node id when its option is renamed in Figma (so its preset keeps its uid); any other
    //       takes the name's kebab case, unique among the handles taken and never 'default'. A combination whose
    //       handle $dropped lists is left out: the site deleted its preset (overrides.json interpret.presets.<handle>
    //       drop), so no import brings it back
    public static function styleVariants(array $snapshot, array $kept = [], array $dropped = []): array
    {
        $style = Versions::styleProperties($snapshot['root']['properties']);
        $default = array_map(static fn (array $options): ?string => $options[0] ?? null, $style);
        $combinations = [];
        foreach ($snapshot['variants'] as $variant) {
            $combination = array_map(static fn (string $property): ?string => $variant['properties'][$property] ?? null, array_combine(array_keys($style), array_keys($style)));
            if ($style === [] || in_array(null, $combination, true) || $combination === $default) {
                continue;
            }
            $key = json_encode($combination, JSON_THROW_ON_ERROR);
            $combinations[$key] ??= ['properties' => $combination, 'nodeId' => (string) $variant['nodeId'], 'variants' => []];
            $combinations[$key]['variants'][] = (string) $variant['nodeId'];
        }
        $handles = [];
        foreach ($combinations as $key => $combination) {
            foreach ($kept as $handle => $versions) {
                $ids = is_array($versions) ? array_map('strval', array_values($versions)) : [];
                if ($handle !== 'default' && $ids !== [] && !in_array((string) $handle, $handles, true) && array_diff($ids, $combination['variants']) === []) {
                    $handles[$key] = (string) $handle;
                    break;
                }
            }
        }
        $taken = ['default', ...array_values($handles)];
        $out = [];
        foreach ($combinations as $key => $combination) {
            $name = implode(' · ', $combination['properties']);
            if (!isset($handles[$key])) {
                $handles[$key] = Naming::unique(Naming::kebab($name, $combination['nodeId']), $taken);
                $taken[] = $handles[$key];
            }
            if (!in_array($handles[$key], $dropped, true)) {
                $out[] = ['handle' => $handles[$key], 'name' => $name, 'properties' => $combination['properties']];
            }
        }

        return $out;
    }

    // Pre:  as interpret()
    // Post: returns ['style' => {name, properties}] for the style combination interpreted (the default when
    //       $style is []), or [] when the component has no style properties
    // Pre:  $snapshot is a figma-snapshot@1 document; $versions this style's variants, breakpoint => variant
    // Post: returns whether this style lays over the page's first section (C21): the set's description, or the own
    //       description of one of its variants, declares CMS: overlay; on a set that is no global (C11) the
    //       declaration is the error contract.overlay and false
    private static function overlay(array $snapshot, array $versions, Issues $issues): bool
    {
        $declared = CmsDeclaration::declares($snapshot['root']['description'] ?? null, CmsDeclaration::OVERLAY)
            || array_filter($versions, static fn (array $variant): bool => CmsDeclaration::declares($snapshot['components'][$variant['nodeId']]['description'] ?? null, CmsDeclaration::OVERLAY)) !== [];
        if ($declared && !self::isGlobal($snapshot)) {
            $issues->add('contract.overlay', Issues::ERROR, null, 'The component declares CMS: overlay, but only a global (CMS: global, C11) lays over the page: it stays in the flow (C21 · S1).',
                ['rule' => 'C21', 'step' => 'S1', 'fix' => 'Take the line CMS: overlay out, or declare the set a global with the line CMS: global.']);

            return false;
        }

        return $declared;
    }

    private static function styleOf(array $snapshot, array $style): array
    {
        $properties = Versions::styleProperties($snapshot['root']['properties']);
        if ($properties === []) {
            return [];
        }
        $combination = array_replace(array_map(static fn (array $options): ?string => $options[0] ?? null, $properties), array_intersect_key($style, $properties));

        return ['style' => ['name' => implode(' · ', $combination), 'properties' => $combination]];
    }

    // Pre:  $order is Layers::union()'s over $layers, breakpoint => (path => layer); $reference the widest
    //       breakpoint; $issues the structure's issues; $menuPanel the path of a menu's panel (C16), or null
    // Post: returns [id => structure node for every path, in $order, each with the properties of every breakpoint
    //       it exists in; path => node id]. A layer inside the menu panel is named in the menu's own namespace
    //       ('menuLinks'), so the bar it mirrors keeps the names, and the field uids, it had without a menu
    private function nodes(array $order, array $layers, string $reference, string $rootLabel, array $snapshot, Issues $issues, ?string $menuPanel = null): array
    {
        $ids = [];
        $nodes = [];
        $taken = [];
        // A button variant => the icon its first instance draws, against which every other instance of it is read.
        $buttonIcons = [];
        foreach ($order as $path) {
            $present = array_filter(array_map(static fn (array $version): ?array => $version[$path] ?? null, $layers));
            $styles = $snapshot['styles'];
            $first = $present[$reference] ?? reset($present);
            if ($first === false) {
                continue;
            }
            $override = [];
            foreach ($present as $layer) {
                $override += $layer['override'];
            }
            $parent = $first['parent'] === null ? null : $ids[$first['parent']];
            $clean = LayerPaths::clean((string) $first['node']['name']);
            $inMenu = $menuPanel !== null && $path !== $menuPanel && LayerPaths::within((string) $path, $menuPanel) && preg_match('/^menu\b/i', $clean) !== 1;
            $id = $parent === null ? self::ROOT_ID : Naming::unique(is_string($override['id'] ?? null) ? $override['id'] : Naming::camel($inMenu ? "Menu {$clean}" : $clean, $first['figmaId']), $taken);
            $taken[] = $id;
            $ids[$path] = $id;
            // A layer's mark declares a text's tag (C7); the root's tag is its set's (rootTag()).
            $mark = TagMark::of((string) $first['node']['name']);
            $hint = $parent === null ? self::rootTag($snapshot) : (in_array($mark, TagMark::TEXT, true) ? $mark : null);
            $roles = array_unique(array_column($present, 'role'));
            if (count($roles) > 1) {
                $issues->add('interpret.versions.role', Issues::WARNING, $id, "“{$clean}” is a " . implode(' in one version and a ', $roles) . " in another: it is imported as a {$first['role']}.", ['roles' => array_values($roles)]);
            }
            $entry = [
                'id' => $id,
                'figmaId' => array_map(static fn (array $layer): string => $layer['figmaId'], $present),
                'label' => is_string($override['label'] ?? null) ? $override['label'] : ($parent === null ? $rootLabel : $clean),
                'parent' => $parent,
                'children' => [],
                'role' => $first['role'],
                'tag' => is_string($override['tag'] ?? null) ? $override['tag'] : $hint,
                'size' => array_map(static fn (array $layer): array => Normalize::size($layer['node'], $layer['origin'], $layer['parentMode'] ?? null), $present),
            ];
            // A video slot's declarations (C17): its mark, and the layers its prototype plays («Play video»), in any
            // version; videoSlots() resolves them once every node has its id.
            if ($mark === 'video') {
                $entry['videoMark'] = true;
            }
            $plays = [];
            foreach ($present as $layer) {
                foreach ((array) ($layer['node']['interactions'] ?? []) as $interaction) {
                    foreach (is_array($interaction) ? (array) ($interaction['actions'] ?? []) : [] as $action) {
                        if (is_array($action) && ($action['type'] ?? null) === 'UPDATE_MEDIA_RUNTIME' && in_array($action['mediaAction'] ?? null, ['PLAY', 'TOGGLE_PLAY_PAUSE'], true) && is_string($action['destinationId'] ?? null)) {
                            $plays[$action['destinationId']] = true;
                        }
                    }
                }
            }
            if ($plays !== []) {
                $entry['playTargets'] = array_keys($plays);
            }
            // A layer whose click opens a link (C20), in any version; linkBoxes() checks it once every node has its id.
            foreach ($present as $layer) {
                $href = self::opensLink($layer['node']);
                if ($href !== null) {
                    $entry['href'] = $href;
                    break;
                }
            }
            // The component properties a layer is connected to (C3): the same in every version, so the first
            // version that has them gives them.
            foreach ($present as $layer) {
                $references = array_filter(array_intersect_key(is_array($layer['node']['componentPropertyReferences'] ?? null) ? $layer['node']['componentPropertyReferences'] : [], array_flip(['characters', 'visible', 'mainComponent'])), 'is_string');
                if ($references !== []) {
                    $entry['references'] = $references;
                    break;
                }
            }
            // A layer its BOOLEAN property hides in the design, and every layer inside it, is kept for the switch that
            // may show it (C3): it shows nowhere in Figma, so Verify expects it hidden, and its box is the one Figma
            // last laid it out at.
            if (($first['shown'] ?? true) === false) {
                $entry['shown'] = false;
            }
            self::checkConnections($entry, $present, $issues);
            // A layer Figma mirrors (the Footer's upside-down wordmark) keeps its mirror per version, and a turned
            // one its turn, clockwise as CSS turns, which Translate decides.
            $transforms = array_map(static fn (array $layer): ?array => Normalize::transform($layer['node']), $present);
            if (array_filter($transforms, static fn (?array $t): bool => $t !== null && ($t['x'] || $t['y'])) !== []) {
                $entry['flip'] = array_map(static fn (?array $t): array => ['x' => $t['x'] ?? false, 'y' => $t['y'] ?? false], $transforms);
            }
            $turns = array_filter(array_map(static fn (?array $t): float => (float) ($t['rotation'] ?? 0.0), $transforms), static fn (float $deg): bool => $deg !== 0.0);
            if ($turns !== []) {
                $entry['rotation'] = $turns;
            }
            $skewed = array_keys(array_filter($transforms, static fn (?array $t): bool => ($t['skew'] ?? false) === true));
            if ($skewed !== []) {
                $issues->add('interpret.layer.skewed', Issues::WARNING, $id, "“{$clean}” is skewed in Figma, which no group draws: it renders unskewed.", ['breakpoints' => array_map('strval', $skewed)]);
            }
            // A layer's explicit variable modes (a version's Font Size mode, J2) apply to its subtree.
            $modes = array_filter(array_map(static fn (array $layer): array => is_array($layer['node']['explicitVariableModes'] ?? null) ? $layer['node']['explicitVariableModes'] : [], $present));
            if ($modes !== []) {
                $entry['modes'] = $modes;
            }
            // Figma places every child of a frame without auto layout by its constraints, as an absolute one.
            $absolute = $parent === null ? [] : array_keys(array_filter($entry['size'], static fn (array $size, string $bp): bool => $size['absolute'] || ($nodes[$parent]['layout'][$bp]['mode'] ?? 'none') === 'none', ARRAY_FILTER_USE_BOTH));
            if ($absolute !== [] && count($absolute) === count($entry['size'])) {
                foreach ($present as $bp => $layer) {
                    $entry['position'][$bp] = self::position($layer['node'], $entry['size'][$bp]['box'], $nodes[$parent]['size'][$bp]['box']);
                }
            } elseif ($absolute !== []) {
                $issues->add('interpret.layout.absolute', Issues::WARNING, $id, "“{$entry['label']}” is positioned absolutely at " . implode(', ', $absolute) . ' only: it stays in the flow.', ['breakpoints' => $absolute]);
            }
            if ($entry['role'] === 'container') {
                if ($first['instance'] !== null) {
                    $entry['instance'] = $first['instance'];
                }
                $entry['layout'] = array_map(static fn (array $layer): array => Normalize::layout($layer['node']), $present);
                $entry['paint'] = array_map(static fn (array $layer): array => Normalize::paint($layer['node']), $present);
                foreach ($present as $bp => $layer) {
                    if ($entry['layout'][$bp]['mode'] === 'none' && ($layer['node']['children'] ?? []) !== []) {
                        $issues->add('interpret.layout.none', Issues::INFO, $id, "“{$entry['label']}” has no auto layout" . (count($present) > 1 ? " ({$bp})" : '') . ': its children are placed absolutely, by their constraints, as Figma places them.', ['breakpoint' => $bp]);
                    }
                }
            } elseif ($entry['role'] === 'text') {
                $entry['text'] = array_map(static fn (array $layer): array => Normalize::text($layer['node'], $styles), $present);
                $entry['paint'] = array_map(static fn (array $layer): array => Normalize::paint($layer['node']), $present);
                $entry['content'] = Normalize::characters($first['node']);
                self::checkText($entry, $present, $styles, $issues);
            } elseif ($entry['role'] === 'shape') {
                $entry['paint'] = array_map(static fn (array $layer): array => Normalize::paint($layer['node']), $present);
                $entry['shape'] = strtolower((string) $first['node']['type']);
            } elseif ($entry['role'] === 'button') {
                $entry['content'] = self::firstText($first['node']) ?? $clean;
                $entry['instance'] = $first['instance'] + ['fill' => Looks::ownFill($first['node'])];
                // What Verify compares the rendered button with, per version: the instance's own paint and its label's
                // text. Translate reads none of it: a button's look is its style preset's.
                $entry['look'] = array_map(static function (array $layer) use ($styles): array {
                    $label = self::firstTextNode($layer['node']);

                    return ['paint' => Normalize::paint($layer['node'])] + ($label === null ? [] : ['text' => Normalize::text($label, $styles)]);
                }, $present);
                self::checkButton($entry, $present, $snapshot, $issues, $buttonIcons);
            } elseif ($entry['role'] === 'icon') {
                // An icon (C15) is its component's drawing, in the colour of its first vector: Build draws the one,
                // Translate gives the other as the element's colour.
                $entry['icon'] = (string) $first['node']['componentId'];
                $drawings = array_map(static fn (array $layer): string => (string) ($layer['node']['componentId'] ?? ''), $present);
                if (count(array_unique($drawings)) > 1) {
                    $entry['icons'] = $drawings;
                }
                $entry['paint'] = array_map(static fn (array $layer): array => Normalize::paint(self::firstVector($layer['node']) ?? $layer['node']), $present);
            } else {
                $entry['paint'] = array_map(static fn (array $layer): array => Normalize::paint($layer['node']), $present);
                // An image's outline is its layer's: a photo in an ellipse is round (Paint's paint.ellipse).
                $type = (string) ($first['node']['type'] ?? '');
                if ($entry['role'] === 'image' && $type === 'ELLIPSE') {
                    $entry['shape'] = 'ellipse';
                } elseif ($entry['role'] === 'image' && isset(self::SHAPE_NAMES[$type])) {
                    $issues->add('interpret.image.shape', Issues::WARNING, $id, "“{$entry['label']}” is a " . self::SHAPE_NAMES[$type] . " filled with an image: the CMS draws an image in a box, so it renders rectangular, without the shape's outline.", ['type' => $type]);
                }
            }
            $nodes[$id] = $entry;
            if ($parent !== null) {
                $nodes[$parent]['children'][] = $id;
            }
        }

        return [$nodes, $ids];
    }

    // Pre:  $nodes are the structure's nodes by id, each node's children in the widest version's order; $layers each
    //       version's layers, path => layer in pre-order; $ids maps their paths to node ids
    // Post: returns $nodes where, at each version that orders a parent's children otherwise, every child that version
    //       has gets 'order' {<bp>: its 1-based place among them} (Mobile's image above its text, Desktop's after)
    private static function versionOrder(array $nodes, array $layers, array $ids): array
    {
        foreach ($layers as $bp => $version) {
            $placed = [];
            foreach ($version as $path => $layer) {
                $parent = $layer['parent'] === null ? null : ($ids[(string) $layer['parent']] ?? null);
                if ($parent !== null && isset($ids[(string) $path])) {
                    $placed[$parent][] = $ids[(string) $path];
                }
            }
            foreach ($placed as $parent => $children) {
                if ($children !== array_values(array_intersect($nodes[$parent]['children'], $children))) {
                    foreach ($children as $n => $child) {
                        $nodes[$child]['order'][(string) $bp] = $n + 1;
                    }
                }
            }
        }

        return $nodes;
    }

    // Pre:  $node is a REST layer
    // Post: returns its first visible vector descendant, in pre-order (an icon's drawing), or null
    public static function firstVector(array $node): ?array
    {
        foreach ($node['children'] ?? [] as $child) {
            if (!is_array($child) || ($child['visible'] ?? true) === false) {
                continue;
            }
            if (in_array($child['type'] ?? null, ['VECTOR', 'BOOLEAN_OPERATION', 'STAR', 'LINE', 'REGULAR_POLYGON', 'ELLIPSE', 'RECTANGLE'], true)) {
                return $child;
            }
            $found = self::firstVector($child);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    // Pre:  $node is an absolutely positioned REST layer; $box its box and $parent its parent's, at one version
    // Post: returns {h, v, inset [t, r, b, l], fill}: Figma's constraints (start, end, center, stretch,
    //       scale), the layer's distances in px from the parent's edges, and whether it covers the parent
    //       (every distance within Box::SLACK of 0)
    private static function position(array $node, array $box, array $parent): array
    {
        $constraints = is_array($node['constraints'] ?? null) ? $node['constraints'] : [];
        $h = ['LEFT' => 'start', 'RIGHT' => 'end', 'CENTER' => 'center', 'LEFT_RIGHT' => 'stretch', 'SCALE' => 'scale'][$constraints['horizontal'] ?? 'LEFT'] ?? 'start';
        $v = ['TOP' => 'start', 'BOTTOM' => 'end', 'CENTER' => 'center', 'TOP_BOTTOM' => 'stretch', 'SCALE' => 'scale'][$constraints['vertical'] ?? 'TOP'] ?? 'start';
        $inset = [
            round($box['y'] - $parent['y'], 2),
            round($parent['x'] + $parent['w'] - $box['x'] - $box['w'], 2),
            round($parent['y'] + $parent['h'] - $box['y'] - $box['h'], 2),
            round($box['x'] - $parent['x'], 2),
        ];

        return ['h' => $h, 'v' => $v, 'inset' => $inset, 'fill' => max(array_map('abs', $inset)) <= Box::SLACK];
    }

    // Pre:  $nodes is id => structure node, its lists collapsed (Lists::collapse()); $snapshot the figma-snapshot@1
    //       document they come from; $overrides overrides.json's 'interpret.nodes', keyed by Figma layer id; $issues
    //       the structure's issues
    // Post: for every set (or component outside a set) the snapshot names, whose name reads like a button's
    //       (BUTTON_NAME) and whose instances are containers because neither its description nor map.json declares it
    //       a button, a link or an icon, nor its description CMS: container (C5), the error interpret.button.unmapped
    //       is recorded once, on its first node, unless an override gives that node the role container (a library
    //       set the site cannot edit): the name asks what it is and changes no node. Its data holds the rule, step
    //       and instruction prepare.md gives (F2)
    private function unmappedButtons(array $nodes, array $snapshot, array $overrides, Issues $issues): void
    {
        $seen = [];
        foreach ($nodes as $id => $node) {
            $instance = $node['instance'] ?? null;
            $name = is_array($instance) ? ($instance['set'] ?? $instance['component'] ?? null) : null;
            $overridden = array_filter((array) $node['figmaId'], static fn (string $layer): bool => ($overrides[$layer]['role'] ?? null) === 'container') !== [];
            if ($node['role'] !== 'container' || !is_string($name) || preg_match(self::BUTTON_NAME, $name) !== 1 || isset($seen[$name]) || $overridden
                || $this->mapping->declaresButton($instance) || CmsDeclaration::componentDeclares($snapshot, (string) ($instance['componentId'] ?? ''), CmsDeclaration::CONTAINER)) {
                continue;
            }
            $seen[$name] = true;
            $issues->add('interpret.button.unmapped', Issues::ERROR, (string) $id,
                "“{$name}” is named like a button or a link, but its description declares none of CMS: button, CMS: link, CMS: icon and CMS: container, and map.json maps none of its variants, so the plan cannot tell what “{$node['label']}” is (C5 · F2): if it is a button or a link, declare it and import it as style presets (php craft fields-library/figma/styles); if it is an icon, declare it CMS: icon; if it is neither, declare it CMS: container.",
                ['component' => Mapping::componentKey($instance), 'rule' => 'C5', 'step' => 'F2', 'fix' => "If “{$name}” is a button or a link, add the line `CMS: button` (or `CMS: link`) to its description and import it as style presets (php craft fields-library/figma/styles); if it is an icon, the line `CMS: icon`; if it is neither, the line `CMS: container`."]);
        }
    }

    // Pre:  $nodes is id => structure node, its lists collapsed (Lists::collapse()), with each layer's video
    //       declarations (nodes(): videoMark, playTargets); $issues the structure's issues
    // Post: returns $nodes with the declarations resolved (C17): a layer with an image fill (an image, or a container
    //       with its background media) that a control's «Play video» prototype targets is a video slot,
    //       'video' {mode: 'player'}, and the control 'play' => its id; one marked #video is a slot that plays as a
    //       loop, {mode: 'loop'}, unless a control makes it a player. A target that is no such layer of the component
    //       is the warning interpret.video.target on the control, a mark on a layer without a media fill
    //       interpret.video.no_fill; a slot, or a control, inside a list's item (listOf()) the error contract.video
    //       (C17 · S5), once on each such node, the slot's before its control's, data {rule, step, fix, list}; none of
    //       them makes a slot
    private static function videoSlots(array $nodes, Issues $issues): array
    {
        $byFigma = [];
        foreach ($nodes as $id => $node) {
            foreach ($node['figmaId'] ?? [] as $figmaId) {
                $byFigma[$figmaId] = $id;
            }
        }
        $media = static fn (array $node): bool => $node['role'] === 'image' || array_filter(array_merge(...array_map(static fn (?array $paint): array => $paint['fills'] ?? [], array_values($node['paint'] ?? []))), static fn (array $fill): bool => $fill['type'] === 'image') !== [];
        // A slot's poster, captions, «Plays as» and link are fields of the block, and its control's condition reads
        // them (Modeler::videoParts()): a list's item has none, so a video declared there is refused. An image in an
        // item takes a video all the same, which plays as a loop with its pause control.
        $refused = [];
        $refuse = static function (string $id, string $list, string $message) use (&$refused, $issues): void {
            if (isset($refused[$id])) {
                return;
            }
            $refused[$id] = true;
            $issues->add('contract.video', Issues::ERROR, $id, $message,
                ['rule' => 'C17', 'step' => 'S5', 'list' => $list, 'fix' => 'Move the video and the control that plays it out of the list, beside it. For a video in each item, take the #video mark or the «Play video» prototype off: an image in an item takes a video too, which plays as a loop with its pause button.']);
        };
        foreach ($nodes as $id => $node) {
            foreach ($node['playTargets'] ?? [] as $target) {
                $slot = $byFigma[$target] ?? null;
                if ($slot === null || $slot === $id || !$media($nodes[$slot])) {
                    $issues->add('interpret.video.target', Issues::WARNING, (string) $id,
                        "“{$node['label']}”'s prototype plays a video, but its target is no layer of this component with an image or video fill, so no video slot is made and the control is imported as a drawing (C17 · S5).",
                        ['rule' => 'C17', 'step' => 'S5', 'fix' => 'Point its «Play video» prototype at a layer of this component with an image or video fill (the video, its poster), or give the layer it plays one.']);
                    continue;
                }
                if (($list = self::listOf($nodes, (string) $slot)) !== null) {
                    $refuse((string) $slot, $list, "“{$nodes[$slot]['label']}” is a video a «Play video» prototype plays, inside an item of the list “{$list}”: a video slot sits outside a list, so none is made and its control is imported as a drawing (C17 · S5).");
                    continue;
                }
                if (($list = self::listOf($nodes, (string) $id)) !== null) {
                    $refuse((string) $id, $list, "“{$node['label']}” plays a video from inside an item of the list “{$list}”: a video's play control sits outside a list, beside its video, so it plays none and is imported as a drawing (C17 · S5).");
                    continue;
                }
                $nodes[$slot]['video'] = ['mode' => 'player'];
                $nodes[$id]['play'] = $slot;
            }
            unset($nodes[$id]['playTargets']);
        }
        foreach ($nodes as $id => $node) {
            if (!($node['videoMark'] ?? false)) {
                continue;
            }
            unset($nodes[$id]['videoMark']);
            if (!$media($node)) {
                $issues->add('interpret.video.no_fill', Issues::WARNING, (string) $id,
                    "“{$node['label']}” is marked #video but has no image or video fill, so no video slot is made: it is imported as the drawing it is (C17 · S5).",
                    ['rule' => 'C17', 'step' => 'S5', 'fix' => 'Give it an image fill (the video\'s poster) or a video fill, or take the #video mark out.']);
                continue;
            }
            if (($list = self::listOf($nodes, (string) $id)) !== null) {
                $refuse((string) $id, $list, "“{$node['label']}” is marked #video inside an item of the list “{$list}”: a video slot sits outside a list, so none is made and it is imported as an image (C17 · S5).");
                continue;
            }
            $nodes[$id]['video'] ??= ['mode' => 'loop'];
        }

        return $nodes;
    }

    // Pre:  $nodes is id => structure node, its lists collapsed (Lists::collapse()); $id is one of them
    // Post: returns the label of the list whose item holds $id (the nearest list template at or above it), or null
    //       outside every list
    private static function listOf(array $nodes, string $id): ?string
    {
        for ($at = $id; $at !== null; $at = $nodes[$at]['parent'] ?? null) {
            if (is_array($nodes[$at]['list'] ?? null)) {
                return (string) $nodes[$at]['list']['label'];
            }
        }

        return null;
    }

    // Pre:  $node is a REST node
    // Post: returns the URL its prototype opens on a click («On click → Open link», C20), made safe ('#' for one
    //       Links::safe() refuses), or null when its click opens none
    private static function opensLink(array $node): ?string
    {
        foreach ((array) ($node['interactions'] ?? []) as $interaction) {
            if (!is_array($interaction) || ($interaction['trigger']['type'] ?? null) !== 'ON_CLICK') {
                continue;
            }
            foreach ((array) ($interaction['actions'] ?? []) as $action) {
                if (is_array($action) && ($action['type'] ?? null) === 'URL' && is_string($action['url'] ?? null)) {
                    return Links::safe($action['url']) ?? '#';
                }
            }
        }

        return null;
    }

    // Pre:  $nodes is id => structure node, its video slots resolved (videoSlots()), a layer whose click opens a link
    //       with its 'href' (nodes()); $issues the structure's issues
    // Post: returns $nodes where a container with an 'href' is a link box (C20), drawn as one link around its
    //       content; on the root, or on a box that is a play control or holds a button, a link, a play control or
    //       another link box (a link inside a link), it is the error contract.link; a button's (C5) is its link's
    //       preview URL, 'link', where it has none; on any other layer it is the warning interpret.link.role (a text
    //       links through its hyperlink); none of them keeps its 'href'
    private static function linkBoxes(array $nodes, Issues $issues): array
    {
        $interactive = static function (string $id) use (&$interactive, $nodes): bool {
            foreach ($nodes[$id]['children'] ?? [] as $child) {
                $node = $nodes[$child];
                if ($node['role'] === 'button' || isset($node['link']) || isset($node['href']) || isset($node['play']) || $interactive($child)) {
                    return true;
                }
            }

            return false;
        };
        foreach ($nodes as $id => $node) {
            if (!isset($node['href'])) {
                continue;
            }
            if ($node['role'] === 'button') {
                $nodes[$id]['link'] ??= $node['href'];
                unset($nodes[$id]['href']);
            } elseif ($node['role'] !== 'container') {
                unset($nodes[$id]['href']);
                $issues->add('interpret.link.role', Issues::WARNING, (string) $id,
                    "“{$node['label']}”'s prototype opens a link, but only a frame or a button opens one: it is imported as the {$node['role']} it is (C20 · S6).",
                    ['rule' => 'C20', 'step' => 'S6', 'fix' => $node['role'] === 'text'
                        ? 'Give the text a hyperlink instead (select it, then Link in Figma), or put it in a frame with the «On click → Open link» prototype.'
                        : 'Put the layer in a frame and give the frame the «On click → Open link» prototype.']);
            } elseif ($node['parent'] === null || isset($node['play']) || $interactive((string) $id)) {
                unset($nodes[$id]['href']);
                $issues->add('contract.link', Issues::ERROR, (string) $id, $node['parent'] === null
                    ? "“{$node['label']}” is the component's root, and its prototype opens a link: a section is no link (C20 · S6)."
                    : "“{$node['label']}”'s prototype opens a link, and it is or holds a button, a link or a play control: a link cannot hold another (C20 · S6).",
                    ['rule' => 'C20', 'step' => 'S6', 'fix' => $node['parent'] === null
                        ? 'Give the «On click → Open link» prototype to a frame inside the component instead.'
                        : 'Take the prototype off the frame, or move the buttons, links and play controls out of it.']);
            }
        }

        return $nodes;
    }

    // Pre:  $nodes is id => structure node, its lists collapsed (Lists::collapse()); $issues the structure's issues
    // Post: for every container or shape whose name reads like media (MEDIA_NAME), that paints a solid or a gradient
    //       in some version, and below which (itself included) no node has the role image or an image fill, the
    //       warning interpret.media.undeclared is recorded on it, once: it imports as the drawing it is (C3), the name
    //       changing this message only. Its data holds the rule, step and instruction prepare.md gives (S5)
    private static function undeclaredMedia(array $nodes, Issues $issues): void
    {
        $fills = static fn (array $node): array => array_merge(...array_map(static fn (?array $paint): array => $paint['fills'] ?? [], array_values($node['paint'] ?? [])));
        $media = [];
        foreach ($nodes as $id => $node) {
            if ($node['role'] !== 'image' && array_filter($fills($node), static fn (array $fill): bool => $fill['type'] === 'image') === []) {
                continue;
            }
            for ($at = $id; $at !== null && !isset($media[$at]); $at = $nodes[$at]['parent'] ?? null) {
                $media[$at] = true;
            }
        }
        foreach ($nodes as $id => $node) {
            if (!in_array($node['role'], ['container', 'shape'], true) || isset($media[$id]) || preg_match(self::MEDIA_NAME, (string) $node['label']) !== 1
                || array_filter($fills($node), static fn (array $fill): bool => in_array($fill['type'], ['solid', 'gradient'], true)) === []) {
                continue;
            }
            $issues->add('interpret.media.undeclared', Issues::WARNING, (string) $id,
                "“{$node['label']}” is named like media and draws a stand-in, but declares no image or video fill, so it is imported as a drawing and no editor can put media there. If an editor should change it, give the layer an image fill (Fill): it becomes a media field that takes an image or a video (C3 · S5).",
                ['rule' => 'C3', 'step' => 'S5', 'fix' => 'If it holds media an editor changes, give it an image fill (Fill), the media\'s poster or a sample: it becomes a media field that takes an image or a video. If it is a drawing, leave it.']);
        }
    }

    // Pre:  $entry is a text node; $present its layers by breakpoint; $styles the snapshot's styles; $issues the
    //       structure's issues
    // Post: a text whose widest version has bold, italic, linked or marked runs (a text mark, docs/figma/TEXT-MARKS.md),
    //       or list lines, is 'rich' (I4e); what its style sets that no group draws (Normalize::unsupported()), a
    //       version Figma draws with an old version of its style (Normalize::stale()), and texts that differ between
    //       versions, are reported. A run's change that neither rich text nor a mark holds is the contract's
    //       (ContractValidator: contract.text_run)
    private static function checkText(array &$entry, array $present, array $styles, Issues $issues): void
    {
        $text = end($entry['text']);
        $runs = $text['runs'] ?? [];
        $marked = array_filter($runs, static fn (array $run): bool => $run['bold'] || $run['italic'] || $run['link'] !== null || $run['mark'] !== null) !== [];
        if (count($runs) === 1 && $runs[0]['link'] !== null && !isset($text['lines'])) {
            // A text that is one link as a whole is a link (I4g), with the text's own look.
            $entry['link'] = $runs[0]['link'];
        } elseif ($marked || isset($text['lines'])) {
            $entry['rich'] = true;
        }
        $unsupported = array_values(array_unique(array_merge([], ...array_map(static fn (array $layer): array => Normalize::unsupported($layer['node']), array_values($present)))));
        if ($unsupported !== []) {
            $issues->add('interpret.text.unsupported', Issues::WARNING, $entry['id'], "“{$entry['label']}” sets " . implode(', ', $unsupported) . ' in Figma, which the CMS does not draw: the text renders without it.', ['properties' => $unsupported]);
        }
        $stale = array_keys(array_filter($present, static fn (array $layer): bool => Normalize::stale($layer['node'])));
        if ($stale !== []) {
            $issues->add('interpret.text.stale', Issues::WARNING, $entry['id'], "“{$entry['label']}” is drawn in Figma with an old version of its text style (its box does not hold its lines at its line height): the CMS draws the style, so it differs from the Figma image.", ['breakpoints' => $stale]);
        }
        $texts = array_unique(array_map(static fn (array $layer): string => Normalize::characters($layer['node']), $present));
        if (count($texts) > 1) {
            $issues->add('interpret.versions.text', Issues::WARNING, $entry['id'], "“{$entry['label']}” has different texts in its versions: the widest version's text is the placeholder.", ['texts' => array_values($texts)]);
        } else {
            // The same text marked otherwise in another version: the rich text holds the widest version's marks.
            $marks = array_unique(array_map(static fn (array $layer): string => json_encode(array_map(static fn (array $run): array => [$run['text'], $run['bold'], $run['italic'], $run['link'], $run['mark']], Normalize::runs($layer['node'], $styles)), JSON_THROW_ON_ERROR), $present));
            if (count($marks) > 1) {
                $issues->add('interpret.versions.text', Issues::WARNING, $entry['id'], "“{$entry['label']}” is marked otherwise in its versions (bold, italic, links or text marks): the widest version's marks are the placeholder.", ['texts' => array_values($texts)]);
            }
        }
    }

    // Pre:  $entry is a node; $present its layers by breakpoint; $issues the structure's issues
    // Post: a visibility or instance swap connection that differs between versions (C3 asks for one in every
    //       version), or a switch on in one version and off in another, is the warning interpret.versions.connection:
    //       the node takes the first version's connection and the widest version's switch
    private static function checkConnections(array $entry, array $present, Issues $issues): void
    {
        $differs = [];
        foreach (['visible', 'mainComponent'] as $key) {
            $connected = array_map(static fn (array $layer): ?string => is_string($layer['node']['componentPropertyReferences'][$key] ?? null) ? $layer['node']['componentPropertyReferences'][$key] : null, $present);
            if (count(array_unique($connected, SORT_REGULAR)) > 1) {
                $differs[] = $key === 'visible' ? 'its visibility connection' : 'its instance swap connection';
            }
        }
        if (count(array_unique(array_map(static fn (array $layer): bool => ($layer['shown'] ?? true) !== false, $present))) > 1) {
            $differs[] = 'its switch, on in one version and off in another';
        }
        if ($differs !== []) {
            $issues->add('interpret.versions.connection', Issues::WARNING, $entry['id'], "“{$entry['label']}” differs between its versions in " . implode(' and ', $differs) . ': it takes the first version\'s connection and the widest version\'s switch.', ['differs' => $differs]);
        }
    }

    // Pre:  $entry is a button node; $present its layers by breakpoint; $snapshot theirs; $issues the structure's
    //       issues; $icons maps a button variant to [icon component, node label] of its first instance read
    // Post: a button on another style of its set in some version (Small on phones, Large on desktops) is the warning
    //       interpret.button.variant_per_version: a node takes one style preset, the widest version's. A label that
    //       differs per version is interpret.versions.text. What the instance changes inside its button (a second
    //       text, its icon hidden, another icon than another instance of its variant draws) is
    //       interpret.button.internals: a button draws its style preset whole
    private static function checkButton(array $entry, array $present, array $snapshot, Issues $issues, array &$icons): void
    {
        $labels = array_unique(array_filter(array_map(static fn (array $layer): ?string => self::firstText($layer['node']), $present), 'is_string'));
        if (count($labels) > 1) {
            $issues->add('interpret.versions.text', Issues::WARNING, $entry['id'], "“{$entry['label']}” has different labels in its versions: the widest version's label is the placeholder.", ['texts' => array_values($labels)]);
        }
        $first = end($present);
        $changes = [];
        $texts = self::texts($first['node']);
        if (count($texts) > 1) {
            $changes[] = 'a second text «' . $texts[1] . '»';
        }
        [$icon, $hidden] = self::buttonIcon($first['node'], $snapshot);
        if ($hidden) {
            $changes[] = 'its icon hidden';
        }
        $variant = (string) ($first['instance']['componentId'] ?? '');
        if ($icon !== null && isset($icons[$variant]) && $icons[$variant][0] !== $icon) {
            $changes[] = "another icon than “{$icons[$variant][1]}”";
        }
        if ($icon !== null) {
            $icons[$variant] ??= [$icon, $entry['label']];
        }
        if ($changes !== []) {
            $issues->add('interpret.button.internals', Issues::WARNING, $entry['id'], "“{$entry['label']}” changes its button in Figma (" . implode(', ', $changes) . '): a button draws its style preset whole, so those changes are left out.', ['changes' => $changes]);
        }
        $variants = [];
        foreach ($present as $bp => $layer) {
            if (is_array($layer['instance'] ?? null)) {
                $variants[(string) $bp] = Mapping::styleKeyOf($layer['instance']) ?? Mapping::componentKey($layer['instance']);
            }
        }
        if (count(array_unique($variants)) > 1) {
            $issues->add('interpret.button.variant_per_version', Issues::WARNING, $entry['id'], "“{$entry['label']}” is on another style in some versions (" . implode(', ', array_map(static fn (string $bp, string $key): string => "{$key} at {$bp}", array_keys($variants), $variants)) . '): a button takes one style preset, so every breakpoint draws the widest version\'s.', ['variants' => $variants]);
        }
    }

    // Pre:  $snapshot is a figma-snapshot@1 document
    // Post: returns ['properties' => {<key>: {type, label, default}}], the set's content properties (every
    //       component property but the variant ones, C3), the label its name without Figma's '#id' suffix; []
    //       when it has none
    private static function properties(array $snapshot): array
    {
        $properties = [];
        foreach (is_array($snapshot['root']['definitions'] ?? null) ? $snapshot['root']['definitions'] : [] as $key => $definition) {
            if (is_array($definition) && ($definition['type'] ?? 'VARIANT') !== 'VARIANT') {
                $properties[(string) $key] = ['type' => (string) $definition['type'], 'label' => Naming::propertyLabel((string) $key), 'default' => $definition['default'] ?? null];
            }
        }

        return $properties === [] ? [] : ['properties' => $properties];
    }

    // Pre:  $nodes are structure nodes by id; $issues the structure's issues
    // Post: returns them, every node with a tag: the root 'section', containers 'div', buttons 'a', images 'img'; a
    //       text the tag its layer name declares (C7: 'Title #h2'), else a paragraph. Figma has no HTML tags, so a
    //       heading is declared, never guessed from its size; a component that declares none plans with the info
    //       interpret.heading.none
    private static function tagged(array $nodes, Issues $issues): array
    {
        foreach ($nodes as $id => $node) {
            if ($node['tag'] !== null) {
                continue;
            }
            $tag = match ($node['role']) {
                'container' => 'div',
                'shape' => 'div',
                'icon' => 'span',
                'button' => 'a',
                'image' => 'img',
                default => null,
            };
            $tag ??= 'p';
            // A rich text of list lines or more than one paragraph is block content, in a div; one paragraph of
            // marked runs is phrasing content, and keeps its p (an inline text, Modeler). A heading renders it
            // inline; a linked text is its <a>.
            $block = array_filter($node['text'] ?? [], static fn (array $text): bool => isset($text['lines'])) !== [] || str_contains((string) ($node['content'] ?? ''), "\n");
            if (($node['rich'] ?? false) && $tag === 'p' && $block) {
                $tag = 'div';
            }
            if (isset($node['link']) && $tag === 'p') {
                $tag = 'a';
            }
            $nodes[$id]['tag'] = $tag;
        }
        $texts = array_filter($nodes, static fn (array $node): bool => $node['role'] === 'text');
        if ($texts !== [] && self::mainHeading(['nodes' => array_values($nodes)]) === null) {
            $issues->add('interpret.heading.none', Issues::INFO, null, 'No text declares a heading (C7: a mark in its layer name, “Title #h2”): every text is a paragraph. Its tag can still be chosen in the editor.');
        }

        return $nodes;
    }

    // Pre:  $structure is a figma-structure@1 document (or holds its 'nodes')
    // Post: returns the id of its main heading (P12): the first text, in tree order, of the highest level it
    //       declares (h1 before h2 …), or null when it declares none
    public static function mainHeading(array $structure): ?string
    {
        $best = null;
        foreach ($structure['nodes'] as $node) {
            $level = $node['role'] === 'text' && preg_match('/^h([1-6])$/', (string) $node['tag'], $m) === 1 ? (int) $m[1] : null;
            if ($level !== null && ($best === null || $level < $best[1])) {
                $best = [$node['id'], $level];
            }
        }

        return $best[0] ?? null;
    }

    // Pre:  $node is a REST node
    // Post: returns the characters of its visible TEXT descendants, in pre-order
    private static function texts(array $node): array
    {
        $out = [];
        foreach ($node['children'] ?? [] as $child) {
            if (is_array($child) && ($child['visible'] ?? true) !== false) {
                $out = [...$out, ...(($child['type'] ?? null) === 'TEXT' ? [Normalize::characters($child)] : self::texts($child))];
            }
        }

        return $out;
    }

    // Pre:  $node is a button instance's REST node of $snapshot
    // Post: returns [the component of its first icon instance (CMS: icon, C15) in pre-order or null, whether that
    //       icon is hidden]
    private static function buttonIcon(array $node, array $snapshot): array
    {
        foreach ($node['children'] ?? [] as $child) {
            if (!is_array($child)) {
                continue;
            }
            $component = (string) ($child['componentId'] ?? '');
            if (($child['type'] ?? null) === 'INSTANCE' && CmsDeclaration::componentDeclares($snapshot, $component, CmsDeclaration::ICON)) {
                return [$component, ($child['visible'] ?? true) === false];
            }
            if (($child['visible'] ?? true) !== false) {
                [$icon, $hidden] = self::buttonIcon($child, $snapshot);
                if ($icon !== null) {
                    return [$icon, $hidden];
                }
            }
        }

        return [null, false];
    }

    // Pre:  $node is a REST node
    // Post: returns the characters of its first visible TEXT descendant in pre-order, or null
    private static function firstText(array $node): ?string
    {
        $text = self::firstTextNode($node);

        return $text === null ? null : Normalize::characters($text);
    }

    // Pre:  $node is a REST node
    // Post: returns its first visible TEXT descendant in pre-order (a button's «Label»), or null
    private static function firstTextNode(array $node): ?array
    {
        foreach ($node['children'] ?? [] as $child) {
            if (!is_array($child) || ($child['visible'] ?? true) === false) {
                continue;
            }
            if (($child['type'] ?? null) === 'TEXT') {
                return $child;
            }
            $found = self::firstTextNode($child);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
