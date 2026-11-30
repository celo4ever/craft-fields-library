import type { StructureBoot, StructureDocument, StructureRules } from '../../src/types/structure';

/** The rules the editor page's boot gives (StructureBoot::of()), with a short reserved list. */
export const rules: StructureRules = {
  palette: {
    box: { label: 'Box', tags: ['div', 'section', 'article', 'header', 'footer', 'aside'] },
    title: { label: 'Title', tags: ['h2', 'h1', 'h3', 'h4', 'h5', 'h6', 'p'] },
    text: { label: 'Text', tags: ['p', 'span'] },
    longText: { label: 'Long text', tags: ['p'] },
    richText: { label: 'Rich text', tags: ['div'] },
    inlineText: { label: 'Inline text', tags: ['p', 'span'] },
    image: { label: 'Image or video', tags: [] },
    button: { label: 'Link or button', tags: [] },
    list: { label: 'List', tags: [] },
  },
  reserved: ['id', 'link', 'name', 'slug', 'status', 'title', 'uid', 'url'],
  renames: { title: 'headline', link: 'linkField', url: 'urlField', type: 'kind', status: 'state', slug: 'slugText' },
  limits: { elements: 120, depth: 8, label: 60, previewMin: 1, previewMax: 8, labelPattern: "^[\\p{L}\\p{N}][\\p{L}\\p{N} .,:;!?'’()&/+-]*$", handle: 32, id: 24 },
};

/**
 * @pre none.
 * @post Returns a fresh copy of the list fixture (tests/fixtures/structure/list): a title and a list of plans, each a
 *       name and a button.
 */
export function document(): StructureDocument {
  return {
    schema: 'fields-library-structure@1',
    handle: 'pricing-cards',
    name: 'Pricing cards',
    engine: 'modules',
    root: {
      id: 'root',
      kind: 'box',
      tag: 'div',
      label: 'Section',
      children: [
        { id: 'headline', kind: 'title', tag: 'h2', label: 'Title' },
        {
          id: 'plans',
          kind: 'list',
          label: 'Plans',
          preview: 3,
          item: {
            id: 'plan',
            kind: 'box',
            tag: 'article',
            label: 'Plan',
            children: [
              { id: 'planName', kind: 'text', tag: 'p', label: 'Plan name' },
              { id: 'planButton', kind: 'button', label: 'Button' },
            ],
          },
        },
      ],
    },
    retired: [],
  };
}

/**
 * @pre none.
 * @post Returns the editor page boot's structure for document().
 */
export function structureBoot(): StructureBoot {
  return { ...rules, document: document(), hash: 'hash-1', migrationsUrl: 'https://cp.test/admin/utilities/migrations' };
}
