<?php

namespace celo4ever\fieldslibrary\figma\translate;

use celo4ever\fieldslibrary\figma\toolkit\Numbers;

/**
 * Where a Figma gradient's colours lie in a box, as CSS draws them (docs/figma/CONTRACTS.md §4, Paint rules · A
 * gradient is its exact CSS): Figma keeps a gradient as three handles in the layer's normalized box, CSS as an angle,
 * an ellipse or a turn and its stops' positions. Each function reads the handles in the box's px at one version and
 * returns the CSS head and the stops' positions. Pure.
 *
 * @internal
 */
final class GradientGeometry
{
    // How far from square, axis-aligned or round a gradient's handles may be and still count as such (a cosine, or a
    // ratio of lengths): Figma's handles reach the snapshot rounded to 6 decimals.
    public const EPSILON = 0.001;

    // Pre:  $handles are a linear gradient's three handles in the normalized box ([x, y] each: start, end, width);
    //       $w and $h the box's size in px; $positions its stops' Figma positions (0 at the start, 1 at the end)
    // Post: returns {head, angle, positions}: the CSS gradient's direction as an angle (0 up, clockwise, in [0, 360),
    //       2 decimals) and each stop's percentage on CSS's gradient line (its length |w·sin| + |h·cos| through the
    //       box's centre), so the box draws what Figma draws; null when the handles draw no direction
    public static function linear(array $handles, float $w, float $h, array $positions): ?array
    {
        [$start, $end, $width] = array_map(static fn (array $p): array => [$p[0] * $w, $p[1] * $h], $handles);
        $d = [$end[0] - $start[0], $end[1] - $start[1]];
        $length = hypot($d[0], $d[1]);
        if ($length < 1e-6 || $w <= 0 || $h <= 0) {
            return null;
        }
        // Figma's colour is constant along the lines through each point of start→end parallel to start→width, an
        // affine frame of the normalized box: the CSS direction is their normal, towards the end. A box Figma
        // stretched after the gradient was drawn tilts them; otherwise they are square to start→end.
        $e = [$width[0] - $start[0], $width[1] - $start[1]];
        $normal = [-$e[1], $e[0]];
        $size = hypot($normal[0], $normal[1]);
        $n = $size < 1e-6 || abs($normal[0] * $d[0] + $normal[1] * $d[1]) / ($size * $length) < self::EPSILON
            ? [$d[0] / $length, $d[1] / $length]
            : [$normal[0] / $size, $normal[1] / $size];
        if ($n[0] * $d[0] + $n[1] * $d[1] < 0) {
            $n = [-$n[0], -$n[1]];
        }
        $line = abs($w * $n[0]) + abs($h * $n[1]);
        $angle = round(fmod(rad2deg(atan2($n[0], -$n[1])) + 360.0, 360.0), 2);
        $percent = array_map(static function (float $t) use ($start, $d, $n, $w, $h, $line): float {
            $offset = ($start[0] + $t * $d[0] - $w / 2) * $n[0] + ($start[1] + $t * $d[1] - $h / 2) * $n[1];

            return round(50 + 100 * $offset / $line, 2);
        }, $positions);
        $angle = $angle >= 360.0 ? 0.0 : $angle;

        return ['head' => 'linear-gradient(' . Numbers::format($angle) . 'deg', 'angle' => $angle, 'positions' => $percent];
    }

