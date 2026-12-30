import { afterEach, describe, expect, it, vi } from 'vitest';
import { setMeta } from '../../src/commands/factories';
import { useStructureStore } from '../../src/structure/store';
import { shipped } from '../core/support';
import { fakeServer, setupStores } from '../store/helpers';
import { structureBoot } from './support';

// Structure mode's store (docs/specs/STRUCTURE-MODE.md §4.6): the draft with its own undo and redo, Look refused while
// changes are unapplied, and Apply's answers, Craft's password prompt asked once when the server wants it.

const preset = shipped('hero', 'split');

type Craftish = { Craft?: unknown };

/**
 * @pre none.
 * @post The page's Craft global answers requireElevatedSession() by confirming (true) or cancelling (false); returns
 *       how many times it was asked.
 */
function craftPrompt(confirm: boolean): { asked: number } {
  const calls = { asked: 0 };
  (globalThis as Craftish).Craft = {
    elevatedSessionManager: {
      requireElevatedSession(onSuccess: () => void, onCancel: () => void): void {
        calls.asked++;
        (confirm ? onSuccess : onCancel)();
      },
    },
  };
  return calls;
}

afterEach(() => {
  delete (globalThis as Craftish).Craft;
});

describe('the structure store', () => {
  it('is available only with the boot\'s structure, and starts in Look on the applied document', () => {
    setupStores(preset);
    expect(useStructureStore().available).toBe(false);

    setupStores(preset, fakeServer(), { structure: structureBoot() });
    const structure = useStructureStore();
    expect(structure.available).toBe(true);
    expect(structure.mode).toBe('look');
    expect(structure.draft).toEqual(structureBoot().document);
    expect(structure.dirty).toBe(false);
  });

  it('runs each change on the selection, selects what it names, and undoes and redoes it', () => {
    setupStores(preset, fakeServer(), { structure: structureBoot() });
    const structure = useStructureStore();
    structure.select('headline');

    expect(structure.add('text')).toBe(true);
    expect(structure.selected).toBe('text');
    expect(structure.dirty).toBe(true);
    expect(structure.canUndo).toBe(true);

    expect(structure.undo()).toBe(true);
    expect(structure.selected).toBe('headline');
    expect(structure.dirty).toBe(false);
    expect(structure.redo()).toBe(true);
    expect(structure.selected).toBe('text');
    expect(structure.dirty).toBe(true);
  });

  it('refuses a change the document refuses, adding nothing to the history', () => {
    setupStores(preset, fakeServer(), { structure: structureBoot() });
    const structure = useStructureStore();
    structure.select('plan');

    expect(structure.add('list')).toBe(false);
    expect(structure.remove()).toBe(false);
    expect(structure.canUndo).toBe(false);
  });

  it('keeps an applied element\'s id when renamed, and names a new one after its label', () => {
    setupStores(preset, fakeServer(), { structure: structureBoot() });
    const structure = useStructureStore();
    structure.select('planName');
    structure.rename('Plan title');
    expect(structure.selected).toBe('planName');

    structure.add('text');
    structure.rename('Price note');
    expect(structure.selected).toBe('priceNote');
  });

  it('refuses Look while changes are unapplied, and Discard goes back to the applied document', () => {
    setupStores(preset, fakeServer(), { structure: structureBoot() });
    const structure = useStructureStore();
    expect(structure.setMode('structure')).toBe(true);
    structure.add('box');

    expect(structure.setMode('look')).toBe(false);
    expect(structure.mode).toBe('structure');
    structure.discard();
    expect(structure.dirty).toBe(false);
    expect(structure.canUndo).toBe(false);
    expect(structure.setMode('look')).toBe(true);
  });

  it('applies the draft with the hash it read, and answers the files and the migration', async () => {
    const server = fakeServer();
    server.queue([200, { ok: true, data: { files: ['structure.json'], migration: 'm261126_000000_fl_component_pricing_cards.php', presets: [], retired: [], apply: true } }]);
    setupStores(preset, server, { structure: structureBoot() });
    const structure = useStructureStore();
    structure.add('text');

    const outcome = await structure.apply();

    expect(outcome).toEqual({ kind: 'applied', data: expect.objectContaining({ migration: 'm261126_000000_fl_component_pricing_cards.php' }), warnings: [] });
    expect(server.requests).toHaveLength(1);
    expect(server.requests[0]!.url).toMatch(/\/api\/structure\/hero\/apply$/);
    expect(server.requests[0]!.body).toEqual({ document: structure.draft, expectedHash: 'hash-1' });
    expect(structure.dirty).toBe(false);
  });

  it('asks for Craft\'s password once when the server wants an elevated session, then applies', async () => {
    const server = fakeServer();
    server.queue([403, { ok: false, errors: [{ path: '', code: 'elevated_session', message: 'Confirm your password.' }] }], [200, { ok: true, data: { files: [], migration: null, presets: [], retired: [], apply: false } }]);
    const prompt = craftPrompt(true);
    setupStores(preset, server, { structure: structureBoot() });
    const structure = useStructureStore();
    structure.add('text');

    expect((await structure.apply()).kind).toBe('applied');
    expect(prompt.asked).toBe(1);
    expect(server.requests).toHaveLength(2);
  });

  it('stops when the password prompt is cancelled', async () => {
    const server = fakeServer();
    server.queue([403, { ok: false, errors: [{ path: '', code: 'elevated_session', message: 'Confirm your password.' }] }]);
    craftPrompt(false);
    setupStores(preset, server, { structure: structureBoot() });
    const structure = useStructureStore();
    structure.add('text');

    expect(await structure.apply()).toEqual({ kind: 'cancelled' });
    expect(server.requests).toHaveLength(1);
    expect(structure.dirty).toBe(true);
  });

  it('answers the places whose content a change would lose', async () => {
    const places = [{ elementId: 12, kind: 'entry', title: 'Pricing', cpUrl: 'https://cp.test/admin/entries/pages/12' }];
    const server = fakeServer();
    server.queue([409, { ok: false, errors: [{ path: 'document', code: 'in_use', message: 'Content is stored in what this change removes: hide it in a preset instead.' }], data: { places } }]);
    setupStores(preset, server, { structure: structureBoot() });
    const structure = useStructureStore();
    structure.select('planName');
    structure.remove();

    expect(await structure.apply()).toEqual({ kind: 'in_use', message: 'Content is stored in what this change removes: hide it in a preset instead.', places });
  });

  it('answers a structure changed since the editor read it, and any other refusal with its errors', async () => {
    const server = fakeServer();
    const invalid = [{ path: 'templates/default.twig', code: 'invalid_package', message: 'The template does not compile.' }];
    server.queue([409, { ok: false, errors: [{ path: 'expectedHash', code: 'version_conflict', message: 'The component\'s structure changed since the editor read it: reload the editor.' }] }], [400, { ok: false, errors: invalid }]);
    setupStores(preset, server, { structure: structureBoot() });
    const structure = useStructureStore();
    structure.add('text');

    expect(await structure.apply()).toEqual({ kind: 'conflict', message: 'The component\'s structure changed since the editor read it: reload the editor.' });
    expect(await structure.apply()).toEqual({ kind: 'error', errors: invalid });
  });

  it('waits for the preset to be saved: Apply sends nothing while Look changes are unsaved', async () => {
    const server = fakeServer();
    const { editor } = setupStores(preset, server, { structure: structureBoot() });
    const structure = useStructureStore();
    structure.add('text');
    editor.execute(setMeta('name', 'Split 2'));

    expect(structure.blockedBy).toBe('unsaved');
    expect(await structure.apply()).toEqual({ kind: 'blocked', reason: 'unsaved' });
    expect(server.requests).toEqual([]);
  });

  it('coalesces consecutive rename edits within 400 ms and splits after undo or a pause', () => {
    const now = vi.spyOn(Date, 'now');
    try {
      now.mockReturnValue(1000);
      setupStores(preset, fakeServer(), { structure: structureBoot() });
      const structure = useStructureStore();
      structure.select('planName');
      structure.rename('P');
      now.mockReturnValue(1100);
      structure.rename('Pl');
      now.mockReturnValue(1200);
      structure.rename('Plan');

      now.mockReturnValue(1700);
      structure.rename('Plan A');

      expect(structure.undo()).toBe(true);
      expect(structure.undo()).toBe(true);
      expect(structure.canUndo).toBe(false);

      now.mockReturnValue(1750);
      structure.rename('Plan B');
      expect(structure.canUndo).toBe(true);
      expect(structure.undo()).toBe(true);
      expect(structure.canUndo).toBe(false);
    } finally {
      now.mockRestore();
    }
  });
});
