// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import type { App } from 'vue';
import { flushPromises } from '@vue/test-utils';
import { useBrandStore } from '../../src/brand/store';
import { mountBrand } from '../../src/pages/brand/mount';
import { brandBoot, brandData, brands, fakeServer, hexOf, type FakeServer } from './support';
import type { BrandBoot } from '../../src/brand/types';
import { chooseIn, rowsIn, triggerIn } from '../helpers/selectMenu';

// The complete Brand page (docs/specs/BRAND-TOKENS.md phase 5): a stop edited on its own, the named colours, and each
// token's badge against the Brand's Figma file («Figma», «Figma · edited», «Brand») with its unsaved change.

let app: App | null = null;
let server: FakeServer;

/**
 * @pre none.
 * @post Returns the mounted page over a Brand loaded from Figma, and its store.
 */
async function page(overrides: Partial<BrandBoot> = {}) {
  const el = document.createElement('div');
  el.id = 'fl-brand';
  el.setAttribute('data-boot', JSON.stringify(brandBoot({ brand: structuredClone(brands.figma.model), ...overrides })));
  document.body.append(el);
  server = fakeServer();
  app = mountBrand(el, { fetch: server.fetch, toastMs: 10 });
  await flushPromises();
  return { el, brand: useBrandStore(app.config.globalProperties.$pinia) };
}

/**
 * @pre el is an input.
 * @post Its value is set and input and change were dispatched.
 */
async function type(el: Element | null, value: string): Promise<void> {
  if (triggerIn(el) !== null) {
    await chooseIn(el, value);
    return;
  }
  const input = el as HTMLInputElement;
  input.value = value;
  input.dispatchEvent(new Event('input', { bubbles: true }));
  input.dispatchEvent(new Event('change', { bubbles: true }));
  await flushPromises();
}

afterEach(() => {
  app?.unmount();
  app = null;
  // The page writes its open tab in the URL: each test starts from none.
  window.history.replaceState(null, '', '/');
  document.body.innerHTML = '';
});

describe('a colour group\'s stops', () => {
  it('edits one stop alone, the group\'s other stops kept, and says when the stops came from Figma', async () => {
    const { el, brand } = await page({ provenance: { 'color:primary-300': 'figma' } });
    const before = hexOf(brand.draft, 'primary-500');
    (el.querySelector('[data-stops="primary"] [data-stop="300"]') as HTMLButtonElement).click();
    await flushPromises();

    expect(el.querySelector('[data-stops="primary"] [data-stop="300"]')?.getAttribute('aria-pressed')).toBe('true');
    expect(el.querySelector('[data-stops="primary"]')?.textContent).toContain('came from Figma');
    await type(el.querySelector('#fl-brand-stop-primary-300-hex'), '123456');

    expect(hexOf(brand.draft, 'primary-300')).toBe('#123456');
    expect(hexOf(brand.draft, 'primary-500')).toBe(before);
    expect(el.querySelector('[data-badge-of="color:primary-300"]')?.textContent).toContain('Figma');
    expect(el.querySelector('[data-badge-of="color:primary-300"] [data-unsaved]')).not.toBeNull();
  });
});

describe('a colour group\'s badge', () => {
  it('is its stops\': «Figma · edited» when one is, else «Figma» when one came from the file', async () => {
    const { el } = await page({ provenance: { 'color:primary-300': 'figma', 'color:neutral-300': 'figma', 'color:neutral-500': 'edited' } });

    expect(el.querySelector('[data-badge-of="group:primary"]')?.textContent?.trim()).toBe('Figma');
    expect(el.querySelector('[data-badge-of="group:neutral"]')?.textContent?.trim()).toBe('Figma · edited');
  });
});