    // Pre:  $handles are a radial gradient's three handles in the normalized box (centre, the end of one radius,
    //       the end of the other); $w and $h the box's size in px; $positions its stops' Figma positions (0 at the
    //       centre, 1 on the ellipse)
    // Post: returns {head, radii, centre, positions}: the ellipse's horizontal and vertical radii and its centre in
    //       % of the box (so it stretches with the box, as Figma's does), and each stop at its position on the
    //       radius; null when the ellipse is turned or skewed in the box, which CSS's axis-aligned ellipses cannot
    //       draw (a circle may turn)
    public static function radial(array $handles, float $w, float $h, array $positions): ?array
    {
        [$centre, $one, $other] = array_map(static fn (array $p): array => [$p[0] * $w, $p[1] * $h], $handles);
        $a = [$one[0] - $centre[0], $one[1] - $centre[1]];
        $b = [$other[0] - $centre[0], $other[1] - $centre[1]];
        [$la, $lb] = [hypot($a[0], $a[1]), hypot($b[0], $b[1])];
        if ($la < 1e-6 || $lb < 1e-6 || $w <= 0 || $h <= 0 || abs($a[0] * $b[0] + $a[1] * $b[1]) / ($la * $lb) >= self::EPSILON) {
            return null;
        }
        if (abs($la - $lb) / max($la, $lb) < self::EPSILON || abs($a[1]) / $la < self::EPSILON) {
            [$rx, $ry] = [$la, $lb];
        } elseif (abs($a[0]) / $la < self::EPSILON) {
            [$rx, $ry] = [$lb, $la];
        } else {
            return null;
        }
        $radii = [round($rx / $w * 100, 2), round($ry / $h * 100, 2)];
        $at = [round($handles[0][0] * 100, 2), round($handles[0][1] * 100, 2)];

        return [
            'head' => 'radial-gradient(' . Numbers::format($radii[0]) . '%_' . Numbers::format($radii[1]) . '%_at_' . Numbers::format($at[0]) . '%_' . Numbers::format($at[1]) . '%',
            'radii' => $radii, 'centre' => $at, 'positions' => array_map(static fn (float $t): float => round($t * 100, 2), $positions),
        ];
    }

    // Pre:  $handles are an angular gradient's three handles in the normalized box (centre, the start's direction,
    //       the quarter turn after it); $w and $h the box's size in px; $positions its stops' Figma positions (a
    //       share of the turn)
    // Post: returns {head, angle, centre, positions, order, stretched}: the start's direction as CSS's from angle (0
    //       up, clockwise), the centre in % of the box, and each stop at the angle Figma draws its ray in the box, as
    //       a share of CSS's clockwise turn; a turn Figma draws counter-clockwise (mirrored handles) is the same
    //       turn read backwards, its stops in reverse order. stretched when the box draws the turn unevenly (a box
    //       Figma stretched), where the colours between stops follow the angle in CSS; null for handles that draw
    //       no turn
    public static function conic(array $handles, float $w, float $h, array $positions): ?array
    {
        [$centre, $one, $other] = array_map(static fn (array $p): array => [$p[0] * $w, $p[1] * $h], $handles);
        $a = [$one[0] - $centre[0], $one[1] - $centre[1]];
        $b = [$other[0] - $centre[0], $other[1] - $centre[1]];
        [$la, $lb] = [hypot($a[0], $a[1]), hypot($b[0], $b[1])];
        $cross = $a[0] * $b[1] - $a[1] * $b[0];
        if ($la < 1e-6 || $lb < 1e-6 || abs($cross) / ($la * $lb) < self::EPSILON) {
            return null;
        }
        $clockwise = $cross > 0;
        $direction = static fn (array $v): float => fmod(rad2deg(atan2($v[0], -$v[1])) + 360.0, 360.0);
        $from = $direction($a);
        $shares = array_map(static function (float $t) use ($a, $b, $from, $direction, $clockwise): float {
            if ($t <= 0.0) {
                return 0.0;
            }
            if ($t >= 1.0) {
                return 100.0;
            }
            $ray = [cos(2 * M_PI * $t) * $a[0] + sin(2 * M_PI * $t) * $b[0], cos(2 * M_PI * $t) * $a[1] + sin(2 * M_PI * $t) * $b[1]];
            $turn = fmod(($clockwise ? $direction($ray) - $from : $from - $direction($ray)) + 720.0, 360.0);

            return $turn / 3.6;
        }, $positions);
        $order = array_keys($positions);
        if (!$clockwise) {
            $shares = array_map(static fn (float $share): float => 100.0 - $share, $shares);
            $order = array_reverse($order);
        }
        $angle = round($from, 2) >= 360.0 ? 0.0 : round($from, 2);
        $at = [round($handles[0][0] * 100, 2), round($handles[0][1] * 100, 2)];
        $even = abs($la - $lb) / max($la, $lb) < self::EPSILON && abs($a[0] * $b[0] + $a[1] * $b[1]) / ($la * $lb) < self::EPSILON;

        return [
            'head' => 'conic-gradient(from_' . Numbers::format($angle) . 'deg_at_' . Numbers::format($at[0]) . '%_' . Numbers::format($at[1]) . '%',
            'angle' => $angle, 'centre' => $at, 'positions' => array_map(static fn (float $share): float => round($share, 2), $shares),
            'order' => $order, 'stretched' => !$even,
        ];
    }
}
