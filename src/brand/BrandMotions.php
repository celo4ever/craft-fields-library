<?php

namespace celo4ever\fieldslibrary\brand;

use celo4ever\fieldslibrary\helpers\Slug;

/**
 * The Brand's motions (docs/specs/MOTION.md): keyframe animations a preset gives any element through its Motion. A motion is
 * {slug, name, keyframes, duration, easing, iterations}:
 * - keyframes a list of {at [selectors: 'from', 'to' or a percentage], declarations [[property, value]]}, parsed from CSS
 *   and written back by this class only, so a pasted motion (Claude Design's @keyframes) can neither leave its block nor
 *   fetch anything;
 * - duration in ms, 50 to 20000, or a Brand duration (DURATION_TOKENS); easing a CSS timing function (a keyword,
 *   cubic-bezier() or steps()) or a Brand curve (EASING_TOKENS); iterations 1 to 10 or 'infinite'.
 * The library's motions (LIBRARY) are in every Brand, editable and never removed, so a preset that names one always
 * draws; its parallax motions (PARALLAX) are made to play with the scroll. Its class is fl-motion-<slug>, the slug fixed when the motion is made, since presets store it. Pure: no Craft.
 *
 * @internal
 */
final class BrandMotions
{
    public const CLASS_PREFIX = 'fl-motion-';

    // slug => [name, keyframes CSS, duration (ms, or a Brand duration), easing (a Brand curve or a CSS one), iterations];
    // the entrances at the Brand's slow duration and ease out, the attention motions at slow and ease in-out (the motion
    // standard's classes, CLASSES); the loops repeat within five seconds (WCAG 2.2.2).
    public const LIBRARY = [
        'fade-in' => ['Fade in', 'from { opacity: 0 } to { opacity: 1 }', 'slow', 'brand-out', '1'],
        'rise' => ['Rise', 'from { opacity: 0; transform: translateY(24px) } to { opacity: 1; transform: none }', 'slow', 'brand-out', '1'],
        'drop' => ['Drop', 'from { opacity: 0; transform: translateY(-24px) } to { opacity: 1; transform: none }', 'slow', 'brand-out', '1'],
        'slide-in-left' => ['Slide in from the left', 'from { opacity: 0; transform: translateX(-32px) } to { opacity: 1; transform: none }', 'slow', 'brand-out', '1'],
        'slide-in-right' => ['Slide in from the right', 'from { opacity: 0; transform: translateX(32px) } to { opacity: 1; transform: none }', 'slow', 'brand-out', '1'],
        // An attention motion chosen on purpose: its overshoot is what it is for.
        'pop' => ['Pop', 'from { opacity: 0; transform: scale(0.92) } to { opacity: 1; transform: none }', 'slow', 'cubic-bezier(0.34, 1.56, 0.64, 1)', '1'],
        'zoom-out' => ['Zoom out', 'from { opacity: 0; transform: scale(1.08) } to { opacity: 1; transform: none }', 'slow', 'brand-out', '1'],
        'blur-in' => ['Blur in', 'from { opacity: 0; filter: blur(8px) } to { opacity: 1; filter: none }', 'slow', 'brand-out', '1'],
        'reveal-up' => ['Reveal upward', 'from { clip-path: inset(100% 0 0 0) } to { clip-path: inset(0 0 0 0) }', 'slow', 'brand-out', '1'],
        'typing' => ['Typing', 'from { clip-path: inset(0 100% 0 0) } to { clip-path: inset(0 0 0 0) }', 1600, 'steps(24)', '1'],
        'wiggle' => ['Wiggle', '0%, 100% { transform: rotate(0deg) } 25% { transform: rotate(-6deg) } 75% { transform: rotate(6deg) }', 'slow', 'brand-in-out', '1'],
        'shake' => ['Shake', '0%, 100% { transform: translateX(0) } 20%, 60% { transform: translateX(-6px) } 40%, 80% { transform: translateX(6px) }', 'slow', 'brand-in-out', '1'],
        'bounce' => ['Bounce', '0%, 100% { transform: translateY(0) } 40% { transform: translateY(-12px) } 60% { transform: translateY(-6px) }', 'slow', 'brand-in-out', '1'],
        // The loops keep their own cycles, each ending within 5 s; a spin turns at an even speed.
        'pulse' => ['Pulse', '0%, 100% { transform: scale(1) } 50% { transform: scale(1.04) }', 1600, 'brand-in-out', '3'],
        'float' => ['Float', '0%, 100% { transform: translateY(0) } 50% { transform: translateY(-8px) }', 2400, 'brand-in-out', '2'],
        'spin' => ['Spin', 'from { transform: rotate(0deg) } to { transform: rotate(360deg) }', 1200, 'linear', '3'],
        'blink' => ['Blink', '0%, 100% { opacity: 1 } 50% { opacity: 0.35 }', 1200, 'brand-in-out', '3'],
        // A picture that moves N % of its height inside its frame as it crosses the screen (the standard's §9: 5 to 15 %,
        // on pictures and decoration only), drawn larger by as much (PARALLAX) so its frame, which clips, never shows an
        // edge. A preset plays it With the scroll (fl-scroll-linked), linear and with no clock; its timing here is the one
        // it would play with on load or in view.
        'parallax-5' => ['Parallax 5%', 'from { transform: translateY(-2.5%) scale(1.05) } to { transform: translateY(2.5%) scale(1.05) }', 'slow', 'linear', '1'],
        'parallax-10' => ['Parallax 10%', 'from { transform: translateY(-5%) scale(1.1) } to { transform: translateY(5%) scale(1.1) }', 'slow', 'linear', '1'],
        'parallax-15' => ['Parallax 15%', 'from { transform: translateY(-7.5%) scale(1.15) } to { transform: translateY(7.5%) scale(1.15) }', 'slow', 'linear', '1'],
    ];

