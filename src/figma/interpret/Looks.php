<?php

namespace celo4ever\fieldslibrary\figma\interpret;

use celo4ever\fieldslibrary\figma\toolkit\Box;
use celo4ever\fieldslibrary\figma\toolkit\Issues;

/**
 * What another look of a layer changes (docs/figma/CONTRACTS.md §3, Hover, a card's hover and tabs): a variant that
 * stands for the component under the pointer, a card under the pointer or another tab shows the same layers with
 * another paint, text or button variant, and its prototype says how the change animates. Pure.
 *
 * @internal
 */
final class Looks
{
    // A solid fill this opaque or less is a tint over what is under it (a hover wash), not a button's own colour.
    private const OWN_FILL_OPACITY = 0.5;

    // The prototype animations that fade in what a change shows (a tab's panel, a menu's panel): a dissolve, or a
    // smart animate between variants.
    public const FADES = ['DISSOLVE', 'SMART_ANIMATE'];

    // Pre:  $node is a structure node; $default and $changed are its layer (Layers::walk()'s) in the version and in
    //       another look of it; $snapshot their snapshot
    // Post: returns what the other look changes: a button's instance (with its fill); an icon's component (another
    //       variant of its set, a drawing of its own) and its drawing's paint (C15); else its normalized paint (a
    //       text's fills are its glyph colour, which its text compares), and a text's text; [] when nothing changes
    public static function diff(array $node, array $default, array $changed, array $snapshot): array
    {
        $diff = [];
        if ($node['role'] === 'button') {
            $instance = $changed['instance'] + ['fill' => self::ownFill($changed['node'])];
            if ($instance !== $node['instance']) {
                $diff['instance'] = $instance;
            }
        } elseif ($node['role'] === 'icon') {
            $component = (string) ($changed['node']['componentId'] ?? '');
            if ($component !== (string) ($default['node']['componentId'] ?? '')) {
                $diff['icon'] = $component;
            }
            $paint = Normalize::paint(Interpreter::firstVector($changed['node']) ?? $changed['node']);
            if ($paint !== Normalize::paint(Interpreter::firstVector($default['node']) ?? $default['node'])) {
                $diff['paint'] = $paint;
            }
        } else {
            $own = static fn (array $paint): array => $node['role'] === 'text' ? array_diff_key($paint, ['fills' => true]) : $paint;
            $paint = Normalize::paint($changed['node']);
            if ($own($paint) !== $own(Normalize::paint($default['node']))) {
                $diff['paint'] = $paint;
            }
        }
        if ($node['role'] === 'text') {
            $text = Normalize::text($changed['node'], $snapshot['styles']);
            if ($text !== Normalize::text($default['node'], $snapshot['styles'])) {
                $diff['text'] = $text;
            }
        }

        return $diff;
    }

    // Pre:  $default and $changed are one layer (Layers::walk()'s) in the version and in another look of it
    // Post: returns what the other look changes that a look does not draw (diff() reads its paint, text style and
    //       variant), in this order: 'size' (a fixed width or height), 'position' (an absolute layer's place),
    //       'padding', 'gap', 'layout' (its direction, alignment or wrapping), 'rotation' and 'text' (a text's
    //       characters); [] when it changes none
    public static function geometry(array $default, array $changed): array
    {
        [$a, $b] = [$default['node'], $changed['node']];
        [$sizeA, $sizeB] = [Normalize::size($a, $default['origin']), Normalize::size($b, $changed['origin'])];
        [$layoutA, $layoutB] = [Normalize::layout($a), Normalize::layout($b)];
        $moved = static fn (string $axis): bool => abs($sizeA['box'][$axis] - $sizeB['box'][$axis]) > Box::SLACK;
        $differs = static fn (string ...$keys): bool => array_intersect_key($layoutA, array_flip($keys)) != array_intersect_key($layoutB, array_flip($keys));
        $changes = [
            'size' => $sizeA['h']['sizing'] === 'fixed' && $moved('w') || $sizeA['v']['sizing'] === 'fixed' && $moved('h'),
            'position' => $sizeA['absolute'] && ($moved('x') || $moved('y')),
            'padding' => $differs('padding'),
            'gap' => $differs('gap', 'crossGap'),
            'layout' => $differs('mode', 'direction', 'justify', 'align', 'wrap'),
            'rotation' => (Normalize::transform($a)['rotation'] ?? 0.0) !== (Normalize::transform($b)['rotation'] ?? 0.0),
            'text' => ($a['type'] ?? null) === 'TEXT' && Normalize::characters($a) !== Normalize::characters($b),
        ];

        return array_keys(array_filter($changes));
    }

