// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { revealTab, showTab, shownTab } from '../../resources/runtime/tabs.js';
import { $, $$, keyActivate, mount, mouseClick, movePointer, pointer, reset, tabsHtml, touchTap } from './fixtures.js';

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
 * @post Reports a size change of every watched element, as a breakpoint that changes their layout does.
 * @returns {void}
 */
function resize() {
  onResize?.([...observed].map((target) => /** @type {ResizeObserverEntry} */ (/** @type {unknown} */ ({ target }))), /** @type {ResizeObserver} */ (/** @type {unknown} */ (null)));
}

/**
 * @pre root holds one tab group made by tabsHtml with shape 'accordion'.
 * @post Returns the group's header whose key is key.
 * @param {string} key
 * @param {ParentNode} [root]
 * @returns {HTMLElement}
 */
function header(key, root = document) {
  return $(`[data-fl-tab-header="${key}"]`, root);
}

/**
 * @pre root holds one tab group made by tabsHtml.
 * @post Returns the group's trigger whose key is key.
 * @param {string} key
 * @param {ParentNode} [root]
 * @returns {HTMLElement}
 */
function tab(key, root = document) {
  return $(`[data-fl-tab="${key}"]`, root);
}

/**
 * @pre root holds one tab group made by tabsHtml with shape 'steps'.
 * @post Returns the group's panel whose key is key.
 * @param {string} key
 * @param {ParentNode} [root]
 * @returns {HTMLElement}
 */
function panel(key, root = document) {
  return $(`[data-fl-tab-panel="${key}"]`, root);
}

/**
 * @pre keys are the group's trigger keys, in order; active is one of them.
 * @post Fails unless exactly active is shown: its trigger selected, in the tab sequence and data-active; the
 *       others unselected, out of the sequence and without data-active; when withPanels, only active's panel
 *       visible and data-active.
 * @param {string[]} keys
 * @param {string} active
 * @param {{ root?: ParentNode, withPanels?: boolean }} [options]
 * @returns {void}
 */
function expectActive(keys, active, options = {}) {
  const { root = document, withPanels = true } = options;
  for (const key of keys) {
    const on = key === active;
    const trigger = tab(key, root);
    expect(trigger.getAttribute('aria-selected')).toBe(on ? 'true' : 'false');
    expect(trigger.getAttribute('tabindex')).toBe(on ? '0' : '-1');
    expect(trigger.getAttribute('data-active')).toBe(on ? '' : null);
    if (withPanels) {
      expect(panel(key, root).hasAttribute('hidden')).toBe(!on);
      expect(panel(key, root).getAttribute('data-active')).toBe(on ? '' : null);
    }
  }
}

/**
 * @pre none.
 * @post Dispatches a bubbling, cancelable keydown of key on el and returns it.
 * @param {Element} el
 * @param {string} key
 * @param {KeyboardEventInit} [init]
 * @returns {KeyboardEvent}
 */
function keydown(el, key, init = {}) {
  const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true, ...init });
  el.dispatchEvent(event);
  return event;
}

/**
 * @pre none.
 * @post window.matchMedia answers `matches` for every query until the mocks are restored.
 * @param {boolean} matches
 * @returns {void}
 */
function canHover(matches) {
  vi.spyOn(window, 'matchMedia').mockImplementation((query) => /** @type {MediaQueryList} */ (/** @type {unknown} */ ({
    matches,
    media: query,
  })));
}

const STEPS = ['discover', 'design', 'develop'];
const BENEFITS = ['modular', 'easy', 'grow'];

beforeEach(() => {
  reset();
});

afterEach(() => {
  vi.restoreAllMocks();
});

describe('tabs start state', () => {
  it('starts on the first trigger when the markup names no key', () => {
    mount(tabsHtml());
    init();
    expectActive(STEPS, 'discover');
  });

  it('starts on data-fl-tabs-default, falling back to the first trigger when it names none', () => {
    mount(tabsHtml({ id: 'a', defaultKey: 'design' }) + tabsHtml({ id: 'b', defaultKey: 'nope' }));
    init();
    expectActive(STEPS, 'design', { root: $('#a') });
    expectActive(STEPS, 'discover', { root: $('#b') });
  });

  it('keeps the state the template rendered, which wins over data-fl-tabs-default', () => {
    mount(tabsHtml({ active: 'develop', defaultKey: 'design' }));
    init();
    expectActive(STEPS, 'develop');
  });
});