    // How much larger each parallax motion draws its picture, so the picture asks for the pixels it shows
    // (render\SlotWidths); it holds only while the Brand keeps the motion's library keyframes (parallaxScale()).
    public const PARALLAX = ['parallax-5' => 1.05, 'parallax-10' => 1.1, 'parallax-15' => 1.15];

    // The motion standard's class of each library motion (its part 2): what the motion is for, which
    // fields-library/brand/motion reports; a site's own motion is 'own'.
    public const CLASSES = [
        'fade-in' => 'entrance', 'rise' => 'entrance', 'drop' => 'entrance', 'slide-in-left' => 'entrance', 'slide-in-right' => 'entrance',
        'pop' => 'attention', 'zoom-out' => 'entrance', 'blur-in' => 'entrance', 'reveal-up' => 'entrance', 'typing' => 'stepped',
        'wiggle' => 'attention', 'shake' => 'attention', 'bounce' => 'attention', 'pulse' => 'loop', 'float' => 'loop', 'spin' => 'loop', 'blink' => 'loop',
        'parallax-5' => 'scroll', 'parallax-10' => 'scroll', 'parallax-15' => 'scroll',
    ];

    // The Brand timing (BrandTiming) a motion's duration or easing may name instead of a value, so a site that changes its
    // timing changes every motion that follows it: the name => its BrandTiming token.
    public const DURATION_TOKENS = ['fast' => 'fast', 'base' => 'base', 'slow' => 'slow'];

    public const EASING_TOKENS = ['brand-out' => 'easeOut', 'brand-in-out' => 'easeInOut'];

    // The properties a keyframe may animate: what composites cheaply or reads as motion, never layout or a resource.
    public const PROPERTIES = ['opacity', 'transform', 'translate', 'scale', 'rotate', 'filter', 'clip-path', 'background-position', 'letter-spacing', 'color', 'background-color', 'box-shadow'];

    private const SELECTOR = '/^(?:from|to|(?:100|[1-9]?\d)(?:\.\d+)?%)$/';

    // A motion's keyframes as text, and how many motions a site may add: a library motion is a few hundred bytes, and the
    // CSS of every motion is parsed again for each page.
    public const MAX_KEYFRAMES = 8192;

