<?php

namespace celo4ever\fieldslibrary\controls;

// The validated, immutable control registry: the exported shape of docs/specs/P1-CONTRACTS.md §2 plus
// lookup indexes. RegistryBuilder produces it from the source files; fromArray() loads it back from
// schemas/controls.json. The optional top-level 'display' (P4-CONTRACTS §3.1) is editor metadata: it is
// exported and validated, but left out of hash(), so display edits never restamp stored presets. Definition errors throw \UnexpectedValueException prefixed with a
// 'registry.<path>' location. A group with 'custom' also takes exact values of one kind (CUSTOM_KINDS) when
// none of its values fits a measured design: a style map stores them in canonical form and their class is
// the group's template filled with that form (docs/figma/I3B-EXACT-VALUES.md). Group names, breakpoint keys
// and state keys are never all digits: JS enumerates integer-like object keys before all others, so such a
// name would make the TS engine walk a style map in a different order from PHP. Value keys may be numeric
// because they are never style-map keys.
/** @internal */
final class Registry
{
    public const VERSION = 1;

    public const BASE = 'base';

    // The state of the component hover (docs/specs/P9-COMPONENT-HOVER.md): a node's value under it applies while
    // the pointer is on its component, whose root takes system.componentGroup.
    public const COMPONENT_HOVER = 'groupHover';

    // The component categories whose nodes may use the component hover: a section holds modules, whose own
    // component hover its group would take over, and a style preset is drawn inside other components.
    public const COMPONENT_HOVER_CATEGORIES = ['modules', 'globals'];

    // The state of the style hover (docs/specs/P13-STYLE-ICON.md): a node's value under it applies, inside a button or
    // link style, while the pointer is on the button or link the style dresses, which takes system.styleGroup: the
    // icon of «Learn more ↗» slides while the button is hovered. A named group of its own, so a module's component
    // hover or a card's item hover around the button never sets it off.
    public const STYLE_HOVER = 'styleHover';

    // The component categories whose nodes may use the style hover: a style's elements below its root.
    public const STYLE_HOVER_CATEGORIES = ['styles'];

    // The keyboard's twins of the item hover and the style hover (the motion standard: every hover look has a focus look
    // of the same care): while the item, or anything inside it, has the keyboard focus; while the button or link a style
    // dresses has the keyboard focus. Each is taken where its hover is.
    public const ITEM_FOCUS = 'itemFocus';
    public const STYLE_FOCUS = 'styleFocus';
    // An element's focus look over a picture or a video (states.php): the media ring a button or link style draws there.
    public const MEDIA_FOCUS = 'mediaFocus';

    // The keyboard's twin of a hover look on a box a visitor cannot focus, such as a FAQ's item around its question:
    // while something inside the box has the keyboard focus (states.php).
    public const FOCUS_INSIDE = 'focusInside';

    // The keyboard twins of a container's hover (KeyboardLooks): an item's hover look is its focus look too, and a style's
    // hover look its focus look. An element's own hover takes Focus, or Focus inside on a box that holds one.
    public const KEYBOARD_TWINS = [self::ITEM_HOVER => self::ITEM_FOCUS, self::STYLE_HOVER => self::STYLE_FOCUS];

    // The states a style's elements take from the button or link it dresses, on system.styleGroup.
    public const STYLE_STATES = [self::STYLE_HOVER, self::STYLE_FOCUS];

    // The state of the item hover (docs/specs/P10-ITEM-HOVER.md): a node's value under it applies while the
    // pointer is on the item around it (a manifest node marked 'item'), which takes system.itemGroup.
    public const ITEM_HOVER = 'itemHover';

    // The states of a node's container (its item, its component): a styled node may take another style preset
    // of its own while its container is hovered (stateRefs, P10), as a Dark button turns Light on its card's
    // hover; its own appearance values stay replaced by its presets in every state.
    public const CONTAINER_STATES = [self::ITEM_HOVER, self::ITEM_FOCUS, self::COMPONENT_HOVER];

    // The active look (docs/figma/J6-TABS.md): 'active' on the element the runtime marks active itself (data-active:
    // a tab, a panel, a pricing switch's pressed button), 'activeTab' inside the active tab. A tabs component may use
    // both; another only 'active', on the nodes its manifest's editor.active names
    // (ComponentDefinition::takesActiveState()).
    public const ACTIVE = 'active';
    public const TABS_STATES = [self::ACTIVE, 'activeTab'];

    // A control's own states, each for the node profiles that draw such a control: the form states
    // (docs/integrations/FORMS-PRESET-LOOK.md), the keyboard focus and the disabled look of a form control, a button or
    // a link, the invalid look of a form control; a form option's look while its own control has the keyboard focus;
    // the pressed look of a button, a link or a carousel's viewport, which the visitor drags; and a carousel dot's
    // current slide (docs/specs/CAROUSEL.md).
    public const CONTROL_STATES = [
        'focus' => ['form:control', 'button', 'link', 'tag:a', 'tag:button'],
        'optionFocus' => ['form:option'],
        'mediaFocus' => ['form:control', 'button', 'link', 'tag:a', 'tag:button'],
        'invalid' => ['form:control'],
        'disabled' => ['form:control', 'button', 'link', 'tag:a', 'tag:button'],
        'pressed' => ['button', 'link', 'tag:a', 'tag:button', 'carousel:viewport'],
        'currentSlide' => ['carousel:dot'],
    ];

    // A button or a link takes its focus and pressed looks by its element as well as by its profile: a tab, a pricing
    // switch's button or a table of contents' link is drawn with a span's or a div's groups, and is still focused and
    // pressed. A dialog takes its focus look so: a popup scrolls, and Firefox puts a scroller in the tab order.
    public const CONTROL_TAGS = ['focus' => ['a', 'button', 'dialog'], 'mediaFocus' => ['a', 'button', 'dialog'], 'pressed' => ['a', 'button']];

    // What a focus ring is drawn with. Every element a visitor can focus may draw one (WCAG 2.4.7), whatever its profile
    // or its controls list, so the manifest loader adds them to its groups.
    public const FOCUS_RING_GROUPS = ['outlineStyle', 'outlineWidth', 'outlineInset', 'outlineColor'];

    // The focus ring an element a visitor can focus starts with in a new preset, by the manifest's initial 'focusRing'
    // (the shipped presets' own, WCAG 2.4.7): an outline in the ink accent, which follows the ground and stays in forced
    // colours, where box shadows are dropped. 'inside' draws it just inside the element, for a scroller, what a scroller
    // holds and a dialog, whose edges clip it or are the screen's.
    public const FOCUS_RING = [
        'outside' => ['outlineStyle' => 'solid', 'outlineWidth' => 'medium', 'outlineInset' => 'out-medium', 'outlineColor' => 'ink-accent'],
        'inside' => ['outlineStyle' => 'solid', 'outlineWidth' => 'medium', 'outlineInset' => 'medium', 'outlineColor' => 'ink-accent'],
    ];

    // The focus ring of a control over a photo, a video or a scene (a manifest's initial 'focusRing' 'media' or
    // 'media-inside'), where no single ink holds 3:1 on every pixel: two tones 21:1 apart, so one of them holds 4.59:1
    // or more on any colour (WCAG technique C40). The outline is black, the white band a box shadow that fills its
    // offset outside, or lies just within it inside; a system's high-contrast mode drops the band and keeps the outline.
    public const MEDIA_RING = [
        'outside' => ['outlineStyle' => 'solid', 'outlineWidth' => 'medium', 'outlineInset' => 'out-medium', 'outlineColor' => 'black', 'boxShadow' => '0px_0px_0px_2px_#ffffff'],
        'inside' => ['outlineStyle' => 'solid', 'outlineWidth' => 'medium', 'outlineInset' => 'medium', 'outlineColor' => 'black', 'boxShadow' => 'inset_0px_0px_0px_4px_#ffffff'],
    ];

    // The names of the media ring's sides in a manifest's initial 'focusRing', beside FOCUS_RING's 'outside' and
    // 'inside'.
    public const MEDIA_RING_NAMES = ['media' => 'outside', 'media-inside' => 'inside'];

    // The root of each button and link style, the element a visitor focuses: it draws the Brand's ring under Focus and
    // the outside MEDIA_RING under Focus over an image (MEDIA_FOCUS), a control dressed by it sitting on the page or
    // over a picture.
    public const STYLE_ROOTS = ['button-style' => 'button', 'link-style' => 'link'];

    // A list item's place among its siblings (states.php), for the nodes the manifest marks item.
    public const POSITION_STATES = ['first', 'last', 'oddLast', 'notFirst', 'even'];

    // A list item's look while the pointer is on another item of its list: as the position states, a node the manifest
    // marks item takes it.
    public const SIBLING_HOVER = 'siblingHover';

    // Every item after the first: a styled item takes another style preset there (stateRefs), so a list's first
    // button keeps its style and the buttons after it take another (P10 § After the first).
    public const NOT_FIRST = 'notFirst';

    // The states under which a styled node may take another style preset (stateRefs): its container's hovers, and
    // its place after the first item of its list.
    public const REF_STATES = [...self::CONTAINER_STATES, self::NOT_FIRST];

    public const IN_EVEN = 'inEven';

    // The states a node takes from the item around it (P10, docs/specs/TIMELINE.md): its hover, its focus and its even
    // position; the item is a named group (group/item) where a node inside it uses one.
    public const ITEM_STATES = [self::ITEM_HOVER, self::ITEM_FOCUS, self::IN_EVEN];

    // The runtime states (states.php): the marks the front-end runtime sets, or the page as it renders (a video's loop, a
    // block's background video), on the nodes the manifest's editor.states names (ComponentDefinition::takesRuntimeState()).
    public const RUNTIME_STATES = ['expanded', 'inExpanded', 'closed', 'starting', 'paused', 'inPaused', 'scrolled', 'scrollHidden', 'ended', 'inEnded', 'current', 'loop', 'backgroundVideo'];

    // The stuck states (states.php, docs/specs/STICKY.md): the runtime's data-fl-stuck on a sticky element while it sticks,
    // which a node takes by its settings (sticks()): stuck where its own position is sticky, inStuck inside such a node.
    public const STUCK = 'stuck';
    public const IN_STUCK = 'inStuck';
    public const STICKY_STATES = [self::STUCK, self::IN_STUCK];

    // A nav once the page has scrolled (the runtime's data-fl-scrolled, on the nodes its manifest names for scrolled), and
    // what it holds: a node inside one of those takes inScrolled, so every imported header has it as the library's nav.
    public const SCROLLED = 'scrolled';
    public const IN_SCROLLED = 'inScrolled';

    // The field states: a node inside a form field (a manifest node marked 'field'), while a control of that field has
    // the focus or is invalid; the field takes system.fieldGroup.
    public const FIELD_STATES = ['fieldFocus', 'fieldInvalid'];

    // The states the keyboard focus sets (states.php: each a focus-visible or focus-within mark). A focus indicator shows
    // at once, at its full size and in its colour (the motion standard), so a focus ring's colour fades in none of them
    // (groups/border.php, outlineColor's animatesIn).
    public const FOCUS_STATES = ['focus', 'itemFocus', 'styleFocus', 'focusInside', 'fieldFocus', 'optionFocus', 'mediaFocus'];

    // The states whose look applies at once, whatever transition the node sets (the motion standard's §4 and its
    // States table): a place in a list, a video's loop and a block's background video, fixed as the page renders, and an
    // error, which never animates.
    public const AT_ONCE_STATES = ['first', 'last', 'oddLast', 'notFirst', 'even', 'inEven', 'loop', 'backgroundVideo', 'invalid', 'fieldInvalid'];

