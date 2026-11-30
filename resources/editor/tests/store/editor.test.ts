import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fakeServer, setupStores, undoSteps } from './helpers';
import {
  clearWithDependentsAt,
  setBg,
  setExtra,
  setGroupValue,
  setMeta,
  setOption,
  setRef,
  setRefs,
  setSample,
  setStyle,
  setToggle,
} from '../../src/commands/factories';
import type { Command } from '../../src/commands/types';
import { canonicalJson } from '../../src/core/canonicalize';
import type { Preset } from '../../src/types/preset';
import { shipped } from '../core/support';

const BASE = { bp: 'base', state: null } as const;
const split = shipped('hero', 'split');

beforeEach(() => {
  vi.useFakeTimers();
  vi.setSystemTime(new Date('2026-10-15T10:00:00Z'));
});

afterEach(() => {
  vi.useRealTimers();
});

describe('useEditorStore: load and dirty (§5.2)', () => {
  it('loads canonical, frozen settings and starts clean', () => {
    const { editor } = setupStores(split);
    expect(editor.preset?.uid).toBe(split.uid);
    expect(Object.isFrozen(editor.settings?.nodes.content?.style)).toBe(true);
    expect(editor.dirty).toBe(false);
    expect(editor.canUndo).toBe(false);
    expect(editor.saved?.version).toBe('2026-10-15T10:00:00+00:00');
  });

  it('is dirty after a change and clean again after undo; redo restores it', () => {
    const { editor } = setupStores(split);
    const revision = editor.revision;
    expect(editor.execute(setStyle('section', 'textColor', BASE, 'white'))).toBe(true);
    expect(editor.dirty).toBe(true);
    expect(editor.revision).toBe(revision + 1);
    expect(editor.lastEffect).toEqual({ kind: 'style', nodeIds: ['section'] });
    expect(editor.canUndo).toBe(true);
    expect(editor.undoLabel).toBe('Set textColor (base)');
    expect(editor.undo()).toBe(true);
    expect(editor.dirty).toBe(false);
    expect(editor.canRedo).toBe(true);
    expect(editor.redo()).toBe(true);
    expect(editor.settings?.nodes.section?.style?.textColor).toBe('white');
  });

  it('counts meta as dirty (name, handle, isDefault) and undoes it', () => {
    const { editor } = setupStores(split);
    editor.execute(setMeta('name', 'Split 2'));
    expect(editor.preset?.name).toBe('Split 2');
    expect(editor.dirty).toBe(true);
    expect(editor.lastEffect).toEqual({ kind: 'meta' });
    editor.undo();
    expect(editor.preset?.name).toBe('Split');
    expect(editor.dirty).toBe(false);
  });

  it('is not dirty when a change is reverted by hand', () => {
    const { editor } = setupStores(split);
    editor.execute(setGroupValue('imageCol', 'visibility', 'hidden'));
    vi.advanceTimersByTime(1000);
    editor.execute(setGroupValue('imageCol', 'visibility', null));
    expect(editor.dirty).toBe(false);
  });
});

