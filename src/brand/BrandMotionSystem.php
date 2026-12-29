<?php

namespace celo4ever\fieldslibrary\brand;

use celo4ever\fieldslibrary\controls\TokenSets;

/**
 * The Brand's motion system (docs/specs/MOTION-SYSTEM.md): nine site-wide choices, each 'auto' until a site picks, and
 * the values their CSS reads. A model's `motionSystem` holds every choice; its `motionValues` only the values a site set
 * (values() gives every value in force: the rhythm's, then the set ones over them). The CSS styles the role classes
 * presets give their nodes (fl-role-*), so the Brand says how a headline enters and the preset which node is the
 * headline. With every choice on auto the CSS is empty: a site that upgrades is unchanged until someone picks. Pure: no
 * Craft. resources/editor/src/brand/motionValues.ts (its choices and values) and motionSystem.ts (its CSS) are its twin
 * (tests/fixtures/brand/motion-system-css.json).
 *
 * @internal
 */
final class BrandMotionSystem
{
    // Each choice's options, in the Motion tab's order; 'auto' comes first in every one and is no stored value.
    public const CHOICES = [
        'rhythm' => ['soft', 'quiet', 'lively', 'crisp'],
        'navHover' => ['underline', 'centerline', 'opacity', 'dot', 'invert', 'roll'],
        'buttonHover' => ['lift', 'fill', 'invert', 'roll', 'arrow'],
        'titleEntrance' => ['chars', 'words', 'rise', 'clip', 'fade'],
        'scrollIndicator' => ['none', 'hairline', 'bar', 'rail', 'percent'],
        'scrollPace' => ['instant', 'smooth', 'inertia'],
        'listHover' => ['dim', 'tint', 'slide', 'none'],
        'scrollReveal' => ['zoom', 'rise', 'fade', 'scrub', 'none'],
        'viewTransition' => ['fade', 'slide', 'curtain', 'instant'],
    ];

    public const AUTO = 'auto';

    // The rhythms, the configurator's table: a main and a curtain curve, the menu's, an entrance's, a leave's and a
    // picture's reveal time, a letter's and a word's step, a letter's rise, a picture's starting scale, the dimming of
    // the rest, the indicator's thickness, a list item's shift and a reveal's rise.
    public const RHYTHMS = [
        'soft' => [
            'ease' => 'cubic-bezier(0.215, 0.61, 0.355, 1)', 'curtainEase' => 'cubic-bezier(0.5, 0, 0, 1)',
            'navMs' => 600, 'enterMs' => 600, 'leaveMs' => 300, 'frameMs' => 1500, 'charDelayMs' => 25, 'wordDelayMs' => 60,
            'charOffset' => 0.4, 'frameScale' => 1.04, 'dimOpacity' => 0.5, 'progressPx' => 3, 'slidePx' => 9, 'scrollShiftPx' => 22,
        ],
        'quiet' => [
            'ease' => 'cubic-bezier(0.25, 0.46, 0.45, 0.94)', 'curtainEase' => 'cubic-bezier(0.4, 0, 0.2, 1)',
            'navMs' => 380, 'enterMs' => 420, 'leaveMs' => 220, 'frameMs' => 900, 'charDelayMs' => 16, 'wordDelayMs' => 38,
            'charOffset' => 0.2, 'frameScale' => 1.02, 'dimOpacity' => 0.42, 'progressPx' => 3, 'slidePx' => 9, 'scrollShiftPx' => 20,
        ],
        'lively' => [
            'ease' => 'cubic-bezier(0.16, 1, 0.3, 1)', 'curtainEase' => 'cubic-bezier(0.22, 1, 0.36, 1)',
            'navMs' => 320, 'enterMs' => 480, 'leaveMs' => 200, 'frameMs' => 850, 'charDelayMs' => 20, 'wordDelayMs' => 48,
            'charOffset' => 0.45, 'frameScale' => 1.05, 'dimOpacity' => 0.48, 'progressPx' => 3, 'slidePx' => 9, 'scrollShiftPx' => 21,
        ],
        'crisp' => [
            'ease' => 'cubic-bezier(0.4, 0, 0.2, 1)', 'curtainEase' => 'cubic-bezier(0.4, 0, 0.2, 1)',
            'navMs' => 180, 'enterMs' => 240, 'leaveMs' => 140, 'frameMs' => 500, 'charDelayMs' => 10, 'wordDelayMs' => 24,
            'charOffset' => 0.25, 'frameScale' => 1.02, 'dimOpacity' => 0.35, 'progressPx' => 3, 'slidePx' => 9, 'scrollShiftPx' => 21,
        ],
    ];

    // The colours the system draws with, and their defaults: the page's strongest ink, white, the ink surface, the accent
    // ink and the muted ink at a quarter, which follow the Background tone each node sits on.
    public const COLOURS = ['ink' => 'ink-strong', 'paper' => 'white', 'surface' => 'ink-surface', 'tint' => 'ink-accent', 'rule' => 'ink-muted/25'];

    // The values no rhythm sets: the configurator's preview's numbers, the font of the percentage, and the colours.
    public const FIXED = [
        'lineThickness' => 2, 'centerLineThickness' => 1.5, 'lineOffset' => 2, 'dotSize' => 4, 'dotOffset' => 5,
        'blockPadding' => '3px 6px', 'invertMs' => 160, 'liftPx' => 2, 'arrowPx' => 4,
        'wordOffset' => 0.32, 'riseOffset' => 16, 'fadeOffset' => 4, 'clipOffset' => 10,
        'hairlineOpacity' => 0.5, 'railWidth' => 3, 'railHeight' => 82, 'railInset' => 10, 'railRadius' => 0, 'railScrollbar' => 1,
        'percentInset' => 12, 'percentSize' => 12, 'percentPadding' => '2px 5px', 'percentOpacity' => 0.85, 'percentFont' => 'mono',
        'indicatorLayer' => 60,
        'scrubScale' => 0.64, 'scrubOpacity' => 0.68, 'scrubFrom' => 4, 'scrubTo' => 76,
        'viewOffset' => 14, 'paceSmooth' => 0.16, 'paceInertia' => 0.075, 'linkGlide' => 1,
        ...self::COLOURS,
    ];

