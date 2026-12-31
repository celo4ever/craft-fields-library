// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { App } from 'vue';
import { flushPromises } from '@vue/test-utils';
import { brandMarksCss } from '../../src/brand/css';
import { applyLiveBrand, liveCss, markResets } from '../../src/brand/liveFrame';
import { useBrandStore } from '../../src/brand/store';
import { BrandBootError, mountBrand, readBrandBoot } from '../../src/pages/brand/mount';
import { brandBoot, brandData, brands, fakeServer, hexOf, newMark, siteModel, type FakeServer } from './support';
import type { BrandBoot, BrandModel } from '../../src/brand/types';
import { chooseIn, nameIn, rowsIn, selectedIn, triggerIn } from '../helpers/selectMenu';

// The Brand page (E96–E110): tabs, accents, extra colour groups, gradient, fonts, text styles, spacing, the live
// preview, dirty state and save; read-only (P4-CONTRACTS §8.6); the live frame (PV9).

let app: App | null = null;
let server: FakeServer;

/**
 * @pre none.
 * @post Returns the mount point with boot as data-boot, attached to the document.
 */
function mountPoint(boot: unknown): HTMLElement {
  const el = document.createElement('div');
  el.id = 'fl-brand';
  el.setAttribute('data-boot', typeof boot === 'string' ? boot : JSON.stringify(boot));
  document.body.append(el);
  return el;
}

/**
 * @pre none.
 * @post Returns the mounted page over a fresh fake server, and its store.
 */
async function page(overrides: Partial<BrandBoot> = {}) {
  server = fakeServer();
  const el = mountPoint(brandBoot(overrides));
  app = mountBrand(el, { fetch: server.fetch, toastMs: 10 });
  await flushPromises();
  return { el, brand: useBrandStore(app.config.globalProperties.$pinia) };
}

/**
 * @pre el is an input, or a SelectMenu (its root, trigger or the element holding it).
 * @post An input's value is set and an input and a change event were dispatched; a SelectMenu's row of value was picked.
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

/**
 * @pre el is the page root.
 * @post The tab with that label is active.
 */
async function openTab(el: HTMLElement, label: string): Promise<void> {
  const tab = Array.from(el.querySelectorAll<HTMLButtonElement>('[role="tab"]')).find((t) => t.textContent?.trim() === label);
  tab?.click();
  await flushPromises();
}

/**
 * @pre el is the page root on its Typography tab.
 * @post The text style with that slug is open in the type scale, its fields shown.
 */
async function openStyle(el: HTMLElement, slug: string): Promise<void> {
  const toggle = el.querySelector<HTMLButtonElement>(`.fl-brand-ts[data-style="${slug}"] [data-action="toggle-style"]`) as HTMLButtonElement;
  if (toggle.getAttribute('aria-expanded') !== 'true') {
    toggle.click();
    await flushPromises();
  }
}


afterEach(() => {
  app?.unmount();
  app = null;
  // The page writes its open tab in the URL: each test starts from none.
  window.history.replaceState(null, '', '/');
  document.body.innerHTML = '';
  document.head.innerHTML = '';
  vi.restoreAllMocks();
  vi.useRealTimers();
});

describe('boot', () => {
  it('reads the data-boot JSON and rejects missing or broken boot data', () => {
    expect(readBrandBoot(mountPoint(brandBoot())).version).toBe('v1');
    expect(() => readBrandBoot(document.createElement('div'))).toThrow(BrandBootError);
    expect(() => readBrandBoot(mountPoint('{nope'))).toThrow(/not valid JSON/);
    expect(() => readBrandBoot(mountPoint({ brand: siteModel() }))).toThrow(/version or urls/);
  });
});

