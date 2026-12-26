<?php

namespace celo4ever\fieldslibrary\figma\interpret;

use celo4ever\fieldslibrary\figma\toolkit\CmsDeclaration;
use celo4ever\fieldslibrary\figma\toolkit\Issues;

/**
 * A menu on phones (DESIGN-CONTRACT C16): a set with a Menu property, Closed then Open. The Open variant shows the
 * same layers as its Closed one and one more, the panel, which every other variant holds hidden; a layer of the
 * Closed variant whose prototype changes the set to the Open one on a click is the toggle, and its look in the Open
 * variant (another icon, the close one) is kept. Inside the panel, a list or a button named like one outside it
 * shows that one's content (mirror()). Tabs reads the variants (its panels, without triggers). Pure.
 *
 * @internal
 */
final class Menu
{
    // The options of a menu property, in this order.
    private const CLOSED = '/^closed$/i';

    private const OPEN = '/^open(ed)?$/i';

    // The prototype triggers that open a menu: a click or a press.
    private const CLICKS = ['ON_CLICK', 'ON_PRESS'];

    // Pre:  $versions, $layers and $tabs are the interpreter's
    // Post: the menu is read through them
    public function __construct(private readonly Versions $versions, private readonly Layers $layers, private readonly Tabs $tabs)
    {
    }

