// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { App } from 'vue';
import { mountTemplates } from '../../src/pages/templates/mount';
import type { StoredTemplate, TemplatesBoot } from '../../src/templates/types';
import { type FakeServer, type ServerRequest, fakeServer } from '../store/helpers';

// The Templates pages (docs/specs/PAGE-TEMPLATES.md §4.3): the list's cards and delete, and a template's page: its outline
// edited (add, move, remove), the preview asked for each change, saved at its version, and read-only.

const HOME: StoredTemplate = {
  uid: 't1',
  handle: 'home',
  name: 'Home',
  sortOrder: 1,
  version: 'v1',
  sections: [{ id: 's1', preset: 'band', modules: [{ id: 'm1', component: 'hero', preset: 'split' }, { id: 'm2', component: 'cta', preset: 'banner' }] }],
};

const URLS = { api: 'https://cp.test/admin/fields-library/api', preview: 'https://cp.test/admin/fields-library/preview', templates: 'https://cp.test/admin/fields-library/templates', presets: 'https://cp.test/admin/fields-library/presets' };

let app: App | null = null;

/**
 * @pre none.
 * @post Returns the boot data of the page, with templates for the list and template for a template's page.
 */
function bootOf(page: 'list' | 'edit', canEdit = true): TemplatesBoot {
  return {
    page,
    canEdit,
    urls: URLS,
    csrfTokenName: 'CRAFT_CSRF_TOKEN',
    csrfToken: 'tok',
    templates: page === 'list' ? [HOME] : [],
    template: page === 'edit' ? HOME : null,
    components: {
      section: { handle: 'section', name: 'Section', icon: 'section', defaultPreset: 'plain' },
      modules: [
        { handle: 'cta', name: 'CTA', icon: 'cta', defaultPreset: 'banner' },
        { handle: 'hero', name: 'Hero', icon: 'hero', defaultPreset: 'split' },
      ],
    },
  };
}

/**
 * @pre none.
 * @post Returns a fake server answering presets lists, previews and saves.
 */
function server(): FakeServer {
  return fakeServer(answer);
}

/**
 * @pre none.
 * @post Returns the fake server's answer to req: a component's presets, else the stored template.
 */
function answer(req: ServerRequest): [number, unknown] {
  if (req.url.includes('/presets?')) {
    const component = new URL(req.url).searchParams.get('component');
    return [200, { ok: true, data: [{ uid: component === 'section' ? 'plain' : `${component}-preset`, handle: 'p', name: `${component} preset` }] }];
  }
  return [200, { ok: true, data: { ...HOME, version: 'v2' } }];
}

/**
 * @pre none.
 * @post Mounts the Templates app for boot over fake; returns its root.
 */
function mount(boot: TemplatesBoot, fake: FakeServer): HTMLElement {
  document.body.innerHTML = '';
  const el = document.createElement('div');
  el.id = 'fl-templates';
  el.setAttribute('data-boot', JSON.stringify(boot));
  document.body.appendChild(el);
  app = mountTemplates(el, { fetch: fake.fetch });
  return el;
}

/**
 * @pre none.
 * @post Resolves once pending work and ms have passed.
 */
async function settle(ms = 0): Promise<void> {
  await new Promise((resolve) => setTimeout(resolve, ms));
}

/**
 * @pre selector matches an element under root.
 * @post Returns it.
 */
function $(root: ParentNode, selector: string): HTMLElement {
  const el = root.querySelector<HTMLElement>(selector);
  if (el === null) {
    throw new Error(`No ${selector}`);
  }
  return el;
}

afterEach(() => {
  app?.unmount();
  app = null;
});

