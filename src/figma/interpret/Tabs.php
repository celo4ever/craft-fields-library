<?php

namespace celo4ever\fieldslibrary\figma\interpret;

use celo4ever\fieldslibrary\figma\toolkit\Issues;

/**
 * A tabs component (docs/figma/J6-TABS.md T1–T3, T7; DESIGN-CONTRACT C12): a set with an Active (or Tab) property
 * of two options or more, each option a tab. Its variants change only visibility and the selected look, so a layer
 * one option alone shows is that tab's panel, and an instance whose variant one option alone changes is that tab's
 * trigger; the triggers' prototype says how a tab activates and animates. Pure.
 *
 * @internal
 */
final class Tabs
{
    // Figma's prototype triggers that activate a tab (C12): the pointer entering a trigger (Mouse enter, While
    // hovering) or a click on it (On click, On press).
    private const TRIGGERS = ['MOUSE_ENTER' => 'hover', 'ON_HOVER' => 'hover', 'ON_CLICK' => 'click', 'ON_PRESS' => 'click'];

    // Pre:  $versions are the version names and $layers the walk the structure's versions are read with
    // Post: the tabs are read through them
    public function __construct(private readonly Versions $versions, private readonly Layers $layers)
    {
    }

    // Pre:  $snapshot is a figma-snapshot@1 document, $style the style combination interpreted (Versions::select());
    //       $overrides is overrides.json's 'interpret.nodes'; $layers is each version's kept layers at the default
    //       tab (Layers::of()); $issues the structure's issues
    // Post: returns null for a component without tabs; else {property, options, panels {<path>: key}, triggers
    //       {<path>: key}, active {<path>: layer}, images {<key>: {<bp>: variant image}} (every tab but the first,
    //       which Verify shoots), activation, transition (activation()), layers}, key k being option k (1-based), and
    //       layers each version's union over the options: a layer visible in one option only is that tab's panel
    //       (its outermost layer marked; one shown in several is the first one's, with the warning
    //       interpret.tabs.panel), and an instance whose variant differs in one option only is that tab's trigger,
    //       its subtree taken from an option where it is inactive and its look in its own option kept as 'active'
    //       (at the widest version, as the hover). A layer hidden in the default tab and kept as another tab's is no
    //       longer reported as left out. $property reads another two-or-more-option property the same way (a menu's,
    //       C16), and without $triggers no instance is a trigger and no activation is read
    public function read(array $snapshot, array $style, array $overrides, array $layers, Issues $issues, ?string $property = null, bool $triggers = true): ?array
    {
        $property ??= Versions::roles($snapshot['root']['properties'])['tabs'];
        if ($property === null || count($snapshot['root']['properties'][$property]) < 2) {
            return null;
        }
        $options = array_values($snapshot['root']['properties'][$property]);
        $byOption = [];
        $trees = [];
        $images = [];
        foreach ($options as $i => $option) {
            // A tab's own versions are reported as the component's are, naming the tab; the default one already is.
            $own = $triggers && $i > 0 ? new Issues() : null;
            [$versions] = $this->versions->choose($snapshot, [$property => $option] + $style, $own);
            foreach ($own?->all() ?? [] as $issue) {
                if ($issue['code'] !== 'interpret.variants.ignored') {
                    $issues->add($issue['code'], $issue['severity'], $issue['node'], "The tab “{$option}”: {$issue['message']}", $issue['data'] + ['tab' => (string) $option]);
                }
            }
            foreach ($versions as $bp => $variant) {
                $byOption[$bp][(string) $i] = $this->layers->of($variant, $snapshot, $overrides, $bp, count($versions) > 1, null);
                $trees[$bp] ??= $variant['tree'];
                if ($i > 0) {
                    $images[(string) ($i + 1)][$bp] = $variant['image'];
                }
            }
        }
        $panels = [];
        $within = [];
        $changed = [];
        $kept = [];
        $triggerPaths = [];
        $active = [];
        $widest = array_key_last($layers);
        foreach (array_keys($layers) as $bp) {
            $all = $byOption[$bp] ?? ['0' => $layers[$bp]];
            // The default tab's whole tree, hidden layers included, orders the panels as Figma does.
            $tree = isset($trees[$bp]) ? Layers::tree($trees[$bp]) : [];
            $merged = [];
            foreach (Layers::union($all + ['tree' => $tree], 'tree') as $path) {
                $present = array_values(array_filter(array_keys($all), static fn (int|string $i): bool => isset($all[$i][$path])));
                if ($present === []) {
                    continue;
                }
                $layer = $all['0'][$path] ?? $all[$present[0]][$path];
                $parent = (string) $layer['parent'];
                if ($layer['parent'] !== null && !isset($merged[$parent])) {
                    continue;
                }
                if (isset($panels[$parent]) || isset($within[$parent])) {
                    $within[$path] = true;
                } elseif (count($present) < count($all)) {
                    $tabKeys = array_map(static fn (int|string $i): int => (int) $i + 1, $present);
                    $panels[$path] = count($tabKeys) === 1 ? $tabKeys[0] : $tabKeys;
                    if (count($tabKeys) > 1) {
                        $issues->add('interpret.tabs.panel', Issues::INFO, null, '“' . LayerPaths::clean((string) $layer['node']['name']) . '” shows in ' . count($tabKeys) . ' tabs: it renders once with data-fl-tab-panel listing each tab.', ['figmaId' => $layer['figmaId'], 'tabs' => $tabKeys]);
                    }
                }
                $merged[$path] = $layer;
            }
            // A trigger: the instance whose variant is another in one tab only, its own (the selected look).
            $candidates = [];
            foreach ($triggers ? $merged : [] as $path => $layer) {
                $ids = array_map(static fn (array $option): ?string => isset($option[$path]['node']['componentId']) ? (string) $option[$path]['node']['componentId'] : null, $all);
                if (!in_array(null, $ids, true) && count(array_unique($ids)) === 2) {
                    $candidates[$path] = $ids;
                }
            }
            foreach ($candidates as $path => $ids) {
                $key = self::triggerKey($ids, $candidates);
                if ($key === null) {
                    if ($bp === $widest) {
                        $issues->add('interpret.tabs.trigger', Issues::WARNING, null, '“' . LayerPaths::clean((string) $merged[$path]['node']['name']) . '” takes another variant in some tabs, but not one tab\'s own (C12): it is no trigger, and it keeps the first tab\'s look.', ['figmaId' => $merged[$path]['figmaId'], 'variants' => array_values($ids)]);
                    }
                    continue;
                }
                $triggerPaths[$path] = $key + 1;
                $base = $key === 0 ? '1' : '0';
                foreach ($merged as $sub => $subLayer) {
                    if (LayerPaths::within((string) $sub, (string) $path)) {
                        $merged[$sub] = $all[$base][$sub] ?? $subLayer;
                        if ($bp === $widest && isset($all[(string) $key][$sub])) {
                            $active[$sub] = $all[(string) $key][$sub];
                        }
                    }
                }
            }
            // A menu's Open variant is a phone's: what an option changes is read at every version it has.
            foreach (self::shared($merged, $all, $panels + $within, $triggerPaths, $snapshot) as $path => $tabs) {
                $changed[$path] = array_values(array_unique([...$changed[$path] ?? [], ...$tabs]));
            }
            $layers[$bp] = $merged;
            foreach ($tree as $path => $layer) {
                if (isset($merged[$path])) {
                    $kept[$layer['figmaId']] = true;
                }
            }
        }
        // Expand shared leaf TEXT layers whose characters differ across tabs into per-tab panel copies.
        if ($triggers && $changed !== []) {
            $expanded = [];
            foreach (array_keys($changed) as $path) {
                $path = (string) $path;
                $sample = null;
                $isLeafText = true;
                foreach ($layers as $bp => $version) {
                    if (!isset($version[$path])) {
                        continue;
                    }
                    $layer = $version[$path];
                    if (($layer['role'] ?? null) !== 'text' || ($layer['node']['children'] ?? []) !== []) {
                        $isLeafText = false;
                        break;
                    }
                    $sample ??= $layer;
                }
                if (!$isLeafText || $sample === null) {
                    continue;
                }
                $texts = [];
                foreach ($byOption as $bp => $opts) {
                    foreach ($opts as $optKey => $optLayers) {
                        if (isset($optLayers[$path])) {
                            $texts[$optKey] ??= Normalize::characters($optLayers[$path]['node']);
                        }
                    }
                }
                if (count($texts) < 2 || count(array_unique($texts)) < 2) {
                    continue;
                }
                foreach (array_keys($layers) as $bp) {
                    if (!isset($layers[$bp][$path])) {
                        continue;
                    }
                    $next = [];
                    foreach ($layers[$bp] as $k => $l) {
                        if ((string) $k === $path) {
                            foreach ($options as $i => $_opt) {
                                $optLayer = $byOption[$bp][(string) $i][$path] ?? $l;
                                $copyPath = "{$path}__tab" . ($i + 1);
                                $next[$copyPath] = $optLayer;
                                $panels[$copyPath] = $i + 1;
                            }
                            continue;
                        }
                        $next[$k] = $l;
                    }
                    $layers[$bp] = $next;
                }
                $expanded[$path] = true;
            }
            foreach (array_keys($expanded) as $path) {
                unset($changed[$path]);
            }
        }
        $issues->filter(static fn (array $issue): bool => $issue['code'] !== 'interpret.layer.hidden' || !isset($kept[$issue['data']['figmaId'] ?? '']));
        [$activation, $transition] = $triggers ? self::activation($snapshot, $byOption, $triggerPaths, $issues) : ['click', null];
        if ($triggers && $changed !== []) {
            $layer = static fn (int|string $path): array => array_values(array_filter(array_map(static fn (array $version): ?array => $version[(string) $path] ?? null, $layers)))[0];
            $issues->add('interpret.tabs.shared', Issues::WARNING, null, 'Other tabs change ' . implode(', ', array_map(static fn (int|string $path): string => '“' . LayerPaths::clean((string) $layer($path)['node']['name']) . '”', array_keys($changed))) . ', a layer every tab shows: it shows the first tab\'s look and text in every tab.', ['figmaIds' => array_map(static fn (int|string $path): string => $layer($path)['figmaId'], array_keys($changed)), 'tabs' => array_values($changed)]);
        }

        return ['property' => $property, 'options' => $options, 'panels' => $panels, 'triggers' => $triggerPaths, 'active' => $active, 'images' => $images, 'activation' => $activation, 'transition' => $transition, 'layers' => $layers, 'changed' => $changed];
    }

