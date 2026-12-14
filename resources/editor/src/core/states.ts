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
export const POSITION_STATES: ReadonlyArray<string> = Object.freeze(['first', 'last', 'notFirst', 'even']);

/** Every item after the first (`Registry::NOT_FIRST`): a styled item takes another style preset there (stateRefs). */
export const NOT_FIRST = 'notFirst';

/** The state key of the look of a node inside an even item (`Registry::IN_EVEN`, docs/specs/TIMELINE.md). */
export const IN_EVEN = 'inEven';

/** The state key of the item focus (`Registry::ITEM_FOCUS`), the item hover's keyboard twin: the item, or anything in it, has the focus. */
export const ITEM_FOCUS = 'itemFocus';

/** The states a node takes from the item around it (`Registry::ITEM_STATES`): its hover, its focus and its even position. */
export const ITEM_STATES: ReadonlyArray<string> = Object.freeze([ITEM_HOVER, ITEM_FOCUS, IN_EVEN]);

/** The state key of the style hover (`Registry::STYLE_HOVER`, P13): inside a button or link style, the button's hover. */
export const STYLE_HOVER = 'styleHover';

/** The state key of the style focus (`Registry::STYLE_FOCUS`), the style hover's keyboard twin: the button's keyboard focus. */
export const STYLE_FOCUS = 'styleFocus';

/** The states a style's elements take from the button or link it dresses (`Registry::STYLE_STATES`). */
export const STYLE_STATES: ReadonlyArray<string> = Object.freeze([STYLE_HOVER, STYLE_FOCUS]);

/** The states whose appearance values a styled node keeps (`Registry::CONTAINER_STATES`). */
export const CONTAINER_STATES: ReadonlyArray<string> = Object.freeze([ITEM_HOVER, ITEM_FOCUS, COMPONENT_HOVER]);

/** The states under which a styled node may take another style preset, stateRefs (`Registry::REF_STATES`). */
export const REF_STATES: ReadonlyArray<string> = Object.freeze([...CONTAINER_STATES, NOT_FIRST]);
