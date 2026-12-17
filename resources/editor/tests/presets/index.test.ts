// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import type { App } from 'vue';
import { filterFromQuery, mountListing, readListingBoot } from '../../src/pages/index/mount';
import { navigation } from '../../src/presets/navigation';
import { createListingState, EMPTY_SETTINGS } from '../../src/presets/state';
import type { ListingBoot } from '../../src/presets/types';
import { fakeServer, type FakeServer } from '../store/helpers';
import { listingBoot, presetsOf, reviewFor, URLS } from './support';
import { chooseIn, triggerIn } from '../helpers/selectMenu';

// The presets listing pages (P4-CONTRACTS §7.1–7.4; EI E3, E60, E86–E93, E112, E114, N2–N7, N12): the
// index, the grid, every CRUD action, import, default, review, and read-only.

let app: App | null = null;
let host: HTMLElement;

/**
 * @pre none.
 * @post Returns the listing app mounted on a fresh host from boot, with server's fetch.
 */
async function mountPage(boot: ListingBoot, server: FakeServer = fakeServer(), search = ''): Promise<HTMLElement> {
  host = document.createElement('div');
  host.id = 'fl-presets';
  host.setAttribute('data-boot', JSON.stringify(boot));
  document.body.append(host);
  app = mountListing(host, { fetch: server.fetch, search });
  await flushPromises();
  return host;
}

/**
 * @pre the element exists.
 * @post Returns the element matching selector inside root; throws when there is none.
 */
function $(root: ParentNode, selector: string): HTMLElement {
  const el = root.querySelector<HTMLElement>(selector);
  if (el === null) {
    throw new Error(`No element ${selector}`);
  }
  return el;
}

/**
 * @pre input is a text field.
 * @post input holds value and an input event was dispatched.
 */
async function type(input: HTMLElement, value: string): Promise<void> {
  (input as HTMLInputElement).value = value;
  input.dispatchEvent(new Event('input', { bubbles: true }));
  await flushPromises();
}

/**
 * @pre a card of handle exists.
 * @post Its action menu is open and item key was chosen.
 */
async function cardAction(root: HTMLElement, handle: string, key: string): Promise<void> {
  const card = $(root, `[data-preset="${handle}"]`);
  $(card, '[data-action="menu"]').click();
  await flushPromises();
  $(card, `[data-menu-item="${key}"]`).click();
  await flushPromises();
}

/** Refresh replies: the component's presets list, then the reviews. */
function refreshReplies(component: string, extra: Record<string, unknown>[] = []): Array<[number, unknown]> {
  return [
    [200, { ok: true, data: [...presetsOf(component), ...extra] }],
    [200, { ok: true, data: [] }],
  ];
}

beforeEach(() => {
  vi.spyOn(navigation, 'assign').mockImplementation(() => undefined);
});

