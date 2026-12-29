// @vitest-environment happy-dom
import { Window } from 'happy-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { bindCursor, labelAt } from '../../resources/runtime/cursor.js';
import { $, mount, reset } from './fixtures.js';

// The cursor label (HOOKS.md §23, docs/specs/MOTION.md): while a mouse is over a carousel's viewport or a card's link as a
// whole a preset gives a Cursor label, the page's cursor layer shows that label by the pointer. Frames are held and run
// by hand, so a test sees how many the runtime asks for.

/** @type {FrameRequestCallback[]} */
let frames = [];

/**
 * @pre none.
 * @post Runs the frames requested so far, in order, and forgets them.
 * @returns {void}
 */
function flush() {
  const due = frames;
  frames = [];
  for (const run of due) {
    run(0);
  }
}

/**
 * @pre none.
 * @post window.matchMedia answers (hover: hover) and (pointer: fine) with fine, prefers-reduced-motion: reduce with reduce,
 *       and anything else with false.
 * @param {{ fine?: boolean, reduce?: boolean }} [media]
 * @returns {void}
 */
function device({ fine = true, reduce = false } = {}) {
  window.matchMedia = /** @type {typeof window.matchMedia} */ (/** @type {unknown} */ (vi.fn((query) => ({
    matches: (fine && query.includes('(pointer: fine)')) || (reduce && query.includes('prefers-reduced-motion: reduce')),
    media: query,
    addEventListener() {},
    removeEventListener() {},
  }))));
}

/**
 * @pre none.
 * @post The page holds a carousel viewport whose Cursor label is name, a slide with a picture, a caption, a control and a
 *       field inside it, and a cursor layer (pinned when pinned) carrying the Drag label's text translated; init has run
 *       and the frames it asked for with it.
 * @param {{ name?: string, layer?: boolean, pinned?: boolean }} [spec]
 * @returns {void}
 */
function page({ name = 'drag', layer = true, pinned = false } = {}) {
  mount(`<div id="viewport" class="fl-cursor-drag" data-fl-cursor="${name}"><div id="slide"><img id="picture" alt=""><p id="caption">Lake house</p><button id="next" type="button">Next slide</button><input id="field"></div></div><p id="outside">Text</p>`
    + (layer ? `<div id="layer" aria-hidden="true" data-fl-cursor-layer${pinned ? ' data-fl-pinned="cursor"' : ''}><span id="label" data-fl-cursor-label data-fl-cursor-text-drag="Arrastrar">Drag</span></div>` : ''));
  init();
  flush();
}

/**
 * @pre none.
 * @post The page holds a card linked as a whole (docs/specs/CARD-LINK.md): its picture, title and a Read more link
 *       raised above its link, which is its last child with the View label, and a credit link inside a carousel
 *       viewport with the Drag label; then a cursor layer carrying both labels' texts translated. init has run and the
 *       frames it asked for with it.
 * @returns {void}
 */
function cardPage() {
  mount('<article id="card"><img id="cardPicture" alt=""><h3 id="cardTitle">Lake house</h3><a id="more" href="/lake">Read more</a>'
    + '<a id="cover" class="fl-cursor-view" href="/lake" aria-labelledby="cardTitle" data-fl-card-link data-fl-cursor="view"></a></article>'
    + '<div id="viewport" class="fl-cursor-drag" data-fl-cursor="drag"><div id="slide"><a id="credit" href="/credit">Photo</a></div></div>'
    + '<div id="layer" aria-hidden="true" data-fl-cursor-layer><span id="label" data-fl-cursor-label data-fl-cursor-text-drag="Arrastrar" data-fl-cursor-text-view="Ver">Drag</span></div>');
  init();
  flush();
}

/**
 * @pre target is in the document.
 * @post Dispatches a pointermove of pointerType over target at x, y.
 * @param {Element} target
 * @param {number} x
 * @param {number} y
 * @param {string} [pointerType]
 * @returns {void}
 */
function move(target, x, y, pointerType = 'mouse') {
  target.dispatchEvent(new PointerEvent('pointermove', { bubbles: true, pointerType, clientX: x, clientY: y }));
}

const layer = () => $('#layer');
const label = () => $('#label');
const shown = () => layer().hasAttribute('data-fl-open') && label().hasAttribute('data-fl-open');

beforeEach(() => {
  frames = [];
  vi.spyOn(window, 'requestAnimationFrame').mockImplementation((run) => {
    frames.push(run);
    return frames.length;
  });
  device();
});

afterEach(() => {
  flush();
  reset();
  vi.restoreAllMocks();
});

