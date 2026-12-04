<?php

namespace celo4ever\fieldslibrary\figma\interpret;

use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\toolkit\Naming;
use celo4ever\fieldslibrary\figma\translate\Mapping;

/**
 * Lists by declaration (docs/figma/CONTRACTS.md §3, Lists; DESIGN-CONTRACT C6): a run of sibling instances of one
 * component, or of one set's variants, is one list, named after the frame that holds it and its item after the
 * component; buttons and links group by their own variant, their style preset. The run collapses into its first
 * item, the template, which keeps every item's content and boxes but one look. Items on different style options
 * of their set are the error contract.list, since the template would keep only the first one's; repeated layers
 * that are not instances are no list (the validator's contract.list). Pure.
 *
 * @internal
 */
final class Lists
{
    // Pre:  $nodes is id => structure node in pre-order; $issues the structure's issues
    // Post: returns $nodes where every run of two or more consecutive siblings that are the same item (itemKey()) is
    //       collapsed into its first item, the list's template: it takes its component's name as id and label, and
    //       'list' {id, label, items [{figmaId, content {<template node id>: text|null}, boxes {<template node id>:
    //       {<bp>: box}}, texts? {<rich template node id>: {<bp>: text}}, lists? {<nested list template id>: [its
    //       items]}, shown? {<template node id a BOOLEAN shows>: bool}, images? {<template node id>: imageRef}, looks?
    //       {<template node id>: {<bp>: {text?, fills?, opacity?}}}}]} (the boxes, for Verify, of the item's layers that
    //       the template nodes stand for, null where a BOOLEAN hides the layer; the texts, of its rich ones; the items of
    //       each list inside it, which collapsed first; whether each switched layer shows in the item, its switch's
    //       value; the image each layer with an image fill shows in the item, its sample's; the look of each layer, for
    //       Verify, since the template keeps one: look()); the other items and their subtrees are gone. Each list is the info interpret.list.found, and an item missing from a version the
    //       warning interpret.list.versions; instances of one component side by side that are not all the same item
    //       the warning interpret.list.differs (differing()); items on different style options of their set
    //       (Mapping::styleKeyOf(), its role properties left out) the error contract.list (C6 · S6), data {rule, step,
    //       fix, styles}
    public static function collapse(array $nodes, Issues $issues): array
    {
        // In post-order, children before their parent and left to right: a list inside each item collapses before
        // the items are compared, so items whose inner lists differ in length are still the same item, and the
        // first item, the one that stays, takes the inner list's free names. A menu panel's lists (C16) mirror the
        // bar's, so they come last, wherever the panel lies: the bar's lists keep the names they have without it.
        $root = array_key_first($nodes);
        $order = $root === null ? [] : self::postOrder($nodes, (string) $root);
        $panel = [];
        foreach ($nodes as $id => $node) {
            if (($node['menu']['panel'] ?? false) === true) {
                $panel += array_flip(self::postOrder($nodes, (string) $id));
            }
        }
        $order = [...array_values(array_filter($order, static fn (string $id): bool => !isset($panel[$id]))), ...array_values(array_filter($order, static fn (string $id): bool => isset($panel[$id])))];
        foreach ($order as $id) {
            if (!isset($nodes[$id]) || $nodes[$id]['role'] !== 'container') {
                continue;
            }
            $children = $nodes[$id]['children'];
            $keys = array_map(static fn (string $child): ?string => self::itemKey($nodes, $child), $children);
            self::differing($nodes, $children, $keys, $issues);
            for ($i = 0, $j = 1; $i < count($children); $i = $j, $j = $i + 1) {
                while ($keys[$i] !== null && $j < count($children) && $keys[$j] === $keys[$i]) {
                    $j++;
                }
                if ($j - $i >= 2) {
                    $nodes = self::run($nodes, array_slice($children, $i, $j - $i), $issues);
                }
            }
        }

        return $nodes;
    }