afterEach(() => {
  app?.unmount();
  app = null;
  host?.remove();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

describe('boot', () => {
  it('reads the data-boot payload and refuses a malformed one', () => {
    const el = document.createElement('div');
    el.setAttribute('data-boot', JSON.stringify(listingBoot(null)));
    expect(readListingBoot(el).page).toBe('index');
    el.setAttribute('data-boot', '{"page":"elsewhere"}');
    expect(() => readListingBoot(el)).toThrow('no page');
    el.setAttribute('data-boot', 'nope');
    expect(() => readListingBoot(el)).toThrow('not valid JSON');
    expect(filterFromQuery('?review=open')).toBe('open');
    expect(filterFromQuery('?review=bogus')).toBe('all');
  });
});

describe('index cards of the site\'s own components', () => {
  it('previews a custom or imported component with its default preset over its category\'s sketch, which shows while it loads, and sketches it without one', async () => {
    const observed: Array<() => void> = [];
    vi.stubGlobal(
      'IntersectionObserver',
      class {
        constructor(private readonly callback: IntersectionObserverCallback) {}
        observe(): void {
          observed.push(() => this.callback([{ isIntersecting: true } as IntersectionObserverEntry], this as unknown as IntersectionObserver));
        }
        disconnect(): void {}
      },
    );
    const boot = listingBoot(null);
    const own = { ...boot.components.find((c) => c.handle === 'hero')!, handle: 'key-figures', name: 'Key figures', icon: 'key-figures', group: 'custom' as const, customisation: { marks: ['own'] as const, variants: {}, originalChanged: false }, preview: { uid: 'kf-1', variant: 'default' } };
    const bare = { ...own, handle: 'stats', name: 'Stats', icon: 'stats', preview: null };
    const root = await mountPage({ ...boot, components: [...boot.components, own, bare] });
    observed.forEach((show) => show());
    await flushPromises();

    expect($(root, '[data-component="key-figures"] iframe').getAttribute('src')).toBe(`${URLS.preview}/kf-1`);
    expect($(root, '[data-component="key-figures"] [data-fl-skeleton]').dataset.flSkeleton).toBe('modules');
    expect($(root, '[data-component="key-figures"] [data-fl-skeleton]').closest('.fl-pl-index__under')).not.toBeNull();
    expect($(root, '[data-component="stats"] [data-fl-skeleton]').dataset.flSkeleton).toBe('modules');
    // A library component keeps its sketch even when it has a preset to preview.
    const heroWithPreview = await mountPage({ ...boot, components: boot.components.map((c) => (c.handle === 'hero' ? { ...c, preview: { uid: 'h-1', variant: 'default' } } : c)) });
    expect($(heroWithPreview, '[data-component="hero"] [data-fl-skeleton]').dataset.flSkeleton).toBe('hero');
  });
});

describe('customisations in code (P2-CONTRACTS §1.6)', () => {
  it('marks a customised component\'s card, names its variants where it has several, and says when an original changed', async () => {
    const boot = listingBoot(null);
    const components = boot.components.map((item) =>
      item.handle === 'feature'
        ? { ...item, customisation: { marks: ['fork', 'ejected'] as const, variants: { ejected: ['grid'] }, originalChanged: true } }
        : item.handle === 'hero'
          ? { ...item, customisation: { marks: ['wrapped'] as const, variants: { wrapped: ['default'] }, originalChanged: false } }
          : item,
    );
    const root = await mountPage({ ...boot, components });
    const feature = $(root, '[data-component="feature"] [data-fl-customisation]');
    const hero = $(root, '[data-component="hero"] [data-fl-customisation]');

    expect([...feature.querySelectorAll('[data-fl-mark]')].map((el) => el.textContent?.trim())).toEqual(['Customised: Fork', 'Customised: Ejected: grid', 'Original changed']);
    expect($(feature, '[data-fl-mark="original-changed"]').classList.contains('fl-pl-badge--open')).toBe(true);
    expect(hero.textContent?.trim()).toBe('Customised: Wrapped');
    expect(root.querySelector('[data-component="content"] [data-fl-customisation]')).toBeNull();
  });

  it('says on a customised component\'s grid how the site customises it', async () => {
    const boot = listingBoot('hero');
    const components = boot.components.map((item) => (item.handle === 'hero' ? { ...item, customisation: { marks: ['ejected'] as const, variants: { ejected: ['default'] }, originalChanged: true } } : item));
    const root = await mountPage({ ...boot, components });
    const line = $(root, '[data-fl-grid-customisation]');

    expect(line.textContent).toContain('Customised in the site\'s code:');
    expect(line.textContent).toContain('craft fields-library/components/check');
    expect(root.querySelector('[data-fl-grid-customisation] [data-fl-mark="ejected"]')).not.toBeNull();
  });
});

describe('index (E86, E87)', () => {
  it('groups components by category, each card its sketch and its name opening the grid, with its open-review badge', async () => {
    const hero = presetsOf('hero')[0]!;
    const boot = listingBoot(null, {}, [reviewFor(hero, 'open', 'Gap too wide')]);
    const root = await mountPage(boot);
    const categories = [...root.querySelectorAll<HTMLElement>('[data-category]')].map((el) => el.dataset.category);
    expect(categories).toEqual(['modules', 'sections', 'globals', 'styles']);
    expect($(root, '[data-category="modules"] [data-fl-category-count]').textContent?.trim()).toBe(String(boot.components.filter((c) => c.category === 'modules').length));
    // The Section's layers, its popups and its cursor label, are entries of their own, and of its category's count.
    expect($(root, '[data-fl-index-count]').textContent?.trim()).toBe(`${boot.components.length + 2} components`);
    expect($(root, '[data-category="sections"] [data-fl-category-count]').textContent?.trim()).toBe('3');
    const heroCard = $(root, '[data-component="hero"]');
    expect($(heroCard, '[data-fl-skeleton]').dataset.flSkeleton).toBe('hero');
    expect($(heroCard, '[data-link="grid"]').getAttribute('href')).toBe(`${URLS.presets}/hero`);
    expect($(heroCard, '[data-link="grid"]').textContent?.trim()).toBe('Hero');
    expect($(heroCard, '[data-badge="open-reviews"]').getAttribute('href')).toBe(`${URLS.presets}/hero?review=open`);
    // The card says what the component is, not how many presets or variants it has.
    expect(heroCard.textContent).not.toMatch(/\d+ presets?/);
    expect($(root, '[data-component="entries"]').textContent).not.toContain('Cards · Portfolio · Featured');
    expect($(root, '[data-category="styles"]').textContent).toContain('Testimonials card');
    expect($(root, '[data-component="button-style"] [data-fl-visual]').dataset.flVisual).toBe('specimen');
    expect($(root, '[data-fl-open-reviews]').textContent).toContain('Gap too wide');
    expect(root.querySelector('[data-action="import"]')).not.toBeNull();
  });

  it('filters to the components with open reviews', async () => {
    const hero = presetsOf('hero')[0]!;
    const root = await mountPage(listingBoot(null, {}, [reviewFor(hero, 'open')]));
    const box = $(root, 'input[data-field="only-open"]') as HTMLInputElement;
    box.checked = true;
    box.dispatchEvent(new Event('change'));
    await flushPromises();
    expect([...root.querySelectorAll('[data-component]')].map((el) => (el as HTMLElement).dataset.component)).toEqual(['hero']);
  });

  it('finds components by name or handle as you type, says how many of all it shows, and when none matches', async () => {
    const hero = presetsOf('hero')[0]!;
    const boot = listingBoot(null, {}, [reviewFor(hero, 'open')]);
    // The Section's layers, its popups and its cursor label, are entries of their own.
    const total = boot.components.length + 2;
    const root = await mountPage(boot);
    const shown = (): string[] => [...root.querySelectorAll<HTMLElement>('[data-component]')].map((el) => el.dataset.component!);
    const search = $(root, 'input[data-field="search"]');
    expect($(root, `label[for="${search.id}"]`).textContent?.trim()).toBe('Search components');

    await type(search, '  HERO ');
    expect(shown()).toEqual(['hero-carousel', 'hero']);
    expect($(root, '[data-fl-index-count]').textContent?.trim()).toBe(`2 of ${total} components`);
    expect([...root.querySelectorAll<HTMLElement>('[data-category]')].map((el) => el.dataset.category)).toEqual(['modules']);

    await type(search, 'feature');
    expect(shown()).toEqual(['feature']);

    await type(search, 'zzz');
    expect(shown()).toEqual([]);
    expect(root.querySelector('[data-category]')).toBeNull();
    expect($(root, '[data-fl-empty]').textContent?.trim()).toBe('No component matches “zzz”.');

    await type(search, '');
    expect(shown()).toHaveLength(total);
    expect($(root, '[data-fl-index-count]').textContent?.trim()).toBe(`${total} components`);

    // The search and the open-reviews filter narrow together.
    const open = $(root, 'input[data-field="only-open"]') as HTMLInputElement;
    open.checked = true;
    open.dispatchEvent(new Event('change'));
    await type(search, 'carousel');
    expect(shown()).toEqual([]);
    await type(search, 'her');
    expect(shown()).toEqual(['hero']);
  });

  it('hides import while read-only (N6)', async () => {
    const root = await mountPage(listingBoot(null, { canEdit: false }));
    expect(root.querySelector('[data-action="import"]')).toBeNull();
  });
});

describe('grid (E88–E92)', () => {
  it('shows a card per preset with its lazy thumbnail, editor link, handle and badges', async () => {
    const observed: Array<() => void> = [];
    vi.stubGlobal(
      'IntersectionObserver',
      class {
        constructor(private readonly callback: IntersectionObserverCallback) {}
        observe(): void {
          observed.push(() => this.callback([{ isIntersecting: true } as IntersectionObserverEntry], this as unknown as IntersectionObserver));
        }
        disconnect(): void {}
      },
    );
    const presets = presetsOf('hero');
    const root = await mountPage(listingBoot('hero', {}, [reviewFor(presets[0]!, 'open', 'Check')]));
    const cards = root.querySelectorAll('[data-preset]');
    expect(cards).toHaveLength(presets.length);
    const first = $(root, `[data-preset="${presets[0]!.handle}"]`);
    expect(first.querySelector('iframe')).toBeNull();
    observed.forEach((fire) => fire());
    await flushPromises();
    expect($(first, 'h3 a').getAttribute('href')).toBe(`${URLS.presets}/hero/${presets[0]!.uid}`);
    expect($(first, 'iframe').getAttribute('src')).toBe(`${URLS.preview}/${presets[0]!.uid}`);
    expect($(first, 'iframe').getAttribute('aria-hidden')).toBe('true');
    expect(first.querySelector('[data-badge="review-open"]')).not.toBeNull();
    expect(first.querySelector('[data-badge="variant"]')).toBeNull();
  });

  it('groups a multi-variant component by variant and lists styles as rows with element thumbnails', async () => {
    let root = await mountPage(listingBoot('entries'));
    expect([...root.querySelectorAll<HTMLElement>('[data-group]')].map((el) => el.dataset.group)).toEqual(['cards', 'portfolio', 'featured']);
    app?.unmount();
    host.remove();
    root = await mountPage(listingBoot('button-style'));
    expect(root.querySelector('.fl-pl-grid__items--list')).not.toBeNull();
    expect(root.querySelector('.fl-pl-thumb--element')).not.toBeNull();
    expect(root.querySelector('[data-badge="default"]')).not.toBeNull();
  });

  it('groups section presets as Default and Band, without the popups, which have a grid of their own, and no heading switch: a heading shows only with text (E91)', async () => {
    const root = await mountPage(listingBoot('section'));
    expect([...root.querySelectorAll<HTMLElement>('[data-group]')].map((el) => el.dataset.group)).toEqual(['default', 'band']);
    expect(root.querySelector('[data-preset="popup-centered"]')).toBeNull();
    expect(root.querySelector('.fl-pl-grid__title')?.textContent).toBe('Section presets');
    expect(root.querySelector('[data-action="with-heading"], [data-action="without-heading"]')).toBeNull();
    expect(root.querySelector('[data-preset="vertical-none"]')).not.toBeNull();
  });

  it('lists a layer variant\'s presets in a grid of their own, titled by the variant, which New preset creates in (popups)', async () => {
    const root = await mountPage(listingBoot('section', { variant: 'popup' }));
    expect(root.querySelector('.fl-pl-grid__title')?.textContent).toBe('Popup presets');
    expect([...root.querySelectorAll<HTMLElement>('[data-preset]')].map((el) => el.dataset.preset)).toEqual(['popup-centered', 'popup-side', 'popup-full']);
    expect(root.querySelector('.fl-pl-grid__count')?.textContent).toContain('3 presets');
    (root.querySelector('[data-action="new"]') as HTMLButtonElement).click();
    await flushPromises();
    const variant = document.querySelector('[data-field="variant"]');
    expect(variant?.textContent).toContain('Popup');
    expect(triggerIn(variant)?.disabled).toBe(true);
  });

  it('offers no «Make default» on a layer variant\'s preset, which the server refuses as a default (popups)', async () => {
    const root = await mountPage(listingBoot('section', { variant: 'popup' }));
    const card = $(root, '[data-preset="popup-centered"]');
    $(card, '[data-action="menu"]').click();
    await flushPromises();
    expect(card.querySelector('[data-menu-item="duplicate"]')).not.toBeNull();
    expect(card.querySelector('[data-menu-item="default"]')).toBeNull();
  });

  it('shows on each preset card where it is used, and nothing on an unused one', async () => {
    const [used, unused] = presetsOf('hero');
    const root = await mountPage(listingBoot('hero', { usage: { [used!.uid]: { places: ['Home'], presets: [] } } }));
    const badge = root.querySelector(`[data-preset="${used!.handle}"] [data-badge="usage"]`);
    expect(badge?.getAttribute('title')).toBe('Used on Home');
    expect(badge?.textContent).toContain('Home');
    expect(root.querySelector(`[data-preset="${unused!.handle}"] [data-badge="usage"]`)).toBeNull();
  });

  it('gives a layer variant a card of its own after its component on the index, opening its grid (popups, the cursor label)', async () => {
    const root = await mountPage(listingBoot(null));
    const cards = [...root.querySelectorAll<HTMLElement>('[data-category="sections"] [data-component]')];
    expect(cards.map((card) => [card.dataset.component, card.dataset.variant ?? null])).toEqual([['section', null], ['section', 'popup'], ['section', 'cursor']]);
    expect(cards[1]?.querySelector<HTMLAnchorElement>('[data-link="grid"]')?.textContent).toBe('Popup');
    expect(cards[1]?.querySelector<HTMLAnchorElement>('[data-link="grid"]')?.getAttribute('href')).toBe(`${URLS.presets}/section?variant=popup`);
    expect(cards[2]?.querySelector<HTMLAnchorElement>('[data-link="grid"]')?.textContent).toBe('Cursor label');
    expect(cards[2]?.querySelector<HTMLAnchorElement>('[data-link="grid"]')?.getAttribute('href')).toBe(`${URLS.presets}/section?variant=cursor`);
  });

  it('searches and filters by review, starting from the review query', async () => {
    const presets = presetsOf('hero');
    const root = await mountPage(listingBoot('hero', {}, [reviewFor(presets[1]!, 'open')]), fakeServer(), '?review=open');
    expect([...root.querySelectorAll<HTMLElement>('[data-preset]')].map((el) => el.dataset.preset)).toEqual([presets[1]!.handle]);
    await chooseIn($(root, '[data-field="review-filter"]'), 'all');
    await type($(root, 'input[data-field="search"]'), 'cent');
    expect([...root.querySelectorAll<HTMLElement>('[data-preset]')].map((el) => el.dataset.preset)).toEqual(['centered']);
  });

  it('is read-only without canEdit: no create, import or write actions, review kept (N6, Q2)', async () => {
    const root = await mountPage(listingBoot('hero', { canEdit: false }));
    expect(root.querySelector('[data-action="new"]')).toBeNull();
    expect(root.querySelector('[data-action="import"]')).toBeNull();
    $(root, '[data-preset="split"] [data-action="menu"]').click();
    await flushPromises();
    const items = [...root.querySelectorAll<HTMLElement>('[data-preset="split"] [data-menu-item]')].map((el) => el.dataset.menuItem);
    expect(items).toEqual(['open', 'review', 'export']);
    expect($(root, '[data-menu-item="open"]').textContent?.trim()).toBe('View');
    expect(root.querySelector('[data-action="export"]')).not.toBeNull();
  });
});

describe('create (N2, E3)', () => {
  it('creates from a variant’s empty settings and opens the editor', async () => {
    const server = fakeServer((req) => [200, { ok: true, data: { ...presetsOf('entries')[0]!, uid: 'new-uid', handle: String(req.body?.handle), name: String(req.body?.name) } }]);
    const root = await mountPage(listingBoot('entries'), server);
    $(root, '[data-action="new"]').click();
    await flushPromises();
    const dialog = $(root, '[role="dialog"]');
    expect(document.activeElement).toBe($(dialog, 'input[data-field="name"]'));
    await chooseIn($(dialog, '[data-field="variant"]'), 'portfolio');
    expect(($(dialog, 'input[data-field="name"]') as HTMLInputElement).value).toBe('New portfolio preset');
    expect(($(dialog, 'input[data-field="handle"]') as HTMLInputElement).value).toBe('new-portfolio-preset');
    await type($(dialog, 'input[data-field="name"]'), 'Promo Grid');
    expect(($(dialog, 'input[data-field="handle"]') as HTMLInputElement).value).toBe('promo-grid');
    $(dialog, 'button[data-action="create"]').click();
    await flushPromises();
    expect(server.requests.at(-1)).toMatchObject({ method: 'POST', body: { component: 'entries', variant: 'portfolio', handle: 'promo-grid', name: 'Promo Grid', settings: EMPTY_SETTINGS } });
    expect(new URL(server.requests.at(-1)!.url).pathname).toBe('/admin/fields-library/api/presets');
    expect(navigation.assign).toHaveBeenCalledWith(`${URLS.presets}/entries/new-uid`);
  });

  it('validates the handle as it is typed and shows the API’s handle_taken at the field', async () => {
    const server = fakeServer(() => [400, { ok: false, errors: [{ path: 'handle', code: 'handle_taken', message: 'Handle “x” is taken.' }] }]);
    const root = await mountPage(listingBoot('hero'), server);
    $(root, '[data-action="new"]').click();
    await flushPromises();
    const dialog = $(root, '[role="dialog"]');
    const handle = $(dialog, 'input[data-field="handle"]');
    await type(handle, 'Not Kebab');
    expect(handle.getAttribute('aria-invalid')).toBe('true');
    expect(($(dialog, 'button[data-action="create"]') as HTMLButtonElement).disabled).toBe(true);
    await type(handle, 'split');
    expect(dialog.textContent).toContain('already uses this handle');
    await type(handle, 'brand-new');
    $(dialog, 'button[data-action="create"]').click();
    await flushPromises();
    expect(dialog.textContent).toContain('Handle “x” is taken.');
    expect(navigation.assign).not.toHaveBeenCalled();
  });

  it('creates from a preset through the duplicate API ("new preset from this")', async () => {
    const split = presetsOf('hero').find((p) => p.handle === 'split')!;
    const server = fakeServer(() => [200, { ok: true, data: { ...split, uid: 'copy-uid' } }]);
    const root = await mountPage(listingBoot('hero'), server);
    await cardAction(root, 'split', 'new-from');
    const dialog = $(root, '[role="dialog"]');
    expect(($(dialog, 'input[data-field="name"]') as HTMLInputElement).value).toBe('Split (copy)');
    expect(($(dialog, 'input[data-field="handle"]') as HTMLInputElement).value).toBe('split-copy');
    $(dialog, 'button[data-action="create"]').click();
    await flushPromises();
    expect(new URL(server.requests.at(-1)!.url).pathname).toBe(`/admin/fields-library/api/presets/${split.uid}/duplicate`);
    expect(server.requests.at(-1)!.body).toEqual({ name: 'Split (copy)', handle: 'split-copy' });
    expect(navigation.assign).toHaveBeenCalledWith(`${URLS.presets}/hero/copy-uid`);
  });

  it('closes on Escape and returns focus to the button that opened it', async () => {
    const root = await mountPage(listingBoot('hero'));
    const button = $(root, '[data-action="new"]');
    button.focus();
    button.click();
    await flushPromises();
    $(root, '[role="dialog"]').dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    await flushPromises();
    expect(root.querySelector('[role="dialog"]')).toBeNull();
    expect(document.activeElement).toBe(button);
  });
});

describe('duplicate, rename, default (N3, E3, E60, N12)', () => {
  it('duplicates with a free handle and refreshes the list', async () => {
    const split = presetsOf('hero').find((p) => p.handle === 'split')!;
    const copy = { ...split, uid: 'dup-uid', handle: 'split-copy', name: 'Split (copy)', sortOrder: 99 };
    const server = fakeServer();
    server.queue([200, { ok: true, data: copy }], ...refreshReplies('hero', [copy]));
    const root = await mountPage(listingBoot('hero'), server);
    await cardAction(root, 'split', 'duplicate');
    $(root, '[role="dialog"] [data-action="save-details"]').click();
    await flushPromises();
    expect(server.requests[0]).toMatchObject({ method: 'POST', body: { name: 'Split (copy)', handle: 'split-copy' } });
    expect(root.querySelector('[data-preset="split-copy"]')).not.toBeNull();
    expect($(root, '[data-fl-notice]').textContent).toContain('a copy of “Split”');
    expect(root.querySelector('[role="dialog"]')).toBeNull();
  });

  it('renames with the preset’s version and closes on a 409 with a notice', async () => {
    const server = fakeServer();
    server.queue([409, { ok: false, data: presetsOf('hero')[0], errors: [{ path: 'expectedVersion', code: 'version_conflict', message: 'Changed.' }] }], ...refreshReplies('hero'));
    const root = await mountPage(listingBoot('hero'), server);
    await cardAction(root, 'split', 'details');
    const dialog = $(root, '[role="dialog"]');
    expect(dialog.textContent).toContain('Variant');
    await type($(dialog, 'input[data-field="name"]'), 'Split hero');
    await type($(dialog, 'input[data-field="sortOrder"]'), '3');
    $(dialog, '[data-action="save-details"]').click();
    await flushPromises();
    expect(server.requests[0]!.body).toEqual({ name: 'Split hero', handle: 'split', sortOrder: 3, expectedVersion: '2026-10-14T10:00:00+00:00' });
    expect($(root, '[data-fl-notice]').textContent).toContain('changed elsewhere');
  });

  it('makes a preset the default (the server clears the other one)', async () => {
    const server = fakeServer();
    server.queue([200, { ok: true, data: { ...presetsOf('hero').find((p) => p.handle === 'centered')!, isDefault: true } }], ...refreshReplies('hero'));
    const root = await mountPage(listingBoot('hero'), server);
    await cardAction(root, 'centered', 'default');
    expect(server.requests[0]!.body).toEqual({ isDefault: true, expectedVersion: '2026-10-14T10:00:00+00:00' });
    expect($(root, '[data-fl-notice]').textContent).toContain('is now the default');
  });

  it('keeps the default when the server refuses (409 in_use), listing the presets that fall back to it', async () => {
    const message = 'The button-style preset “Primary” is the default style of 2 presets. Make another button-style preset the default first.';
    const usage = {
      content: [],
      presets: [
        { uid: 'c1', component: 'cta', handle: 'text-left', name: 'Text left', via: 'default', paths: ['nodes.button'] },
        { uid: 'n1', component: 'nav', handle: 'links-left', name: 'Links left', via: 'default', paths: ['nodes.mobileCta'] },
      ],
    };
    const server = fakeServer();
    server.queue([409, { ok: false, data: usage, errors: [{ path: 'isDefault', code: 'in_use', message }] }], ...refreshReplies('button-style'));
    const root = await mountPage(listingBoot('button-style'), server);
    await cardAction(root, 'primary', 'default');
    const notice = $(root, '[data-fl-notice]');
    expect(server.requests[0]!.body).toEqual({ isDefault: false, expectedVersion: '2026-10-14T10:00:00+00:00' });
    expect(notice.classList.contains('fl-pl-messages--error')).toBe(true);
    expect($(notice, '.fl-pl__notice-text').textContent).toBe('“Primary” stays the default: presets still fall back to it.');
    expect($(notice, '.fl-pl__notice-list').textContent).toBe(message);
    expect([...notice.querySelectorAll<HTMLElement>('[data-usage-via="default"] a')].map((a) => a.getAttribute('href'))).toEqual([`${URLS.presets}/cta/c1`, `${URLS.presets}/nav/n1`]);
    expect($(notice, '[data-fl-usage-default]').textContent).toContain('because it is the button-style default');
    expect($(root, '[data-preset="primary"] [data-badge="default"]')).not.toBeNull();
  });

  it('keeps the default when blocks with no preset of their own rely on it, naming them «element › field»', async () => {
    const message = 'The hero preset “Split” is the default of 2 values with no preset of their own. Make another hero preset the default first.';
    const usage = {
      content: [
        { elementId: 100, siteId: 1, title: 'Engine', cpEditUrl: 'https://cp.test/admin/entries/engine/10', type: 'entry', field: 'fl_hero_dropdown', fieldName: 'Hero', rootId: 10, via: 'default' },
        { elementId: 200, siteId: 1, title: 'Header', cpEditUrl: null, type: 'global', field: 'fl_header_hero', fieldName: 'Header hero', rootId: 200, via: 'default' },
      ],
      presets: [],
    };
    const server = fakeServer();
    server.queue([409, { ok: false, data: usage, errors: [{ path: 'isDefault', code: 'in_use', message }] }], ...refreshReplies('hero'));
    const root = await mountPage(listingBoot('hero'), server);
    await cardAction(root, 'split', 'default');
    const notice = $(root, '[data-fl-notice]');
    const rows = [...notice.querySelectorAll<HTMLElement>('[data-fl-usage] li')];
    expect($(notice, '.fl-pl__notice-text').textContent).toBe('“Split” stays the default: blocks with no preset of their own still rely on it.');
    expect($(notice, '.fl-pl__notice-list').textContent).toBe(message);
    expect(rows.map((row) => [row.dataset.usageVia, row.textContent?.replace(/\s+/g, ' ').trim()])).toEqual([
      ['default', 'Engine › Hero (relies on the default)'],
      ['default', 'Header › Header hero (relies on the default)'],
    ]);
    expect($(rows[0]!, 'a').getAttribute('href')).toBe('https://cp.test/admin/entries/engine/10');
    expect($(notice, '[data-fl-usage-default-content]').textContent).toBe(
      'Fields marked “relies on the default” have no hero preset picked, so they render this preset because it is the hero default. Make another hero preset the default, or pick a preset in those fields, first.',
    );
    expect(notice.querySelector('[data-fl-usage-default]')).toBeNull();
  });

  it('shows a plain error notice for other refusals of the default toggle', async () => {
    const server = fakeServer();
    server.queue([403, { ok: false, errors: [{ path: '', code: 'read_only', message: 'Read-only.' }] }], ...refreshReplies('hero'));
    const root = await mountPage(listingBoot('hero'), server);
    await cardAction(root, 'split', 'default');
    const notice = $(root, '[data-fl-notice]');
    expect($(notice, '.fl-pl__notice-text').textContent).toBe('The default could not be changed.');
    expect(notice.querySelector('[data-fl-usage]')).toBeNull();
  });
});

describe('delete (N4, owner decision §0.1.4)', () => {
  it('is blocked while content or presets use the preset, listing them with links', async () => {
    const usage = {
      content: [
        { elementId: 100, siteId: 1, title: 'Home', cpEditUrl: 'https://cp.test/admin/entries/pages/1', type: 'entry', field: 'fl_hero_dropdown' },
        { elementId: 101, siteId: 1, title: 'Home (old)', cpEditUrl: null, type: 'revision', field: 'fl_hero_dropdown' },
      ],
      presets: [{ uid: 'p1', component: 'nav', handle: 'links-left', via: 'ref' }],
    };
    const server = fakeServer(() => [200, { ok: true, data: usage }]);
    const root = await mountPage(listingBoot('hero'), server);
    await cardAction(root, 'split', 'delete');
    const dialog = $(root, '[role="alertdialog"]');
    expect(dialog.querySelector('[data-fl-delete-blocked]')).not.toBeNull();
    expect($(dialog, '[data-usage-type="entry"] a').getAttribute('href')).toBe('https://cp.test/admin/entries/pages/1');
    expect($(dialog, '[data-usage-type="revision"]').textContent).toContain('not blocking');
    expect($(dialog, '[data-usage-type="preset"] a').getAttribute('href')).toBe(`${URLS.presets}/nav/p1`);
    expect(dialog.querySelector('[data-action="confirm-delete"]')).toBeNull();
    expect(server.requests.every((r) => r.method === 'GET')).toBe(true);
  });

  it('lists each place the user may not view as such, without the element ids the server leaves out', async () => {
    const hidden = { siteId: 1, title: null, cpEditUrl: null, hidden: true, type: 'entry', field: 'fl_hero_dropdown', fieldName: 'Hero' };
    const usage = { content: [hidden, hidden, { elementId: 100, siteId: 1, title: 'Home', cpEditUrl: null, type: 'entry', field: 'fl_hero_dropdown', fieldName: 'Hero' }], presets: [] };
    const root = await mountPage(listingBoot('hero'), fakeServer(() => [200, { ok: true, data: usage }]));
    await cardAction(root, 'split', 'delete');
    const rows = [...$(root, '[role="alertdialog"]').querySelectorAll<HTMLElement>('[data-usage-type="entry"] li')];
    expect(rows.map((row) => row.textContent?.trim())).toEqual(['A place you can’t view › Hero', 'A place you can’t view › Hero', 'Home › Hero']);
  });

  it('is blocked for the default style while presets fall back to it, labelling them and saying how to unblock', async () => {
    const usage = {
      content: [],
      presets: [
        { uid: 'n1', component: 'nav', handle: 'links-left', name: 'Links left', via: 'ref', paths: ['nodes.cta.ref'] },
        { uid: 'c1', component: 'cta', handle: 'text-left', name: 'Text left', via: 'default', paths: ['nodes.button'] },
        { uid: 'n1', component: 'nav', handle: 'links-left', name: 'Links left', via: 'default', paths: ['nodes.mobileCta'] },
      ],
    };
    const server = fakeServer(() => [200, { ok: true, data: usage }]);
    const root = await mountPage(listingBoot('button-style'), server);
    await cardAction(root, 'primary', 'delete');
    const dialog = $(root, '[role="alertdialog"]');
    const rows = [...dialog.querySelectorAll<HTMLElement>('[data-usage-type="preset"] li')];
    expect(dialog.querySelector('[data-fl-delete-blocked]')).not.toBeNull();
    expect(rows.map((row) => [row.dataset.usageVia, row.textContent?.replace(/\s+/g, ' ').trim()])).toEqual([
      ['ref', 'nav / links-left · element style'],
      ['default', 'cta / text-left · default style'],
      ['default', 'nav / links-left · default style'],
    ]);
    expect($(rows[1]!, 'a').getAttribute('href')).toBe(`${URLS.presets}/cta/c1`);
    expect($(dialog, '[data-fl-usage-default]').textContent).toBe(
      'Presets marked “default style” have elements with no style picked, which fall back to this preset because it is the button-style default. Make another button-style preset the default, or pick a style on those elements, first.',
    );
    expect(dialog.querySelector('[data-action="confirm-delete"]')).toBeNull();
    expect(server.requests.every((r) => r.method === 'GET')).toBe(true);
  });

  it('is blocked for the default while blocks rely on it, beside the blocks that chose it, saying how to unblock', async () => {
    const usage = {
      content: [
        { elementId: 107, siteId: 1, title: 'Engine', cpEditUrl: 'https://cp.test/admin/entries/engine/10', type: 'entry', field: 'fl_hero_dropdown', fieldName: 'Hero', rootId: 10 },
        { elementId: 100, siteId: 1, title: 'Engine', cpEditUrl: 'https://cp.test/admin/entries/engine/10', type: 'entry', field: 'fl_hero_dropdown', fieldName: 'Hero', rootId: 10, via: 'default' },
        { elementId: 101, siteId: 1, title: 'Draft page', cpEditUrl: null, type: 'draft', field: 'fl_hero_dropdown', fieldName: 'Hero', rootId: 12, via: 'default' },
      ],
      presets: [],
    };
    const server = fakeServer(() => [200, { ok: true, data: usage }]);
    const root = await mountPage(listingBoot('hero'), server);
    await cardAction(root, 'split', 'delete');
    const dialog = $(root, '[role="alertdialog"]');
    const text = (selector: string): Array<string | undefined> => [...dialog.querySelectorAll<HTMLElement>(selector)].map((li) => li.textContent?.replace(/\s+/g, ' ').trim());
    expect($(dialog, '[data-fl-delete-blocked]').textContent).toBe(
      'This preset is still in use, so it cannot be deleted. Change the ones that chose it to another preset and make another hero preset the default for the ones that rely on it, then delete it.',
    );
    expect(text('[data-usage-type="entry"] li')).toEqual(['Engine › Hero', 'Engine › Hero (relies on the default)']);
    expect(text('[data-usage-type="draft"] li')).toEqual(['Draft page › Hero (relies on the default)']);
    expect([...dialog.querySelectorAll<HTMLElement>('[data-usage-type="entry"] li')].map((li) => li.dataset.usageVia ?? null)).toEqual([null, 'default']);
    expect($(dialog, '[data-fl-usage-default-content]').textContent).toContain('because it is the hero default');
    expect(dialog.querySelector('[data-action="confirm-delete"]')).toBeNull();
    expect(server.requests.every((r) => r.method === 'GET')).toBe(true);
  });

  it('blocks the delete of a preset a page template uses, naming the template', async () => {
    const server = fakeServer(() => [200, { ok: true, data: { content: [], presets: [], templates: [{ uid: 't1', handle: 'home', name: 'Home', paths: ['sections.0.modules.0.preset'] }] } }]);
    const root = await mountPage(listingBoot('hero'), server);
    await cardAction(root, 'split', 'delete');
    const dialog = $(root, '[role="alertdialog"]');
    expect(dialog.querySelector('[data-fl-delete-blocked]')).not.toBeNull();
    expect($(dialog, '[data-usage-type="template"]').textContent).toContain('Page templates (1)');
    expect($(dialog, '[data-usage-type="template"] li').textContent).toBe('Home');
    expect(dialog.querySelector('[data-action="confirm-delete"]')).toBeNull();
  });

  it('shows no default-style hint when only refs use the preset', async () => {
    const server = fakeServer(() => [200, { ok: true, data: { content: [], presets: [{ uid: 'p1', component: 'nav', handle: 'links-left', via: 'refs' }] } }]);
    const root = await mountPage(listingBoot('hero'), server);
    await cardAction(root, 'split', 'delete');
    const dialog = $(root, '[role="alertdialog"]');
    expect($(dialog, '[data-usage-via="refs"]').textContent).toContain('nested component');
    expect(dialog.querySelector('[data-fl-usage-default]')).toBeNull();
  });

  it('deletes an unused preset with its version, and shows a 409 in_use refusal from the server', async () => {
    const server = fakeServer();
    server.queue(
      [200, { ok: true, data: { content: [], presets: [] } }],
      [409, { ok: false, data: { content: [{ elementId: 5, siteId: 1, title: 'Draft page', cpEditUrl: null, type: 'draft', field: 'fl_hero_dropdown' }], presets: [] }, errors: [{ path: 'uid', code: 'in_use', message: 'Still used.' }] }],
    );
    const root = await mountPage(listingBoot('hero'), server);
    await cardAction(root, 'split', 'delete');
    $(root, '[data-action="confirm-delete"]').click();
    await flushPromises();
    expect(server.requests[1]).toMatchObject({ method: 'POST', body: { expectedVersion: '2026-10-14T10:00:00+00:00' } });
    expect(new URL(server.requests[1]!.url).pathname).toMatch(/\/presets\/.+\/delete$/);
    expect($(root, '[role="alertdialog"]').textContent).toContain('Draft page');
    expect(root.querySelector('[data-action="confirm-delete"]')).toBeNull();
  });

  it('deletes and refreshes when allowed', async () => {
    const remaining = presetsOf('hero').filter((p) => p.handle !== 'split');
    const server = fakeServer();
    server.queue([200, { ok: true, data: { content: [], presets: [] } }], [200, { ok: true, data: presetsOf('hero')[0] }], [200, { ok: true, data: remaining }], [200, { ok: true, data: [] }]);
    const root = await mountPage(listingBoot('hero'), server);
    await cardAction(root, 'split', 'delete');
    $(root, '[data-action="confirm-delete"]').click();
    await flushPromises();
    expect(root.querySelector('[data-preset="split"]')).toBeNull();
    expect($(root, '[data-fl-notice]').textContent).toContain('Deleted “Split”');
  });
});

describe('export', () => {
  const FILE = { schema: 'fields-library-presets@1', savedAt: '2026-11-24T18:00:00Z', site: 'Craft Base', schemaVersion: '2.18.0', presets: [] };

  /**
   * @pre none.
   * @post Returns the Blobs and links a download makes, with URL and anchor clicks stubbed.
   */
  function downloads(): { created: Blob[]; clicked: HTMLAnchorElement[] } {
    const created: Blob[] = [];
    const clicked: HTMLAnchorElement[] = [];
    vi.spyOn(URL, 'createObjectURL').mockImplementation((blob) => {
      created.push(blob as Blob);
      return 'blob:presets';
    });
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => undefined);
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
      clicked.push(this);
    });
    return { created, clicked };
  }

  it('downloads the component\'s presets from the toolbar while read-only, named for the component and the day', async () => {
    const { created, clicked } = downloads();
    const server = fakeServer();
    server.queue([200, { ok: true, data: FILE }]);
    const root = await mountPage(listingBoot('hero', { canEdit: false }), server);
    $(root, '[data-action="export"]').click();
    await flushPromises();

    expect(server.requests[0]!.method).toBe('GET');
    expect(new URL(server.requests[0]!.url).pathname).toMatch(/\/presets\/export$/);
    expect(new URL(server.requests[0]!.url).search).toBe('?component=hero');
    expect(clicked.map((link) => link.download)).toEqual(['presets-hero-2026-11-24.json']);
    expect(JSON.parse(await created[0]!.text())).toEqual(FILE);
  });

  it('downloads one preset with the presets it uses from its card, and shows the file\'s warnings', async () => {
    const { clicked } = downloads();
    const server = fakeServer();
    const warning = { path: 'hero.split', code: 'asset_refs', message: "The hero preset 'split' uses images of this site's assets, which another site doesn't have." };
    server.queue([200, { ok: true, data: FILE, warnings: [warning] }]);
    const root = await mountPage(listingBoot('hero'), server);
    const uid = $(root, '[data-preset="split"]').dataset.uid!;
    await cardAction(root, 'split', 'export');

    expect(new URL(server.requests[0]!.url).search).toBe(`?uid=${uid}`);
    expect(clicked.map((link) => link.download)).toEqual(['presets-hero-split-2026-11-24.json']);
    expect($(root, '[data-fl-notice]').textContent).toContain('uses images of this site');
  });

  it('downloads nothing and says why when the export is refused', async () => {
    const { clicked } = downloads();
    const server = fakeServer();
    server.queue([404, { ok: false, errors: [{ path: 'uid', code: 'not_found', message: 'No preset x.' }] }]);
    const root = await mountPage(listingBoot('hero'), server);
    await cardAction(root, 'split', 'export');

    expect(clicked).toHaveLength(0);
    expect($(root, '[data-fl-notice]').textContent).toContain('No preset x.');
  });
});