    // Every value: [kind, min, max, decimals, CSS variable]. A kind says what a value is and how it is written: ms, px,
    // em and vh a number with that unit, factor and int a bare number, curve a CSS easing, pair two whole px lengths,
    // colour a colour pick and font a font pick; a switch is 1 on or 0 off, a bare number, which may also choose the rules
    // css() writes.
    public const VALUES = [
        'ease' => ['curve', 0, 0, 0, '--fl-sys-ease'],
        'curtainEase' => ['curve', 0, 0, 0, '--fl-sys-curtain-ease'],
        'navMs' => ['ms', 0, 5000, 0, '--fl-sys-nav'],
        'enterMs' => ['ms', 0, 5000, 0, '--fl-sys-enter'],
        'leaveMs' => ['ms', 0, 5000, 0, '--fl-sys-leave'],
        'frameMs' => ['ms', 0, 5000, 0, '--fl-sys-frame'],
        'charDelayMs' => ['ms', 0, 200, 0, '--fl-sys-char-delay'],
        'wordDelayMs' => ['ms', 0, 400, 0, '--fl-sys-word-delay'],
        'charOffset' => ['em', 0, 2, 2, '--fl-sys-char-offset'],
        'frameScale' => ['factor', 1, 1.5, 2, '--fl-sys-frame-scale'],
        'dimOpacity' => ['factor', 0, 1, 2, '--fl-sys-dim'],
        'progressPx' => ['px', 1, 12, 0, '--fl-sys-progress'],
        'slidePx' => ['px', 0, 40, 0, '--fl-sys-slide'],
        'scrollShiftPx' => ['px', 0, 80, 0, '--fl-sys-shift'],
        'lineThickness' => ['px', 0.5, 8, 1, '--fl-sys-line'],
        'centerLineThickness' => ['px', 0.5, 8, 1, '--fl-sys-line-center'],
        'lineOffset' => ['px', 0, 24, 0, '--fl-sys-line-offset'],
        'dotSize' => ['px', 2, 16, 0, '--fl-sys-dot'],
        'dotOffset' => ['px', 0, 24, 0, '--fl-sys-dot-offset'],
        'blockPadding' => ['pair', 0, 32, 0, '--fl-sys-block-padding'],
        'invertMs' => ['ms', 0, 2000, 0, '--fl-sys-invert'],
        'liftPx' => ['px', 0, 12, 0, '--fl-sys-lift'],
        'arrowPx' => ['px', 0, 24, 0, '--fl-sys-arrow'],
        'wordOffset' => ['em', 0, 2, 2, '--fl-sys-word-offset'],
        'riseOffset' => ['px', 0, 80, 0, '--fl-sys-rise'],
        'fadeOffset' => ['px', 0, 80, 0, '--fl-sys-fade'],
        'clipOffset' => ['px', 0, 80, 0, '--fl-sys-clip'],
        'hairlineOpacity' => ['factor', 0, 1, 2, '--fl-sys-hairline-opacity'],
        'railWidth' => ['px', 1, 12, 0, '--fl-sys-rail-width'],
        'railHeight' => ['px', 24, 400, 0, '--fl-sys-rail-height'],
        'railInset' => ['px', 0, 64, 0, '--fl-sys-rail-inset'],
        'railRadius' => ['px', 0, 12, 0, '--fl-sys-rail-radius'],
        'railScrollbar' => ['switch', 0, 1, 0, '--fl-sys-rail-scrollbar'],
        'percentInset' => ['px', 0, 64, 0, '--fl-sys-percent-inset'],
        'percentSize' => ['px', 10, 24, 0, '--fl-sys-percent-size'],
        'percentPadding' => ['pair', 0, 32, 0, '--fl-sys-percent-padding'],
        'percentOpacity' => ['factor', 0, 1, 2, '--fl-sys-percent-opacity'],
        'percentFont' => ['font', 0, 0, 0, '--fl-sys-percent-font'],
        'indicatorLayer' => ['int', 0, 9999, 0, '--fl-sys-layer'],
        'scrubScale' => ['factor', 0.1, 1, 2, '--fl-sys-scrub-scale'],
        'scrubOpacity' => ['factor', 0, 1, 2, '--fl-sys-scrub-opacity'],
        'scrubFrom' => ['vh', 0, 100, 0, '--fl-sys-scrub-from'],
        'scrubTo' => ['vh', 0, 100, 0, '--fl-sys-scrub-to'],
        'viewOffset' => ['px', 0, 80, 0, '--fl-sys-view-offset'],
        'paceSmooth' => ['factor', 0.02, 1, 3, '--fl-sys-pace-smooth'],
        'paceInertia' => ['factor', 0.02, 1, 3, '--fl-sys-pace-inertia'],
        'linkGlide' => ['switch', 0, 1, 0, '--fl-sys-link-glide'],
        'ink' => ['colour', 0, 0, 0, '--fl-sys-ink'],
        'paper' => ['colour', 0, 0, 0, '--fl-sys-paper'],
        'surface' => ['colour', 0, 0, 0, '--fl-sys-surface'],
        'tint' => ['colour', 0, 0, 0, '--fl-sys-tint'],
        'rule' => ['colour', 0, 0, 0, '--fl-sys-rule'],
    ];