    // Pre:  $merged is one version's union over the options, $all each option's layers there; $own the paths that are
    //       a tab's own (panels and what they hold); $triggers the trigger paths; $snapshot their snapshot
    // Post: returns path => the 1-based options whose look (Looks::diff()) or geometry and text (Looks::geometry()) of a
    //       layer every option shows differs from the first's, the triggers' subtrees aside (their look is the active
    //       tab's)
    private static function shared(array $merged, array $all, array $own, array $triggers, array $snapshot): array
    {
        $changed = [];
        foreach ($merged as $path => $layer) {
            $path = (string) $path;
            if (isset($own[$path]) || !isset($all['0'][$path]) || array_filter(array_keys($triggers), static fn (int|string $t): bool => LayerPaths::within($path, (string) $t)) !== []) {
                continue;
            }
            $node = ['role' => $layer['role'], 'instance' => is_array($layer['instance']) ? $layer['instance'] + ['fill' => Looks::ownFill($all['0'][$path]['node'])] : null];
            foreach ($all as $k => $option) {
                if ((string) $k !== '0' && isset($option[$path]) && (Looks::diff($node, $all['0'][$path], $option[$path], $snapshot) !== [] || Looks::geometry($all['0'][$path], $option[$path]) !== [])) {
                    $changed[$path][] = (int) $k + 1;
                }
            }
        }

        return $changed;
    }