    // The timing a state's first value starts, [duration, curve] (the motion standard's §3 and its States table): a
    // hover, a press or a focus look is fast and eases out, a state change takes the base duration and eases in and
    // out, a header's scroll looks take it easing out (its Header row), an element that appears takes the slow one and
    // eases out. AT_ONCE_STATES start none.
    public const STATE_TIMING = [
        'hover' => ['fast', 'brand-out'], 'itemHover' => ['fast', 'brand-out'], 'groupHover' => ['fast', 'brand-out'], 'styleHover' => ['fast', 'brand-out'], 'siblingHover' => ['fast', 'brand-out'],
        'focus' => ['fast', 'brand-out'], 'itemFocus' => ['fast', 'brand-out'], 'styleFocus' => ['fast', 'brand-out'], 'focusInside' => ['fast', 'brand-out'], 'fieldFocus' => ['fast', 'brand-out'], 'optionFocus' => ['fast', 'brand-out'], 'mediaFocus' => ['fast', 'brand-out'], 'pressed' => ['fast', 'brand-out'],
        'active' => ['base', 'brand-in-out'], 'activeTab' => ['base', 'brand-in-out'], 'disabled' => ['base', 'brand-in-out'], 'currentSlide' => ['base', 'brand-in-out'],
        'expanded' => ['base', 'brand-in-out'], 'inExpanded' => ['base', 'brand-in-out'], 'closed' => ['base', 'brand-in-out'], 'paused' => ['base', 'brand-in-out'],
        'inPaused' => ['base', 'brand-in-out'], 'scrolled' => ['base', 'brand-out'], 'scrollHidden' => ['base', 'brand-out'], 'inScrolled' => ['base', 'brand-out'], 'stuck' => ['base', 'brand-out'],
        'inStuck' => ['base', 'brand-out'], 'ended' => ['base', 'brand-in-out'], 'inEnded' => ['base', 'brand-in-out'], 'current' => ['base', 'brand-in-out'],
        'starting' => ['slow', 'brand-out'],
    ];

    // What a value's class names for the properties the node's states change (Transition «Only what changes»): the
    // compiler writes them there, comma-separated, and leaves the class out when they are none.
    public const ANIMATED = '{animated}';

    public const WIDGETS = ['colorDots', 'alignButtons', 'textSizeList', 'focalGrid', 'toggle', 'sized', 'segmented', 'pills', 'boxModel', 'visibility', 'stroke'];

    public const BOX_DOMAINS = ['padding', 'margin', 'border', 'radius', 'inset'];

    public const BOX_SLOTS = ['top', 'right', 'bottom', 'left', 'x', 'y', 'all', 'tl', 'tr', 'br', 'bl'];

    // The slots each box-model domain takes: the spacing and border width domains sides and axes, the radius
    // corners.
    public const BOX_DOMAIN_SLOTS = [
        'padding' => ['top', 'right', 'bottom', 'left', 'x', 'y', 'all'],
        'margin' => ['top', 'right', 'bottom', 'left', 'x', 'y', 'all'],
        'border' => ['top', 'right', 'bottom', 'left', 'x', 'y', 'all'],
        'radius' => ['all', 'tl', 'tr', 'br', 'bl'],
        'inset' => ['top', 'right', 'bottom', 'left', 'x', 'y', 'all'],
    ];

    public const GROUP_KEYS = ['label', 'section', 'widget', 'responsive', 'ranges', 'states', 'appearance', 'universal', 'boxModel', 'match', 'visibleWhen', 'aliases', 'animates', 'animatesIn', 'custom', 'values'];

    // The kinds of exact value a group may take besides its values (docs/figma/I3B-EXACT-VALUES.md): the
    // unit that ends the number and whether the number may be negative.
    public const CUSTOM_KINDS = [
        'length' => ['unit' => 'px', 'signed' => false],
        'ratio' => ['unit' => '', 'signed' => false],
        'em' => ['unit' => 'em', 'signed' => true],
        // A share of the component's width (J4b, Figma's Scale constraint): the variant root is the size
        // container (system.sizeContainer).
        'cqw' => ['unit' => 'cqw', 'signed' => false],
        // A CSS gradient image, Figma's gradient fill translated exactly (docs/figma/CONTRACTS.md §4): no number
        // with a unit but GRADIENT_PATTERN, so it has no unit.
        'gradient' => ['unit' => null, 'signed' => true],
        // A CSS box shadow, Figma's drop and inner shadows translated exactly (docs/figma/CONTRACTS.md §4): no
        // number with a unit but SHADOW_PATTERN, so it has no unit.
        'shadow' => ['unit' => null, 'signed' => true],
        // A Figma stroke drawn inside the box, over its background and taking no room (P14): one width per side and
        // one colour, as Tailwind's inset-shadow-[…] takes them. No number with a unit but STROKE_PATTERN.
        'stroke' => ['unit' => null, 'signed' => true],
        // A Figma layer's opacity and a prototype's duration, translated exactly (review A7): the unit keeps an
        // exact value apart from the group's unitless steps ('15%' beside '10' and '20').
        'percent' => ['unit' => '%', 'signed' => false],
        'ms' => ['unit' => 'ms', 'signed' => false],
        // A looping animation's duration (a marquee's), long enough to read in seconds.
        's' => ['unit' => 's', 'signed' => false],
        // A move in px either way (Move X, Move Y): a Figma icon that slides on its button's hover by its own
        // distance, which a length, unsigned, cannot say.
        'offset' => ['unit' => 'px', 'signed' => true],
        // An inset either way in px or in % of the containing block (P15): Figma's constraints place a layer at a
        // distance from its parent's edge, or at a share of its size (Scale). 'unit' is the editor's input's; 'units'
        // every unit a value may end in.
        'place' => ['unit' => 'px', 'signed' => true, 'units' => ['px', '%']],
    ];

    // The syntax of a gradient value: one linear-, radial- or conic-gradient() of two stops or more, written as
    // a Tailwind arbitrary value (a space as '_'). Each stop's colour is a brand variable, that variable at an
    // alpha (color-mix() with transparent) or transparent, so a value never holds a raw colour (DESIGN-CONTRACT
    // C4). A radial gradient has its two radii, as Figma's fill gives them, or is a circle that reaches its box's
    // farthest corner (circle_at_X%_Y%), as a glow is written by hand. Angles, stop positions and the centre may
    // be negative or past 100 %; radii and alphas may not. A stop's position is a share of the gradient's line or a
    // length in px, as a texture's hard edge is (a dot 1px wide).
    private const GRADIENT_NUMBER = '-?\\d+(?:\\.\\d+)?';

    private const GRADIENT_AMOUNT = '\\d+(?:\\.\\d+)?';

    private const GRADIENT_VAR = 'var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)';

    private const GRADIENT_STOP = '(?:transparent|' . self::GRADIENT_VAR . '|color-mix\\(in_(?:srgb|oklab),' . self::GRADIENT_VAR . '_' . self::GRADIENT_AMOUNT . '%,transparent\\))_' . self::GRADIENT_NUMBER . '(?:%|px)';

    private const GRADIENT_CENTRE = '_at_' . self::GRADIENT_NUMBER . '%_' . self::GRADIENT_NUMBER . '%';

    // A linear gradient's way: an angle, or a side or a corner it runs to, which a box of any proportions keeps;
    // either may interpolate in oklab, as Tailwind's own gradients do.
    private const GRADIENT_WAY = '(?:' . self::GRADIENT_NUMBER . 'deg|to_(?:top|bottom)(?:_(?:left|right))?|to_(?:left|right))(?:_in_oklab)?';

    private const GRADIENT_LAYER = '(?:linear-gradient\\(' . self::GRADIENT_WAY
        . '|radial-gradient\\((?:' . self::GRADIENT_AMOUNT . '(?:px|%)_' . self::GRADIENT_AMOUNT . '(?:px|%)|circle)' . self::GRADIENT_CENTRE
        . '|conic-gradient\\(from_' . self::GRADIENT_NUMBER . 'deg' . self::GRADIENT_CENTRE
        . ')(?:,' . self::GRADIENT_STOP . '){2,}\\)';

    // One layer or more, the first on top, as CSS stacks background images: a Figma node's paints over each
    // other, a solid colour among them a gradient of one colour.
    public const GRADIENT_PATTERN = '^' . self::GRADIENT_LAYER . '(?:,' . self::GRADIENT_LAYER . ')*$';

    // A number of a gradient value with the delimiter before it and its unit, as canonicalCustom() rewrites it.
    private const GRADIENT_NUMBERS = '/([(,_])(-?\d+(?:\.\d+)?)(deg|%|px)/';

    // The colour of a shadow layer: a brand variable, that variable at an alpha (color-mix() with transparent), or
    // the shadow's own colour as lowercase hex, with its alpha when it is not opaque. Figma binds a colour variable
    // to an effect with the variable's alpha, so a translucent shadow (black at 10 %) is rarely bound; it is kept
    // as Figma draws it, as Tailwind's own shadows are (rgb(0 0 0 / 0.1)).
    private const SHADOW_COLOUR = '(?:#[0-9a-f]{6}(?:[0-9a-f]{2})?|' . self::GRADIENT_VAR . '|color-mix\\(in_srgb,' . self::GRADIENT_VAR . '_' . self::GRADIENT_AMOUNT . '%,transparent\\))';

    // One shadow: inset or not, its x and y offsets, blur radius and spread in px (a blur never negative), then
    // its colour, as a Tailwind arbitrary value (a space as '_').
    private const SHADOW_LAYER = '(?:inset_)?' . self::GRADIENT_NUMBER . 'px_' . self::GRADIENT_NUMBER . 'px_' . self::GRADIENT_AMOUNT . 'px_' . self::GRADIENT_NUMBER . 'px_' . self::SHADOW_COLOUR;

    // One shadow or more, the first on top, as CSS stacks box shadows.
    public const SHADOW_PATTERN = '^' . self::SHADOW_LAYER . '(?:,' . self::SHADOW_LAYER . ')*$';

    // A number of a shadow value with the delimiter before it (none for the first) and its unit.
    private const SHADOW_NUMBERS = '/(^|[(,_])(-?\d+(?:\.\d+)?)(px|%)/';

    // The colour of a stroke: a brand variable or that variable at an alpha, never a raw colour (DESIGN-CONTRACT C4: a
    // Figma stroke is bound to a colour variable).
    private const STROKE_COLOUR = '(?:' . self::GRADIENT_VAR . '|color-mix\\(in_srgb,' . self::GRADIENT_VAR . '_' . self::GRADIENT_AMOUNT . '%,transparent\\))';

    // One side of a stroke: an inset shadow without `inset` (inset-shadow-[…] adds it), its x and y offsets in px,
    // no blur and no spread, then its colour. Top is 0px_W, right -W_0px, bottom 0px_-W, left W_0px.
    private const STROKE_LAYER = self::GRADIENT_NUMBER . 'px_' . self::GRADIENT_NUMBER . 'px_0px_0px_' . self::STROKE_COLOUR;

    // One side or more. canonicalStroke() also requires one offset of each side zero, each side once and one colour.
    public const STROKE_PATTERN = '^' . self::STROKE_LAYER . '(?:,' . self::STROKE_LAYER . ')*$';

    // The groups whose values size by the component's width (J4b): a node using one makes the variant root the
    // size container (system.sizeContainer), as does an extra token in a container query unit.
    public const CONTAINER_SIZE_GROUPS = ['textScale'];

    public const CONTAINER_UNIT = '/\d(?:cqw|cqh|cqi|cqb|cqmin|cqmax)\b/';

    // The placeholder of a custom class template, replaced by the canonical value.
    public const CUSTOM_PLACEHOLDER = '{v}';

    public const CONDITION_KINDS = ['self', 'parent', 'any', 'all'];

    // A condition's value that matches a group holding any value but `none`, at any breakpoint or state: a follow-up of
    // a group whose values are tokens, such as Motion's (core/visibleWhen.ts reads it the same way).
    public const CONDITION_ANY = '*';

    public const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    private const TOP_KEYS = ['version', 'hash', 'breakpoints', 'states', 'sections', 'profiles', 'order', 'groups', 'system', 'display'];

    private const DISPLAY_KEYS = ['breakpoints', 'groups', 'values', 'sectionOverrides', 'bgSlots', 'stateSections', 'stateTriggers', 'sectionLayout'];

    private const DISPLAY_BG_SLOT_KEYS = ['section', 'state'];

    private const DISPLAY_BREAKPOINT_KEYS = ['minWidth', 'previewWidth'];

    private const SECTION_OVERRIDE_KEYS = ['profile', 'group', 'section'];

    private const ENTRY_KEYS = ['key', 'prefix', 'label'];

    private const SECTION_KEYS = ['id', 'label', 'icon'];

    private const SYSTEM_KEYS = ['bgImage', 'bgHoverImage', 'componentGroup', 'itemGroup', 'styleGroup', 'fieldGroup', 'sizeContainer'];

    private const CUSTOM_KEYS = ['kind', 'class'];

