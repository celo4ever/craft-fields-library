// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { mount, reset } from './fixtures.js';

/** The elements the runtime's ResizeObserver watches, and its callback: happy-dom lays nothing out. */
const observed = new Set();
/** @type {ResizeObserverCallback | null} */
let onResize = null;
window.ResizeObserver = class {
  /** @param {ResizeObserverCallback} callback */
  constructor(callback) {
    onResize = callback;
  }

  /** @param {Element} el */
  observe(el) {
    observed.add(el);
  }

  /** @param {Element} el */
  unobserve(el) {
    observed.delete(el);
  }

  disconnect() {
    observed.clear();
  }
};

/**
 * @pre none.
 * @post Reports a size change of every watched element, as a breakpoint or an error shown under the field does.
 * @returns {void}
 */
function resize() {
  onResize?.([...observed].map((target) => /** @type {ResizeObserverEntry} */ (/** @type {unknown} */ ({ target }))), /** @type {ResizeObserver} */ (/** @type {unknown} */ (null)));
}

/**
 * @pre none.
 * @post Resolves after the next animation frame, when a placement a resize asked for has run.
 * @returns {Promise<void>}
 */
function nextFrame() {
  return new Promise((resolve) => window.requestAnimationFrame(() => resolve()));
}

/**
 * @pre el is an element of the document.
 * @post el reports a box at top with height, as a laid-out element would.
 * @param {Element | null} el
 * @param {number} top
 * @param {number} height
 * @returns {void}
 */
function box(el, top, height) {
  /** @type {Element} */ (el).getBoundingClientRect = () => /** @type {DOMRect} */ ({ top, height, bottom: top + height });
}

/**
 * @pre none.
 * @post Mounts a newsletter row (its fields, then the inline submit's hook) and returns its parts, the email field the
 *       one beside the submit.
 * @param {string} [before] the markup of the fields before the email one
 * @returns {{ row: Element, field: Element, control: Element, hook: HTMLElement, button: Element }}
 */
function newsletter(before = '') {
  const host = mount(`<div class="formie-row" data-formie-row-submit-inline>${before}<div data-formie-field class="email"><label>Email</label><input type="hidden" name="token"><input type="email"></div><div data-fl-form-inline><button type="submit">Subscribe</button></div></div>`);
  const row = /** @type {Element} */ (host.querySelector('.formie-row'));
  return {
    row,
    field: /** @type {Element} */ (row.querySelector('.email')),
    control: /** @type {Element} */ (row.querySelector('input[type=email]')),
    hook: /** @type {HTMLElement} */ (row.querySelector('[data-fl-form-inline]')),
    button: /** @type {Element} */ (row.querySelector('button')),
  };
}

/**
 * @pre parts are newsletter()'s.
 * @post Lays the row out as the default Brand does: the wrapper at the row's top, the field 42 px tall below its label and
 *       gap (25.5 px), the button 40 px tall.
 * @param {ReturnType<typeof newsletter>} parts
 * @returns {void}
 */
function defaultLayout({ control, hook, button }) {
  box(hook, 100, 66.5);
  box(control, 125.5, 42);
  box(button, 100, 40);
}

afterEach(() => {
  reset();
  observed.clear();
});

