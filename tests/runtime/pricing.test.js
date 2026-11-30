// @vitest-environment happy-dom
import { beforeEach, describe, expect, it } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { showPeriod, shownPeriod } from '../../resources/runtime/pricing.js';
import { $, $$, keyActivate, mount, mouseClick, pricingHtml, reset } from './fixtures.js';

beforeEach(() => {
  reset();
});

/**
 * @pre a pricing block is mounted.
 * @post Returns each period button as `<period>:<aria-pressed>[+active]`, in order.
 * @returns {string[]}
 */
function buttons() {
  return $$('[data-fl-pricing-period]').map((b) => `${b.getAttribute('data-fl-pricing-period')}:${b.getAttribute('aria-pressed')}${b.hasAttribute('data-active') ? '+active' : ''}`);
}

/**
 * @pre a pricing block is mounted.
 * @post Returns the text of every price the visitor sees, plan by plan.
 * @returns {string[]}
 */
function shownPrices() {
  return $$('.price').filter((row) => !row.hidden).map((row) => row.textContent ?? '');
}

describe('pricing (HOOKS.md §13)', () => {
  it('shows the switch only once the runtime runs, keeping the period the markup presses', () => {
    mount(pricingHtml());
    expect($('[data-fl-pricing-switch]').hidden).toBe(true);
    init();
    expect($('[data-fl-pricing-switch]').hidden).toBe(false);
    expect(buttons()).toEqual(['monthly:true+active', 'yearly:false']);
    expect(shownPrices()).toEqual(['$9', '$29', 'Custom']);
  });

  it('starts on the yearly side when the markup presses it, as the editor\'s yearly preview renders it', () => {
    mount(pricingHtml({ pressed: 'yearly' }));
    init();
    expect(buttons()).toEqual(['monthly:false', 'yearly:true+active']);
    expect(shownPrices()).toEqual(['$90', '$290', 'Custom']);
  });

  it('swaps every plan\'s prices on a press, by pointer and by keyboard, and keeps a plan with one price', () => {
    mount(pricingHtml({ yearlyFirst: true }));
    init();
    mouseClick($('[data-fl-pricing-period="yearly"]'));
    expect(buttons()).toEqual(['monthly:false', 'yearly:true+active']);
    expect(shownPrices()).toEqual(['$90', '$290', 'Custom']);

    keyActivate($('[data-fl-pricing-period="monthly"]'));
    expect(buttons()).toEqual(['monthly:true+active', 'yearly:false']);
    expect(shownPrices()).toEqual(['$9', '$29', 'Custom']);
  });

  it('drives each block apart, and a block inserted later once init runs on it', () => {
    const first = mount(pricingHtml());
    init();
    const second = mount(pricingHtml());
    init(second);
    mouseClick($('[data-fl-pricing-period="yearly"]', second));

    expect($('[data-fl-pricing-period="yearly"]', first).getAttribute('aria-pressed')).toBe('false');
    expect($('[data-fl-pricing-switch]', second).hidden).toBe(false);
    expect($$('.price', second).filter((row) => !row.hidden).map((row) => row.textContent)).toEqual(['$90', '$290', 'Custom']);
  });

  it('reads the pressed period, and ignores a period the block has no button for', () => {
    mount(pricingHtml());
    const block = $('[data-fl-pricing]');
    expect(shownPeriod(block)).toBe('monthly');
    showPeriod(block, 'weekly');
    expect(buttons()).toEqual(['monthly:true+active', 'yearly:false']);
    expect(shownPrices()).toEqual(['$9', '$29', 'Custom']);
  });

  it('leaves a block without period buttons as it is', () => {
    mount('<div data-fl-pricing><div data-fl-pricing-switch hidden></div><div class="price" data-fl-pricing-price="yearly" hidden>$90</div></div>');
    init();
    expect($('[data-fl-pricing-switch]').hidden).toBe(true);
    expect($('.price').hidden).toBe(true);
  });
});
