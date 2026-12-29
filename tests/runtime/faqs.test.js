// @vitest-environment happy-dom
import { beforeEach, describe, expect, it } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { $, $$, faqsHtml, keyActivate, mount, mouseClick, reset } from './fixtures.js';

/**
 * @pre blockId and n name an item of a mounted FAQs module.
 * @post Returns that item's toggle button and panel.
 * @param {string} blockId
 * @param {number} n
 * @returns {{ button: HTMLElement, panel: HTMLElement }}
 */
function item(blockId, n) {
  return { button: $(`[aria-controls="fl-faqs-${blockId}-panel-${n}"]`), panel: $(`#fl-faqs-${blockId}-panel-${n}`) };
}

/**
 * @pre parts come from item().
 * @post Fails unless the item is marked open: the button expanded, the panel shown to assistive technology and
 *       carrying data-fl-open; the runtime writes no look (HOOKS.md §2).
 * @param {{ button: HTMLElement, panel: HTMLElement }} parts
 * @returns {void}
 */
function expectExpanded({ button, panel }) {
  expect(button.getAttribute('aria-expanded')).toBe('true');
  expect(panel.getAttribute('aria-hidden')).toBe('false');
  expect(panel.hasAttribute('data-fl-open')).toBe(true);
  expect(panel.hasAttribute('inert')).toBe(false);
  expect(panel.className).toBe('panel');
  expect(panel.getAttribute('style')).toBeNull();
}

/**
 * @pre parts come from item().
 * @post Fails unless the item is marked closed (the mirror of expectExpanded).
 * @param {{ button: HTMLElement, panel: HTMLElement }} parts
 * @returns {void}
 */
function expectCollapsed({ button, panel }) {
  expect(button.getAttribute('aria-expanded')).toBe('false');
  expect(panel.getAttribute('aria-hidden')).toBe('true');
  expect(panel.hasAttribute('data-fl-open')).toBe(false);
  expect(panel.className).toBe('panel');
}

beforeEach(() => {
  reset();
});

describe('faqs accordion', () => {
  it('opens and closes an item by its marks, from the button and the keyboard', () => {
    mount(faqsHtml('11'));
    init();
    const first = item('11', 1);
    expectCollapsed(first);

    mouseClick(first.button);
    expectExpanded(first);
    mouseClick(first.button);
    expectCollapsed(first);
    keyActivate(first.button);
    expectExpanded(first);
  });

  it('keeps items independent, as v1 (not exclusive)', () => {
    mount(faqsHtml('11'));
    init();
    mouseClick(item('11', 1).button);
    mouseClick(item('11', 2).button);
    expect(item('11', 1).button.getAttribute('aria-expanded')).toBe('true');
    expect(item('11', 2).button.getAttribute('aria-expanded')).toBe('true');
    expectCollapsed(item('11', 3));
  });

  it('keeps two FAQ modules on one page apart (N6)', () => {
    mount(faqsHtml('11') + faqsHtml('12'));
    init();
    const ids = $$('[id]').map((el) => el.id);
    expect(new Set(ids).size).toBe(ids.length);

    mouseClick(item('12', 1).button);
    expectExpanded(item('12', 1));
    expectCollapsed(item('11', 1));
    mouseClick(item('11', 1).button);
    expectExpanded(item('11', 1));
    expectExpanded(item('12', 1));
  });

  it('opens the right panel in the second column of two-columns, numbered on from the first', () => {
    mount(faqsHtml('20', 5, 'two-columns'));
    init();
    const secondColumn = $$('.col')[1];
    if (secondColumn === undefined) {
      throw new Error('fixture lost the second column');
    }
    const firstInSecond = $('[data-fl-faq-toggle]', secondColumn);
    expect(firstInSecond.getAttribute('aria-controls')).toBe('fl-faqs-20-panel-4');
    mouseClick(firstInSecond);
    expectExpanded(item('20', 4));
    expectCollapsed(item('20', 1));
  });

  it('toggles once per click however many times init runs', () => {
    const host = mount(faqsHtml('11'));
    init();
    init();
    init(host);
    mouseClick(item('11', 1).button);
    expectExpanded(item('11', 1));
  });

  it('drives markup inserted after init without another init', () => {
    init();
    mount(faqsHtml('30'));
    mouseClick(item('30', 2).button);
    expectExpanded(item('30', 2));
  });

  it('ignores a toggle whose panel is missing', () => {
    mount('<button type="button" aria-expanded="false" aria-controls="nope" data-fl-faq-toggle>Q</button>');
    init();
    const button = $('[data-fl-faq-toggle]');
    expect(() => mouseClick(button)).not.toThrow();
    expect(button.getAttribute('aria-expanded')).toBe('false');
  });

  it('sets inert when closing a panel and removes it when opening', () => {
    mount(faqsHtml('40', 1));
    init();
    const first = item('40', 1);
    mouseClick(first.button);
    expectExpanded(first);
    mouseClick(first.button);
    expectCollapsed(first);
    expect(first.panel.hasAttribute('inert')).toBe(true);
    mouseClick(first.button);
    expectExpanded(first);
  });
});
