import { bindOnce, closestTo, docOf, docState, elementOf, isRendered, peekState, queryAll, tokens } from './dom.js';

const TABS = '[data-fl-tabs]';
const TAB_ATTR = 'data-fl-tab';
const TAB = `[${TAB_ATTR}]`;
const PANEL_ATTR = 'data-fl-tab-panel';
const PANEL = `[${PANEL_ATTR}]`;
const HEADER_ATTR = 'data-fl-tab-header';
const HEADER = `[${HEADER_ATTR}]`;
const DEFAULT_ATTR = 'data-fl-tabs-default';
const ACTIVATE_ATTR = 'data-fl-tabs-activate';
const ACTIVE = 'data-active';
const HOVER_QUERY = '(hover: hover)';
// What the WAI-ARIA tabs pattern counts as a panel's first content: an element that takes focus, else text or media.
const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), iframe, [contenteditable]:not([contenteditable="false"]), [tabindex]:not([tabindex="-1"]), audio[controls], video[controls]';
const MEDIA = 'img, svg, video, audio, canvas, picture, object, embed';
const SHOW_ELEMENTS_AND_TEXT = 0x1 | 0x4;

/** @type {Record<string, number>} */
const STEP = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 };

/**
 * A group's hooked elements: the first trigger of each key, in document order, every trigger key mapped to its
 * panels (none for an item that is its own panel), and the first header of each trigger key that has one.
 * @typedef {object} TabsParts
 * @property {Element[]} tabs
 * @property {Map<string, Element[]>} panels
 * @property {Map<string, Element>} headers
 */

/**
 * The generated id bases of groups whose root has no id, numbered per document in order of first use.
 * @typedef {object} IdState
 * @property {WeakMap<Element, string>} bases
 * @property {number} next
 */

/**
 * The document's one observer of the groups' tab lists, each observed element mapped to its group, and the
 * panels whose tabindex the runtime wrote rather than the markup.
 * @typedef {object} WatchState
 * @property {ResizeObserver | null} observer
 * @property {WeakMap<Element, Element>} groups
 * @property {WeakSet<Element>} stops
 */

/**
 * @pre none.
 * @post Binds, once per document, the delegated click, keydown and pointerover handlers that drive every
 *       [data-fl-tabs] group of doc, present or inserted later.
 * @param {Document} doc
 * @returns {void}
 */
