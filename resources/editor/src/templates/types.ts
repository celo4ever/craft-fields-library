/**
 * The page templates' shapes (docs/specs/PAGE-TEMPLATES.md §4.1, §4.3), as the API and the Templates pages' boot data send
 * them.
 */

/** A block of a Section: a component on one of its presets, in its slot. */
export interface TemplateModule {
  readonly id: string;
  readonly component: string;
  readonly preset: string;
}

/** A Section of a template: on a Section preset, holding its blocks, in its slot. */
export interface TemplateSection {
  readonly id: string;
  readonly preset: string;
  readonly modules: ReadonlyArray<TemplateModule>;
}

/** A template as the page edits it: uid null until it is first saved. */
export interface TemplateDraft {
  readonly uid: string | null;
  readonly handle: string;
  readonly name: string;
  readonly sections: ReadonlyArray<TemplateSection>;
}

/** A stored template (Template::toArray()). */
export interface StoredTemplate extends TemplateDraft {
  readonly uid: string;
  readonly sortOrder: number;
  readonly version: string;
}

/** A component a template composes from, with the preset a new block of it starts on. */
export interface ComponentChoice {
  readonly handle: string;
  readonly name: string;
  readonly icon: string;
  readonly defaultPreset: string | null;
}

/** A preset to choose for a Section or a block. */
export interface PresetChoice {
  readonly uid: string;
  readonly handle: string;
  readonly name: string;
}

/** The Templates pages' boot data (TemplatesController::boot()). */
export interface TemplatesBoot {
  readonly page: 'list' | 'edit';
  readonly canEdit: boolean;
  /** presets: the preset editor's base, '<component>/<uid>' after it (an imported component's redirects to its section, its query kept). */
  readonly urls: { readonly api: string; readonly preview: string; readonly templates: string; readonly presets: string };
  readonly csrfTokenName: string;
  readonly csrfToken: string;
  readonly templates: ReadonlyArray<StoredTemplate>;
  readonly template: StoredTemplate | null;
  readonly components: { readonly section: ComponentChoice | null; readonly modules: ReadonlyArray<ComponentChoice> };
  /** New page from template: whether the person links pages, and the sections a page can go in (the template's page only). */
  readonly pages?: { readonly canLink: boolean; readonly sections: ReadonlyArray<{ readonly id: number; readonly name: string }> };
  /** The pages that follow the template (its page only), which its Section and block changes reach. */
  readonly linked?: ReadonlyArray<{ readonly title: string; readonly cpEditUrl: string | null }>;
  /** How many pages follow the template; `linked` lists the first of them. */
  readonly linkedTotal?: number;
}
