<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * P15 (docs/specs/P15-EVERY-VALUE.md): the looks a component's templates and the runtime drew themselves are its preset's
 * values, on nodes of their own. A stored preset that predates it takes those looks as values (frozen here, the
 * templates' and the runtime's on 2026-11-24), so it renders as before: each value is set where the node holds none for
 * that group at that breakpoint and state, except where the template's class won over the preset's, which the look
 * oracle's baseline showed (OVERRIDES). The toggles and options that only chose such a look are RetiredChoicesUpgrade's,
 * and the carousel's arrows, one node until then, CarouselControlsUpgrade's.
 *
 * Only the 2.19.0 migration applies it, once, as the other upgrades that write values a preset lacks
 * (UPGRADE-PATTERNS §10): a later rewrite or import of a preset that cleared one would give it back.
 *
 * @internal
 */
final class TemplateLooksUpgrade
{
    // A call to action's row: inline flex, its label and icon centred.
    private const CTA = ['containerDisplay' => 'inline', 'alignItems' => 'center'];

    // The image slots whose field also takes a video (ImageFragment 'video'): component => variant ('*': every one) =>
    // the image node, which boxes the video.
    private const VIDEO_SLOTS = ['hero' => ['*' => 'image'], 'content' => ['*' => 'image'], 'cta' => ['*' => 'image'], 'feature' => ['split' => 'image'], 'tabs' => ['*' => 'media']];

    // A block's own background: it covers the node that holds it, and its video plays in that node's stacking context.
    private const BACKGROUND = ['bgSize' => 'cover', 'bgPosition' => 'center', 'bgRepeat' => 'no-repeat', 'position' => 'relative', 'isolation' => 'isolate'];

    // A block's own background video: a layer that fills its container behind its children and lets clicks through,
    // its pause control dark and round at the bottom-right corner, and the control's icons.
    private const BG_VIDEO = [
        'bgVideo' => ['position' => 'absolute', 'insetAll' => '0', 'zIndex' => '-10', 'size' => 'full', 'objectFit' => 'cover', 'pointerEvents' => 'none'],
        'bgVideo.pause' => [
            'position' => 'absolute', 'bottom' => '3', 'right' => '3', 'zIndex' => '10', 'containerDisplay' => 'inline', 'alignItems' => 'center', 'justifyContent' => 'center',
            'imageWidth' => '10', 'imageHeight' => '10', 'borderRadius' => 'full', 'bgColor' => 'black', 'textColor' => 'white',
        ],
        'bgVideo.pauseIcon' => ['size' => '4', 'svgFill' => 'current', 'containerDisplay' => ['inPaused' => 'none']],
        'bgVideo.resumeIcon' => ['size' => '4', 'svgFill' => 'current', 'containerDisplay' => ['base' => 'none', 'inPaused' => 'block']],
    ];

    // A preset's own background image covers its node (the system bundle drew it until 2.19.0).
    private const BG_SLOT = ['bgSize' => 'cover', 'bgPosition' => 'center', 'bgRepeat' => 'no-repeat'];

    // The form fragment's sample drawing, which fills its box.
    private const FORM_SAMPLE = ['containerDisplay' => 'block', 'imageHeight' => 'auto', 'imageWidth' => 'full'];

    // A card: a column that clips its image to its corners.
    private const CARD = ['containerDisplay' => 'flex', 'flexDirection' => 'column', 'overflow' => 'hidden'];

    // A chevron: 10 × 6 px, turned while its toggle is open.
    private const CHEVRON = ['imageWidth' => '10px', 'imageHeight' => '6px', 'transition' => 'transform', 'rotate' => ['inExpanded' => '180']];
    // A marquee's pause control, laid over its strip with a focus ring of its own; its icons fill its middle half, the
    // pause icon while the strip plays and the play icon while it is paused.
    private const MARQUEE = ['position' => 'absolute', 'zIndex' => '10', 'cursor' => 'pointer', 'boxShadow' => ['focus' => '0px_0px_0px_3px_#1199ff'], 'outlineStyle' => ['focus' => 'none']];
    private const MARQUEE_ICON = ['position' => 'absolute', 'top' => '1/4', 'left' => '1/4', 'size' => '1/2', 'svgFill' => 'current'];
    private const PAUSE_ICON = self::MARQUEE_ICON + ['containerDisplay' => ['inPaused' => 'none']];
    private const PLAY_ICON = self::MARQUEE_ICON + ['containerDisplay' => ['base' => 'none', 'inPaused' => 'block']];