export function bindTabs(doc) {
  bindOnce(doc, 'tabs', () => {
    doc.addEventListener('click', (event) => {
      for (const tab of triggersAround(event.target)) {
        activate(doc, tab);
      }
      const header = closestTo(event.target, HEADER);
      if (header !== null) {
        activate(doc, header);
      }
    });

    doc.addEventListener('pointerover', (event) => {
      if (event.pointerType === 'touch' || !canHover(doc)) {
        return;
      }
      for (const tab of triggersAround(event.target)) {
        const group = groupOf(tab);
        if (group !== null && tokens(group.getAttribute(ACTIVATE_ATTR)).includes('hover')) {
          activate(doc, tab);
        }
      }
    });

    doc.addEventListener('keydown', (event) => onKeydown(doc, event));
  });
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Every [data-fl-tabs] group under root shows one key: the trigger rendered with data-active, else
 *       data-fl-tabs-default when it names a trigger, else the first trigger; its elements carry the ARIA
 *       wiring of the mode it renders in (tabs, or an accordion of its headers). Each group is wired again
 *       whenever its tab list changes size, so a breakpoint that switches the mode or the list's direction is
 *       followed. A group already started keeps its active key, so calling it again is safe.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initTabs(root) {
  const doc = docOf(root);
  for (const group of queryAll(root, TABS)) {
    const parts = partsOf(group);
    const key = startKey(group, parts);
    if (key !== null) {
      applyTabs(doc, group, parts, key);
      watch(doc, group, tabListOf(group, parts) ?? parts.tabs[0]);
    }
  }
}

/**
 * @pre group carries data-fl-tabs.
 * @post Returns the key the group shows: its trigger carrying data-active, else the key it would start on;
 *       null for a group without triggers.
 * @param {Element} group
 * @returns {string | null}
 */
export function shownTab(group) {
  return startKey(group, partsOf(group));
}

/**
 * @pre group carries data-fl-tabs.
 * @post The group shows key when key names one of its triggers; otherwise nothing changes.
 * @param {Element} group
 * @param {string} key
 * @returns {void}
 */
export function showTab(group, key) {
  const parts = partsOf(group);
  if (parts.panels.has(key)) {
    applyTabs(docOf(group), group, parts, key);
  }
}

/**
 * @pre none.
 * @post Every tab panel that holds el (el included) shows, the outermost group first, so an element inside a
 *       nested group's panel is shown with its outer panel; nothing changes for an element in no panel.
 * @param {Element} el
 * @returns {void}
 */
export function revealTab(el) {
  /** @type {Element[]} */
  const chain = [];
  for (let panel = el.closest(PANEL); panel !== null; panel = panel.parentElement?.closest(PANEL) ?? null) {
    chain.unshift(panel);
  }
  for (const panel of chain) {
    const group = groupOf(panel);
    const key = tokens(keyOf(panel, PANEL_ATTR))[0] ?? '';
    if (group !== null && key !== '' && partsOf(group).panels.get(key)?.includes(panel) === true) {
      showTab(group, key);
    }
  }
}

/**
 * @pre none.
 * @post Returns the closest [data-fl-tabs] strictly above el, so an element that is both a trigger or panel
 *       and the root of a nested group belongs to the outer group; null outside any group.
 * @param {Element} el
 * @returns {Element | null}
 */
function groupOf(el) {
  return el.parentElement?.closest(TABS) ?? null;
}

/**
 * @pre none.
 * @post Returns every trigger that is the target or holds it, innermost first, so a click inside a nested
 *       group also activates the item around it.
 * @param {EventTarget | null} target
 * @returns {Element[]}
 */
function triggersAround(target) {
  /** @type {Element[]} */
  const found = [];
  for (let tab = closestTo(target, TAB); tab !== null; tab = tab.parentElement?.closest(TAB) ?? null) {
    found.push(tab);
  }
  return found;
}

/**
 * @pre el carries attr.
 * @post Returns attr's value; a valueless hook is the key ''.
 * @param {Element} el
 * @param {string} attr
 * @returns {string}
 */
function keyOf(el, attr) {
  return el.getAttribute(attr) ?? '';
}

/**
 * @pre group carries data-fl-tabs.
 * @post Returns the group's own triggers (nested groups excluded), keeping the first of each key, the panels of
 *       those keys and the first header of each; a panel hook on a trigger, or a panel or header whose key names
 *       no trigger, is ignored.
 * @param {Element} group
 * @returns {TabsParts}
 */
function partsOf(group) {
  /** @type {Element[]} */
  const tabs = [];
  /** @type {Map<string, Element[]>} */
  const panels = new Map();
  /** @type {Map<string, Element>} */
  const headers = new Map();
  for (const tab of group.querySelectorAll(TAB)) {
    const key = keyOf(tab, TAB_ATTR);
    if (groupOf(tab) === group && !panels.has(key)) {
      tabs.push(tab);
      panels.set(key, []);
    }
  }
  for (const panel of group.querySelectorAll(PANEL)) {
    if (groupOf(panel) !== group || panel.hasAttribute(TAB_ATTR)) {
      continue;
    }
    const keys = tokens(keyOf(panel, PANEL_ATTR));
    const listKeys = keys.length > 0 ? keys : [''];
    for (const k of listKeys) {
      const list = panels.get(k);
      if (list !== undefined) {
        list.push(panel);
      }
    }
  }
  for (const header of group.querySelectorAll(HEADER)) {
    const key = keyOf(header, HEADER_ATTR);
    if (panels.has(key) && !headers.has(key) && groupOf(header) === group) {
      headers.set(key, header);
    }
  }
  return { tabs, panels, headers };
}

/**
 * @pre parts come from partsOf(group).
 * @post Returns the key of the first trigger carrying data-active, else data-fl-tabs-default when a trigger
 *       has that key, else the first trigger's key; null for a group without triggers.
 * @param {Element} group
 * @param {TabsParts} parts
 * @returns {string | null}
 */
function startKey(group, parts) {
  const rendered = parts.tabs.find((tab) => tab.hasAttribute(ACTIVE));
  if (rendered !== undefined) {
    return keyOf(rendered, TAB_ATTR);
  }
  const fallback = group.getAttribute(DEFAULT_ATTR);
  if (fallback !== null && parts.panels.has(fallback)) {
    return fallback;
  }
  const first = parts.tabs[0];
  return first === undefined ? null : keyOf(first, TAB_ATTR);
}

/**
 * @pre trigger carries data-fl-tab or data-fl-tab-header.
 * @post When trigger is one of its group's triggers or headers, the group shows its key; otherwise nothing
 *       changes.
 * @param {Document} doc
 * @param {Element} trigger
 * @returns {void}
 */
function activate(doc, trigger) {
  const group = groupOf(trigger);
  if (group === null) {
    return;
  }
  const parts = partsOf(group);
  const key = parts.tabs.includes(trigger)
    ? keyOf(trigger, TAB_ATTR)
    : parts.headers.get(keyOf(trigger, HEADER_ATTR)) === trigger
      ? keyOf(trigger, HEADER_ATTR)
      : null;
  if (key !== null) {
    applyTabs(doc, group, parts, key);
  }
}

/**
 * @pre parts come from partsOf(group).
 * @post Returns true when the group renders as an accordion: none of its triggers is rendered and one of its
 *       headers is, as a preset that hides the tab list at a breakpoint and shows the headers there renders it.
 * @param {TabsParts} parts
 * @returns {boolean}
 */
function isAccordion(parts) {
  return parts.headers.size > 0 && !parts.tabs.some(isRendered) && [...parts.headers.values()].some(isRendered);
}

/**
 * @pre parts come from partsOf(group); key is one of its trigger keys.
 * @post The group shows key in the mode it renders in, as the WAI-ARIA tabs and accordion patterns ask:
 *       - the tab list carries role="tablist" unless the markup gave it a role, and aria-orientation="vertical"
 *         while it lays its triggers out in a column;
 *       - each trigger has an id, role="tab", aria-selected, a roving tabindex (0 on the active one, -1 on the
 *         others), aria-controls naming its panels when it has some, and data-active while active;
 *       - each header has an id, aria-expanded, aria-controls naming its panels, and data-active and
 *         aria-disabled="true" while active: one panel is always open, so the open header cannot close it;
 *       - each panel has an id, data-active while active and the hidden attribute while not; in tabs mode
 *         role="tabpanel", aria-labelledby its trigger and tabindex 0 when its first content takes no focus,
 *         in accordion mode role="region" and aria-labelledby its header. A tabindex the markup set is kept.
 *       Only attributes that differ are written, so repeated calls cause no mutations.
 * @param {Document} doc
 * @param {Element} group
 * @param {TabsParts} parts
 * @param {string} key
 * @returns {void}
 */
function applyTabs(doc, group, parts, key) {
  const base = baseId(doc, group);
  const accordion = isAccordion(parts);
  const list = tabListOf(group, parts);
  if (list !== null) {
    if (!list.hasAttribute('role')) {
      list.setAttribute('role', 'tablist');
    }
    if (!accordion) {
      write(list, 'aria-orientation', isColumn(list) ? 'vertical' : null);
    }
  }
  const activePanels = new Set(parts.panels.get(key) ?? []);
  /** @type {Set<Element>} */
  const seenPanels = new Set();
  parts.tabs.forEach((tab, index) => {
    const tabKey = keyOf(tab, TAB_ATTR);
    const active = tabKey === key;
    const tabId = ensureId(doc, tab, `${base}-tab-${index + 1}`);
    write(tab, 'role', 'tab');
    write(tab, 'aria-selected', String(active));
    write(tab, 'tabindex', active ? '0' : '-1');
    flag(tab, ACTIVE, active);
    const header = parts.headers.get(tabKey);
    const headerId = header === undefined ? null : ensureId(doc, header, `${base}-header-${index + 1}`);
    const ids = (parts.panels.get(tabKey) ?? []).map((panel, n) => {
      const id = ensureId(doc, panel, `${base}-panel-${index + 1}${n > 0 ? `-${n + 1}` : ''}`);
      if (!seenPanels.has(panel) || active) {
        seenPanels.add(panel);
        const panelActive = activePanels.has(panel);
        write(panel, 'role', accordion ? 'region' : 'tabpanel');
        write(panel, 'aria-labelledby', accordion && headerId !== null ? headerId : tabId);
        tabStop(doc, panel, !accordion && firstContentTakesNoFocus(panel));
        flag(panel, ACTIVE, panelActive);
        flag(panel, 'hidden', !panelActive);
      }
      return id;
    });
    const controls = ids.join(' ');
    if (ids.length > 0) {
      write(tab, 'aria-controls', controls);
    }
    if (header !== undefined) {
      write(header, 'aria-expanded', String(active));
      write(header, 'aria-disabled', active ? 'true' : null);
      write(header, 'aria-controls', ids.length > 0 ? controls : null);
      flag(header, ACTIVE, active);
    }
  });
}

/**
 * @pre doc is the document group belongs to; target is the group's tab list, or its first trigger.
 * @post The group is wired again with the key it shows whenever target changes size: a breakpoint that hides
 *       the tab list (accordion mode) or turns it into a column changes it. Observed once per target; a target
 *       that left the document is no longer observed. Does nothing without ResizeObserver.
 * @param {Document} doc
 * @param {Element} group
 * @param {Element | undefined} target
 * @returns {void}
 */
function watch(doc, group, target) {
  const state = watchState(doc);
  if (target === undefined || state.observer === null || state.groups.has(target)) {
    return;
  }
  state.groups.set(target, group);
  state.observer.observe(target);
}

/**
 * @pre none.
 * @post Returns the document's watch state, creating its observer on first use.
 * @param {Document} doc
 * @returns {WatchState}
 */
function watchState(doc) {
  return docState(doc, 'tabs.watch', () => {
    /** @type {WeakMap<Element, Element>} */
    const groups = new WeakMap();
    const Observer = doc.defaultView?.ResizeObserver;
    const observer = typeof Observer === 'function'
      ? new Observer((entries) => {
        for (const { target } of entries) {
          const group = groups.get(target);
          if (!target.isConnected || group === undefined || !group.isConnected) {
            observer?.unobserve(target);
            continue;
          }
          const parts = partsOf(group);
          const key = startKey(group, parts);
          if (key !== null) {
            applyTabs(doc, group, parts, key);
          }
        }
      })
      : null;
    return { observer, groups, stops: new WeakSet() };
  });
}

/**
 * @pre panel is one of a group's panels.
 * @post panel carries tabindex="0" exactly when on, unless the markup gave it a tabindex, which is kept.
 * @param {Document} doc
 * @param {Element} panel
 * @param {boolean} on
 * @returns {void}
 */
function tabStop(doc, panel, on) {
  const { stops } = watchState(doc);
  if (panel.hasAttribute('tabindex') && !stops.has(panel)) {
    return;
  }
  if (on) {
    stops.add(panel);
    write(panel, 'tabindex', '0');
  } else {
    stops.delete(panel);
    write(panel, 'tabindex', null);
  }
}

/**
 * @pre none.
 * @post Returns true unless the first content of panel, in document order, is an element that takes focus:
 *       the WAI-ARIA tabs pattern makes a panel a tab stop when it holds nothing focusable or its first
 *       element with content is not focusable.
 * @param {Element} panel
 * @returns {boolean}
 */
function firstContentTakesNoFocus(panel) {
  const walker = panel.ownerDocument.createTreeWalker(panel, SHOW_ELEMENTS_AND_TEXT);
  for (let node = walker.nextNode(); node !== null; node = walker.nextNode()) {
    if (node.nodeType === 3) {
      if ((node.textContent ?? '').trim() !== '') {
        return true;
      }
    } else if (/** @type {Element} */ (node).matches(FOCUSABLE)) {
      return false;
    } else if (/** @type {Element} */ (node).matches(MEDIA)) {
      return true;
    }
  }
  return true;
}

/**
 * @pre none.
 * @post Returns true when el lays its children out in a column (a flex direction of column or column-reverse).
 * @param {Element} el
 * @returns {boolean}
 */
function isColumn(el) {
  return (el.ownerDocument.defaultView?.getComputedStyle(el).flexDirection ?? '').startsWith('column');
}

/**
 * @pre parts come from partsOf(group).
 * @post Returns the element of the group with role="tablist" that holds every trigger, else the triggers'
 *       nearest common ancestor (group included) when it holds none of the group's panels, else null: a
 *       container that also holds panels cannot be a tab list.
 * @param {Element} group
 * @param {TabsParts} parts
 * @returns {Element | null}
 */
function tabListOf(group, parts) {
  const first = parts.tabs[0];
  if (first === undefined) {
    return null;
  }
  const marked = first.closest('[role="tablist"]');
  if (marked !== null && group.contains(marked) && parts.tabs.every((el) => marked.contains(el))) {
    return marked;
  }
  let list = first.parentElement;
  while (list !== null && list !== group && !parts.tabs.every((el) => /** @type {Element} */ (list).contains(el))) {
    list = list.parentElement;
  }
  if (list === null) {
    return null;
  }
  for (const panels of parts.panels.values()) {
    if (panels.some((el) => /** @type {Element} */ (list).contains(el))) {
      return null;
    }
  }
  return list;
}

/**
 * @pre group carries data-fl-tabs.
 * @post Returns the group's id, or for a group without one the generated base fl-tabs-<n>, the same for the
 *       group on every call.
 * @param {Document} doc
 * @param {Element} group
 * @returns {string}
 */
function baseId(doc, group) {
  if (group.id !== '') {
    return group.id;
  }
  /** @type {IdState} */
  const ids = docState(doc, 'tabs.ids', () => ({ bases: new WeakMap(), next: 1 }));
  let base = ids.bases.get(group);
  if (base === undefined) {
    base = `fl-tabs-${ids.next}`;
    ids.next += 1;
    ids.bases.set(group, base);
  }
  return base;
}

/**
 * @pre wanted is a non-empty id.
 * @post Returns el's id, giving an element without one wanted, or wanted-2, wanted-3… when doc already
 *       holds that id.
 * @param {Document} doc
 * @param {Element} el
 * @param {string} wanted
 * @returns {string}
 */
function ensureId(doc, el, wanted) {
  if (el.id !== '') {
    return el.id;
  }
  let id = wanted;
  for (let n = 2; doc.getElementById(id) !== null; n += 1) {
    id = `${wanted}-${n}`;
  }
  el.id = id;
  return id;
}

/**
 * @pre none.
 * @post el's attribute name equals value, or is absent when value is null, written only when it differed.
 * @param {Element} el
 * @param {string} name
 * @param {string | null} value
 * @returns {void}
 */
function write(el, name, value) {
  if (value === null) {
    if (el.hasAttribute(name)) {
      el.removeAttribute(name);
    }
  } else if (el.getAttribute(name) !== value) {
    el.setAttribute(name, value);
  }
}

/**
 * @pre none.
 * @post el carries the attribute name (empty when added) exactly when on, written only when that changed.
 * @param {Element} el
 * @param {string} name
 * @param {boolean} on
 * @returns {void}
 */
function flag(el, name, on) {
  if (el.hasAttribute(name) !== on) {
    el.toggleAttribute(name, on);
  }
}

/**
 * @pre none.
 * @post Returns true while doc's window reports a primary pointer that can hover.
 * @param {Document} doc
 * @returns {boolean}
 */
function canHover(doc) {
  return doc.defaultView?.matchMedia?.(HOVER_QUERY).matches === true;
}

/**
 * @pre none.
 * @post Returns true when the nearest dir attribute around el is rtl.
 * @param {Element} el
 * @returns {boolean}
 */
function isRtl(el) {
  return el.closest('[dir]')?.getAttribute('dir')?.toLowerCase() === 'rtl';
}

/**
 * @pre current is one of tabs.
 * @post Returns the trigger key moves focus to among the rendered triggers: the next for ArrowRight and
 *       ArrowDown, the previous for ArrowLeft and ArrowUp (Left and Right swap in a right-to-left context),
 *       wrapping at both ends; the first for Home and the last for End; null for any other key.
 * @param {Element[]} tabs
 * @param {Element} current
 * @param {string} key
 * @param {boolean} rtl
 * @returns {Element | null}
 */
function neighbour(tabs, current, key, rtl) {
  const usable = tabs.filter((tab) => tab === current || isRendered(tab));
  if (key === 'Home') {
    return usable[0] ?? null;
  }
  if (key === 'End') {
    return usable.at(-1) ?? null;
  }
  const dir = STEP[key];
  if (dir === undefined) {
    return null;
  }
  const step = rtl && (key === 'ArrowRight' || key === 'ArrowLeft') ? -dir : dir;
  const at = usable.indexOf(current);
  return usable[(at + step + usable.length) % usable.length] ?? null;
}

/**
 * @pre event is a keydown dispatched to doc.
 * @post On one of a group's triggers (not on content inside it), with no Alt, Ctrl or Meta:
 *       - an arrow key, Home or End moves focus to that trigger and activates it (automatic activation);
 *       - Enter or Space activates a trigger that is not a <button>, whose own click already does;
 *       - each handled key's default action is prevented. Other keys and targets are left alone.
 * @param {Document} doc
 * @param {KeyboardEvent} event
 * @returns {void}
 */
function onKeydown(doc, event) {
  const tab = elementOf(event.target);
  if (tab === null || !tab.matches(TAB) || event.altKey || event.ctrlKey || event.metaKey) {
    return;
  }
  const group = groupOf(tab);
  if (group === null) {
    return;
  }
  const parts = partsOf(group);
  if (!parts.tabs.includes(tab)) {
    return;
  }
  if (event.key === 'Enter' || event.key === ' ') {
    if (tab.localName !== 'button') {
      event.preventDefault();
      applyTabs(doc, group, parts, keyOf(tab, TAB_ATTR));
    }
    return;
  }
  const next = neighbour(parts.tabs, tab, event.key, isRtl(tab));
  if (next === null) {
    return;
  }
  event.preventDefault();
  applyTabs(doc, group, parts, keyOf(next, TAB_ATTR));
  /** @type {HTMLElement} */ (next).focus();
}

/**
 * @pre none.
 * @post Unobserves tab list / trigger watch targets for every tab group under root.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function destroyTabs(root) {
  /** @type {WatchState | undefined} */
  const state = peekState(docOf(root), 'tabs.watch');
  if (state === undefined || state.observer === null) {
    return;
  }
  for (const group of queryAll(root, TABS)) {
    const parts = partsOf(group);
    const target = tabListOf(group, parts) ?? parts.tabs[0];
    if (target !== undefined) {
      state.observer.unobserve(target);
      state.groups.delete(target);
    }
  }
}