    // Pre:  $id is a node of $nodes
    // Post: returns what makes siblings items of one list, or null for a node that never is one (anything but an
    //       instance): its role, its set (or its component outside a set; a button's own variant, since its variant
    //       is its style preset, C5, and a list's items share one), and the shape of its subtree (roles and names
    //       without numbers)
    public static function itemKey(array $nodes, string $id): ?string
    {
        $kind = self::kindOf($nodes, $id);
        if ($kind === null) {
            return null;
        }
        $shape = static function (string $child) use (&$shape, $nodes): string {
            return $nodes[$child]['role'] . ':' . Naming::stem($nodes[$child]['label']) . '(' . implode(',', array_map($shape, $nodes[$child]['children'])) . ')';
        };

        return "{$kind}|" . implode(',', array_map($shape, $nodes[$id]['children']));
    }

    // Pre:  $id is a node of $nodes
    // Post: returns what an item of a list is an instance of, itemKey() without its subtree's shape: its role and its
    //       set (or its component outside a set; a button's own variant); null for a node that is no instance
    private static function kindOf(array $nodes, string $id): ?string
    {
        $node = $nodes[$id];
        $componentId = $node['instance']['componentId'] ?? '';
        if ($componentId === '') {
            return null;
        }
        $what = $node['role'] !== 'button' && is_string($node['instance']['set'] ?? null) ? "set:{$node['instance']['set']}" : "component:{$componentId}";

        return "{$node['role']}|{$what}";
    }

    // Pre:  $children are a container's children in $nodes, in order; $keys their itemKey()s
    // Post: for every run of two or more consecutive children that are instances of one component (kindOf()) but not
    //       all the same item (itemKey()), the warning interpret.list.differs names the first layer that tells the
    //       first two different neighbours apart (layerApart()): Figma declares no list there, so each imports as an
    //       element of its own (C6); data {layer, items (the run's labels), figmaId (the second neighbour's)}
    private static function differing(array $nodes, array $children, array $keys, Issues $issues): void
    {
        $kinds = array_map(static fn (string $child): ?string => self::kindOf($nodes, $child), $children);
        for ($i = 0, $j = 1; $i < count($children); $i = $j, $j = $i + 1) {
            while ($kinds[$i] !== null && $j < count($children) && $kinds[$j] === $kinds[$i]) {
                $j++;
            }
            $k = $i + 1;
            while ($k < $j && $keys[$k] === $keys[$k - 1]) {
                $k++;
            }
            if ($k >= $j) {
                continue;
            }
            [$a, $b] = [$nodes[$children[$k - 1]], $nodes[$children[$k]]];
            $layer = self::layerApart($nodes, $a['id'], $b['id']);
            $component = $a['instance']['set'] ?? $a['instance']['component'] ?? '';
            $issues->add('interpret.list.differs', Issues::WARNING, null, "“{$a['label']}” and “{$b['label']}”, instances of “{$component}” side by side, differ in the layer “{$layer}”: they are no list, so each imports as an element of its own.", [
                'layer' => $layer,
                'items' => array_map(static fn (string $child): string => (string) $nodes[$child]['label'], array_slice($children, $i, $j - $i)),
                'figmaId' => $b['figmaId'],
            ]);
        }
    }

    // Pre:  $a and $b are nodes of $nodes whose subtrees differ in shape (itemKey())
    // Post: returns the path ('Content / Badge', each layer's name without its number) of the first layer, in
    //       pre-order, that one of them has and the other does not have there: the one it lacks anywhere first, else
    //       the first one's
    private static function layerApart(array $nodes, string $a, string $b): string
    {
        $layers = static function (string $id, string $at) use (&$layers, $nodes): array {
            $out = [];
            foreach ($nodes[$id]['children'] as $child) {
                $path = ($at === '' ? '' : "{$at} / ") . Naming::stem((string) $nodes[$child]['label']);
                $out[] = "{$nodes[$child]['role']}:{$path}";
                array_push($out, ...$layers($child, $path));
            }

            return $out;
        };
        [$left, $right] = [$layers($a, ''), $layers($b, '')];
        $at = 0;
        while ($at < max(count($left), count($right)) - 1 && ($left[$at] ?? null) === ($right[$at] ?? null)) {
            $at++;
        }
        $pick = match (true) {
            isset($left[$at]) && !in_array($left[$at], $right, true) => $left[$at],
            isset($right[$at]) && !in_array($right[$at], $left, true) => $right[$at],
            default => $left[$at] ?? $right[$at],
        };

        return substr($pick, strpos($pick, ':') + 1);
    }