    // A carousel's control over its picture: it fades while pressed or disabled and has a focus ring of its own; its
    // icons fill its middle three fifths; each dot's 24 px target draws the dot's focus ring.
    private const CAROUSEL_CONTROL = ['position' => 'absolute', 'cursor' => 'pointer', 'opacity' => ['pressed' => '60', 'disabled' => '30'], 'pointerEvents' => ['disabled' => 'none'], 'boxShadow' => ['focus' => '0px_0px_0px_5px_#1199ff'], 'outlineStyle' => ['focus' => 'none']];
    private const CAROUSEL_ICON = ['position' => 'absolute', 'top' => '1/5', 'left' => '1/5', 'size' => '3/5', 'svgFill' => 'current'];
    // A carousel's viewport the visitor drags, and its track of slides, which scrolls only sideways.
    private const VIEWPORT = ['overflow' => 'hidden', 'cursor' => ['base' => 'grab', 'pressed' => 'grabbing']];
    private const TRACK = ['containerDisplay' => 'flex', 'touchAction' => 'pan-y-zoom'];
    private const CAROUSEL_DOTS = ['position' => 'absolute', 'insetX' => '0', 'containerDisplay' => 'flex', 'flexWrap' => 'wrap', 'justifyContent' => 'center'];
    private const CAROUSEL_ICONS = [
        'controls.rotationPause' => self::CAROUSEL_ICON + ['containerDisplay' => ['inPaused' => 'none']],
        'controls.rotationPlay' => self::CAROUSEL_ICON + ['containerDisplay' => ['base' => 'none', 'inPaused' => 'block']],
        'controls.prevIcon' => self::CAROUSEL_ICON,
        'controls.nextIcon' => self::CAROUSEL_ICON,
        'controls.dotButton' => ['containerDisplay' => 'grid', 'size' => '6', 'cursor' => 'pointer', 'placeItems' => 'center', 'borderRadius' => 'full', 'boxShadow' => ['focus' => '0px_0px_0px_2px_#1199ff'], 'outlineStyle' => ['focus' => 'none']],
    ];