    // Pre:  $nodes are the structure's nodes by id over $tree; $tabs is read()'s result, whose layers $tree holds
    // Post: returns $nodes where a panel's node has 'tab' {panel: key}, a trigger's 'tab' {trigger: key}, and every
    //       node of a trigger's subtree whose look its own tab changes 'active' {breakpoint, figmaId, …Looks::diff()};
    //       what the active look changes that a look does not draw is the warning interpret.look.geometry
    public static function mark(array $nodes, LayerTree $tree, array $tabs, array $snapshot, Issues $issues): array
    {
        $bp = $tree->widest();
        $geometry = [];
        foreach ($tree->order as $path) {
            $id = $tree->id($path);
            if ($id === null) {
                continue;
            }
            if (isset($tabs['panels'][$path])) {
                $nodes[$id]['tab'] = ['panel' => $tabs['panels'][$path]];
            }
            if (isset($tabs['triggers'][$path])) {
                $nodes[$id]['tab'] = ['trigger' => $tabs['triggers'][$path]];
            }
            $changed = $tabs['active'][$path] ?? null;
            $default = $tree->layers[$bp][$path] ?? null;
            if ($changed !== null && $default !== null) {
                $diff = Looks::diff($nodes[$id], $default, $changed, $snapshot);
                if ($diff !== []) {
                    $nodes[$id]['active'] = ['breakpoint' => $bp, 'figmaId' => $changed['figmaId']] + $diff;
                }
                if (($what = Looks::geometry($default, $changed)) !== []) {
                    $geometry[$id] = ['label' => $nodes[$id]['label'], 'what' => $what];
                }
            }
        }
        Looks::reportGeometry($issues, $geometry, 'active', 'in its active tab', (string) $bp);

        return $nodes;
    }

