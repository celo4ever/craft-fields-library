<?php

namespace celo4ever\fieldslibrary\brand;

/**
 * What `fields-library/brand/motion` prints (format fields-library-brand-motion@1), for a script that checks a site's
 * motion against the motion standard: the Brand's timing under the standard's kebab token names, the steps a Stagger
 * takes, every motion with its class, source and resolved timing, and what each moving piece does under reduced motion.
 * Keys are added and never renamed or removed; a consumer ignores keys it does not know, and a rename is format @2.
 * Pure: no Craft.
 *
 * @internal
 */
final class BrandMotionReport
{
    public const FORMAT = 'fields-library-brand-motion@1';

    // The standard's token name of each BrandTiming key: the Brand's stored camelCase keys never reach the report.
    private const TOKENS = ['fast' => 'fast', 'base' => 'base', 'slow' => 'slow', 'page' => 'page', 'easeOut' => 'ease-out', 'easeInOut' => 'ease-in-out', 'stagger' => 'stagger', 'staggerSpan' => 'stagger-span'];

    // What each moving piece does when the visitor asks for reduced motion, as the code does it: transitions and the
    // hover animations compile under motion-safe: (Compiler, effects.php), a motion's class plays only under
    // no-preference (BrandMotions::css()), a loop video, a marquee and a scene start paused with their pause control
    // pressed (video.js, marquee.js, animation.js, Snippet::CAPSULE_CSS), a carousel never rotates by itself and steps
    // without scrolling (carousel.js), an anchor jumps (scroll.js), and the page transitions are written under
    // no-preference only (BrandCss::PAGE_TRANSITION), as are the motion system's transitions, entrances, reveals and
    // pace (BrandMotionSystem::css()), so the wheel scrolls natively.
    private const REDUCED = [
        'transitions' => 'none', 'motions' => 'none', 'hoverAnimations' => 'none', 'loops' => 'paused',
        'marquees' => 'paused', 'scenes' => 'paused', 'carousels' => 'stopped', 'anchorScroll' => 'jump',
        'pageTransitions' => 'none', 'motionSystem' => 'none', 'scrollPace' => 'native',
    ];

    // Pre:  $model is a Brand model (BrandModel::fromConfig()); $plugin is the plugin's version
    // Post: returns the report: format, plugin, timing (token => {ms or curve, variable, set: the site's Brand sets it}),
    //       staggerSteps, motions (each {slug, name, class, source: library, changed or own, duration {ms, token},
    //       easing {curve, token}, iterations: an int or 'infinite', totalMs: duration × iterations, null for
    //       infinite}), pageTransitions ({on: the Brand turns them on, duration {ms, token}, easing {curve, token}}),
    //       system (each motion system choice as stored, 'auto' or an option, and viewTransitionInForce), systemValues
    //       (every value in force, BrandMotionSystem::values()) and reducedMotion
    public static function of(array $model, string $plugin): array
    {
        $timing = BrandTiming::read($model['timing'] ?? null);
        $set = BrandTiming::changed($timing);
        $tokens = [];
        foreach (self::TOKENS as $key => $name) {
            $value = in_array($key, BrandTiming::DURATIONS, true) ? ['ms' => $timing[$key]] : ['curve' => $timing[$key]];
            $tokens[$name] = $value + ['variable' => BrandTiming::VARIABLES[$key], 'set' => array_key_exists($key, $set)];
        }
        $library = array_column(BrandMotions::library(), null, 'slug');
        $motions = [];
        foreach ($model['motions'] ?? [] as $motion) {
            $ms = is_int($motion['duration']) ? $motion['duration'] : $timing[$motion['duration']];
            $curveKey = BrandMotions::EASING_TOKENS[$motion['easing']] ?? null;
            $iterations = $motion['iterations'] === 'infinite' ? 'infinite' : (int) $motion['iterations'];
            $motions[] = [
                'slug' => $motion['slug'],
                'name' => $motion['name'],
                'class' => BrandMotions::CLASSES[$motion['slug']] ?? 'own',
                'source' => !isset($library[$motion['slug']]) ? 'own' : ($library[$motion['slug']] === $motion ? 'library' : 'changed'),
                'duration' => ['ms' => $ms, 'token' => is_int($motion['duration']) ? null : self::TOKENS[$motion['duration']]],
                'easing' => ['curve' => $curveKey === null ? $motion['easing'] : $timing[$curveKey], 'token' => $curveKey === null ? null : self::TOKENS[$curveKey]],
                'iterations' => $iterations,
                'totalMs' => $iterations === 'infinite' ? null : $ms * $iterations,
            ];
        }

        return [
            'format' => self::FORMAT,
            'plugin' => $plugin,
            'timing' => $tokens,
            'staggerSteps' => BrandTiming::STAGGER_STEPS,
            'motions' => $motions,
            'pageTransitions' => [
                'on' => ($model['pageTransition'] ?? false) === true,
                'duration' => ['ms' => $timing['page'], 'token' => self::TOKENS['page']],
                'easing' => ['curve' => $timing['easeOut'], 'token' => self::TOKENS['easeOut']],
            ],
            'system' => BrandMotionSystem::readChoices($model['motionSystem'] ?? null) + ['viewTransitionInForce' => BrandMotionSystem::viewTransition($model)],
            'systemValues' => BrandMotionSystem::values($model),
            'reducedMotion' => self::REDUCED,
        ];
    }
}