    // component => node => the values its templates drew (filled where the node sets none)
    public const LOOKS = [
        'nav' => ['*' => [
            'nav' => ['position' => 'relative'],
            'linkList' => ['containerDisplay' => ['base' => 'none']],
            'dropdownItem' => ['position' => 'relative'],
            'dropdownHeader' => ['containerDisplay' => 'flex', 'alignItems' => 'center', 'gap' => '1.5'],
            'dropdownToggle' => ['paddingAll' => '1', 'cursor' => 'pointer'],
            'dropdown' => ['containerDisplay' => 'inline', 'alignItems' => 'center', 'gap' => '1', 'paddingY' => '2', 'cursor' => 'pointer'],
            'dropdownChevron' => self::CHEVRON,
            'dropdownPanel' => [
                'position' => 'absolute', 'top' => 'full', 'left' => '0', 'transition' => 'all', 'transitionDuration' => '200',
                'opacity' => ['closed' => '0'], 'cssVisibility' => ['closed' => 'invisible'],
            ],
            'ctaWrap' => ['containerDisplay' => ['base' => 'none', 'md' => 'flex']],
            'mobileBar' => ['containerDisplay' => ['base' => 'flex', 'md' => 'contents'], 'alignItems' => 'center', 'gap' => '3'],
            'mobileCtaWrap' => ['containerDisplay' => ['md' => 'none']],
            'mobileToggle' => [
                'containerDisplay' => ['base' => 'inline', 'md' => 'none'], 'size' => '10', 'flexShrink' => 'shrink-0', 'flexDirection' => 'column',
                'alignItems' => 'center', 'justifyContent' => 'center', 'gap' => '1.5', 'cursor' => 'pointer',
            ],
            'barTop' => ['containerDisplay' => 'block', 'transition' => 'transform', 'translateY' => ['inExpanded' => '2'], 'rotate' => ['inExpanded' => '45']],
            'barMiddle' => ['containerDisplay' => 'block', 'transition' => 'opacity', 'opacity' => ['inExpanded' => '0']],
            'barBottom' => ['containerDisplay' => 'block', 'transition' => 'transform', 'translateY' => ['inExpanded' => '-2'], 'rotate' => ['inExpanded' => '-45']],
            'mobileMenu' => ['position' => 'absolute', 'top' => 'full', 'left' => '0', 'containerDisplay' => ['closed' => 'none']],
            'mobileDropdownChevron' => self::CHEVRON,
            'mobileDropdownList' => ['containerDisplay' => ['base' => 'flex', 'closed' => 'none'], 'flexDirection' => 'column', 'paddingLeft' => '4'],
            'mobileCta' => ['containerDisplay' => 'inline'],
        ]],
        // A call to action the template drew as an inline flex row, its label and its icon centred on one line.
        'content' => ['*' => ['button' => self::CTA, 'section' => self::BACKGROUND] + self::BG_VIDEO],
        'cta' => ['*' => ['button' => self::CTA, 'card' => self::BACKGROUND] + self::BG_VIDEO],
        'hero' => ['*' => ['button' => self::CTA, 'section' => self::BACKGROUND] + self::BG_VIDEO],
        'section' => ['*' => ['section' => self::BACKGROUND] + self::BG_VIDEO],
        'hero-carousel' => ['*' => [
            'button' => self::CTA,
            'section' => ['position' => 'relative', 'overflow' => 'hidden'],
            'slides' => ['position' => 'absolute', 'insetAll' => '0'],
            'stage' => ['position' => 'relative', 'imageHeight' => 'full'],
            'viewport' => self::VIEWPORT + ['imageHeight' => 'full'],
            'track' => self::TRACK + ['imageHeight' => 'full'],
            'cell' => ['imageWidth' => 'screen', 'imageHeight' => 'screen', 'flexShrink' => 'shrink-0'],
            'overlay' => ['position' => 'absolute', 'insetAll' => '0', 'zIndex' => '5'],
            'content' => ['position' => 'relative', 'zIndex' => '10'],
            // It fills its parent, so its dots and rotation control sit inside it, over a layer of their own.
            'controls.rotation' => self::CAROUSEL_CONTROL + ['bottom' => '6', 'left' => '6', 'zIndex' => '20'],
            'controls.prev' => self::CAROUSEL_CONTROL + ['top' => '1/2', 'left' => '2.5', 'translateY' => '-1/2', 'zIndex' => '20'],
            'controls.next' => self::CAROUSEL_CONTROL + ['top' => '1/2', 'right' => '2.5', 'translateY' => '-1/2', 'zIndex' => '20'],
            'controls.dots' => self::CAROUSEL_DOTS + ['bottom' => '6', 'zIndex' => '20'],
        ] + self::CAROUSEL_ICONS],
        'carousel' => ['*' => [
            'stage' => ['position' => 'relative'],
            'viewport' => self::VIEWPORT,
            'track' => self::TRACK,
            'cell' => ['minWidth' => '0', 'flexShrink' => 'shrink-0'],
            'controls.rotation' => self::CAROUSEL_CONTROL + ['bottom' => '2.5', 'left' => '2.5', 'zIndex' => '10'],
            'controls.prev' => self::CAROUSEL_CONTROL + ['top' => '1/2', 'left' => '2.5', 'translateY' => '-1/2', 'zIndex' => '10'],
            'controls.next' => self::CAROUSEL_CONTROL + ['top' => '1/2', 'right' => '2.5', 'translateY' => '-1/2', 'zIndex' => '10'],
            'controls.dots' => self::CAROUSEL_DOTS + ['top' => 'full', 'marginTop' => '2', 'zIndex' => '10'],
        ] + self::CAROUSEL_ICONS],
        'columns' => ['*' => ['button' => self::CTA]],
        'tabs' => ['*' => [
            'button' => self::CTA, 'tab' => ['cursor' => 'pointer'], 'headerButton' => ['cursor' => 'pointer'],
            'headerIcon' => ['flexShrink' => 'shrink-0'], 'panel' => ['opacity' => ['starting' => '0']],
        ]],
        'brands' => ['scroll' => [
            'strip' => ['position' => 'relative', 'imageWidth' => 'full', 'minWidth' => '0'], 'wrapper' => ['overflow' => 'hidden'],
            'marquee.pause' => self::MARQUEE + ['insetY' => '0', 'right' => '2', 'marginY' => 'auto'], 'marquee.pauseIcon' => self::PAUSE_ICON, 'marquee.playIcon' => self::PLAY_ICON,
        ]],
        'testimonials' => [
            'scroll' => [
                'section' => ['overflow' => 'hidden'], 'rowWrapper' => ['position' => 'relative', 'overflow' => 'hidden'],
                'marquee.pause' => self::MARQUEE + ['right' => '2', 'bottom' => '2'], 'marquee.pauseIcon' => self::PAUSE_ICON, 'marquee.playIcon' => self::PLAY_ICON,
            ],
            'vertical' => [
                'section' => ['overflow' => 'hidden', 'position' => 'relative'], 'grid' => ['position' => 'relative', 'overflow' => 'hidden'],
                'marquee.pause' => self::MARQUEE + ['right' => '2', 'bottom' => '2'], 'marquee.pauseIcon' => self::PAUSE_ICON, 'marquee.playIcon' => self::PLAY_ICON,
            ],
        ],
        // A style's icon is a flex item of the button's row that keeps its size.
        'button-style' => ['*' => ['icon' => ['flexShrink' => 'shrink-0']]],
        'link-style' => ['*' => ['icon' => ['flexShrink' => 'shrink-0']]],
        'testimonials-card' => [
            'light' => ['stars' => ['containerDisplay' => 'flex', 'gap' => '1'], 'star' => ['imageWidth' => '3.5', 'imageHeight' => '3.5']],
            'gradient' => ['quoteIcon' => ['imageWidth' => '20px', 'imageHeight' => '18px', 'svgFill' => 'white', 'opacity' => '70']],
        ],
        'form' => ['*' => ['form.sample' => self::FORM_SAMPLE]],
        'footer' => [
            'form' => ['form.sample' => self::FORM_SAMPLE],
            '*' => [
                'logo' => ['containerDisplay' => 'block'], 'columnHeader' => ['containerDisplay' => 'block'],
                'socialIcon' => ['containerDisplay' => 'inline', 'overflow' => 'hidden'],
                'socialLabel' => ['cssVisibility' => 'screen-reader'], 'socialImage' => ['containerDisplay' => 'block', 'size' => 'full'],
            ],
            'default' => [
                'imagePanel' => ['position' => 'relative'],
                'image' => ['position' => 'absolute', 'insetAll' => '0', 'size' => 'full', 'objectFit' => 'cover'],
                'address' => ['fontStyle' => 'normal'],
            ],
        ],
        'feature' => [
            'grid' => ['button' => self::CTA],
            'list' => ['link' => self::CTA],
            'split' => ['checkIcon' => ['imageWidth' => '3', 'imageHeight' => '3'], 'imageCol' => ['position' => 'relative', 'overflow' => 'hidden']],
        ],
        'entries' => [
            '*' => ['item' => self::CARD, 'body' => ['flexGrow' => 'fill']],
            'cards' => ['loadMore' => self::CTA, 'button' => self::CTA],
            'portfolio' => [
                'loadMore' => self::CTA, 'button' => self::CTA, 'item' => ['position' => 'relative'],
                'meta' => ['position' => 'absolute', 'top' => '4', 'left' => '4'],
                'title' => ['position' => 'absolute', 'bottom' => '0', 'left' => '0', 'right' => '0'],
            ],
            'featured' => [
                'sectionCtaButton' => self::CTA, 'featuredButton' => self::CTA + ['alignSelf' => 'left'], 'button' => self::CTA,
                'featuredWrapper' => ['overflow' => 'hidden'], 'featuredImageCol' => ['position' => 'relative'],
            ],
        ],
        'pricing' => [
            'cards' => [
                'button' => self::CTA + ['justifyContent' => 'center'], 'featuredButton' => self::CTA + ['justifyContent' => 'center'],
                'switchButton' => ['cursor' => 'pointer'], 'excludedNote' => ['cssVisibility' => 'screen-reader'],
                'featureIcon' => ['flexShrink' => 'shrink-0'], 'excludedIcon' => ['flexShrink' => 'shrink-0'],
                'featuredFeatureIcon' => ['flexShrink' => 'shrink-0'], 'featuredExcludedIcon' => ['flexShrink' => 'shrink-0'],
            ],
            'table' => [
                'planButton' => self::CTA + ['justifyContent' => 'center'], 'featuredPlanButton' => self::CTA + ['justifyContent' => 'center'],
                'scroller' => ['position' => 'relative', 'overflowX' => 'auto', 'contain' => 'inline-size'],
                'table' => ['borderCollapse' => 'collapse'], 'caption' => ['cssVisibility' => 'screen-reader'], 'cellNote' => ['cssVisibility' => 'screen-reader'],
                'planHead' => ['verticalAlign' => 'top'], 'featuredPlanHead' => ['verticalAlign' => 'top'],
                'planCell' => ['verticalAlign' => 'top'], 'featuredPlanCell' => ['verticalAlign' => 'top'],
                'cellCheck' => ['containerDisplay' => 'inline-block'], 'cellDash' => ['containerDisplay' => 'inline-block'],
                'featuredCellCheck' => ['containerDisplay' => 'inline-block'], 'featuredCellDash' => ['containerDisplay' => 'inline-block'],
            ],
        ],
        'faqs' => ['*' => [
            'questionText' => ['marginRight' => '4'],
            'questionIcon' => ['svgFill' => 'current', 'marginLeft' => 'auto', 'flexShrink' => 'shrink-0'],
            'questionIconBar' => ['containerDisplay' => ['inExpanded' => 'none']],
            'answerWrap' => ['overflow' => 'hidden', 'cssVisibility' => ['closed' => 'invisible']],
            'answerClip' => ['minHeight' => '0', 'overflow' => 'hidden'],
        ]],
    ];