    // Pre:  $run lists two or more consecutive sibling ids of $nodes with the same itemKey()
    // Post: returns $nodes with the run collapsed as collapse() says
    private static function run(array $nodes, array $run, Issues $issues): array
    {
        // The template is the first item that has every version an item has, so the list shows wherever one does.
        $versions = array_keys(array_merge(...array_map(static fn (string $id): array => $nodes[$id]['figmaId'], $run)));
        $t = 0;
        foreach ($run as $k => $id) {
            if (array_diff($versions, array_keys($nodes[$id]['figmaId'])) === []) {
                $t = $k;
                break;
            }
        }
        $template = $run[$t];
        $parent = $nodes[$nodes[$template]['parent']] ?? null;
        // A list is named after the frame that holds it, its item after the component (C6, S6).
        $component = $nodes[$template]['instance']['set'] ?? $nodes[$template]['instance']['component'] ?? null;
        $stem = is_string($component) && $component !== '' ? trim((string) preg_replace('/\s*\/\s*/', ' ', $component)) : Naming::stem($nodes[$template]['label']);
        $label = $parent !== null && count($parent['children']) === count($run) ? $parent['label'] : Naming::plural($stem);
        $orders = array_map(static fn (string $root): array => self::subtree($nodes, $root), $run);
        $gone = array_flip(array_merge(...array_values(array_diff_key($orders, [$t => true]))));
        $taken = array_keys(array_diff_key($nodes, $gone, [$template => true]));
        // A name with nothing ASCII left falls back to the Figma id of what it names: the item's component, the
        // list's frame.
        $itemId = Naming::unique(Naming::camel($stem, (string) ($nodes[$template]['instance']['componentId'] ?? '')), $taken);
        $lists = array_column(array_filter(array_column($nodes, 'list')), 'id');
        $listId = Naming::unique(Naming::camel($label, $parent['figmaId'] ?? null), [...$taken, $itemId, ...$lists]);
        $templateIds = array_replace($orders[$t], [0 => $itemId]);

        $items = [];
        $icons = [];
        $own = [];
        foreach ($orders as $rank => $order) {
            $content = [];
            $links = [];
            $boxes = [];
            $texts = [];
            $lists = [];
            $shown = [];
            $images = [];
            $looks = [];
            // An inner list of this item keys its items by this item's node ids: the template's stand for them.
            $rename = array_combine($order, $templateIds);
            foreach ($templateIds as $k => $templateId) {
                $node = $nodes[$order[$k]];
                if (in_array($node['role'], ['text', 'button', 'image'], true)) {
                    $content[$templateId] = $node['content'] ?? null;
                }
                // A text's own link, or the link a box opens (C20): each item's.
                if (is_string($node['link'] ?? $node['href'] ?? null)) {
                    $links[$templateId] = $node['link'] ?? $node['href'];
                }
                if ($node['role'] === 'button' && is_array($node['instance'] ?? null)) {
                    $own[$templateId][$rank]['style'] = Mapping::styleKeyOf($node['instance']) ?? Mapping::componentKey($node['instance']);
                }
                $own[$templateId][$rank]['strokes'] = array_map(static fn (array $paint): array => array_intersect_key($paint, ['strokes' => true, 'strokeWidths' => true]), $node['paint'] ?? []);
                // An item's image is its content, but how its fill crops and fits it is the item's look.
                $own[$templateId][$rank]['image'] = array_map(static fn (array $paint): array => array_values(array_map(static fn (array $fill): array => array_intersect_key($fill, ['scaleMode' => true, 'adjusted' => true, 'crop' => true]), array_filter($paint['fills'] ?? [], static fn (array $fill): bool => $fill['type'] === 'image'))), $node['paint'] ?? []);
                if ($node['rich'] ?? false) {
                    $texts[$templateId] = $node['text'];
                }
                if ($k > 0 && is_array($node['list'] ?? null)) {
                    $lists[$templateId] = self::renameItems($node['list']['items'], $rename);
                }
                if (isset($node['references']['visible'])) {
                    $shown[$templateId] = ($node['shown'] ?? true) !== false;
                }
                $image = self::imageRef($node);
                if ($image !== null) {
                    $images[$templateId] = $image;
                }
                $look = self::look($node);
                if ($look !== []) {
                    $looks[$templateId] = $look;
                }
                if ($node['role'] === 'icon') {
                    $icons[$templateId]['label'] ??= $node['label'];
                    $icons[$templateId]['drawn'][$rank] = (string) ($node['icon'] ?? '');
                }
                $boxes[$templateId] = array_map(static fn (array $size): ?array => ($node['shown'] ?? true) === false ? null : $size['box'], $node['size']);
            }
            $root = $nodes[$run[$rank]];
            $items[] = ['figmaId' => $root['figmaId'], 'content' => $content, 'boxes' => $boxes] + ($texts === [] ? [] : ['texts' => $texts]) + ($lists === [] ? [] : ['lists' => $lists]) + ($shown === [] ? [] : ['shown' => $shown]) + ($images === [] ? [] : ['images' => $images]) + ($looks === [] ? [] : ['looks' => $looks]) + ($links === [] ? [] : ['links' => $links]);
            $missing = array_diff(array_keys($nodes[$template]['figmaId']), array_keys($root['figmaId']));
            if ($missing !== []) {
                $issues->add('interpret.list.versions', Issues::WARNING, $itemId, "“{$root['label']}” is missing at " . implode(', ', $missing) . ": every item of “{$label}” shows at every breakpoint.", ['item' => $rank, 'breakpoints' => array_values($missing)]);
            }
        }

        $hidden = array_diff($versions, array_keys($nodes[$template]['figmaId']));
        if ($hidden !== []) {
            $issues->add('interpret.list.versions', Issues::WARNING, $itemId, "No item of “{$label}” has every version, and its template, the first item, is missing at " . implode(', ', $hidden) . ': the list hides there.', ['item' => $t, 'breakpoints' => array_values($hidden)]);
        }

        // An item draws the template's icon: a list has no field that chooses one.
        foreach ($icons as $templateId => $icon) {
            $count = count(array_unique($icon['drawn']));
            if ($count > 1) {
                $issues->add('interpret.list.item_icon', Issues::WARNING, (string) $templateId, "“{$icon['label']}” draws {$count} different icons in the items of “{$label}”: every item draws the first one's, since no field chooses an item's icon.", ['icons' => $icon['drawn']]);
            }
        }

        $out = [];
        foreach ($nodes as $id => $node) {
            $id = (string) $id;
            if (isset($gone[$id])) {
                continue;
            }
            if ($id === $template) {
                $id = $itemId;
                $node = ['id' => $itemId, 'label' => $stem] + $node;
                $node['list'] = ['id' => $listId, 'label' => $label, 'items' => $items];
            }
            if ($node['parent'] === $template) {
                $node['parent'] = $itemId;
            }
            $node['children'] = array_values(array_map(static fn (string $c): string => $c === $template ? $itemId : $c, array_filter($node['children'], static fn (string $c): bool => !isset($gone[$c]))));
            $out[$id] = $node;
        }
        $issues->add('interpret.list.found', Issues::INFO, $itemId, sprintf('%d items “%s” become the list “%s”: a Matrix field with one entry per item, the first item its template.', count($run), $stem, $label), ['count' => count($run)]);
        // The template keeps one look, so items of another style would lose theirs: a list's items share one style.
        $styles = array_values(array_unique(array_filter(array_map(static fn (string $id): ?string => Mapping::styleKeyOf($nodes[$id]['instance']), $run))));
        if (count($styles) <= 1) {
            self::itemLooks($items, $t, $own, $itemId, $label, $issues);
        }
        if (count($styles) > 1) {
            $issues->add('contract.list', Issues::ERROR, $itemId,
                sprintf('C6 · S6: the %d items “%s” of “%s” are on different styles (%s): a list\'s items share one style, so every item would take the first one\'s look.', count($run), $stem, $label, implode(', ', $styles)),
                ['rule' => 'C6', 'step' => 'S6', 'fix' => sprintf('Give the items of “%s” the same style options; or, if each is a fixed element with its own look, make each an instance of a component of its own, not of one set\'s variants.', $label), 'styles' => $styles]);
        }

        return $out;
    }