describe('tabs ARIA wiring', () => {
  it('wires the tab list, tabs and panels, with ids from the root id', () => {
    mount(tabsHtml({ id: 'fl-steps-12' }));
    init();
    expect($('.steps-list').getAttribute('role')).toBe('tablist');
    expect($('.steps').hasAttribute('role')).toBe(false);
    STEPS.forEach((key, i) => {
      const trigger = tab(key);
      const own = panel(key);
      expect(trigger.getAttribute('role')).toBe('tab');
      expect(trigger.id).toBe(`fl-steps-12-tab-${i + 1}`);
      expect(own.id).toBe(`fl-steps-12-panel-${i + 1}`);
      expect(trigger.getAttribute('aria-controls')).toBe(own.id);
      expect(own.getAttribute('role')).toBe('tabpanel');
      expect(own.getAttribute('aria-labelledby')).toBe(trigger.id);
      expect(own.getAttribute('tabindex')).toBe('0');
    });
  });

  it('keeps the ids, tab list role and panel tabindex the markup gives', () => {
    mount('<div data-fl-tabs><div role="tablist" aria-label="Steps" class="list"><div class="wrap">'
      + '<button type="button" id="mine" data-fl-tab="a">A</button><button type="button" data-fl-tab="b">B</button>'
      + '</div></div><div id="pa" tabindex="-1" data-fl-tab-panel="a">A</div><div data-fl-tab-panel="b">B</div></div>');
    init();
    expect($('.list').getAttribute('role')).toBe('tablist');
    expect($('.wrap').hasAttribute('role')).toBe(false);
    expect(tab('a').id).toBe('mine');
    expect(tab('a').getAttribute('aria-controls')).toBe('pa');
    expect(panel('a').getAttribute('aria-labelledby')).toBe('mine');
    expect(panel('a').getAttribute('tabindex')).toBe('-1');
    expect(panel('b').getAttribute('tabindex')).toBe('0');
  });

  it('numbers the id base of each root without an id, once per group', () => {
    mount(tabsHtml() + tabsHtml({ shape: 'items' }));
    init();
    const [steps, items] = $$('[data-fl-tabs]');
    if (steps === undefined || items === undefined) {
      throw new Error('fixture lost a group');
    }
    const stepsBase = /^(fl-tabs-\d+)-tab-1$/.exec(tab('discover', steps).id)?.[1];
    const itemsBase = /^(fl-tabs-\d+)-tab-1$/.exec(tab('modular', items).id)?.[1];
    expect(stepsBase).toBeDefined();
    expect(itemsBase).toBeDefined();
    expect(itemsBase).not.toBe(stepsBase);
    expect(steps.hasAttribute('id')).toBe(false);
    expect(tab('develop', steps).id).toBe(`${stepsBase}-tab-3`);
    expect(panel('develop', steps).id).toBe(`${stepsBase}-panel-3`);
    mouseClick(tab('develop', steps));
    expect(tab('develop', steps).id).toBe(`${stepsBase}-tab-3`);
  });

  it('skips an id the document already holds', () => {
    mount('<p id="g-tab-1">taken</p><p id="g-panel-2">taken</p>' + tabsHtml({ id: 'g' }));
    init();
    expect(tab('discover').id).toBe('g-tab-1-2');
    expect(panel('design').id).toBe('g-panel-2-2');
    expect(tab('design').getAttribute('aria-controls')).toBe('g-panel-2-2');
    const ids = $$('[id]').map((el) => el.id);
    expect(new Set(ids).size).toBe(ids.length);
  });

  it('lists every panel of a key in aria-controls and shows them together', () => {
    mount('<div id="g" data-fl-tabs><div class="list"><button type="button" data-fl-tab="a">A</button><button type="button" data-fl-tab="b">B</button></div>'
      + '<div class="text" data-fl-tab-panel="a">A text</div><div class="text" data-fl-tab-panel="b">B text</div>'
      + '<div class="media" data-fl-tab-panel="a">A media</div><div class="media" data-fl-tab-panel="b">B media</div></div>');
    init();
    expect(tab('a').getAttribute('aria-controls')).toBe('g-panel-1 g-panel-1-2');
    expect($('.media[data-fl-tab-panel="a"]').id).toBe('g-panel-1-2');
    expect($('.media[data-fl-tab-panel="a"]').getAttribute('aria-labelledby')).toBe(tab('a').id);
    mouseClick(tab('b'));
    for (const el of $$('[data-fl-tab-panel="a"]')) {
      expect(el.hasAttribute('hidden')).toBe(true);
    }
    for (const el of $$('[data-fl-tab-panel="b"]')) {
      expect(el.hasAttribute('hidden')).toBe(false);
      expect(el.hasAttribute('data-active')).toBe(true);
    }
  });

  it('gives no tablist role to a container that also holds panels', () => {
    mount('<div id="g" data-fl-tabs><button type="button" data-fl-tab="a">A</button><div data-fl-tab-panel="a">A</div>'
      + '<button type="button" data-fl-tab="b">B</button><div data-fl-tab-panel="b">B</div></div>');
    init();
    expect($('#g').hasAttribute('role')).toBe(false);
    expect(tab('a').getAttribute('role')).toBe('tab');
    expect(panel('b').hasAttribute('hidden')).toBe(true);
  });

  it('ignores a second trigger of a key, a panel of no key and a panel hook on a trigger', () => {
    mount('<div data-fl-tabs><div class="list"><button type="button" id="t1" data-fl-tab="a">A</button>'
      + '<button type="button" id="dup" data-fl-tab="a">A again</button><button type="button" id="t2" data-fl-tab="b" data-fl-tab-panel="b">B</button></div>'
      + '<div id="orphan" data-fl-tab-panel="zzz">Orphan</div></div>');
    init();
    expect($('#dup').hasAttribute('role')).toBe(false);
    expect($('#t2').hasAttribute('hidden')).toBe(false);
    expect($('#t2').getAttribute('role')).toBe('tab');
    expect($('#t2').hasAttribute('aria-controls')).toBe(false);
    expect($('#orphan').hasAttribute('hidden')).toBe(false);
    expect($('#orphan').hasAttribute('role')).toBe(false);
    mouseClick($('#dup'));
    expect($('#t1').getAttribute('aria-selected')).toBe('true');
  });
});

