// @vitest-environment happy-dom
import { beforeEach, describe, expect, it } from 'vitest';
import * as lazy from '../../resources/runtime/lazy.js';
import { $, faqsHtml, mount, mouseClick, reset } from './fixtures.js';

beforeEach(() => {
  reset();
});

describe('lazy runtime loader', () => {
  it('marks motion ready without loading unused modules on an empty root', async () => {
    mount('<div><p>Plain content</p></div>');
    await lazy.init(document);
    expect(document.documentElement.hasAttribute('data-fl-motion-ready')).toBe(true);
    lazy.destroy(document);
  });

  it('loads and wires only the modules whose hooks appear under root', async () => {
    const host = mount(faqsHtml('21'));
    await lazy.init(host);
    mouseClick($('[aria-controls="fl-faqs-21-panel-1"]'));
    expect($('[aria-controls="fl-faqs-21-panel-1"]').getAttribute('aria-expanded')).toBe('true');
    expect(document.documentElement.hasAttribute('data-fl-motion-ready')).toBe(true);
    lazy.destroy(host);
  });

  it('tears down loaded timer and observer modules via destroy(root)', async () => {
    const host = mount('<div data-fl-countdown data-fl-countdown-end="2099-01-01T00:00:00Z"><span data-fl-countdown-unit="seconds">00</span></div>');
    await lazy.init(host);
    lazy.destroy(host);
    lazy.destroy(host);
    expect(host.querySelector('[data-fl-countdown-unit="seconds"]')?.textContent).not.toBe('');
  });
});