describe('the templates list', () => {
  it('shows each template with its miniature, what it holds and a link to its page', async () => {
    const root = mount(bootOf('list'), server());
    await settle();
    const card = $(root, '[data-template="home"]');
    expect($(card, '.fl-tl__name').getAttribute('href')).toBe(`${URLS.templates}/t1`);
    expect(card.textContent).toContain('1 Section, 2 blocks');
    expect($(root, '[data-action="new-template"]').getAttribute('href')).toBe(`${URLS.templates}/new`);
  });

  it('deletes a template at its version after the confirmation', async () => {
    const fake = server();
    const root = mount(bootOf('list'), fake);
    await settle();
    $(root, '[data-action="delete"]').click();
    await settle();
    $(document.body, '[data-action="confirm-delete"]').click();
    await settle(10);
    expect(fake.requests.at(-1)).toMatchObject({ method: 'POST', url: `${URLS.api}/templates/t1/delete`, body: { expectedVersion: 'v1' } });
    expect(root.querySelector('[data-template="home"]')).toBeNull();
  });

  it('offers neither New template nor Delete while read-only', async () => {
    const root = mount(bootOf('list', false), server());
    await settle();
    expect(root.querySelector('[data-action="new-template"]')).toBeNull();
    expect(root.querySelector('[data-action="delete"]')).toBeNull();
  });
});