describe('tabs pointer activation', () => {
  it('activates on click and on keyboard activation of a button', () => {
    mount(tabsHtml());
    init();
    mouseClick(tab('design'));
    expectActive(STEPS, 'design');
    keyActivate(tab('develop'));
    expectActive(STEPS, 'develop');
    touchTap(tab('discover'));
    expectActive(STEPS, 'discover');
  });

  it('activates an item on a click anywhere inside it', () => {
    mount(tabsHtml({ shape: 'items' }));
    init();
    mouseClick($('.item-text', tab('grow')));
    expectActive(BENEFITS, 'grow', { withPanels: false });
  });
});

describe('tabs keyboard', () => {
  it('moves focus and activates with the arrow keys, wrapping at both ends', () => {
    mount(tabsHtml());
    init();
    tab('discover').focus();
    for (const [key, expected] of /** @type {[string, string][]} */ ([
      ['ArrowRight', 'design'], ['ArrowDown', 'develop'], ['ArrowRight', 'discover'],
      ['ArrowLeft', 'develop'], ['ArrowUp', 'design'], ['ArrowUp', 'discover'],
    ])) {
      const event = keydown(/** @type {Element} */ (document.activeElement), key);
      expect(event.defaultPrevented).toBe(true);
      expect(document.activeElement).toBe(tab(expected));
      expectActive(STEPS, expected);
    }
  });

  it('jumps to the first and last trigger with Home and End', () => {
    mount(tabsHtml({ active: 'design' }));
    init();
    tab('design').focus();
    expect(keydown(tab('design'), 'End').defaultPrevented).toBe(true);
    expect(document.activeElement).toBe(tab('develop'));
    expectActive(STEPS, 'develop');
    keydown(tab('develop'), 'Home');
    expect(document.activeElement).toBe(tab('discover'));
    expectActive(STEPS, 'discover');
  });

  it('activates an item on Enter and Space, and leaves a button to its own click', () => {
    mount(tabsHtml({ shape: 'items' }) + tabsHtml({ id: 's' }));
    init();
    expect(keydown(tab('easy'), 'Enter').defaultPrevented).toBe(true);
    expectActive(BENEFITS, 'easy', { withPanels: false });
    expect(keydown(tab('grow'), ' ').defaultPrevented).toBe(true);
    expectActive(BENEFITS, 'grow', { withPanels: false });

    const button = tab('design', $('#s'));
    expect(keydown(button, 'Enter').defaultPrevented).toBe(false);
    expect(keydown(button, ' ').defaultPrevented).toBe(false);
    expectActive(STEPS, 'discover', { root: $('#s') });
    keyActivate(button);
    expectActive(STEPS, 'design', { root: $('#s') });
  });

  it('leaves keys alone on content inside a trigger, with a modifier, and that it does not handle', () => {
    mount('<div data-fl-tabs><div class="list"><div data-fl-tab="a"><a href="/a" id="inner">More</a></div><div data-fl-tab="b">B</div></div></div>');
    init();
    expect(keydown($('#inner'), 'ArrowRight').defaultPrevented).toBe(false);
    expect(keydown($('#inner'), 'Enter').defaultPrevented).toBe(false);
    expect(keydown(tab('a'), 'ArrowRight', { altKey: true }).defaultPrevented).toBe(false);
    expect(keydown(tab('a'), 'ArrowRight', { metaKey: true }).defaultPrevented).toBe(false);
    expect(keydown(tab('a'), 'Tab').defaultPrevented).toBe(false);
    expect(keydown(tab('a'), 'PageDown').defaultPrevented).toBe(false);
    expect(tab('a').getAttribute('aria-selected')).toBe('true');
  });

  it('skips a trigger that is not rendered', () => {
    mount(tabsHtml());
    tab('design').style.display = 'none';
    init();
    tab('discover').focus();
    keydown(tab('discover'), 'ArrowRight');
    expect(document.activeElement).toBe(tab('develop'));
    keydown(tab('develop'), 'ArrowLeft');
    expect(document.activeElement).toBe(tab('discover'));
    expectActive(STEPS, 'discover');
  });

  it('swaps Left and Right in a right-to-left context', () => {
    mount(`<div dir="rtl">${tabsHtml()}</div>`);
    init();
    tab('discover').focus();
    keydown(tab('discover'), 'ArrowLeft');
    expect(document.activeElement).toBe(tab('design'));
    keydown(tab('design'), 'ArrowRight');
    expect(document.activeElement).toBe(tab('discover'));
    keydown(tab('discover'), 'ArrowDown');
    expect(document.activeElement).toBe(tab('design'));
  });
});