    public const MAX_OWN = 64;

    // A value's characters: plain CSS tokens and functions, a Brand variable; no quote, brace, semicolon, colon or @.
    private const VALUE = '/^[a-zA-Z0-9\s.,%()#+\-\/]+$/';

    private const EASING = '/^(?:linear|ease|ease-in|ease-out|ease-in-out|step-start|step-end|cubic-bezier\(\s*-?\d*\.?\d+\s*,\s*-?\d*\.?\d+\s*,\s*-?\d*\.?\d+\s*,\s*-?\d*\.?\d+\s*\)|steps\(\s*\d{1,3}\s*(?:,\s*(?:jump-start|jump-end|jump-none|jump-both|start|end)\s*)?\))$/';

    // Pre:  none
    // Post: returns the library's motions as a model's list, in LIBRARY's order
    public static function library(): array
    {
        static $motions = null;
        if ($motions === null) {
            $motions = [];
            foreach (self::LIBRARY as $slug => [$name, $keyframes, $duration, $easing, $iterations]) {
                $motions[] = ['slug' => $slug, 'name' => $name, 'keyframes' => self::parse($keyframes) ?? [], 'duration' => $duration, 'easing' => $easing, 'iterations' => $iterations];
            }
        }

        return $motions;
    }

    // Pre:  $model is a Brand model; $slug a motion's slug
    // Post: returns how much larger the motion $slug draws its picture (PARALLAX) while the Brand's motion of that slug
    //       keeps the library's keyframes; null for any other motion, or one whose keyframes the site rewrote
    public static function parallaxScale(array $model, string $slug): ?float
    {
        if (!isset(self::PARALLAX[$slug])) {
            return null;
        }
        $library = array_column(self::library(), 'keyframes', 'slug');
        foreach ($model['motions'] ?? [] as $motion) {
            if (($motion['slug'] ?? null) === $slug) {
                return $motion['keyframes'] === ($library[$slug] ?? null) ? self::PARALLAX[$slug] : null;
            }
        }

        return null;
    }

    // Pre:  none
    // Post: returns the keyframes of $css (a keyframe rule's body: 'from { opacity: 0 } 50% { … } to { … }'), each
    //       {at, declarations}, or null when anything in it is no keyframe of allowed properties and plain values, when a
    //       value's parentheses do not balance (the site's CSS build would stop at it) or when it is longer than
    //       MAX_KEYFRAMES
    public static function parse(string $css): ?array
    {
        if (strlen($css) > self::MAX_KEYFRAMES) {
            return null;
        }
        $css = trim((string) preg_replace('#/\*.*?\*/#s', '', $css));
        if ($css === '' || preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $blocks, PREG_SET_ORDER) === false || $blocks === []) {
            return null;
        }
        if (trim((string) preg_replace('/[^{}]+\{[^{}]*\}/', '', $css)) !== '') {
            return null;
        }
        $keyframes = [];
        foreach ($blocks as [, $selectors, $body]) {
            $at = array_map(static fn (string $s): string => strtolower(trim($s)), explode(',', $selectors));
            foreach ($at as $selector) {
                if (preg_match(self::SELECTOR, $selector) !== 1) {
                    return null;
                }
            }
            $declarations = [];
            foreach (array_filter(array_map('trim', explode(';', $body)), static fn (string $d): bool => $d !== '') as $declaration) {
                $colon = strpos($declaration, ':');
                $property = $colon === false ? '' : strtolower(trim(substr($declaration, 0, $colon)));
                $value = $colon === false ? '' : trim((string) preg_replace('/\s+/', ' ', substr($declaration, $colon + 1)));
                if (!in_array($property, self::PROPERTIES, true) || $value === '' || preg_match(self::VALUE, $value) !== 1 || !self::balanced($value) || preg_match('/url\(|image-set\(|expression\(|var\((?!--fl-[a-z0-9-]+\))/i', $value) === 1) {
                    return null;
                }
                $declarations[] = [$property, $value];
            }
            $keyframes[] = ['at' => $at, 'declarations' => $declarations];
        }

