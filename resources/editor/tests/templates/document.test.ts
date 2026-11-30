import { describe, expect, it } from 'vitest';
import { addModule, addSection, body, counts, moveModule, moveSection, removeModule, removeSection, rename, setModulePreset, setSectionPreset } from '../../src/templates/document';
import type { TemplateDraft } from '../../src/templates/types';

// A template draft's edits (docs/specs/PAGE-TEMPLATES.md §4.3): each a new draft, or null when it changes nothing.

/**
 * @pre none.
 * @post Returns an id factory giving 'id-1', 'id-2'… in order.
 */
function ids(): () => string {
  let n = 0;
  return () => `id-${++n}`;
}

const draft: TemplateDraft = {
  uid: null,
  handle: 'home',
  name: 'Home',
  sections: [
    { id: 's1', preset: 'band', modules: [{ id: 'm1', component: 'hero', preset: 'split' }, { id: 'm2', component: 'cta', preset: 'banner' }] },
    { id: 's2', preset: 'plain', modules: [] },
  ],
};

describe('template draft edits', () => {
  it('adds a Section at the end and a block at the end of its Section, each with a fresh id', () => {
    const next = ids();
    const withSection = addSection(draft, 'plain', next);
    const withBlock = addModule(withSection, 2, 'feature', 'grid', next);
    expect(withSection.sections.map((s) => s.id)).toEqual(['s1', 's2', 'id-1']);
    expect(withBlock?.sections[2]?.modules).toEqual([{ id: 'id-2', component: 'feature', preset: 'grid' }]);
    expect(addModule(draft, 5, 'feature', 'grid', next)).toBeNull();
  });

  it('moves a Section or a block within its list, and changes nothing past an end', () => {
    expect(moveSection(draft, 1, -1)?.sections.map((s) => s.id)).toEqual(['s2', 's1']);
    expect(moveSection(draft, 0, -1)).toBeNull();
    expect(moveSection(draft, 1, 1)).toBeNull();
    expect(moveModule(draft, 0, 0, 1)?.sections[0]?.modules.map((m) => m.id)).toEqual(['m2', 'm1']);
    expect(moveModule(draft, 0, 1, 1)).toBeNull();
    expect(moveModule(draft, 1, 0, 1)).toBeNull();
  });

  it('removes a Section with its blocks, or one block', () => {
    expect(removeSection(draft, 0)?.sections.map((s) => s.id)).toEqual(['s2']);
    expect(removeSection(draft, 2)).toBeNull();
    expect(removeModule(draft, 0, 0)?.sections[0]?.modules.map((m) => m.id)).toEqual(['m2']);
    expect(removeModule(draft, 1, 0)).toBeNull();
  });

  it('sets a Section\'s or a block\'s preset, and changes nothing when it already is', () => {
    expect(setSectionPreset(draft, 1, 'band')?.sections[1]?.preset).toBe('band');
    expect(setSectionPreset(draft, 1, 'plain')).toBeNull();
    expect(setModulePreset(draft, 0, 1, 'card')?.sections[0]?.modules[1]?.preset).toBe('card');
    expect(setModulePreset(draft, 0, 1, 'banner')).toBeNull();
    expect(setModulePreset(draft, 0, 4, 'card')).toBeNull();
  });

  it('renames, counts, and gives the body a save sends', () => {
    expect(rename(draft, 'Landing', 'landing')).toMatchObject({ name: 'Landing', handle: 'landing' });
    expect(rename(draft, 'Home', 'home')).toBeNull();
    expect(counts(draft)).toEqual({ sections: 2, modules: 2 });
    expect(body(draft)).toEqual({ handle: 'home', name: 'Home', sections: draft.sections });
    expect(body({ ...draft, uid: 'u1' })).toMatchObject({ uid: 'u1' });
  });

  it('never changes the draft it is given', () => {
    const before = JSON.stringify(draft);
    addSection(draft, 'plain', ids());
    moveModule(draft, 0, 0, 1);
    removeSection(draft, 0);
    expect(JSON.stringify(draft)).toBe(before);
  });
});
