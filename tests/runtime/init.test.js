// @vitest-environment happy-dom
import { beforeEach, describe, expect, it } from 'vitest';
import * as runtime from '../../resources/runtime/index.js';
import { $, $$, faqsHtml, keyActivate, mount, mouseClick, navHtml, reset } from './fixtures.js';

beforeEach(() => {
  reset();
});

describe('init', () => {
  it('is the only export', () => {
    expect(Object.keys(runtime)).toEqual(['init']);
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
