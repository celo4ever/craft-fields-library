// A covering picture's `sizes` raised to the width its box draws it at (HOOKS.md §24, docs/specs/PERFORMANCE.md §4). The
// server reckons a cover of a box whose height it reads as a share of the viewport's (SlotWidths): that bounds the
// drawing only while the box is no taller than the share, and a Section of long text over a photo is taller on a phone.
// Such an <img> carries its file's width over its height, data-fl-cover-ratio. Laid out, its box gives the width the
// picture is drawn at; where that is wider than the slot its sizes give, its sizes become that width, so the browser
// takes the file the drawing needs: before its one request where it loads lazily, as one more file where it was already
// loading. It changes them only there, so an image whose sizes hold loads what it did. Without the runtime, or without a
// ResizeObserver, the sizes stay the server's.
import { docOf, docState, peekState, queryAll } from './dom.js';

const HOOK = 'img[data-fl-cover-ratio][sizes]';
// A rem in sizes, as SlotWidths reckons it (SlotLength::REM).
const REM = 16;

/**
 * @typedef {object} SizesState
 * @property {Set<HTMLImageElement>} images each watched image
 * @property {ResizeObserver} observer
 */

/**
 * @pre root's markup follows HOOKS.md §24.
 * @post Every img[data-fl-cover-ratio][sizes] under root has its sizes raised where its box draws it wider than they give
 *       (raise()), and the document's single ResizeObserver watches it, raising them again as its box grows (a font, a
 *       breakpoint, a turned phone). An image is watched once however often this runs; without ResizeObserver nothing
 *       changes.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initSizes(root) {
  const doc = docOf(root);
  const Observer = doc.defaultView?.ResizeObserver;
  const images = /** @type {HTMLImageElement[]} */ (queryAll(root, HOOK));
  if (images.length === 0 || typeof Observer !== 'function') {
    return;
  }
  /** @type {SizesState} */
  const state = docState(doc, 'sizes', () => {
    /** @type {SizesState} */
    const created = {
      images: new Set(),
      observer: new Observer((entries) => {
        for (const { target } of entries) {
          const image = /** @type {HTMLImageElement} */ (target);
          if (image.isConnected) {
            raise(doc, image);
          } else {
            // The editor's preview replaces a block on every server render.
            created.images.delete(image);
            created.observer.unobserve(image);
          }
        }
      }),
    };
    return created;
  });
  for (const image of images) {
    if (state.images.has(image)) {
      continue;
    }
    state.images.add(image);
    state.observer.observe(image);
    raise(doc, image);
  }
}

/**
 * @pre image is an img[data-fl-cover-ratio][sizes] of doc.
 * @post Where its box draws it wider than the slot its sizes give (slotOf()), its sizes are that width in whole px: the
 *       wider of its box's width and its box's height times data-fl-cover-ratio, its scale counted. A box of 0 (hidden on
 *       this breakpoint), no ratio, no window or sizes that do not read change nothing.
 * @param {Document} doc
 * @param {HTMLImageElement} image
 * @returns {void}
 */
function raise(doc, image) {
  const win = doc.defaultView;
  const ratio = Number.parseFloat(image.getAttribute('data-fl-cover-ratio') ?? '');
  const box = image.getBoundingClientRect();
  if (!(ratio > 0) || box.width === 0 || box.height === 0) {
    return;
  }
  const drawn = Math.max(box.width, box.height * ratio);
  const slot = win === null ? null : slotOf(win, image.getAttribute('sizes') ?? '');
  if (slot === null || drawn <= slot + 1) {
    return;
  }
  image.setAttribute('sizes', `${Math.ceil(drawn)}px`);
}

/**
 * @pre sizes is an <img>'s sizes attribute of a document whose window is win.
 * @post Returns the width in CSS px of the length of its first entry whose media condition matches (100vw where none
 *       does), as lengthOf() reckons it; null where that length is none SlotLength::css() writes.
 * @param {Window} win
 * @param {string} sizes
 * @returns {number | null}
 */
export function slotOf(win, sizes) {
  for (const entry of topLevel(sizes)) {
    const [condition, length] = split(entry);
    if (condition === '' || win.matchMedia(condition).matches) {
      return lengthOf(win, length);
    }
  }
  return lengthOf(win, '100vw');
}

/**
 * @pre none.
 * @post Returns length in CSS px on win's viewport where it is one term or a calc() of terms in px, rem, vw and vh, as
 *       SlotLength::css() writes them, a rem being 16 px as SlotWidths reckons it; null for any other length. A user's
 *       own font size, or a phone's toolbars, may make the browser's reckoning of a rem or a vh larger: a slot read
 *       short gives sizes the drawing's own width, which still covers it.
 * @param {Window} win
 * @param {string} length
 * @returns {number | null}
 */
function lengthOf(win, length) {
  const inner = /^calc\((.*)\)$/.exec(length)?.[1] ?? length;
  const unit = /** @type {Record<string, number>} */ ({ px: 1, rem: REM, vw: win.innerWidth / 100, vh: win.innerHeight / 100 });
  let px = 0;
  for (const term of inner.replace(/\s+([+-])\s+/g, ' $1').trim().split(/\s+/)) {
    const match = /^([+-]?\d*\.?\d+)(px|rem|vw|vh)$/.exec(term);
    if (match === null) {
      return null;
    }
    px += Number.parseFloat(/** @type {string} */ (match[1])) * /** @type {number} */ (unit[/** @type {string} */ (match[2])]);
  }
  return px;
}

/**
 * @pre none.
 * @post Returns list's entries split at its commas outside parentheses, trimmed, the empty ones left out.
 * @param {string} list
 * @returns {string[]}
 */
function topLevel(list) {
  const entries = [];
  let depth = 0;
  let start = 0;
  for (let i = 0; i < list.length; i++) {
    depth += list[i] === '(' ? 1 : list[i] === ')' ? -1 : 0;
    if (list[i] === ',' && depth === 0) {
      entries.push(list.slice(start, i));
      start = i + 1;
    }
  }
  entries.push(list.slice(start));
  return entries.map((entry) => entry.trim()).filter(Boolean);
}

/**
 * @pre entry is one entry of a sizes attribute, trimmed.
 * @post Returns [its media condition ('' for none), its length]: its last word or, ending in a parenthesis, the function
 *       call that parenthesis closes (calc(…)).
 * @param {string} entry
 * @returns {[string, string]}
 */
function split(entry) {
  let at = entry.lastIndexOf(' ') + 1;
  if (entry.endsWith(')')) {
    let open = entry.length - 1;
    for (let level = 0; open >= 0; open--) {
      level += entry[open] === ')' ? 1 : entry[open] === '(' ? -1 : 0;
      if (level === 0) {
        break;
      }
    }
    at = open - (/[a-z-]*$/i.exec(entry.slice(0, open))?.[0].length ?? 0);
  }
  return [entry.slice(0, at).trim(), entry.slice(at)];
}

/**
 * @pre none.
 * @post Unobserves and forgets every img[data-fl-cover-ratio][sizes] under root.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function destroySizes(root) {
  /** @type {SizesState | undefined} */
  const state = peekState(docOf(root), 'sizes');
  if (state === undefined) {
    return;
  }
  for (const el of queryAll(root, HOOK)) {
    const image = /** @type {HTMLImageElement} */ (el);
    if (state.images.delete(image)) {
      state.observer.unobserve(image);
    }
  }
}