    // Pre:  as Tabs::read()
    // Post: returns null for a component without a Menu property; else {property, options, panel (its path), toggle
    //       (its path), breakpoint (the version the toggle opens), open {<toggle path>: its layer in the Open variant},
    //       images {<bp>: the Open variant's image}, transition and closing (the toggle's change to Open and its
    //       Open look's back to Closed, Looks::fading(), or null), layers (each version's union over Closed and Open,
    //       Tabs::read())}; and, each the error contract.menu (C16) with nothing read: a property whose options are
    //       not Closed then Open, an Open variant that shows no layer more than its Closed one or more than one, and
    //       no toggle. Both changes fading at another time is the warning interpret.menu.transition
    public function read(array $snapshot, array $style, array $overrides, array $layers, Issues $issues): ?array
    {
        $property = Versions::roles($snapshot['root']['properties'])['menu'];
        if ($property === null) {
            return null;
        }
        $options = array_values($snapshot['root']['properties'][$property]);
        if (count($options) !== 2 || preg_match(self::CLOSED, (string) $options[0]) !== 1 || preg_match(self::OPEN, (string) $options[1]) !== 1) {
            self::error($issues, null, "C16 · S11: the menu property “{$property}” takes two options, Closed then Open (it has " . implode(', ', $options) . ').', "Give the property “{$property}” the options Closed (first) and Open.");

            return null;
        }
        $read = $this->tabs->read($snapshot, $style, $overrides, $layers, $issues, $property, false);
        $panels = array_keys(array_filter($read['panels'] ?? [], static fn (int $key): bool => $key === 2));
        if ($read === null || count($panels) !== 1) {
            self::error($issues, null, 'C16 · S11: the Open variant shows ' . count($panels) . ' layers its Closed one hides: a menu shows one, its panel (a frame holding the menu).', 'Put the menu in one frame, «Menu panel», hidden in every variant but Open.');

            return null;
        }
        $open = [];
        $breakpoint = null;
        [$openVersions] = $this->versions->choose($snapshot, [$property => $options[1]] + $style, null);
        foreach ($openVersions as $bp => $variant) {
            $open[$bp] = $this->layers->of($variant, $snapshot, $overrides, $bp, count($openVersions) > 1, null);
        }
        $variants = static fn (string $option): array => array_flip(array_column(array_filter($snapshot['variants'], static fn (array $v): bool => ($v['properties'][$property] ?? null) === $option), 'nodeId'));
        $opens = $variants($options[1]);
        $toggle = null;
        $opening = null;
        foreach ($read['layers'] as $bp => $bpLayers) {
            foreach ($bpLayers as $path => $layer) {
                $opening = self::change($layer['node'], $opens);
                if ($opening !== null) {
                    $toggle = (string) $path;
                    $breakpoint = isset($open[$bp][$path]) ? (string) $bp : null;
                    break 2;
                }
            }
        }
        if ($toggle === null) {
            self::error($issues, null, 'C16 · S11: no layer of the Closed variant opens the menu: give the toggle (the menu icon) a prototype On click → Change to the Open variant.', 'Give the menu icon the prototype interaction On click → Change to the Open variant, and its Open look On click → Change to the Closed one.');

            return null;
        }
        $layer = null;
        foreach ($read['layers'] as $bpLayers) {
            $layer = $bpLayers[$toggle] ?? $layer;
        }
        if (($layer['node']['type'] ?? null) !== 'INSTANCE' || !CmsDeclaration::componentDeclares($snapshot, (string) ($layer['node']['componentId'] ?? ''), CmsDeclaration::ICON)) {
            self::error($issues, null, 'C16 · S11: the menu toggle “' . LayerPaths::clean((string) ($layer['node']['name'] ?? $toggle)) . '” is no icon: the CMS draws the toggle as a button holding an icon (C15).', 'Make the menu toggle an instance of an icon component (CMS: icon), its Open look another variant of it (the close icon).');

            return null;
        }

        // The bar looks as it is closed: what the Open variant changes on it but its panel and its toggle is lost.
        $bar = array_diff_key($read['changed'] ?? [], [$toggle => true]);
        if ($bar !== []) {
            $layer = static fn (int|string $path): array => array_values(array_filter(array_map(static fn (array $version): ?array => $version[(string) $path] ?? null, $read['layers'])))[0];
            $name = static fn (int|string $path): string => (string) $path === '' ? 'the bar itself' : '“' . LayerPaths::clean((string) $layer($path)['node']['name']) . '”';
            $issues->add('interpret.menu.look', Issues::WARNING, null, 'The Open variant also changes ' . implode(', ', array_map($name, array_keys($bar))) . ': the CMS draws the bar as it is closed, and opens only its panel.', ['figmaIds' => array_map(static fn (int|string $path): string => $layer($path)['figmaId'], array_keys($bar))]);
        }

        $animation = static fn (?array $action): ?array => is_array($action['transition'] ?? null) ? Looks::fading($action['transition']) : null;
        $transition = $animation($opening);
        $closing = $animation($breakpoint === null ? null : self::change($open[$breakpoint][$toggle]['node'], $variants($options[0])));
        if (($transition['fade'] ?? false) && ($closing['fade'] ?? false) && [$transition['ms'], $transition['easing']] !== [$closing['ms'], $closing['easing']]) {
            $issues->add('interpret.menu.transition', Issues::WARNING, null, "C16: the menu opens in {$transition['ms']} ms ({$transition['easing']}) and closes in {$closing['ms']} ms ({$closing['easing']}): its panel fades both ways in the opening's time.", ['rule' => 'C16', 'step' => 'S11', 'fix' => 'Give the toggle\'s two prototype changes, to Open and back to Closed, the same animation.']);
        }

        return [
            'property' => $property,
            'options' => $options,
            'panel' => (string) $panels[0],
            'toggle' => $toggle,
            'breakpoint' => $breakpoint,
            'open' => $breakpoint === null ? [] : [$toggle => $open[$breakpoint][$toggle]],
            'images' => $read['images']['2'] ?? [],
            'transition' => $transition,
            'closing' => $closing,
            'layers' => $read['layers'],
        ];
    }

    // Pre:  $nodes are the structure's nodes by id over $tree; $menu is read()'s result, whose layers $tree holds
    // Post: returns $nodes where the panel's node has 'menu' {panel: true} and the toggle's 'menu' {toggle: true,
    //       open?}, open what its Open look changes {figmaId, …Looks::diff()} (another icon), when it changes
    public static function mark(array $nodes, LayerTree $tree, array $menu, array $snapshot): array
    {
        foreach ($tree->order as $path) {
            $id = $tree->id($path);
            if ($id === null) {
                continue;
            }
            if ($path === $menu['panel']) {
                $nodes[$id]['menu'] = ['panel' => true];
            }
            if ($path !== $menu['toggle']) {
                continue;
            }
            $nodes[$id]['menu'] = ['toggle' => true];
            $changed = $menu['open'][$path] ?? null;
            $default = $menu['breakpoint'] === null ? null : ($tree->layers[$menu['breakpoint']][$path] ?? null);
            if ($changed !== null && $default !== null) {
                $diff = Looks::diff($nodes[$id], $default, $changed, $snapshot);
                if ($diff !== []) {
                    $nodes[$id]['menu']['open'] = ['figmaId' => $changed['figmaId']] + $diff;
                }
            }
        }

        return $nodes;
    }