describe('tabs items without panels (Benefits)', () => {
  it('makes each item a tab of the row, marking the active item and hiding none', () => {
    mount(tabsHtml({ shape: 'items' }));
    init();
    expect($('.benefits').getAttribute('role')).toBe('tablist');
    for (const key of BENEFITS) {
      expect(tab(key).getAttribute('role')).toBe('tab');
      expect(tab(key).hasAttribute('aria-controls')).toBe(false);
    }
    expectActive(BENEFITS, 'modular', { withPanels: false });
    tab('modular').focus();
    keydown(tab('modular'), 'ArrowRight');
    expect(document.activeElement).toBe(tab('easy'));
    expectActive(BENEFITS, 'easy', { withPanels: false });
    expect($$('[hidden]')).toHaveLength(0);
  });
});

describe('tabs hover activation', () => {
  it('activates on mouse and pen hover when the group asks for it, without moving focus', () => {
    canHover(true);
    mount(tabsHtml({ shape: 'items', activate: 'hover' }));
    init();
    tab('modular').focus();
    movePointer(tab('modular'), $('.item-title', tab('grow')));
    expectActive(BENEFITS, 'grow', { withPanels: false });
    expect(document.activeElement).toBe(tab('modular'));
    pointer(tab('easy'), 'pointerover', { pointerType: 'pen' });
    expectActive(BENEFITS, 'easy', { withPanels: false });
    movePointer(tab('easy'), null);
    expectActive(BENEFITS, 'easy', { withPanels: false });
  });

  it('keeps click and keyboard working, and ignores touch pointers', () => {
    canHover(true);
    mount(tabsHtml({ shape: 'items', activate: 'hover' }));
    init();
    pointer(tab('grow'), 'pointerover', { pointerType: 'touch' });
    expectActive(BENEFITS, 'modular', { withPanels: false });
    touchTap(tab('grow'));
    expectActive(BENEFITS, 'grow', { withPanels: false });
    keydown(tab('grow'), 'Home');
    expectActive(BENEFITS, 'modular', { withPanels: false });
  });

  it('ignores hover where the primary pointer cannot hover', () => {
    canHover(false);
    mount(tabsHtml({ shape: 'items', activate: 'hover' }));
    init();
    movePointer(null, tab('easy'));
    expectActive(BENEFITS, 'modular', { withPanels: false });
    mouseClick(tab('easy'));
    expectActive(BENEFITS, 'easy', { withPanels: false });
  });

  it('ignores hover on a group that does not ask for it', () => {
    canHover(true);
    mount(tabsHtml());
    init();
    movePointer(null, tab('develop'));
    expectActive(STEPS, 'discover');
  });
});