        return $keyframes;
    }

    // Pre:  none
    // Post: returns whether every parenthesis of $value closes one opened before it, and all close
    private static function balanced(string $value): bool
    {
        $depth = 0;
        foreach (str_split($value) as $character) {
            $depth += $character === '(' ? 1 : ($character === ')' ? -1 : 0);
            if ($depth < 0) {
                return false;
            }
        }

        return $depth === 0;
    }

    // Pre:  $keyframes are parse()'s
    // Post: returns them as CSS, one keyframe a line: 'from { opacity: 0; transform: translateY(24px) }'
    public static function write(array $keyframes): string
    {
        $lines = [];
        foreach ($keyframes as $keyframe) {
            $declarations = implode('; ', array_map(static fn (array $d): string => "{$d[0]}: {$d[1]}", $keyframe['declarations']));
            $lines[] = implode(', ', $keyframe['at']) . ' { ' . $declarations . ' }';
        }

        return implode("\n", $lines);
    }

    // Pre:  none
    // Post: returns whether $easing is a CSS timing function this class writes (a keyword, cubic-bezier() or steps()) or a
    //       Brand curve (EASING_TOKENS)
    public static function easing(mixed $easing): bool
    {
        return is_string($easing) && (isset(self::EASING_TOKENS[trim($easing)]) || preg_match(self::EASING, trim($easing)) === 1);
    }

    // Pre:  none
    // Post: returns whether $duration is 50 to 20000 ms or a Brand duration (DURATION_TOKENS)
    public static function duration(mixed $duration): bool
    {
        return (is_int($duration) && $duration >= 50 && $duration <= 20000) || (is_string($duration) && isset(self::DURATION_TOKENS[$duration]));
    }

    // Pre:  $motion is a model's motion
    // Post: returns its duration and easing as CSS values: a Brand token as its variable (BrandTiming::declarations())
    public static function timingCss(array $motion): array
    {
        $duration = is_int($motion['duration']) ? "{$motion['duration']}ms" : 'var(--fl-duration-' . $motion['duration'] . ')';
        $easing = isset(self::EASING_TOKENS[$motion['easing']]) ? 'var(--fl-ease-' . substr($motion['easing'], strlen('brand-')) . ')' : $motion['easing'];

        return [$duration, $easing];
    }

    // Pre:  none
    // Post: returns whether $iterations is 1 to 10, as a string, or 'infinite'
    public static function iterations(mixed $iterations): bool
    {
        return $iterations === 'infinite' || (is_string($iterations) && preg_match('/^(?:[1-9]|10)$/D', $iterations) === 1);
    }

    // Pre:  $stored is a stored motions map, slug => {name, keyframes (CSS), duration, easing, iterations, sortOrder},
    //       or anything else for none
    // Post: returns the library's motions, each as stored where stored, then the site's own by sortOrder, then name;
    //       an entry that is no map or whose keyframes do not parse keeps the library's for a library slug and is left
    //       out otherwise
    public static function fromConfig(mixed $stored): array
    {
        $stored = is_array($stored) ? $stored : [];
        $motions = [];
        foreach (self::library() as $motion) {
            $motions[] = self::stored($motion, $stored[$motion['slug']] ?? null);
        }
        $own = [];
        foreach ($stored as $slug => $entry) {
            // A name reserved since the motion was stored is dropped, so the registry still builds (BrandNames::RESERVED_MOTIONS).
            if (isset(self::LIBRARY[$slug]) || !is_array($entry) || Slug::kebab((string) $slug) !== (string) $slug || BrandNames::reservedMotion((string) $slug) || count($own) >= self::MAX_OWN) {
                continue;
            }
            $motion = self::stored(['slug' => (string) $slug, 'name' => (string) $slug, 'keyframes' => [], 'duration' => 600, 'easing' => 'ease-out', 'iterations' => '1'], $entry);
            if ($motion['keyframes'] !== []) {
                $own[] = ['order' => (int) ($entry['sortOrder'] ?? 0)] + $motion;
            }
        }
        usort($own, static fn (array $a, array $b): int => [$a['order'], $a['name']] <=> [$b['order'], $b['name']]);

        return [...$motions, ...array_map(static fn (array $m): array => array_diff_key($m, ['order' => true]), $own)];
    }

    // Pre:  $motions are a model's motions
    // Post: returns them as Project Config stores them: slug => {name, keyframes (CSS, write()), duration, easing,
    //       iterations, sortOrder (its place among the site's own)}, a library motion only where the site changed it,
    //       so the library's own reach a site that never edited them
    public static function toConfig(array $motions): array
    {
        $library = array_column(self::library(), null, 'slug');
        $config = [];
        foreach (array_values(array_filter($motions, static fn (array $m): bool => ($library[$m['slug']] ?? null) !== $m)) as $i => $motion) {
            $config[$motion['slug']] = [
                'name' => $motion['name'],
                'keyframes' => self::write($motion['keyframes']),
                'duration' => $motion['duration'],
                'easing' => $motion['easing'],
                'iterations' => $motion['iterations'],
                'sortOrder' => $i,
            ];
        }

        return $config;
    }

    // Pre:  $model is a Brand model whose motions the validator accepts
    // Post: returns, for each motion, its @keyframes and its class (a Tailwind utility when $utilities, so a preset's
    //       Hover and breakpoints reach it; else a plain rule, for a page the site build does not compile), which plays
    //       it only where reduced motion is not asked for: the motion's duration, easing and iterations unless a preset's
    //       Duration, Easing or Repeats sets them (--fl-motion-duration, -ease, -iterations), after the preset's Delay
    //       and an item's Stagger (--fl-motion-delay, --fl-motion-index × --fl-motion-step, never more than the Brand's
    //       stagger span, so the items past it start together); '' without motions
    public static function css(array $model, bool $utilities = true): string
    {
        $blocks = [];
        foreach ($model['motions'] ?? [] as $motion) {
            $name = self::CLASS_PREFIX . $motion['slug'];
            $frames = implode("\n", array_map(static fn (string $line): string => "  {$line}", explode("\n", self::write($motion['keyframes']))));
            [$duration, $easing] = self::timingCss($motion);
            $timing = "var(--fl-motion-duration, {$duration}) var(--fl-motion-ease, {$easing}) calc(var(--fl-motion-delay, 0ms) + min(var(--fl-motion-index, 0) * var(--fl-motion-step, 0ms), var(--fl-stagger-span, 400ms))) var(--fl-motion-iterations, {$motion['iterations']}) both";
            $rule = $utilities ? "@utility {$name}" : ".{$name}";
            $blocks[] = "@keyframes {$name} {\n{$frames}\n}\n{$rule} {\n  @media (prefers-reduced-motion: no-preference) {\n    animation: {$name} {$timing};\n  }\n}";
        }

        return implode("\n\n", $blocks);
    }

    // Pre:  $base is a motion; $entry its stored map, or anything else for none
    // Post: returns $base with each property the entry sets validly: its name, keyframes that parse, a duration()
    //       duration, a timing function easing() accepts, iterations() iterations
    private static function stored(array $base, mixed $entry): array
    {
        if (!is_array($entry)) {
            return $base;
        }
        $keyframes = is_string($entry['keyframes'] ?? null) ? self::parse($entry['keyframes']) : null;
        $duration = $entry['duration'] ?? null;

        return [
            'slug' => $base['slug'],
            'name' => is_string($entry['name'] ?? null) && trim($entry['name']) !== '' ? trim($entry['name']) : $base['name'],
            'keyframes' => $keyframes ?? $base['keyframes'],
            'duration' => self::duration($duration) ? $duration : $base['duration'],
            'easing' => self::easing($entry['easing'] ?? null) ? trim((string) $entry['easing']) : $base['easing'],
            'iterations' => self::iterations($entry['iterations'] ?? null) ? $entry['iterations'] : $base['iterations'],
        ];
    }
}