    // A value of each custom kind, for checking that a group's match accepts its custom class.
    private const CUSTOM_SAMPLES = ['length' => '1.5px', 'ratio' => '1.5', 'em' => '-0.5em', 'cqw' => '1.5cqw', 'gradient' => 'linear-gradient(90deg,transparent_0%,var(--fl-a)_100%)', 'shadow' => '0px_-4px_20px_0px_#0000001a', 'stroke' => '0px_1px_0px_0px_var(--fl-a)', 'percent' => '1.5%', 'ms' => '1.5ms', 's' => '1.5s', 'offset' => '-1.5px', 'place' => '-1.5%'];

    private const GROUP_NAME = '/^[A-Za-z][A-Za-z0-9]*$/D';

    private const ENTRY_NAME = '/^(?![0-9]+$)[A-Za-z0-9][A-Za-z0-9_-]*$/D';

    public const VALUE_KEY = '/^[^\t\n\f\r ]+$/D';

    // Letters allowed after a backslash in a `match` pattern: the escapes PCRE and JS RegExp read alike.
    private const MATCH_LETTER_ESCAPES = 'bBdDwWnrtf';

    /** @var array<string, array<string, mixed>> group name => group definition, in compile order */
    private array $groups;

    /** @var array<string, array<string, string>> group name => value key => class */
    private array $classIndex = [];

    /** @var array<string, string> style-map key => class prefix, for every bp, state and bp:state key plus 'base' */
    private array $prefixes = [];

    /** @var array<string, list<string>> group name => allowed style-map keys in canonical order */
    private array $styleKeys = [];

    private string $hash;

    // Pre:  every argument has passed fromArray()'s validation; $groups is keyed in compile order
    // Post: indexes are built and the content hash is computed (without $display)
    private function __construct(
        private readonly array $breakpoints,
        private readonly array $states,
        private readonly array $sections,
        private readonly array $profiles,
        array $groups,
        private readonly array $system,
        private readonly ?array $display = null,
    ) {
        $this->groups = $groups;

        $this->prefixes[self::BASE] = '';
        foreach ($this->nonBaseBreakpoints() as $bp) {
            $this->prefixes[$bp['key']] = $bp['prefix'];
        }
        foreach ($this->states as $state) {
            $this->prefixes[$state['key']] = $state['prefix'];
        }
        foreach ($this->nonBaseBreakpoints() as $bp) {
            foreach ($this->states as $state) {
                $this->prefixes[$bp['key'] . ':' . $state['key']] = $bp['prefix'] . $state['prefix'];
            }
        }

        foreach ($this->groups as $name => $group) {
            foreach ($group['values'] as $entry) {
                $this->classIndex[$name][$entry['value']] = $entry['class'];
            }
            $this->styleKeys[$name] = $this->computeStyleKeys($group);
        }

        $this->hash = sha1(self::canonicalJson($this->jsonShape(false, false)));
    }

    // Pre:  $data has the §2 shape (as produced by toArray() or by json_decode(controls.json, true));
    //       'hash' and 'display' are optional
    // Post: returns the validated registry; throws \UnexpectedValueException naming the offending
    //       'registry.<path>' if the shape, a cross reference or a present 'hash' is wrong
    public static function fromArray(array $data): self
    {
        $keys = array_map('strval', array_keys($data));
        $unknown = array_values(array_diff($keys, self::TOP_KEYS));
        if ($unknown !== []) {
            self::fail('registry', 'unknown keys: ' . implode(', ', $unknown));
        }
        foreach (self::TOP_KEYS as $key) {
            if ($key !== 'hash' && $key !== 'display' && !array_key_exists($key, $data)) {
                self::fail('registry', "missing key '{$key}'");
            }
        }
        if ($data['version'] !== self::VERSION) {
            self::fail('registry.version', 'expected ' . self::VERSION . ', got ' . json_encode($data['version']));
        }

        $breakpoints = self::readEntries($data['breakpoints'], 'registry.breakpoints');
        if ($breakpoints === [] || $breakpoints[0]['key'] !== self::BASE || $breakpoints[0]['prefix'] !== '') {
            self::fail('registry.breakpoints', "the first breakpoint must be key 'base' with prefix ''");
        }
        foreach (array_slice($breakpoints, 1) as $i => $bp) {
            if ($bp['key'] === self::BASE || $bp['prefix'] === '') {
                self::fail('registry.breakpoints[' . ($i + 1) . ']', "only the first breakpoint may be 'base' or have an empty prefix");
            }
        }
        $bpKeys = array_column($breakpoints, 'key');

        $states = self::readEntries($data['states'], 'registry.states');
        foreach ($states as $i => $state) {
            if ($state['key'] === self::BASE || in_array($state['key'], $bpKeys, true) || $state['prefix'] === '') {
                self::fail("registry.states[{$i}]", "key '{$state['key']}' collides with a breakpoint or has an empty prefix");
            }
        }

        $sections = self::readSections($data['sections']);
        $order = self::readOrder($data['order']);
        $groups = self::readGroups($data['groups'], $order, array_column($sections, 'id'), array_column($states, 'key'));
        foreach ($groups as $name => $group) {
            if ($group['visibleWhen'] !== null) {
                self::checkCondition($group['visibleWhen'], "registry.groups.{$name}.visibleWhen", $groups);
            }
        }
        $profiles = self::readProfiles($data['profiles'], $groups);
        $system = self::readSystem($data['system']);
        $display = array_key_exists('display', $data) && $data['display'] !== null
            ? self::readDisplay($data['display'], $groups, $bpKeys, $profiles, array_column($sections, 'id'), array_column($states, 'key'))
            : null;

        $registry = new self($breakpoints, $states, $sections, $profiles, $groups, $system, $display);

        if (array_key_exists('hash', $data) && $data['hash'] !== $registry->hash) {
            self::fail('registry.hash', 'does not match the content (content hash is ' . $registry->hash . ')');
        }

        return $registry;
    }

    // Pre:  none
    // Post: returns the §2 shape as plain PHP arrays (maps are associative arrays, possibly empty),
    //       keys in documented order, groups in compile order, including 'hash', plus 'display' when the
    //       registry carries one
    public function toArray(): array
    {
        $data = [
            'version' => self::VERSION,
            'hash' => $this->hash,
            'breakpoints' => $this->breakpoints,
            'states' => $this->states,
            'sections' => $this->sections,
            'profiles' => $this->profiles,
            'order' => $this->order(),
            'groups' => $this->groups,
            'system' => $this->system,
        ];
        if ($this->display !== null) {
            $data['display'] = $this->display;
        }

        return $data;
    }

    // Pre:  none
    // Post: returns the §2 object, including 'hash' (and 'display' when the registry carries one and
    //       $withDisplay), as a JSON value: every map is a \stdClass (so an empty map encodes as {}),
    //       every list a PHP list, keys sorted recursively
    public function toJsonValue(bool $withDisplay = true): \stdClass
    {
        return self::canonicalize($this->jsonShape(true, $withDisplay));
    }

    // Pre:  none
    // Post: returns the pretty-printed canonical JSON of the §2 object (with 'display' when the registry
    //       carries one) followed by "\n"
    public function toJson(): string
    {
        return self::canonicalJson($this->jsonShape(true, true), true) . "\n";
    }

    // Pre:  none
    // Post: returns the compact canonical JSON of the §2 object without 'display' followed by "\n" —
    //       the exact contents of schemas/controls.json
    public function toCoreJson(): string
    {
        return self::canonicalJson($this->jsonShape(true, false), false) . "\n";
    }

    // Pre:  none
    // Post: returns the compact canonical JSON of 'display' followed by "\n" —
    //       the exact contents of schemas/controls-display.json
    public function toDisplayJson(): string
    {
        return self::canonicalJson($this->display ?? [], false) . "\n";
    }

    // Pre:  none
    // Post: returns the lowercase hex sha1 of the compact canonical JSON of the §2 object without 'hash'
    //       and without 'display'
    public function hash(): string
    {
        return $this->hash;
    }

    // Pre:  none
    // Post: returns the display metadata (P4-CONTRACTS §3.1: breakpoints, groups, values,
    //       sectionOverrides, bgSlots) as plain arrays, or null when the registry was built without it
    public function display(): ?array
    {
        return $this->display;
    }

    // Pre:  none
    // Post: returns every group name in compile order
    public function order(): array
    {
        return array_map('strval', array_keys($this->groups));
    }

    // Pre:  none
    // Post: returns the group definition (the §2 group object as PHP arrays) or null if $name is unknown
    public function group(string $name): ?array
    {
        return $this->groups[$name] ?? null;
    }

    // Pre:  none
    // Post: returns the class string of $value in $group, resolving $value through the group's aliases
    //       when it is not a value key itself, and building it from the group's custom class template for a
    //       custom value; null if the group or value is unknown
    public function classFor(string $group, string $value): ?string
    {
        $canonical = $this->resolveValue($group, $value);
        if ($canonical === null) {
            return null;
        }

        return $this->classIndex[$group][$canonical]
            ?? str_replace(self::CUSTOM_PLACEHOLDER, $canonical, $this->groups[$group]['custom']['class']);
    }

    // Pre:  none
    // Post: returns $value if it is a value key of $group, the alias target if it is an alias key, else
    //       the canonical form of $value as a custom value of the group (the value key or alias target that
    //       canonical form names, if any: an enumerated value wins over a custom one with the same text);
    //       null if the group or value is unknown
    public function resolveValue(string $group, string $value): ?string
    {
        if (!isset($this->classIndex[$group])) {
            return null;
        }
        $enumerated = $this->enumeratedValue($group, $value);
        if ($enumerated !== null) {
            return $enumerated;
        }
        $kind = $this->customKind($group);
        $canonical = $kind === null ? null : self::canonicalCustom($kind, $value);

        return $canonical === null ? null : ($this->enumeratedValue($group, $canonical) ?? $canonical);
    }

    // Pre:  none
    // Post: returns the kind of exact value $group takes besides its values (a CUSTOM_KINDS key), or
    //       null when it takes none or is unknown
    public function customKind(string $group): ?string
    {
        return $this->groups[$group]['custom']['kind'] ?? null;
    }

    // Pre:  none
    // Post: returns the canonical custom value $value stands for in $group, or null when the group takes no
    //       custom value, $value does not match its kind, or $value resolves to a value of the group
    public function customValue(string $group, string $value): ?string
    {
        $resolved = $this->resolveValue($group, $value);

        return $resolved !== null && !array_key_exists($resolved, $this->classIndex[$group]) ? $resolved : null;
    }

    // Pre:  none
    // Post: returns true when $value is a custom value of $group in its canonical form, the form a style map
    //       stores
    public function isCustomValue(string $group, string $value): bool
    {
        return $this->customValue($group, $value) === $value;
    }

    // Pre:  $kind is a CUSTOM_KINDS key
    // Post: returns the pattern (in the §1.3 subset, without delimiters) of the values of that kind: a
    //       decimal number, signed for 'em', followed by the kind's unit; for 'gradient', GRADIENT_PATTERN; for
    //       'shadow', SHADOW_PATTERN; for 'stroke', STROKE_PATTERN
    public static function customPattern(string $kind): string
    {
        if (self::CUSTOM_KINDS[$kind]['unit'] === null) {
            return match ($kind) {
                'shadow' => self::SHADOW_PATTERN,
                'stroke' => self::STROKE_PATTERN,
                default => self::GRADIENT_PATTERN,
            };
        }

        $units = self::CUSTOM_KINDS[$kind]['units'] ?? null;
        $unit = $units === null ? self::CUSTOM_KINDS[$kind]['unit'] : '(?:' . implode('|', array_map(static fn (string $u): string => preg_quote($u, '/'), $units)) . ')';

        return '^' . (self::CUSTOM_KINDS[$kind]['signed'] ? '-?' : '') . '\\d+(?:\\.\\d+)?' . $unit . '$';
    }

