<?php

namespace celo4ever\fieldslibrary\figma\interpret;

use celo4ever\fieldslibrary\figma\toolkit\CmsDeclaration;
use celo4ever\fieldslibrary\figma\toolkit\Issues;

/**
 * A header that scrolls (DESIGN-CONTRACT C19): a global set with a Scroll property, Top then Scrolled. Each version's
 * Scrolled variant holds the same layers as its Top one and draws the header as it looks once the page has scrolled;
 * what it changes on the header itself is the root's Scrolled look, which the runtime turns on past «Scrolled after»
 * (resources/runtime/HOOKS.md §1.1). A line «CMS: hide-on-scroll» in the set's description hides the header while the
 * page scrolls down. Pure.
 *
 * @internal
 */
final class Scroll
{
    // The options of a scroll property, in this order.
    private const TOP = '/^top$/i';

    private const SCROLLED = '/^scrolled$/i';

    // Pre:  $versions and $layers are the interpreter's
    // Post: the scroll is read through them
    public function __construct(private readonly Versions $versions, private readonly Layers $layers)
    {
    }

    // Pre:  $snapshot is the set's; $style the style combination; $overrides the nodes' overrides; $layers each
    //       version's layers as Figma draws it (path => layer, Layers::of()), before a menu's panel joins it
    // Post: returns null for a component without a Scroll property; else {property, options, hide (whether the set
    //       declares CMS: hide-on-scroll), layers {<bp>: the Scrolled variant's layers}}; and, each the error
    //       contract.scroll (C19) with nothing read: a Scroll property on a set that is no global, options other than
    //       Top then Scrolled, a version with no Scrolled variant, and a Scrolled variant whose layers are not its
    //       Top one's
    public function read(array $snapshot, array $style, array $overrides, array $layers, Issues $issues): ?array
    {
        $property = Versions::roles($snapshot['root']['properties'])['scroll'];
        if ($property === null) {
            return null;
        }
        if (!Interpreter::isGlobal($snapshot)) {
            self::error($issues, "C19 · S12: the Scroll property “{$property}” makes a header scroll, and this set is no global.", 'Declare the set a header (a line CMS: global in its description, C11), or remove its Scroll property.');

            return null;
        }
        $options = array_values($snapshot['root']['properties'][$property]);
        if (count($options) !== 2 || preg_match(self::TOP, (string) $options[0]) !== 1 || preg_match(self::SCROLLED, (string) $options[1]) !== 1) {
            self::error($issues, "C19 · S12: the scroll property “{$property}” takes two options, Top then Scrolled (it has " . implode(', ', $options) . ').', "Give the property “{$property}” the options Top (first) and Scrolled.");

            return null;
        }
        [$scrolledVersions] = $this->versions->choose($snapshot, [$property => $options[1]] + $style, null);
        $scrolled = [];
        foreach ($layers as $bp => $top) {
            $variant = $scrolledVersions[$bp] ?? null;
            if ($variant === null || ($variant['properties'][$property] ?? null) !== $options[1]) {
                self::error($issues, "C19 · S12: the {$bp} version has no Scrolled variant: every version draws how the header looks once the page has scrolled.", "Add the {$options[1]} variant of every version.");

                return null;
            }
            $scrolled[$bp] = $this->layers->of($variant, $snapshot, $overrides, (string) $bp, count($layers) > 1, null);
            $added = array_diff_key($scrolled[$bp], $top);
            $missing = array_diff_key($top, $scrolled[$bp]);
            if ($added !== [] || $missing !== []) {
                $names = static fn (array $some): string => implode(', ', array_map(static fn (array $layer): string => '“' . LayerPaths::clean((string) ($layer['node']['name'] ?? '')) . '”', $some));
                self::error($issues, "C19 · S12: the {$bp} Scrolled variant does not hold its Top variant's layers" . ($added === [] ? '' : ', it adds ' . $names($added)) . ($missing === [] ? '' : ', it lacks ' . $names($missing)) . ': it changes only how they look.', 'Give the Scrolled variant the same layers as the Top one, each changing only its look (its fill, a text\'s colour).');

                return null;
            }
        }

        return [
            'property' => $property,
            'options' => $options,
            'hide' => CmsDeclaration::declares($snapshot['root']['description'] ?? null, CmsDeclaration::HIDE_ON_SCROLL),
            'layers' => $scrolled,
        ];
    }

    // Pre:  $nodes are the structure's nodes by id over $tree; $scroll is read()'s result, whose layers $tree holds;
    //       $snapshot their snapshot
    // Post: returns $nodes where the root has 'scrolled' {<bp>: {breakpoint, figmaId, …Looks::diff(), padding?}} at each
    //       version its Scrolled variant changes it, padding {from, to} its padding [top, right, bottom, left] at the top
    //       and once scrolled when they differ; what a Scrolled variant changes on another layer is the warning
    //       interpret.scroll.look (the runtime marks the header only), and a change no look draws (a size, a layout)
    //       interpret.look.geometry
    public static function mark(array $nodes, LayerTree $tree, array $scroll, array $snapshot, Issues $issues): array
    {
        $others = [];
        foreach ($scroll['layers'] as $bp => $scrolled) {
            $geometry = [];
            foreach ($tree->order as $path) {
                $default = $tree->layers[$bp][$path] ?? null;
                $changed = $scrolled[$path] ?? null;
                $id = $tree->ids[$path] ?? null;
                if ($default === null || $changed === null || $id === null) {
                    continue;
                }
                $diff = Looks::diff($nodes[$id], $default, $changed, $snapshot);
                if ($nodes[$id]['parent'] === null) {
                    $what = Looks::geometry($default, $changed);
                    // The header's own padding once scrolled is recorded as Figma draws it (a bar that sheds the space
                    // above it, C21): Translate decides what of it the Scrolled look can draw.
                    if (in_array('padding', $what, true)) {
                        $diff['padding'] = ['from' => Normalize::layout($default['node'])['padding'], 'to' => Normalize::layout($changed['node'])['padding']];
                        $what = array_values(array_diff($what, ['padding']));
                    }
                    if ($diff !== []) {
                        $nodes[$id]['scrolled'][(string) $bp] = ['breakpoint' => (string) $bp, 'figmaId' => $changed['figmaId']] + $diff;
                    }
                    if ($what !== []) {
                        $geometry[$id] = ['label' => $nodes[$id]['label'], 'what' => $what];
                    }
                } elseif ($diff !== [] || Looks::geometry($default, $changed) !== []) {
                    $others[$id] = $changed['figmaId'];
                }
            }
            Looks::reportGeometry($issues, $geometry, 'scrolled', 'once the page has scrolled', (string) $bp);
        }
        if ($others !== []) {
            $issues->add('interpret.scroll.look', Issues::WARNING, null, 'The Scrolled variant also changes ' . implode(', ', array_map(static fn (string $id): string => '“' . $nodes[$id]['label'] . '”', array_keys($others))) . ': the CMS draws the Scrolled look on the header itself, and those layers stay as at the top.', ['figmaIds' => array_values($others)] + ['rule' => 'C19', 'fix' => 'Change only the header itself in the Scrolled variant (its fill, its shadow).']);
        }

        return $nodes;
    }

    // Pre:  $message and $fix describe the breach
    // Post: the error contract.scroll is added
    private static function error(Issues $issues, string $message, string $fix): void
    {
        $issues->add('contract.scroll', Issues::ERROR, null, $message, ['rule' => 'C19', 'step' => 'S12', 'fix' => $fix]);
    }
}