describe('an inline submit lines up with its field (data-fl-form-inline, HOOKS.md §12)', () => {
  it('pads the submit down to centre its button on the field\'s control, and marks it placed', () => {
    const parts = newsletter();
    defaultLayout(parts);

    init(parts.row);

    expect(parts.hook.style.getPropertyValue('--fl-form-inline-offset')).toBe('26.5px');
    expect(parts.hook.getAttribute('data-fl-form-inline')).toBe('placed');
  });

  it('measures from the wrapper\'s top, so the padding it sets never feeds the next measure', async () => {
    const parts = newsletter();
    defaultLayout(parts);
    init(parts.row);

    // The browser now draws the button 26.5 px down the wrapper, and another Brand's label and field move the control.
    box(parts.button, 126.5, 40);
    box(parts.control, 123, 38);
    resize();
    await nextFrame();

    expect(parts.hook.style.getPropertyValue('--fl-form-inline-offset')).toBe('22px');
  });

  it('places again on the next frame after a resize, never inside the observer\'s callback, once for many resizes', async () => {
    const parts = newsletter();
    defaultLayout(parts);
    init(parts.row);

    // A placement inside the callback resizes the row's ancestors within the same frame, which another observer of
    // them (the editor's preview, measuring its block) is then told of too late: WebKit's ResizeObserver loop error.
    box(parts.control, 123, 38);
    let placements = 0;
    const set = parts.hook.style.setProperty.bind(parts.hook.style);
    parts.hook.style.setProperty = (name, value) => { placements++; set(name, value); };
    resize();
    resize();

    expect(parts.hook.style.getPropertyValue('--fl-form-inline-offset')).toBe('26.5px');
    await nextFrame();
    expect(parts.hook.style.getPropertyValue('--fl-form-inline-offset')).toBe('22px');
    expect(placements).toBe(1);
  });

  it('watches what its padding never resizes, the row\'s fields and the button, never the wrapper or the row', () => {
    const parts = newsletter('<div data-formie-field><input type="text"></div>');
    defaultLayout(parts);

    init(parts.row);
    init(document);

    expect([...observed]).toEqual([parts.row.children[0], parts.field, parts.button]);
  });

  it('never pads up: a submit that wrapped below its field takes no offset', () => {
    const parts = newsletter();
    box(parts.control, 125.5, 42);
    box(parts.hook, 180, 40);
    box(parts.button, 180, 40);

    init(parts.row);

    expect(parts.hook.style.getPropertyValue('--fl-form-inline-offset')).toBe('0px');
  });

  it('centres on the field beside it, not on an earlier field of the row', () => {
    const parts = newsletter('<div data-formie-field class="name"><label>A name whose label wraps</label><input type="text"></div>');
    defaultLayout(parts);
    box(parts.row.querySelector('.name input'), 147, 42);

    init(parts.row);

    expect(parts.hook.style.getPropertyValue('--fl-form-inline-offset')).toBe('26.5px');
  });

  it('measures the first control the browser renders, past one the forms plugin hides (an enhanced select\'s native one)', () => {
    const host = mount('<div class="formie-row" data-formie-row-submit-inline><div data-formie-field><label>Topic</label><select class="tomselected"></select><input type="text" class="ts-control"></div><div data-fl-form-inline><button type="submit">Go</button></div></div>');
    const row = /** @type {Element} */ (host.querySelector('.formie-row'));
    const hook = /** @type {HTMLElement} */ (row.querySelector('[data-fl-form-inline]'));
    const select = /** @type {Element} */ (row.querySelector('select'));
    select.checkVisibility = () => false;
    box(select, 0, 0);
    box(row.querySelector('.ts-control'), 125.5, 42);
    box(hook, 100, 66.5);
    box(row.querySelector('button'), 100, 40);

    init(row);

    expect(hook.style.getPropertyValue('--fl-form-inline-offset')).toBe('26.5px');
  });

  it('leaves the alignment to a preset that centres or ends the wrapper itself: no offset, not placed', async () => {
    const parts = newsletter();
    defaultLayout(parts);
    init(parts.row);

    parts.hook.style.alignSelf = 'center';
    resize();
    await nextFrame();

    expect(parts.hook.style.getPropertyValue('--fl-form-inline-offset')).toBe('');
    expect(parts.hook.getAttribute('data-fl-form-inline')).toBe('');
  });

  it('measures again once the document\'s fonts are ready, as a web font changes the label\'s height', async () => {
    /** @type {() => void} */
    let fontsLoaded = () => {};
    Object.defineProperty(document, 'fonts', { configurable: true, value: { ready: new Promise((resolve) => { fontsLoaded = () => resolve(undefined); }) } });
    const parts = newsletter();
    defaultLayout(parts);
    init(parts.row);

    box(parts.control, 127.5, 42);
    fontsLoaded();
    await Promise.resolve();
    await Promise.resolve();
    // @ts-expect-error happy-dom's own value comes back
    delete document.fonts;

    expect(parts.hook.style.getPropertyValue('--fl-form-inline-offset')).toBe('28.5px');
  });

  it('leaves a row with no text control or no button as the forms plugin draws it', () => {
    const host = mount('<div class="formie-row"><div data-formie-field><label>Agree</label><input type="checkbox"></div><div data-fl-form-inline><button type="submit">Send</button></div></div>');
    const noButton = newsletter();
    noButton.button.remove();

    init(document);

    for (const hook of [/** @type {HTMLElement} */ (host.querySelector('[data-fl-form-inline]')), noButton.hook]) {
      expect(hook.style.getPropertyValue('--fl-form-inline-offset')).toBe('');
      expect(hook.getAttribute('data-fl-form-inline')).toBe('');
    }
  });

  it('stops watching a row that left the document, as the editor\'s preview replaces it on a server render', async () => {
    const parts = newsletter();
    defaultLayout(parts);
    init(parts.row);

    parts.row.remove();
    resize();
    await nextFrame();

    expect(observed.size).toBe(0);
  });
});