    // component => variant ('*': every variant) => node => the values the template's class set over the preset's (set
    // whatever the node holds)
    public const OVERRIDES = [
        // The open menu was flex whatever its preset's display (the template's), which now only closes it.
        'nav' => ['*' => ['mobileMenu' => ['containerDisplay' => ['base' => 'flex']]]],
        // The answer opens by its one grid row, whatever display its preset gave it (the measured max-height's place).
        'faqs' => ['*' => ['answerWrap' => ['containerDisplay' => ['base' => 'grid'], 'gridRows' => ['base' => '1fr', 'closed' => '0fr']]]],
    ];

    // Pre:  $settings is a preset settings object of $component's $variant
    // Post: returns the settings with the component's template looks as values (LOOKS, OVERRIDES), or null when the
    //       component has none
    public static function upgradeSettings(string $component, string $variant, array $settings): ?array
    {
        $nodes = is_array($settings['nodes'] ?? null) ? $settings['nodes'] : [];
        $slots = self::bgSlots($nodes);
        if (!array_key_exists($component, self::LOOKS)) {
            if ($slots === $nodes) {
                return null;
            }
            $settings['nodes'] = $slots;

            return $settings;
        }
        $nodes = $slots;
        if ($component === 'nav') {
            $nodes = self::nav($nodes);
        }
        if ($component === 'faqs') {
            $nodes = self::faqs($nodes);
        }
        if ($component === 'entries') {
            $nodes['button'] = self::entriesButton($nodes['button'] ?? []);
        }
        $slot = self::VIDEO_SLOTS[$component][$variant] ?? self::VIDEO_SLOTS[$component]['*'] ?? null;
        if ($slot !== null) {
            $nodes = self::videoSlot($nodes, $slot);
        }
        foreach ([self::LOOKS[$component]['*'] ?? [], self::LOOKS[$component][$variant] ?? []] as $looks) {
            foreach ($looks as $id => $values) {
                $nodes[$id] = NodeValues::with($nodes[$id] ?? [], $values, false);
            }
        }
        foreach ([self::OVERRIDES[$component]['*'] ?? [], self::OVERRIDES[$component][$variant] ?? []] as $overrides) {
            foreach ($overrides as $id => $values) {
                $nodes[$id] = NodeValues::with($nodes[$id] ?? [], $values, true);
            }
        }
        $settings['nodes'] = $nodes;

        return $settings;
    }