    // Pre:  $items are a list's items (run()), $t the template's rank; $own maps a template node id to what each
    //       item's node there draws beyond its looks, by rank: its button's style key ('style'), its strokes and
    //       their widths per version ('strokes'), and how its image fills fit and crop ('image'); $itemId and $label
    //       name the list
    // Post: an item whose own look differs from the template's (an overridden colour, type, opacity, stroke or image
    //       crop: looks without its images and its runs' marks, which are content) or whose button is on another
    //       style is the warning interpret.list.item_look, once for the list: every item draws the template's look.
    //       An item is compared at the versions it has
    private static function itemLooks(array $items, int $t, array $own, string $itemId, string $label, Issues $issues): void
    {
        $paint = static fn (array $looks): array => array_map(static fn (array $bps): array => array_map(static fn (array $look): array => [
            'text' => array_diff_key($look['text'] ?? [], ['mixed' => true]),
            'fills' => array_values(array_filter($look['fills'] ?? [], static fn (array $fill): bool => $fill['type'] !== 'image')),
            'opacity' => $look['opacity'] ?? 1.0,
        ], $bps), $looks);
        $reference = $paint($items[$t]['looks'] ?? []);
        // An item is compared at the versions it has: one a version lacks shows nothing there to differ in.
        $versions = static fn (array $item): array => array_flip(array_keys($item['figmaId'] ?? []));
        $at = static fn (array $byBreakpoint, array $item) => array_intersect_key($byBreakpoint, $versions($item));
        $differ = [];
        foreach ($items as $rank => $item) {
            foreach ($paint($item['looks'] ?? []) + array_fill_keys(array_keys($reference), []) as $node => $look) {
                if ($look != $at($reference[$node] ?? [], $item)) {
                    $differ[(string) $node][] = $rank + 1;
                }
            }
        }
        // What a node draws by breakpoint (its strokes, its image's fit) at the item's versions; its style as it is.
        $drawnAt = static fn (array $drawn, array $item): array => array_map(static fn (mixed $value): mixed => is_array($value) ? $at($value, $item) : $value, $drawn);
        foreach ($own as $node => $ranks) {
            foreach ($ranks as $rank => $drawn) {
                if ($drawnAt($drawn, $items[$rank]) != $drawnAt($ranks[$t] ?? [], $items[$rank])) {
                    $differ[(string) $node][] = $rank + 1;
                }
            }
        }
        if ($differ === []) {
            return;
        }
        $ranks = array_values(array_unique(array_merge(...array_values($differ))));
        sort($ranks);
        $issues->add('interpret.list.item_look', Issues::WARNING, $itemId, sprintf('The item%s %s of “%s” look otherwise than its template in Figma (%s): a list draws one look, so every item takes the template\'s.', count($ranks) > 1 ? 's' : '', implode(', ', $ranks), $label, implode(', ', array_keys($differ))), ['items' => $ranks, 'nodes' => array_map(static fn (array $r): array => array_values(array_unique($r)), $differ)]);
    }