describe('page', () => {
  it('opens on the Colours tab with the accents, neutral, extra colours and gradient', async () => {
    const { el } = await page();
    const tabs = el.querySelectorAll('[role="tab"]');
    expect(Array.from(tabs).map((t) => t.getAttribute('aria-selected'))).toEqual(['true', 'false', 'false', 'false', 'false']);
    expect((el.querySelector('#fl-brand-primary-hex') as HTMLInputElement).value).toBe('4000ff');
    expect((el.querySelector('#fl-brand-primary-role') as HTMLInputElement).value).toBe('Acento estructurals');
    expect(el.querySelector('#fl-brand-secondary-on')?.getAttribute('aria-checked')).toBe('true');
    expect((el.querySelector('#fl-brand-neutral-hex') as HTMLInputElement).value).toBe('8a8478');
    expect(el.querySelectorAll('[data-extra-row]')).toHaveLength(0);
    expect(el.querySelector('[data-dirty]')).toBeNull();
  });

  it('lays the Colours tab out in three levels: primary and neutral shown, More colours and Advanced folded, each opened from its heading', async () => {
    const { el } = await page();
    const fold = (name: string) => el.querySelector(`[data-fold="${name}"]`) as HTMLElement;
    const head = (name: string) => fold(name).querySelector('.fl-brand-fold__head') as HTMLButtonElement;
    const region = (name: string) => el.querySelector(`#${head(name).getAttribute('aria-controls')}`) as HTMLElement;

    expect(Array.from(el.querySelectorAll('.fl-brand-tab > .fl-brand-card .fl-brand-card__title, .fl-brand-tab > [data-fold] .fl-brand-fold__title')).map((t) => t.textContent)).toEqual(['Primary accent', 'Neutral scale', 'More colours', 'Advanced', 'Contrast']);
    for (const name of ['more', 'advanced']) {
      expect(head(name).getAttribute('aria-expanded')).toBe('false');
      expect(region(name).hidden).toBe(true);
    }
    expect(fold('more').querySelector('[data-fold-summary]')?.textContent).toMatch(/^Secondary accent on · 0 scales, \d+ single colours? · Gradient (on|off)$/);
    expect(region('more').querySelector('#fl-brand-secondary-on')).not.toBeNull();
    expect(region('more').querySelector('#fl-brand-other-title')?.textContent).toBe('Other colours');
    expect(region('advanced').querySelector('[data-grounds]')).not.toBeNull();

    head('more').click();
    await flushPromises();
    expect(head('more').getAttribute('aria-expanded')).toBe('true');
    expect(region('more').hidden).toBe(false);
    expect(region('advanced').hidden).toBe(true);
  });

  it('opens a fold by itself when the save refuses a field inside it, and says how many', async () => {
    const { el } = await page();
    await type(el.querySelector('#fl-brand-primary-hex'), 'ff0000');
    server.queue([400, { ok: false, errors: [{ path: 'brand.gradient.from', code: 'invalid_value', message: 'Choose a colour the Brand draws.' }] }]);
    (el.querySelector('[data-action="save"]') as HTMLButtonElement).click();
    await flushPromises();

    expect(el.querySelector('[data-fold="more"] .fl-brand-fold__head')?.getAttribute('aria-expanded')).toBe('true');
    expect(el.querySelector('[data-fold="more"] [data-fold-errors]')?.textContent).toBe('1 error');
    expect(el.querySelector('[data-fold="advanced"] .fl-brand-fold__head')?.getAttribute('aria-expanded')).toBe('false');
  });

  it('marks the page dirty on an edit, and saves it with Cmd/Ctrl+S; dirty clears after the response', async () => {
    // The toast hides on a timer: faked, so a slow machine cannot hide it before the check.
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    const { el, brand } = await page();
    await type(el.querySelector('#fl-brand-primary-hex'), 'ff0000');
    expect(el.querySelector('[data-dirty]')?.textContent).toBe('Unsaved changes');
    expect(el.querySelector('[data-action="save"]')?.classList.contains('fl-brand__save--dirty')).toBe(true);

    const release = server.hold();
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 's', metaKey: true }));
    await flushPromises();
    expect(brand.saving).toBe(true);
    expect(el.querySelector('[data-dirty]')).not.toBeNull();
    release();
    await flushPromises();
    expect(server.requests).toHaveLength(1);
    expect(el.querySelector('[data-dirty]')).toBeNull();
    expect(el.querySelector('[data-fl-toast]')).not.toBeNull();
    vi.advanceTimersByTime(10);
    await flushPromises();
    expect(el.querySelector('[data-fl-toast]'), 'the toast goes after toastMs').toBeNull();
  });

  it('does not save with Cmd/Ctrl+S while a modal dialog is open', async () => {
    const { el } = await page();
    await type(el.querySelector('#fl-brand-primary-hex'), 'ff0000');
    const dialog = document.createElement('div');
    dialog.setAttribute('aria-modal', 'true');
    document.body.append(dialog);
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 's', metaKey: true }));
    await flushPromises();
    expect(server.requests).toEqual([]);
  });

  it('commits the value still typed in a focused field before Cmd/Ctrl+S saves', async () => {
    const { el } = await page();
    const alpha = el.querySelector('[data-ground="dark:ink"] input[type="number"]') as HTMLInputElement;
    // A browser fires change when a changed input loses the focus; happy-dom does not.
    alpha.addEventListener('blur', () => alpha.dispatchEvent(new Event('change', { bubbles: true })));
    alpha.focus();
    alpha.value = '40';
    alpha.dispatchEvent(new Event('input', { bubbles: true }));
    alpha.dispatchEvent(new KeyboardEvent('keydown', { key: 's', metaKey: true, bubbles: true, cancelable: true }));
    await flushPromises();
    const sent = server.requests[0]?.body as { brand?: BrandModel } | undefined;
    expect(sent?.brand?.grounds.dark.ink).toMatch(/\/40$/);
  });

  it('keeps an invalid hex local, without touching the model', async () => {
    const { el, brand } = await page();
    await type(el.querySelector('#fl-brand-primary-hex'), 'ff00');
    expect(hexOf(brand.draft, 'primary-500')).toBe('#4000ff');
    expect(el.querySelector('#fl-brand-primary-err')?.textContent).toContain('6-digit hex');
    expect(brand.dirty).toBe(false);
  });

  it('adds, names, colours and removes an extra colour group, showing the tokens it will have', async () => {
    const { el, brand } = await page();
    (el.querySelector('[data-action="add-extra"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(el.querySelectorAll('[data-extra-row]')).toHaveLength(1);
    expect((el.querySelector('#fl-brand-extra-0-name') as HTMLInputElement).value).toBe('Color 1');
    expect(el.querySelector('#fl-brand-extra-0-name-desc')?.textContent).toContain('color-1-50 … color-1-900 (once saved)');
    expect(brand.dirty).toBe(true);

    const name = el.querySelector('#fl-brand-extra-0-name') as HTMLInputElement;
    name.focus();
    await type(name, 'Sand');
    expect(document.activeElement, 'the name keeps focus while its slug follows it').toBe(name);
    expect(el.querySelector('#fl-brand-extra-0-name-desc')?.textContent).toContain('sand-50 … sand-900');
    await type(el.querySelector('#fl-brand-extra-0-hex'), 'd8c3a5');
    expect(hexOf(brand.draft, 'sand-500')).toBe('#d8c3a5');
    expect(el.querySelector('[data-extra-row] [data-stop="900"]')?.getAttribute('title')).toBe('900: #61584a');
    expect(Array.from(el.querySelectorAll('[data-scale]')).map((s) => s.getAttribute('data-scale'))).toContain('sand');

    (el.querySelector('[data-action="remove-extra"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(el.querySelectorAll('[data-extra-row]')).toHaveLength(0);
    expect(brand.dirty).toBe(false);
  });

  it('previews only the groups that are on (Q27) and the gradient between their 500 stops', async () => {
    const { el, brand } = await page();
    expect(Array.from(el.querySelectorAll('[data-scale]')).map((s) => s.getAttribute('data-scale'))).toEqual(['primary', 'secondary', 'neutral']);
    (el.querySelector('#fl-brand-secondary-on') as HTMLButtonElement).click();
    await flushPromises();
    expect(Array.from(el.querySelectorAll('[data-scale]')).map((s) => s.getAttribute('data-scale'))).toEqual(['primary', 'neutral']);
    expect(el.querySelector('#fl-brand-secondary-hex')).toBeNull();
    expect(el.querySelector('[data-css="colors"]')?.textContent).toContain('--fl-primary-300: #a98cff;');
    expect(el.querySelector('[data-css="colors"]')?.textContent).not.toContain('--fl-secondary');

    (el.querySelector('#fl-brand-gradient-on') as HTMLButtonElement).click();
    await flushPromises();
    expect((await rowsIn(el.querySelector('#fl-brand-gradient-to'))).map((o) => o.value)).toEqual(['primary-500', 'neutral-500']);
    await type(el.querySelector('#fl-brand-gradient-to'), 'neutral-500');
    expect(brand.draft?.gradient.to).toBe('neutral-500');
    expect((el.querySelector('[data-gradient-bar]') as HTMLElement).style.background).toContain('linear-gradient');
  });

  it('edits each ink\'s colour and opacity on each Background tone, which a renamed colour follows (P15)', async () => {
    const { el, brand } = await page();
    const cell = (key: string): HTMLElement => el.querySelector(`[data-ground="${key}"]`) as HTMLElement;
    expect(el.querySelectorAll('[data-grounds] tbody tr')).toHaveLength(9);
    expect(cell('dark:ink-surface').querySelector('input')?.value).toBe('10');
    expect(nameIn(cell('dark:ink-surface'))[0]).toBe('Surface on Dark');

    await type(cell('dark:ink').querySelector('[data-select-menu]'), 'primary-100');
    await type(cell('dark:ink').querySelector('input'), '80');
    expect(brand.draft?.grounds.dark.ink).toBe('primary-100/80');
    await type(cell('dark:ink').querySelector('input'), '100');
    expect(brand.draft?.grounds.dark.ink).toBe('primary-100');
    expect(el.querySelector('[data-css="colors"]')?.textContent).toContain('--fl-ground-dark-ink: var(--fl-primary-100);');

    brand.addNamedColor();
    await flushPromises();
    const added = brand.draft!.colors.filter((c) => c.group === null).at(-1)!;
    brand.setGround('brand', 'ink-surface', added.slug, 30);
    brand.renameNamedColor(added.slug, 'Midnight');
    await flushPromises();
    expect(brand.draft?.grounds.brand['ink-surface']).toBe('midnight/30');
    expect((await rowsIn(cell('brand:ink-surface'))).some((o) => o.value === 'midnight')).toBe(true);
  });

  it('locks a link font\'s stylesheet URL for a user who is no admin (SECURITY-REVIEW-2026-11.md F23)', async () => {
    const { el } = await page({ mayLink: false });
    await openTab(el, 'Typography');
    expect((el.querySelector('#fl-brand-font-principal-url') as HTMLInputElement).disabled).toBe(true);
    expect((el.querySelector('#fl-brand-font-principal-link-name') as HTMLInputElement).disabled).toBe(false);
    expect(el.textContent).toContain('Only an admin sets or changes a stylesheet URL.');
  });

  it('edits fonts and the type scale on the Typography tab', async () => {
    const { el, brand } = await page();
    await openTab(el, 'Typography');
    expect(selectedIn(el.querySelector('#fl-brand-font-principal-source'))).toBe('link');
    expect((el.querySelector('#fl-brand-font-principal-url') as HTMLInputElement).value).toContain('Manrope');
    await type(el.querySelector('#fl-brand-font-principal-source'), 'google');
    expect(selectedIn(el.querySelector('#fl-brand-font-principal-google'))).toBe('__custom');
    expect((el.querySelector('#fl-brand-font-principal-custom') as HTMLInputElement).value).toBe('Manrope');
    await type(el.querySelector('#fl-brand-font-principal-google'), 'DM Sans');
    expect(brand.draft?.fonts[0]).toMatchObject({ slug: 'principal', source: 'google', family: 'DM Sans' });

    expect(el.querySelector('#fl-brand-font-principal-tracking'), 'letter spacing is each text style\'s').toBeNull();

    await openStyle(el, 'body-sm');
    await openStyle(el, 'h1');
    const sizeInput = el.querySelector('[data-style="body-sm"] [data-field="sizes"]');
    await type(sizeInput, '');
    expect(brand.draft?.textStyles[6]?.sizes.base).toBe(14);
    await type(sizeInput, '16');
    expect(brand.draft?.textStyles[6]?.sizes.base).toBe(16);
    expect(el.querySelector('[data-rule="body-min-size"][data-status="warn"]')).toBeNull();
    await type(el.querySelector('[data-style="h1"] [data-field="letterSpacings"]'), '-0.03');
    expect(brand.draft?.textStyles[1]?.letterSpacings.base).toBe(-0.03);
    const h1 = el.querySelector('[data-style="h1"] .fl-brand-pv__specimen-text')?.getAttribute('style') ?? '';
    expect(h1).toContain('font-size: 56px');
    expect(h1).toContain('letter-spacing: -0.03em');
    expect(el.querySelector('[data-style="h1"] .fl-brand-type__label')?.textContent).toBe('Heading 1');
    expect(el.querySelector('[data-css="typography"]')?.textContent).toContain('--fl-text-h1-tracking: -0.03em;');
    expect(document.querySelector('link[data-fl-brand-live="fl-brand-specimen-fonts"]')?.getAttribute('href')).toContain('family=DM+Sans');
  });

  it('applies one letter spacing to every text style', async () => {
    const { el, brand } = await page();
    await openTab(el, 'Typography');
    expect((el.querySelector('#fl-brand-spacing-all') as HTMLInputElement).value).toBe('-0.01');
    await type(el.querySelector('#fl-brand-spacing-all'), '0');
    (el.querySelector('[data-action="apply-letter-spacing"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft?.textStyles.map((s) => s.letterSpacings.base)).toEqual(Array(8).fill(0));
    expect(Array.from(el.querySelectorAll('.fl-brand-ts .fl-brand-ts__value:last-child')).map((v) => v.textContent)).toEqual(Array(8).fill('0em'));
    await type(el.querySelector('#fl-brand-spacing-all'), '');
    expect((el.querySelector('[data-action="apply-letter-spacing"]') as HTMLButtonElement).disabled).toBe(true);
  });

  it('starts the one letter spacing empty, «Mixed», when the styles differ, as the default Brand\'s do, and applies it to every style', async () => {
    const { el, brand } = await page(brandData(siteModel('default')));
    await openTab(el, 'Typography');
    const field = el.querySelector('#fl-brand-spacing-all') as HTMLInputElement;
    expect(new Set(brand.draft?.textStyles.map((s) => s.letterSpacings.base)).size).toBeGreaterThan(1);
    expect(field.value).toBe('');
    expect(field.placeholder).toBe('Mixed');
    expect((el.querySelector('[data-action="apply-letter-spacing"]') as HTMLButtonElement).disabled).toBe(true);
    await type(field, '-0.01');
    (el.querySelector('[data-action="apply-letter-spacing"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft?.textStyles.map((s) => s.letterSpacings.base)).toEqual(Array(8).fill(-0.01));
  });

  it('adds the secondary font, offers it to the text styles, and moves them back to principal when it goes', async () => {
    const { el, brand } = await page();
    await openTab(el, 'Typography');
    expect(el.querySelector('#fl-brand-font-secondary-source')).toBeNull();
    (el.querySelector('#fl-brand-secondary-font-on') as HTMLButtonElement).click();
    await flushPromises();
    expect(selectedIn(el.querySelector('#fl-brand-font-secondary-google'))).toBe('Inter');
    await openStyle(el, 'display');
    const font = el.querySelector('[data-style="display"] [data-field="font"]');
    expect((await rowsIn(font)).map((o) => [o.value, o.text])).toEqual([
      ['principal', `Principal · ${brand.draft!.fonts[0]!.family}`],
      ['secondary', 'Secondary · Inter'],
    ]);
    await type(font, 'secondary');
    expect(brand.draft?.textStyles[0]?.font).toBe('secondary');

    (el.querySelector('#fl-brand-secondary-font-on') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft?.fonts.map((f) => f.slug)).toEqual(['principal']);
    expect(brand.draft?.textStyles[0]?.font).toBe('principal');
    expect(selectedIn(el.querySelector('[data-style="display"] [data-field="font"]'))).toBe('principal');
  });

  it('edits the marks the Brand\'s Figma source declares on the Typography tab, each with its badge, never removed there (BRAND-TOKENS.md phase 5)', async () => {
    const model = siteModel('figma');
    const first = model.marks[0]!;
    const { el, brand } = await page({ brand: model, marks: brands.figma.specimens, provenance: { [`mark:${first.slug}`]: 'figma' } });
    await openTab(el, 'Typography');
    const rows = el.querySelectorAll('[data-mark-row]');

    expect(rows).toHaveLength(model.marks.length);
    expect(el.querySelector(`[data-badge-of="mark:${first.slug}"]`)?.textContent).toContain('Figma');
    expect(rows[0]?.querySelector('[data-action="remove-mark"]')).toBeNull();
    await type(el.querySelector('#fl-brand-mark-0-name'), 'Accent words');
    expect(brand.draft?.marks[0]?.name).toBe('Accent words');
    expect(brand.draft?.marks[0]?.slug, 'its class stays').toBe(first.slug);
  });

  it('adds marks of the Brand\'s own after the declared ones, and sends the declared ones back as they came when untouched', async () => {
    const model = siteModel('figma');
    const { el, brand } = await page({ brand: model, marks: brands.figma.specimens });
    await openTab(el, 'Typography');

    (el.querySelector('[data-action="add-mark"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(el.querySelectorAll('[data-mark-row]')).toHaveLength(model.marks.length + 1);
    expect((el.querySelector(`#fl-brand-mark-${model.marks.length}-name`) as HTMLInputElement).value, 'named after the Brand\'s own marks').toBe('Mark 1');
    brand.removeMark(0);
    expect(brand.draft?.marks, 'a declared mark is the source\'s').toHaveLength(model.marks.length + 1);

    (el.querySelector('[data-action="save"]') as HTMLButtonElement).click();
    await flushPromises();
    const sent = server.requests.at(-1)?.body?.brand as BrandModel;
    expect(sent.marks.slice(0, model.marks.length)).toEqual(model.marks);
    expect(sent.source).toEqual(model.source);
    expect(sent.colors).toEqual(model.colors);
    expect(sent.textStyles).toEqual(model.textStyles);
    expect(sent.spacing).toEqual(model.spacing);
  });

  it('says the marks need CKEditor where the site has none, and nothing where it has', async () => {
    const without = await page({ ckeditor: false });
    await openTab(without.el, 'Typography');
    expect(without.el.querySelector('[data-fl-marks-need-ckeditor]')?.textContent).toContain('fields-library/install/ckeditor');
    app?.unmount();
    const withCk = await page();
    await openTab(withCk.el, 'Typography');
    expect(withCk.el.querySelector('[data-fl-marks-need-ckeditor]')).toBeNull();
  });

  it('adds, edits and removes the Brand\'s own text marks, each with a live specimen', async () => {
    const { el, brand } = await page();
    await openTab(el, 'Typography');
    expect(el.querySelector('#fl-brand-marks-title')?.textContent).toContain('Text marks');
    (el.querySelector('[data-action="add-mark"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft?.marks).toEqual([newMark({ name: 'Mark 1', color: 'primary-500' })]);

    await type(el.querySelector('#fl-brand-mark-0-name'), 'Accent');
    await type(el.querySelector('#fl-brand-mark-0-color'), 'primary-600');
    await type(el.querySelector('#fl-brand-mark-0-weight'), '600');
    await type(el.querySelector('#fl-brand-mark-0-case'), 'uppercase');
    (el.querySelector('#fl-brand-mark-0-italic') as HTMLButtonElement).click();
    await flushPromises();
    const specimen = el.querySelector('[data-mark-specimen] span')?.getAttribute('style') ?? '';

    expect(brand.draft?.marks[0]).toMatchObject({ name: 'Accent', color: 'primary-600', weight: 600, italic: true, case: 'uppercase' });
    expect(specimen).toMatch(/color: (#3600d9|rgb\(54, 0, 217\))/);
    expect(specimen).toContain('font-weight: 600');
    expect(specimen).toContain('font-style: italic');
    expect((await rowsIn(el.querySelector('#fl-brand-mark-0-color'))).some((row) => row.value === 'gradient')).toBe(false);
    expect((await rowsIn(el.querySelector('#fl-brand-mark-0-font'))).some((row) => row.value === 'secondary')).toBe(false);
    expect(brand.dirty).toBe(true);

    (el.querySelector('[data-action="remove-mark"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft?.marks).toEqual([]);
  });

  it('saves a new mark, takes the class the server gives it, and shows a mark\'s errors in its row', async () => {
    const { el, brand } = await page();
    await openTab(el, 'Typography');
    (el.querySelector('[data-action="add-mark"]') as HTMLButtonElement).click();
    await flushPromises();
    await type(el.querySelector('#fl-brand-mark-0-name'), 'Accent');
    const stored = newMark({ uid: 'cccccccc-0000-4000-8000-000000000001', name: 'Accent', slug: 'accent', color: 'primary-500' });
    server.queue([200, { ok: true, data: brandData({ ...siteModel(), marks: [stored] }, { version: 'v2' }) }]);
    (el.querySelector('[data-action="save"]') as HTMLButtonElement).click();
    await flushPromises();

    expect((server.requests.at(-1)?.body?.brand as { marks: unknown[] }).marks[0]).toMatchObject({ uid: null, name: 'Accent', color: 'primary-500' });
    expect(brand.draft?.marks[0]).toMatchObject({ uid: stored.uid, slug: 'accent' });
    expect(el.querySelector('[data-mark-row]')?.textContent).toContain('Class: fl-mark-accent');

    await type(el.querySelector('#fl-brand-mark-0-color'), '');
    server.queue([400, { ok: false, errors: [{ path: 'brand.marks.0', code: 'required', message: 'Give the mark a colour or a font property: a mark that changes nothing marks nothing.' }] }]);
    (el.querySelector('[data-action="save"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(el.querySelector('.fl-brand-mark__error')?.textContent).toContain('a mark that changes nothing marks nothing');
  });

  it('opens Craft\'s asset selector for an uploaded font', async () => {
    const select = vi.fn((_type: string, settings: Record<string, unknown>) => {
      (settings.onSelect as (els: unknown[]) => void)([{ id: 7, label: 'Brand Sans', url: 'https://cdn.example/b.woff2' }]);
    });
    (globalThis as { Craft?: unknown }).Craft = { createElementSelectorModal: select };
    const { el, brand } = await page();
    await openTab(el, 'Typography');
    await type(el.querySelector('#fl-brand-font-principal-source'), 'upload');
    (el.querySelector('[data-action="choose-font-file"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(select).toHaveBeenCalledWith('craft\\elements\\Asset', expect.objectContaining({ multiSelect: false }));
    expect(el.querySelector('[data-font-file]')?.textContent).toBe('Brand Sans');
    expect(brand.draft?.fonts[0]?.assetId).toBe(7);
    delete (globalThis as { Craft?: unknown }).Craft;
  });

  it('recalculates the spacing scale and marks the page dirty (Q25)', async () => {
    const { el, brand } = await page();
    await openTab(el, 'Spacing');
    (el.querySelector('[data-action="recalculate"]') as HTMLButtonElement).click();
    await flushPromises();
    expect((el.querySelector('#fl-brand-spacing-xl') as HTMLInputElement).value).toBe('64px');
    expect(brand.dirty).toBe(true);
    expect(el.querySelector('[data-dirty]')).not.toBeNull();
  });

  it('shows the server errors at their fields, each list entry named by its slug, and keeps the page dirty', async () => {
    const { el, brand } = await page();
    await openTab(el, 'Spacing');
    await type(el.querySelector('#fl-brand-spacing-md'), '16');
    server.queue([400, { ok: false, errors: [{ path: 'brand.spacing.3.value', code: 'invalid_value', message: 'Use 0 or a number with px, rem, em or % (e.g. 16px).' }] }]);
    (el.querySelector('[data-action="save"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(el.querySelector('#fl-brand-spacing-md-desc')?.textContent).toContain('Use 0 or a number');
    expect(el.querySelector('[role="alert"]')?.textContent).toContain('spacing › md › value');
    expect(brand.dirty).toBe(true);
  });

  it('shows a text style\'s and a colour\'s errors at their inputs', async () => {
    const { el } = await page();
    server.queue([
      400,
      {
        ok: false,
        errors: [
          { path: 'brand.textStyles.1.letterSpacings.base', code: 'invalid_value', message: 'Letter spacing must be between -1 and 1 em (e.g. -0.02).' },
          { path: 'brand.colors.5.hex', code: 'invalid_value', message: 'Use a 6-digit hex colour, e.g. #4000ff.' },
        ],
      },
    ]);
    await type(el.querySelector('#fl-brand-primary-hex'), 'ff0000');
    (el.querySelector('[data-action="save"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(el.querySelector('#fl-brand-primary-err')?.textContent).toContain('6-digit hex');
    expect(el.querySelector('[role="alert"]')?.textContent).toContain('textStyles › h1 › letterSpacings › base');
    await openTab(el, 'Typography');
    // A refused style opens by itself and marks its row.
    expect(el.querySelector('.fl-brand-ts[data-style="h1"] [data-action="toggle-style"]')?.getAttribute('aria-expanded')).toBe('true');
    expect(el.querySelector('.fl-brand-ts[data-style="h1"] .fl-brand-ts__error-dot')).not.toBeNull();
    expect(el.querySelector('[data-style="h1"] [data-field="letterSpacings"]')?.getAttribute('aria-invalid')).toBe('true');
  });

  it('moves between tabs with the arrow keys', async () => {
    const { el } = await page();
    const first = el.querySelector('#fl-brand-tab-colors') as HTMLButtonElement;
    first.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
    await flushPromises();
    expect(el.querySelector('#fl-brand-tab-typography')?.getAttribute('aria-selected')).toBe('true');
    expect(el.querySelector('[role="tabpanel"]')?.getAttribute('aria-labelledby')).toBe('fl-brand-tab-typography');
  });
});

describe('read-only', () => {
  it('shows the notice, disables every control and hides Save and the row actions', async () => {
    const { el, brand } = await page({ canEdit: false });
    expect(el.querySelector('.fl-brand__readonly')?.textContent).toContain('Read-only');
    expect(el.querySelector('[data-action="save"]')).toBeNull();
    expect(el.querySelector('[data-action="add-extra"]')).toBeNull();
    expect(el.querySelector('[data-action="add-mark"]')).toBeNull();
    const controls = Array.from(el.querySelectorAll<HTMLInputElement>('.fl-brand__panel input, .fl-brand__panel select, .fl-brand__panel [role="switch"]'));
    expect(controls.length).toBeGreaterThan(5);
    expect(controls.every((c) => c.disabled)).toBe(true);
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 's', ctrlKey: true }));
    await flushPromises();
    expect(server.requests).toEqual([]);
    expect(brand.dirty).toBe(false);
    await openTab(el, 'Spacing');
    expect(el.querySelector('[data-action="recalculate"]')).toBeNull();
  });
});

describe('live component preview (PV9)', () => {
  it('frames the first hero preset and lists every preset', async () => {
    const { el } = await page();
    const frame = el.querySelector('[data-brand-frame]') as HTMLIFrameElement;
    expect(frame.getAttribute('src')).toBe('/admin/fields-library/preview/22222222-2222-4222-8222-222222222222');
    expect(await rowsIn(el.querySelector('#fl-brand-cp-preset'))).toHaveLength(2);
  });

  it('leads every tab\'s preview with the component preview, its frame kept across the tabs', async () => {
    const { el } = await page();
    const frame = el.querySelector('[data-brand-frame]');
    const cards = (): Array<string | undefined> => Array.from(el.querySelectorAll('.fl-brand-preview > section h3')).map((h) => h.textContent?.trim());
    const expected: Record<string, string[]> = {
      Colours: ['Component preview', 'Colour scales', 'Generated CSS — colours'],
      Typography: ['Component preview', 'Typography specimen', 'Generated CSS — typography'],
      Spacing: ['Component preview', 'Spacing ruler', 'Generated CSS — spacing'],
    };
    for (const [tab, titles] of Object.entries(expected)) {
      await openTab(el, tab);
      expect(cards(), tab).toEqual(titles);
      expect(el.querySelector('[data-brand-frame]'), `${tab}: the same frame, not reloaded`).toBe(frame);
    }
  });

  it('injects the unsaved vars over the saved ones, unsetting those of a group switched off, the other breakpoints\' too', () => {
    const saved = siteModel();
    const draft = siteModel();
    draft.colors.find((c) => c.slug === 'primary-500')!.hex = '#ff0000';
    draft.colorGroups.find((g) => g.slug === 'secondary')!.enabled = false;
    draft.textStyles[1]!.sizes = { base: 40, md: 56 };
    const css = liveCss(draft, saved, []);
    expect(css.startsWith('html:root {\n')).toBe(true);
    expect(css).toContain('  --fl-primary-500: #ff0000;');
    expect(css).toContain('  --fl-secondary-300: initial;');
    expect(css).toContain('  --fl-text-h1: 40px;');
    expect(css).toContain('@media (width >= 48rem) {\n  html:root {\n    --fl-text-h1: 56px;\n  }\n}');

    const doc = document.implementation.createHTMLDocument('frame');
    applyLiveBrand(doc, css, ['https://fonts.example/a.css']);
    applyLiveBrand(doc, css, ['https://fonts.example/b.css']);
    expect(doc.querySelectorAll('#fl-brand-live')).toHaveLength(1);
    expect(doc.head.lastElementChild?.id).toBe('fl-brand-live');
    expect(Array.from(doc.querySelectorAll('link[data-fl-brand-live]')).map((l) => l.getAttribute('href'))).toEqual(['https://fonts.example/b.css']);
  });

  it('draws the draft\'s text marks in the preview, an edit of one included, so a marked word changes as it is edited', () => {
    const saved = brands.rich.model;
    const draft = structuredClone(saved);
    const mark = draft.marks[0]!;
    mark.weight = 800;
    const css = liveCss(draft, saved, []);

    expect(css).toContain(brandMarksCss(draft));
    expect(css).toContain(`.fl-mark-${mark.slug}`);
    expect(brandMarksCss(draft)).not.toBe(brandMarksCss(saved));
  });

  it('undoes what a saved mark sets before the draft\'s rules, so a cleared property and a removed mark draw as the text', () => {
    const saved = brands.rich.model;
    const draft = structuredClone(saved);
    const cleared = draft.marks.find((m) => m.color !== null && m.fill === null)!;
    cleared.color = null;
    const removed = draft.marks.pop()!;
    const css = liveCss(draft, saved, []);
    const resets = markResets(saved);

    expect(resets).toContain(`.fl-mark-${cleared.slug} {\n`);
    expect(resets).toContain(`.fl-mark-${removed.slug} {\n`);
    expect(resets).toMatch(new RegExp(`\\.fl-mark-${cleared.slug} \\{[^}]*  color: inherit;`));
    expect(resets).not.toMatch(/: (?!inherit|initial)[^;]*;/);
    expect(css.indexOf(resets)).toBeGreaterThan(-1);
    expect(css.indexOf(resets)).toBeLessThan(css.indexOf(brandMarksCss(draft)));
    expect(brandMarksCss(draft)).not.toContain(`.fl-mark-${removed.slug} {`);
    expect(markResets({ ...saved, marks: [] })).toBe('');
  });
});

describe('Motion tab (docs/specs/MOTION.md, MOTION-SYSTEM.md §8)', () => {
  /** The tab is a chunk of its own: opens it and waits until its rows render. */
  async function openMotion(el: HTMLElement): Promise<void> {
    await openTab(el, 'Motion');
    await vi.waitFor(() => expect(el.querySelector('[data-motion-row]')).not.toBeNull());
    const details = el.querySelector('[data-fold="motion-details"] .fl-brand-fold__head') as HTMLButtonElement | null;
    if (details?.getAttribute('aria-expanded') === 'false') {
      details.click();
      await flushPromises();
    }
  }

  it('lists the library\'s motions, each kept, and adds, edits and removes the Brand\'s own', async () => {
    const { el, brand } = await page();
    await openMotion(el);

    expect(el.querySelectorAll('[data-motion-row]')).toHaveLength(20);
    expect(el.querySelector('[data-motion="rise"] [data-action="remove-motion"]'), 'a library motion is never removed').toBeNull();
    expect(el.querySelector('.fl-brand__preview'), 'the rows are the preview').toBeNull();

    (el.querySelector('[data-action="add-motion"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft?.motions.at(-1)).toMatchObject({ slug: '', name: 'Motion', duration: 600, iterations: '1' });
    await type(el.querySelector('#fl-brand-motion-20-duration'), '900');
    expect(brand.draft?.motions[20]?.duration).toBe(900);

    (el.querySelector('[data-motion-row]:last-of-type [data-action="remove-motion"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft?.motions).toHaveLength(20);
    expect(el.querySelector('[data-dirty]'), 'adding and removing it again leaves nothing to save').toBeNull();
  });

  it('keeps keyframes it refuses in the box with the reason, and the draft as it was', async () => {
    const { el, brand } = await page();
    await openMotion(el);
    const before = JSON.parse(JSON.stringify(brand.draft?.motions[1]?.keyframes)) as unknown;

    await type(el.querySelector('#fl-brand-motion-1-keyframes'), 'from { width: 0 }');
    expect(el.querySelector('[data-motion="rise"] [data-motion-error]')?.textContent).toContain('animates only opacity');
    expect(brand.draft?.motions[1]?.keyframes).toEqual(before);

    await type(el.querySelector('#fl-brand-motion-1-keyframes'), 'from { opacity: 0 } to { opacity: 1 }');
    expect(el.querySelector('[data-motion="rise"] [data-motion-error]')).toBeNull();
    expect(brand.draft?.motions[1]?.keyframes).toEqual([{ at: ['from'], declarations: [['opacity', '0']] }, { at: ['to'], declarations: [['opacity', '1']] }]);
  });

  it('adds the motions pasted CSS declares, says which it left out, and saves them with the Brand', async () => {
    const { el, brand } = await page();
    await openMotion(el);

    await type(el.querySelector('#fl-brand-motion-paste'), '@keyframes glow { from { opacity: .6 } to { opacity: 1 } } @keyframes grow { from { width: 0 } } .b { animation: glow 1.2s ease-in-out 2 }');
    (el.querySelector('[data-action="paste-motions"]') as HTMLButtonElement).click();
    await flushPromises();

    expect(el.querySelector('[data-motion-report]')?.textContent).toContain('Added 1 motion. Left out grow');
    expect(brand.draft?.motions.at(-1)).toMatchObject({ name: 'Glow', duration: 1200, easing: 'ease-in-out', iterations: '2' });
    (el.querySelector('[data-action="save"]') as HTMLButtonElement).click();
    await flushPromises();
    expect((server.requests.at(-1)?.body?.brand as BrandModel | undefined)?.motions.at(-1)?.name).toBe('Glow');
  });

  it('lets a motion follow the Brand\'s duration and curve, showing the Brand\'s number, and take its own again', async () => {
    const { el, brand } = await page();
    await openMotion(el);

    await type(el.querySelector('#fl-brand-motion-1-duration-source'), 'slow');
    expect(brand.draft?.motions[1]?.duration).toBe('slow');
    const ms = el.querySelector('#fl-brand-motion-1-duration') as HTMLInputElement;
    expect([ms.value, ms.disabled]).toEqual([String(brand.draft?.timing.slow), true]);
    await type(el.querySelector('#fl-brand-motion-1-easing'), 'brand-out');
    expect(brand.draft?.motions[1]?.easing).toBe('brand-out');

    await type(el.querySelector('#fl-brand-motion-1-duration-source'), 'own');
    expect(brand.draft?.motions[1]?.duration).toBe(brand.draft?.timing.slow);
    expect((el.querySelector('#fl-brand-motion-1-duration') as HTMLInputElement).disabled).toBe(false);
  });

  it('edits the timing tokens, says which follow the library, and saves only the Brand\'s own', async () => {
    const { el, brand } = await page();
    await openMotion(el);
    const rows = el.querySelectorAll('[data-timing] [data-timing-token]');

    expect([...rows].map((row) => row.getAttribute('data-timing-token'))).toEqual(['fast', 'base', 'slow', 'page', 'easeOut', 'easeInOut', 'stagger', 'staggerSpan']);
    expect(el.querySelectorAll('[data-timing] [data-timing-library]')).toHaveLength(8);

    await type(el.querySelector('#fl-brand-timing-base'), '250');
    expect(brand.draft?.timing.base).toBe(250);
    expect(el.querySelector('[data-timing-token="base"] [data-timing-library]')).toBeNull();
    await type(el.querySelector('#fl-brand-timing-easeOut'), 'cubic-bezier(0.2, 0, 0, 1)');
    expect(brand.draft?.timing.easeOut).toBe('cubic-bezier(0.2, 0, 0, 1)');

    (el.querySelector('[data-timing-token="easeOut"] [data-action="timing-library"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft?.timing.easeOut).toBe('cubic-bezier(0.22, 1, 0.36, 1)');
    (el.querySelector('[data-action="save"]') as HTMLButtonElement).click();
    await flushPromises();
    expect((server.requests.at(-1)?.body?.brand as BrandModel | undefined)?.timing).toMatchObject({ base: 250, easeOut: 'cubic-bezier(0.22, 1, 0.36, 1)' });
  });

  it('opens the Timing tokens or Preset motions by itself when the save refuses a timing token or a motion inside it', async () => {
    const { el } = await page();
    await openMotion(el);
    const head = (name: string): string | null | undefined => el.querySelector(`[data-fold="${name}"] .fl-brand-fold__head`)?.getAttribute('aria-expanded');
    expect([head('timing-tokens'), head('preset-motions')]).toEqual(['false', 'false']);
    expect(el.querySelector('[data-motion-group="rhythm"] [data-fold="timing-tokens"]'), 'in the Rhythm\'s block').not.toBeNull();

    await type(el.querySelector('#fl-brand-timing-base'), '250');
    server.queue([400, { ok: false, errors: [{ path: 'brand.timing.base', code: 'invalid_value', message: 'A duration is 0–5000 ms.' }] }]);
    (el.querySelector('[data-action="save"]') as HTMLButtonElement).click();
    await flushPromises();
    expect([head('timing-tokens'), head('preset-motions')]).toEqual(['true', 'false']);

    await type(el.querySelector('#fl-brand-timing-base'), '260');
    server.queue([400, { ok: false, errors: [{ path: 'brand.motions.0.name', code: 'invalid_value', message: 'Name the motion.' }] }]);
    (el.querySelector('[data-action="save"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(head('preset-motions')).toBe('true');
    expect(el.querySelector('[data-fold="preset-motions"] [data-fold-errors]')?.textContent).toBe('1 error');
  });

  /** The stage's mock, once its frame has loaded and the camera wrote it. */
  async function mock(el: HTMLElement): Promise<Document> {
    const frame = el.querySelector('[data-motion-frame]') as HTMLIFrameElement;
    await vi.waitFor(() => expect(frame.contentDocument?.querySelector('[data-mock-stage]')).toBeTruthy());
    return frame.contentDocument as Document;
  }

  /** The chip of that option in that group. */
  const chip = (el: HTMLElement, group: string, option: string): HTMLButtonElement => el.querySelector(`[data-motion-group="${group}"] [data-motion-chip="${option}"]`) as HTMLButtonElement;
  const readoutOf = (el: HTMLElement, group: string): string => el.querySelector(`[data-motion-group="${group}"] [data-motion-readout]`)?.textContent?.trim() ?? '';

  it('shows under each choice the values its option draws with, and names the other groups a shared one changes', async () => {
    const { el } = await page();
    await openMotion(el);
    const fields = (group: string): string[] => [...el.querySelectorAll(`[data-motion-group="${group}"] [data-motion-value]`)].map((f) => f.getAttribute('data-motion-value') ?? '');
    expect(fields('rhythm'), 'the shared timing').toEqual(['ease', 'navMs', 'enterMs']);
    expect(fields('navHover'), 'Auto draws nothing of its own').toEqual([]);
    expect(el.querySelector('[data-motion-values]'), 'no Values fold').toBeNull();

    chip(el, 'navHover', 'invert').click();
    await flushPromises();
    expect(fields('navHover')).toEqual(['blockPadding', 'invertMs', 'ink', 'paper']);
    expect(el.querySelector('[data-motion-group="navHover"] [data-motion-value="ink"] [data-motion-shared]'), 'shared with no chosen group').toBeNull();
    chip(el, 'buttonHover', 'fill').click();
    await flushPromises();
    expect(fields('buttonHover')).toEqual(['ink', 'paper']);
    expect(el.querySelector('[data-motion-group="buttonHover"] [data-motion-value="ink"] [data-motion-shared]')?.textContent).toBe('Also used by Navigation and link hover');
    expect(el.querySelector('[data-motion-group="navHover"] [data-motion-value="paper"] [data-motion-shared]')?.textContent).toBe('Also used by Button hover');
    chip(el, 'navHover', 'dot').click();
    await flushPromises();
    expect(fields('navHover')).toEqual(['dotSize', 'dotOffset', 'tint']);
  });

  it('offers four named curves over a curve field, the one in force checked, and plays the block\'s demo once a burst of changes is over', async () => {
    const { el, brand } = await page();
    await openMotion(el);
    const curves = (key: string): string[] => [...el.querySelectorAll(`[data-motion-value="${key}"] [data-curve]`)].map((c) => `${c.getAttribute('data-curve')}:${c.getAttribute('aria-checked')}`);
    chip(el, 'rhythm', 'lively').click();
    await flushPromises();
    expect(curves('ease')).toEqual(['Ease out:false', 'Ease in-out:false', 'Expressive:true', 'Overshoot:false']);

    (el.querySelector('[data-motion-value="ease"] [data-curve="Overshoot"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft?.motionValues).toEqual({ ease: 'cubic-bezier(0.34, 1.56, 0.64, 1)' });
    expect(curves('ease')[3]).toBe('Overshoot:true');
    expect((el.querySelector('#fl-motion-value-ease') as HTMLInputElement).value).toBe('cubic-bezier(0.34, 1.56, 0.64, 1)');
    expect([...el.querySelectorAll('[data-timing-token="easeOut"] [data-curve]')].map((c) => c.getAttribute('data-curve')), 'a timing token\'s curve too').toHaveLength(4);

    const doc = await mock(el);
    const demoHovered = (): number => doc.querySelectorAll('[data-fl-demo-hover]').length;
    chip(el, 'navHover', 'underline').click();
    await flushPromises();
    await vi.waitFor(() => expect(demoHovered(), 'the chip\'s demo is over').toBe(0), { timeout: 3000 });
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    try {
      await type(el.querySelector('#fl-motion-value-lineThickness'), '3');
      vi.advanceTimersByTime(300);
      await type(el.querySelector('#fl-motion-value-lineThickness'), '4');
      vi.advanceTimersByTime(349);
      await flushPromises();
      expect(demoHovered(), 'each change restarts the wait').toBe(0);
      vi.advanceTimersByTime(1);
      await flushPromises();
      expect(demoHovered(), 'then the links\' demo plays').toBe(1);
      expect(brand.draft?.motionValues).toMatchObject({ lineThickness: 4 });
    } finally {
      vi.useRealTimers();
    }
  });

  it('offers each choice of the motion system as a radio group, Auto first, and saves the one picked', async () => {
    const { el, brand } = await page();
    await openMotion(el);
    const groups = el.querySelectorAll('[data-motion-group]');

    expect(el.querySelector('[data-motion-system] h2')?.textContent).toBe('Motion and interactions');
    expect([...groups].map((g) => g.getAttribute('data-motion-group'))).toEqual(['rhythm', 'navHover', 'buttonHover', 'titleEntrance', 'scrollIndicator', 'scrollPace', 'listHover', 'scrollReveal', 'viewTransition']);
    for (const group of groups) {
      const radios = [...group.querySelectorAll('.fl-motion-system__chips[role="radiogroup"] [role="radio"]')];
      expect(radios[0]?.textContent?.trim()).toBe('Auto');
      expect(radios.map((r) => r.getAttribute('aria-checked'))).toEqual(radios.map((_, i) => (i === 0 ? 'true' : 'false')));
      expect(radios.every((r) => r.getAttribute('tabindex') !== '-1'), 'every chip a tab stop').toBe(true);
      expect(group.querySelector('.fl-motion-system__chips')?.getAttribute('aria-labelledby')).toBe(group.querySelector('.fl-motion-system__label')?.id);
    }
    expect([readoutOf(el, 'rhythm'), readoutOf(el, 'navHover')]).toEqual(['Auto: Your timing', 'Auto: As today']);

    chip(el, 'viewTransition', 'fade').click();
    await flushPromises();
    expect([brand.draft?.motionSystem.viewTransition, brand.draft?.pageTransition]).toEqual(['fade', true]);
    expect([chip(el, 'viewTransition', 'fade').getAttribute('aria-checked'), chip(el, 'viewTransition', 'auto').getAttribute('aria-checked')]).toEqual(['true', 'false']);
    expect(readoutOf(el, 'viewTransition')).toBe('Crossfade');
    chip(el, 'navHover', 'roll').click();
    await flushPromises();
    expect(readoutOf(el, 'navHover')).toBe('Counter (roll)');

    (el.querySelector('[data-action="save"]') as HTMLButtonElement).click();
    await flushPromises();
    const saved = server.requests.at(-1)?.body?.brand as BrandModel | undefined;
    expect([saved?.motionSystem.viewTransition, saved?.motionSystem.navHover, saved?.pageTransition]).toEqual(['fade', 'roll', true]);
  });

  it('aims the camera at the part of the group hovered or focused, and holds the whole page while Overview is on', async () => {
    const { el } = await page();
    await openMotion(el);
    const nav = el.querySelector('[data-motion-group="navHover"]') as HTMLElement;
    const rows = el.querySelector('[data-motion-group="listHover"]') as HTMLElement;
    const focus = (): string => el.querySelector('[data-motion-focus]')?.textContent?.trim() ?? '';
    const overview = el.querySelector('[data-action="motion-overview"]') as HTMLButtonElement;
    const doc = await mock(el);

    expect(focus()).toBe('Overview');
    nav.dispatchEvent(new MouseEvent('mouseenter'));
    await flushPromises();
    expect([focus(), nav.classList.contains('is-focused'), doc.body.dataset.focus]).toEqual(['Navigation and link hover', true, 'nav']);
    rows.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
    await flushPromises();
    expect([focus(), nav.classList.contains('is-focused'), rows.classList.contains('is-focused'), doc.body.dataset.focus]).toEqual(['List interaction', false, true, 'rows']);

    overview.click();
    await flushPromises();
    expect([overview.getAttribute('aria-pressed'), overview.textContent?.trim(), focus(), rows.classList.contains('is-focused'), doc.body.dataset.focus]).toEqual(['true', 'Back to focus', 'Overview', false, undefined]);
    nav.dispatchEvent(new MouseEvent('mouseenter'));
    await flushPromises();
    expect(focus(), 'hovering leaves the whole page').toBe('Overview');

    chip(el, 'titleEntrance', 'words').click();
    await flushPromises();
    expect([overview.getAttribute('aria-pressed'), focus(), doc.body.dataset.focus]).toEqual(['false', 'Headline entrance', 'title']);
  });

  it('draws the mock with the site\'s texts, the Brand and the draft\'s motion system, as the choices change', async () => {
    const { el } = await page();
    server.queue([200, { ok: true, data: { name: 'Vela', host: 'vela.example', links: ['Projects', 'Studio', 'Approach', 'Contact'], headline: 'Move unhurried' } }]);
    await openMotion(el);
    const doc = await mock(el);
    await vi.waitFor(() => expect(doc.querySelector('[data-mock-home]')?.textContent).toBe('Vela'));

    expect(server.requests.some((r) => r.method === 'GET' && r.url.includes('brand/motion-sample'))).toBe(true);
    expect(el.querySelector('[data-motion-host]')?.textContent).toBe('vela.example');
    expect([...doc.querySelectorAll('[data-mock-link]')].map((l) => l.textContent)).toEqual(['Projects', 'Studio', 'Approach', 'Contact']);
    expect(doc.querySelector('[data-mock-headline]')?.textContent).toBe('Move unhurried');
    expect(doc.getElementById('fl-brand-live')?.textContent, 'the Brand\'s values').toContain('--fl-ground-page-ink-strong');
    expect(doc.getElementById('fl-mock-system')?.textContent, 'every choice on Auto writes nothing').toBe('');
    expect(el.querySelector('.fl-motion-stage__swatches'), 'and draws with no colour').toBeNull();

    chip(el, 'titleEntrance', 'chars').click();
    chip(el, 'scrollIndicator', 'bar').click();
    await flushPromises();
    expect(doc.getElementById('fl-mock-system')?.textContent).toContain('animation: fl-sys-up');
    expect(doc.querySelectorAll('[data-mock-headline] .fl-sys-c').length).toBe('Moveunhurried'.length);
    expect(doc.querySelector('[data-fl-scroll-progress] .fl-sys-progress-fill')).not.toBeNull();
    expect(el.querySelector('[data-motion-formula]')?.textContent).toContain('Headline: Letter by letter · Indicator: Bar');
    expect([...el.querySelectorAll('[data-motion-swatch]')].map((s) => s.textContent?.trim()), 'only the colours a choice draws with').toEqual(['Tint ink-accent']);
    chip(el, 'navHover', 'invert').click();
    chip(el, 'scrollIndicator', 'rail').click();
    await flushPromises();
    expect([...el.querySelectorAll('[data-motion-swatch]')].map((s) => s.textContent?.trim())).toEqual(['Ink ink-strong', 'Paper white', 'Rule ink-muted/25']);
  });

  it('keeps the browser\'s scrollbar visible beside the side rail by default, and toggles it on with its switch', async () => {
    const { el, brand } = await page();
    await openMotion(el);
    chip(el, 'scrollIndicator', 'rail').click();
    await flushPromises();
    expect(el.querySelector('[data-motion-rail-note]')?.textContent).toContain('768px');
    const control = el.querySelector('#fl-motion-value-railScrollbar') as HTMLButtonElement;
    expect([control.getAttribute('role'), control.getAttribute('aria-checked')]).toEqual(['switch', 'false']);
    expect(el.querySelector('#fl-motion-value-railScrollbar-label')?.textContent).toBe("Hide the browser's scrollbar");

    control.click();
    await flushPromises();
    expect(brand.draft?.motionValues).toEqual({ railScrollbar: 1 });
    expect(control.getAttribute('aria-checked')).toBe('true');

    expect(el.querySelector('[data-motion-group="scrollIndicator"] #fl-motion-value-railScrollbar'), 'in the indicator\'s block').toBe(control);
    const glide = el.querySelector('[data-motion-group="scrollPace"] #fl-motion-value-linkGlide') as HTMLButtonElement;
    expect([glide.getAttribute('aria-checked'), el.querySelector('#fl-motion-value-linkGlide-label')?.textContent]).toEqual(['true', 'Links to a Section glide']);
    glide.click();
    await flushPromises();
    expect(brand.draft?.motionValues).toEqual({ railScrollbar: 1, linkGlide: 0 });
  });

  it('applies curated personalities in one click and switches readout to Custom when a single choice changes', async () => {
    const { el, brand } = await page();
    await openMotion(el);

    const editorial = el.querySelector('[data-motion-personality="editorial"]') as HTMLButtonElement;
    editorial.click();
    await flushPromises();

    expect(editorial.getAttribute('aria-pressed')).toBe('true');
    expect(el.querySelector('[data-motion-personality-readout]')?.textContent?.trim()).toBe('Editorial');
    expect(brand.draft?.motionSystem?.navHover).toBe('underline');

    chip(el, 'navHover', 'dot').click();
    await flushPromises();
    expect(el.querySelector('[data-motion-personality-readout]')?.textContent?.trim()).toBe('Custom');
  });

  it('edits the values, which make the rhythm Custom, and gives a group\'s back', async () => {
    const { el, brand } = await page();
    await openMotion(el);
    chip(el, 'rhythm', 'quiet').click();
    await flushPromises();
    expect(readoutOf(el, 'rhythm')).toBe('Quiet and minimal');
    expect((el.querySelector('#fl-motion-value-navMs') as HTMLInputElement).value).toBe('380');

    await type(el.querySelector('#fl-motion-value-navMs'), '250');
    expect(brand.draft?.motionValues).toEqual({ navMs: 250 });
    expect(readoutOf(el, 'rhythm')).toBe('Custom');
    chip(el, 'navHover', 'underline').click();
    await flushPromises();
    await type(el.querySelector('#fl-motion-value-lineThickness'), '3');
    chip(el, 'navHover', 'dot').click();
    await flushPromises();
    await type(el.querySelector('#fl-motion-value-tint'), 'ink-strong');
    await type(el.querySelector('[data-motion-value="tint"] input[type="number"]'), '40');
    expect(brand.draft?.motionValues).toEqual({ navMs: 250, lineThickness: 3, tint: 'ink-strong/40' });
    expect(el.querySelector('[data-motion-swatch="tint"]')?.textContent?.trim()).toBe('Tint ink-strong/40');
    expect(el.querySelector('#fl-motion-value-lineThickness'), 'a value the option in force does not draw with leaves its block').toBeNull();

    (el.querySelector('[data-motion-group="rhythm"] [data-action="motion-values-reset"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft?.motionValues).toEqual({ lineThickness: 3, tint: 'ink-strong/40' });
    expect(readoutOf(el, 'rhythm')).toBe('Quiet and minimal');
    expect(el.querySelector('[data-motion-group="titleEntrance"] [data-action="motion-values-reset"]'), 'nothing set there').toBeNull();

    await type(el.querySelector('#fl-motion-value-navMs'), '200');
    chip(el, 'rhythm', 'crisp').click();
    await flushPromises();
    expect(brand.draft?.motionValues, 'picking a rhythm again clears its values, not the others').toEqual({ lineThickness: 3, tint: 'ink-strong/40' });
  });

  it('shows the motion system and the motions read-only, without a way to add, paste or remove one', async () => {
    const { el } = await page({ canEdit: false });
    await openMotion(el);

    expect(el.querySelectorAll('[data-motion-row]')).toHaveLength(20);
    expect(el.querySelector('[data-action="add-motion"]')).toBeNull();
    expect(el.querySelector('#fl-brand-motion-paste')).toBeNull();
    expect([...el.querySelectorAll<HTMLButtonElement>('[data-motion-chip]')].every((c) => c.disabled)).toBe(true);
    expect((el.querySelector('#fl-motion-value-navMs') as HTMLInputElement).disabled).toBe(true);
    expect(el.querySelector('[data-action="motion-values-reset"]')).toBeNull();
    expect((el.querySelector('[data-action="motion-replay"]') as HTMLButtonElement).disabled, 'the demos still play').toBe(false);
  });
});

describe('custom text styles and length tokens UI', () => {
  it('adds, renames and removes custom text styles from the Typography tab', async () => {
    const { el, brand } = await page();
    await openTab(el, 'Typography');
    const initial = brand.draft!.textStyles.length;

    (el.querySelector('[data-action="add-text-style"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft!.textStyles).toHaveLength(initial + 1);
    expect(el.querySelector('[data-style="style-1"] [data-action="toggle-style"]')?.getAttribute('aria-expanded')).toBe('true');

    await type(el.querySelector('[data-style="style-1"] [data-field="name"]'), 'Eyebrow');
    expect(el.querySelector('[data-style="eyebrow"] [data-action="toggle-style"]')?.getAttribute('aria-expanded')).toBe('true');
    expect(el.querySelector('[data-style="eyebrow"] code')?.textContent).toBe('fl-text-eyebrow');

    (el.querySelector('[data-style="eyebrow"] [data-action="remove-text-style"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft!.textStyles).toHaveLength(initial);
  });

  it('adds, renames and removes custom spacing and radius tokens from the Spacing tab', async () => {
    const { el, brand } = await page();
    await openTab(el, 'Spacing');
    const spacingCount = brand.draft!.spacing.length;
    const radiusCount = brand.draft!.radius.length;

    (el.querySelector('[data-action="add-spacing"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft!.spacing).toHaveLength(spacingCount + 1);
    await type(el.querySelector('[data-tokens="spacing"] [data-token="space-1"] [data-field="slug"]'), 'gutter');
    expect(brand.draft!.spacing.at(-1)?.slug).toBe('gutter');
    (el.querySelector('[data-tokens="spacing"] [data-token="gutter"] [data-action="remove-token"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft!.spacing).toHaveLength(spacingCount);

    (el.querySelector('[data-action="add-radius"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft!.radius).toHaveLength(radiusCount + 1);
    (el.querySelector('[data-tokens="radius"] [data-token="rad-1"] [data-action="remove-token"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(brand.draft!.radius).toHaveLength(radiusCount);
  });
});

