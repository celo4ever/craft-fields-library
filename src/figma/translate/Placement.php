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
    //       draws off its parent's centre is the warning translate.place.center (offCentre()). An image stretched
    //       between insets (Stretch or Scale) spans its whole parent along that axis, since an image keeps its own
    //       size between insets and no exact length can subtract them; insets other than 0 are the warning
    //       translate.image.stretch (stretchedImage())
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
                $spans = $node['role'] === 'image' && is_array($place) ? self::stretchedImage($node, $bp, $place, $sides, $issues) : [];
                if (self::covers($sides)) {
                    // It covers its parent: one inset, and an image keeps its own size between its insets.
                    $set($bp, 'insetAll', '0', 'layout.covers', $place);
                    if ($node['role'] === 'image') {
                        $set($bp, 'imageWidth', 'full', 'layout.covers');
                        $set($bp, 'imageHeight', 'full', 'layout.covers');
                    }
                    $sides = array_diff_key($sides, array_flip(['top', 'right', 'bottom', 'left']));
                } else {
                    foreach ($spans as $group) {
                        $set($bp, $group, 'full', 'layout.image_stretch', $place);
                    }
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
    // Post: returns whether it is a layer under its parent's content: placed in every version it exists in, covering
    //       its parent there, no list, and followed by siblings, which paint above it and the stacking context its
    //       media gives it (of())
    public static function layer(array $node, array $byId): bool
    {
        $parent = $node['parent'] === null ? null : ($byId[$node['parent']] ?? null);
        if ($parent === null || !is_array($node['position'] ?? null) || is_array($node['list'] ?? null) || end($parent['children']) === $node['id']) {
            return false;
        }
        foreach ($node['size'] as $bp => $size) {
            $place = $node['position'][$bp] ?? null;
            if (!is_array($place) || !self::covers(self::sides($place, $size['box']))) {
                return false;
            }
        }

        return true;
    }

    // Pre:  $ids are structure node ids; $byId every node by id
    // Post: returns whether one of them, or a node inside one, draws media a loop may play in with a pause control of
    //       its own: an image (its field takes a video), a video slot or a box with background media
    public static function holdsMedia(array $ids, array $byId): bool
    {
        foreach ($ids as $id) {
            $node = $byId[$id];
            if ($node['role'] === 'image' || isset($node['video']) || self::hasMedia($node) || self::holdsMedia($node['children'], $byId)) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $box is a structure node's id; $content the ids of the nodes drawn over its background media, in order (its
    //       children, or for a layer() its later siblings); $byId every node by id
    // Post: returns bp => the id of the first node of $content that hides $box whole there, at each breakpoint $box
    //       exists in where one does: shown at that breakpoint and opaque there (opaque()), it covers $box either placed
    //       over it (covers()) or as the only child in its flow (fills()). Read from the structure alone, with no
    //       geometry: a cover two nodes share, or a translucent or rounded one, is not one
    public static function coveredAt(string $box, array $content, array $byId): array
    {
        $covered = [];
        foreach (array_map('strval', array_keys($byId[$box]['size'])) as $bp) {
            foreach ($content as $id) {
                $node = $byId[$id];
                if (!isset($node['size'][$bp]) || ($node['shown'] ?? true) === false || !self::opaque($node, $bp)) {
                    continue;
                }
                $place = is_array($node['position'] ?? null) ? ($node['position'][$bp] ?? null) : null;
                $covers = is_array($node['position'] ?? null)
                    ? is_array($place) && self::covers(self::sides($place, $node['size'][$bp]['box']))
                    : self::fills($byId[$box], $id, $bp, $byId);
                if ($covers) {
                    $covered[$bp] = $id;
                    break;
                }
            }
        }

        return $covered;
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

    // Pre:  $node is an image node placed by $place at $bp; $sides its insets as sides() gives them
    // Post: returns the size groups of the axes it is stretched along ('imageWidth', 'imageHeight'), their insets in
    //       $sides set to 0; a stretched axis whose insets are not both 0 adds the warning translate.image.stretch
    private static function stretchedImage(array $node, string $bp, array $place, array &$sides, Issues $issues): array
    {
        $spans = [];
        foreach (['h' => ['left', 'right', 'imageWidth', 'width'], 'v' => ['top', 'bottom', 'imageHeight', 'height']] as $axis => [$start, $end, $group, $word]) {
            if ($place['fill'] || !in_array($place[$axis], ['stretch', 'scale'], true)) {
                continue;
            }
            if ($sides[$start] !== '0' || $sides[$end] !== '0') {
                $label = $node['label'] ?? $node['id'];
                $issues->add('translate.image.stretch', Issues::WARNING, $node['id'], "“{$label}” is an image stretched between insets of {$sides[$start]} and {$sides[$end]} at {$bp}: an image keeps its own size between insets, so it spans its parent's whole {$word} and the insets are lost.", ['breakpoint' => $bp, 'axis' => $axis, 'fix' => 'Make the image its frame\'s own image fill (the frame\'s background), where the frame\'s padding keeps the content inset.']);
            }
            [$sides[$start], $sides[$end]] = ['0', '0'];
            $spans[] = $group;
        }

        return $spans;
    }

    // Pre:  $sides are sides() of a placement
    // Post: returns whether they cover the parent: every inset 0
    private static function covers(array $sides): bool
    {
        return array_intersect_key($sides, array_flip(['top', 'right', 'bottom', 'left'])) === ['top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0'];
    }

    // Pre:  $node is a structure node present at $bp
    // Post: returns whether it hides what lies under its box at $bp: a box or a shape at full opacity, with square
    //       corners and no blend mode, that paints an opaque solid fill of its own that does not blend either, which
    //       Paint draws opaque down to it. A text's fills are its glyphs', an image's picture may hold transparency,
    //       and a blend mixes the layer with what is under it
    private static function opaque(array $node, string $bp): bool
    {
        $paint = $node['paint'][$bp] ?? null;
        if (!in_array($node['role'], ['container', 'shape'], true) || !is_array($paint) || isset($paint['blend']) || (float) ($paint['opacity'] ?? 1) < Numbers::OPAQUE) {
            return false;
        }
        if (array_filter($paint['radius'] ?? [], static fn (mixed $radius): bool => (float) $radius > 0) !== []) {
            return false;
        }

        return array_filter($paint['fills'] ?? [], static fn (array $fill): bool => ($fill['type'] ?? null) === 'solid' && !isset($fill['blend']) && (float) ($fill['opacity'] ?? 1) >= Numbers::OPAQUE) !== [];
    }

    // Pre:  $box is a structure node; $id one of its children, present at $bp; $byId every node by id
    // Post: returns whether $id fills $box at $bp in its flow: $box lays its children out in a row or a column without
    //       padding, $id is the only one of them in the flow there, filling or stretched across, and filling along or
    //       along a box that hugs it with no minimum of its own
    private static function fills(array $box, string $id, string $bp, array $byId): bool
    {
        $layout = $box['layout'][$bp] ?? [];
        if (($layout['mode'] ?? null) !== 'flex' || array_filter($layout['padding'] ?? [1], static fn (mixed $side): bool => (float) $side !== 0.0) !== []) {
            return false;
        }
        $flow = array_values(array_filter($box['children'], static fn (string $child): bool => isset($byId[$child]['size'][$bp]) && ($byId[$child]['shown'] ?? true) !== false && !($byId[$child]['size'][$bp]['absolute'] ?? false)));
        if ($flow !== [$id]) {
            return false;
        }
        [$along, $across, $minimum] = ($layout['direction'] ?? 'row') === 'column' ? ['v', 'h', 'minHeight'] : ['h', 'v', 'minWidth'];
        $size = $byId[$id]['size'][$bp];
        $outer = $box['size'][$bp];

        return (($size[$across]['sizing'] ?? null) === 'fill' || ($size['alignSelf'] ?? null) === 'stretch')
            && (($size[$along]['sizing'] ?? null) === 'fill' || (($outer[$along]['sizing'] ?? null) === 'hug' && ($outer[$minimum] ?? null) === null));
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