    // Pre:  $node is a node of the collapse
    // Post: returns {<bp>: {text?, fills?, opacity?, strokes?, strokeWidths?, radius?, effects?}}, what Verify compares
    //       of the node's own look per version: its text's colour, size, weight, line height, tracking and whether
    //       its runs are mixed; its fills; its layer opacity; its strokes and their widths, its corners' radius and
    //       its effects. [] when it has none
    private static function look(array $node): array
    {
        $look = [];
        foreach (Versions::BREAKPOINT_ORDER as $bp) {
            $entry = [];
            if (is_array($node['text'][$bp] ?? null)) {
                $entry['text'] = array_intersect_key($node['text'][$bp], array_flip(['color', 'sizePx', 'weight', 'lineHeight', 'letterSpacingPx', 'mixed']));
            }
            if (($node['paint'][$bp]['fills'] ?? []) !== []) {
                $entry['fills'] = $node['paint'][$bp]['fills'];
            }
            if (isset($node['paint'][$bp]['opacity'])) {
                $entry['opacity'] = $node['paint'][$bp]['opacity'];
            }
            $paint = $node['paint'][$bp] ?? [];
            if (($paint['strokes'] ?? []) !== []) {
                $entry['strokes'] = $paint['strokes'];
                $entry['strokeWidths'] = $paint['strokeWidths'] ?? [];
            }
            if (array_filter($paint['radius'] ?? []) !== []) {
                $entry['radius'] = $paint['radius'];
            }
            if (($paint['effects'] ?? []) !== []) {
                $entry['effects'] = $paint['effects'];
            }
            if ($entry !== []) {
                $look[$bp] = $entry;
            }
        }

        return $look;
    }

