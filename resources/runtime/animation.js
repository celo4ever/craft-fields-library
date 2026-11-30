import { bindOnce, closestTo, docOf, docState, elementOf, holds, queryAll } from './dom.js';

const HOST = '[data-fl-animation]';
const CONTROL = '[data-fl-animation-control]';
const TRIGGERED = '[data-fl-animation-trigger]';
const ITEM = '[data-fl-animation-item]';

/**
 * @pre none.
 * @post A delegated handler drives every animation of doc, present or inserted later (HOOKS.md §20): a click on its
 *       pause control flips the control's pressed state and pauses or plays its scene.
 * @param {Document} doc
 * @returns {void}
 */
export function bindAnimations(doc) {
  bindOnce(doc, 'animations', () => {
    doc.addEventListener('click', (event) => {
      const control = closestTo(event.target, CONTROL);
      const host = control === null ? null : hostOf(control);
      if (control === null || host === null) {
        return;
      }
      press(control, control.getAttribute('aria-pressed') !== 'true');
      update(host, control);
    });
    for (const [type, entering] of /** @type {const} */ ([['pointerover', true], ['pointerout', false], ['focusin', true], ['focusout', false]])) {
      doc.addEventListener(type, (event) => engage(doc, type.startsWith('pointer') ? 'pointer' : 'focus', event, entering));
    }
  });
}

/**
 * @pre doc is the document event fired in.
 * @post Where the reader's pointer hovers and no reduced motion is asked for, each element that plays scenes on its
 *       hover (triggerOf()) and holds event's target is engaged by that pointer or focus as it enters, and left once
 *       it moves outside it; each of its scenes plays while the pointer or the focus engages it, else is paused.
 *       Elsewhere nothing changes: those scenes loop with their pause control, as when they always play.
 * @param {Document} doc
 * @param {'pointer' | 'focus'} by
 * @param {Event} event
 * @param {boolean} entering
 * @returns {void}
 */
function engage(doc, by, event, entering) {
  const el = elementOf(event.target);
  const triggers = el === null ? [] : triggersHolding(el);
  if (triggers.length === 0 || !hovers(doc)) {
    return;
  }
  const engaged = engagement(doc);
  const related = /** @type {MouseEvent | FocusEvent} */ (event).relatedTarget;
  for (const trigger of triggers) {
    if (entering) {
      engaged[by].add(trigger);
    } else if (!holds(trigger, related)) {
      engaged[by].delete(trigger);
    } else {
      continue;
    }
    for (const host of scenesOf(trigger)) {
      host.setAttribute('data-fl-animation', isEngaged(doc, trigger) ? 'playing' : 'paused');
    }
  }
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one, whose markup follows HOOKS.md §20.
 * @post Under root, each animation's capsule is attached (a page inserted without the HTML parser keeps its
 *       declarative shadow root as a template). A scene that plays on hover (data-fl-animation-trigger), where the
 *       reader's pointer hovers and no reduced motion is asked for, keeps its pause control hidden and plays only while
 *       its trigger is engaged (engage()). Any other shows its pause control, pressed when the reader asks for reduced
 *       motion, and plays or stands still by it (update()). Running it again changes nothing: a control already shown
 *       keeps its pressed state, the reader's choice, and an engaged trigger keeps its scenes playing.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initAnimations(root) {
  const doc = docOf(root);
  const reduce = doc.defaultView?.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
  const hover = hovers(doc);
  for (const host of queryAll(root, HOST)) {
    attach(host);
    if (hover && host.matches(TRIGGERED)) {
      host.setAttribute('data-fl-animation', isEngaged(doc, triggerOf(host)) ? 'playing' : 'paused');
      continue;
    }
    const control = /** @type {HTMLElement | null} */ (host.parentElement?.querySelector(`:scope > ${CONTROL}`) ?? null);
    if (control !== null && control.hidden) {
      control.hidden = false;
      if (reduce) {
        press(control, true);
      }
    }
    update(host, control, reduce);
  }
}

/**
 * @pre host is a [data-fl-animation] element.
 * @post It holds its shadow root: one the HTML parser attached stays; else the declarative template it holds becomes
 *       it, so the capsule draws the same however the page was inserted.
 * @param {Element} host
 * @returns {void}
 */
function attach(host) {
  if (host.shadowRoot !== null) {
    return;
  }
  const template = host.querySelector(':scope > template[shadowrootmode]');
  if (template instanceof HTMLTemplateElement) {
    host.attachShadow({ mode: 'open' }).append(template.content.cloneNode(true));
    template.remove();
  }
}