describe('a cursor label (HOOKS.md §23)', () => {
  it('shows the label by a mouse over the viewport, its text the layer\'s translated one, its place written once a frame', () => {
    page();
    move($('#picture'), 10, 20);
    move($('#picture'), 30, 40);
    move($('#picture'), 50, 60);
    expect(frames).toHaveLength(1);
    expect(shown()).toBe(false);

    flush();
    expect(shown()).toBe(true);
    expect(label().textContent).toBe('Arrastrar');
    expect(/** @type {HTMLElement} */ (layer()).style.getPropertyValue('--fl-cursor-x')).toBe('50px');
    expect(/** @type {HTMLElement} */ (layer()).style.getPropertyValue('--fl-cursor-y')).toBe('60px');
  });

  it('stays away from a text, a control and a field inside the viewport, and from everything outside it', () => {
    page();
    for (const id of ['#caption', '#next', '#field', '#outside']) {
      move($('#picture'), 10, 10);
      flush();
      expect(shown()).toBe(true);
      move($(id), 12, 12);
      flush();
      expect(shown(), id).toBe(false);
    }
  });

  it('shows nothing for a touch or a pen, and closes when one follows a mouse', () => {
    page();
    for (const pointerType of ['touch', 'pen']) {
      move($('#picture'), 10, 10, pointerType);
      flush();
      expect(shown(), pointerType).toBe(false);
    }
    move($('#picture'), 10, 10);
    flush();
    move($('#picture'), 10, 10, 'touch');
    flush();
    expect(shown()).toBe(false);
  });

  it('shows nothing with reduced motion or on a device without a fine hovering pointer', () => {
    page();
    for (const media of [{ reduce: true }, { fine: false }]) {
      device(media);
      move($('#picture'), 10, 10);
      flush();
      expect(shown(), JSON.stringify(media)).toBe(false);
    }
  });

  it('binds nothing in a browser without the translate property, which could not move the layer', () => {
    // A window of its own: the test's document is bound once for the file, and happy-dom answers each read of CSS
    // with a new object.
    const other = new Window();
    vi.spyOn(other, 'CSS', 'get').mockReturnValue(/** @type {typeof other.CSS} */ (/** @type {unknown} */ ({ supports: () => false })));
    const listen = vi.spyOn(other.document, 'addEventListener');
    const media = vi.spyOn(other, 'matchMedia');
    bindCursor(/** @type {Document} */ (/** @type {unknown} */ (other.document)));
    expect(listen).not.toHaveBeenCalled();
    expect(media).not.toHaveBeenCalled();
    other.close();
  });

  it('binds no pointermove or scroll listeners when no unpinned [data-fl-cursor-layer] exists, and binds once one is added', () => {
    const other = new Window();
    vi.spyOn(other, 'CSS', 'get').mockReturnValue(/** @type {typeof other.CSS} */ (/** @type {unknown} */ ({ supports: () => true })));
    const listen = vi.spyOn(other.document, 'addEventListener');
    const doc = /** @type {Document} */ (/** @type {unknown} */ (other.document));

    bindCursor(doc);
    expect(listen).not.toHaveBeenCalled();

    other.document.body.innerHTML = '<div data-fl-cursor-layer data-fl-pinned="cursor"></div>';
    bindCursor(doc);
    expect(listen).not.toHaveBeenCalled();

    other.document.body.innerHTML = '<div data-fl-cursor-layer><span data-fl-cursor-label data-fl-cursor-text-drag="Drag"></span></div>';
    bindCursor(doc);
    expect(listen.mock.calls.map(([type]) => type)).toContain('pointermove');
    expect(listen.mock.calls.map(([type]) => type)).toContain('scroll');
    other.close();
  });

  it('does not call elementFromPoint on scroll when the cursor layer is missing', () => {
    page();
    move($('#picture'), 10, 10);
    flush();
    $('#layer').remove();
    const under = vi.spyOn(document, 'elementFromPoint');
    document.dispatchEvent(new Event('scroll'));
    flush();
    expect(under).not.toHaveBeenCalled();
  });

  it('closes when the pointer leaves the page', () => {
    page();
    move($('#picture'), 10, 10);
    flush();
    $('#picture').dispatchEvent(new PointerEvent('pointerout', { bubbles: true, pointerType: 'mouse', relatedTarget: null }));
    flush();
    expect(shown()).toBe(false);
  });

  it('reads what lies under a still pointer after a scroll', () => {
    page();
    move($('#picture'), 10, 10);
    flush();
    const under = vi.spyOn(document, 'elementFromPoint').mockImplementation(() => $('#outside'));
    document.dispatchEvent(new Event('scroll'));
    flush();
    expect(under).toHaveBeenCalledWith(10, 10);
    expect(shown()).toBe(false);
  });

  it('leaves a pinned layer alone, shows a label only when the layer carries its text, and does nothing without a layer', () => {
    page({ pinned: true });
    move($('#picture'), 10, 10);
    flush();
    expect(layer().hasAttribute('data-fl-open')).toBe(false);

    reset();
    page({ name: 'view' });
    move($('#picture'), 10, 10);
    flush();
    expect(shown()).toBe(false);

    reset();
    page({ layer: false });
    move($('#picture'), 10, 10);
    expect(() => flush()).not.toThrow();
  });

  it('shows View by a mouse over a card\'s link as a whole, and nothing over a control raised above it', () => {
    cardPage();
    move($('#cover'), 10, 10);
    flush();
    expect(shown()).toBe(true);
    expect(label().textContent).toBe('Ver');

    move($('#more'), 12, 12);
    flush();
    expect(shown()).toBe(false);
  });
});

describe('labelAt', () => {
  it('names the label of the hook a target is in, unless the target is a text, a control or a field inside it', () => {
    page();
    expect(labelAt($('#picture'))).toBe('drag');
    expect(labelAt($('#slide'))).toBe('drag');
    expect(labelAt($('#caption'))).toBeNull();
    expect(labelAt($('#next'))).toBeNull();
    expect(labelAt($('#outside'))).toBeNull();
    expect(labelAt(null)).toBeNull();
  });

  it('names nothing for a hook whose name is no label name', () => {
    page({ name: 'Drag me' });
    expect(labelAt($('#picture'))).toBeNull();
  });

  it('names the label of a hook that is itself a link, while a link inside a hook stays quiet', () => {
    cardPage();
    expect(labelAt($('#cover'))).toBe('view');
    expect(labelAt($('#more'))).toBeNull();
    expect(labelAt($('#slide'))).toBe('drag');
    expect(labelAt($('#credit'))).toBeNull();
  });
});