describe('named colours', () => {
  it('lists the colours of no group with their badge, adds one whose token follows its name until saved, and asks before removing', async () => {
    const { el, brand } = await page({ provenance: { 'color:navy-bg': 'edited' } });
    const named = brand.draft!.colors.filter((c) => c.group === null).map((c) => c.slug);

    expect(Array.from(el.querySelectorAll('[data-named-color]')).map((r) => r.getAttribute('data-color'))).toEqual(named);

    (el.querySelector('[data-action="add-named"]') as HTMLButtonElement).click();
    await flushPromises();
    const added = el.querySelectorAll('[data-named-color]');
    const row = added[added.length - 1] as HTMLElement;
    await type(row.querySelector('input[id$="-name"]'), 'Deep sea');

    expect(brand.draft!.colors.some((c) => c.slug === 'deep-sea' && c.group === null && c.name === 'Deep sea')).toBe(true);

    (row.querySelector('[data-action="remove-named"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft!.colors.some((c) => c.slug === 'deep-sea')).toBe(true);
    (document.querySelector('[data-action="confirm-remove-named"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft!.colors.some((c) => c.slug === 'deep-sea')).toBe(false);
  });

  it('keeps a stored colour\'s token when it is renamed, since presets reference it', async () => {
    const { brand } = await page();
    const slug = brand.draft!.colors.find((c) => c.group === null)!.slug;
    brand.renameNamedColor(slug, 'Another name');

    expect(brand.draft!.colors.find((c) => c.name === 'Another name')?.slug).toBe(slug);
  });
});

describe('a named colour\'s token', () => {
  it('never takes a colour the controls offer, and what the draft pointed at it follows a rename until saved', async () => {
    const { brand } = await page();
    brand.addNamedColor();
    const fresh = () => brand.draft!.colors.at(-1)!;
    brand.renameNamedColor(fresh().slug, 'Ink');
    expect(fresh().slug).toBe('ink-2');

    brand.edit((d) => {
      d.marks[0]!.color = 'ink-2';
      d.gradient.from = 'ink-2';
    });
    brand.renameNamedColor('ink-2', 'Night');

    expect(fresh().slug).toBe('night');
    expect(brand.draft!.marks[0]!.color).toBe('night');
    expect(brand.draft!.gradient.from).toBe('night');
  });
});

describe('a save the person kept editing through', () => {
  it('takes the saved Brand\'s badges, so a stop just saved reads «Figma · edited»', async () => {
    const { brand } = await page({ provenance: { 'color:primary-500': 'figma' } });
    brand.setStop('primary-500', '#123456');
    const saved = JSON.parse(JSON.stringify(brand.draft));
    server.queue([200, { ok: true, data: brandData(saved, { version: 'v2', provenance: { 'color:primary-500': 'edited' } }) }]);
    const saving = brand.save();
    brand.edit((d) => {
      d.layout.sectionMax = '1200px';
    });
    await saving;

    expect(brand.dirty).toBe(true);
    expect(brand.version).toBe('v2');
    expect(brand.badge('color:primary-500')).toBe('edited');
  });
});

describe('where badges sit', () => {
  it('beside their field\'s label, never on a line of their own, and each card sums its Figma tokens up', async () => {
    const { el } = await page({ provenance: { 'color:primary-500': 'figma', 'layout:sectionMax': 'figma', 'textStyle:h1': 'edited', 'textStyle:display': 'figma' } });

    expect(el.querySelector('[data-badge-of="group:primary"]')?.closest('.fl-brand-color__head')).not.toBeNull();
    expect(el.querySelector('#fl-brand-primary-title')?.closest('.fl-brand-card__head')?.querySelector('[data-provenance-summary]')?.textContent?.replace(/\s+/g, ' ').trim()).toBe('From Figma · 0 edited');

    (Array.from(el.querySelectorAll<HTMLButtonElement>('[role="tab"]')).find((t) => t.textContent?.trim() === 'Spacing') as HTMLButtonElement).click();
    await flushPromises();
    expect(el.querySelector('[data-badge-of="layout:sectionMax"]')?.closest('.fl-brand-field__head')).not.toBeNull();

    (Array.from(el.querySelectorAll<HTMLButtonElement>('[role="tab"]')).find((t) => t.textContent?.trim() === 'Typography') as HTMLButtonElement).click();
    await flushPromises();
    expect(el.querySelector('[data-badge-of="textStyle:h1"]')?.closest('.fl-brand-ts__row')).not.toBeNull();
    expect(el.querySelector('#fl-brand-type-scale-title')?.closest('.fl-brand-card__head')?.querySelector('[data-provenance-summary]')?.textContent?.replace(/\s+/g, ' ').trim()).toBe('From Figma · 1 edited');
  });
});

describe('badges', () => {
  it('reads «Figma», «Figma · edited» and «Brand» once the Brand has a Figma source, and nothing without one', async () => {
    const { brand } = await page({ provenance: { 'color:primary-500': 'figma', 'textStyle:h1': 'edited' } });

    expect([brand.badge('color:primary-500'), brand.badge('textStyle:h1'), brand.badge('color:own-teal')]).toEqual(['figma', 'edited', 'brand']);

    app?.unmount();
    document.body.innerHTML = '';
    const plain = await page({ brand: structuredClone(brands.default.model) });
    expect(plain.brand.badge('color:primary-500')).toBeNull();
  });
});

describe('the type scale at every breakpoint', () => {
  it('edits a style\'s size at the breakpoint the switch shows, an emptied value inheriting the one below, and its italic and case', async () => {
    const { el, brand } = await page();
    (Array.from(el.querySelectorAll<HTMLButtonElement>('[role="tab"]')).find((t) => t.textContent?.trim() === 'Typography') as HTMLButtonElement).click();
    await flushPromises();
    const style = brand.draft!.textStyles[0]!;
    const md = el.querySelector<HTMLInputElement>('[data-fl-type-breakpoint] [data-bp="md"]') as HTMLInputElement;
    md.checked = true;
    md.dispatchEvent(new Event('change', { bubbles: true }));
    await flushPromises();
    const toggle = el.querySelector(`.fl-brand-ts[data-style="${style.slug}"] [data-action="toggle-style"]`) as HTMLButtonElement;
    expect(toggle.getAttribute('aria-expanded')).toBe('false');
    toggle.click();
    await flushPromises();
    expect(toggle.getAttribute('aria-expanded')).toBe('true');
    expect(el.querySelector(`#${toggle.getAttribute('aria-controls')}`)).not.toBeNull();
    const size = el.querySelector(`[data-style="${style.slug}"] [data-field="sizes"]`) as HTMLInputElement;

    await type(size, '77');
    expect(brand.draft!.textStyles[0]!.sizes.md).toBe(77);
    await type(size, '');
    expect(brand.draft!.textStyles[0]!.sizes.md).toBeUndefined();
    expect(size.placeholder).not.toBe('');
    expect(el.querySelector(`#${size.id}-hint`)?.textContent).toContain(`Inherits ${style.sizes.base} from Base`);

    const wasItalic = style.italic;
    (el.querySelector(`#fl-brand-type-${style.slug}-italic`) as HTMLButtonElement).click();
    await type(el.querySelector(`[data-style="${style.slug}"] [data-field="case"]`), 'uppercase');

    expect(brand.draft!.textStyles[0]!.italic).toBe(!wasItalic);
    expect(brand.draft!.textStyles[0]!.case).toBe('uppercase');
  });

  it('reads its values as CSS numbers, shown with a point whatever the browser\'s region, a typed comma taken as the point', async () => {
    const { el, brand } = await page();
    (Array.from(el.querySelectorAll<HTMLButtonElement>('[role="tab"]')).find((t) => t.textContent?.trim() === 'Typography') as HTMLButtonElement).click();
    await flushPromises();
    const style = brand.draft!.textStyles[0]!;
    (el.querySelector(`.fl-brand-ts[data-style="${style.slug}"] [data-action="toggle-style"]`) as HTMLButtonElement).click();
    await flushPromises();
    const lineHeight = el.querySelector(`[data-style="${style.slug}"] [data-field="lineHeights"]`) as HTMLInputElement;

    expect(lineHeight.type).toBe('text');
    expect(lineHeight.inputMode).toBe('decimal');
    await type(lineHeight, '1,4');
    expect(brand.draft!.textStyles[0]!.lineHeights.base).toBe(1.4);
  });

  it('keeps a Figma mark upright when its italic is turned on and off, as its file says', async () => {
    const { el, brand } = await page({ marks: structuredClone(brands.figma.specimens) });
    (Array.from(el.querySelectorAll<HTMLButtonElement>('[role="tab"]')).find((t) => t.textContent?.trim() === 'Typography') as HTMLButtonElement).click();
    await flushPromises();
    const index = brand.draft!.marks.findIndex((m) => m.italic === false);
    const toggle = el.querySelector<HTMLButtonElement>(`#fl-brand-mark-${index}-italic`) as HTMLButtonElement;
    toggle.click();
    await flushPromises();
    expect(brand.draft!.marks[index]!.italic).toBe(true);
    toggle.click();
    await flushPromises();

    expect(brand.draft!.marks[index]!.italic).toBe(false);
    expect(brand.dirty).toBe(false);
  });

  it('shows the principal font\'s badge', async () => {
    const { el } = await page({ provenance: { 'font:principal': 'figma' } });
    (Array.from(el.querySelectorAll<HTMLButtonElement>('[role="tab"]')).find((t) => t.textContent?.trim() === 'Typography') as HTMLButtonElement).click();
    await flushPromises();

    expect(el.querySelector('[data-badge-of="font:principal"]')?.textContent?.trim()).toBe('Figma');
  });

  it('offers a mark the named colours and white and black besides the groups\' stops', async () => {
    const { el } = await page();
    (Array.from(el.querySelectorAll<HTMLButtonElement>('[role="tab"]')).find((t) => t.textContent?.trim() === 'Typography') as HTMLButtonElement).click();
    await flushPromises();
    // A Figma mark keeps its fill, so its colour is locked: a mark of the Brand's own offers the colours.
    (el.querySelector('[data-action="add-mark"]') as HTMLButtonElement).click();
    await flushPromises();
    const own = el.querySelectorAll('[data-mark-row]').length - 1;
    const labels = (await rowsIn(el.querySelector(`#fl-brand-mark-${own}-color`))).map((row) => row.group);

    expect(labels).toContain('Keywords');
  });
});

describe('the spacing tab', () => {
  it('names each token\'s Figma variable and shows its badge, the content width\'s included', async () => {
    const model = structuredClone(brands.figma.model);
    const named = model.spacing.find((t) => t.slug !== 'base')!;
    named.name = 'space/4';
    const { el } = await page({ brand: model, provenance: { [`spacing:${named.slug}`]: 'figma', 'layout:sectionMax': 'edited' } });
    (Array.from(el.querySelectorAll<HTMLButtonElement>('[role="tab"]')).find((t) => t.textContent?.trim() === 'Spacing') as HTMLButtonElement).click();
    await flushPromises();

    expect(el.querySelector(`#fl-brand-spacing-${named.slug}-desc`)?.textContent).toContain(`Figma: ${named.name}`);
    expect(el.querySelector(`[data-badge-of="spacing:${named.slug}"]`)?.textContent).toContain('Figma');
    expect(el.querySelector('[data-badge-of="layout:sectionMax"]')?.textContent).toContain('Figma · edited');
  });
});