    // Pre:  $changes maps node ids to {label, what}, what geometry() found of each layer of one look; $look names it
    //       ('hover', 'itemHover', 'active'), $when says when it shows ('on hover'); $bp is its breakpoint
    // Post: when a layer changes something, the warning interpret.look.geometry names each one and what it
    //       changes, which stays as at rest
    public static function reportGeometry(Issues $issues, array $changes, string $look, string $when, string $bp): void
    {
        if ($changes === []) {
            return;
        }
        $list = static fn (array $words): string => count($words) > 1 ? implode(', ', array_slice($words, 0, -1)) . ' and ' . end($words) : (string) reset($words);
        $parts = array_map(static fn (array $change): string => "“{$change['label']}”'s " . $list($change['what']), array_values($changes));
        $issues->add('interpret.look.geometry', Issues::WARNING, null, ucfirst($when) . ', Figma changes ' . implode('; ', $parts) . ', which a look does not draw: ' . (count($parts) > 1 ? 'they stay' : 'it stays') . ' as at rest.', ['look' => $look, 'breakpoint' => $bp, 'nodes' => array_map(static fn (array $change): array => $change['what'], $changes)]);
    }

    // Pre:  $interactions are a component's prototype interactions; $hover is its hover variant's id
    // Post: returns the animation of its change into $hover on the pointer (While hovering, Mouse enter)
    //       {type, ms, easing}, or null when it has none (an instant change, or no such interaction)
    public static function prototype(array $interactions, string $hover): ?array
    {
        foreach ($interactions as $interaction) {
            if (!in_array($interaction['trigger']['type'] ?? null, ['ON_HOVER', 'MOUSE_ENTER'], true)) {
                continue;
            }
            foreach ($interaction['actions'] ?? [] as $action) {
                if (is_array($action) && ($action['navigation'] ?? null) === 'CHANGE_TO' && (string) ($action['destinationId'] ?? '') === $hover && is_array($action['transition'] ?? null)) {
                    return self::animation($action['transition']);
                }
            }
        }

        return null;
    }

    // Pre:  $transition is a prototype action's REST transition
    // Post: returns {type, ms, easing}: its type, its duration in ms and its easing's type (LINEAR without one)
    public static function animation(array $transition): array
    {
        return ['type' => (string) ($transition['type'] ?? ''), 'ms' => (int) round((float) ($transition['duration'] ?? 0) * 1000), 'easing' => (string) ($transition['easing']['type'] ?? 'LINEAR')];
    }

    // Pre:  as animation()
    // Post: returns animation() and fade: whether what the change shows fades in (FADES)
    public static function fading(array $transition): array
    {
        $animation = self::animation($transition);

        return $animation + ['fade' => in_array($animation['type'], self::FADES, true)];
    }

    // Pre:  $node is a REST node
    // Post: returns the hex of the first visible solid fill more opaque than OWN_FILL_OPACITY of $node or of a
    //       visible descendant that is not a text, in pre-order (a button's own colour, wherever its component paints
    //       it), or null
    public static function ownFill(array $node): ?string
    {
        if (($node['type'] ?? null) !== 'TEXT') {
            foreach (Normalize::paints($node['fills'] ?? []) as $paint) {
                if ($paint['type'] === 'solid' && $paint['opacity'] > self::OWN_FILL_OPACITY) {
                    return $paint['hex'];
                }
            }
        }
        foreach ($node['children'] ?? [] as $child) {
            if (is_array($child) && ($child['visible'] ?? true) !== false) {
                $found = self::ownFill($child);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }
}
