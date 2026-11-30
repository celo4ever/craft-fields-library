/**
 * A template draft's edits (docs/specs/PAGE-TEMPLATES.md §4.3), pure: each returns the new draft, or null when it changes
 * nothing (a move past an end, an index that is not there), so the store records only real steps. Sections and blocks
 * keep their slot ids; a new one gets a fresh uuid.
 */
import type { TemplateDraft, TemplateModule, TemplateSection } from './types';

/** Makes a slot id. */
export type IdFactory = () => string;

/**
 * @pre none.
 * @post Returns a fresh uuid.
 */
export const newId: IdFactory = () => crypto.randomUUID();

/**
 * @pre none.
 * @post Returns draft with sections in their place.
 */
function withSections(draft: TemplateDraft, sections: ReadonlyArray<TemplateSection>): TemplateDraft {
  return { ...draft, sections };
}

/**
 * @pre none.
 * @post Returns list with the item at from moved by delta places; null when from is not an index or the move leaves
 *       the list.
 */
function moved<T>(list: ReadonlyArray<T>, from: number, delta: number): T[] | null {
  const to = from + delta;
  if (from < 0 || from >= list.length || to < 0 || to >= list.length || delta === 0) {
    return null;
  }
  const next = [...list];
  const [item] = next.splice(from, 1);
  next.splice(to, 0, item as T);
  return next;
}

/**
 * @pre none.
 * @post Returns draft with the Section at index changed by change; null when there is none at index or change returns
 *       null.
 */
function changeSection(draft: TemplateDraft, index: number, change: (section: TemplateSection) => TemplateSection | null): TemplateDraft | null {
  const section = draft.sections[index];
  const next = section === undefined ? null : change(section);
  return next === null ? null : withSections(draft, draft.sections.map((s, i) => (i === index ? next : s)));
}

/**
 * @pre preset is a Section preset's uid.
 * @post Returns draft with a new empty Section on preset at its end.
 */
export function addSection(draft: TemplateDraft, preset: string, id: IdFactory = newId): TemplateDraft {
  return withSections(draft, [...draft.sections, { id: id(), preset, modules: [] }]);
}

/**
 * @pre none.
 * @post Returns draft without the Section at index; null when there is none.
 */
export function removeSection(draft: TemplateDraft, index: number): TemplateDraft | null {
  return index < 0 || index >= draft.sections.length ? null : withSections(draft, draft.sections.filter((_, i) => i !== index));
}

/**
 * @pre none.
 * @post Returns draft with the Section at index moved by delta places (-1 up, 1 down); null past an end.
 */
export function moveSection(draft: TemplateDraft, index: number, delta: number): TemplateDraft | null {
  const sections = moved(draft.sections, index, delta);
  return sections === null ? null : withSections(draft, sections);
}

/**
 * @pre preset is a Section preset's uid.
 * @post Returns draft with the Section at index on preset; null when there is none or it already is.
 */
export function setSectionPreset(draft: TemplateDraft, index: number, preset: string): TemplateDraft | null {
  return changeSection(draft, index, (section) => (section.preset === preset ? null : { ...section, preset }));
}

/**
 * @pre preset is a preset of component.
 * @post Returns draft with a new block of component on preset at the end of the Section at index; null when there is
 *       none.
 */
export function addModule(draft: TemplateDraft, index: number, component: string, preset: string, id: IdFactory = newId): TemplateDraft | null {
  return changeSection(draft, index, (section) => ({ ...section, modules: [...section.modules, { id: id(), component, preset }] }));
}

/**
 * @pre none.
 * @post Returns draft without block m of the Section at index; null when there is none.
 */
export function removeModule(draft: TemplateDraft, index: number, m: number): TemplateDraft | null {
  return changeSection(draft, index, (section) => (m < 0 || m >= section.modules.length ? null : { ...section, modules: section.modules.filter((_, j) => j !== m) }));
}

/**
 * @pre none.
 * @post Returns draft with block m of the Section at index moved by delta places within it; null past an end.
 */
export function moveModule(draft: TemplateDraft, index: number, m: number, delta: number): TemplateDraft | null {
  return changeSection(draft, index, (section) => {
    const modules = moved<TemplateModule>(section.modules, m, delta);
    return modules === null ? null : { ...section, modules };
  });
}

/**
 * @pre preset is a preset of the block's component.
 * @post Returns draft with block m of the Section at index on preset; null when there is none or it already is.
 */
export function setModulePreset(draft: TemplateDraft, index: number, m: number, preset: string): TemplateDraft | null {
  return changeSection(draft, index, (section) => {
    const module = section.modules[m];
    return module === undefined || module.preset === preset ? null : { ...section, modules: section.modules.map((b, j) => (j === m ? { ...b, preset } : b)) };
  });
}

/**
 * @pre none.
 * @post Returns draft named name with handle handle; null when neither changes.
 */
export function rename(draft: TemplateDraft, name: string, handle: string): TemplateDraft | null {
  return draft.name === name && draft.handle === handle ? null : { ...draft, name, handle };
}

/**
 * @pre none.
 * @post Returns how many Sections and blocks draft holds.
 */
export function counts(draft: TemplateDraft): { readonly sections: number; readonly modules: number } {
  return { sections: draft.sections.length, modules: draft.sections.reduce((n, section) => n + section.modules.length, 0) };
}

/**
 * @pre none.
 * @post Returns the body a save or a preview sends: the draft's uid (when stored), handle, name and sections.
 */
export function body(draft: TemplateDraft): Record<string, unknown> {
  return { ...(draft.uid !== null ? { uid: draft.uid } : {}), handle: draft.handle, name: draft.name, sections: draft.sections };
}