    // Pre:  $kind is a CUSTOM_KINDS key
    // Post: returns $value in canonical form when it matches customPattern($kind): leading zeros of the whole
    //       part and trailing zeros of the fraction dropped, a fraction of zeros dropped with its point, a
    //       negative zero unsigned ('0547.50px' → '547.5px', '1.10' → '1.1', '-0.0em' → '0em'); a gradient's
    //       and a shadow's every number so ('linear-gradient(090.0deg,…_0.50%…)' → 'linear-gradient(90deg,…_0.5%…)',
    //       '-0.0px_04px_…' → '0px_4px_…'), a stroke's sides also ordered top, right, bottom, left
    //       (canonicalStroke()); null otherwise
    public static function canonicalCustom(string $kind, string $value): ?string
    {
        if (preg_match('/' . self::customPattern($kind) . '/D', $value) !== 1) {
            return null;
        }
        $unit = self::CUSTOM_KINDS[$kind]['unit'];
        if ($unit === null) {
            // Every number of the syntax follows '(', ',' or '_' (a shadow's first, the start) and ends in its
            // unit; a colour variable's name and a hex colour hold none of those delimiters before a digit, so
            // their digits are never read as a number.
            $canonical = (string) preg_replace_callback($kind === 'gradient' ? self::GRADIENT_NUMBERS : self::SHADOW_NUMBERS, static fn (array $m): string => $m[1] . self::canonicalNumber($m[2]) . $m[3], $value);

            return $kind === 'stroke' ? self::canonicalStroke($canonical) : $canonical;
        }

        foreach (self::CUSTOM_KINDS[$kind]['units'] ?? [$unit] as $suffix) {
            if ($suffix !== '' && str_ends_with($value, $suffix)) {
                return self::canonicalNumber(substr($value, 0, strlen($value) - strlen($suffix))) . $suffix;
            }
        }

        return self::canonicalNumber($value);
    }

    // Pre:  $value matches STROKE_PATTERN, its numbers canonical
    // Post: returns it with its sides ordered top, right, bottom, left; null when a side's offsets are both zero or
    //       both not, a side comes twice, or the sides differ in colour
    private static function canonicalStroke(string $value): ?string
    {
        preg_match_all('/(' . self::GRADIENT_NUMBER . ')px_(' . self::GRADIENT_NUMBER . ')px_0px_0px_(' . self::STROKE_COLOUR . ')/', $value, $layers, PREG_SET_ORDER);
        $sides = [];
        foreach ($layers as [$layer, $x, $y]) {
            if (($x === '0') === ($y === '0')) {
                return null;
            }
            $side = $x === '0' ? (str_starts_with($y, '-') ? 2 : 0) : (str_starts_with($x, '-') ? 1 : 3);
            if (isset($sides[$side])) {
                return null;
            }
            $sides[$side] = $layer;
        }
        if (count(array_unique(array_column($layers, 3))) !== 1) {
            return null;
        }
        ksort($sides);

        return implode(',', $sides);
    }

    // Pre:  $number is a decimal number, optionally negative ('-0.50', '0547')
    // Post: returns it with the leading zeros of the whole part and the trailing zeros of the fraction dropped,
    //       a fraction of zeros dropped with its point, and a negative zero unsigned
    private static function canonicalNumber(string $number): string
    {
        $negative = str_starts_with($number, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($number, '-'), 2), 2, '');
        $whole = ltrim($whole, '0');
        $fraction = rtrim($fraction, '0');
        $digits = ($whole === '' ? '0' : $whole) . ($fraction === '' ? '' : ".{$fraction}");