    // Pre:  $nodes are a component's node settings; $id is an image node whose field also takes a video
    // Post: returns them with the looks the image fragment drew for a video: the image node a box that places the
    //       pause control and clips the video, the video filling it at the image's own fit and position, the pause control dark and
    //       round at its bottom-right corner, and its icons, each value set where the node holds none. The video takes
    //       the box's radius, which clips its picture, so the box needs no overflow: the same node draws the slot's
    //       image or SVG, which an overflow of the box's would change (a hidden one lets a flex row shrink it, a clip
    //       holds an SVG the browser's own hidden overflow lets shrink)
    private static function videoSlot(array $nodes, string $id): array
    {
        $icon = ['size' => '4', 'svgFill' => 'current'];
        $fit = array_intersect_key(is_array($nodes[$id]['style'] ?? null) ? $nodes[$id]['style'] : [], array_flip(['objectFit', 'objectPosition']));
        $looks = [
            $id => ['position' => 'relative'],
            "{$id}.video" => ['containerDisplay' => 'block', 'size' => 'full', 'borderRadius' => 'inherit'] + $fit,
            "{$id}.video.pause" => [
                'position' => 'absolute', 'bottom' => '3', 'right' => '3', 'zIndex' => '10', 'containerDisplay' => 'inline', 'alignItems' => 'center', 'justifyContent' => 'center',
                'imageWidth' => '10', 'imageHeight' => '10', 'borderRadius' => 'full', 'bgColor' => 'black', 'textColor' => 'white',
            ],
            "{$id}.video.pauseIcon" => $icon + ['containerDisplay' => ['inPaused' => 'none']],
            "{$id}.video.resumeIcon" => $icon + ['containerDisplay' => ['base' => 'none', 'inPaused' => 'block']],
        ];
        foreach ($looks as $node => $values) {
            $nodes[$node] = NodeValues::with($nodes[$node] ?? [], $values, false);
        }

        return $nodes;
    }

