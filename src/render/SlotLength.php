<?php

namespace celo4ever\fieldslibrary\render;

// A CSS length as a sum of viewport, pixel and rem parts, so a width read from the presets keeps the unit it was set in:
// a Tailwind step is in rem and grows with the visitor's default font size, a Brand value in px does not, and a `sizes`
// value written back in the same units stays exact under either. Comparisons take the root at REM px, the default.
/** @internal */
final class SlotLength
{
    // The root font size comparisons assume, the browsers' default.
    public const REM = 16;

    // Pre:  none
    // Post: the length is vw % of the viewport's width + vh % of its height + px + rem
    public function __construct(
        public readonly float $vw = 0.0,
        public readonly float $vh = 0.0,
        public readonly float $px = 0.0,
        public readonly float $rem = 0.0,
    ) {
    }

    // Pre:  none
    // Post: returns this length plus $other
    public function plus(self $other): self
    {
        return new self($this->vw + $other->vw, $this->vh + $other->vh, $this->px + $other->px, $this->rem + $other->rem);
    }

    // Pre:  none
    // Post: returns this length minus $other
    public function minus(self $other): self
    {
        return $this->plus($other->times(-1));
    }

    // Pre:  none
    // Post: returns this length times $factor
    public function times(float $factor): self
    {
        return new self($this->vw * $factor, $this->vh * $factor, $this->px * $factor, $this->rem * $factor);
    }

    // Pre:  none
    // Post: returns the length without its viewport parts (the constant a viewport range does not change)
    public function constant(): self
    {
        return new self(px: $this->px, rem: $this->rem);
    }

    // Pre:  the length has no vh part
    // Post: returns its pixels on a viewport $viewport px wide, the root at REM px
    public function at(float $viewport): float
    {
        return $this->vw * $viewport / 100 + $this->px + $this->rem * self::REM;
    }

    // Pre:  none
    // Post: returns the length as CSS, each part rounded up (vw and vh to 2 decimals, rem to 3, px to a whole pixel), so
    //       it is never shorter than the length: one part as it is ('384px', '100vw'), several in calc(); '0px' when every
    //       part is 0
    public function css(): string
    {
        $parts = array_filter([
            'vw' => self::up($this->vw, 2),
            'vh' => self::up($this->vh, 2),
            'rem' => self::up($this->rem, 3),
            'px' => self::up($this->px, 0),
        ], static fn (float $n): bool => $n != 0);
        if ($parts === []) {
            return '0px';
        }
        $terms = [];
        foreach ($parts as $unit => $n) {
            $value = rtrim(rtrim(number_format(abs($n), 3, '.', ''), '0'), '.') . $unit;
            $terms[] = $terms === [] ? ($n < 0 ? "-{$value}" : $value) : ($n < 0 ? "- {$value}" : "+ {$value}");
        }

        return count($terms) === 1 ? $terms[0] : 'calc(' . implode(' ', $terms) . ')';
    }

    // Pre:  $decimals >= 0
    // Post: returns $n rounded up to $decimals decimals; a float error below 1e-9 is not rounded up
    private static function up(float $n, int $decimals): float
    {
        $scale = 10 ** $decimals;

        return ceil(round($n * $scale, 6)) / $scale;
    }
}
