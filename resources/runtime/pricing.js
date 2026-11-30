import { bindOnce, closestTo, queryAll } from './dom.js';

const PRICING = '[data-fl-pricing]';
const SWITCH = '[data-fl-pricing-switch]';
const PERIOD = '[data-fl-pricing-period]';
const PRICE = '[data-fl-pricing-price]';

/**
 * @pre none.
 * @post One delegated click handler drives every pricing block's billing switch in doc, present or inserted later: a
 *       press on a period button shows that period (showPeriod()). A key press reaches it as the button's click.
 * @param {Document} doc
 * @returns {void}
 */
export function bindPricing(doc) {
  bindOnce(doc, 'pricing', () => {
    doc.addEventListener('click', (event) => {
      const button = closestTo(event.target, PERIOD);
      const block = button?.closest(PRICING) ?? null;
      if (button !== null && block !== null) {
        showPeriod(block, button.getAttribute('data-fl-pricing-period') ?? '');
      }
    });
  });
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Every pricing block under root (root included) with a period button shows the period its markup presses
 *       (shownPeriod()), and its switch is no longer hidden, so the switch shows only where the runtime runs.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initPricing(root) {
  for (const block of queryAll(root, PRICING)) {
    const period = shownPeriod(block);
    if (period === null) {
      continue;
    }
    showPeriod(block, period);
    for (const control of own(block, SWITCH)) {
      control.hidden = false;
    }
  }
}

/**
 * @pre block carries data-fl-pricing.
 * @post Returns the period of its button whose aria-pressed is true, else of its first button; null for a block
 *       without period buttons.
 * @param {Element} block
 * @returns {string | null}
 */
export function shownPeriod(block) {
  const buttons = own(block, PERIOD);
  const pressed = buttons.find((button) => button.getAttribute('aria-pressed') === 'true') ?? buttons[0];

  return pressed?.getAttribute('data-fl-pricing-period') ?? null;
}

/**
 * @pre block carries data-fl-pricing.
 * @post When one of its buttons names period: that button is pressed (aria-pressed true, data-active) and the others
 *       are not, and each of its prices is hidden unless its data-fl-pricing-price is period. Otherwise nothing changes.
 * @param {Element} block
 * @param {string} period
 * @returns {void}
 */
export function showPeriod(block, period) {
  const buttons = own(block, PERIOD);
  if (!buttons.some((button) => button.getAttribute('data-fl-pricing-period') === period)) {
    return;
  }
  for (const button of buttons) {
    const on = button.getAttribute('data-fl-pricing-period') === period;
    button.setAttribute('aria-pressed', String(on));
    button.toggleAttribute('data-active', on);
  }
  for (const price of own(block, PRICE)) {
    price.hidden = price.getAttribute('data-fl-pricing-price') !== period;
  }
}

/**
 * @pre block carries data-fl-pricing.
 * @post Returns block's descendants matching selector whose nearest pricing block is block, in document order.
 * @param {Element} block
 * @param {string} selector
 * @returns {HTMLElement[]}
 */
function own(block, selector) {
  return /** @type {HTMLElement[]} */ ([...block.querySelectorAll(selector)].filter((el) => el.closest(PRICING) === block));
}