    // A Button hover takes the place of a dressed button's own hover move: a style's Move X or Y on hover, which Tailwind
    // writes as the translate property, gives way on the button and its icon, so the button stays under a pointer coming
    // slowly from below and its icon moves by the Brand's choice alone. The Brand moves by transform, which this leaves.
    public const BUTTON_OWN_MOVE = '.fl-role-button:is(:hover, :focus-visible), .fl-role-button:is(:hover, :focus-visible) svg { translate: none; }';

    // The side rail standing in for the browser's scrollbar, while railScrollbar is on: where the rail shows (48rem up, a
    // page with a header) the page's own scrollbar hides, and the rail answers a pointer (progress.js: a press scrolls to
    // its share, a drag follows) across a hit area at least 24px wide, WCAG 2.2's target size, whatever its width. A page
    // with no rail keeps its scrollbar (:has()); the -webkit- rule is for a Safari without scrollbar-width.
    public const RAIL_SCROLLBAR = "@media (width >= 48rem) {\n  :root:has(.fl-sys-progress) { scrollbar-width: none; }\n  :root:has(.fl-sys-progress)::-webkit-scrollbar { display: none; }\n  .fl-sys-progress { pointer-events: auto; cursor: grab; touch-action: none; }\n  .fl-sys-progress::before { content: \"\"; position: absolute; inset-block: 0; inset-inline: min(0px, (var(--fl-sys-rail-width) - 24px) / 2); }\n  .fl-sys-progress[data-fl-dragging] { cursor: grabbing; }\n}";

    // The variable pace.js reads (resources/runtime/HOOKS.md §26): the chosen pace's value, only with motion.
    public const PACE_VARIABLE = '--fl-sys-pace';

    // The variables the rules set for themselves: where an entrance starts from, and a split headline's letter or word
    // index (FlHelper::inline()).
    public const LOCAL_VARIABLES = ['--fl-sys-from', '--fl-sys-i'];

    // The role classes presets give their nodes (the entranceRole and hoverRole groups, and the link and button a Link or
    // Button style dresses, NodeClasses::role()), on which the colours are set so an ink token follows the Background
    // tone each sits on.
    private const COLOUR_HOSTS = ':where(.fl-role-headline, .fl-role-media, .fl-role-block, .fl-role-item, .fl-role-nav-link, .fl-role-link, .fl-role-button, .fl-sys-progress)';