describe('useEditorStore: execute (§5.3)', () => {
  it('shares unchanged subtrees with the previous state', () => {
    const { editor } = setupStores(split);
    const before = editor.settings!;
    editor.execute(setStyle('section', 'textColor', BASE, 'white'));
    const after = editor.settings!;
    expect(after).not.toBe(before);
    expect(after.nodes.content).toBe(before.nodes.content);
    expect(after.toggles).toBe(before.toggles);
    expect(after.nodes.section).not.toBe(before.nodes.section);
  });

  it('applies every command kind with its effect', () => {
    const { editor } = setupStores(split);
    const uid = '11111111-1111-4111-8111-111111111111';
    const cases: Array<[Command, string]> = [
      [setExtra('content', 'max-lg:text-center isolate'), 'style'],
      [setRef('button', null), 'render'],
      [setGroupValue('buttonsRow', 'visibility', { md: 'hidden' }), 'style'],
      [setSample('background', uid), 'render'],
      [clearWithDependentsAt('content', 'containerDisplay', 'base'), 'style'],
    ];
    for (const [command, kind] of cases) {
      expect(editor.execute(command)).toBe(true);
      expect(editor.lastEffect?.kind).toBe(kind);
    }
    expect(editor.settings?.nodes.content?.extra).toBe('max-lg:text-center isolate');
    expect(editor.settings?.nodes.button).not.toHaveProperty('ref');
    expect(editor.settings?.nodes.buttonsRow?.style?.visibility).toEqual({ md: 'hidden' });
    expect(editor.settings?.samples.background).toBe(uid);
    expect(editor.settings?.nodes.content?.style).not.toHaveProperty('containerDisplay');
    expect(undoSteps(editor)).toBe(cases.length);
  });

  it('sets a background image on a node that accepts one (cta card)', () => {
    const { editor } = setupStores(shipped('cta', 'media-left'));
    const uid = '22222222-2222-4222-8222-222222222222';
    expect(editor.execute(setBg('card', 'hover', uid))).toBe(true);
    expect(editor.settings?.nodes.card?.bg).toEqual({ image: null, hover: uid });
    expect(editor.lastEffect).toEqual({ kind: 'render' });
    expect(editor.execute(setBg('card', 'hover', null))).toBe(true);
    expect(editor.settings?.nodes.card).not.toHaveProperty('bg');
  });

  it('refuses no-ops and changes the server would reject, leaving the state alone', () => {
    const { editor } = setupStores(split);
    const before = editor.settings;
    const refused: Command[] = [
      setStyle('content', 'flexDirection', { bp: 'lg', state: null }, 'row'),
      setStyle('section', 'textColor', BASE, 'no-such-colour'),
      setStyle('section', 'centerX', { bp: 'md', state: null }, 'auto'),
      setStyle('ghost', 'textColor', BASE, 'white'),
      setStyle('heading.title', 'gridCols', BASE, '2'),
      setRef('section', '11111111-1111-4111-8111-111111111111'),
      setBg('heading.title', 'image', '11111111-1111-4111-8111-111111111111'),
      setToggle('nope', true),
      setOption('nope', 'x'),
      setRefs('card', 'x'),
      setSample('nope', 'x'),
      { key: 'boom', label: 'Boom', effect: { kind: 'render' }, apply: () => { throw new Error('boom'); } },
    ];
    for (const command of refused) {
      expect(editor.execute(command)).toBe(false);
    }
    expect(editor.settings).toBe(before);
    expect(undoSteps(editor)).toBe(0);
    expect(editor.rejection?.key).toBe('boom');
  });

  it('checks option values against the manifest', () => {
    const { editor } = setupStores(shipped('nav', 'links-left'));
    expect(editor.execute(setOption('openMode', 'sideways'))).toBe(false);
    expect(editor.rejection?.reason).toContain('sideways');
    expect(editor.execute(setOption('openMode', 'click'))).toBe(true);
    expect(editor.settings?.options.openMode).toBe('click');
  });

  it('coalesces a drag into one entry within 500 ms', () => {
    const { editor } = setupStores(split);
    for (const value of ['sm', 'md', 'lg', 'xl']) {
      editor.execute(setStyle('section', 'paddingY', BASE, value));
      vi.advanceTimersByTime(200);
    }
    expect(undoSteps(editor)).toBe(1);
    vi.advanceTimersByTime(600);
    editor.execute(setStyle('section', 'paddingY', BASE, '2xl'));
    expect(undoSteps(editor)).toBe(2);
    editor.undo();
    expect(editor.settings?.nodes.section?.style?.paddingY).toBe('xl');
    editor.undo();
    expect(editor.settings?.nodes.section?.style?.paddingY).toBe('md');
    expect(editor.dirty).toBe(false);
  });

  it('refuses every change while read-only', async () => {
    const server = fakeServer();
    const { editor } = setupStores(split, server, { canEdit: false });
    expect(editor.execute(setStyle('section', 'textColor', BASE, 'white'))).toBe(false);
    expect(editor.undo()).toBe(false);
    expect(await editor.save()).toBe(false);
    expect(server.requests).toHaveLength(0);
  });

  it('selects only nodes of the variant', () => {
    const { editor } = setupStores(split);
    editor.select('heading.title');
    expect(editor.selection).toBe('heading.title');
    editor.select('ghost');
    expect(editor.selection).toBeNull();
  });
});

