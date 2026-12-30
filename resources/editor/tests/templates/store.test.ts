import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createTemplatesApi } from '../../src/templates/api';
import { addSection, moveSection } from '../../src/templates/document';
import { HISTORY_LIMIT, useTemplatesStore } from '../../src/templates/store';
import type { StoredTemplate, TemplatesBoot } from '../../src/templates/types';
import { type FakeServer, fakeServer } from '../store/helpers';

// The Templates pages' state (docs/specs/PAGE-TEMPLATES.md §4.3): a draft with undo and redo against the stored
// template, saved at its version, and each component's presets loaded once.

const STORED: StoredTemplate = {
  uid: 't1',
  handle: 'home',
  name: 'Home',
  sortOrder: 1,
  version: 'v1',
  sections: [{ id: 's1', preset: 'band', modules: [] }],
};

/**
 * @pre none.
 * @post Returns the boot data of a template's page for template (null: a new one).
 */
function bootOf(template: StoredTemplate | null, canEdit = true): TemplatesBoot {
  return {
    page: 'edit',
    canEdit,
    urls: { api: 'https://cp.test/admin/fields-library/api', preview: 'https://cp.test/admin/fields-library/preview', templates: 'https://cp.test/admin/fields-library/templates', presets: 'https://cp.test/admin/fields-library/presets' },
    csrfTokenName: 'CRAFT_CSRF_TOKEN',
    csrfToken: 'tok',
    templates: [],
    template,
    components: { section: { handle: 'section', name: 'Section', icon: 'section', defaultPreset: 'plain' }, modules: [] },
  };
}

/**
 * @pre none.
 * @post Returns the store initialised with bootOf(template, canEdit) over server.
 */
function storeOf(server: FakeServer, template: StoredTemplate | null = STORED, canEdit = true): ReturnType<typeof useTemplatesStore> {
  const store = useTemplatesStore();
  const boot = bootOf(template, canEdit);
  store.init(boot, createTemplatesApi({ api: boot.urls.api, templates: boot.urls.templates, csrfToken: boot.csrfToken, fetch: server.fetch }));
  return store;
}

beforeEach(() => {
  setActivePinia(createPinia());
});

describe('the templates store', () => {
  it('edits the draft with undo and redo, and is dirty only while it differs from the stored template', () => {
    const store = storeOf(fakeServer());
    expect(store.dirty).toBe(false);
    store.run(addSection(store.draft, 'plain', () => 's2'));
    store.run(moveSection(store.draft, 1, -1));
    expect(store.draft.sections.map((s) => s.id)).toEqual(['s2', 's1']);
    expect(store.dirty).toBe(true);
    store.undo();
    store.undo();
    expect(store.dirty).toBe(false);
    expect(store.canUndo).toBe(false);
    store.redo();
    expect(store.draft.sections.map((s) => s.id)).toEqual(['s1', 's2']);
    expect(store.run(moveSection(store.draft, 0, -1))).toBe(false);
  });

  it('keeps at most HISTORY_LIMIT undo steps', () => {
    const store = storeOf(fakeServer());
    for (let i = 0; i < HISTORY_LIMIT + 5; i++) {
      store.run(addSection(store.draft, 'plain', () => `s-${i}`));
    }
    let steps = 0;
    while (store.canUndo) {
      store.undo();
      steps++;
    }
    expect(steps).toBe(HISTORY_LIMIT);
  });

  it('makes a new template\'s handle from its name until the handle is edited', () => {
    const store = storeOf(fakeServer(), null);
    store.setName('Landing page');
    expect(store.draft.handle).toBe('landing-page');
    store.setHandle('landing');
    store.setName('Landing');
    expect(store.draft).toMatchObject({ name: 'Landing', handle: 'landing' });
  });

  it('saves at the stored version and takes the saved template, then reports a 409 as a conflict, keeping the draft', async () => {
    const server = fakeServer();
    const store = storeOf(server);
    store.run(addSection(store.draft, 'plain', () => 's2'));
    const saved = { ...STORED, version: 'v2', sections: store.draft.sections };
    server.queue([200, { ok: true, data: saved }], [409, { ok: false, errors: [{ path: 'expectedVersion', code: 'version_conflict', message: 'Changed elsewhere.' }], data: STORED }]);

    expect(await store.save()).toBe('saved');
    expect(server.requests[0]?.body).toMatchObject({ uid: 't1', expectedVersion: 'v1', handle: 'home' });
    expect(store.dirty).toBe(false);
    store.run(addSection(store.draft, 'plain', () => 's3'));
    expect(await store.save()).toBe('conflict');
    expect(server.requests[1]?.body).toMatchObject({ expectedVersion: 'v2' });
    expect(store.draft.sections).toHaveLength(3);
    expect(store.errors[0]?.message).toBe('Changed elsewhere.');
  });

  it('reports the draft\'s own errors as invalid, and sends nothing while read-only', async () => {
    const server = fakeServer();
    const store = storeOf(server, null);
    server.queue([400, { ok: false, errors: [{ path: 'name', code: 'required', message: 'A name is required.' }] }]);
    expect(await store.save()).toBe('invalid');
    expect(store.errors.map((e) => e.path)).toEqual(['name']);

    setActivePinia(createPinia());
    const readOnly = storeOf(server, STORED, false);
    expect(readOnly.run(addSection(readOnly.draft, 'plain'))).toBe(false);
    expect(await readOnly.save()).toBe('error');
    expect(server.requests).toHaveLength(1);
  });

  it('loads a component\'s presets once', async () => {
    const server = fakeServer(() => [200, { ok: true, data: [{ uid: 'p1', handle: 'split', name: 'Split', component: 'hero', settings: {} }] }]);
    const store = storeOf(server);
    expect(await store.loadPresets('hero')).toEqual([{ uid: 'p1', handle: 'split', name: 'Split' }]);
    await store.loadPresets('hero');
    expect(server.requests.map((r) => r.url)).toEqual(['https://cp.test/admin/fields-library/api/presets?component=hero']);
  });

  it('coalesces consecutive name edits within 400 ms and splits after undo or a pause', () => {
    const now = vi.spyOn(Date, 'now');
    try {
      now.mockReturnValue(1000);
      const store = storeOf(fakeServer());
      store.setName('H');
      now.mockReturnValue(1100);
      store.setName('Ho');
      now.mockReturnValue(1200);
      store.setName('Hom');
      expect(store.draft.name).toBe('Hom');

      now.mockReturnValue(1700);
      store.setName('Home 2');

      store.undo();
      expect(store.draft.name).toBe('Hom');
      now.mockReturnValue(1750);
      store.setName('Home 3');
      store.undo();
      expect(store.draft.name).toBe('Hom');
      store.undo();
      expect(store.draft.name).toBe('Home');
      expect(store.canUndo).toBe(false);
    } finally {
      now.mockRestore();
    }
  });
});