        return ($negative && $digits !== '0' ? '-' : '') . $digits;
    }

    // Pre:  $group is a known group
    // Post: returns $value if it is a value key of $group, the alias target if it is an alias key, else null
    private function enumeratedValue(string $group, string $value): ?string
    {
        if (array_key_exists($value, $this->classIndex[$group])) {
            return $value;
        }
        $aliases = $this->groups[$group]['aliases'];

        return array_key_exists($value, $aliases) ? $aliases[$value] : null;
    }

    // Pre:  none
    // Post: returns the style-map keys $group allows, in canonical order ('base', breakpoints, states,
    //       then bp:state bp-major), or null if the group is unknown
    public function styleKeys(string $group): ?array
    {
        return $this->styleKeys[$group] ?? null;
    }

    // Pre:  none
    // Post: returns every style-map key in canonical order: 'base', the other breakpoints, the states, then
    //       '<bp>:<state>' bp-major
    public function keyOrder(): array
    {
        return array_map('strval', array_keys($this->prefixes));
    }

    // Pre:  none
    // Post: returns the values of the focus ring a manifest's initial 'focusRing' names: FOCUS_RING's for 'outside' and
    //       'inside', MEDIA_RING's side for a MEDIA_RING_NAMES name; null for another name
    public static function focusRing(string $name): ?array
    {
        return self::FOCUS_RING[$name] ?? (isset(self::MEDIA_RING_NAMES[$name]) ? self::MEDIA_RING[self::MEDIA_RING_NAMES[$name]] : null);
    }

    // Pre:  $state is a key of CONTROL_STATES; $focusable is the node's manifest 'focusable'
    // Post: returns whether a node of profile $profile whose element is $tag takes the control state $state: by its
    //       profile, or for the focus and pressed looks by its element too (CONTROL_TAGS), and for the focus looks (Focus,
    //       Focus over an image) by its manifest's declaring it focusable (a tab panel, a scroll area the keyboard reaches
    //       by its tabindex)
    public static function takesControlState(string $state, string $profile, string $tag, bool $focusable = false): bool
    {
        return in_array($profile, self::CONTROL_STATES[$state] ?? [], true) || in_array($tag, self::CONTROL_TAGS[$state] ?? [], true)
            || (in_array($state, ['focus', self::MEDIA_FOCUS], true) && $focusable);
    }

    // Pre:  none
    // Post: returns the keys a node's stateRefs may use (P10): every key of a REF_STATES state, alone or with a
    //       breakpoint, in canonical order
    public function stateRefKeys(): array
    {
        return array_values(array_filter($this->keyOrder(), fn (string $key): bool => in_array($this->stateOf($key), self::REF_STATES, true)));
    }

    // Pre:  $state is a bare state key, or null
    // Post: returns the transition a node gets at base with its first value in $state when it sets none, group =>
    //       value: Only what changes, timed by the state's role (STATE_TIMING); [] for a state of AT_ONCE_STATES, an
    //       unknown one or null. The editor's twin is defaultTransition() in resources/editor/src/core/states.ts.
    public static function defaultTransition(?string $state): array
    {
        $timing = $state === null ? null : (self::STATE_TIMING[$state] ?? null);

        return $timing === null ? [] : ['transition' => 'auto', 'transitionDuration' => $timing[0], 'transitionEase' => $timing[1]];
    }

    // Pre:  $group is a group name; $key is a style key
    // Post: returns the CSS properties a value of $group under $key animates: its 'animates' when $key is a state that
    //       is not one of AT_ONCE_STATES and the group animates in it ('animatesIn', every state when null); [] otherwise
    public function animatedBy(string $group, string $key): array
    {
        $def = $this->groups[$group] ?? null;
        $state = $this->stateOf($key);
        if ($def === null || $state === null || in_array($state, self::AT_ONCE_STATES, true) || ($def['animatesIn'] !== null && !in_array($state, $def['animatesIn'], true))) {
            return [];
        }

        return $def['animates'] ?? [];
    }

    // Pre:  $key is a style key ('base', 'md', 'hover', 'md:groupHover')
    // Post: returns its state ('hover', 'groupHover'), or null for a breakpoint key
    public function stateOf(string $key): ?string
    {
        $state = str_contains($key, ':') ? substr($key, (int) strpos($key, ':') + 1) : $key;

        return in_array($state, array_column($this->states, 'key'), true) ? $state : null;
    }

    // Pre:  $style is a node's style map (group => value key or {style-map key => value key})
    // Post: returns whether it sets position sticky at some breakpoint, so the runtime marks the element while it sticks
    public static function sticks(array $style): bool
    {
        $position = $style['position'] ?? null;

        return in_array('sticky', is_array($position) ? array_values($position) : [$position], true);
    }

    // Pre:  $style is a node's style map (group => value key or {style-map key => value key})
    // Post: returns '<group>.<key>' for every value of $style under state $state, alone or with a breakpoint
    //       ('hover', 'md:hover'), in $style's order
    public static function stateValues(array $style, string $state): array
    {
        $out = [];
        foreach ($style as $group => $value) {
            foreach (is_array($value) ? array_keys($value) : [] as $key) {
                if ($key === $state || str_ends_with((string) $key, ":{$state}")) {
                    $out[] = "{$group}.{$key}";
                }
            }
        }

        return $out;
    }

    // Pre:  $token is one class token
    // Post: returns its variants, the segments before its utility ('md:group-hover/fl:text-white' →
    //       ['md', 'group-hover/fl']); a ':' inside [] or () belongs to the utility ('[font-size:21px]' → [])
    public static function variants(string $token): array
    {
        $segments = [];
        $depth = 0;
        $start = 0;
        for ($i = 0, $n = strlen($token); $i < $n; $i++) {
            $char = $token[$i];
            $depth += match ($char) {
                '[', '(' => 1,
                ']', ')' => -1,
                default => 0,
            };
            if ($char === ':' && $depth === 0) {
                $segments[] = substr($token, $start, $i - $start);
                $start = $i + 1;
            }
        }

        return $segments;
    }

    // Pre:  none
    // Post: returns the class prefix for a style-map key ('' for 'base', 'md:' for 'md', 'hover:' for
    //       'hover', 'md:hover:' for 'md:hover'), or null if the key names no breakpoint/state
    public function prefixFor(string $key): ?string
    {
        return $this->prefixes[$key] ?? null;
    }

    // Pre:  $key is a breakpoint key
    // Post: returns the prefix of the Tailwind variant that holds below that breakpoint ('max-md:' for 'md',
    //       the bp prefix without its colon after 'max-'), or null for 'base' or an unknown key
    public function maxPrefixFor(string $key): ?string
    {
        foreach ($this->nonBaseBreakpoints() as $bp) {
            if ($bp['key'] === $key) {
                return 'max-' . rtrim($bp['prefix'], ':') . ':';
            }
        }

        return null;
    }

    // Pre:  none
    // Post: returns the neutral value key of a range group (the one whose class is blank), or null for an
    //       unknown group or one that is not a range group
    public function neutralValue(string $group): ?string
    {
        $def = $this->groups[$group] ?? null;
        if ($def === null || !$def['ranges']) {
            return null;
        }
        foreach ($def['values'] as $entry) {
            if ($entry['class'] === '') {
                return $entry['value'];
            }
        }

        return null;
    }

    // Pre:  none
    // Post: returns the universal groups (offered on every node, whatever its profile or controls list), in
    //       registry order
    public function universalGroups(): array
    {
        return array_keys(array_filter($this->groups, static fn (array $group) => $group['universal']));
    }

    // Pre:  none
    // Post: returns the breakpoint list, 'base' first, each ['key', 'prefix', 'label']
    public function breakpoints(): array
    {
        return $this->breakpoints;
    }

    // Pre:  none
    // Post: returns the state list, each ['key', 'prefix', 'label']
    public function states(): array
    {
        return $this->states;
    }

    // Pre:  none
    // Post: returns the editor section list, each ['id', 'label', 'icon']
    public function sections(): array
    {
        return $this->sections;
    }

    // Pre:  none
    // Post: returns every profile, profile name => list of group names
    public function profiles(): array
    {
        return $this->profiles;
    }

    // Pre:  none
    // Post: returns the group list of profile $name, or null if no such profile exists
    public function profile(string $name): ?array
    {
        return $this->profiles[$name] ?? null;
    }

    // Pre:  none
    // Post: returns ['bgImage' => '<classes>', 'bgHoverImage' => '<classes>', 'componentGroup' => '<class>', 'itemGroup' => '<class>',
    //       'styleGroup' => '<class>', 'fieldGroup' => '<class>', 'sizeContainer' => '<class>']
    public function system(): array
    {
        return $this->system;
    }

    // Pre:  $value is built from null, bool, int, string, lists, associative arrays and \stdClass maps
    //       (an empty PHP array is a list; use \stdClass for a map that may be empty)
    // Post: returns $value encoded as canonical JSON: keys sorted recursively by byte order, lists in
    //       order, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE, compact unless $pretty
    public static function canonicalJson(mixed $value, bool $pretty = false): string
    {
        $flags = self::JSON_FLAGS | JSON_THROW_ON_ERROR | ($pretty ? JSON_PRETTY_PRINT : 0);

        return json_encode(self::canonicalize($value), $flags);
    }

    // Pre:  $value is as for canonicalJson()
    // Post: returns a copy in which every map (associative array or \stdClass) is a \stdClass whose
    //       keys are sorted by byte order, recursively; lists and scalars are unchanged in order and value
    public static function canonicalize(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            return self::sortedObject(get_object_vars($value));
        }
        if (is_array($value)) {
            return array_is_list($value)
                ? array_map(self::canonicalize(...), $value)
                : self::sortedObject($value);
        }

        return $value;
    }

    // Pre:  $map is a key => JSON value map
    // Post: returns a \stdClass with the same entries, keys as strings in byte order, values canonicalized
    private static function sortedObject(array $map): \stdClass
    {
        ksort($map, SORT_STRING);
        $object = new \stdClass();
        foreach ($map as $key => $item) {
            $object->{(string) $key} = self::canonicalize($item);
        }

        return $object;
    }

    // Pre:  none
    // Post: returns the §2 object as a JSON value with every map as \stdClass, unsorted; includes 'hash'
    //       only when $withHash and 'display' only when $withDisplay and the registry carries one
    private function jsonShape(bool $withHash, bool $withDisplay): \stdClass
    {
        $shape = new \stdClass();
        $shape->version = self::VERSION;
        if ($withHash) {
            $shape->hash = $this->hash;
        }
        $shape->breakpoints = array_map(static fn (array $entry) => (object) $entry, $this->breakpoints);
        $shape->states = array_map(static fn (array $entry) => (object) $entry, $this->states);
        $shape->sections = array_map(static fn (array $entry) => (object) $entry, $this->sections);
        $shape->profiles = new \stdClass();
        foreach ($this->profiles as $name => $groups) {
            $shape->profiles->{(string) $name} = $groups;
        }
        $shape->order = $this->order();
        $shape->groups = new \stdClass();
        foreach ($this->groups as $name => $group) {
            $shape->groups->{(string) $name} = self::groupJson($group);
        }
        $shape->system = (object) $this->system;
        if ($withDisplay && $this->display !== null) {
            $shape->display = self::displayJson($this->display);
        }

        return $shape;
    }

    // Pre:  $display is validated display metadata
    // Post: returns it as a JSON value: breakpoints, groups, values (per group and per value), bgSlots,
    //       stateSections and every preview as \stdClass, so empty maps encode as {}; sectionOverrides a
    //       list of \stdClass
    private static function displayJson(array $display): \stdClass
    {
        $json = new \stdClass();
        $json->breakpoints = new \stdClass();
        foreach ($display['breakpoints'] as $key => $breakpoint) {
            $json->breakpoints->{(string) $key} = (object) $breakpoint;
        }
        $json->groups = new \stdClass();
        foreach ($display['groups'] as $name => $group) {
            $json->groups->{(string) $name} = (object) $group;
        }
        $json->values = new \stdClass();
        foreach ($display['values'] as $name => $values) {
            $json->values->{(string) $name} = new \stdClass();
            foreach ($values as $key => $value) {
                if (isset($value['preview'])) {
                    $value['preview'] = (object) $value['preview'];
                }
                $json->values->{(string) $name}->{(string) $key} = (object) $value;
            }
        }
        $json->sectionOverrides = array_map(static fn (array $override) => (object) $override, $display['sectionOverrides']);
        $json->bgSlots = new \stdClass();
        foreach ($display['bgSlots'] as $slot => $entry) {
            $json->bgSlots->{(string) $slot} = (object) $entry;
        }
        $json->stateSections = new \stdClass();
        foreach ($display['stateSections'] as $state => $ids) {
            $json->stateSections->{(string) $state} = $ids;
        }
        $json->stateTriggers = new \stdClass();
        foreach ($display['stateTriggers'] as $state => $trigger) {
            $json->stateTriggers->{(string) $state} = (object) $trigger;
        }
        $json->sectionLayout = new \stdClass();
        foreach ($display['sectionLayout'] as $section => $layout) {
            $json->sectionLayout->{(string) $section} = (object) ['order' => $layout['order'], 'subheadings' => (object) $layout['subheadings']];
        }

        return $json;
    }

    // Pre:  $group is a validated group definition
    // Post: returns it as a JSON value: boxModel, visibleWhen, aliases, custom and value entries as \stdClass
    private static function groupJson(array $group): \stdClass
    {
        $json = new \stdClass();
        foreach (self::GROUP_KEYS as $key) {
            $json->{$key} = $group[$key];
        }
        $json->boxModel = $group['boxModel'] === null ? null : (object) $group['boxModel'];
        $json->visibleWhen = self::conditionJson($group['visibleWhen']);
        $json->aliases = new \stdClass();
        foreach ($group['aliases'] as $from => $to) {
            $json->aliases->{(string) $from} = $to;
        }
        $json->custom = $group['custom'] === null ? null : (object) $group['custom'];
        $json->values = array_map(static fn (array $entry) => (object) $entry, $group['values']);

        return $json;
    }

    // Pre:  $condition is null or a validated visibleWhen condition
    // Post: returns it as a JSON value with every map as \stdClass and value lists unchanged
    private static function conditionJson(?array $condition): ?\stdClass
    {
        if ($condition === null) {
            return null;
        }
        $kind = (string) array_key_first($condition);
        $body = $condition[$kind];
        $json = new \stdClass();
        if ($kind === 'any' || $kind === 'all') {
            $json->{$kind} = array_map(self::conditionJson(...), $body);
        } else {
            $json->{$kind} = new \stdClass();
            foreach ($body as $group => $values) {
                $json->{$kind}->{(string) $group} = $values;
            }
        }

        return $json;
    }

    // Pre:  none
    // Post: returns the breakpoints other than 'base', in registry order
    private function nonBaseBreakpoints(): array
    {
        return array_slice($this->breakpoints, 1);
    }

    // Pre:  $group is a validated group definition; $this->breakpoints and $this->states are set
    // Post: returns the style-map keys the group allows in canonical order
    /** @return list<string> */
    private function computeStyleKeys(array $group): array
    {
        $keys = [self::BASE];
        $bps = $group['responsive'] ? array_column($this->nonBaseBreakpoints(), 'key') : [];
        $states = array_values(array_filter(
            array_column($this->states, 'key'),
            static fn (string $state) => in_array($state, $group['states'], true),
        ));
        array_push($keys, ...$bps, ...$states);
        foreach ($bps as $bp) {
            foreach ($states as $state) {
                $keys[] = $bp . ':' . $state;
            }
        }

        return $keys;
    }

    // Pre:  $raw is the decoded breakpoints or states value
    // Post: returns it as a list of ['key', 'prefix', 'label'] string maps with unique keys matching
    //       ENTRY_NAME (never all digits) and whitespace-free prefixes; throws otherwise
    private static function readEntries(mixed $raw, string $where): array
    {
        if (!is_array($raw) || !array_is_list($raw)) {
            self::fail($where, 'must be a list');
        }
        $entries = [];
        foreach ($raw as $i => $entry) {
            $at = "{$where}[{$i}]";
            self::checkExactKeys($entry, self::ENTRY_KEYS, $at);
            foreach (self::ENTRY_KEYS as $key) {
                if (!is_string($entry[$key])) {
                    self::fail("{$at}.{$key}", 'must be a string');
                }
            }
            if (preg_match(self::ENTRY_NAME, $entry['key']) !== 1) {
                self::fail("{$at}.key", "'{$entry['key']}' is not a valid key (letters, digits, '_' and '-', starting with a letter or digit, not all digits)");
            }
            if (preg_match('/[\t\n\f\r ]/', $entry['prefix']) === 1) {
                self::fail("{$at}.prefix", 'must not contain whitespace');
            }
            if (in_array($entry['key'], array_column($entries, 'key'), true)) {
                self::fail("{$at}.key", "duplicate key '{$entry['key']}'");
            }
            $entries[] = ['key' => $entry['key'], 'prefix' => $entry['prefix'], 'label' => $entry['label']];
        }

        return $entries;
    }

    // Pre:  $raw is the decoded sections value
    // Post: returns it as a list of ['id', 'label', 'icon'] string maps with unique ids; throws otherwise
    private static function readSections(mixed $raw): array
    {
        if (!is_array($raw) || !array_is_list($raw)) {
            self::fail('registry.sections', 'must be a list');
        }
        $sections = [];
        foreach ($raw as $i => $section) {
            $at = "registry.sections[{$i}]";
            self::checkExactKeys($section, self::SECTION_KEYS, $at);
            foreach (self::SECTION_KEYS as $key) {
                if (!is_string($section[$key])) {
                    self::fail("{$at}.{$key}", 'must be a string');
                }
            }
            if ($section['id'] === '' || in_array($section['id'], array_column($sections, 'id'), true)) {
                self::fail("{$at}.id", "empty or duplicate id '{$section['id']}'");
            }
            $sections[] = ['id' => $section['id'], 'label' => $section['label'], 'icon' => $section['icon']];
        }

        return $sections;
    }

    // Pre:  $raw is the decoded order value
    // Post: returns it as a list of unique, well-formed group names; throws otherwise
    private static function readOrder(mixed $raw): array
    {
        if (!is_array($raw) || !array_is_list($raw)) {
            self::fail('registry.order', 'must be a list');
        }
        foreach ($raw as $i => $name) {
            if (!is_string($name) || preg_match(self::GROUP_NAME, $name) !== 1) {
                self::fail("registry.order[{$i}]", 'must be a group name matching ' . self::GROUP_NAME);
            }
        }
        if (count(array_unique($raw)) !== count($raw)) {
            self::fail('registry.order', 'contains duplicate group names');
        }

        return $raw;
    }

    // Pre:  $order is a validated order list; $sectionIds and $stateKeys are the registry's ids/keys
    // Post: returns the group definitions keyed in $order, aliases keyed by string; throws if the set of
    //       names differs from $order or any definition is malformed (visibleWhen is checked separately)
    private static function readGroups(mixed $raw, array $order, array $sectionIds, array $stateKeys): array
    {
        if (!is_array($raw)) {
            self::fail('registry.groups', 'must be a map');
        }
        $names = array_map('strval', array_keys($raw));
        $missing = array_values(array_diff($order, $names));
        $extra = array_values(array_diff($names, $order));
        if ($missing !== [] || $extra !== []) {
            self::fail('registry.groups', 'names differ from order (missing: ' . implode(', ', $missing) . '; not in order: ' . implode(', ', $extra) . ')');
        }

        $groups = [];
        foreach ($order as $name) {
            $groups[$name] = self::readGroup($raw[$name], "registry.groups.{$name}", $sectionIds, $stateKeys);
        }

        return $groups;
    }

    // Pre:  $sectionIds and $stateKeys are the registry's section ids and state keys
    // Post: returns the validated definition with keys in GROUP_KEYS order, aliases keyed by string and
    //       custom null or {kind, class}; throws on any malformed field (visibleWhen is only checked to be
    //       null or an array here)
    private static function readGroup(mixed $group, string $at, array $sectionIds, array $stateKeys): array
    {
        self::checkExactKeys($group, self::GROUP_KEYS, $at);

        if (!is_string($group['label'])) {
            self::fail("{$at}.label", 'must be a string');
        }
        if (!is_string($group['section']) || !in_array($group['section'], $sectionIds, true)) {
            self::fail("{$at}.section", 'unknown section ' . json_encode($group['section']));
        }
        if (!is_string($group['widget']) || !in_array($group['widget'], self::WIDGETS, true)) {
            self::fail("{$at}.widget", 'unknown widget ' . json_encode($group['widget']));
        }
        foreach (['responsive', 'ranges', 'appearance', 'universal'] as $flag) {
            if (!is_bool($group[$flag])) {
                self::fail("{$at}.{$flag}", 'must be a boolean');
            }
        }

        $states = $group['states'];
        if (!is_array($states) || !array_is_list($states) || count(array_unique($states)) !== count($states)) {
            self::fail("{$at}.states", 'must be a list of unique state keys');
        }
        foreach ($states as $state) {
            if (!is_string($state) || !in_array($state, $stateKeys, true)) {
                self::fail("{$at}.states", 'unknown state ' . json_encode($state));
            }
        }

        $boxModel = $group['boxModel'];
        if ($boxModel !== null) {
            self::checkExactKeys($boxModel, ['domain', 'slot'], "{$at}.boxModel");
            if (!in_array($boxModel['domain'], self::BOX_DOMAINS, true) || !in_array($boxModel['slot'], self::BOX_DOMAIN_SLOTS[$boxModel['domain']], true)) {
                self::fail("{$at}.boxModel", 'unknown domain/slot ' . json_encode($boxModel));
            }
            $boxModel = ['domain' => $boxModel['domain'], 'slot' => $boxModel['slot']];
        }

        if ($group['match'] !== null) {
            self::checkMatch($group['match'], "{$at}.match");
        }
        if ($group['visibleWhen'] !== null && !is_array($group['visibleWhen'])) {
            self::fail("{$at}.visibleWhen", 'must be null or a condition');
        }

        foreach (['animates' => null, 'animatesIn' => $states] as $key => $allowed) {
            $list = $group[$key];
            if ($list === null) {
                continue;
            }
            if (!is_array($list) || !array_is_list($list) || count(array_unique($list)) !== count($list)) {
                self::fail("{$at}.{$key}", 'must be null or a list of unique names');
            }
            foreach ($list as $name) {
                if (!is_string($name) || ($allowed === null ? preg_match('/^[a-z]+(?:-[a-z]+)*$/D', $name) !== 1 : !in_array($name, $allowed, true))) {
                    self::fail("{$at}.{$key}", ($allowed === null ? 'not a CSS property ' : 'not a state of the group ') . json_encode($name));
                }
            }
        }

        $values = self::readValues($group['values'], "{$at}.values", $group['ranges']);
        $aliases = self::readAliases($group['aliases'], "{$at}.aliases", array_column($values, 'value'));
        $custom = self::readCustom($group['custom'], "{$at}.custom", $group['match'], $group['ranges']);
        if ($group['ranges']) {
            if (!$group['responsive'] || $states !== [] || $boxModel !== null) {
                self::fail("{$at}.ranges", 'a range group must be responsive, with no states and no box model');
            }
            $neutral = array_filter($values, static fn (array $entry) => $entry['class'] === '');
            if (count($neutral) !== 1 || count($values) < 2) {
                self::fail("{$at}.values", 'a range group needs exactly one neutral value (blank class) and at least one other');
            }
        }

        return [
            'label' => $group['label'],
            'section' => $group['section'],
            'widget' => $group['widget'],
            'responsive' => $group['responsive'],
            'ranges' => $group['ranges'],
            'states' => $states,
            'appearance' => $group['appearance'],
            'universal' => $group['universal'],
            'boxModel' => $boxModel,
            'match' => $group['match'],
            'visibleWhen' => $group['visibleWhen'],
            'aliases' => $aliases,
            'animates' => $group['animates'],
            'animatesIn' => $group['animatesIn'],
            'custom' => $custom,
            'values' => $values,
        ];
    }

    // Pre:  none
    // Post: returns a non-empty list of ['value', 'class'(, 'label')] entries with unique, whitespace-free
    //       string value keys and non-blank classes (a blank class allowed when $ranges, for the neutral
    //       value of a range group); throws otherwise
    private static function readValues(mixed $raw, string $at, bool $ranges = false): array
    {
        if (!is_array($raw) || !array_is_list($raw) || $raw === []) {
            self::fail($at, 'must be a non-empty list');
        }
        $values = [];
        $seen = [];
        foreach ($raw as $i => $entry) {
            $where = "{$at}[{$i}]";
            if (!is_array($entry) || array_diff(array_keys($entry), ['value', 'class', 'label']) !== []
                || !array_key_exists('value', $entry) || !array_key_exists('class', $entry)) {
                self::fail($where, "must have keys 'value', 'class' and optionally 'label'");
            }
            if (!is_string($entry['value']) || preg_match(self::VALUE_KEY, $entry['value']) !== 1) {
                self::fail("{$where}.value", 'must be a non-empty string without whitespace');
            }
            if (isset($seen[$entry['value']])) {
                self::fail("{$where}.value", "duplicate value key '{$entry['value']}'");
            }
            if (!is_string($entry['class']) || (Compiler::splitTokens($entry['class']) === [] && !($ranges && $entry['class'] === ''))) {
                self::fail("{$where}.class", 'must be a non-blank string');
            }
            $seen[$entry['value']] = true;
            $value = ['value' => $entry['value'], 'class' => $entry['class']];
            if (array_key_exists('label', $entry)) {
                if (!is_string($entry['label'])) {
                    self::fail("{$where}.label", 'must be a string');
                }
                $value['label'] = $entry['label'];
            }
            $values[] = $value;
        }

        return $values;
    }

    // Pre:  $valueKeys are the group's value keys
    // Post: returns the alias map keyed by string; every target is a value key and no alias key is
    //       itself a value key; throws otherwise
    private static function readAliases(mixed $raw, string $at, array $valueKeys): array
    {
        if (!is_array($raw)) {
            self::fail($at, 'must be a map');
        }
        $aliases = [];
        foreach ($raw as $from => $to) {
            $from = (string) $from;
            if (preg_match(self::VALUE_KEY, $from) !== 1 || in_array($from, $valueKeys, true)) {
                self::fail("{$at}.{$from}", 'alias key must be a non-empty string that is not a value key');
            }
            if (!is_string($to) || !in_array($to, $valueKeys, true)) {
                self::fail("{$at}.{$from}", 'alias target ' . json_encode($to) . ' is not a value key');
            }
            $aliases[$from] = $to;
        }

        return $aliases;
    }

    // Pre:  $match is the group's validated match pattern or null; $ranges its validated ranges flag
    // Post: returns null for null, else ['kind' => a CUSTOM_KINDS key, 'class' => one whitespace-free token
    //       holding CUSTOM_PLACEHOLDER once or more (a square tile names its size twice, its width and height),
    //       which $match accepts filled with a value of the kind]; throws
    //       otherwise, and for a range group, whose values must be enumerable
    private static function readCustom(mixed $raw, string $at, ?string $match, bool $ranges): ?array
    {
        if ($raw === null) {
            return null;
        }
        self::checkExactKeys($raw, self::CUSTOM_KEYS, $at);
        if ($ranges) {
            self::fail($at, 'a range group takes no custom value');
        }
        if (!is_string($raw['kind']) || !array_key_exists($raw['kind'], self::CUSTOM_KINDS)) {
            self::fail("{$at}.kind", 'unknown kind ' . json_encode($raw['kind']) . ' (allowed: ' . implode(', ', array_keys(self::CUSTOM_KINDS)) . ')');
        }
        $class = $raw['class'];
        if (!is_string($class) || preg_match(self::VALUE_KEY, $class) !== 1 || !str_contains($class, self::CUSTOM_PLACEHOLDER)) {
            self::fail("{$at}.class", 'must be one class token holding ' . self::CUSTOM_PLACEHOLDER);
        }
        $sample = str_replace(self::CUSTOM_PLACEHOLDER, self::CUSTOM_SAMPLES[$raw['kind']], $class);
        if ($match !== null && preg_match('/' . $match . '/', $sample) !== 1) {
            self::fail("{$at}.class", "the group's match does not accept '{$sample}'");
        }

        return ['kind' => $raw['kind'], 'class' => $class];
    }

    // Pre:  $groups are the validated group definitions
    // Post: returns normally if $condition is one of the four visibleWhen forms of §1.4 with known groups
    //       and value keys; throws otherwise
    private static function checkCondition(mixed $condition, string $at, array $groups): void
    {
        if (!is_array($condition) || count($condition) !== 1
            || !in_array((string) array_key_first($condition), self::CONDITION_KINDS, true)) {
            self::fail($at, "must be a map with exactly one key of 'self', 'parent', 'any', 'all'");
        }
        $kind = (string) array_key_first($condition);
        $body = $condition[$kind];

        if ($kind === 'any' || $kind === 'all') {
            if (!is_array($body) || !array_is_list($body) || $body === []) {
                self::fail("{$at}.{$kind}", 'must be a non-empty list of conditions');
            }
            foreach ($body as $i => $inner) {
                self::checkCondition($inner, "{$at}.{$kind}[{$i}]", $groups);
            }

            return;
        }

        if (!is_array($body) || $body === []) {
            self::fail("{$at}.{$kind}", 'must be a non-empty map of group => value list');
        }
        foreach ($body as $group => $values) {
            $where = "{$at}.{$kind}.{$group}";
            if (!isset($groups[$group])) {
                self::fail($where, 'unknown group');
            }
            if (!is_array($values) || !array_is_list($values) || $values === []) {
                self::fail($where, 'must be a non-empty list of value keys or null');
            }
            $valueKeys = array_column($groups[$group]['values'], 'value');
            foreach ($values as $value) {
                if ($value !== null && $value !== self::CONDITION_ANY && (!is_string($value) || !in_array($value, $valueKeys, true))) {
                    self::fail($where, 'unknown value ' . json_encode($value));
                }
            }
        }
    }

    // Pre:  $groups are the validated group definitions
    // Post: returns the profiles as name => list of unique known group names; throws otherwise
    private static function readProfiles(mixed $raw, array $groups): array
    {
        if (!is_array($raw)) {
            self::fail('registry.profiles', 'must be a map');
        }
        $profiles = [];
        foreach ($raw as $name => $list) {
            if (!is_string($name) || $name === '') {
                self::fail('registry.profiles', 'profile names must be non-empty strings, got ' . json_encode($name));
            }
            if (!is_array($list) || !array_is_list($list) || count(array_unique($list)) !== count($list)) {
                self::fail("registry.profiles.{$name}", 'must be a list of unique group names');
            }
            foreach ($list as $group) {
                if (!is_string($group) || !isset($groups[$group])) {
                    self::fail("registry.profiles.{$name}", 'unknown group ' . json_encode($group));
                }
            }
            $profiles[$name] = $list;
        }

        return $profiles;
    }

    // Pre:  none
    // Post: returns ['bgImage' => string, 'bgHoverImage' => string, 'componentGroup' => string, 'itemGroup' => string,
    //       'styleGroup' => string, 'fieldGroup' => string, 'sizeContainer' => string]; throws
    //       otherwise
    private static function readSystem(mixed $raw): array
    {
        self::checkExactKeys($raw, self::SYSTEM_KEYS, 'registry.system');
        foreach (self::SYSTEM_KEYS as $key) {
            if (!is_string($raw[$key])) {
                self::fail("registry.system.{$key}", 'must be a string');
            }
        }

        return ['bgImage' => $raw['bgImage'], 'bgHoverImage' => $raw['bgHoverImage'], 'componentGroup' => $raw['componentGroup'], 'itemGroup' => $raw['itemGroup'], 'styleGroup' => $raw['styleGroup'], 'fieldGroup' => $raw['fieldGroup'], 'sizeContainer' => $raw['sizeContainer']];
    }

    // Pre:  $groups, $bpKeys, $profiles, $sectionIds and $stateKeys are the validated registry parts
    // Post: returns the display metadata (P4-CONTRACTS §3.1) with keys typed and maps in registry order
    //       (breakpoints, groups, then values), whatever order $raw has: breakpoints keyed by every
    //       registry breakpoint ({minWidth, previewWidth} non-negative integers, minWidth ascending, the
    //       preview width inside its own range so a tab previews only its own values); groups keyed by every
    //       registry group ({widget, label, help?, grid?, clearsDependents?, requiresBg?, custom?}, widget one of
    //       DisplayBuilder::WIDGETS, grid a list of rows of value keys or null, clearsDependents true and
    //       only on a group some group's visibleWhen tests with 'self', requiresBg true, custom exactly
    //       DisplayBuilder::customInput() of the group's custom kind and present only then); values keyed by known groups and
    //       their value keys (DisplayBuilder::VALUE_KEYS, provenance one of DisplayBuilder::PROVENANCES, px
    //       a number, preview a map of strings, the rest strings); sectionOverrides a list of {profile,
    //       group, section} naming a profile, a group of that profile and a section; bgSlots keyed by every
    //       DisplayBuilder::BG_SLOTS slot ({section, state} naming a section, and null or a state);
    //       stateSections keyed by states, each a list of unique section ids; throws otherwise
    private static function readDisplay(mixed $raw, array $groups, array $bpKeys, array $profiles, array $sectionIds, array $stateKeys): array
    {
        self::checkExactKeys($raw, self::DISPLAY_KEYS, 'registry.display');

        $breakpoints = $raw['breakpoints'];
        $given = is_array($breakpoints) ? array_map('strval', array_keys($breakpoints)) : [];
        if (!is_array($breakpoints) || array_diff($bpKeys, $given) !== [] || array_diff($given, $bpKeys) !== []) {
            self::fail('registry.display.breakpoints', 'must be keyed by every breakpoint: ' . implode(', ', $bpKeys));
        }
        $readBreakpoints = [];
        foreach ($bpKeys as $key) {
            $at = "registry.display.breakpoints.{$key}";
            self::checkExactKeys($breakpoints[$key], self::DISPLAY_BREAKPOINT_KEYS, $at);
            foreach (self::DISPLAY_BREAKPOINT_KEYS as $field) {
                if (!is_int($breakpoints[$key][$field]) || $breakpoints[$key][$field] < 0) {
                    self::fail("{$at}.{$field}", 'must be a non-negative integer');
                }
            }
            $readBreakpoints[$key] = ['minWidth' => $breakpoints[$key]['minWidth'], 'previewWidth' => $breakpoints[$key]['previewWidth']];
        }
        $ranges = array_values($readBreakpoints);
        foreach ($ranges as $i => $range) {
            $next = $ranges[$i + 1]['minWidth'] ?? null;
            if ($range['previewWidth'] < $range['minWidth'] || ($next !== null && ($range['previewWidth'] >= $next || $next <= $range['minWidth']))) {
                self::fail("registry.display.breakpoints.{$bpKeys[$i]}.previewWidth", 'must lie in the breakpoint\'s own range, from its minWidth up to the next breakpoint\'s');
            }
        }

        $rawGroups = $raw['groups'];
        if (!is_array($rawGroups) || array_diff(array_keys($groups), array_map('strval', array_keys($rawGroups))) !== [] || array_diff(array_map('strval', array_keys($rawGroups)), array_keys($groups)) !== []) {
            self::fail('registry.display.groups', 'must be keyed by every registry group');
        }
        $selfTested = [];
        foreach ($groups as $group) {
            array_push($selfTested, ...self::selfTested($group['visibleWhen']));
        }
        $readGroups = [];
        foreach ($groups as $name => $group) {
            $at = "registry.display.groups.{$name}";
            $entry = $rawGroups[$name];
            if (!is_array($entry)) {
                self::fail($at, 'must be a map');
            }
            $unknown = array_values(array_diff(array_map('strval', array_keys($entry)), DisplayBuilder::GROUP_KEYS));
            if ($unknown !== [] || !isset($entry['widget'], $entry['label'])) {
                self::fail($at, 'needs widget and label; unknown keys [' . implode(', ', $unknown) . ']');
            }
            if (!in_array($entry['widget'], DisplayBuilder::WIDGETS, true)) {
                self::fail("{$at}.widget", 'unknown widget ' . json_encode($entry['widget']));
            }
            if (!is_string($entry['label']) || $entry['label'] === '') {
                self::fail("{$at}.label", 'must be a non-empty string');
            }
            $read = ['widget' => $entry['widget'], 'label' => $entry['label']];
            if (array_key_exists('help', $entry)) {
                if (!is_string($entry['help']) || $entry['help'] === '') {
                    self::fail("{$at}.help", 'must be a non-empty string');
                }
                $read['help'] = $entry['help'];
            }
            if (array_key_exists('grid', $entry)) {
                $read['grid'] = self::readDisplayGrid($entry['grid'], array_column($group['values'], 'value'), "{$at}.grid");
            }
            if (array_key_exists('clearsDependents', $entry)) {
                if ($entry['clearsDependents'] !== true) {
                    self::fail("{$at}.clearsDependents", 'must be true when present');
                }
                if (!in_array($name, $selfTested, true)) {
                    self::fail("{$at}.clearsDependents", "no group's visibleWhen tests it with 'self'");
                }
                $read['clearsDependents'] = true;
            }
            if (array_key_exists('requiresBg', $entry)) {
                if ($entry['requiresBg'] !== true) {
                    self::fail("{$at}.requiresBg", 'must be true when present');
                }
                $read['requiresBg'] = true;
            }
            $valueKeys = array_column($group['values'], 'value');
            if (array_key_exists('fallback', $entry)) {
                if (!is_string($entry['fallback']) || !in_array($entry['fallback'], $valueKeys, true)) {
                    self::fail("{$at}.fallback", 'must be one of the group\'s value keys');
                }
                $read['fallback'] = $entry['fallback'];
            }
            if (array_key_exists('buttons', $entry)) {
                if (!is_array($entry['buttons']) || !array_is_list($entry['buttons']) || $entry['buttons'] === [] || array_diff($entry['buttons'], $valueKeys) !== []) {
                    self::fail("{$at}.buttons", 'must be a non-empty list of the group\'s value keys');
                }
                $read['buttons'] = $entry['buttons'];
            }
            if (array_key_exists('tags', $entry)) {
                if (!is_array($entry['tags']) || !array_is_list($entry['tags']) || $entry['tags'] === [] || array_filter($entry['tags'], static fn (mixed $tag): bool => !is_string($tag) || preg_match('/^[a-z][a-z0-9]*$/D', $tag) !== 1) !== []) {
                    self::fail("{$at}.tags", 'must be a non-empty list of HTML tag names');
                }
                $read['tags'] = $entry['tags'];
            }
            if (array_key_exists('crossAxis', $entry)) {
                if (!in_array($entry['crossAxis'], ['self', 'parent'], true)) {
                    self::fail("{$at}.crossAxis", "must be 'self' or 'parent'");
                }
                $read['crossAxis'] = $entry['crossAxis'];
            }
            if (array_key_exists('advanced', $entry)) {
                if ($entry['advanced'] !== true) {
                    self::fail("{$at}.advanced", 'must be true when present');
                }
                $read['advanced'] = true;
            }
            $expected = $group['custom'] === null ? null : DisplayBuilder::customInput((string) $name, $group['custom']['kind']);
            $given = $entry['custom'] ?? null;
            if (($given === null) !== ($expected === null) || ($given !== null && self::canonicalJson($given) !== self::canonicalJson($expected))) {
                self::fail("{$at}.custom", $expected === null ? 'must be absent: the group takes no custom value' : 'must be ' . self::canonicalJson($expected) . ', the input of its custom kind');
            }
            if ($expected !== null) {
                $read['custom'] = $expected;
            }
            $readGroups[$name] = $read;
        }

        $rawValues = $raw['values'];
        if (!is_array($rawValues)) {
            self::fail('registry.display.values', 'must be a map');
        }
        foreach ($rawValues as $name => $values) {
            if (!isset($groups[(string) $name])) {
                self::fail("registry.display.values.{$name}", 'unknown group');
            }
            if (!is_array($values)) {
                self::fail("registry.display.values.{$name}", 'must be a map');
            }
            $keys = array_column($groups[(string) $name]['values'], 'value');
            foreach (array_keys($values) as $key) {
                if (!in_array((string) $key, $keys, true)) {
                    self::fail("registry.display.values.{$name}.{$key}", 'unknown value');
                }
            }
        }
        $readValues = [];
        foreach ($groups as $name => $group) {
            if (!array_key_exists($name, $rawValues)) {
                continue;
            }
            $readValues[$name] = [];
            foreach (array_column($group['values'], 'value') as $key) {
                if (array_key_exists($key, $rawValues[$name])) {
                    $readValues[$name][$key] = self::readDisplayValue($rawValues[$name][$key], "registry.display.values.{$name}.{$key}");
                }
            }
        }

        $overrides = $raw['sectionOverrides'];
        if (!is_array($overrides) || !array_is_list($overrides)) {
            self::fail('registry.display.sectionOverrides', 'must be a list');
        }
        $readOverrides = [];
        foreach ($overrides as $i => $override) {
            $at = "registry.display.sectionOverrides[{$i}]";
            self::checkExactKeys($override, self::SECTION_OVERRIDE_KEYS, $at);
            if (!isset($profiles[$override['profile']])) {
                self::fail("{$at}.profile", 'unknown profile ' . json_encode($override['profile']));
            }
            if (!in_array($override['group'], $profiles[$override['profile']], true)) {
                self::fail("{$at}.group", 'not a group of profile ' . json_encode($override['profile']));
            }
            if (!in_array($override['section'], $sectionIds, true)) {
                self::fail("{$at}.section", 'unknown section ' . json_encode($override['section']));
            }
            $readOverrides[] = ['profile' => $override['profile'], 'group' => $override['group'], 'section' => $override['section']];
        }

        $slots = $raw['bgSlots'];
        $givenSlots = is_array($slots) ? array_map('strval', array_keys($slots)) : [];
        if (!is_array($slots) || array_diff(DisplayBuilder::BG_SLOTS, $givenSlots) !== [] || array_diff($givenSlots, DisplayBuilder::BG_SLOTS) !== []) {
            self::fail('registry.display.bgSlots', 'must be keyed by every background slot: ' . implode(', ', DisplayBuilder::BG_SLOTS));
        }
        $readSlots = [];
        foreach (DisplayBuilder::BG_SLOTS as $slot) {
            $at = "registry.display.bgSlots.{$slot}";
            self::checkExactKeys($slots[$slot], self::DISPLAY_BG_SLOT_KEYS, $at);
            if (!in_array($slots[$slot]['section'], $sectionIds, true)) {
                self::fail("{$at}.section", 'unknown section ' . json_encode($slots[$slot]['section']));
            }
            if ($slots[$slot]['state'] !== null && !in_array($slots[$slot]['state'], $stateKeys, true)) {
                self::fail("{$at}.state", 'must be null or a state key, got ' . json_encode($slots[$slot]['state']));
            }
            $readSlots[$slot] = ['section' => $slots[$slot]['section'], 'state' => $slots[$slot]['state']];
        }

        $stateSections = $raw['stateSections'];
        if (!is_array($stateSections) || ($stateSections !== [] && array_is_list($stateSections))) {
            self::fail('registry.display.stateSections', 'must be a map of state key => section ids');
        }
        $readStateSections = [];
        foreach ($stateKeys as $state) {
            if (!array_key_exists($state, $stateSections)) {
                continue;
            }
            $ids = $stateSections[$state];
            if (!is_array($ids) || !array_is_list($ids) || count(array_unique($ids)) !== count($ids)) {
                self::fail("registry.display.stateSections.{$state}", 'must be a list of unique section ids');
            }
            foreach ($ids as $id) {
                if (!in_array($id, $sectionIds, true)) {
                    self::fail("registry.display.stateSections.{$state}", 'unknown section ' . json_encode($id));
                }
            }
            $readStateSections[$state] = $ids;
        }
        foreach (array_keys($stateSections) as $state) {
            if (!in_array((string) $state, $stateKeys, true)) {
                self::fail('registry.display.stateSections', 'unknown state ' . json_encode($state));
            }
        }

        $triggers = $raw['stateTriggers'];
        if (!is_array($triggers) || ($triggers !== [] && array_is_list($triggers))) {
            self::fail('registry.display.stateTriggers', 'must be a map of state key => {tab, label}');
        }
        foreach (array_keys($triggers) as $state) {
            if (!in_array((string) $state, $stateKeys, true)) {
                self::fail('registry.display.stateTriggers', 'unknown state ' . json_encode($state));
            }
        }
        $readTriggers = [];
        foreach (array_intersect($stateKeys, array_map('strval', array_keys($triggers))) as $state) {
            $trigger = $triggers[$state];
            $at = "registry.display.stateTriggers.{$state}";
            self::checkExactKeys($trigger, ['tab', 'label'], $at);
            if (!is_string($trigger['tab']) || !in_array($trigger['tab'], $stateKeys, true)) {
                self::fail("{$at}.tab", 'must be a state key');
            }
            if (!is_string($trigger['label']) || trim($trigger['label']) === '') {
                self::fail("{$at}.label", 'must be a non-empty string');
            }
            $readTriggers[(string) $state] = ['tab' => $trigger['tab'], 'label' => $trigger['label']];
        }
        foreach ($readTriggers as $state => $trigger) {
            if (($readTriggers[$trigger['tab']]['tab'] ?? $trigger['tab']) !== $trigger['tab']) {
                self::fail("registry.display.stateTriggers.{$state}.tab", "'{$trigger['tab']}' is not a tab: it shares another state's");
            }
        }

        return ['breakpoints' => $readBreakpoints, 'groups' => $readGroups, 'values' => $readValues, 'sectionOverrides' => $readOverrides, 'bgSlots' => $readSlots, 'stateSections' => $readStateSections, 'stateTriggers' => $readTriggers, 'sectionLayout' => self::readSectionLayout($raw['sectionLayout'], $groups, $readGroups, $sectionIds)];
    }

    // Pre:  $groups are the validated groups; $displayGroups the read display groups; $sectionIds the registry's sections
    // Post: returns display.sectionLayout read, in the registry's section order: section id => {order, subheadings}, where
    //       order lists every group the
    //       registry places in the section but its advanced ones, each once, and subheadings maps a group of order to a
    //       non-empty heading; fails on anything else, so a new group cannot fall under another run's heading unseen
    private static function readSectionLayout(mixed $raw, array $groups, array $displayGroups, array $sectionIds): array
    {
        if (!is_array($raw) || ($raw !== [] && array_is_list($raw))) {
            self::fail('registry.display.sectionLayout', 'must be a map of section id => {order, subheadings}');
        }
        foreach (array_keys($raw) as $section) {
            if (!in_array((string) $section, $sectionIds, true)) {
                self::fail("registry.display.sectionLayout.{$section}", 'unknown section');
            }
        }
        // In the registry's section order, so the layout reads the same from the sources and from its sorted JSON.
        $read = [];
        foreach (array_intersect($sectionIds, array_map('strval', array_keys($raw))) as $section) {
            $layout = $raw[$section];
            $at = "registry.display.sectionLayout.{$section}";
            self::checkExactKeys($layout, ['order', 'subheadings'], $at);
            $native = array_keys(array_filter($groups, static fn (array $group, string $name): bool => $group['section'] === (string) $section && ($displayGroups[$name]['advanced'] ?? false) !== true, ARRAY_FILTER_USE_BOTH));
            $order = $layout['order'];
            if (!is_array($order) || !array_is_list($order) || count(array_unique($order)) !== count($order)) {
                self::fail("{$at}.order", 'must be a list of unique group names');
            }
            if (array_diff($native, $order) !== [] || array_diff($order, $native) !== []) {
                self::fail("{$at}.order", 'must list every group of the section but its advanced ones: missing ' . json_encode(array_values(array_diff($native, $order))) . ', not its own ' . json_encode(array_values(array_diff($order, $native))));
            }
            $subheadings = $layout['subheadings'];
            if (!is_array($subheadings) || ($subheadings !== [] && array_is_list($subheadings))) {
                self::fail("{$at}.subheadings", 'must be a map of group => heading');
            }
            foreach ($subheadings as $group => $heading) {
                if (!in_array((string) $group, $order, true) || !is_string($heading) || trim($heading) === '') {
                    self::fail("{$at}.subheadings.{$group}", 'must map a group of the order to a non-empty heading');
                }
            }
            // The headings in the order's order, so the sorted JSON reads back the same.
            $heads = [];
            foreach ($order as $group) {
                if (array_key_exists($group, $subheadings)) {
                    $heads[$group] = $subheadings[$group];
                }
            }
            $read[(string) $section] = ['order' => $order, 'subheadings' => $heads];
        }

        return $read;
    }

    // Pre:  $condition is null or a validated visibleWhen condition
    // Post: returns the groups its 'self' conditions test, recursively through 'any' and 'all' (with repeats)
    private static function selfTested(?array $condition): array
    {
        if ($condition === null || array_key_exists('parent', $condition)) {
            return [];
        }
        if (array_key_exists('self', $condition)) {
            return array_map('strval', array_keys($condition['self']));
        }
        $tested = [];
        foreach ($condition['any'] ?? $condition['all'] as $inner) {
            array_push($tested, ...self::selfTested($inner));
        }

        return $tested;
    }

    // Pre:  $valueKeys are the group's value keys
    // Post: returns $raw as a non-empty list of non-empty rows whose cells are null or distinct value
    //       keys; throws otherwise
    private static function readDisplayGrid(mixed $raw, array $valueKeys, string $at): array
    {
        if (!is_array($raw) || !array_is_list($raw) || $raw === []) {
            self::fail($at, 'must be a non-empty list of rows');
        }
        $seen = [];
        foreach ($raw as $r => $row) {
            if (!is_array($row) || !array_is_list($row) || $row === []) {
                self::fail("{$at}[{$r}]", 'must be a non-empty list of cells');
            }
            foreach ($row as $c => $cell) {
                if ($cell !== null && (!is_string($cell) || !in_array($cell, $valueKeys, true) || isset($seen[$cell]))) {
                    self::fail("{$at}[{$r}][{$c}]", 'must be null or a distinct value key');
                }
                if ($cell !== null) {
                    $seen[$cell] = true;
                }
            }
        }

        return $raw;
    }

    // Pre:  none
    // Post: returns $raw as a display value map, keys in DisplayBuilder::VALUE_KEYS order and preview
    //       properties sorted; throws for an unknown key or a mistyped field
    private static function readDisplayValue(mixed $raw, string $at): array
    {
        if (!is_array($raw) || ($raw !== [] && array_is_list($raw))) {
            self::fail($at, 'must be a map');
        }
        $unknown = array_values(array_diff(array_map('strval', array_keys($raw)), DisplayBuilder::VALUE_KEYS));
        if ($unknown !== []) {
            self::fail($at, 'unknown keys [' . implode(', ', $unknown) . ']');
        }
        foreach (['label', 'icon', 'swatch', 'var', 'group', 'breakpoint'] as $field) {
            if (array_key_exists($field, $raw) && (!is_string($raw[$field]) || $raw[$field] === '')) {
                self::fail("{$at}.{$field}", 'must be a non-empty string');
            }
        }
        if (array_key_exists('px', $raw) && (!(is_int($raw['px']) || is_float($raw['px'])) || $raw['px'] < 0)) {
            self::fail("{$at}.px", 'must be a non-negative number');
        }
        if (array_key_exists('provenance', $raw) && !in_array($raw['provenance'], DisplayBuilder::PROVENANCES, true)) {
            self::fail("{$at}.provenance", 'unknown provenance ' . json_encode($raw['provenance']));
        }
        if (array_key_exists('preview', $raw)) {
            if (!is_array($raw['preview']) || $raw['preview'] === [] || array_is_list($raw['preview'])) {
                self::fail("{$at}.preview", 'must be a non-empty map of CSS property => value');
            }
            foreach ($raw['preview'] as $property => $value) {
                if (!is_string($property) || preg_match('/^[a-z][a-zA-Z]*$/D', $property) !== 1 || !is_string($value) || $value === '') {
                    self::fail("{$at}.preview", 'must map camelCase CSS properties to non-empty strings');
                }
            }
        }
        $value = [];
        foreach (DisplayBuilder::VALUE_KEYS as $field) {
            if (array_key_exists($field, $raw)) {
                $value[$field] = $raw[$field];
            }
        }
        if (isset($value['preview'])) {
            ksort($value['preview'], SORT_STRING);
        }

        return $value;
    }

    // Pre:  none
    // Post: returns normally if $pattern is printable ASCII, compiles as PCRE inside /…/ and passes
    //       matchSubsetError(); throws naming the first offending construct otherwise
    private static function checkMatch(mixed $pattern, string $at): void
    {
        if (!is_string($pattern) || $pattern === '') {
            self::fail($at, 'must be null or a non-empty string');
        }
        if (preg_match('/[^\x20-\x7E]/', $pattern, $found, PREG_OFFSET_CAPTURE) === 1) {
            self::fail($at, "must be printable ASCII (PCRE reads bytes where JS reads UTF-16 units); found byte 0x" . bin2hex($found[0][0]) . " at offset {$found[0][1]}");
        }
        $warning = null;
        set_error_handler(static function (int $level, string $message) use (&$warning): bool {
            $warning = $message;

            return true;
        });
        try {
            $compiled = preg_match('/' . $pattern . '/', '');
        } finally {
            restore_error_handler();
        }
        if ($compiled === false) {
            self::fail($at, 'does not compile as /' . $pattern . '/: ' . ($warning ?? preg_last_error_msg()));
        }
        $error = self::matchSubsetError($pattern);
        if ($error !== null) {
            self::fail($at, $error);
        }
    }

    // Pre:  $pattern is printable ASCII and compiles as PCRE inside /…/
    // Post: returns null if $pattern stays inside the subset PCRE and a flagless JS RegExp read alike (§1.3);
    //       otherwise a message naming the first construct outside it and its offset: an escape other than
    //       MATCH_LETTER_ESCAPES or punctuation, '(?' other than '(?:' '(?=' '(?!', '(*', a possessive
    //       quantifier, a '{' that does not open a strict {n} {n,} {n,m} quantifier, an unescaped '}', a
    //       POSIX bracket expression, or a ']' first in a character class
    private static function matchSubsetError(string $pattern): ?string
    {
        $length = strlen($pattern);
        $inClass = false;
        for ($i = 0; $i < $length; $i++) {
            $char = $pattern[$i];
            $next = $pattern[$i + 1] ?? '';

            if ($char === '\\') {
                if (ctype_alnum($next) && !str_contains(self::MATCH_LETTER_ESCAPES, $next)) {
                    return "uses the escape '\\{$next}' at offset {$i}, which PCRE and JS read differently";
                }
                $i++;
                continue;
            }

            if ($inClass) {
                if ($char === ']') {
                    $inClass = false;
                } elseif ($char === '[' && in_array($next, [':', '.', '='], true)) {
                    return "uses a POSIX bracket expression '[{$next}' at offset {$i}";
                }
                continue;
            }

            switch ($char) {
                case '[':
                    $first = $next === '^' ? $i + 2 : $i + 1;
                    if (($pattern[$first] ?? '') === ']') {
                        return "starts a character class with an unescaped ']' at offset {$first}";
                    }
                    $inClass = true;
                    $i = $first - 1;
                    break;

                case '(':
                    if ($next === '*') {
                        return "uses a '(*' verb at offset {$i}";
                    }
                    if ($next === '?') {
                        $kind = $pattern[$i + 2] ?? '';
                        if (!in_array($kind, [':', '=', '!'], true)) {
                            return 'uses ' . self::groupConstructName($kind, $pattern[$i + 3] ?? '') . " at offset {$i}";
                        }
                        $i += 2;
                    }
                    break;

                case '*':
                case '+':
                case '?':
                    $end = self::quantifierEnd($pattern, $i + 1);
                    if ($end === null) {
                        return "uses a possessive quantifier '{$char}+' at offset {$i}";
                    }
                    $i = $end - 1;
                    break;

                case '{':
                    if (preg_match('/\G\{[0-9]+(?:,[0-9]*)?\}/', $pattern, $quantifier, 0, $i) !== 1) {
                        return "uses an unescaped '{' at offset {$i} that does not open a {n}, {n,} or {n,m} quantifier (escape a literal brace)";
                    }
                    $end = self::quantifierEnd($pattern, $i + strlen($quantifier[0]));
                    if ($end === null) {
                        return "uses a possessive quantifier '{$quantifier[0]}+' at offset {$i}";
                    }
                    $i = $end - 1;
                    break;

                case '}':
                    return "uses an unescaped '}' at offset {$i} (escape a literal brace)";
            }
        }

        return null;
    }

    // Pre:  $offset is the offset just past a quantifier ('*', '+', '?' or '{…}') in $pattern
    // Post: returns null if a '+' at $offset makes the quantifier possessive; otherwise the offset past the
    //       quantifier, including a lazy '?' at $offset
    private static function quantifierEnd(string $pattern, int $offset): ?int
    {
        $suffix = $pattern[$offset] ?? '';
        if ($suffix === '+') {
            return null;
        }

        return $suffix === '?' ? $offset + 1 : $offset;
    }

    // Pre:  $kind is the character after '(?' in a match pattern and is not ':', '=' or '!'; $after follows it
    // Post: returns a short description of that '(?' construct for an error message
    private static function groupConstructName(string $kind, string $after): string
    {
        return match (true) {
            $kind === '>' => "an atomic group '(?>'",
            $kind === '<' && ($after === '=' || $after === '!') => "a lookbehind '(?<{$after}'",
            $kind === '<' || $kind === "'" || $kind === 'P' => "a named group or reference '(?{$kind}'",
            ctype_alpha($kind) || $kind === '-' || $kind === '^' => "inline flags '(?{$kind}'",
            default => "the PCRE-only construct '(?{$kind}'",
        };
    }

    // Pre:  none
    // Post: returns normally if $value is an array whose keys are exactly $keys (any order); throws otherwise
    private static function checkExactKeys(mixed $value, array $keys, string $at): void
    {
        if (!is_array($value)) {
            self::fail($at, 'must be a map with keys ' . implode(', ', $keys));
        }
        $actual = array_map('strval', array_keys($value));
        $unknown = array_values(array_diff($actual, $keys));
        $missing = array_values(array_diff($keys, $actual));
        if ($unknown !== [] || $missing !== []) {
            self::fail($at, 'unknown keys [' . implode(', ', $unknown) . '], missing keys [' . implode(', ', $missing) . ']');
        }
    }

    // Pre:  none
    // Post: always throws \UnexpectedValueException with message "<$where>: <$message>"
    private static function fail(string $where, string $message): never
    {
        throw new \UnexpectedValueException("{$where}: {$message}");
    }
}
