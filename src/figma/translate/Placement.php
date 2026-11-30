<?php

namespace celo4ever\fieldslibrary\figma\translate;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\interpret\Versions;
use celo4ever\fieldslibrary\figma\toolkit\Box;
use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\toolkit\Numbers;

/**
 * Where a node sits, as values of the registry's position groups (P15, docs/figma/CONTRACTS.md §4): Build wrote it into
 * the template until 2.19.0. A positioned node (Interpret's 'position') is absolute with its insets by breakpoint; a
 * node a positioned layer sits in, or that paints after one, is relative; a box with background media is also its own
 * stacking context; the root clips what Figma draws nothing of below it; a mirrored layer is mirrored. Pure.
 *
 * @internal
 */
final class Placement
{
    // The insets and centring a breakpoint starts from: CSS's own.
    private const NONE = ['top' => 'auto', 'right' => 'auto', 'bottom' => 'auto', 'left' => 'auto', 'translateX' => '0', 'translateY' => '0'];

    // Pre:  $node is a structure node; $byId every node by id; $issues the translation's issues (none by default)
    // Post: returns [values, decisions]: values bp => group => value at every breakpoint the node exists in, each
    //       breakpoint's own placement in full (Responsive::merge() keeps the changes): position, the insets Figma's
    //       constraints give it, the centring moves, the isolation and a covering image's size; decisions
    //       {breakpoint, group, value, rule, figma, measure, delta} in the same order. A Center constraint Figma
    //       draws off its parent's centre is the warning translate.place.center (offCentre())
    public static function of(array $node, array $byId, ?Issues $issues = null): array
    {
        $issues ??= new Issues();
        $values = [];
        $decisions = [];
        $set = static function (string $bp, string $group, string $value, string $rule, mixed $figma = null) use (&$values, &$decisions): void {
            $values[$bp][$group] = $value;
            $decisions[] = ['breakpoint' => $bp, 'group' => $group, 'value' => $value, 'rule' => $rule, 'figma' => $figma, 'measure' => null, 'delta' => null];
        };
        $isolated = self::hasMedia($node) && !isset($node['video']);
        $present = array_values(array_filter(Versions::BREAKPOINT_ORDER, static fn (string $bp): bool => isset($node['size'][$bp])));
        $parent = $node['parent'] === null ? null : ($byId[$node['parent']] ?? null);
        $holds = array_filter($node['children'], static fn (string $id): bool => is_array($byId[$id]['position'] ?? null)) !== [];
        // A layer in the flow painted after a positioned sibling stays above it, as a later Figma layer does.
        $after = $parent !== null && self::hasMedia($parent) && isset($parent['video']);
        foreach ($parent['children'] ?? [] as $sibling) {
            if ($sibling === $node['id']) {
                break;
            }
            $after = $after || is_array($byId[$sibling]['position'] ?? null);
        }
        foreach ($present as $bp) {
            if (is_array($node['position'] ?? null)) {
                $set($bp, 'position', 'absolute', 'layout.position');
                $place = $node['position'][$bp] ?? null;
                $sides = is_array($place) ? self::sides($place, $node['size'][$bp]['box']) : self::NONE;
                if (is_array($place)) {
                    self::offCentre($node, $bp, $place, $issues);
                }
                if (array_intersect_key($sides, array_flip(['top', 'right', 'bottom', 'left'])) === ['top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0']) {
                    // It covers its parent: one inset, and an image keeps its own size between its insets.
                    $set($bp, 'insetAll', '0', 'layout.covers', $place);
                    if ($node['role'] === 'image') {
                        $set($bp, 'imageWidth', 'full', 'layout.covers');
                        $set($bp, 'imageHeight', 'full', 'layout.covers');
                    }
                    $sides = array_diff_key($sides, array_flip(['top', 'right', 'bottom', 'left']));
                }
                foreach ($sides as $group => $value) {
                    if ($value !== self::NONE[$group]) {
                        $set($bp, $group, $value, 'layout.constraints', $place);
                    }
                }
            } elseif (self::hasMedia($node)) {
                // A background media layer sits behind the content, inside the box's own stacking context.
                $set($bp, 'position', 'relative', 'layout.media');
            } elseif ($holds || $after) {
                $set($bp, 'position', 'relative', $holds ? 'layout.holds' : 'layout.above');
            }
            if ($isolated) {
                $set($bp, 'isolation', 'isolate', 'layout.media');
            }
        }

        return [$values, $decisions];
    }

    // Pre:  $node is a structure node
    // Post: returns whether it is a box with background media: a container with an image fill in some version (the
    //       Model's background prop, or a video slot's video)
    public static function hasMedia(array $node): bool
    {
        if ($node['role'] !== 'container') {
            return false;
        }
        foreach ($node['paint'] ?? [] as $paint) {
            foreach ($paint['fills'] ?? [] as $fill) {
                if (($fill['type'] ?? null) === 'image') {
                    return true;
                }
            }
        }

        return false;
    }