    // Pre:  $nodes are the structure's nodes by id, lists collapsed, the panel marked (mark())
    // Post: returns $nodes where a node inside the panel that shows the same content as one outside it has
    //       'mirror', that node's id: a list template whose list has the label (its frame's name) and the component
    //       of a list outside the panel, and a button with the name and the set of a button outside it. A list or
    //       a button inside the panel named like one outside it but of another kind is the error contract.menu
    public static function mirror(array $nodes, Issues $issues): array
    {
        $panel = null;
        foreach ($nodes as $id => $node) {
            if (($node['menu']['panel'] ?? false) === true) {
                $panel = (string) $id;
            }
        }
        if ($panel === null) {
            return $nodes;
        }
        $inside = [];
        $stack = [$panel];
        while ($stack !== []) {
            $id = array_pop($stack);
            $inside[$id] = true;
            foreach ($nodes[$id]['children'] as $child) {
                $stack[] = $child;
            }
        }
        $kind = static fn (array $node): ?array => is_array($node['list'] ?? null)
            ? ['list', $node['list']['label'], $node['instance']['set'] ?? $node['instance']['component'] ?? null]
            : ($node['role'] === 'button' ? ['button', $node['label'], $node['instance']['set'] ?? $node['instance']['component'] ?? null] : null);
        foreach (array_keys($inside) as $id) {
            $mine = $kind($nodes[$id]);
            if ($mine === null) {
                continue;
            }
            foreach ($nodes as $other => $node) {
                $theirs = isset($inside[$other]) ? null : $kind($node);
                if ($theirs === null || $theirs[1] !== $mine[1] || ($theirs[0] === 'list') !== ($mine[0] === 'list')) {
                    continue;
                }
                if ($theirs !== $mine) {
                    self::error($issues, (string) $id, "C16 · S11: “{$mine[1]}” in the menu panel is named like a {$theirs[0]} of the bar but is not the same: a mirror shows the same content, a list of the same component or a button of the same set.", "Make “{$mine[1]}” in the menu panel the same kind as the bar's (a list of the same item component, a button of the same set), or rename it.");
                    break;
                }
                $nodes[$id]['mirror'] = (string) $other;
                break;
            }
        }

        return $nodes;
    }