describe('import (N5)', () => {
  it('checks with a dry run, shows the report, then applies the same text', async () => {
    const report = { operation: 'import', dryRun: true, ok: true, counts: { create: 1 }, items: [{ action: 'create', component: 'hero', handle: 'imported' }] };
    const server = fakeServer();
    server.queue([200, { ok: true, data: report }], [200, { ok: true, data: { ...report, dryRun: false } }], ...refreshReplies('hero'));
    const root = await mountPage(listingBoot('hero'), server);
    $(root, '[data-action="import"]').click();
    await flushPromises();
    const dialog = $(root, '[role="dialog"]');
    const apply = $(dialog, '[data-action="apply-import"]') as HTMLButtonElement;
    expect(apply.disabled).toBe(true);
    await type($(dialog, 'textarea[data-field="payload"]'), '{"presets": []}');
    $(dialog, '[data-action="dry-run"]').click();
    await flushPromises();
    expect(new URL(server.requests[0]!.url).search).toBe('?dryRun=1');
    expect($(dialog, '[data-fl-report]').textContent).toContain('imported');
    expect(apply.disabled).toBe(false);
    apply.click();
    await flushPromises();
    expect(new URL(server.requests[1]!.url).search).toBe('');
    expect(dialog.textContent).toContain('The import was applied.');
  });

  it('refuses text that is not JSON and keeps apply disabled after an edit', async () => {
    const report = { operation: 'import', dryRun: true, ok: true, counts: {}, items: [] };
    const server = fakeServer(() => [200, { ok: true, data: report }]);
    const root = await mountPage(listingBoot('hero'), server);
    $(root, '[data-action="import"]').click();
    await flushPromises();
    const dialog = $(root, '[role="dialog"]');
    await type($(dialog, 'textarea[data-field="payload"]'), '{nope');
    $(dialog, '[data-action="dry-run"]').click();
    await flushPromises();
    expect(dialog.textContent).toContain('not valid JSON');
    expect(server.requests).toHaveLength(0);
    await type($(dialog, 'textarea[data-field="payload"]'), '[]');
    $(dialog, '[data-action="dry-run"]').click();
    await flushPromises();
    await type($(dialog, 'textarea[data-field="payload"]'), '[ ]');
    expect(($(dialog, '[data-action="apply-import"]') as HTMLButtonElement).disabled).toBe(true);
  });
});

