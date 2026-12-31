// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { $, animationHtml, keyActivate, mount, mouseClick, reset } from './fixtures.js';

// A block's animation (HOOKS.md §20, docs/specs/ANIMATIONS.md): a scene in a capsule of its own, with the pause control
// WCAG 2.2.2 asks for.

/**
 * @pre none.
 * @post window.matchMedia answers prefers-reduced-motion: reduce with reduce, (hover: hover) with hover, and anything
 *       else with false.
 * @param {boolean} reduce
 * @param {boolean} [hover]
 * @returns {void}
 */
function reducedMotion(reduce, hover = true) {
  window.matchMedia = /** @type {typeof window.matchMedia} */ (/** @type {unknown} */ (vi.fn((query) => ({
    matches: (reduce && query.includes('prefers-reduced-motion: reduce')) || (hover && query.includes('(hover: hover)')),
    media: query,
    addEventListener() {},
    removeEventListener() {},
  }))));
}

const host = () => $('[data-fl-animation]');
const control = () => $('[data-fl-animation-control]');

beforeEach(() => {
  reset();
  reducedMotion(false);
});

describe('an animation (WCAG 2.2.2)', () => {
  it('attaches the capsule a page inserted without the HTML parser left as a template', () => {
    mount(animationHtml());
    expect(host().shadowRoot).toBeNull();

    init(document);

    expect(host().shadowRoot?.querySelector('.dot')).not.toBeNull();
    expect(host().shadowRoot?.querySelector('style')?.textContent).toBe('.dot { color: red; }');
    expect(host().querySelector('template')).toBeNull();
  });

  it('shows its pause control and plays', () => {
    mount(animationHtml());
    expect(control().hidden).toBe(true);
    expect(host().getAttribute('data-fl-animation')).toBe('');

    init(document);

    expect(control().hidden).toBe(false);
    expect(control().getAttribute('aria-pressed')).toBe('false');
    expect(host().getAttribute('data-fl-animation')).toBe('playing');
  });

  it('pauses and plays again from its control, by pointer and by keyboard', () => {
    mount(animationHtml());
    init(document);

    mouseClick(control());
    expect(control().getAttribute('aria-pressed')).toBe('true');
    expect(control().hasAttribute('data-fl-paused')).toBe(true);
    expect(host().getAttribute('data-fl-animation')).toBe('paused');

    keyActivate(control());
    expect(control().getAttribute('aria-pressed')).toBe('false');
    expect(control().hasAttribute('data-fl-paused')).toBe(false);
    expect(host().getAttribute('data-fl-animation')).toBe('playing');
  });

  it('starts paused for a reader who asks for reduced motion, who can play it', () => {
    reducedMotion(true);
    mount(animationHtml());
    init(document);

    expect(control().getAttribute('aria-pressed')).toBe('true');
    expect(host().getAttribute('data-fl-animation')).toBe('paused');

    mouseClick(control());
    expect(host().getAttribute('data-fl-animation')).toBe('playing');
  });

  it('keeps the reader\'s choice when the runtime starts again, and plays where the preset leaves the control out, unless the reader asks for reduced motion', () => {
    mount(animationHtml());
    init(document);
    mouseClick(control());
    init(document);
    expect(host().getAttribute('data-fl-animation')).toBe('paused');

    reset();
    mount(animationHtml({ control: false }));
    init(document);
    expect(host().getAttribute('data-fl-animation')).toBe('playing');

    reset();
    reducedMotion(true);
    mount(animationHtml({ control: false }));
    init(document);
    expect(host().getAttribute('data-fl-animation')).toBe('paused');
  });
});

describe('an animation that plays on hover (sceneTrigger, docs/specs/ANIMATIONS.md)', () => {
  /**
   * @pre target is an element of the page.
   * @post A pointer moved from outside onto target, or off it to related, as a browser fires it.
   * @param {Element} target
   * @param {'pointerover' | 'pointerout' | 'focusin' | 'focusout'} type
   * @param {Element | null} [related]
   * @returns {void}
   */
  const fire = (target, type, related = null) => { target.dispatchEvent(new FocusEvent(type, { bubbles: true, relatedTarget: related })); };

  it('stands still with its control hidden, plays while the pointer is on its box, and pauses when it leaves', () => {
    mount(animationHtml({ trigger: 'hover' }));
    init(document);

    expect(host().getAttribute('data-fl-animation')).toBe('paused');
    expect(control().hidden).toBe(true);
    fire(host(), 'pointerover');
    expect(host().getAttribute('data-fl-animation')).toBe('playing');
    fire(host(), 'pointerout', document.body);
    expect(host().getAttribute('data-fl-animation')).toBe('paused');
  });

  it('plays on its item\'s hover or focus, stays playing while the pointer moves inside it, and pauses when both leave', () => {
    mount(animationHtml({ trigger: 'item', item: true }));
    init(document);
    const link = $('a[href="#more"]');

    expect(host().getAttribute('data-fl-animation')).toBe('paused');
    fire(link, 'pointerover');
    expect(host().getAttribute('data-fl-animation')).toBe('playing');
    fire(link, 'pointerout', host());
    expect(host().getAttribute('data-fl-animation')).toBe('playing');
    fire(link, 'pointerout', $('a[href="#out"]'));
    expect(host().getAttribute('data-fl-animation')).toBe('paused');
    fire(link, 'focusin');
    expect(host().getAttribute('data-fl-animation')).toBe('playing');
    fire(link, 'focusout', $('a[href="#out"]'));
    expect(host().getAttribute('data-fl-animation')).toBe('paused');
  });

  it('plays as when it always plays without a pointer that hovers, its control shown', () => {
    reducedMotion(false, false);
    mount(animationHtml({ trigger: 'item', item: true }));
    init(document);

    expect(host().getAttribute('data-fl-animation')).toBe('playing');
    expect(control().hidden).toBe(false);
  });

  it('starts paused with its control pressed for a reader who asks for reduced motion, whom a hover does not play', () => {
    reducedMotion(true);
    mount(animationHtml({ trigger: 'hover' }));
    init(document);
    fire(host(), 'pointerover');

    expect(host().getAttribute('data-fl-animation')).toBe('paused');
    expect(control().hidden).toBe(false);
    expect(control().getAttribute('aria-pressed')).toBe('true');
  });
});