    // Pre:  $nodes are the structure's nodes by id, lists collapsed, the panel marked (mark())
    // Post: records interpret.menu.row (C16 · S11), a warning, when a link stacked in a column of the panel takes
    //       less than its row in a version: it, or a layer between it and the panel, is not Fill width, so only its
    //       content takes a tap; or a column holding two links or more spaces them by a gap, a band between two rows
    //       that takes none. A link in a row of the panel (a row of icons) is no menu row. The import keeps the
    //       design as it is: the fix is the design's, each link filling the row at the row's Fixed height
    public static function rows(array $nodes, Issues $issues): void
    {
        $panel = null;
        foreach ($nodes as $id => $node) {
            if (($node['menu']['panel'] ?? false) === true) {
                $panel = (string) $id;
            }
        }
        if ($panel === null) {
            return;
        }
        $isLink = static fn (array $node): bool => $node['role'] === 'button' && ($node['instance']['cms'] ?? null) === CmsDeclaration::LINK;
        $column = static fn (string $id, string $version): bool => ($nodes[$id]['layout'][$version]['direction'] ?? null) === 'column';
        $parents = [];
        $stack = [$panel];
        while ($stack !== []) {
            $id = array_pop($stack);
            foreach ($nodes[$id]['children'] as $child) {
                $parents[(string) $child] = $id;
                $stack[] = (string) $child;
            }
        }
        [$narrow, $gaps] = [[], []];
        foreach (array_keys($parents) as $id) {
            $node = $nodes[$id];
            foreach (array_keys($node['size'] ?? []) as $version) {
                if ($isLink($node) && $column($parents[$id], (string) $version)) {
                    for ($layer = $id; $layer !== $panel; $layer = $parents[$layer]) {
                        $size = $nodes[$layer]['size'][$version] ?? null;
                        if ($size !== null && $column($parents[$layer], (string) $version) && $size['h']['sizing'] !== 'fill' && $size['alignSelf'] !== 'stretch') {
                            $narrow[$layer] ??= (string) $version;
                        }
                    }
                }
                $links = 0;
                foreach ($node['children'] as $child) {
                    $links += $isLink($nodes[$child]) ? count($nodes[$child]['list']['items'] ?? [true]) : 0;
                }
                $gap = (float) ($node['layout'][$version]['gap'] ?? 0);
                if ($links >= 2 && $column($id, (string) $version) && $gap > 0) {
                    $gaps[$id] ??= [$gap, (string) $version];
                }
            }
        }
        if ($narrow === [] && $gaps === []) {
            return;
        }
        $name = static fn (string $id): string => '“' . $nodes[$id]['label'] . '”';
        $names = static function (array $ids) use ($name): string {
            $all = array_map(static fn (int|string $id): string => $name((string) $id), array_keys($ids));

            return count($all) === 1 ? $all[0] : implode(', ', array_slice($all, 0, -1)) . ' and ' . $all[count($all) - 1];
        };
        $found = $narrow === [] ? [] : [$names($narrow) . (count($narrow) > 1 ? ' are only as wide as their content' : ' is only as wide as its content')];
        foreach ($gaps as $id => [$gap]) {
            $found[] = $name((string) $id) . " spaces its links by {$gap} px";
        }
        $fix = ($narrow === [] ? '' : 'Set ' . $names($narrow) . ' to Fill width. ') . 'Make the gap between links 0 and give each link a Fixed height, its row\'s (its line plus the gap, such as 44 px for a 24 px line), so every row takes the tap across the panel.';
        $issues->add('interpret.menu.row', Issues::WARNING, $panel, 'C16: in the menu panel, ' . implode(', and ', $found) . ": a tap beside a link's text or between two rows opens nothing.", [
            'rule' => 'C16', 'step' => 'S11', 'fix' => $fix,
            'figmaIds' => array_values(array_unique([
                ...array_map(static fn (string $version, int|string $id): string => (string) $nodes[$id]['figmaId'][$version], $narrow, array_keys($narrow)),
                ...array_map(static fn (array $gap, int|string $id): string => (string) $nodes[$id]['figmaId'][$gap[1]], $gaps, array_keys($gaps)),
            ])),
        ]);
    }

    // Pre:  $node is a REST node; $destinations holds variant ids as keys
    // Post: returns its first prototype action that changes the set to one of $destinations on a click or a
    //       press, or null
    private static function change(array $node, array $destinations): ?array
    {
        foreach ($node['interactions'] ?? [] as $interaction) {
            foreach (in_array($interaction['trigger']['type'] ?? null, self::CLICKS, true) ? $interaction['actions'] ?? [] : [] as $action) {
                if (is_array($action) && ($action['navigation'] ?? null) === 'CHANGE_TO' && isset($destinations[(string) ($action['destinationId'] ?? '')])) {
                    return $action;
                }
            }
        }

        return null;
    }

    // Pre:  $node is the id of the node the issue is on, or null
    // Post: the error contract.menu (C16 · S11) is added to $issues with $message and $fix
    private static function error(Issues $issues, ?string $node, string $message, string $fix): void
    {
        $issues->add('contract.menu', Issues::ERROR, $node, $message, ['rule' => 'C16', 'step' => 'S11', 'fix' => $fix]);
    }
}