    // Pre:  $nodes are a preset's node settings
    // Post: returns them with every node that holds a background image of its own (bg.image or bg.hover) covering its
    //       box with it, where it sets no size, position or repeat of its own
    private static function bgSlots(array $nodes): array
    {
        foreach ($nodes as $id => $node) {
            if (is_array($node) && (!in_array($node['bg']['image'] ?? null, [null, ''], true) || !in_array($node['bg']['hover'] ?? null, [null, ''], true))) {
                $nodes[$id] = NodeValues::with($node, self::BG_SLOT, false);
            }
        }

        return $nodes;
    }

    // Pre:  $node is an Entries card's button settings
    // Post: returns $node with the place the template gave it in its card's column, unless it sets one: stretched to the
    //       card's width when it is full width (buttonWidth full, w-full), else at the start
    private static function entriesButton(array $node): array
    {
        $width = $node['style']['buttonWidth'] ?? null;
        $full = (is_array($width) ? ($width['base'] ?? null) : $width) === 'full';

        return NodeValues::with($node, ['alignSelf' => $full ? 'stretch' : 'left'], false);
    }

    // Pre:  $nodes are a FAQs preset's
    // Post: returns $nodes without the 'invisible' of the answer panel's free classes, which the runtime took off as it
    //       opened: the panel's Closed look holds it now (LOOKS)
    private static function faqs(array $nodes): array
    {
        $extra = $nodes['answerWrap']['extra'] ?? null;
        if (is_string($extra)) {
            $kept = array_values(array_filter(preg_split('/\s+/', trim($extra)) ?: [], static fn (string $token): bool => $token !== 'invisible' && $token !== ''));
            $nodes['answerWrap']['extra'] = implode(' ', $kept);
            if ($kept === []) {
                unset($nodes['answerWrap']['extra']);
            }
        }

        return $nodes;
    }

    // Pre:  $nodes are a nav preset's
    // Post: returns $nodes with the nav's elements that became nodes holding the settings they were drawn with: the
    //       header link of a dropdown the trigger's, the hamburger's bars the look the 'mobileToggle' node gave all three,
    //       that node being the button now
    private static function nav(array $nodes): array
    {
        if (isset($nodes['dropdown']) && !isset($nodes['dropdownHeaderLink'])) {
            $nodes['dropdownHeaderLink'] = $nodes['dropdown'];
        }
        $bars = $nodes['mobileToggle'] ?? [];
        unset($nodes['mobileToggle']);
        foreach (['barTop', 'barMiddle', 'barBottom'] as $bar) {
            if ($bars !== [] && !isset($nodes[$bar])) {
                $nodes[$bar] = $bars;
            }
        }

        return $nodes;
    }
}