    // Pre:  $byOption holds each version's layers per tab (read()); $triggers maps the trigger paths to their keys
    // Post: returns [activation, transition], what the triggers' prototype declares (C12, J6 T7): an interaction
    //       that changes the set to one of its variants on Mouse enter or While hovering is 'hover', on a click or a
    //       press 'click' (hover wins: a click activates a tab anyway); transition is the first such interaction's
    //       animation {type, ms, easing, fade} (Looks::fading()), null for an instant change. With no such
    //       interaction, activation is 'click', the runtime's default, and the warning interpret.tabs.activation
    //       says how to declare it
    private static function activation(array $snapshot, array $byOption, array $triggers, Issues $issues): array
    {
        $variants = array_flip(array_column($snapshot['variants'], 'nodeId'));
        $found = [];
        $transition = null;
        foreach ($byOption as $options) {
            foreach ($options as $layers) {
                foreach (array_keys($triggers) as $path) {
                    foreach ($layers[$path]['node']['interactions'] ?? [] as $interaction) {
                        $kind = self::TRIGGERS[$interaction['trigger']['type'] ?? ''] ?? null;
                        foreach ($kind === null ? [] : $interaction['actions'] ?? [] as $action) {
                            if (!is_array($action) || ($action['navigation'] ?? null) !== 'CHANGE_TO' || !isset($variants[(string) ($action['destinationId'] ?? '')])) {
                                continue;
                            }
                            $found[$kind] = true;
                            if ($transition === null && is_array($action['transition'] ?? null)) {
                                $transition = Looks::fading($action['transition']);
                            }
                        }
                    }
                }
            }
        }
        if ($found === []) {
            $issues->add('interpret.tabs.activation', Issues::WARNING, null, 'No trigger declares how its tab activates, so the tabs activate on a click (C12): give each trigger a prototype interaction Mouse enter (hover) or On click → Change to its tab\'s variant, with the animation the change should have.', []);
        }

        return [isset($found['hover']) ? 'hover' : 'click', $transition];
    }

    // Pre:  $ids is one instance's component id in each tab (option index => id), two distinct ones; $candidates
    //       every such instance of the version, in tree order
    // Post: returns the index of the tab the instance is the trigger of: with three tabs or more, the one where its
    //       id is unlike the others; with two, where both triggers swap variants, the one where it has the selected
    //       variant, which is the variant the first trigger has in the first tab (the triggers are in tab order);
    //       null when it is not a trigger
    public static function triggerKey(array $ids, array $candidates): ?int
    {
        if (count($ids) >= 3) {
            $counts = array_count_values($ids);
            $own = array_search(1, $counts, true);

            return $own === false || count($counts) !== 2 ? null : (int) array_search($own, $ids, true);
        }
        $selected = reset($candidates)['0'];

        return (int) array_search($selected, $ids, true);
    }
}