    // Pre:  $node is a structure node; $byId every node by id
    // Post: returns whether $node is the root and Figma draws nothing outside it: no descendant's box, nor any list
    //       item's, passes the root's box in any version. Figma lets a text's line run past its fixed box (a wordmark's
    //       large line in a small box) and counts only the box; CSS counts the line, which would lengthen the page
    //       below a footer with nothing drawn there, so the root clips below (overflowY clip)
    public static function clips(array $node, array $byId): bool
    {
        if ($node['parent'] !== null) {
            return false;
        }
        foreach ($node['size'] as $bp => $size) {
            $root = $size['box'];
            foreach ($byId as $id => $other) {
                // A layer its switch hides in the design draws nothing there (its box is a stale one).
                $boxes = [($other['shown'] ?? true) === false ? null : ($other['size'][$bp]['box'] ?? null)];
                foreach (is_array($other['list'] ?? null) ? $other['list']['items'] : [] as $item) {
                    foreach ($item['boxes'] ?? [] as $itemBoxes) {
                        $boxes[] = $itemBoxes[$bp] ?? null;
                    }
                }
                foreach ($boxes as $box) {
                    if ($id !== $node['id'] && $box !== null && Box::outside($box, $root)) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    // Pre:  $node is a structure node
    // Post: returns bp => ['scaleX' => 'mirrored', 'scaleY' => 'mirrored'] where Figma mirrors it ('flip' {bp: {x, y}}),
    //       each axis at each breakpoint that mirrors it (Responsive::merge() turns one a wider breakpoint stops mirroring
    //       back to normal); [] for a node Figma draws as it is
    public static function flips(array $node): array
    {
        $values = [];
        foreach (is_array($node['flip'] ?? null) ? $node['flip'] : [] as $bp => $axes) {
            foreach (['x' => 'scaleX', 'y' => 'scaleY'] as $axis => $group) {
                if (($axes[$axis] ?? false) === true) {
                    $values[$bp][$group] = 'mirrored';
                }
            }
        }

        return $values;
    }

    // Pre:  $place is $node's structure position at $bp {h, v, inset [t, r, b, l], fill}
    // Post: records the warning translate.place.center for each axis its Center constraint centres while Figma draws
    //       it more than Box::SLACK off its parent's centre, data {breakpoint, axis, offset (px, right or down of the
    //       centre)}: the insets centre it exactly (sides()), where Figma keeps its offset from the centre
    private static function offCentre(array $node, string $bp, array $place, Issues $issues): void
    {
        [$t, $r, $b, $l] = $place['inset'];
        foreach (['h' => [$l, $r, 'horizontally'], 'v' => [$t, $b, 'vertically']] as $axis => [$from, $to, $way]) {
            $offset = round(($from - $to) / 2, 2);
            if ($place[$axis] === 'center' && !$place['fill'] && abs($offset) > Box::SLACK) {
                $label = $node['label'] ?? $node['id'];
                $issues->add('translate.place.center', Issues::WARNING, $node['id'], "“{$label}” is centred {$way} by its constraint, yet Figma draws it " . Numbers::format(abs($offset)) . " px off its parent's centre at {$bp}: it renders exactly centred.", ['breakpoint' => $bp, 'axis' => $axis, 'offset' => $offset]);
            }
        }
    }

    // Pre:  $position is a structure position {h, v, inset [t, r, b, l], fill}; $box the node's box
    // Post: returns the insets that place it as Figma's constraints do, as the registry's values: top, right, bottom,
    //       left ('auto', '0', '1/2', '<n>px' or '<n>%', an exact place) and the centring moves translateX and
    //       translateY ('0' or '-1/2')
    private static function sides(array $position, array $box): array
    {
        [$t, $r, $b, $l] = $position['inset'];
        $sides = self::NONE;
        if ($position['fill']) {
            return ['top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0'] + $sides;
        }
        foreach ([['h', 'left', 'right', $l, $r, $box['w'], 'translateX'], ['v', 'top', 'bottom', $t, $b, $box['h'], 'translateY']] as [$axis, $start, $end, $from, $to, $size, $translate]) {
            $total = $from + $size + $to;
            match ($position[$axis]) {
                'end' => $sides[$end] = self::px($to),
                'center' => [$sides[$start], $sides[$translate]] = ['1/2', '-1/2'],
                'stretch' => [$sides[$start], $sides[$end]] = [self::px($from), self::px($to)],
                'scale' => [$sides[$start], $sides[$end]] = $total > 0 ? [self::percent($from / $total), self::percent($to / $total)] : ['0', '0'],
                default => $sides[$start] = self::px($from),
            };
        }

        return $sides;
    }

    // Pre:  none
    // Post: returns $px as an inset: '0', or an exact place '<n>px' with at most 2 decimals (negative when the layer
    //       overflows)
    private static function px(float $px): string
    {
        $n = Numbers::format($px);

        return in_array($n, ['0', '-0'], true) ? '0' : (string) Registry::canonicalCustom('place', "{$n}px");
    }

    // Pre:  none
    // Post: returns $ratio as an exact place in % of the parent, with at most 2 decimals
    private static function percent(float $ratio): string
    {
        return (string) Registry::canonicalCustom('place', Numbers::format($ratio * 100) . '%');
    }
}