describe('useEditorStore: save (§5.2)', () => {
  /**
   * @pre body is the posted update.
   * @post Returns the stored preset the server would answer with.
   */
  function stored(body: Record<string, unknown> | undefined, version: string): Preset {
    return { ...split, name: String(body?.name), settings: body?.settings as Preset['settings'], version, dateUpdated: version };
  }

  it('posts the working state with expectedVersion and clears dirty on success', async () => {
    const server = fakeServer((req) => [200, { ok: true, data: stored(req.body, '2026-10-15T10:05:00+00:00'), warnings: [{ path: 'settings.nodes.button.ref', code: 'dangling_ref', message: 'Gone.' }] }]);
    const { editor, boot } = setupStores(split, server);
    editor.execute(setStyle('section', 'textColor', BASE, 'white'));
    editor.execute(setMeta('name', 'Split v2'));
    expect(await editor.save()).toBe(true);
    const request = server.requests.at(-1);
    expect(request?.method).toBe('POST');
    expect(request?.url).toBe(`https://cp.test/admin/fields-library/api/presets/${split.uid}`);
    expect(request?.body).toMatchObject({ name: 'Split v2', handle: 'split', isDefault: true, expectedVersion: '2026-10-15T10:00:00+00:00' });
    expect(canonicalJson(request?.body?.settings as Preset['settings'])).toBe(canonicalJson(editor.settings!));
    expect(editor.dirty).toBe(false);
    expect(editor.saved?.version).toBe('2026-10-15T10:05:00+00:00');
    expect(editor.status.savedAt).toBe(Date.now());
    expect(editor.status.warnings[0]?.target).toMatchObject({ nodeId: 'button', field: 'ref' });
    expect(boot.presetsOf('hero').find((p) => p.uid === split.uid)?.name).toBe('Split v2');
    editor.execute(setGroupValue('imageCol', 'visibility', 'hidden'));
    await editor.save();
    expect(server.requests.at(-1)?.body?.expectedVersion).toBe('2026-10-15T10:05:00+00:00');
  });

  it('keeps edits made while the save is in flight', async () => {
    const server = fakeServer((req) => [200, { ok: true, data: stored(req.body, '2026-10-15T10:06:00+00:00') }]);
    const { editor } = setupStores(split, server);
    editor.execute(setGroupValue('imageCol', 'visibility', 'hidden'));
    const held = server.hold();
    const saving = editor.save();
    expect(editor.status.saving).toBe(true);
    expect(await editor.save()).toBe(false);
    editor.execute(setGroupValue('buttonsRow', 'visibility', 'hidden'));
    held.release();
    expect(await saving).toBe(true);
    expect([editor.settings?.nodes.imageCol?.style?.visibility, editor.settings?.nodes.buttonsRow?.style?.visibility]).toEqual(['hidden', 'hidden']);
    expect([editor.saved?.settings.nodes.imageCol?.style?.visibility, editor.saved?.settings.nodes.buttonsRow?.style?.visibility]).toEqual(['hidden', undefined]);
    expect(editor.dirty).toBe(true);
  });

  it('maps validation errors to nodes, groups and breakpoints (N11)', async () => {
    const server = fakeServer(() => [
      400,
      { ok: false, errors: [{ path: 'settings.nodes.heading.title.style.textSize.md', code: 'invalid_value', message: 'Bad.' }, { path: 'handle', code: 'handle_taken', message: 'Taken.' }] },
    ]);
    const { editor } = setupStores(split, server);
    editor.execute(setMeta('handle', 'centered'));
    expect(await editor.save()).toBe(false);
    expect(editor.dirty).toBe(true);
    expect(editor.status.errors.map((e) => e.target)).toEqual([
      { section: 'nodes', nodeId: 'heading.title', field: 'style', group: 'textSize', key: 'md' },
      { section: 'meta', name: 'handle' },
    ]);
    expect(editor.errorsByNode.get('heading.title')).toHaveLength(1);
    editor.clearMessages();
    expect(editor.status.errors).toEqual([]);
  });

  it('opens the conflict on 409 and reloads the server version', async () => {
    const theirs: Preset = { ...split, name: 'Theirs', settings: { ...split.settings, nodes: { ...split.settings.nodes, 'heading.description': { style: { visibility: 'hidden' } } } }, version: '2026-10-15T10:07:00+00:00' };
    const server = fakeServer(() => [409, { ok: false, data: theirs, errors: [{ path: 'expectedVersion', code: 'version_conflict', message: 'Changed.' }] }]);
    const { editor } = setupStores(split, server);
    editor.select('content');
    editor.execute(setGroupValue('imageCol', 'visibility', 'hidden'));
    expect(await editor.save()).toBe(false);
    expect(editor.status.conflict?.name).toBe('Theirs');
    expect(editor.status.errors).toEqual([]);
    expect(await editor.resolveConflict('reload')).toBe(true);
    expect(editor.preset?.name).toBe('Theirs');
    expect(editor.settings?.nodes['heading.description']?.style?.visibility).toBe('hidden');
    expect(editor.dirty).toBe(false);
    expect(editor.canUndo).toBe(false);
    expect(editor.saved?.version).toBe('2026-10-15T10:07:00+00:00');
    expect(editor.selection).toBe('content');
  });

  it('overwrites with the server version as expectedVersion', async () => {
    const theirs: Preset = { ...split, name: 'Theirs', version: '2026-10-15T10:08:00+00:00' };
    const server = fakeServer((req) => [200, { ok: true, data: stored(req.body, '2026-10-15T10:09:00+00:00') }]);
    server.queue([409, { ok: false, data: theirs, errors: [{ path: '', code: 'version_conflict', message: 'Changed.' }] }]);
    const { editor } = setupStores(split, server);
    editor.execute(setMeta('name', 'Mine'));
    await editor.save();
    expect(editor.status.conflict).not.toBeNull();
    expect(await editor.resolveConflict('overwrite')).toBe(true);
    expect(server.requests.at(-1)?.body).toMatchObject({ name: 'Mine', expectedVersion: '2026-10-15T10:08:00+00:00' });
    expect(editor.status.conflict).toBeNull();
    expect(editor.dirty).toBe(false);
  });

  it('closes the conflict on cancel and keeps the local state', async () => {
    const server = fakeServer(() => [409, { ok: false, data: { ...split, version: 'v9' }, errors: [{ path: '', code: 'version_conflict', message: 'Changed.' }] }]);
    const { editor } = setupStores(split, server);
    editor.execute(setGroupValue('imageCol', 'visibility', 'hidden'));
    await editor.save();
    expect(await editor.resolveConflict('cancel')).toBe(false);
    expect(editor.status.conflict).toBeNull();
    expect(editor.dirty).toBe(true);
  });

  it('reports a network failure as an error', async () => {
    const { editor } = setupStores(split, {
      ...fakeServer(),
      fetch: async () => {
        throw new TypeError('offline');
      },
    });
    editor.execute(setGroupValue('imageCol', 'visibility', 'hidden'));
    expect(await editor.save()).toBe(false);
    expect(editor.status.errors[0]?.code).toBe('network_error');
    expect(editor.status.saving).toBe(false);
  });
});