/**
 * @pre control is an animation's pause control.
 * @post Returns the capsule it pauses: the [data-fl-animation] beside it in the slot's box; null when there is none.
 * @param {Element} control
 * @returns {Element | null}
 */
function hostOf(control) {
  return control.parentElement?.querySelector(`:scope > ${HOST}`) ?? null;
}

/**
 * @pre control is an animation's pause control.
 * @post Its aria-pressed is value, and it carries data-fl-paused while pressed: the mark a preset's Paused looks style
 *       (its icons' Inside a paused control).
 * @param {Element} control
 * @param {boolean} value
 * @returns {void}
 */
function press(control, value) {
  control.setAttribute('aria-pressed', String(value));
  control.toggleAttribute('data-fl-paused', value);
}

/**
 * @pre host is a [data-fl-animation] element; control its pause control, or null where the preset leaves it out.
 * @post Its data-fl-animation is 'paused' while its control is pressed, or, with the control left out, while the reader
 *       asks for reduced motion; else 'playing'. The capsule's own rules (animation\Snippet::CAPSULE_CSS) still its
 *       scene while 'paused', and, for a reader who asks for reduced motion, until it is 'playing'.
 * @param {Element} host
 * @param {Element | null} control
 * @param {boolean} [reduce]
 * @returns {void}
 */
function update(host, control, reduce = false) {
  const stopped = control === null ? reduce : control.getAttribute('aria-pressed') === 'true';
  host.setAttribute('data-fl-animation', stopped ? 'paused' : 'playing');
}

/**
 * @pre none.
 * @post Returns whether doc's reader has a pointer that hovers and asks for no reduced motion: only then does a scene
 *       that plays on hover wait for it (WCAG 2.2.2 is met by its standing still; elsewhere its pause control is).
 * @param {Document} doc
 * @returns {boolean}
 */
function hovers(doc) {
  const media = doc.defaultView?.matchMedia;
  return media !== undefined
    && media.call(doc.defaultView, '(hover: hover)').matches
    && !media.call(doc.defaultView, '(prefers-reduced-motion: reduce)').matches;
}

/**
 * @pre host is a [data-fl-animation-trigger] capsule.
 * @post Returns the element whose hover or focus plays it: its item for 'item' (the nearest data-fl-animation-item
 *       around it), else, and where it sits in no item, the capsule itself, which fills its box.
 * @param {Element} host
 * @returns {Element}
 */
function triggerOf(host) {
  return host.getAttribute('data-fl-animation-trigger') === 'item' ? (host.closest(ITEM) ?? host) : host;
}

/**
 * @pre none.
 * @post Returns every element holding el (el included) whose hover plays a scene: the capsule el is in when it plays
 *       on its own hover, and each item around el, innermost first.
 * @param {Element} el
 * @returns {Element[]}
 */
function triggersHolding(el) {
  const found = [];
  const host = el.closest(TRIGGERED);
  if (host !== null && triggerOf(host) === host) {
    found.push(host);
  }
  for (let item = el.closest(ITEM); item !== null; item = item.parentElement?.closest(ITEM) ?? null) {
    found.push(item);
  }
  return found;
}

/**
 * @pre trigger is an element triggersHolding() returned.
 * @post Returns the scenes its hover plays: itself when it is a capsule, else the capsules inside it whose trigger it is.
 * @param {Element} trigger
 * @returns {Element[]}
 */
function scenesOf(trigger) {
  return trigger.matches(TRIGGERED) ? [trigger] : [...trigger.querySelectorAll(TRIGGERED)].filter((host) => triggerOf(host) === trigger);
}

/**
 * @pre none.
 * @post Returns doc's record of the triggers the pointer and the focus engage now, kept across runtime copies.
 * @param {Document} doc
 * @returns {{ pointer: WeakSet<Element>, focus: WeakSet<Element> }}
 */
function engagement(doc) {
  return docState(doc, 'animationEngagement', () => ({ pointer: new WeakSet(), focus: new WeakSet() }));
}

/**
 * @pre none.
 * @post Returns whether the pointer or the focus engages trigger now.
 * @param {Document} doc
 * @param {Element} trigger
 * @returns {boolean}
 */
function isEngaged(doc, trigger) {
  const engaged = engagement(doc);
  return engaged.pointer.has(trigger) || engaged.focus.has(trigger);
}

