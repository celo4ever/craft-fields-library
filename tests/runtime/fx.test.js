// @vitest-environment happy-dom
import { beforeEach, describe, expect, it } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { $, $$, mount, reset } from './fixtures.js';

const BUTTON = '<p id="outside">Text</p>'
  + '<a href="/start" class="px-6 py-3 fx-text-swap" id="btn"><span class="fl-tag">button</span>Get started <svg class="icon" viewBox="0 0 1 1"></svg></a>';

/**
 * @pre el is a built text-swap element.
 * @post Returns its out and in layers.
 * @param {HTMLElement} el
 * @returns {{ out: HTMLElement, inner: HTMLElement }}
 */
function layers(el) {
  return { out: $(':scope > [data-fl-fx-layer="out"]', el), inner: $(':scope > [data-fl-fx-layer="in"]', el) };
}

/**
 * @pre none.
 * @post Dispatches a bubbling mouse event of type on el with relatedTarget.
 * @param {Element} el
 * @param {string} type
 * @param {Element | null} relatedTarget
 * @returns {void}
 */
function mouse(el, type, relatedTarget) {
  el.dispatchEvent(new MouseEvent(type, { bubbles: true, relatedTarget }));
}

beforeEach(() => {
  reset();
});

describe('fx text-swap (N15)', () => {
  it('builds the two layers as structure only, leaving CP annotation chrome in place', () => {
    mount(BUTTON);
    init();
    const el = $('#btn');
    const { out, inner } = layers(el);
    const children = Array.from(el.children);
    expect(children.map((c) => c.getAttribute('data-fl-fx-layer') ?? c.className)).toEqual(['fl-tag', 'out', 'in']);
    expect(out.textContent).toBe('Get started ');
    expect($('svg.icon', out)).toBeTruthy();
    expect(inner.textContent).toBe('Get started ');
    expect(inner.getAttribute('aria-hidden')).toBe('true');
    expect(out.hasAttribute('aria-hidden')).toBe(false);
    // Their place and their slide are the text-swap value's classes on the element (P15).
    expect([el.getAttribute('style'), out.getAttribute('style'), inner.getAttribute('style')]).toEqual([null, null, null]);
    expect([out.className, inner.className]).toEqual(['', '']);
  });

  it('builds once however many times init runs', () => {
    const host = mount(BUTTON);
    init();
    init();
    init(host);
    const el = $('#btn');
    expect($$('[data-fl-fx-layer]', el)).toHaveLength(2);
    expect($$('[data-fl-fx-layer="out"] [data-fl-fx-layer]', el)).toHaveLength(0);
  });

  it('measures how far the layers travel, its height, as the pointer enters, ignoring inner moves', () => {
    mount(BUTTON);
    init();
    const el = $('#btn');
    const { out } = layers(el);
    let height = 48;
    Object.defineProperty(el, 'offsetHeight', { configurable: true, get: () => height });

    mouse(out, 'mouseover', $('#outside'));
    expect(el.style.getPropertyValue('--fl-fx-travel')).toBe('48px');
    height = 60;
    mouse($('svg.icon', out), 'mouseover', out);
    expect(el.style.getPropertyValue('--fl-fx-travel')).toBe('48px');
    mouse(el, 'mouseover', $('#outside'));
    expect(el.style.getPropertyValue('--fl-fx-travel')).toBe('60px');
  });

  it('measures it as the focus enters too, so a keyboard rolls the whole label, ignoring a focus moving inside', () => {
    mount(BUTTON);
    init();
    const el = $('#btn');
    const { out } = layers(el);
    let height = 44;
    Object.defineProperty(el, 'offsetHeight', { configurable: true, get: () => height });

    el.dispatchEvent(new FocusEvent('focusin', { bubbles: true, relatedTarget: $('#outside') }));
    expect(el.style.getPropertyValue('--fl-fx-travel')).toBe('44px');
    height = 52;
    out.dispatchEvent(new FocusEvent('focusin', { bubbles: true, relatedTarget: el }));
    expect(el.style.getPropertyValue('--fl-fx-travel')).toBe('44px');
  });

  it('leaves an empty element and elements without the marker untouched', () => {
    mount('<a class="fx-text-swap" id="empty"></a><a class="btn" id="plain">Plain</a>');
    init();
    expect($('#empty').children).toHaveLength(0);
    expect($('#empty').getAttribute('style')).toBeNull();
    expect($('#plain').innerHTML).toBe('Plain');
  });

  it('removes duplicate id attributes on the cloned in layer and its descendants', () => {
    mount('<a href="/start" class="fx-text-swap" id="btn"><span id="label">Go</span><svg viewBox="0 0 1 1"><defs><linearGradient id="grad"></linearGradient></defs></svg></a>');
    init();
    const el = $('#btn');
    const { out, inner } = layers(el);
    expect(out.querySelector('#label')).not.toBeNull();
    expect(out.querySelector('#grad')).not.toBeNull();
    expect(inner.hasAttribute('id')).toBe(false);
    expect(inner.querySelectorAll('[id]')).toHaveLength(0);
    const ids = $$('[id]').map((node) => node.id);
    expect(new Set(ids).size).toBe(ids.length);
  });
});