describe('review (N7, E112)', () => {
  it('marks a preset for review from the grid, also while read-only, and the badge follows', async () => {
    const split = presetsOf('hero').find((p) => p.handle === 'split')!;
    const server = fakeServer((req) => [200, { ok: true, data: { ...reviewFor(split, 'open', String(req.body?.note)) } }]);
    const root = await mountPage(listingBoot('hero', { canEdit: false }), server);
    await cardAction(root, 'split', 'review');
    const dialog = $(root, '[role="dialog"]');
    await type($(dialog, 'textarea[data-field="note"]'), 'Button too small');
    $(dialog, '[data-action="open-review"]').click();
    await flushPromises();
    expect(server.requests[0]).toMatchObject({ method: 'POST', body: { status: 'open', note: 'Button too small' } });
    expect($(root, '[data-preset="split"]').querySelector('[data-badge="review-open"]')).not.toBeNull();
    expect($(root, '.fl-pl-grid__count').textContent).toContain('1 open review');
  });
});

describe('listing state', () => {
  it('refuses writes locally while read-only, without a request', async () => {
    const server = fakeServer();
    const state = createListingState(listingBoot('hero', { canEdit: false }), { fetch: server.fetch });
    const preset = state.presets[0]!;
    const results = await Promise.all([
      state.create({ name: 'x', handle: 'x', variant: 'default', from: null }),
      state.duplicate(preset, { name: 'x', handle: 'x' }),
      state.updateMeta(preset, { name: 'x' }),
      state.setDefault(preset, true),
      state.importPresets([], false),
    ]);
    expect(results.every((r) => !r.ok && r.status === 403 && r.errors[0]?.code === 'read_only')).toBe(true);
    expect((await state.remove(preset)).kind).toBe('error');
    expect(server.requests).toHaveLength(0);
  });

  it('recounts the index after a refresh (all presets, open reviews)', async () => {
    const hero = presetsOf('hero');
    const server = fakeServer();
    server.queue([200, { ok: true, data: hero.slice(0, 1) }], [200, { ok: true, data: [reviewFor(hero[0]!, 'open')] }]);
    const state = createListingState(listingBoot(null), { fetch: server.fetch });
    expect(await state.refresh()).toBe(true);
    expect(new URL(server.requests[0]!.url).search).toBe('?component=');
    expect(new URL(server.requests[1]!.url).search).toBe('?status=open');
    const heroItem = state.components.find((c) => c.handle === 'hero')!;
    expect([heroItem.presetCount, heroItem.openReviews]).toEqual([1, 1]);
    expect(state.components.find((c) => c.handle === 'nav')!.presetCount).toBe(0);
  });
});
