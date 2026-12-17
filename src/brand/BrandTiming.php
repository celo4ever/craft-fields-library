<?php

namespace celo4ever\fieldslibrary\brand;

/**
 * The Brand's motion timing (the motion standard's §3 tokens): the durations and curves transitions and motions follow
 * when a preset names a token instead of a number, and a page transition. A model's `timing` is {fast, base, slow, page:
 * ms; easeOut, easeInOut: a CSS easing; stagger, staggerSpan: ms}, every key present. The CSS writes each on :root as --fl-duration-<token>,
 * --fl-ease-out, --fl-ease-in-out, --fl-stagger and --fl-stagger-span. Project Config stores only the tokens a site
 * changed (changed()), so a default the library improves reaches every site that kept it. Pure: no Craft.
 *
 * @internal
 */
final class BrandTiming
{
    // The library's timing, the motion standard's: a hover's, a press's and a focus's 120 ms, a state change's 220 ms, an
    // entrance's 450 ms, a page transition's 300 ms; an ease out that decelerates into place and an ease in-out for what
    // moves between two places; a list's items 60 ms apart, those past 400 ms starting together.
    public const DEFAULTS = [
        'fast' => 120, 'base' => 220, 'slow' => 450, 'page' => 300,
        'easeOut' => 'cubic-bezier(0.22, 1, 0.36, 1)', 'easeInOut' => 'cubic-bezier(0.65, 0, 0.35, 1)',
        'stagger' => 60, 'staggerSpan' => 400,
    ];

    // The tokens that are durations, in ms, and the CSS variable of every token.
    public const DURATIONS = ['fast', 'base', 'slow', 'page', 'stagger', 'staggerSpan'];

    public const VARIABLES = [
        'fast' => '--fl-duration-fast', 'base' => '--fl-duration-base', 'slow' => '--fl-duration-slow', 'page' => '--fl-duration-page',
        'easeOut' => '--fl-ease-out', 'easeInOut' => '--fl-ease-in-out',
        'stagger' => '--fl-stagger', 'staggerSpan' => '--fl-stagger-span',
    ];

    // The steps a preset's Stagger takes (motionStagger, resources/css/motion.css): the standard's 50–80 ms and the steps
    // stored presets hold.
    public const STAGGER_STEPS = [50, 60, 80, 100, 150, 200, 300];

    // The longest duration a token takes: past it a change reads as broken, whatever the design.
    public const MAX_MS = 5000;

    // A CSS easing keyword, or a cubic-bezier() whose x values lie in 0–1 (the y values may overshoot).
    private const KEYWORDS = ['linear', 'ease', 'ease-in', 'ease-out', 'ease-in-out'];

    private const BEZIER = '/^cubic-bezier\(\s*([0-9]*\.?[0-9]+)\s*,\s*(-?[0-9]*\.?[0-9]+)\s*,\s*([0-9]*\.?[0-9]+)\s*,\s*(-?[0-9]*\.?[0-9]+)\s*\)$/D';

    // Pre:  $stored is a stored or posted timing map, or anything else when there is none
    // Post: returns every token: the stored value where it is valid (valid()), else its default
    public static function read(mixed $stored): array
    {
        $timing = [];
        foreach (self::DEFAULTS as $token => $default) {
            $value = is_array($stored) ? ($stored[$token] ?? null) : null;
            $timing[$token] = self::valid($token, $value) ? $value : $default;
        }

        return $timing;
    }

    // Pre:  $timing is a model's timing, or null
    // Post: returns the tokens whose value is not their default's, as Project Config stores them
    public static function changed(mixed $timing): array
    {
        return array_filter(self::read($timing), static fn (int|string $value, string $token): bool => $value !== self::DEFAULTS[$token], ARRAY_FILTER_USE_BOTH);
    }

    // Pre:  $token is a key of DEFAULTS
    // Post: returns whether $value is a value of it: a duration an integer of 0–MAX_MS, a curve a keyword or a
    //       cubic-bezier() of x in 0–1
    public static function valid(string $token, mixed $value): bool
    {
        if (in_array($token, self::DURATIONS, true)) {
            return is_int($value) && $value >= 0 && $value <= self::MAX_MS;
        }
        if (!is_string($value)) {
            return false;
        }
        if (in_array($value, self::KEYWORDS, true)) {
            return true;
        }

        return preg_match(self::BEZIER, $value, $m) === 1 && (float) $m[1] <= 1 && (float) $m[3] <= 1;
    }

    // Pre:  $model is a model (BrandValidator output, fromConfig() or defaults())
    // Post: returns each token's CSS variable => its value, in DEFAULTS' order, a duration in ms
    public static function declarations(array $model): array
    {
        $css = [];
        foreach (self::read($model['timing'] ?? null) as $token => $value) {
            $css[self::VARIABLES[$token]] = in_array($token, self::DURATIONS, true) ? "{$value}ms" : $value;
        }

        return $css;
    }

    // Pre:  none
    // Post: returns the CSS variables the timing writes, which no other token may write
    public static function variables(): array
    {
        return array_values(self::VARIABLES);
    }
}