describe('tabs init', () => {
  it('binds once and keeps the active key and the DOM untouched however many times init runs', () => {
    const host = mount(tabsHtml({ id: 's' }));
    init();
    mouseClick(tab('develop'));
    const listen = vi.spyOn(document, 'addEventListener');
    const observer = new MutationObserver(() => {});
    observer.observe(host, { attributes: true, subtree: true, childList: true });
    init();
    init(document);
    init(host);
    init($('#s'));
    const records = observer.takeRecords();
    observer.disconnect();
    expect(listen).not.toHaveBeenCalled();
    expect(records).toHaveLength(0);
    expectActive(STEPS, 'develop');
  });

  it('keeps two groups on one page apart, with unique ids', () => {
    mount(tabsHtml({ id: 'one' }) + tabsHtml({ id: 'two' }) + tabsHtml({ shape: 'items' }));
    init();
    const ids = $$('[id]').map((el) => el.id);
    expect(new Set(ids).size).toBe(ids.length);
    mouseClick(tab('develop', $('#two')));
    expectActive(STEPS, 'discover', { root: $('#one') });
    expectActive(STEPS, 'develop', { root: $('#two') });
    tab('discover', $('#one')).focus();
    keydown(tab('discover', $('#one')), 'End');
    expectActive(STEPS, 'develop', { root: $('#one') });
    expectActive(BENEFITS, 'modular', { withPanels: false });
  });

  it('keeps a group nested in a panel to itself', () => {
    mount('<div id="outer" data-fl-tabs><div class="list"><button type="button" data-fl-tab="x">X</button><button type="button" data-fl-tab="y">Y</button></div>'
      + `<div data-fl-tab-panel="x">${tabsHtml({ id: 'inner' })}</div><div data-fl-tab-panel="y">Y</div></div>`);
    init();
    const inner = $('#inner');
    expect($$('[role="tab"]', $('#outer > .list'))).toHaveLength(2);
    expect(tab('discover', inner).id).toBe('inner-tab-1');
    expect(tab('x').getAttribute('aria-controls')).toBe('outer-panel-1');
    mouseClick(tab('design', inner));
    expectActive(STEPS, 'design', { root: inner });
    expect(tab('x').getAttribute('aria-selected')).toBe('true');
    tab('design', inner).focus();
    keydown(tab('design', inner), 'End');
    expect(document.activeElement).toBe(tab('develop', inner));
    expect(tab('x').getAttribute('aria-selected')).toBe('true');
  });

  it('activates the item around a nested group when a trigger inside it is clicked', () => {
    mount('<div id="outer" data-fl-tabs><div data-fl-tab="x">X</div>'
      + `<div data-fl-tab="y">${tabsHtml({ id: 'inner' })}</div></div>`);
    init();
    expect(tab('x').getAttribute('aria-selected')).toBe('true');
    mouseClick(tab('design', $('#inner')));
    expect(tab('y').getAttribute('aria-selected')).toBe('true');
    expectActive(STEPS, 'design', { root: $('#inner') });
  });

  it('drives a group inserted after init on its first click', () => {
    init();
    mount(tabsHtml({ id: 'late' }));
    mouseClick(tab('design'));
    expectActive(STEPS, 'design');
    expect(tab('design').id).toBe('late-tab-2');
  });

  it('leaves a group without triggers untouched', () => {
    mount('<div data-fl-tabs id="empty"><div data-fl-tab-panel="a">A</div></div>');
    expect(() => init()).not.toThrow();
    expect($('[data-fl-tab-panel]').hasAttribute('hidden')).toBe(false);
    expect($('[data-fl-tab-panel]').hasAttribute('role')).toBe(false);
  });
});