    // Pre:  $node is a node of the collapse
    // Post: returns the imageRef of its first image fill in its widest version, the image its sample shows
    //       (build\SampleImages::of()); null when it has none
    private static function imageRef(array $node): ?string
    {
        $paint = [];
        foreach (Versions::BREAKPOINT_ORDER as $bp) {
            $paint = $node['paint'][$bp] ?? $paint;
        }
        foreach ($paint['fills'] ?? [] as $fill) {
            if (($fill['type'] ?? null) === 'image' && is_string($fill['imageRef'] ?? null)) {
                return $fill['imageRef'];
            }
        }

        return null;
    }

    // Pre:  $items are list items (run()); $rename maps node ids to the ids that stand for them
    // Post: returns the items with every node id key of their content, texts, boxes, switched layers, images, looks,
    //       links and inner lists renamed
    private static function renameItems(array $items, array $rename): array
    {
        $keys = static fn (array $map): array => array_combine(array_map(static fn (string $id): string => $rename[$id] ?? $id, array_map('strval', array_keys($map))), array_values($map));
        foreach ($items as $i => $item) {
            foreach (['content', 'texts', 'boxes', 'shown', 'images', 'looks', 'links'] as $part) {
                if (isset($item[$part])) {
                    $items[$i][$part] = $keys($item[$part]);
                }
            }
            if (isset($item['lists'])) {
                $items[$i]['lists'] = array_map(static fn (array $inner): array => self::renameItems($inner, $rename), $keys($item['lists']));
            }
        }

        return $items;
    }

    // Pre:  $id is a node of $nodes
    // Post: returns the ids of $id and its descendants in post-order, left to right
    private static function postOrder(array $nodes, string $id): array
    {
        $out = [];
        foreach ($nodes[$id]['children'] as $child) {
            array_push($out, ...self::postOrder($nodes, $child));
        }
        $out[] = $id;

        return $out;
    }

    // Pre:  $id is a node of $nodes
    // Post: returns the ids of $id and its descendants, in pre-order
    private static function subtree(array $nodes, string $id): array
    {
        $out = [$id];
        foreach ($nodes[$id]['children'] as $child) {
            array_push($out, ...self::subtree($nodes, $child));
        }

        return $out;
    }
}