describe('a template\'s page', () => {
  it('shows its outline, asks for each component\'s presets once, and previews the draft', async () => {
    const fake = server();
    const root = mount(bootOf('edit'), fake);
    await settle(20);
    expect([...root.querySelectorAll('.fl-te__module')].map((el) => el.getAttribute('data-component'))).toEqual(['hero', 'cta']);
    expect(fake.requests.filter((r) => r.url.includes('/presets?')).map((r) => new URL(r.url).searchParams.get('component')).sort()).toEqual(['cta', 'hero', 'section']);
    expect(fake.requests.some((r) => r.method === 'POST' && r.url === `${URLS.templates}/preview`)).toBe(true);
  });

  it('moves, removes and adds blocks and Sections, with undo, and previews again after a change', async () => {
    const fake = server();
    const root = mount(bootOf('edit'), fake);
    await settle(20);
    const previews = (): number => fake.requests.filter((r) => r.url === `${URLS.templates}/preview`).length;
    const before = previews();

    $(root, '[data-slot="m1"] [data-tool="down"]').click();
    await settle();
    expect([...root.querySelectorAll('.fl-te__module')].map((el) => el.getAttribute('data-slot'))).toEqual(['m2', 'm1']);
    $(root, '[data-slot="m2"] [data-tool="remove"]').click();
    await settle();
    expect(root.querySelectorAll('.fl-te__module')).toHaveLength(1);

    $(root, '[data-action="add-block"]').click();
    await settle();
    $(document.body, '[data-component="hero"].fl-tb__choice').click();
    await settle(10);
    expect([...root.querySelectorAll('.fl-te__module')].map((el) => el.getAttribute('data-component'))).toEqual(['hero', 'hero']);

    $(root, '[data-action="add-section"]').click();
    await settle();
    expect(root.querySelectorAll('.fl-te__section')).toHaveLength(2);
    $(root, '[data-action="undo"]').click();
    await settle();
    expect(root.querySelectorAll('.fl-te__section')).toHaveLength(1);

    await settle(350);
    expect(previews()).toBeGreaterThan(before);
  });

  it('moves a row with Alt+arrow keys and keeps the focus on it', async () => {
    const root = mount(bootOf('edit'), server());
    await settle(20);
    const tool = $(root, '[data-slot="m1"] [data-tool="down"]');
    tool.focus();
    tool.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', altKey: true, bubbles: true }));
    await settle();
    expect([...root.querySelectorAll('.fl-te__module')].map((el) => el.getAttribute('data-slot'))).toEqual(['m2', 'm1']);
    expect(document.activeElement?.closest('[data-slot]')?.getAttribute('data-slot')).toBe('m1');
  });

  it('saves at the stored version and marks the page clean', async () => {
    const fake = server();
    const root = mount(bootOf('edit'), fake);
    await settle(20);
    $(root, '[data-slot="m1"] [data-tool="remove"]').click();
    await settle();
    expect($(root, '[data-action="save"]').hasAttribute('data-dirty')).toBe(true);
    $(root, '[data-action="save"]').click();
    await settle(10);
    expect(fake.requests.find((r) => r.url === `${URLS.api}/templates`)?.body).toMatchObject({ uid: 't1', expectedVersion: 'v1' });
    expect($(root, '[role="status"]').textContent).toBe('Saved.');
  });

  it('opens each row\'s preset in the preset editor around its slot of this template, once the template is saved', async () => {
    const root = mount(bootOf('edit'), server());
    await settle(20);
    const link = (slot: string): HTMLAnchorElement => $(root, `[data-slot="${slot}"] > .fl-te__row [data-action="edit-preset"]`) as HTMLAnchorElement;
    expect(link('s1').getAttribute('href')).toBe(`${URLS.presets}/section/band?context=template%3At1&slot=s1`);
    expect(link('m2').getAttribute('href')).toBe(`${URLS.presets}/cta/banner?context=template%3At1&slot=m2`);
    $(root, '[data-slot="m1"] [data-tool="remove"]').click();
    await settle();
    expect(link('m2').hasAttribute('href')).toBe(false);
    expect(link('m2').getAttribute('aria-disabled')).toBe('true');
  });

  it('makes a page that follows the saved template, for a person who links pages, and offers nothing to others', async () => {
    const fake = fakeServer((req) => (req.url.endsWith('/templates/t1/page') ? [200, { ok: true, data: { id: 9, cpEditUrl: 'https://cp.test/admin/entries/pages/9' } }] : answer(req)));
    const assign = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign });
    const root = mount({ ...bootOf('edit'), pages: { canLink: true, sections: [{ id: 3, name: 'Pages' }] } }, fake);
    await settle(20);
    $(root, '[data-action="new-page"]').click();
    await settle(10);
    expect(fake.requests.find((r) => r.url === `${URLS.api}/templates/t1/page`)).toMatchObject({ method: 'POST', body: {} });
    expect(assign).toHaveBeenCalledWith('https://cp.test/admin/entries/pages/9');
    vi.unstubAllGlobals();

    const other = mount({ ...bootOf('edit'), pages: { canLink: false, sections: [{ id: 3, name: 'Pages' }] } }, server());
    await settle(20);
    expect(other.querySelector('[data-fl-new-page]')).toBeNull();
  });

  it('names the pages that follow the template, each a link to its entry', async () => {
    const root = mount({ ...bootOf('edit'), linked: [{ title: 'Home', cpEditUrl: 'https://cp.test/admin/entries/homie/1' }, { title: 'About', cpEditUrl: null }] }, server());
    await settle(20);
    const line = $(root, '[data-fl-linked]');
    expect(line.textContent?.replace(/\s+/g, ' ')).toContain('Followed by 2 pages: Home, About.');
    expect(line.querySelector('a')?.getAttribute('href')).toBe('https://cp.test/admin/entries/homie/1');
    const many = mount({ ...bootOf('edit'), linked: [{ title: 'Home', cpEditUrl: null }], linkedTotal: 61 }, server());
    await settle(20);
    expect($(many, '[data-fl-linked]').textContent?.replace(/\s+/g, ' ')).toContain('Followed by 61 pages: Home, and 60 more.');
    const none = mount(bootOf('edit'), server());
    await settle(20);
    expect(none.querySelector('[data-fl-linked]')).toBeNull();
  });

  it('disables every control and offers no tools while read-only', async () => {
    const root = mount(bootOf('edit', false), server());
    await settle(20);
    expect(root.querySelector('[data-action="save"]')).toBeNull();
    expect(root.querySelector('[data-tool]')).toBeNull();
    expect(root.querySelector('[data-action="add-section"]')).toBeNull();
    expect(($(root, '#fl-te-name') as HTMLInputElement).disabled).toBe(true);
  });
});
