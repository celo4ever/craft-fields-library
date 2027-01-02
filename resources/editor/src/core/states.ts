/**
 * The states of a node's container (docs/specs/P9-COMPONENT-HOVER.md, docs/specs/P10-ITEM-HOVER.md, docs/specs/P13-STYLE-ICON.md),
 * mirroring PHP `Registry::COMPONENT_HOVER`, `Registry::ITEM_HOVER`, `Registry::STYLE_HOVER` and `Registry::CONTAINER_STATES`: a style preset gives a
 * node its look and its own hover, so the node's appearance values under its item's or its component's hover
 * stay the node's.
 */

/** The state key of the component hover (`Registry::COMPONENT_HOVER`). */
export const COMPONENT_HOVER = 'groupHover';

/** The state key of the item hover (`Registry::ITEM_HOVER`). */
export const ITEM_HOVER = 'itemHover';

/** A list item's place among its siblings (PHP `Registry::POSITION_STATES`): the nodes the manifest marks `item` take them. */
export const POSITION_STATES: ReadonlyArray<string> = Object.freeze(['first', 'last', 'oddLast', 'notFirst', 'even']);

/** A list item's look while the pointer is on another item of its list (`Registry::SIBLING_HOVER`): as the position states, the nodes the manifest marks `item` take it. */
export const SIBLING_HOVER = 'siblingHover';

/** Every item after the first (`Registry::NOT_FIRST`): a styled item takes another style preset there (stateRefs). */
export const NOT_FIRST = 'notFirst';

/** The state key of the look of a node inside an even item (`Registry::IN_EVEN`, docs/specs/TIMELINE.md). */
export const IN_EVEN = 'inEven';

/** The state key of the item focus (`Registry::ITEM_FOCUS`), the item hover's keyboard twin: the item, or anything in it, has the keyboard focus. */
export const ITEM_FOCUS = 'itemFocus';

/** The states a node takes from the item around it (`Registry::ITEM_STATES`): its hover, its focus and its even position. */
export const ITEM_STATES: ReadonlyArray<string> = Object.freeze([ITEM_HOVER, ITEM_FOCUS, IN_EVEN]);

/** The state key of the style hover (`Registry::STYLE_HOVER`, P13): inside a button or link style, the button's hover. */
export const STYLE_HOVER = 'styleHover';

/** The state key of the style focus (`Registry::STYLE_FOCUS`), the style hover's keyboard twin: the button's keyboard focus. */
export const STYLE_FOCUS = 'styleFocus';

/**
 * The state key of Focus over an image (`Registry::MEDIA_FOCUS`): a control's keyboard focus while an element around it
 * draws a picture or a video under it (`data-fl-media`), where a style draws the media ring.
 */
export const MEDIA_FOCUS = 'mediaFocus';

/** The states a style's elements take from the button or link it dresses (`Registry::STYLE_STATES`). */
export const STYLE_STATES: ReadonlyArray<string> = Object.freeze([STYLE_HOVER, STYLE_FOCUS]);

/**
 * The state key of Focus inside (`Registry::FOCUS_INSIDE`), the hover's keyboard twin on a box that takes no focus
 * itself and holds an element that does: something inside it has the keyboard focus.
 */
export const FOCUS_INSIDE = 'focusInside';

/** The states whose appearance values a styled node keeps (`Registry::CONTAINER_STATES`). */
export const CONTAINER_STATES: ReadonlyArray<string> = Object.freeze([ITEM_HOVER, ITEM_FOCUS, COMPONENT_HOVER]);

/**
 * The states whose look applies at once, whatever the node's transition (`Registry::AT_ONCE_STATES`): a place in a
 * list, a video's loop and a block's background video, fixed as the page renders, and an error, which never animates.
 */
export const AT_ONCE_STATES: ReadonlyArray<string> = Object.freeze(['first', 'last', 'oddLast', 'notFirst', 'even', 'inEven', 'loop', 'backgroundVideo', 'invalid', 'fieldInvalid']);

/**
 * The timing a state's first value starts, [duration, curve] (`Registry::STATE_TIMING`, the motion standard's §3 and
 * its States table): a hover, a press or a focus look is fast and eases out, a state change takes the base duration and
 * eases in and out, a header's scroll looks take it easing out (its Header row), an element that appears takes the
 * slow one and eases out. AT_ONCE_STATES start none.
 */
export const STATE_TIMING: Readonly<Record<string, readonly [string, string]>> = Object.freeze({
  hover: ['fast', 'brand-out'], itemHover: ['fast', 'brand-out'], groupHover: ['fast', 'brand-out'], styleHover: ['fast', 'brand-out'], siblingHover: ['fast', 'brand-out'],
  focus: ['fast', 'brand-out'], itemFocus: ['fast', 'brand-out'], styleFocus: ['fast', 'brand-out'], focusInside: ['fast', 'brand-out'], fieldFocus: ['fast', 'brand-out'], optionFocus: ['fast', 'brand-out'], mediaFocus: ['fast', 'brand-out'],
  pressed: ['fast', 'brand-out'],
  active: ['base', 'brand-in-out'], activeTab: ['base', 'brand-in-out'], disabled: ['base', 'brand-in-out'], currentSlide: ['base', 'brand-in-out'],
  expanded: ['base', 'brand-in-out'], inExpanded: ['base', 'brand-in-out'], closed: ['base', 'brand-in-out'], paused: ['base', 'brand-in-out'],
  inPaused: ['base', 'brand-in-out'], scrolled: ['base', 'brand-out'], scrollHidden: ['base', 'brand-out'], inScrolled: ['base', 'brand-out'],
  stuck: ['base', 'brand-out'],
  inStuck: ['base', 'brand-out'], ended: ['base', 'brand-in-out'], inEnded: ['base', 'brand-in-out'], current: ['base', 'brand-in-out'],
  starting: ['slow', 'brand-out'],
});

/**
 * @pre none.
 * @post Returns the transition a node gets at base with its first value in state when it sets none
 *       (`Registry::defaultTransition()`): Only what changes, timed by the state's role (STATE_TIMING); none for a
 *       state of AT_ONCE_STATES or an unknown one.
 */
export function defaultTransition(state: string | null): ReadonlyArray<{ readonly group: string; readonly value: string }> {
  const timing = state === null ? undefined : STATE_TIMING[state];
  return timing === undefined ? [] : [
    { group: 'transition', value: 'auto' },
    { group: 'transitionDuration', value: timing[0] },
    { group: 'transitionEase', value: timing[1] },
  ];
}

/** What a value's class names for the properties the node's states change (`Registry::ANIMATED`). */
export const ANIMATED = '{animated}';

/** The states under which a styled node may take another style preset, stateRefs (`Registry::REF_STATES`). */
export const REF_STATES: ReadonlyArray<string> = Object.freeze([...CONTAINER_STATES, NOT_FIRST]);