    // Each option's rules: [still, moving]. The still rules are a look and hold under reduced motion; the moving ones
    // (transitions, animations, the holds before an entrance, the pace) are written only without it, so a visitor who
    // asks for reduced motion gets every element in its final place with nothing moving.
    private const RULES = [
        'navHover' => [
            'underline' => [
                ":is(.fl-role-nav-link, .fl-role-link) { position: relative; }\n.fl-role-link:is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"]) { text-decoration-line: none; }\n:is(.fl-role-nav-link, .fl-role-link)::after { content: \"\"; position: absolute; left: 0; right: 0; bottom: calc(var(--fl-sys-line-offset) * -1); height: var(--fl-sys-line); background: currentColor; transform: scaleX(0); transform-origin: 0 50%; }\n:is(.fl-role-nav-link, .fl-role-link):is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"])::after { transform: scaleX(1); }",
                ":is(.fl-role-nav-link, .fl-role-link)::after { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
            ],
            'centerline' => [
                ":is(.fl-role-nav-link, .fl-role-link) { position: relative; }\n.fl-role-link:is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"]) { text-decoration-line: none; }\n:is(.fl-role-nav-link, .fl-role-link)::after { content: \"\"; position: absolute; left: 0; right: 0; bottom: calc(var(--fl-sys-line-offset) * -1); height: var(--fl-sys-line-center); background: currentColor; transform: scaleX(0); transform-origin: 50% 50%; }\n:is(.fl-role-nav-link, .fl-role-link):is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"])::after { transform: scaleX(1); }",
                ":is(.fl-role-nav-link, .fl-role-link)::after { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
            ],
            'opacity' => [
                "@media (hover: hover) {\n  [data-fl-nav]:has(.fl-role-nav-link:hover) .fl-role-nav-link:not(:hover) { opacity: var(--fl-sys-dim); }\n  .fl-role-link:hover { opacity: var(--fl-sys-dim); }\n}",
                ":is(.fl-role-nav-link, .fl-role-link) { transition: opacity var(--fl-sys-nav) var(--fl-sys-ease), color var(--fl-sys-nav) var(--fl-sys-ease); }",
            ],
            'dot' => [
                ":is(.fl-role-nav-link, .fl-role-link) { position: relative; }\n:is(.fl-role-nav-link, .fl-role-link)::after { content: \"\"; position: absolute; left: 50%; bottom: calc(var(--fl-sys-dot-offset) * -1); width: var(--fl-sys-dot); height: var(--fl-sys-dot); margin-left: calc(var(--fl-sys-dot) / -2); border-radius: 50%; background: var(--fl-sys-tint); transform: scale(0); }\n:is(.fl-role-nav-link, .fl-role-link):is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"])::after { transform: scale(1); }",
                ":is(.fl-role-nav-link, .fl-role-link)::after { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
            ],
            'invert' => [
                ".fl-role-nav-link { padding: var(--fl-sys-block-padding); }\n:is(.fl-role-nav-link, .fl-role-link):is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"]) { background-color: var(--fl-sys-ink); color: var(--fl-sys-paper); }",
                ":is(.fl-role-nav-link, .fl-role-link) { transition: background-color var(--fl-sys-invert) linear, color var(--fl-sys-invert) linear; }",
            ],
            'roll' => [
                ":is(.fl-role-nav-link, .fl-role-link).fx-text-swap { position: relative; display: inline-flex; overflow: hidden; }\n:is(.fl-role-nav-link, .fl-role-link).fx-text-swap > [data-fl-fx-layer] { display: inline-flex; align-items: center; gap: inherit; }\n:is(.fl-role-nav-link, .fl-role-link).fx-text-swap > [data-fl-fx-layer=\"in\"] { position: absolute; inset: 0; transform: translateY(100%); }\n:is(.fl-role-nav-link, .fl-role-link).fx-text-swap:is(:hover, :focus-visible) > [data-fl-fx-layer=\"out\"] { transform: translateY(calc(var(--fl-fx-travel, 100%) * -1)); }\n:is(.fl-role-nav-link, .fl-role-link).fx-text-swap:is(:hover, :focus-visible) > [data-fl-fx-layer=\"in\"] { transform: translateY(0); }",
                ":is(.fl-role-nav-link, .fl-role-link).fx-text-swap > [data-fl-fx-layer] { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
            ],
        ],
        'buttonHover' => [
            'lift' => [
                ".fl-role-button { position: relative; }\n.fl-role-button:is(:hover, :focus-visible) { transform: translateY(calc(var(--fl-sys-lift) * -1)); }\n.fl-role-button:hover::after { content: \"\"; position: absolute; inset: 100% 0 auto; height: var(--fl-sys-lift); }",
                ".fl-role-button { transition-property: transform, translate, scale, color, background-color, border-color; transition-duration: var(--fl-sys-nav); transition-timing-function: var(--fl-sys-ease); }",
            ],
            'fill' => [
                ".fl-role-button { position: relative; isolation: isolate; overflow: hidden; }\n.fl-role-button::before { content: \"\"; position: absolute; inset: 0; z-index: -1; background: var(--fl-sys-ink); transform: scaleX(0); transform-origin: 0 50%; }\n.fl-role-button:is(:hover, :focus-visible) { color: var(--fl-sys-paper); }\n.fl-role-button:is(:hover, :focus-visible)::before { transform: scaleX(1); }",
                ".fl-role-button { transition-property: transform, translate, scale, color, background-color, border-color; transition-duration: var(--fl-sys-nav); transition-timing-function: var(--fl-sys-ease); }\n.fl-role-button::before { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
            ],
            'invert' => [
                ".fl-role-button:is(:hover, :focus-visible) { background-color: var(--fl-sys-ink); border-color: var(--fl-sys-ink); color: var(--fl-sys-paper); }",
                ".fl-role-button { transition-property: color, background-color, border-color, transform, translate, scale; transition-duration: var(--fl-sys-invert), var(--fl-sys-invert), var(--fl-sys-invert), var(--fl-sys-nav), var(--fl-sys-nav), var(--fl-sys-nav); transition-timing-function: linear, linear, linear, var(--fl-sys-ease), var(--fl-sys-ease), var(--fl-sys-ease); }",
            ],
            'roll' => [
                ".fl-role-button.fx-text-swap { position: relative; overflow: hidden; }\n.fl-role-button.fx-text-swap > [data-fl-fx-layer] { display: inline-flex; align-items: center; justify-content: center; gap: inherit; }\n.fl-role-button.fx-text-swap > [data-fl-fx-layer=\"in\"] { position: absolute; inset: 0; transform: translateY(100%); }\n.fl-role-button.fx-text-swap:is(:hover, :focus-visible) > [data-fl-fx-layer=\"out\"] { transform: translateY(calc(var(--fl-fx-travel, 100%) * -1)); }\n.fl-role-button.fx-text-swap:is(:hover, :focus-visible) > [data-fl-fx-layer=\"in\"] { transform: translateY(0); }",
                ".fl-role-button.fx-text-swap > [data-fl-fx-layer] { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
            ],
            'arrow' => [
                ".fl-role-button:is(:hover, :focus-visible) svg { transform: translateX(var(--fl-sys-arrow)); }",
                ".fl-role-button svg { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
            ],
        ],
        'titleEntrance' => [
            'chars' => [
                ".fl-sys-sr { position: absolute; width: 1px; height: 1px; margin: -1px; padding: 0; overflow: hidden; clip-path: inset(50%); white-space: nowrap; border: 0; }\n.fl-role-headline .fl-sys-w { display: inline-block; white-space: nowrap; }\n.fl-role-headline .fl-sys-c { display: inline-block; }",
                ".fl-role-headline .fl-sys-c { --fl-sys-from: var(--fl-sys-char-offset); animation: fl-sys-up var(--fl-sys-enter) var(--fl-sys-ease) both; animation-delay: calc(var(--fl-sys-i) * var(--fl-sys-char-delay)); }\n:root[data-fl-motion-ready] .fl-role-headline[data-fl-motion]:not([data-fl-in-view]) .fl-sys-c { animation-play-state: paused; }\n@keyframes fl-sys-up { from { opacity: 0; transform: translateY(var(--fl-sys-from)); } }",
            ],
            'words' => [
                ".fl-sys-sr { position: absolute; width: 1px; height: 1px; margin: -1px; padding: 0; overflow: hidden; clip-path: inset(50%); white-space: nowrap; border: 0; }\n.fl-role-headline .fl-sys-w { display: inline-block; white-space: nowrap; }",
                ".fl-role-headline .fl-sys-w { --fl-sys-from: var(--fl-sys-word-offset); animation: fl-sys-up var(--fl-sys-enter) var(--fl-sys-ease) both; animation-delay: calc(var(--fl-sys-i) * var(--fl-sys-word-delay)); }\n:root[data-fl-motion-ready] .fl-role-headline[data-fl-motion]:not([data-fl-in-view]) .fl-sys-w { animation-play-state: paused; }\n@keyframes fl-sys-up { from { opacity: 0; transform: translateY(var(--fl-sys-from)); } }",
            ],
            'rise' => [
                '',
                ".fl-role-headline { --fl-sys-from: var(--fl-sys-rise); animation: fl-sys-up var(--fl-sys-enter) var(--fl-sys-ease) both; }\n:root[data-fl-motion-ready] .fl-role-headline[data-fl-motion]:not([data-fl-in-view]) { animation-play-state: paused; }\n@keyframes fl-sys-up { from { opacity: 0; transform: translateY(var(--fl-sys-from)); } }",
            ],
            'clip' => [
                '',
                ".fl-role-headline { animation: fl-sys-clip var(--fl-sys-enter) var(--fl-sys-curtain-ease) both; }\n:root[data-fl-motion-ready] .fl-role-headline[data-fl-motion]:not([data-fl-in-view]) { animation-play-state: paused; }\n@keyframes fl-sys-clip { from { clip-path: inset(100% 0 0 0); transform: translateY(var(--fl-sys-clip)); } }",
            ],
            'fade' => [
                '',
                ".fl-role-headline { --fl-sys-from: var(--fl-sys-fade); animation: fl-sys-up var(--fl-sys-enter) var(--fl-sys-ease) both; }\n:root[data-fl-motion-ready] .fl-role-headline[data-fl-motion]:not([data-fl-in-view]) { animation-play-state: paused; }\n@keyframes fl-sys-up { from { opacity: 0; transform: translateY(var(--fl-sys-from)); } }",
            ],
        ],
        'scrollIndicator' => [
            'hairline' => [
                ".fl-sys-progress { position: fixed; z-index: var(--fl-sys-layer); top: 0; left: 0; right: 0; height: 1px; pointer-events: none; }\n.fl-sys-progress-fill { display: block; height: 100%; background: var(--fl-sys-ink); opacity: var(--fl-sys-hairline-opacity); transform-origin: 0 50%; transform: scaleX(var(--fl-scroll-progress, 0)); }",
                '',
            ],
            'bar' => [
                ".fl-sys-progress { position: fixed; z-index: var(--fl-sys-layer); top: 0; left: 0; right: 0; height: var(--fl-sys-progress); pointer-events: none; }\n.fl-sys-progress-fill { display: block; height: 100%; background: var(--fl-sys-tint); transform-origin: 0 50%; transform: scaleX(var(--fl-scroll-progress, 0)); }",
                '',
            ],
            // The rail's ends round by Rail radius. The fill grows by scaleY, so its vertical radius is divided by the progress
            // before the scale and reaches the screen equal to the track's. The rail clips nothing (no overflow), so
            // RAIL_SCROLLBAR's wider ::before still takes the pointer.
            'rail' => [
                ".fl-sys-progress { position: fixed; z-index: var(--fl-sys-layer); top: 50%; right: var(--fl-sys-rail-inset); width: var(--fl-sys-rail-width); height: var(--fl-sys-rail-height); border-radius: var(--fl-sys-rail-radius); background: var(--fl-sys-rule); transform: translateY(-50%); pointer-events: none; }\n.fl-sys-progress-fill { display: block; height: 100%; border-radius: var(--fl-sys-rail-radius) / calc(var(--fl-sys-rail-radius) / max(var(--fl-scroll-progress, 0), 0.01)); background: var(--fl-sys-ink); transform-origin: 50% 0; transform: scaleY(var(--fl-scroll-progress, 0)); }\n@media (width < 48rem) { .fl-sys-progress { display: none; } }",
                '',
            ],
            'percent' => [
                '.fl-sys-progress { position: fixed; z-index: var(--fl-sys-layer); right: var(--fl-sys-percent-inset); bottom: var(--fl-sys-percent-inset); padding: var(--fl-sys-percent-padding); font-family: var(--fl-sys-percent-font); font-size: var(--fl-sys-percent-size); line-height: 1; font-variant-numeric: tabular-nums; background: var(--fl-sys-paper); color: var(--fl-sys-ink); border: 1px solid var(--fl-sys-rule); opacity: var(--fl-sys-percent-opacity); pointer-events: none; }',
                '',
            ],
        ],
        'scrollPace' => [
            'smooth' => ['', ':root { --fl-sys-pace: var(--fl-sys-pace-smooth); }'],
            'inertia' => ['', ':root { --fl-sys-pace: var(--fl-sys-pace-inertia); }'],
        ],
        'listHover' => [
            'dim' => [
                "@media (hover: hover) {\n  :has(> .fl-role-item:hover) > .fl-role-item:not(:hover) { opacity: var(--fl-sys-dim); }\n}",
                '.fl-role-item { transition: opacity var(--fl-sys-nav) var(--fl-sys-ease); }',
            ],
            'tint' => [
                "@media (hover: hover) {\n  .fl-role-item:hover { background-color: var(--fl-sys-surface); }\n}",
                '.fl-role-item { transition: background-color var(--fl-sys-nav) var(--fl-sys-ease); }',
            ],
            'slide' => [
                "@media (hover: hover) {\n  .fl-role-item:hover { transform: translateX(var(--fl-sys-slide)); }\n}",
                '.fl-role-item { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }',
            ],
        ],
        'scrollReveal' => [
            'zoom' => [
                '',
                ":root[data-fl-motion-ready] .fl-role-media[data-fl-motion]:not([data-fl-in-view]) { opacity: 0; }\n:root[data-fl-motion-ready] .fl-role-media[data-fl-motion][data-fl-in-view] { animation: fl-sys-zoom var(--fl-sys-frame) var(--fl-sys-ease) backwards; animation-delay: min(var(--fl-motion-index, 0) * var(--fl-motion-step, var(--fl-stagger)), var(--fl-stagger-span)); }\n@keyframes fl-sys-zoom { from { opacity: 0; transform: scale(var(--fl-sys-frame-scale)); } }",
            ],
            'rise' => [
                '',
                ":root[data-fl-motion-ready] :is(.fl-role-media, .fl-role-block)[data-fl-motion]:not([data-fl-in-view]) { opacity: 0; }\n:root[data-fl-motion-ready] :is(.fl-role-media, .fl-role-block)[data-fl-motion][data-fl-in-view] { animation: fl-sys-rise var(--fl-sys-frame) var(--fl-sys-ease) backwards; animation-delay: min(var(--fl-motion-index, 0) * var(--fl-motion-step, var(--fl-stagger)), var(--fl-stagger-span)); }\n@keyframes fl-sys-rise { from { opacity: 0; transform: translateY(var(--fl-sys-shift)); } }",
            ],
            'fade' => [
                '',
                ":root[data-fl-motion-ready] :is(.fl-role-media, .fl-role-block)[data-fl-motion]:not([data-fl-in-view]) { opacity: 0; }\n:root[data-fl-motion-ready] :is(.fl-role-media, .fl-role-block)[data-fl-motion][data-fl-in-view] { animation: fl-sys-fade var(--fl-sys-frame) var(--fl-sys-ease) backwards; animation-delay: min(var(--fl-motion-index, 0) * var(--fl-motion-step, var(--fl-stagger)), var(--fl-stagger-span)); }\n@keyframes fl-sys-fade { from { opacity: 0; } }",
            ],
            'scrub' => [
                '',
                "@supports (animation-timeline: view()) {\n  .fl-role-media { animation: fl-sys-scrub linear both; animation-timeline: view(); animation-range: cover var(--fl-sys-scrub-from) cover var(--fl-sys-scrub-to); }\n}\n@keyframes fl-sys-scrub { from { transform: scale(var(--fl-sys-scrub-scale)); opacity: var(--fl-sys-scrub-opacity); } }",
            ],
        ],
        'viewTransition' => [
            'fade' => [
                '',
                "@view-transition { navigation: auto; }\n::view-transition-old(root) { animation: fl-sys-out var(--fl-sys-leave) var(--fl-sys-ease) both; }\n::view-transition-new(root) { animation: fl-sys-in var(--fl-sys-enter) var(--fl-sys-ease) both; }\n@keyframes fl-sys-out { to { opacity: 0; } }\n@keyframes fl-sys-in { from { opacity: 0; } }",
            ],
            'slide' => [
                '',
                "@view-transition { navigation: auto; }\n::view-transition-old(root) { animation: fl-sys-out-up var(--fl-sys-leave) var(--fl-sys-ease) both; }\n::view-transition-new(root) { animation: fl-sys-in-up var(--fl-sys-enter) var(--fl-sys-ease) both; }\n@keyframes fl-sys-out-up { to { opacity: 0; transform: translateY(calc(var(--fl-sys-view-offset) * -1)); } }\n@keyframes fl-sys-in-up { from { opacity: 0; transform: translateY(var(--fl-sys-view-offset)); } }",
            ],
            'curtain' => [
                '',
                "@view-transition { navigation: auto; }\n::view-transition-old(root) { animation: none; }\n::view-transition-new(root) { animation: fl-sys-curtain var(--fl-sys-enter) var(--fl-sys-curtain-ease) both; }\n@keyframes fl-sys-curtain { from { clip-path: inset(100% 0 0 0); } }",
            ],
        ],
    ];

    // A pair of whole px lengths (blockPadding, percentPadding).
    private const PAIR = '/^([0-9]{1,2})px ([0-9]{1,2})px$/D';

    // A colour pick: a slug, at an alpha of 1–99 % when below full.
    private const PICK = '/^([a-z0-9]+(?:-[a-z0-9]+)*)(?:\/([1-9][0-9]?))?$/D';

    // Pre:  $stored is a stored or posted choice map, or anything else when there is none
    // Post: returns every choice in CHOICES' order: the stored option where it is one of the choice's, else 'auto'
    public static function readChoices(mixed $stored): array
    {
        $choices = [];
        foreach (self::CHOICES as $key => $options) {
            $value = is_array($stored) ? ($stored[$key] ?? null) : null;
            $choices[$key] = in_array($value, $options, true) ? $value : self::AUTO;
        }

        return $choices;
    }

    // Pre:  $choices is a model's motionSystem, or null
    // Post: returns the choices that are not 'auto', as Project Config stores them
    public static function changedChoices(mixed $choices): array
    {
        return array_filter(self::readChoices($choices), static fn (string $option): bool => $option !== self::AUTO);
    }

    // Pre:  $stored is a stored or posted value map, or anything else when there is none
    // Post: returns the values of it that are keys of VALUES and of their kind's shape (validShape()), in VALUES' order;
    //       a colour or font pick is kept whether or not the Brand draws it (pick()/font() fall back when it does not)
    public static function readValues(mixed $stored): array
    {
        $values = [];
        foreach (array_keys(self::VALUES) as $key) {
            $value = is_array($stored) ? ($stored[$key] ?? null) : null;
            if ($value !== null && self::validShape($key, $value)) {
                $values[$key] = self::normal($key, $value);
            }
        }

        return $values;
    }

    // Pre:  $key is a key of VALUES
    // Post: returns whether $value has its kind's shape and range: a number of the kind's unit within [min, max] at no
    //       more decimals than the kind's (ms, px, vh and int whole when the decimals are 0), a curve BrandTiming::valid()
    //       accepts, a pair two whole lengths of 0–max px, a colour pick a kebab slug at an optional /alpha of 1–99, a font
    //       pick 'mono' or a kebab slug, a switch 0 or 1 (an int in its range)
    public static function validShape(string $key, mixed $value): bool
    {
        [$kind, $min, $max, $decimals] = self::VALUES[$key];

        return match ($kind) {
            'curve' => BrandTiming::valid('easeOut', $value),
            'pair' => is_string($value) && preg_match(self::PAIR, $value, $m) === 1 && (int) $m[1] <= $max && (int) $m[2] <= $max,
            'colour' => is_string($value) && preg_match(self::PICK, $value) === 1,
            'font' => is_string($value) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $value) === 1,
            default => (is_int($value) || (is_float($value) && $decimals > 0))
                && $value >= $min && $value <= $max && round((float) $value, $decimals) === (float) $value,
        };
    }

    // Pre:  $model is a model (BrandValidator output, fromConfig() or defaults())
    // Post: returns every value in force, in VALUES' order: the rhythm's (base()), with the values the model sets over them
    public static function values(array $model): array
    {
        $base = self::base($model);
        $set = self::readValues($model['motionValues'] ?? null);
        $values = [];
        foreach (array_keys(self::VALUES) as $key) {
            $values[$key] = $set[$key] ?? $base[$key];
        }

        return $values;
    }

    // Pre:  $model is a model
    // Post: returns every value as the model's rhythm gives it, before any set value: a rhythm's table row, or for 'auto'
    //       the site's timing (BrandTiming): its ease out and in-out, the menu at its fast duration, an entrance at its slow,
    //       a leave at half of it and a reveal at twice it (as across the table's rhythms, at most 5000 ms), a letter's step
    //       two fifths of its stagger and a word's 2.4 letters', and soft's distances; then FIXED
    public static function base(array $model): array
    {
        $rhythm = self::readChoices($model['motionSystem'] ?? null)['rhythm'];
        if ($rhythm !== self::AUTO) {
            return self::RHYTHMS[$rhythm] + self::FIXED;
        }
        $timing = BrandTiming::read($model['timing'] ?? null);
        $letter = min(200, (int) round($timing['stagger'] * 0.4));

        return [
            'ease' => $timing['easeOut'], 'curtainEase' => $timing['easeInOut'],
            'navMs' => $timing['fast'], 'enterMs' => $timing['slow'], 'leaveMs' => (int) round($timing['slow'] / 2),
            'frameMs' => min(BrandTiming::MAX_MS, $timing['slow'] * 2), 'charDelayMs' => $letter, 'wordDelayMs' => min(400, (int) round($letter * 2.4)),
        ] + self::RHYTHMS['soft'] + self::FIXED;
    }

    // Pre:  $model is a model
    // Post: returns the set values that differ from base(), as Project Config stores them
    public static function changedValues(array $model): array
    {
        $base = self::base($model);

        return array_filter(self::readValues($model['motionValues'] ?? null), static fn (int|float|string $value, string $key): bool => $value !== $base[$key], ARRAY_FILTER_USE_BOTH);
    }

    // The view transitions' opt-in, inline, which fl.brandFonts() prints first in a layout's <head> while one is in
    // force. Chromium aborts the arriving page's transition («opt-in disabled») when its first style pass runs before the
    // stylesheet holding the opt-in has come in behind the head's other links: measured on Chromium 159, Playwright's
    // 159.0.8154.6 and Chrome 159.0.8154.113, 4/20 arrivals revealed with the opt-in only in the site's CSS, 40/40 with it
    // inline first. The stylesheet keeps its own copy, for a layout that does not print the tags.
    public const OPT_IN = '<style>@media (prefers-reduced-motion: no-preference) { @view-transition { navigation: auto; } }</style>';

    // Pre:  $model is a model
    // Post: returns OPT_IN while a view transition is in force (viewTransition() is not 'instant'), else ''
    public static function optIn(array $model): string
    {
        return self::viewTransition($model) === 'instant' ? '' : self::OPT_IN;
    }

    // Pre:  $model is a model
    // Post: returns the view transition in force: the chosen one, or for 'auto' the Brand's page transition, 'fade' when
    //       it is on and 'instant' when it is off (BrandCss::PAGE_TRANSITION, written then instead of this system's)
    public static function viewTransition(array $model): string
    {
        $chosen = self::readChoices($model['motionSystem'] ?? null)['viewTransition'];
        if ($chosen !== self::AUTO) {
            return $chosen;
        }

        return ($model['pageTransition'] ?? false) === true ? 'fade' : 'instant';
    }

    // Pre:  $model is a model; $fonts the Brand's font slugs
    // Post: returns each variable of VALUES => its CSS value, in VALUES' order (the colours apart, colours()): a number
    //       with its kind's unit, a curve or pair as it is, a font pick 'mono' as the system's monospace and a Brand font
    //       as its variable, one the Brand lacks as 'mono'
    public static function declarations(array $model, array $fonts): array
    {
        $css = [];
        foreach (self::values($model) as $key => $value) {
            [$kind, , , , $var] = self::VALUES[$key];
            if ($kind === 'colour') {
                continue;
            }
            $css[$var] = match ($kind) {
                'ms', 'px', 'em', 'vh' => $value . $kind,
                'font' => in_array($value, $fonts, true) ? "var(--fl-font-{$value})" : 'ui-monospace, monospace',
                default => (string) $value,
            };
        }

        return $css;
    }

    // Pre:  $model is a model; $drawn the colour slugs the CSS draws (BrandModel::activeColors()' keys)
    // Post: returns each colour's variable => its CSS value: an ink token's variable (it follows the Background tone the
    //       element sits on), a drawn colour's (BrandModel::colorVar()), white's or black's, in a color-mix() with
    //       transparent at its alpha; a pick the Brand does not draw takes its default's (COLOURS)
    public static function colours(array $model, array $drawn): array
    {
        $css = [];
        $values = self::values($model);
        foreach (self::COLOURS as $key => $default) {
            $css[self::VALUES[$key][4]] = self::pick((string) $values[$key], $model, $drawn) ?? (string) self::pick($default, $model, $drawn);
        }

        return $css;
    }

    // Pre:  $model is a model; $drawn the colour slugs the CSS draws; $fonts the Brand's font slugs
    // Post: returns the system's CSS: when every choice is 'auto', '' or, with the link glide off, only the :root rule
    //       turning it off (the runtime reads it, and a link to a Section then lands at once); else, in no layer (so on a node a preset gives a
    //       role, the site-wide choice wins over the preset's own utilities on the properties it styles: the role is the
    //       opt-in), a :root rule with every value's variable but the colours, a rule setting the colours on the role
    //       classes (adapting --fl-sys-paper per Background tone when paper is white over an ink token so dark and
    //       brand grounds never paint white on white), each chosen option's still rules (a Button hover's followed by
    //       BUTTON_OWN_MOVE, the side rail's by RAIL_SCROLLBAR while railScrollbar is on), then its moving rules inside
    //       @media (prefers-reduced-motion: no-preference), in CHOICES' order; then the view transition's moving rules
    //       in their own such query (the page's, no node's); without a trailing newline
    public static function css(array $model, array $drawn, array $fonts): string
    {
        $choices = self::changedChoices($model['motionSystem'] ?? null);
        $values = self::values($model);
        if ($choices === []) {
            return $values['linkGlide'] === 0 ? ":root {\n  " . self::VALUES['linkGlide'][4] . ": 0;\n}" : '';
        }
        $line = static fn (array $declarations): string => implode("\n", array_map(static fn (string $name, string $value): string => "  {$name}: {$value};", array_keys($declarations), $declarations));
        $still = [];
        $moving = [];
        $page = [];
        foreach ($choices as $key => $option) {
            [$s, $m] = self::RULES[$key][$option] ?? ['', ''];
            if ($s !== '') {
                $still[] = $s;
            }
            if ($key === 'buttonHover') {
                $still[] = self::BUTTON_OWN_MOVE;
            }
            if ($key === 'scrollIndicator' && $option === 'rail' && $values['railScrollbar'] === 1) {
                $still[] = self::RAIL_SCROLLBAR;
            }
            if ($m !== '' && $key === 'viewTransition') {
                $page[] = $m;
            } elseif ($m !== '') {
                $moving[] = $m;
            }
        }
        $colours = self::colours($model, $drawn);
        $groundPaper = $values['paper'] === self::COLOURS['paper']
            && in_array((string) $values['ink'], [...TokenSets::INK, ...TokenSets::INK_SURFACES], true);
        if ($groundPaper) {
            unset($colours['--fl-sys-paper']);
        }
        $parts = [":root {\n" . $line(self::declarations($model, $fonts)) . "\n}", self::COLOUR_HOSTS . " {\n" . $line($colours) . "\n}"];
        if ($groundPaper) {
            $parts[] = ":where(:root, .fl-ground-page, .fl-ground-tinted) { --fl-sys-paper: var(--fl-white); }\n:where(.fl-ground-dark, .fl-ground-brand) { --fl-sys-paper: var(--fl-ground-page-ink-strong); }";
        }
        array_push($parts, ...$still);
        if ($moving !== []) {
            $parts[] = self::motionQuery($moving);
        }
        if ($page !== []) {
            $parts[] = self::motionQuery($page);
        }

        return implode("\n", $parts);
    }

    // Pre:  $rules are CSS rules
    // Post: returns them inside @media (prefers-reduced-motion: no-preference), indented
    private static function motionQuery(array $rules): string
    {
        return "@media (prefers-reduced-motion: no-preference) {\n" . self::indent(implode("\n", $rules)) . "\n}";
    }

    // Pre:  none
    // Post: returns $css with every line but an empty one indented by two spaces
    private static function indent(string $css): string
    {
        return implode("\n", array_map(static fn (string $l): string => $l === '' ? '' : "  {$l}", explode("\n", $css)));
    }

    // Pre:  none
    // Post: returns the CSS variables the system writes, which no other token may write
    public static function variables(): array
    {
        return [...array_column(self::VALUES, 4), self::PACE_VARIABLE, ...self::LOCAL_VARIABLES];
    }

    // Pre:  $key is a key of VALUES and $value has its shape
    // Post: returns $value as stored: a number at its kind's decimals, an int when whole
    private static function normal(string $key, mixed $value): int|float|string
    {
        if (!is_int($value) && !is_float($value)) {
            return $value;
        }

        return floor((float) $value) === (float) $value ? (int) $value : (float) $value;
    }

    // Pre:  $value is a colour pick's shape or not; $drawn the colour slugs the CSS draws
    // Post: returns its CSS value, or null when it names no ink token, no drawn colour and neither white nor black
    private static function pick(string $value, array $model, array $drawn): ?string
    {
        if (preg_match(self::PICK, $value, $m) !== 1) {
            return null;
        }
        $slug = $m[1];
        $var = match (true) {
            in_array($slug, [...TokenSets::INK, ...TokenSets::INK_SURFACES], true) => "--fl-{$slug}",
            in_array($slug, ['white', 'black'], true) => "--fl-{$slug}",
            in_array($slug, $drawn, true) => BrandModel::colorVar($model, $slug),
            default => null,
        };
        if ($var === null) {
            return null;
        }

        return isset($m[2]) ? "color-mix(in srgb, var({$var}) {$m[2]}%, transparent)" : "var({$var})";
    }
}
