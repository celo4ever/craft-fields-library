<?php

namespace celo4ever\fieldslibrary\figma\toolkit;

/**
 * A layer's box against another's (docs/figma/CONTRACTS.md §3 size.box, §4 Clipping, §6 the root's clip): boxes
 * {x, y, w, h} in px from the component's root, as Normalize gives them. Pure.
 *
 * @internal
 */
final class Box
{
    // A box passes another when it goes more than this past one of its edges: Figma places layers at fractional px,
    // and a layer that overhangs by less than a pixel draws nothing a reader sees outside the other.
    public const SLACK = 1.0;

    // Each corner in Figma's order [tl, tr, br, bl]: the way it points along x and y.
    private const CORNERS = [[-1, -1], [1, -1], [1, 1], [-1, 1]];

    // Pre:  $box and $frame are boxes {x, y, w, h}
    // Post: returns whether $box goes more than SLACK past an edge of $frame
    public static function outside(array $box, array $frame): bool
    {
        return $box['x'] < $frame['x'] - self::SLACK || $box['y'] < $frame['y'] - self::SLACK
            || $box['x'] + $box['w'] > $frame['x'] + $frame['w'] + self::SLACK || $box['y'] + $box['h'] > $frame['y'] + $frame['h'] + self::SLACK;
    }

    // Pre:  $box and $frame are boxes {x, y, w, h}
    // Post: returns how far each edge of $box lies inside $frame's, [top, right, bottom, left] in px (negative past it)
    public static function gaps(array $box, array $frame): array
    {
        return [$box['y'] - $frame['y'], $frame['x'] + $frame['w'] - $box['x'] - $box['w'], $frame['y'] + $frame['h'] - $box['y'] - $box['h'], $box['x'] - $frame['x']];
    }

    // Pre:  $box lies within $frame (outside() is false); $radius are $frame's corner radii and $own $box's, each
    //       [tl, tr, br, bl] in px; $corners the indices of the corners $box paints (all, by default)
    // Post: returns whether $box reaches more than SLACK past one of $frame's rounded corners it paints: the point
    //       of its own corner nearest that corner (on its arc, when it is rounded too) lies farther than the radius
    //       from the centre of $frame's arc, in the corner's square
    public static function pastCorner(array $box, array $frame, array $radius, array $own = [], array $corners = [0, 1, 2, 3]): bool
    {
        foreach (self::CORNERS as $i => [$sx, $sy]) {
            $r = (float) ($radius[$i] ?? 0.0);
            if ($r <= self::SLACK || !in_array($i, $corners, true)) {
                continue;
            }
            $cx = $sx < 0 ? $frame['x'] + $r : $frame['x'] + $frame['w'] - $r;
            $cy = $sy < 0 ? $frame['y'] + $r : $frame['y'] + $frame['h'] - $r;
            // A rounded corner of $box reaches no farther than its arc's point on the diagonal.
            $inset = (float) ($own[$i] ?? 0.0) * (1 - M_SQRT1_2);
            $px = ($sx < 0 ? max($box['x'], $frame['x']) : min($box['x'] + $box['w'], $frame['x'] + $frame['w'])) - $sx * $inset;
            $py = ($sy < 0 ? max($box['y'], $frame['y']) : min($box['y'] + $box['h'], $frame['y'] + $frame['h'])) - $sy * $inset;
            if (($px - $cx) * $sx > 0 && ($py - $cy) * $sy > 0 && hypot($px - $cx, $py - $cy) > $r + self::SLACK) {
                return true;
            }
        }

        return false;
    }
}
