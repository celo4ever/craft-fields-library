// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import * as runtime from '../../resources/runtime/index.js';
import { $, $$, faqsHtml, keyActivate, mount, mouseClick, navHtml, reset } from './fixtures.js';

beforeEach(() => {
  reset();
});

describe('init', () => {
  it('exports init and destroy only', () => {
    expect(Object.keys(runtime)).toEqual(['init', 'destroy']);
  });

  it('tears down timers and observers under root on destroy and re-attaches on init', () => {
    const host = mount(
      '<div data-fl-countdown data-fl-countdown-end="2099-01-01T00:00:00Z"><span data-fl-countdown-unit="seconds">00</span></div>'
      + '<dialog data-fl-popup data-fl-popup-opens="delay" data-fl-popup-delay="5"></dialog>'
      + '<div data-fl-sticky style="position: sticky; top: 0px"></div>',
    );
    runtime.init(host);
    runtime.destroy(host);
    // Calling destroy twice is safe and idempotent.
    runtime.destroy(host);
    // Re-initializing re-attaches cleanly.
    runtime.init(host);
    expect(document.documentElement.hasAttribute('data-fl-motion-ready')).toBe(true);
    runtime.destroy(host);
  });

  it('defaults to the document and binds every delegated handler once across repeated calls and sub-roots', () => {
    const host = mount(navHtml({ dropdowns: [{ mode: 'click' }] }) + faqsHtml('11'));
    runtime.init();
    runtime.init(document);
    runtime.init(host);
    runtime.init($('nav', host));

    keyActivate($('#dd [data-fl-dropdown-toggle]'));
    expect($('#dd [data-fl-dropdown-toggle]').getAttribute('aria-expanded')).toBe('true');

    mouseClick($('[data-fl-toggle="fl-nav-7-menu"]'));
    expect($('#fl-nav-7-menu').hasAttribute('data-fl-open')).toBe(true);

    mouseClick($('[aria-controls="fl-faqs-11-panel-1"]'));
    expect($('[aria-controls="fl-faqs-11-panel-1"]').getAttribute('aria-expanded')).toBe('true');
  });

  it('shares its bindings with a second copy of the runtime loaded into the same document', async () => {
    mount(faqsHtml('11'));
    runtime.init();
    const specifier = '../../resources/runtime/index.js?copy';
    const copy = /** @type {typeof runtime} */ (await import(specifier));
    expect(copy.init).not.toBe(runtime.init);
    copy.init();
    mouseClick($('[aria-controls="fl-faqs-11-panel-1"]'));
    expect($('[aria-controls="fl-faqs-11-panel-1"]').getAttribute('aria-expanded')).toBe('true');
  });

  it('renders a page of one nav and two FAQ modules from the HOOKS.md patterns without duplicate ids', () => {
    mount(navHtml({ dropdowns: [{ id: 'a' }, { id: 'b', mode: 'click' }] }) + faqsHtml('11', 4) + faqsHtml('12', 5, 'two-columns'));
    runtime.init();
    const ids = $$('[id]').map((el) => el.id);
    expect(ids.length).toBeGreaterThan(0);
    expect(new Set(ids).size).toBe(ids.length);
    for (const button of $$('[data-fl-toggle]')) {
      expect(document.getElementById(button.getAttribute('data-fl-toggle') ?? '')).not.toBeNull();
    }
    for (const button of $$('[data-fl-faq-toggle]')) {
      expect(document.getElementById(button.getAttribute('aria-controls') ?? '')).not.toBeNull();
    }
  });
});

describe('init waits for the page\'s stylesheets (WebKit may run the module before a stylesheet linked after it)', () => {
  /** @type {HTMLLinkElement[]} */
  let links = [];

  /**
   * @pre none.
   * @post A stylesheet link in the head, its sheet as given (null: not applied yet), the document still loading.
   * @param {Partial<{ media: string, sheet: CSSStyleSheet | null, href: string }>} [as]
   * @returns {HTMLLinkElement}
   */
  function sheetLink(as = {}) {
    const link = document.createElement('link');
    Object.defineProperty(link, 'sheet', { value: as.sheet === undefined ? null : as.sheet, configurable: true });
    link.rel = 'stylesheet';
    link.href = as.href ?? 'https://fixture.test/app.css';
    if (as.media !== undefined) {
      link.media = as.media;
    }
    document.head.appendChild(link);
    links.push(link);
    return link;
  }

  const ready = () => document.documentElement.hasAttribute('data-fl-motion-ready');

  // happy-dom loads no stylesheet: it settles each link at once, as it connects, before init() listens; quietly.
  const settings = /** @type {{ happyDOM?: { settings: { handleDisabledFileLoadingAsSuccess: boolean } } }} */ (/** @type {unknown} */ (window)).happyDOM?.settings;

  beforeEach(() => {
    if (settings !== undefined) {
      settings.handleDisabledFileLoadingAsSuccess = true;
    }
    Object.defineProperty(document, 'readyState', { value: 'interactive', configurable: true });
    document.documentElement.removeAttribute('data-fl-motion-ready');
  });

  afterEach(() => {
    links.forEach((link) => link.remove());
    links = [];
    Reflect.deleteProperty(document, 'readyState');
    if (settings !== undefined) {
      settings.handleDisabledFileLoadingAsSuccess = false;
    }
  });

  it('starts once a stylesheet still loading has loaded, or has failed', async () => {
    const first = sheetLink();
    const second = sheetLink({ href: 'https://fixture.test/brand.css' });
    runtime.init();
    expect(ready()).toBe(false);
    first.dispatchEvent(new Event('load'));
    await Promise.resolve();
    expect(ready()).toBe(false);
    second.dispatchEvent(new Event('error'));
    await Promise.resolve();
    expect(ready()).toBe(true);
  });

  it('starts once the window has loaded, a stylesheet that failed before it held no longer', async () => {
    sheetLink();
    runtime.init();
    expect(ready()).toBe(false);
    window.dispatchEvent(new Event('load'));
    await Promise.resolve();
    expect(ready()).toBe(true);
  });

  it('starts at once when no stylesheet for this medium is still loading, or the document has loaded', () => {
    sheetLink({ media: 'print' });
    sheetLink({ sheet: /** @type {CSSStyleSheet} */ (/** @type {unknown} */ ({ cssRules: [] })) });
    sheetLink({ href: '' });
    runtime.init();
    expect(ready()).toBe(true);

    document.documentElement.removeAttribute('data-fl-motion-ready');
    sheetLink();
    Object.defineProperty(document, 'readyState', { value: 'complete', configurable: true });
    runtime.init();
    expect(ready()).toBe(true);
  });
});
