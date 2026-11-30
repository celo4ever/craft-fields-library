// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import type { App } from 'vue';
import { mountListing, readListingBoot } from '../../src/pages/index/mount';
import { formatChanged } from '../../src/presets/imports';
import { navigation } from '../../src/presets/navigation';
import type { ListingBoot, ListingComponent } from '../../src/presets/types';
import type { Preset } from '../../src/types/preset';
import { fakeServer } from '../store/helpers';
import { ILUMNIA, ILUMNIA_IMPORT, type ImportFixture, listingBoot, presetsOf, reviewFor, URLS, withImports } from './support';

// The Figma imports pages and the presets index beside them (P4-CONTRACTS §7.1): the imports table, one
// file's components, an imported component's grid, and the library left on the presets index.

let app: App | null = null;
let host: HTMLElement;

/** A second, older Figma file with one module. */
const KIT: ImportFixture = {
  fileKey: 'Kit2File',
  name: 'Agency kit',
  lastModified: '2026-09-30T08:00:00Z',
  components: [{ handle: 'kit-banner', name: 'Banner', category: 'modules', nodeId: '12:34' }],
};

/**
 * @pre none.
 * @post Returns the listing app mounted on a fresh host from boot.
 */
async function mountPage(boot: ListingBoot): Promise<HTMLElement> {
  host = document.createElement('div');
  host.id = 'fl-presets';
  host.setAttribute('data-boot', JSON.stringify(boot));
  document.body.append(host);
  app = mountListing(host, { fetch: fakeServer().fetch, search: '' });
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
 * @pre none.
 * @post Returns the boot of the imports index (page 'imports') or of fileKey's page, over files.
 */
function importsBoot(files: ReadonlyArray<ImportFixture>, fileKey: string | null = null, overrides: Partial<ListingBoot> = {}): ListingBoot {
  return withImports(listingBoot(null, { page: fileKey === null ? 'imports' : 'import', section: 'imports', import: fileKey, ...overrides }), files);
}

/**
 * @pre the element holds visually hidden text.
 * @post Returns el's text with that text left out, its spaces collapsed.
 */
function visibleText(el: HTMLElement): string {
  const copy = el.cloneNode(true) as HTMLElement;
  copy.querySelectorAll('.fl-pl-visually-hidden, [aria-hidden="true"]').forEach((node) => node.remove());
  return (copy.textContent ?? '').replace(/\s+/g, ' ').trim();
}

beforeEach(() => {
  vi.spyOn(navigation, 'assign').mockImplementation(() => undefined);
});

afterEach(() => {
  app?.unmount();
  app = null;
  host?.remove();
  vi.restoreAllMocks();
});

describe('boot', () => {
  it('reads the imports pages and gives a presets-only payload the presets section with no import', () => {
    const el = document.createElement('div');
    el.setAttribute('data-boot', JSON.stringify(importsBoot([ILUMNIA_IMPORT], ILUMNIA)));
    expect(readListingBoot(el)).toMatchObject({ page: 'import', section: 'imports', import: ILUMNIA });

    const { section: _section, import: _import, imports: _imports, ...older } = listingBoot(null);
    const { imports: _url, ...urls } = URLS;
    el.setAttribute('data-boot', JSON.stringify({ ...older, urls, components: older.components.map(({ import: _i, ...item }) => item) }));
    const boot = readListingBoot(el);
    expect(boot.section).toBe('presets');
    expect(boot.import).toBeNull();
    expect(boot.imports).toEqual([]);
    expect(boot.urls.imports).toBe('https://cp.test/admin/fields-library/imports');
    expect(boot.components.every((item) => item.import === null)).toBe(true);
  });
});

describe('the presets index groups what came from Figma apart', () => {
  const EDITOR_GUIDE = '8VW2gunA28l3ZGMtMl1Y9X';
  const own = (item: ListingComponent): ListingComponent => ({ ...item, group: 'custom', customisation: { marks: ['own'], variants: {}, originalChanged: false } });
  const detached = (item: ListingComponent): ListingComponent => ({ ...item, group: 'imported', origin: { fileKey: EDITOR_GUIDE, fileName: 'Editor style guide', detached: true }, customisation: { marks: ['detached'], variants: {}, originalChanged: false } });

  it('lists the library by category, then Custom, then «Imported · <file>» a group per Figma file, by file name, each card linking to its grid', async () => {
    const hero = presetsOf('hero')[0]!;
    const imported = { ...reviewFor(hero, 'open', 'Imported note'), presetUid: 'imported-uid', component: 'ilumnia-hero', presetName: 'Ilumnia hero default' };
    const base = withImports(listingBoot(null, {}, [reviewFor(hero, 'open', 'Library note')]), [ILUMNIA_IMPORT, KIT]);
    const extra = (handle: string, name: string): ListingComponent => ({ handle, name, category: 'modules', icon: 'puzzle', variants: [{ name: 'default', label: 'Default', nodes: 4 }], presetCount: 1, openReviews: 0, import: null });
    const components = [...base.components, own(extra('key-figures', 'Key figures')), detached(extra('home-pricing', 'Home · Pricing'))];
    const root = await mountPage({ ...base, components, reviews: [...base.reviews, imported] });
    const cardsIn = (key: string): string[] => [...root.querySelectorAll<HTMLElement>(`[data-category="${key}"] [data-component]`)].map((el) => el.dataset.component ?? '');

    expect([...root.querySelectorAll<HTMLElement>('[data-category]')].map((el) => el.dataset.category)).toEqual(['modules', 'sections', 'globals', 'styles', 'custom', 'imported:Kit2File', `imported:${EDITOR_GUIDE}`, `imported:${ILUMNIA}`]);
    expect([...root.querySelectorAll('[data-category] h3')].map((el) => el.firstChild?.textContent?.trim()).slice(-4)).toEqual(['Custom', 'Imported · Agency kit', 'Imported · Editor style guide', `Imported · ${ILUMNIA_IMPORT.name}`]);
    expect(cardsIn('modules').filter((handle) => handle.startsWith('ilumnia-') || handle === 'key-figures' || handle === 'home-pricing')).toEqual([]);
    expect(cardsIn('custom')).toEqual(['key-figures']);
    expect(cardsIn('imported:Kit2File')).toEqual(['kit-banner']);
    expect(cardsIn(`imported:${EDITOR_GUIDE}`)).toEqual(['home-pricing']);
    expect(cardsIn(`imported:${ILUMNIA}`)).toEqual(['ilumnia-about', 'ilumnia-footer', 'ilumnia-nav', 'ilumnia-hero', 'ilumnia-pricing', 'ilumnia-services', 'ilumnia-steps', 'ilumnia-intro']);
    expect($(root, '[data-component="key-figures"] a').getAttribute('href')).toBe(`${URLS.presets}/key-figures`);
    expect($(root, '[data-component="home-pricing"] a').getAttribute('href')).toBe(`${URLS.presets}/home-pricing`);
    expect($(root, '[data-component="ilumnia-hero"] a').getAttribute('href')).toBe(`${URLS.imports}/${ILUMNIA}/ilumnia-hero`);
    expect($(root, '[data-component="home-pricing"] [data-fl-mark="detached"]').textContent?.trim()).toBe('Detached');
    expect($(root, 'input[data-field="only-open"]').closest('label')?.textContent).toContain('Only with open reviews (2)');
    expect($(root, '[data-fl-open-reviews]').textContent).toContain('Library note');
    expect($(root, '[data-fl-open-reviews]').textContent).toContain('Imported note');
  });

  it('lists a style component\'s presets from Figma under «Imported · <file>», after the library\'s, a group per file', async () => {
    const boot = listingBoot('button-style');
    const [area, guide, guide2] = boot.presets as [Preset, Preset, Preset];
    const root = await mountPage({
      ...boot,
      styleOrigins: {
        [guide.uid]: { fileKey: EDITOR_GUIDE, fileName: 'Editor style guide' },
        [guide2.uid]: { fileKey: EDITOR_GUIDE, fileName: 'Editor style guide' },
        [area.uid]: { fileKey: 'KrkP1G5sLn8BNfmwEgMTyo', fileName: 'Area' },
      },
    });
    const groups = [...root.querySelectorAll<HTMLElement>('[data-fl-grid] [data-group]')];
    const uidsIn = (group: HTMLElement): string[] => [...group.querySelectorAll<HTMLElement>('[data-uid]')].map((el) => el.dataset.uid ?? '');

    expect(groups.map((group) => group.dataset.group)).toEqual(['', 'imported:KrkP1G5sLn8BNfmwEgMTyo', `imported:${EDITOR_GUIDE}`]);
    expect(groups.map((group) => group.querySelector(':scope > h3')?.textContent?.trim() ?? '')).toEqual(['', 'Imported · Area', 'Imported · Editor style guide']);
    expect(uidsIn(groups[0]!)).not.toContain(guide.uid);
    expect(uidsIn(groups[0]!)).toHaveLength(boot.presets.length - 3);
    expect(uidsIn(groups[1]!)).toEqual([area.uid]);
    expect(uidsIn(groups[2]!).sort()).toEqual([guide.uid, guide2.uid].sort());
  });

  it('lists a file\'s buttons and links under Styles on its Imports page, each opening its editor', async () => {
    const button = presetsOf('button-style')[0]!;
    const link = presetsOf('link-style')[0]!;
    const root = await mountPage(importsBoot([ILUMNIA_IMPORT], ILUMNIA, { styles: [button, link] }));
    const section = $(root, '[data-fl-styles]');
    const rows = [...section.querySelectorAll<HTMLElement>('[data-fl-style]')];

    expect($(section, 'h3').textContent?.trim()).toBe('Styles');
    expect(rows.map((row) => row.dataset.flStyle)).toEqual([button.uid, link.uid]);
    expect($(rows[0]!, 'a[data-link="editor"]').textContent?.trim()).toBe(button.name);
    expect($(rows[0]!, 'a[data-link="editor"]').getAttribute('href')).toBe(`${URLS.presets}/button-style/${button.uid}`);
    expect($(rows[1]!, '[data-fl-style-component]').textContent?.trim()).toBe('Link style');
    expect($(rows[0]!, 'a[data-link="thumbnail"]').getAttribute('href')).toBe(`${URLS.presets}/button-style/${button.uid}`);
  });
});

describe('the imports table', () => {
  it('lists the files newest first with their counts, Figma date and links', async () => {
    const root = await mountPage(importsBoot([KIT, ILUMNIA_IMPORT]));
    const table = $(root, 'table[data-fl-imports-table]');
    const rows = [...table.querySelectorAll<HTMLElement>('tbody tr')];

    expect(table.classList.contains('data')).toBe(true);
    expect(table.classList.contains('fullwidth')).toBe(true);
    expect($(table, 'caption').textContent).toContain('most recently changed first');
    expect([...table.querySelectorAll('thead th')].map((th) => th.textContent?.trim())).toEqual(['File', 'Components', 'Changed in Figma', 'Figma']);
    expect(rows.map((row) => row.dataset.import)).toEqual([ILUMNIA, 'Kit2File']);

    const [ilumnia, kit] = rows as [HTMLElement, HTMLElement];
    expect($(ilumnia, 'th[scope="row"] a').textContent).toBe('Ilumnia Duplicate claude code');
    expect($(ilumnia, 'th[scope="row"] a').getAttribute('href')).toBe(`${URLS.imports}/${ILUMNIA}`);
    expect($(ilumnia, '.fl-pl-imports__total').textContent).toBe('8');
    expect($(ilumnia, '[data-fl-counts]').textContent).toBe('6 modules · 2 globals');
    expect($(kit, '[data-fl-counts]').textContent).toBe('1 module');
    expect($(ilumnia, 'time').getAttribute('datetime')).toBe('2026-10-22T14:16:43Z');
    expect($(ilumnia, 'time').textContent).toBe(formatChanged('2026-10-22T14:16:43Z'));

    const figma = $(ilumnia, '[data-link="figma-file"]');
    expect(figma.getAttribute('href')).toBe(`https://www.figma.com/design/${ILUMNIA}`);
    expect(figma.getAttribute('target')).toBe('_blank');
    expect(figma.getAttribute('rel')).toBe('noopener');
    expect($(figma, '.fl-pl-visually-hidden').textContent).toBe(', opens Figma in a new tab');
    expect(visibleText(figma)).toBe('Open in Figma');
  });

  it('links in Craft’s ?p= form when the CP has no clean URLs', async () => {
    const urls = { api: '/index.php?p=admin/fields-library/api', preview: '/index.php?p=admin/fields-library/preview', cp: '/index.php?p=admin/fields-library', presets: '/index.php?p=admin/fields-library/presets', imports: '/index.php?p=admin/fields-library/imports' };
    const root = await mountPage(importsBoot([ILUMNIA_IMPORT], null, { urls }));
    expect($(root, 'tbody th a').getAttribute('href')).toBe(`/index.php?p=admin%2Ffields-library%2Fimports%2F${ILUMNIA}`);
  });

  it('shows a dash for a file no lock dates', async () => {
    const root = await mountPage(importsBoot([{ ...KIT, lastModified: null }]));
    expect(root.querySelector('tbody time')).toBeNull();
    expect($(root, 'tbody tr td:nth-of-type(2)').textContent?.trim()).toBe('—');
  });

  it('says how to import a component when there is none, the commands as code', async () => {
    const root = await mountPage(importsBoot([]));
    const empty = $(root, '[data-fl-empty]');
    expect(root.querySelector('table')).toBeNull();
    expect(empty.textContent).toContain('No component has been imported from Figma yet.');
    expect($(empty, 'pre code').textContent).toBe(
      [
        'php craft fields-library/figma/pull "<figma url>" --handle=<handle>',
        'php craft fields-library/figma/plan <handle>',
        'php craft fields-library/figma/build <handle>',
        'php craft up',
      ].join('\n'),
    );
  });
});

describe('one import', () => {
  it('shows the file with its Figma link and meta, then its components as cards by category, each with its Figma node', async () => {
    const reviews = [{ ...reviewFor(presetsOf('hero')[0]!, 'open', 'Hero spacing'), presetUid: 'ih-uid', component: 'ilumnia-hero', presetName: 'Default' }];
    const root = await mountPage(importsBoot([ILUMNIA_IMPORT, KIT], ILUMNIA, { reviews }));
    const page = $(root, '[data-fl-import-page]');

    expect(page.dataset.import).toBe(ILUMNIA);
    expect($(page, 'h2').textContent).toBe('Ilumnia Duplicate claude code');
    expect($(page, '[data-fl-import-meta]').textContent).toBe(`8 components · changed in Figma ${formatChanged('2026-10-22T14:16:43Z')}`);
    const open = $(page, 'header [data-link="figma-file"]');
    expect(open.getAttribute('href')).toBe(`https://www.figma.com/design/${ILUMNIA}`);
    expect(open.getAttribute('target')).toBe('_blank');
    expect(open.getAttribute('rel')).toBe('noopener');

    expect([...page.querySelectorAll<HTMLElement>('[data-category]')].map((el) => [el.dataset.category, el.querySelectorAll('[data-component]').length])).toEqual([
      ['modules', 6],
      ['globals', 2],
    ]);
    expect(page.querySelector('[data-component="kit-banner"]')).toBeNull();
    expect(page.querySelector('[data-component="hero"]')).toBeNull();

    const hero = $(page, '[data-component="ilumnia-hero"]');
    expect($(hero, 'h4 a').getAttribute('href')).toBe(`${URLS.imports}/${ILUMNIA}/ilumnia-hero`);
    expect(hero.textContent).toContain('3 presets');
    expect($(hero, '[data-badge="open-reviews"]').getAttribute('href')).toBe(`${URLS.imports}/${ILUMNIA}/ilumnia-hero?review=open`);
    const node = $(hero, '[data-link="figma-node"]');
    expect(node.getAttribute('href')).toBe(`https://www.figma.com/design/${ILUMNIA}?node-id=251-917`);
    expect(node.getAttribute('target')).toBe('_blank');
    expect(node.getAttribute('rel')).toBe('noopener');
    expect(visibleText(node)).toBe('Figma node');
    expect($(page, '[data-component="ilumnia-nav"] [data-link="figma-node"]').getAttribute('href')).toBe(`https://www.figma.com/design/${ILUMNIA}?node-id=60-8481`);

    expect($(page, '[data-fl-open-reviews]').textContent).toContain('Hero spacing');
    expect($(page, '[data-fl-open-reviews] a').getAttribute('href')).toBe(`${URLS.imports}/${ILUMNIA}/ilumnia-hero/ih-uid`);
  });

  it('falls back to the imports table for a file the boot does not list', async () => {
    const root = await mountPage(importsBoot([ILUMNIA_IMPORT], 'Unknown'));
    expect(root.querySelector('[data-fl-import-page]')).toBeNull();
    expect(root.querySelector('table[data-fl-imports-table]')).not.toBeNull();
  });
});

/**
 * @pre none.
 * @post Returns the boot of hero's grid as an imported component of the Ilumnia file, beside the Ilumnia
 *       imports.
 */
function importedHeroBoot(): ListingBoot {
  const boot = withImports(listingBoot('hero', { section: 'imports', import: ILUMNIA }), [ILUMNIA_IMPORT]);
  return {
    ...boot,
    components: boot.components.map((item) => (item.handle === 'hero' ? { ...item, import: ILUMNIA } : item)),
    imports: [{ ...boot.imports[0]!, components: [...boot.imports[0]!.components, { handle: 'hero', nodeId: '1:1', category: 'modules' }] }],
  };
}

describe('the links of an imported component’s grid', () => {
  it('opens each preset’s editor under the component’s Figma file', async () => {
    const split = presetsOf('hero').find((p) => p.handle === 'split')!;
    const root = await mountPage(importedHeroBoot());
    const card = $(root, '[data-preset="split"]');
    expect($(card, 'h3 a').getAttribute('href')).toBe(`${URLS.imports}/${ILUMNIA}/hero/${split.uid}`);
    $(card, '[data-action="menu"]').click();
    await flushPromises();
    expect($(card, '[data-menu-item="open"]').getAttribute('href')).toBe(`${URLS.imports}/${ILUMNIA}/hero/${split.uid}`);
  });

  it('goes to the new preset’s editor under the file after a create', async () => {
    const server = fakeServer((req) => [200, { ok: true, data: { ...presetsOf('hero')[0]!, uid: 'new-uid', handle: String(req.body?.handle), name: String(req.body?.name) } }]);
    host = document.createElement('div');
    host.id = 'fl-presets';
    host.setAttribute('data-boot', JSON.stringify(importedHeroBoot()));
    document.body.append(host);
    app = mountListing(host, { fetch: server.fetch, search: '' });
    await flushPromises();
    $(host, '[data-action="new"]').click();
    await flushPromises();
    $(host, '[role="dialog"] button[data-action="create"]').click();
    await flushPromises();
    expect(navigation.assign).toHaveBeenCalledWith(`${URLS.imports}/${ILUMNIA}/hero/new-uid`);
  });

  it('links a preset’s users into their own sections when a delete is blocked', async () => {
    const usage = {
      content: [],
      presets: [
        { uid: 'n1', component: 'ilumnia-nav', handle: 'default', name: 'Default', via: 'ref' },
        { uid: 'c1', component: 'cta', handle: 'text-left', name: 'Text left', via: 'ref' },
      ],
    };
    const server = fakeServer(() => [200, { ok: true, data: usage }]);
    host = document.createElement('div');
    host.id = 'fl-presets';
    host.setAttribute('data-boot', JSON.stringify(importedHeroBoot()));
    document.body.append(host);
    app = mountListing(host, { fetch: server.fetch, search: '' });
    await flushPromises();
    const card = $(host, '[data-preset="split"]');
    $(card, '[data-action="menu"]').click();
    await flushPromises();
    $(card, '[data-menu-item="delete"]').click();
    await flushPromises();
    const links = [...host.querySelectorAll<HTMLElement>('[role="alertdialog"] [data-usage-type="preset"] a')].map((a) => a.getAttribute('href'));
    expect(links).toEqual([`${URLS.imports}/${ILUMNIA}/ilumnia-nav/n1`, `${URLS.presets}/cta/c1`]);
  });
});

describe('an imported component’s grid', () => {
  it('says which Figma file it came from, with its node in Figma; a library grid does not', async () => {
    const boot = listingBoot('hero', {
      section: 'imports',
      import: ILUMNIA,
      imports: [{ fileKey: ILUMNIA, name: 'Ilumnia Duplicate claude code', lastModified: null, openReviews: 0, components: [{ handle: 'hero', nodeId: '251:917', category: 'modules' }] }],
    });
    let root = await mountPage(boot);
    const source = $(root, '[data-fl-import-source]');
    expect(visibleText(source)).toBe('Imported from Ilumnia Duplicate claude code · Figma node');
    expect($(source, 'a').getAttribute('href')).toBe(`${URLS.imports}/${ILUMNIA}`);
    expect($(source, '[data-link="figma-node"]').getAttribute('href')).toBe(`https://www.figma.com/design/${ILUMNIA}?node-id=251-917`);
    expect($(source, '[data-link="figma-node"]').getAttribute('target')).toBe('_blank');
    expect(root.querySelectorAll('[data-preset]')).toHaveLength(presetsOf('hero').length);

    app?.unmount();
    host.remove();
    root = await mountPage(listingBoot('hero'));
    expect(root.querySelector('[data-fl-import-source]')).toBeNull();
  });
});