describe('tabs as an accordion (headers)', () => {
  it('wires the headers beside the tabs while the tab list renders', () => {
    mount(tabsHtml({ shape: 'accordion', id: 't' }));
    init();
    expectActive(STEPS, 'discover');
    STEPS.forEach((key, i) => {
      const own = header(key);
      expect(own.id).toBe(`t-header-${i + 1}`);
      expect(own.getAttribute('aria-controls')).toBe(panel(key).id);
      expect(own.getAttribute('aria-expanded')).toBe(i === 0 ? 'true' : 'false');
      expect(own.getAttribute('aria-disabled')).toBe(i === 0 ? 'true' : null);
      expect(panel(key).getAttribute('role')).toBe('tabpanel');
      expect(panel(key).getAttribute('aria-labelledby')).toBe(tab(key).id);
    });
  });

  it('becomes an accordion where only the headers render, and opens a panel on a header click', () => {
    mount(tabsHtml({ shape: 'accordion', id: 't' }));
    $('.steps-list').style.display = 'none';
    init();
    for (const key of STEPS) {
      expect(panel(key).getAttribute('role')).toBe('region');
      expect(panel(key).getAttribute('aria-labelledby')).toBe(header(key).id);
      expect(panel(key).hasAttribute('tabindex')).toBe(false);
    }
    mouseClick(header('develop'));
    expectActive(STEPS, 'develop');
    expect(header('develop').getAttribute('aria-expanded')).toBe('true');
    expect(header('develop').getAttribute('aria-disabled')).toBe('true');
    expect(header('develop').hasAttribute('data-active')).toBe(true);
    expect(header('discover').getAttribute('aria-expanded')).toBe('false');
    expect(header('discover').hasAttribute('aria-disabled')).toBe(false);
    mouseClick(header('develop'));
    expectActive(STEPS, 'develop');
  });

  it('switches mode when the tab list changes size, keeping the open key', () => {
    mount(tabsHtml({ shape: 'accordion', id: 't' }));
    init();
    mouseClick(tab('design'));
    $('.steps-list').style.display = 'none';
    resize();
    expect(panel('design').getAttribute('role')).toBe('region');
    expectActive(STEPS, 'design');
    $('.steps-list').style.display = '';
    resize();
    expect(panel('design').getAttribute('role')).toBe('tabpanel');
    expect(panel('design').getAttribute('tabindex')).toBe('0');
    expectActive(STEPS, 'design');
  });

  it('ignores a header whose key names no trigger, and arrow keys on a header', () => {
    mount(tabsHtml({ shape: 'accordion' }));
    $('.items').insertAdjacentHTML('beforeend', '<h3><button type="button" class="stray" data-fl-tab-header="nope">?</button></h3>');
    init();
    mouseClick($('.stray'));
    expectActive(STEPS, 'discover');
    expect($('.stray').hasAttribute('aria-expanded')).toBe(false);
    const event = new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true, cancelable: true });
    header('discover').dispatchEvent(event);
    expect(event.defaultPrevented).toBe(false);
    expectActive(STEPS, 'discover');
  });
});

describe('tabs list orientation', () => {
  it('marks a tab list laid out as a column vertical, and drops it when the list turns into a row', () => {
    mount(tabsHtml({ active: 'discover' }));
    $('.steps-list').style.flexDirection = 'column';
    init();
    expect($('.steps-list').getAttribute('aria-orientation')).toBe('vertical');
    $('.steps-list').style.flexDirection = 'row';
    resize();
    expect($('.steps-list').hasAttribute('aria-orientation')).toBe(false);
  });
});

