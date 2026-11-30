<?php

namespace celo4ever\fieldslibrary\figma\toolkit;

/**
 * How the importer writes a number into a class, a message or a value: with the decimals its kind carries and no
 * trailing zeros ('16', '1.5', '0.25'). Pure.
 *
 * @internal
 */
final class Numbers
{
    // An alpha the snapshot holds at 0.999 or more (it rounds alphas to 3 decimals) draws as opaque: the step below
    // it is a 0.1 % tint no one sees.
    public const OPAQUE = 0.999;

    // Pre:  $decimals ≥ 1 (the trailing zeros are trimmed after the point)
    // Post: returns $n with at most $decimals decimals and no trailing zeros or point ('16', '1.5', '-0.25')
    public static function format(float $n, int $decimals = 2): string
    {
        return rtrim(rtrim(number_format($n, $decimals, '.', ''), '0'), '.');
    }
}
