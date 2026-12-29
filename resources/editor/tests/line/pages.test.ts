// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import type { App } from 'vue';
import { mountListing, readListingBoot } from '../../src/pages/index/mount';
import { createListingState } from '../../src/presets/state';
import { createReview } from '../../src/line/review';
import { navigation } from '../../src/presets/navigation';
import { brandInactive } from '../../src/presets/imports';
import { clipboard } from '../../src/line/clipboard';
import { measureImport } from '../../src/line/measure';
import type { ListingBoot } from '../../src/presets/types';
import type { LineFile, LineView } from '../../src/line/types';
import { type FakeServer, fakeServer } from '../store/helpers';
import { HOME, HOME_IMPORT, URLS, listingBoot, presetsOf, withImports } from '../presets/support';
import { ADDED, ADD_REFUSED, CHECKED, DISMISSED, FIGMA_REFUSED, FIGMA_SENT, FILES, ITEM, NOT_IMPORTED, NO_PLAN, OK_REFUSED, OK_UNLINKED, REPORT, SYNC, VERDICT, pinned } from './support';
import { chooseIn, rowsIn, triggerIn } from '../helpers/selectMenu';

// happy-dom loads no frame: the measurement itself is the shared module's (tests/Figma/fidelity.test.mjs) and the
// browser suite's.
vi.mock('../../src/line/measure', () => ({ measureImport: vi.fn() }));

// The import line's CP pages (docs/figma/ASSEMBLY-LINE.md §7): the imports table's station chips and «Check Figma»,
// a file's page with its station filter, its imports' badges and the sets not imported yet, an imported grid's
// station, and an item's review page with its actions, over the payloads the API pins.

let app: App | null = null;
let host: HTMLElement;
let server: FakeServer;

const FILE_URL = 'https://cp.test/admin/fields-library/imports/' + HOME;
const ITEM_API = `${URLS.api}/line/items/${HOME}/93-38`;

/**
 * @pre none.
 * @post Returns the listing app mounted from boot over server, with search as the page's query.
 */
async function mountPage(boot: ListingBoot, search = ''): Promise<HTMLElement> {
  host = document.createElement('div');
  host.id = 'fl-presets';
  host.setAttribute('data-boot', JSON.stringify(boot));
  document.body.append(host);
  app = mountListing(host, { fetch: server.fetch, search });
  await flushPromises();
  return host;
}

/**
 * @pre none.
 * @post Returns the boot of an Imports page over the Home import, the line holding files.
 */
function lineBoot(page: ListingBoot['page'], files: ReadonlyArray<LineFile>, overrides: Partial<ListingBoot> = {}): ListingBoot {
  return withImports(listingBoot(null, { page, section: 'imports', import: page === 'imports' ? null : HOME, line: { files }, ...overrides }), [HOME_IMPORT]);
}

/**
 * @pre none.
 * @post Returns the review page's boot of view.
 */