describe('tabs panel tab stop (WAI-ARIA tabs)', () => {
  it('makes a panel a tab stop only when its first content takes no focus', () => {
    mount('<div data-fl-tabs><div class="list"><button type="button" data-fl-tab="a">A</button><button type="button" data-fl-tab="b">B</button>'
      + '<button type="button" data-fl-tab="c">C</button><button type="button" data-fl-tab="d">D</button></div>'
      + '<div data-fl-tab-panel="a"><div><a href="#x">First a link</a> then text</div></div>'
      + '<div data-fl-tab-panel="b"><img src="data:," alt="Media first"><a href="#y">A link</a></div>'
      + '<div data-fl-tab-panel="c">  <p>Text first</p><button type="button">Go</button></div>'
      + '<div data-fl-tab-panel="d"></div></div>');
    init();
    expect(panel('a').hasAttribute('tabindex')).toBe(false);
    expect(panel('b').getAttribute('tabindex')).toBe('0');
    expect(panel('c').getAttribute('tabindex')).toBe('0');
    expect(panel('d').getAttribute('tabindex')).toBe('0');
  });
});

describe('tabs editor helpers', () => {
  it('shows a key on request and reports the key a group shows', () => {
    mount(tabsHtml({ id: 'g' }));
    init();
    expect(shownTab($('#g'))).toBe('discover');
    showTab($('#g'), 'develop');
    expectActive(STEPS, 'develop');
    expect(shownTab($('#g'))).toBe('develop');
    showTab($('#g'), 'nope');
    expectActive(STEPS, 'develop');
  });

  it('reveals the panels around an element, the outer group first', () => {
    mount(`<div id="outer" data-fl-tabs><div class="list"><button type="button" data-fl-tab="x">X</button><button type="button" data-fl-tab="y">Y</button></div>`
      + `<div data-fl-tab-panel="x">X</div><div data-fl-tab-panel="y">${tabsHtml({ id: 'inner' })}</div></div>`);
    init();
    revealTab($('p', panel('develop', $('#inner'))));
    expect(shownTab($('#outer'))).toBe('y');
    expectActive(STEPS, 'develop', { root: $('#inner') });
    revealTab($('.list'));
    expect(shownTab($('#outer'))).toBe('y');
  });

  it('stops watching a tab list that left the document', () => {
    mount(tabsHtml({ id: 'gone' }));
    init();
    const list = $('.steps-list');
    expect(observed.has(list)).toBe(true);
    reset();
    resize();
    expect(observed.has(list)).toBe(false);
  });

  it('shows a shared panel for every tab key listed in data-fl-tab-panel', () => {
    mount('<div id="shared" data-fl-tabs>'
      + '<div class="list">'
      + '<button type="button" data-fl-tab="1">One</button>'
      + '<button type="button" data-fl-tab="2">Two</button>'
      + '<button type="button" data-fl-tab="3">Three</button>'
      + '</div>'
      + '<div id="p12" data-fl-tab-panel="1 2">Shared 1 &amp; 2</div>'
      + '<div id="p3" data-fl-tab-panel="3" hidden>Only 3</div>'
      + '</div>');
    init();
    expect($('#p12').hasAttribute('hidden')).toBe(false);
    expect($('#p12').hasAttribute('data-active')).toBe(true);
    expect($('#p3').hasAttribute('hidden')).toBe(true);

    showTab($('#shared'), '2');
    expect($('#p12').hasAttribute('hidden')).toBe(false);
    expect($('#p12').hasAttribute('data-active')).toBe(true);
    expect($('#p3').hasAttribute('hidden')).toBe(true);

    showTab($('#shared'), '3');
    expect($('#p12').hasAttribute('hidden')).toBe(true);
    expect($('#p12').hasAttribute('data-active')).toBe(false);
    expect($('#p3').hasAttribute('hidden')).toBe(false);
    expect($('#p3').hasAttribute('data-active')).toBe(true);
  });
});
