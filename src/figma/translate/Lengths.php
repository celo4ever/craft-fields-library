<?php

namespace celo4ever\fieldslibrary\figma\translate;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\toolkit\Numbers;

/**
 * Which registry value a number of the design takes (docs/figma/CONTRACTS.md §4, Precedence and Kinds): the
 * group's step when it measures the number exactly, to the snapshot's precision, else the group's exact value (a
 * length, a ratio, a percentage, ms, cqw); a value is never rounded to a nearby step (review A7). Only a group of
 * another registry that takes no exact value falls back on its nearest step, which the caller reports when it is far.
 * Pure: it records nothing, so Translate and the style presets' builder decide their numbers alike.
 *
 * @internal
 */
final class Lengths
{
    // A length within max(1 px, 1 %) of its measurement counts as matched (the owner's I5 tolerance): only what
    // still takes a nearest step (a shadow, a group without exact values) is reported beyond it.
    public const TOLERANCE_PX = 1.0;

    public const TOLERANCE_RATIO = 0.01;

    // A registry value measures a Figma value exactly when it is within half the precision the snapshot carries:
    // lengths to 0.01 px, ratios (a locked aspect ratio, a width fraction) to 4 decimals.
    public const EXACT_PX = 0.005;

    public const EXACT_RATIO = 0.00005;

    // Pre:  $vocabulary measures the registry the values come from
    // Post: the decisions are made against it
    public function __construct(private readonly Vocabulary $vocabulary)
    {
    }

    // Pre:  none
    // Post: returns the registry the values come from
    public function registry(): Registry
    {
        return $this->vocabulary->registry();
    }

    // Pre:  $group measures lengths (a size, a radius, a border width, a gap)
    // Post: returns the decision for $px: {value, exact, measure, delta, nearest}, where nearest is the group's
    //       nearest step {value, measure, delta}: that step when it measures $px exactly (EXACT_PX; exact false);
    //       else the group's exact value (exact true, measure $px, delta 0); else, for a group without exact values,
    //       the nearest step (exact false); null when the group measures no length
    public function length(string $group, float $px): ?array
    {
        $match = $this->vocabulary->nearest($group, $px);
        if ($match === null) {
            return null;
        }
        $exact = $match['delta'] > self::EXACT_PX ? $this->exactValue($group, $px) : null;

        return $exact !== null
            ? ['value' => $exact, 'exact' => true, 'measure' => $px, 'delta' => 0.0, 'nearest' => $match]
            : ['value' => $match['value'], 'exact' => false, 'measure' => $match['measure'], 'delta' => $match['delta'], 'nearest' => $match];
    }

    // Pre:  $group measures lengths
    // Post: returns the value of $group that measures $px exactly, else its exact length; null when it has neither
    public function exactLength(string $group, float $px): ?string
    {
        $match = $this->vocabulary->nearest($group, $px);

        return $match !== null && $match['delta'] <= self::EXACT_PX ? $match['value'] : $this->exactValue($group, $px);
    }

    // Pre:  $group measures ratios (a width as a fraction of its row); $px is a width and $inner the row's inner
    //       width, both above 0
    // Post: returns the decision for the share $px / $inner: {value, exact, measure, delta, nearest}: the fraction
    //       step that is that share to 4 decimals (EXACT_RATIO; measure the px it draws, delta its px off), else the
    //       exact length $px (exact true; nearest the fraction step, delta its px off); else, for a group without
    //       exact values, the nearest fraction; null when the group measures no ratio
    public function fraction(string $group, float $px, float $inner): ?array
    {
        $ratio = $px / $inner;
        $match = $this->vocabulary->nearest($group, $ratio);
        if ($match === null) {
            return null;
        }
        $drawn = $match['measure'] * $inner;
        $exact = abs(round($ratio, 4) - $match['measure']) > self::EXACT_RATIO ? $this->exactValue($group, $px) : null;

        return $exact !== null
            ? ['value' => $exact, 'exact' => true, 'measure' => $px, 'delta' => abs($drawn - $px), 'nearest' => $match]
            : ['value' => $match['value'], 'exact' => false, 'measure' => $drawn, 'delta' => round(abs($match['measure'] - $ratio) * $inner, 2), 'nearest' => $match];
    }

    // Pre:  $group measures ratios (an aspect ratio)
    // Post: returns {value, exact, measure}: the step that is $ratio (EXACT_RATIO), else the exact ratio; null when
    //       the group has neither
    public function ratio(string $group, float $ratio): ?array
    {
        $match = $this->vocabulary->nearest($group, $ratio);
        if ($match !== null && abs($match['measure'] - $ratio) <= self::EXACT_RATIO) {
            return ['value' => $match['value'], 'exact' => false, 'measure' => $match['measure']];
        }
        $value = $this->exactValue($group, $ratio);

        return $value === null ? null : ['value' => $value, 'exact' => true, 'measure' => $ratio];
    }

    // Pre:  $group is a spacing group (a padding, margin or gap) whose scale values are Tailwind steps of 4 px ('px'
    //       for 1 px); $px ≥ 0 is a declared length (a spacing variable's)
    // Post: returns the Tailwind step that measures $px exactly (EXACT_PX), else the exact length; null when the
    //       group has neither
    public function spacingValue(string $group, float $px): ?string
    {
        $key = $px === 1.0 ? 'px' : Numbers::format($px / 4);
        $measure = $this->vocabulary->lengthOf($group, $key);

        return $measure !== null && abs($measure - $px) <= self::EXACT_PX ? $key : $this->exactValue($group, $px);
    }

    // Pre:  $key is the value key $group has for $number when it has one as a step ('15' for 15 %, '400' for 400 ms,
    //       '10cqw'); $number is what $group's kind of exact value measures (a percentage, ms, a cqw share)
    // Post: returns $key when it is one of $group's values, else $group's exact value for $number; null when the
    //       group has neither
    public function stepOrExact(string $group, string $key, float $number): ?string
    {
        $values = array_column($this->registry()->group($group)['values'] ?? [], 'value');

        return in_array($key, $values, true) ? $key : $this->exactValue($group, $number);
    }

    // Pre:  $number is a length (px), a ratio, an em amount, a percentage or ms, as $group's kind of exact value
    //       measures
    // Post: returns $group's exact value for $number in the registry's canonical form (a length or an offset with at
    //       most 2 decimals, any other number with at most 3), or null when the group takes none or $number has none
    public function exactValue(string $group, float $number): ?string
    {
        $kind = $this->registry()->customKind($group);

        return $kind === null ? null : Registry::canonicalCustom($kind, number_format($number, in_array($kind, ['length', 'offset'], true) ? 2 : 3, '.', '') . Registry::CUSTOM_KINDS[$kind]['unit']);
    }

    // Pre:  none
    // Post: returns whether $measure is further from $px than the tolerance, max(TOLERANCE_PX, TOLERANCE_RATIO of $px)
    public static function far(float $px, float $measure): bool
    {
        return abs($measure - $px) > max(self::TOLERANCE_PX, self::TOLERANCE_RATIO * $px);
    }
}