function reviewBoot(view: LineView, files: ReadonlyArray<LineFile> = FILES): ListingBoot {
  return lineBoot('review', files, { component: view.ref.handle, review: view, import: view.ref.fileKey, canEdit: false });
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
 * @pre none.
 * @post Returns el's text without its visually hidden and aria-hidden parts, its spaces collapsed.
 */
function visibleText(el: Element): string {
  const copy = el.cloneNode(true) as HTMLElement;
  copy.querySelectorAll('.fl-pl-visually-hidden, [aria-hidden="true"]').forEach((node) => node.remove());
  return (copy.textContent ?? '').replace(/\s+/g, ' ').trim();
}

/**
 * @pre none.
 * @post Returns el's text, its spaces collapsed.
 */
function text(el: Element | null): string {
  return (el?.textContent ?? '').replace(/\s+/g, ' ').trim();
}

/** A Figma file only the line holds: one set marked Ready for dev. */
const OTHER: LineFile = {
  fileKey: 'Other9',
  name: null,
  imported: false,
  counts: { design: 0, ready: 1, check: 0, review: 0, ok: 0 },
  items: [{ ...SYNC.file.items.find((row) => !row.imported)!, fileKey: 'Other9', review: '/admin/fields-library/imports/Other9/3000-1/review' }],
};

beforeEach(() => {
  server = fakeServer();
  vi.spyOn(navigation, 'assign').mockImplementation(() => undefined);
  vi.spyOn(navigation, 'replace').mockImplementation(() => undefined);
  vi.spyOn(navigation, 'href').mockImplementation(() => FILE_URL);
});

afterEach(() => {
  app?.unmount();
  app = null;
  host?.remove();
  vi.restoreAllMocks();
});

describe('the boot', () => {
  it('reads the review page, and gives a boot without the line no board and no item', () => {
    const el = document.createElement('div');
    el.setAttribute('data-boot', JSON.stringify(reviewBoot(ITEM)));
    expect(readListingBoot(el)).toMatchObject({ page: 'review', component: 'home-entries', import: HOME, review: ITEM, line: { files: FILES } });

    const { line: _line, review: _review, ...older } = lineBoot('imports', FILES);
    el.setAttribute('data-boot', JSON.stringify(older));
    expect(readListingBoot(el)).toMatchObject({ page: 'imports', line: null, review: null });
  });
});

describe('the imports table', () => {
  it('shows each file\'s items by station as chips with their counts and labels, then the files only the line holds', async () => {
    const root = await mountPage(lineBoot('imports', [FILES[0]!, OTHER]));
    const rows = [...root.querySelectorAll<HTMLElement>('tbody tr')];
    const [home, other] = rows as [HTMLElement, HTMLElement];

    expect([...root.querySelectorAll('thead th')].map((th) => text(th))).toEqual(['File', 'Components', 'Stations', 'Changed in Figma', 'Figma']);
    expect(rows.map((row) => row.dataset.import)).toEqual([HOME, 'Other9']);
    expect($(home, '[data-fl-station-counts]').getAttribute('aria-label')).toBe('Stations');
    expect([...home.querySelectorAll('[data-fl-station-counts] [data-station]')].map((chip) => [chip.getAttribute('data-station'), text(chip)])).toEqual([['check', '8 To check']]);
    expect($(other, 'th a').textContent).toBe('Figma file Other9');
    expect($(other, 'th a').getAttribute('href')).toBe(`${URLS.imports}/Other9`);
    expect(text($(other, '[data-fl-counts]'))).toBe('1 component set on the line');
    expect([...other.querySelectorAll('[data-station]')].map((chip) => text(chip))).toEqual(['1 Ready to import']);
    expect(visibleText($(home, '[data-action="sync"]'))).toBe('Check Figma');
    expect($(home, '[data-action="sync"]').getAttribute('aria-label')).toBe('Check Figma: Fields Library — Editor style guide');
  });

  it('checks a file in Figma: busy while it runs, keeping the focus, then the chips follow and the notice says what was read', async () => {
    const root = await mountPage(lineBoot('imports', FILES));
    const gate = server.hold();
    server.queue([200, { ok: true, data: SYNC }]);
    const button = $(root, `tbody tr[data-import="${HOME}"] [data-action="sync"]`);
    button.focus();
    button.click();
    await flushPromises();

    expect(visibleText(button)).toBe('Checking Figma…');
    expect(button.getAttribute('aria-busy')).toBe('true');
    expect(button.getAttribute('aria-disabled')).toBe('true');
    button.click();
    gate.release();
    await flushPromises();

    expect(server.requests.filter((req) => req.method === 'POST').map((req) => req.url)).toEqual([`${URLS.api}/line/files/${HOME}/sync`]);
    expect(visibleText(button)).toBe('Check Figma');
    expect(button.hasAttribute('aria-disabled')).toBe(false);
    expect(document.activeElement).toBe(button);
    expect([...root.querySelectorAll(`tbody tr[data-import="${HOME}"] [data-station]`)].map((chip) => text(chip))).toEqual(['7 In design', '3 Ready to import', '1 To check']);
    const notice = $(root, '[data-fl-notice]');
    expect(notice.closest('[aria-live="polite"]')).not.toBeNull();
    expect(text($(notice, '.fl-pl__notice-text'))).toBe('Checked “Fields Library — Editor style guide” in Figma: 13 component sets read; on the line, 7 in design · 3 ready to import · 1 to check.');
    expect(text($(notice, 'li'))).toBe('Hero: The file has no node 92:30: it was deleted, or moved to another file.');
  });

  it('says why Figma could not be checked', async () => {
    const root = await mountPage(lineBoot('imports', FILES));
    server.queue([503, pinned('line.sync.no-token').body]);
    $(root, '[data-action="sync"]').click();
    await flushPromises();

    expect(text($(root, '[data-fl-notice] .fl-pl__notice-text'))).toBe('Figma could not be checked.');
    expect(text($(root, '[data-fl-notice] li'))).toContain('FIGMA_TOKEN is not set');
    expect(text($(root, 'tbody [data-station]'))).toBe('8 To check');
  });

  it('keeps the table it had when the page has no line', async () => {
    const root = await mountPage(lineBoot('imports', FILES, { line: null }));

    expect([...root.querySelectorAll('thead th')].map((th) => text(th))).toEqual(['File', 'Components', 'Changed in Figma', 'Figma']);
    expect(root.querySelector('[data-action="sync"]')).toBeNull();
  });
});

describe('a Figma file\'s page', () => {
  it('filters its items by station with a radio group of counts, and keeps the filter in the URL', async () => {
    const root = await mountPage(lineBoot('import', [SYNC.file]));
    const filter = $(root, 'fieldset[data-fl-station-filter]');
    const pick = async (station: string): Promise<void> => {
      $(filter, `input[data-station="${station}"]`).click();
      await flushPromises();
    };
    const cards = (): string[] => [...root.querySelectorAll<HTMLElement>('[data-component]')].map((el) => el.dataset.component ?? '');
    const sets = (): string[] => [...root.querySelectorAll<HTMLElement>('[data-fl-unimported]')].map((el) => el.dataset.node ?? '');

    expect(text($(filter, 'legend'))).toBe('Station');
    expect([...filter.querySelectorAll('label')].map((label) => text(label))).toEqual(['All 11', 'In design 7', 'Ready to import 3', 'To check 1', 'Review 0', 'Ok 0']);
    expect([...filter.querySelectorAll<HTMLInputElement>('input[type="radio"]')].every((input) => input.name === filter.querySelector('input')!.name)).toBe(true);
    expect($(filter, 'input[data-station="all"]').matches(':checked')).toBe(true);
    expect(cards()).toHaveLength(6);
    expect(sets()).toEqual(['3000:1', '3000:4', '3000:5']);

    await pick('check');
    expect(cards()).toEqual(['home-hero']);
    expect(sets()).toEqual([]);
    expect(navigation.replace).toHaveBeenLastCalledWith('/admin/fields-library/imports/' + HOME + '?station=check');

    await pick('ready');
    expect(cards()).toEqual([]);
    expect(sets()).toEqual(['3000:1', '3000:4', '3000:5']);

    await pick('review');
    expect(text($(root, '[data-fl-empty]'))).toBe('No item of this file is at “Review”.');

    await pick('all');
    expect(navigation.replace).toHaveBeenLastCalledWith('/admin/fields-library/imports/' + HOME);
    expect(cards()).toHaveLength(6);
  });

  it('starts on the station of the page\'s query', async () => {
    const root = await mountPage(lineBoot('import', [SYNC.file]), '?station=design');

    expect($(root, 'input[data-station="design"]').matches(':checked')).toBe(true);
    expect(root.querySelectorAll('[data-component]')).toHaveLength(5);
    expect(navigation.replace).not.toHaveBeenCalled();
  });

  it('gives each import\'s row its station, its problems to fix and its review page', async () => {
    const root = await mountPage(lineBoot('import', FILES));
    const entries = $(root, '[data-component="home-entries"]');
    const hero = $(root, '[data-component="home-hero"]');
    const review = $(entries, '[data-link="review"]');

    expect(visibleText($(entries, '[data-station]'))).toBe('To check');
    expect(text($(entries, '[data-station]'))).toBe('Station: To check.');
    expect(visibleText($(entries, '[data-fl-open-problems]'))).toBe('14 to fix');
    expect(text($(entries, '[data-fl-open-problems]'))).toBe('14 problems to fix');
    expect(review.getAttribute('href')).toBe(`/admin/fields-library/imports/${HOME}/home-entries/review`);
    expect(visibleText(review)).toBe('Review');
    expect(text($(review, '.fl-pl-visually-hidden'))).toBe('Entries showcase');
    expect(hero.querySelector('[data-fl-open-problems]')).toBeNull();
    expect($(root, '[data-fl-import-page] [data-action="sync"]')).toBeTruthy();
  });

  it('shows each import as one row: its default preset\'s thumbnail and name open its editor, its preset count its grid, its Review the editor on the Review tab', async () => {
    const presets = presetsOf('hero').map((preset) => ({ ...preset, component: 'home-entries' }));
    const fallback = presets.find((preset) => preset.isDefault) ?? presets[0]!;
    const editor = `${URLS.imports}/${HOME}/home-entries/${fallback.uid}`;
    const root = await mountPage(lineBoot('import', FILES, { presets }));
    const entries = $(root, '[data-component="home-entries"]');
    const hero = $(root, '[data-component="home-hero"]');

    expect(entries.tagName).toBe('LI');
    expect(entries.querySelectorAll('iframe, [data-fl-thumb]').length).toBeLessThanOrEqual(1);
    expect($(entries, '[data-link="thumbnail"]').getAttribute('href')).toBe(editor);
    expect($(entries, 'h4 a').getAttribute('href')).toBe(editor);
    expect($(entries, '[data-link="presets"]').getAttribute('href')).toBe(`${URLS.imports}/${HOME}/home-entries`);
    expect($(entries, '[data-link="review"]').getAttribute('href')).toBe(`${editor}?panel=review`);
    expect(entries.querySelector('[data-preset]')).toBeNull();
    expect(hero.querySelector('[data-link="thumbnail"]')).toBeNull();
    expect($(hero, 'h4 a').getAttribute('href')).toBe(`${URLS.imports}/${HOME}/home-hero`);
    expect($(hero, '[data-link="review"]').getAttribute('href')).toBe(`/admin/fields-library/imports/${HOME}/home-hero/review`);
  });

  it('shows a set not imported yet as a card with its review page, its Figma node and the commands that import it', async () => {
    const root = await mountPage(lineBoot('import', [SYNC.file]));
    const card = $(root, '[data-fl-unimported-list] [data-fl-unimported]');
    const commands = SYNC.file.items.find((row) => !row.imported)!.commands;

    expect(text($(root, '[data-fl-unimported-list] h3'))).toBe('Not imported yet');
    expect($(card, 'h4 a').getAttribute('href')).toBe(`/admin/fields-library/imports/${HOME}/3000-1/review`);
    expect(text($(card, 'h4'))).toBe('Testimonials');
    expect(visibleText($(card, '[data-station]'))).toBe('Ready to import');
    expect(text($(card, '.fl-ln-set__meta'))).toBe('Not imported yet · Figma: ready for dev');
    expect($(card, '[data-link="figma-node"]').getAttribute('href')).toBe(`https://www.figma.com/design/${HOME}?node-id=3000-1`);
    expect($(card, 'pre code').textContent).toBe(commands.join('\n'));
    expect(commands).toEqual([
      `php craft fields-library/figma/doctor ${HOME}/3000:1`,
      `php craft fields-library/figma/import ${HOME}/3000:1 --handle=testimonials`,
      'php craft db/backup',
      'php craft up',
      'php craft project-config/diff',
      'php craft fields-library/css/export',
      "npm run build   # the site's front-end build",
      'php craft fields-library/css/verify',
    ]);
  });

  it('copies a set\'s commands, and shows them selected to copy by hand when the browser refuses', async () => {
    const writeText = vi.fn(async () => undefined);
    vi.spyOn(clipboard, 'get').mockImplementation(() => ({ writeText }));
    const root = await mountPage(lineBoot('import', [SYNC.file]));
    const card = $(root, '[data-fl-unimported]');
    $(card, '[data-action="copy-commands"]').click();
    await flushPromises();

    expect(writeText).toHaveBeenCalledWith($(card, 'pre code').textContent);
    expect(text($(root, '[data-fl-notice] .fl-pl__notice-text'))).toBe('Copied the commands that import “Testimonials”: run them from the site’s root.');
    expect(card.querySelector('[data-fl-copy-fallback]')).toBeNull();

    writeText.mockRejectedValueOnce(new Error('NotAllowedError'));
    $(card, '[data-action="copy-commands"]').click();
    await flushPromises();
    const box = $(card, '[data-fl-copy-fallback] textarea') as HTMLTextAreaElement;
    expect(box.value).toBe($(card, 'pre code').textContent);
    expect(box.readOnly).toBe(true);
    expect(document.activeElement).toBe(box);
    $(card, '[data-action="close-copy"]').click();
    await flushPromises();
    expect(card.querySelector('[data-fl-copy-fallback]')).toBeNull();
  });

  it('serves a file only the line holds, named by its key, with its sets and no component', async () => {
    const root = await mountPage(lineBoot('import', [FILES[0]!, OTHER], { import: 'Other9' }));
    const page = $(root, '[data-fl-import-page]');

    expect(page.dataset.import).toBe('Other9');
    expect(text($(page, 'h2'))).toBe('Figma file Other9');
    expect(text($(page, '[data-fl-import-meta]'))).toBe('Nothing imported yet · 1 component set on the line');
    expect(page.querySelectorAll('[data-component]')).toHaveLength(0);
    expect([...page.querySelectorAll<HTMLElement>('[data-fl-unimported]')].map((el) => el.dataset.node)).toEqual(['3000:1']);
  });
});

describe('removing a Figma file from Imports', () => {
  it('takes a file only the line holds off Imports after a confirmation on its page, an admin\'s, then goes back to the imports', async () => {
    const root = await mountPage(lineBoot('import', [FILES[0]!, OTHER], { import: 'Other9', admin: true }));
    const page = $(root, '[data-fl-import-page]');
    $(page, '[data-action="forget"]').click();
    await flushPromises();
    const confirm = $(page, '[data-fl-forget-confirm]');

    expect(text($(confirm, 'p'))).toBe('Its 1 item leaves the import line, with its problems and history. The Figma file is not touched.');
    expect(document.activeElement?.getAttribute('data-action')).toBe('forget-cancel');
    expect(server.requests.filter((req) => req.method === 'POST')).toEqual([]);
    server.queue([200, { ok: true, data: { fileKey: 'Other9', items: 1, problems: 0, events: 2 } }]);
    $(confirm, '[data-action="forget-confirm"]').click();
    await flushPromises();
    expect(server.requests.filter((req) => req.method === 'POST').map((req) => req.url)).toEqual([`${URLS.api}/line/files/Other9/forget`]);
    expect(navigation.assign).toHaveBeenCalledWith(URLS.imports);
  });

  it('closes on Escape with the focus back on its button, keeps the file and says why on a refusal', async () => {
    const root = await mountPage(lineBoot('import', [FILES[0]!, OTHER], { import: 'Other9', admin: true }));
    $(root, '[data-action="forget"]').click();
    await flushPromises();
    $(root, '[data-fl-forget-confirm]').dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    await flushPromises();
    expect(root.querySelector('[data-fl-forget-confirm]')).toBeNull();
    expect(document.activeElement?.getAttribute('data-action')).toBe('forget');

    $(root, '[data-action="forget"]').click();
    await flushPromises();
    server.queue([403, { ok: false, data: null, errors: [{ path: '', code: 'forbidden', message: 'An admin\'s action.' }], warnings: [] }]);
    $(root, '[data-action="forget-confirm"]').click();
    await flushPromises();
    expect(navigation.assign).not.toHaveBeenCalled();
    expect(text(root)).toContain('An admin\'s action.');
    expect(document.activeElement?.getAttribute('data-action')).toBe('forget');
  });

  it('offers it to an admin only, and never on a file components come from', async () => {
    const editor = await mountPage(lineBoot('import', [FILES[0]!, OTHER], { import: 'Other9' }));
    expect(editor.querySelector('[data-action="forget"]')).toBeNull();
    app?.unmount();
    host.remove();
    const imported = await mountPage(lineBoot('import', FILES, { admin: true }));
    expect(imported.querySelector('[data-action="forget"]')).toBeNull();
  });
});

describe('deleting and removing what an import brought', () => {
  // Entries showcase stands for an import with two presets: its default and «Dark».
  const DEFAULT = { ...presetsOf('hero')[0]!, component: 'home-entries', uid: 'u-entries-default', handle: 'default', name: 'Default', isDefault: true };
  const DARK = { ...DEFAULT, uid: 'u-entries-dark', handle: 'dark', name: 'Dark', isDefault: false };
  const USAGE = { content: [{ elementId: 5, siteId: 1, title: 'About page', cpEditUrl: null, type: 'entry', field: 'fl_home_entries_dropdown' }], presets: [] };
  const posts = (): string[] => server.requests.filter((req) => req.method === 'POST').map((req) => req.url);

  /**
   * @pre the row of handle shows its actions menu.
   * @post Its menu is open and item key was chosen.
   */
  async function rowAction(root: HTMLElement, handle: string, key: string): Promise<void> {
    const row = $(root, `[data-component="${handle}"]`);
    $(row, '[data-action="menu"]').click();
    await flushPromises();
    $(row, `[data-menu-item="${key}"]`).click();
    await flushPromises();
  }

  afterEach(() => {
    delete (globalThis as { Craft?: unknown }).Craft;
  });

  it('offers an admin each preset but the default to delete and the import to remove, and nobody else', async () => {
    const root = await mountPage(lineBoot('import', FILES, { admin: true, presets: [DEFAULT, DARK] }));
    const row = $(root, '[data-component="home-entries"]');
    $(row, '[data-action="menu"]').click();
    await flushPromises();

    expect([...row.querySelectorAll<HTMLElement>('[data-menu-item]')].map((el) => [el.dataset.menuItem, text(el)])).toEqual([
      ['u-entries-dark', 'Delete “Dark”…'],
      ['remove', 'Remove import…'],
    ]);
    expect(root.querySelector('[data-action="remove-imports"]')).not.toBeNull();
    app?.unmount();
    host.remove();
    const editor = await mountPage(lineBoot('import', FILES, { presets: [DEFAULT, DARK] }));
    expect(editor.querySelector('[data-component="home-entries"] [data-action="menu"]')).toBeNull();
    expect(editor.querySelector('[data-action="remove-imports"]')).toBeNull();
  });

  it('deletes an imported preset for good through its import, after checking what uses it', async () => {
    const root = await mountPage(lineBoot('import', FILES, { admin: true, presets: [DEFAULT, DARK] }));
    server.queue(
      [200, { ok: true, data: { content: [], presets: [] } }],
      [200, { ok: true, data: { preset: 'dark', uid: 'u-entries-dark', files: ['figma.lock.json', 'overrides.json'], removed: ['presets/dark.json'] } }],
      [200, { ok: true, data: [DEFAULT] }],
      [200, { ok: true, data: [] }],
    );
    await rowAction(root, 'home-entries', 'u-entries-dark');
    $(root, '[data-action="confirm-delete"]').click();
    await flushPromises();

    expect(posts()).toEqual([`${URLS.api}/imports/home-entries/presets/dark/drop`]);
    expect($(root, '[data-fl-notice]').textContent).toContain('Deleted “Dark”');
  });

  it('removes an import once Craft has the password, and loads the page again', async () => {
    const prompts: string[] = [];
    (globalThis as { Craft?: unknown }).Craft = { elevatedSessionManager: { requireElevatedSession: (ok: () => void) => { prompts.push('password'); ok(); } } };
    const root = await mountPage(lineBoot('import', FILES, { admin: true, presets: [DEFAULT, DARK] }));
    server.queue(
      [403, { ok: false, data: null, errors: [{ path: '', code: 'elevated_session', message: 'Confirm your password first.' }], warnings: [] }],
      [200, { ok: true, data: { removed: ['home-entries'], lines: ['home-entries: removed the presets'] } }],
    );
    await rowAction(root, 'home-entries', 'remove');
    const dialog = $(root, '[role="alertdialog"]');
    expect(text(dialog)).toContain('This cannot be undone.');
    $(dialog, '[data-action="confirm-remove"]').click();
    await flushPromises();

    expect(posts()).toEqual([`${URLS.api}/imports/home-entries/remove`, `${URLS.api}/imports/home-entries/remove`]);
    expect(prompts).toEqual(['password']);
    expect(navigation.assign).toHaveBeenCalledWith(FILE_URL);
  });

  it('deletes an imported preset from its grid through its import too, so no later import brings it back', async () => {
    const base = listingBoot('hero', { section: 'imports', import: HOME, admin: true });
    const root = await mountPage({ ...base, components: base.components.map((c) => (c.handle === 'hero' ? { ...c, import: HOME } : c)) });
    server.queue([200, { ok: true, data: { content: [], presets: [] } }], [200, { ok: true, data: { preset: 'split', uid: 'u', files: [], removed: ['presets/split.json'] } }]);
    const card = $(root, '[data-preset="split"]');
    $(card, '[data-action="menu"]').click();
    await flushPromises();
    $(card, '[data-menu-item="delete"]').click();
    await flushPromises();
    $(root, '[data-action="confirm-delete"]').click();
    await flushPromises();

    expect(posts()).toEqual([`${URLS.api}/imports/hero/presets/split/drop`]);
  });

  it('removes none of the file\'s imports while one is in use, and lists what uses it', async () => {
    (globalThis as { Craft?: unknown }).Craft = { elevatedSessionManager: { requireElevatedSession: (ok: () => void) => ok() } };
    const root = await mountPage(lineBoot('import', FILES, { admin: true, presets: [DEFAULT, DARK] }));
    server.queue([409, { ok: false, data: { components: { 'home-entries': USAGE } }, errors: [{ path: 'home-entries', code: 'in_use', message: 'In use.' }], warnings: [] }]);
    $(root, '[data-action="remove-imports"]').click();
    await flushPromises();
    const dialog = $(root, '[role="alertdialog"]');
    expect(dialog.querySelectorAll('[data-fl-remove-list] li').length).toBeGreaterThan(1);
    $(dialog, '[data-action="confirm-remove"]').click();
    await flushPromises();

    expect(posts()).toEqual([`${URLS.api}/line/files/${HOME}/remove-imports`]);
    expect($(dialog, '[data-fl-remove-blocked]')).not.toBeNull();
    expect(text($(dialog, '[data-component="home-entries"]'))).toContain('About page');
    expect(dialog.querySelector('[data-action="confirm-remove"]')).toBeNull();
    expect(navigation.assign).not.toHaveBeenCalled();
  });
});

describe('an imported component\'s grid', () => {
  it('says its station on the line, its problems to fix and opens its default preset\'s editor on the Review tab', async () => {
    const row = { ...FILES[0]!.items.find((item) => item.handle === 'home-entries')!, handle: 'hero', station: 'review' as const, openProblems: 2, review: `/admin/fields-library/imports/${HOME}/hero/review` };
    const boot = listingBoot('hero', {
      section: 'imports',
      import: HOME,
      imports: [{ fileKey: HOME, name: 'Fields Library — Editor style guide', lastModified: null, openReviews: 0, components: [{ handle: 'hero', nodeId: '251:917', category: 'modules' }] }],
      line: { files: [{ ...FILES[0]!, items: [row] }] },
    });
    const root = await mountPage(boot);
    const line = $(root, '[data-fl-line-station]');

    expect(visibleText($(line, '[data-station]'))).toBe('Review');
    expect(text(line)).toContain('2 problems to fix');
    const fallback = presetsOf('hero').find((preset) => preset.isDefault) ?? presetsOf('hero')[0]!;
    expect($(line, '[data-link="review"]').getAttribute('href')).toBe(`${URLS.imports}/${HOME}/hero/${fallback.uid}?panel=review`);
    expect(text($(line, '[data-link="review"]'))).toBe('Review this import');
  });
});

describe('an item\'s review page', () => {
  it('shows the import\'s name, station and links, its verdict, its problems by target and its history', async () => {
    const root = await mountPage(reviewBoot(ITEM));
    const page = $(root, '[data-fl-review]');
    const groups = [...page.querySelectorAll<HTMLElement>('[data-fl-problems] [data-target]')];
    const title = $(page, '[data-problem="10"]');

    expect(text($(page, 'h2'))).toBe('Entries showcase');
    expect(visibleText($(page, 'header [data-station]'))).toBe('To check');
    expect($(page, 'header [data-link="figma-node"]').getAttribute('href')).toBe(ITEM.links.figma);
    expect($(page, 'header [data-link="figma-node"]').getAttribute('target')).toBe('_blank');
    expect($(page, 'header [data-link="grid"]').getAttribute('href')).toBe(ITEM.links.grid);
    expect($(page, 'header [data-link="editor"]').getAttribute('href')).toBe(ITEM.links.editor);
    expect(text($(page, '[data-fl-verdict-state]'))).toBe('No verdict on this import yet.');
    expect(text($(page, '[data-fl-problem-counts]'))).toBe('14 to fix');
    expect(groups.map((group) => [group.dataset.target, text(group.querySelector('h4')), group.querySelectorAll(':scope > ol > [data-problem]').length])).toEqual([
      ['figma', 'In Figma (4)', 4],
      ['importer', 'In the importer (10)', 10],
    ]);
    expect(text($(title, '.fl-ln-problem__code'))).toBe('fidelity.box.off');
    expect(text($(title, '.fl-ln-problem__where'))).toBe('Where: Title · lg');
    expect(text($(title, '.fl-ln-problem__technical'))).toBe('fidelity.box.off · Source: fidelity · Element: title');
    expect(text($(page, '[data-problem="1"] .fl-ln-problem__where'))).toBe('Where: the whole component');
    expect($(title, '[data-link="editor"]').getAttribute('href')).toBe(ITEM.problems[9]!.editorUrl);
    expect(ITEM.problems[9]!.editorUrl).toContain('?node=title');
    expect($(title, '[data-link="figma-layer"]').getAttribute('href')).toBe(ITEM.problems[9]!.figmaUrl);
    // The guide's words lead; the importer's message and fix wait under Details, closed.
    expect(text($(page, '[data-problem="1"] [data-fl-problem-what]'))).toBe("A version's layers differ from the widest version's. A layer is missing, added, renamed, moved into another parent or of another kind. All the versions become one HTML tree, so they need the same layers.");
    expect(text($(page, '[data-problem="1"] .fl-ln-problem__fix'))).toBe("What to do: Make every version the same tree, and hide in a version what it doesn't show instead of deleting it (steps S9 and S10).");
    expect($(page, '[data-problem="1"] [data-fl-problem-details]').hasAttribute('open')).toBe(false);
    expect(text($(page, '[data-problem="1"] [data-fl-problem-details]'))).toContain('Fix: Add “Thumbnail” to Mobile, hidden there.');
    expect(text($(page, '[data-fl-history] li'))).toContain('Checked: 14 added, 0 found again, 0 reopened, 0 resolved.');
    expect(text($(page, '[data-fl-history] li'))).toContain('the console');
  });

  it('lists the Brand\'s edits of the file as notes, and no such section without any', async () => {
    const edits = [
      { key: 'color:primary-500', kind: 'color', slug: 'primary-500', field: null, figma: '#112233', brand: '#445566' },
      { key: 'textStyle:h1.letterSpacings', kind: 'textStyle', slug: 'h1', field: 'letterSpacings', figma: { base: -0.01 }, brand: { base: 0.02 } },
    ];
    const root = await mountPage(reviewBoot({ ...ITEM, brandEdits: edits }));
    const section = $(root, '[data-fl-brand-edits]');

    expect(text($(section, 'h3'))).toBe('Brand edits (2)');
    expect([...section.querySelectorAll('li')].map((item) => text(item))).toEqual([
      'color:primary-500 Figma #112233 → Brand #445566',
      'textStyle:h1.letterSpacings Figma {"base":-0.01} → Brand {"base":0.02}',
    ]);
    expect((await mountPage(reviewBoot(ITEM))).querySelector('[data-fl-brand-edits]')).toBeNull();
  });

  it('disables Ok with its reason while problems are to fix, and gives Needs changes with the note, keeping the focus', async () => {
    const root = await mountPage(reviewBoot(ITEM));
    const ok = $(root, '[data-action="ok"]') as HTMLButtonElement;
    const changes = $(root, '[data-action="needs-changes"]');

    expect(ok.disabled).toBe(true);
    expect(text(document.getElementById(ok.getAttribute('aria-describedby')!))).toBe('Resolve or dismiss its 14 problems to fix first.');
    const note = $(root, '[data-field="note"]') as HTMLTextAreaElement;
    note.value = '  The cards overlap at lg.  ';
    note.dispatchEvent(new Event('input'));
    server.queue([VERDICT.status, VERDICT.body]);
    changes.focus();
    changes.click();
    await flushPromises();

    expect(server.requests.at(-1)).toMatchObject({ method: 'POST', url: `${ITEM_API}/verdict?component=home-entries`, body: { verdict: 'review', buildHash: ITEM.ref.buildHash, note: 'The cards overlap at lg.' } });
    expect(visibleText($(root, 'header [data-station]'))).toBe('Review');
    expect(text($(root, '[data-fl-notice] .fl-pl__notice-text'))).toBe('Needs changes: this import is at Review.');
    expect(document.activeElement).toBe(changes);
  });

  it('gives Ok once every problem is closed, and reads the item again when Ok is refused because it changed meanwhile', async () => {
    const closed: LineView = { ...ITEM, problems: ITEM.problems.map((p) => ({ ...p, status: 'resolved' as const })), counts: { open: 0, sent: 0, resolved: 14, dismissed: 0 } };
    const root = await mountPage(reviewBoot(closed));
    const ok = $(root, '[data-action="ok"]') as HTMLButtonElement;

    expect(ok.disabled).toBe(false);
    expect(root.querySelector('[data-fl-ok-reason]')).toBeNull();
    server.queue([OK_REFUSED.status, OK_REFUSED.body], [200, { ok: true, data: ITEM }]);
    ok.click();
    await flushPromises();

    expect(server.requests.map((req) => `${req.method} ${req.url}`)).toEqual([`POST ${ITEM_API}/verdict?component=home-entries`, `GET ${ITEM_API}?component=home-entries`]);
    expect(server.requests[0]!.body).toEqual({ verdict: 'ok', buildHash: closed.ref.buildHash });
    expect(text($(root, '[data-fl-notice] .fl-pl__notice-text'))).toBe('Ok was refused.');
    expect(text($(root, '[data-fl-notice] li'))).toContain('problem(s) of this import are open or sent');
    expect(ok.disabled).toBe(true);
  });

  it('says an Ok is saved, and warns why its set does not link to this page in Figma', async () => {
    const closed: LineView = { ...ITEM, problems: ITEM.problems.map((p) => ({ ...p, status: 'resolved' as const })), counts: { open: 0, sent: 0, resolved: 14, dismissed: 0 } };
    const root = await mountPage(reviewBoot(closed));
    server.queue([OK_UNLINKED.status, OK_UNLINKED.body]);
    ($(root, '[data-action="ok"]') as HTMLButtonElement).click();
    await flushPromises();

    expect($(root, '[data-fl-notice]').classList.contains('fl-pl-messages--warning')).toBe(true);
    expect(text($(root, '[data-fl-notice] .fl-pl__notice-text'))).toBe('Ok: this import is approved.');
    expect(text($(root, '[data-fl-notice] li'))).toContain('does not link to this page in Figma');
    expect(visibleText($(root, 'header [data-station]'))).toBe('Ok');
  });

  it('checks the import automatically: measured in the page, the check recorded, the notice saying what it found', async () => {
    const report = { schema: 'figma-fidelity@1', focus: { checks: 0, within: 0 }, breakpoints: {}, range: [] };
    const widths: number[] = [];
    vi.mocked(measureImport).mockImplementation(async (spec, host, onWidth) => {
      expect(spec.previewUrl).toBe('/admin/fields-library/preview/p');
      expect(host).toBe(document);
      onWidth(800);
      widths.push(800);
      return { report, unwalked: null };
    });
    const root = await mountPage(reviewBoot(ITEM));
    server.queue([200, { ok: true, data: { structure: { root: 'section' }, previewUrl: '/admin/fields-library/preview/p' } }], [CHECKED.status, CHECKED.body]);
    ($(root, '[data-action="check"]') as HTMLButtonElement).click();
    await flushPromises();

    expect(server.requests.map((req) => `${req.method} ${req.url}`)).toEqual([`GET ${ITEM_API}/measure?component=home-entries`, `POST ${ITEM_API}/check?component=home-entries`]);
    expect(server.requests[1]!.body).toEqual({ fidelity: report });
    expect(widths).toEqual([800]);
    expect(text($(root, '[data-fl-notice] .fl-pl__notice-text'))).toMatch(/^Checked against Figma: \d+ new problems?, \d+ problems? resolved, \d+ problems? still found\.$/);
    expect(text($(root, '[data-fl-measuring]'))).toBe('');
  });

  it.each([
    [{ reason: 'browser' }, /still found\. This browser could not show the keyboard focus, so focus rings were not checked: check again in a current browser\.$/],
    [{ reason: 'stops', width: 1440 }, /still found\. At 1440 px the keyboard focus reached more than 500 elements, more than one component holds, so focus rings were not checked\.$/],
  ])('says why the check left the focus unchecked (%o)', async (unwalked, notice) => {
    const report = { schema: 'figma-fidelity@1', breakpoints: {}, range: [] };
    vi.mocked(measureImport).mockImplementation(async () => ({ report, unwalked: unwalked as never }));
    const root = await mountPage(reviewBoot(ITEM));
    server.queue([200, { ok: true, data: { structure: { root: 'section' }, previewUrl: '/admin/fields-library/preview/p' } }], [CHECKED.status, CHECKED.body]);
    ($(root, '[data-action="check"]') as HTMLButtonElement).click();
    await flushPromises();

    expect(server.requests[1]!.body).toEqual({ fidelity: report });
    expect(text($(root, '[data-fl-notice] .fl-pl__notice-text'))).toMatch(notice);
  });

  it('says why an import cannot be checked automatically, and measures nothing', async () => {
    vi.mocked(measureImport).mockClear();
    const root = await mountPage(reviewBoot(ITEM));
    server.queue([NO_PLAN.status, NO_PLAN.body]);
    ($(root, '[data-action="check"]') as HTMLButtonElement).click();
    await flushPromises();

    expect(measureImport).not.toHaveBeenCalled();
    expect(text($(root, '[data-fl-notice] .fl-pl__notice-text'))).toBe('The import could not be checked.');
    expect(text($(root, '[data-fl-notice] li'))).toContain('figma/plan home-entries');
  });

  it('dismisses a problem, the focus moving to the next control as the problem leaves the list', async () => {
    const root = await mountPage(reviewBoot(ITEM));
    const dismiss = $(root, '[data-problem="13"] [data-action="dismiss"]');
    expect(visibleText(dismiss)).toBe('Dismiss');
    expect(text($(dismiss, '.fl-pl-visually-hidden'))).toBe('problem #13');
    server.queue([DISMISSED.status, DISMISSED.body]);
    dismiss.focus();
    dismiss.click();
    await flushPromises();

    expect(server.requests.at(-1)).toMatchObject({ method: 'POST', url: `${ITEM_API}/problems/13/close?component=home-entries`, body: { status: 'dismissed' } });
    expect(root.querySelector('[data-target="importer"] > ol > [data-problem="13"]')).toBeNull();
    expect($(root, '[data-target="importer"] [data-fl-closed] [data-problem="13"]').dataset.status).toBe('dismissed');
    expect(text($(root, '[data-target="importer"] h4'))).toBe('In the importer (9)');
    expect(text($(root, '[data-fl-notice] .fl-pl__notice-text'))).toBe('Problem #13 dismissed.');
    expect((document.activeElement as HTMLElement | null)?.closest<HTMLElement>('[data-focus]')?.dataset.focus).toBe('problem-14-target');
  });

  it('moves a problem to another target, the focus staying on that problem', async () => {
    const root = await mountPage(reviewBoot(ITEM));
    const problem = $(root, '[data-problem="10"]');
    const select = $(problem, '[data-field="target"]');
    const move = $(problem, '[data-action="move"]') as HTMLButtonElement;
    expect(move.disabled).toBe(true);
    await chooseIn(select, 'preset');
    expect(move.disabled).toBe(false);
    const moved = pinned<unknown>('line.move.ok');
    server.queue([moved.status, moved.body]);
    move.focus();
    move.click();
    await flushPromises();

    expect(server.requests.at(-1)).toMatchObject({ url: `${ITEM_API}/problems/10/move?component=home-entries`, body: { target: 'preset' } });
    expect([...root.querySelectorAll<HTMLElement>('[data-fl-problems] [data-target]')].map((group) => group.dataset.target)).toEqual(['figma', 'preset', 'importer']);
    expect(root.querySelector('[data-target="preset"] [data-problem="10"]')).not.toBeNull();
    expect((document.activeElement as HTMLElement | null)?.dataset.focus).toBe('problem-10-resolve');
  });

  it('adds a problem on an element at a breakpoint, and shows a refusal at its fields', async () => {
    const root = await mountPage(reviewBoot(ITEM));
    const form = $(root, '[data-fl-add-problem]');
    const set = async (field: string, value: string): Promise<void> => {
      const el = $(form, `[data-field="${field}"]`);
      if (triggerIn(el) !== null) {
        await chooseIn(el, value);
        return;
      }
      (el as HTMLInputElement).value = value;
      el.dispatchEvent(new Event('input'));
    };
    expect((await rowsIn($(form, '[data-field="node"]'))).slice(0, 5).map((o) => [o.value, o.text])).toEqual([
      [null, 'The whole component'],
      ['section', 'Home · Entries · section'],
      ['container', 'Container · container'],
      ['headingRow', 'Heading row · headingRow'],
      ['heading', 'Heading · heading'],
    ]);
    await set('message', ' The title wraps too early. ');
    await set('target', 'preset');
    await set('node', 'title');
    await set('breakpoint', 'lg');
    server.queue([ADDED.status, ADDED.body]);
    $(form, '[data-action="add-problem"]').click();
    await flushPromises();

    expect(server.requests.at(-1)).toMatchObject({ method: 'POST', url: `${ITEM_API}/problems?component=home-entries`, body: { message: 'The title wraps too early.', target: 'preset', node: 'title', breakpoint: 'lg' } });
    expect(text($(root, '[data-fl-notice] .fl-pl__notice-text'))).toBe('Problem #1 added, to fix in the preset editor.');
    expect(($(form, '[data-field="message"]') as HTMLTextAreaElement).value).toBe('');
    expect(root.querySelector('[data-target="preset"] [data-problem="1"]')).not.toBeNull();

    server.queue([ADD_REFUSED.status, ADD_REFUSED.body]);
    $(form, '[data-action="add-problem"]').click();
    await flushPromises();
    expect($(form, '[data-field="message"]').getAttribute('aria-invalid')).toBe('true');
    expect(text(document.getElementById($(form, '[data-field="message"]').getAttribute('aria-describedby')!))).toBe('A problem needs a message.');
    expect(text(form)).toContain('The target must be one of: figma, preset, importer.');
    expect(text(form)).toContain('The breakpoint must be one of: base, sm, md, lg, xl.');
  });

  it('copies the report for Claude Code, and shows it selected to copy by hand when the browser refuses', async () => {
    const writeText = vi.fn(async () => undefined);
    vi.spyOn(clipboard, 'get').mockImplementation(() => ({ writeText }));
    const root = await mountPage(reviewBoot(ITEM));
    const output = REPORT.body.data!.result.output!;
    server.queue([REPORT.status, REPORT.body], [REPORT.status, REPORT.body]);
    $(root, '[data-action="copy-report"]').click();
    await flushPromises();

    expect(server.requests.at(-1)).toMatchObject({ method: 'POST', url: `${ITEM_API}/deliver?component=home-entries`, body: { channel: 'report' } });
    expect(writeText).toHaveBeenCalledWith(output);
    expect(output).toContain('# Import review: “Entries showcase” (home-entries)');
    expect(text($(root, '[data-fl-notice] .fl-pl__notice-text'))).toBe('Copied the report: paste it to Claude Code.');

    writeText.mockRejectedValueOnce(new Error('NotAllowedError'));
    $(root, '[data-action="copy-report"]').click();
    await flushPromises();
    const box = $(root, '[data-fl-channels] [data-fl-copy-fallback] textarea') as HTMLTextAreaElement;
    expect(box.value).toBe(output);
    expect(document.activeElement).toBe(box);
    expect(text($(root, '[data-fl-notice] .fl-pl__notice-text'))).toBe('The browser refused to copy the report: it is shown below to copy by hand.');
  });

  it('offers Send to Figma only when the site has the Figma channel, with the count it takes, then Send again', async () => {
    let root = await mountPage(reviewBoot(ITEM));
    expect(root.querySelector('[data-action="send-figma"]')).toBeNull();
    app?.unmount();
    host.remove();

    const withFigma: LineView = { ...ITEM, channels: [...ITEM.channels, { key: 'figma', takes: 4, resends: 0 }] };
    root = await mountPage(reviewBoot(withFigma));
    const send = $(root, '[data-action="send-figma"]') as HTMLButtonElement;
    expect(text(send)).toBe('Send to Figma (4)');
    expect(send.disabled).toBe(false);
    expect(root.querySelector('[data-action="resend-figma"]')).toBeNull();
    server.queue([FIGMA_SENT.status, FIGMA_SENT.body]);
    send.click();
    await flushPromises();

    expect(server.requests.at(-1)).toMatchObject({ url: `${ITEM_API}/deliver?component=home-entries`, body: { channel: 'figma' } });
    expect(server.requests.at(-1)?.body).not.toHaveProperty('resend');
    expect(text($(root, '[data-fl-notice] .fl-pl__notice-text'))).toBe('Sent 4 problems to Figma as a comment on the component set.');
    expect(send.disabled).toBe(true);
    expect(text(document.getElementById(send.getAttribute('aria-describedby')!))).toBe('No open problem is fixed in Figma.');

    const again = $(root, '[data-action="resend-figma"]') as HTMLButtonElement;
    expect(text(again)).toBe('Send again (4)');
    expect(text(document.getElementById(again.getAttribute('aria-describedby')!))).toContain('in a new comment');
    server.queue([FIGMA_SENT.status, FIGMA_SENT.body]);
    again.click();
    await flushPromises();

    expect(server.requests.at(-1)).toMatchObject({ url: `${ITEM_API}/deliver?component=home-entries`, body: { channel: 'figma', resend: true } });
    expect(text($(root, '[data-fl-notice] .fl-pl__notice-text'))).toBe('Sent again 4 problems to Figma as a comment on the component set.');
  });

  it('says why Figma refused a post, and records nothing', async () => {
    const withFigma: LineView = { ...ITEM, channels: [...ITEM.channels, { key: 'figma', takes: 4, resends: 0 }] };
    const root = await mountPage(reviewBoot(withFigma));
    const send = $(root, '[data-action="send-figma"]') as HTMLButtonElement;
    server.queue([FIGMA_REFUSED.status, FIGMA_REFUSED.body]);
    send.focus();
    send.click();
    await flushPromises();

    expect(FIGMA_REFUSED.status).toBe(502);
    expect(text($(root, '[data-fl-notice] .fl-pl__notice-text'))).toBe('Nothing was sent to Figma.');
    expect(text($(root, '[data-fl-notice]'))).toContain('FIGMA_TOKEN needs the scope file_comments:write');
    expect(text(send)).toBe('Send to Figma (4)');
    expect(document.activeElement).toBe(send);
  });

  it('shows a set not imported yet with the commands that import it instead of a verdict, and takes problems without an element', async () => {
    const root = await mountPage(reviewBoot(NOT_IMPORTED, [{ ...SYNC.file }]));
    const page = $(root, '[data-fl-review]');

    expect(text($(page, 'h2'))).toBe('Testimonials');
    expect(visibleText($(page, 'header [data-station]'))).toBe('Ready to import');
    expect(page.querySelector('[data-action="ok"]')).toBeNull();
    expect(page.querySelector('[data-action="needs-changes"]')).toBeNull();
    expect(text($(page, '[data-fl-verdict-state]'))).toBe('Not imported yet: a verdict is given on an import.');
    expect($(page, '[data-fl-verdict] pre code').textContent).toBe(NOT_IMPORTED.commands.join('\n'));
    expect(page.querySelector('[data-fl-add-problem] [data-field="node"]')).toBeNull();
    expect(page.querySelector('header [data-link="grid"]')).toBeNull();
    expect(text($(page, '[data-fl-history] li'))).toContain('Synced from Figma: ready for dev.');
    expect(text($(page, '[data-fl-history] li'))).toContain('Ada Lovelace');
  });
});

describe('an import whose Brand is not active (docs/specs/P4-BRAND.md §9)', () => {
  it('is marked on the imports table and on its file\'s page, with the way back; nothing when the Brand is its file\'s', async () => {
    const other = { fileKey: 'AreaFile0000000000000', fileName: 'Area' };
    let root = await mountPage(lineBoot('imports', FILES, { brandFigma: other }));
    const badge = $(root, `table[data-fl-imports-table] tbody tr[data-import="${HOME}"] [data-fl-brand-inactive]`);
    expect(text(badge)).toBe('Brand not active');
    expect(badge.getAttribute('title')).toContain('“Area”');
    app?.unmount();
    host.remove();

    root = await mountPage(lineBoot('import', FILES, { brandFigma: other }));
    const note = $(root, '[data-fl-import-page] [data-fl-brand-inactive]');
    expect(text(note)).toContain('Its Brand is not active: the Brand was loaded from “Area”.');
    expect($(note, 'a').getAttribute('href')).toBe(`${URLS.cp}/brand?tab=figma`);
    app?.unmount();
    host.remove();

    root = await mountPage(lineBoot('imports', FILES, { brandFigma: { fileKey: HOME, fileName: 'Ilumnia' } }));
    expect(root.querySelector('[data-fl-brand-inactive]')).toBeNull();
    app?.unmount();
    host.remove();

    root = await mountPage(lineBoot('imports', FILES));
    expect(root.querySelector('[data-fl-brand-inactive]')).toBeNull();
  });

  it('is inactive for another file or no foundations, and unknown when the boot does not say', () => {
    expect([brandInactive(undefined, 'K'), brandInactive(null, 'K'), brandInactive({ fileKey: 'K' }, 'K'), brandInactive({ fileKey: 'A' }, 'K')]).toEqual([false, true, false, true]);
  });
});

describe('the review page: the check Claude asked for (ASSEMBLY-LINE §12)', () => {
  it('shows the check Claude asked for beside «Check automatically» until a check runs', async () => {
    const requested = { id: 900, itemId: ITEM.history[0]!.itemId, type: 'check_requested' as const, data: { note: 'Fixed the cards’ gap in the preset.' }, userId: 7, userName: 'Ada Lovelace', dateCreated: '2026-10-26T10:00:00+00:00' };
    let root = await mountPage(reviewBoot({ ...ITEM, history: [...ITEM.history, requested] }));
    expect(text($(root, '[data-fl-check-requested]'))).toContain('Check requested: Fixed the cards’ gap in the preset. Ada Lovelace,');
    expect(text($(root, '[data-fl-history] [data-event="check_requested"]'))).toContain('Check requested: Fixed the cards’ gap in the preset.');
    app?.unmount();
    host.remove();

    root = await mountPage(reviewBoot({ ...ITEM, history: [...ITEM.history, requested, { ...ITEM.history[0]!, id: 901 }] }));
    expect(root.querySelector('[data-fl-check-requested]')).toBeNull();
  });
});

describe('busy guards, try/finally recovery and parallel syncFile tracking', () => {
  it('blocks double-clicks on aria-disabled buttons in ReviewPage while a request is in flight', async () => {
    const withFigma: LineView = { ...ITEM, channels: [...ITEM.channels, { key: 'figma', takes: 4, resends: 1 }] };
    const root = await mountPage(reviewBoot(withFigma));
    const gate = server.hold();
    server.queue([REPORT.status, REPORT.body]);

    const copy = $(root, '[data-action="copy-report"]');
    copy.click();
    await flushPromises();
    expect(copy.getAttribute('aria-disabled')).toBe('true');

    // Second clicks on Copy report, Send to Figma, Send again, Resolve, Dismiss, Add problem all do nothing while busy.
    copy.click();
    $(root, '[data-action="send-figma"]').click();
    $(root, '[data-action="resend-figma"]').click();
    $(root, '[data-problem="13"] [data-action="dismiss"]').click();
    $(root, '[data-fl-add-problem] [data-action="add-problem"]').click();
    gate.release();
    await flushPromises();

    expect(server.requests.filter((req) => req.method === 'POST')).toHaveLength(1);
    expect(copy.hasAttribute('aria-disabled')).toBe(false);
  });

  it('always clears busy and measuring on review actions when the API rejects', async () => {
    const review = createReview(ITEM, {
      lineMeasure: async () => {
        throw new Error('Network down');
      },
      lineAddProblem: async () => {
        throw new Error('Network down');
      },
      lineDeliver: async () => {
        throw new Error('Network down');
      },
      lineMoveProblem: async () => {
        throw new Error('Network down');
      },
    } as never, () => undefined);

    await expect(review.check(document)).rejects.toThrow('Network down');
    expect(review.busy).toBe(false);
    expect(review.measuring).toBeNull();

    await expect(review.addProblem({ message: 'x', target: 'figma' })).rejects.toThrow('Network down');
    expect(review.busy).toBe(false);

    await expect(review.deliver('report')).rejects.toThrow('Network down');
    expect(review.busy).toBe(false);

    await expect(review.move(1, 'preset')).rejects.toThrow('Network down');
    expect(review.busy).toBe(false);
  });

  it('tracks parallel syncFile() calls per fileKey, ignores stale overlapping responses and recovers on rejection', async () => {
    const resolvers = new Map<string, Array<(value: unknown) => void>>();
    const rejectors = new Map<string, Array<(reason: unknown) => void>>();
    let call = 0;
    const state = createListingState(lineBoot('imports', [FILES[0]!, OTHER]), {
      api: {
        lineSync: (fileKey: string) =>
          new Promise((resolve, reject) => {
            const id = `${fileKey}#${++call}`;
            resolvers.set(id, [...(resolvers.get(id) ?? []), resolve]);
            rejectors.set(id, [...(rejectors.get(id) ?? []), reject]);
            resolvers.set(fileKey, [...(resolvers.get(fileKey) ?? []), resolve]);
            rejectors.set(fileKey, [...(rejectors.get(fileKey) ?? []), reject]);
          }),
        deletePreset: async () => {
          throw new Error('Boom');
        },
      } as never,
    });

    // Two overlapping syncs on HOME plus one on Other9: HOME stays in syncing until both resolve.
    const p1 = state.syncFile(HOME);
    const p2 = state.syncFile(HOME);
    const p3 = state.syncFile('Other9');
    expect(state.syncing).toEqual([HOME, 'Other9']);

    // Resolve the newer HOME call (#2) first, then the stale HOME call (#1): stale must not overwrite newer.
    resolvers.get(`${HOME}#2`)![0]!({ ok: true, data: { ...SYNC, file: { ...SYNC.file, counts: { ...SYNC.file.counts, ok: 9 } } }, warnings: [] });
    await p2;
    expect(state.syncing).toEqual([HOME, 'Other9']);
    expect(state.line?.files.find((f) => f.fileKey === HOME)?.counts.ok).toBe(9);

    resolvers.get(`${HOME}#1`)![0]!({ ok: true, data: { ...SYNC, file: { ...SYNC.file, counts: { ...SYNC.file.counts, ok: 1 } } }, warnings: [] });
    await p1;
    expect(state.syncing).toEqual(['Other9']);
    expect(state.line?.files.find((f) => f.fileKey === HOME)?.counts.ok).toBe(9);

    // Reject Other9: syncing still clears via try/finally.
    rejectors.get('Other9')![0]!(new Error('500'));
    await expect(p3).rejects.toThrow('500');
    expect(state.syncing).toEqual([]);

    // Rejecting remove() clears state.busy via try/finally.
    const editable = createListingState(listingBoot('hero', { canEdit: true }), {
      api: {
        deletePreset: async () => {
          throw new Error('Boom');
        },
      } as never,
    });
    await expect(editable.remove(editable.presets[0]!)).rejects.toThrow('Boom');
    expect(editable.busy).toBe(false);
  });
});
