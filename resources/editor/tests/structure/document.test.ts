/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { add, count, duplicate, find, idFor, indent, isLabel, move, outdent, remove, setLabel, setPreview, setTag } from '../../src/structure/document';
import type { StructureDocument, StructureElement } from '../../src/types/structure';
import { document, rules } from './support';

// The editor's operations on a structure draft (docs/specs/STRUCTURE-MODE.md §4.6): each returns the new document and the
// element to select, or null where the server's rules refuse it, so the UI disables what it cannot do.

const ids = (element: StructureElement): string[] => [element.id, ...(element.item !== undefined ? ids(element.item) : []), ...(element.children ?? []).flatMap(ids)];
const childIds = (doc: StructureDocument, id: string): string[] => {
  const found = find(doc.root, id);
  return (found?.element.children ?? []).map((child) => child.id);
};

describe('idFor', () => {
  it('makes one camelCase word of a label, as the server does', () => {
    expect(idFor('Plan name', [], rules)).toBe('planName');
    expect(idFor('Préstamo único', [], rules)).toBe('prestamoUnico');
    expect(idFor('API key', [], rules)).toBe('apiKey');
    expect(idFor('2 columns', [], rules)).toBe('element2Columns');
    expect(idFor('!!', [], rules)).toBe('element');
  });

  it('renames a handle Craft reserves as the importer does, else adds Field', () => {
    expect(idFor('Title', [], rules)).toBe('headline');
    expect(idFor('Name', [], rules)).toBe('nameField');
  });

  it('numbers an id another element takes, whatever its case', () => {
    expect(idFor('Plan name', ['planName'], rules)).toBe('planName2');
    expect(idFor('Plan name', ['PLANNAME', 'planName2'], rules)).toBe('planName3');
  });

  // The server's own answers (tests/Structure/StructureDocumentTest.php holds StructureDocument::id() to the same file).
  const shared = JSON.parse(readFileSync(resolve(__dirname, '../../../../tests/fixtures/structure/ids.json'), 'utf8')) as { maxId: number; reserved: string[]; renames: Record<string, string>; cases: Array<{ label: string; taken: string[]; id: string }> };

  it.each(shared.cases)('makes $id of «$label», as StructureDocument::id() does', ({ label, taken, id }) => {
    expect(idFor(label, taken, { ...shared, limits: { id: shared.maxId } })).toBe(id);
  });
});

describe('isLabel', () => {
  it('takes the server\'s rule: 1 to 60 letters, digits, spaces or basic punctuation', () => {
    expect(isLabel('Plan name', rules)).toBe(true);
    expect(isLabel('Préstamo (único) – 2', rules)).toBe(false);
    expect(isLabel('Préstamo (único) - 2', rules)).toBe(true);
    expect(isLabel('', rules)).toBe(false);
    expect(isLabel(' Leading space', rules)).toBe(false);
    expect(isLabel('<b>', rules)).toBe(false);
    expect(isLabel('{{ x }}', rules)).toBe(false);
    expect(isLabel('a'.repeat(60), rules)).toBe(true);
    expect(isLabel('a'.repeat(61), rules)).toBe(false);
  });
});

describe('add', () => {
  it('adds inside the selected box, at its end, on the kind\'s starting tag and label, and selects it', () => {
    const edit = add(document(), 'plan', 'title', rules);

    expect(edit).not.toBeNull();
    expect(childIds(edit!.document, 'plan')).toEqual(['planName', 'planButton', 'headline2']);
    expect(find(edit!.document.root, edit!.select)?.element).toEqual({ id: 'headline2', kind: 'title', tag: 'h2', label: 'Title' });
  });

  it('adds after the selected content element, in its box', () => {
    const edit = add(document(), 'headline', 'image', rules);

    expect(childIds(edit!.document, 'root')).toEqual(['headline', 'imageOrVideo', 'plans']);
    expect(find(edit!.document.root, 'imageOrVideo')?.element).toEqual({ id: 'imageOrVideo', kind: 'image', label: 'Image or video' });
  });

  it('adds into the root with nothing selected', () => {
    expect(childIds(add(document(), null, 'box', rules)!.document, 'root')).toEqual(['headline', 'plans', 'box']);
  });

  it('adds a list with its item box and the default preview', () => {
    const edit = add(document(), null, 'list', rules);

    expect(find(edit!.document.root, 'list')?.element).toEqual({ id: 'list', kind: 'list', label: 'List', preview: 3, item: { id: 'item', kind: 'box', tag: 'div', label: 'Item', children: [] } });
  });

  it('refuses a list inside a list\'s item', () => {
    expect(add(document(), 'plan', 'list', rules)).toBeNull();
    expect(add(document(), 'planName', 'list', rules)).toBeNull();
  });

  it('refuses past the element limit or the depth limit', () => {
    const small = { ...rules, limits: { ...rules.limits, elements: count(document().root) } };
    const shallow = { ...rules, limits: { ...rules.limits, depth: 4 } };
    const inPlan = add(document(), 'plan', 'box', shallow);

    expect(add(document(), null, 'text', small)).toBeNull();
    expect(add(document(), 'plan', 'text', shallow)).not.toBeNull();
    expect(inPlan).not.toBeNull();
    expect(add(inPlan!.document, inPlan!.select, 'text', shallow)).toBeNull();
    expect(add(document(), null, 'list', { ...rules, limits: { ...rules.limits, depth: 2 } })).toBeNull();
  });

  it('leaves the document it was given as it was', () => {
    const doc = document();
    const before = JSON.stringify(doc);
    add(doc, null, 'text', rules);

    expect(JSON.stringify(doc)).toBe(before);
  });
});

describe('move', () => {
  it('moves an element up and down among its siblings', () => {
    expect(childIds(move(document(), 'plans', -1)!.document, 'root')).toEqual(['plans', 'headline']);
    expect(childIds(move(document(), 'headline', 1)!.document, 'root')).toEqual(['plans', 'headline']);
    expect(move(document(), 'headline', 1)?.select).toBe('headline');
  });

  it('refuses at the ends, for the root and for a list\'s item', () => {
    expect(move(document(), 'headline', -1)).toBeNull();
    expect(move(document(), 'plans', 1)).toBeNull();
    expect(move(document(), 'root', 1)).toBeNull();
    expect(move(document(), 'plan', 1)).toBeNull();
  });
});

describe('indent and outdent', () => {
  it('indents into the box before it, at its end', () => {
    const withBox = add(document(), 'headline', 'box', rules)!.document;
    const moved = move(withBox, 'box', -1)!.document;
    const edit = indent(moved, 'headline');

    expect(childIds(edit!.document, 'root')).toEqual(['box', 'plans']);
    expect(childIds(edit!.document, 'box')).toEqual(['headline']);
    expect(edit!.select).toBe('headline');
  });

  it('refuses to indent the first child or into something that is no box', () => {
    expect(indent(document(), 'headline')).toBeNull();
    expect(indent(document(), 'plans')).toBeNull();
  });

  it('refuses to indent past the depth limit', () => {
    const withBox = move(add(document(), 'headline', 'box', rules)!.document, 'box', -1)!.document;

    expect(indent(withBox, 'headline', { ...rules.limits, depth: 2 })).toBeNull();
  });

  it('outdents after its box, and out of a list\'s item after the list', () => {
    const nested = indent(move(add(document(), 'headline', 'box', rules)!.document, 'box', -1)!.document, 'headline')!.document;

    expect(childIds(outdent(nested, 'headline')!.document, 'root')).toEqual(['box', 'headline', 'plans']);
    expect(childIds(outdent(document(), 'planButton')!.document, 'root')).toEqual(['headline', 'plans', 'planButton']);
    expect(childIds(outdent(document(), 'planButton')!.document, 'plan')).toEqual(['planName']);
  });

  it('refuses to outdent what the root holds, the root and a list\'s item', () => {
    expect(outdent(document(), 'headline')).toBeNull();
    expect(outdent(document(), 'root')).toBeNull();
    expect(outdent(document(), 'plan')).toBeNull();
  });
});

describe('duplicate', () => {
  it('copies an element after it with new ids for it and all it holds, and selects the copy', () => {
    const edit = duplicate(document(), 'plans', rules);

    expect(childIds(edit!.document, 'root')).toEqual(['headline', 'plans', 'plans2']);
    expect(ids(find(edit!.document.root, 'plans2')!.element)).toEqual(['plans2', 'plan2', 'planName2', 'planButton2']);
    expect(edit!.select).toBe('plans2');
  });

  it('cuts a long copy\'s id so its number fits', () => {
    const long = { ...document(), root: { ...document().root, children: [{ id: 'aVeryLongElementNameThat', kind: 'text' as const, tag: 'p', label: 'Long' }] } };

    expect(duplicate(long, 'aVeryLongElementNameThat', rules)?.select).toBe('aVeryLongElementNameTha2');
  });

  it('refuses the root, a list\'s item and a copy past the element limit', () => {
    expect(duplicate(document(), 'root', rules)).toBeNull();
    expect(duplicate(document(), 'plan', rules)).toBeNull();
    expect(duplicate(document(), 'plans', { ...rules, limits: { ...rules.limits, elements: count(document().root) + 3 } })).toBeNull();
  });
});

describe('remove', () => {
  it('removes an element and selects its next sibling, else the one before, else its box', () => {
    expect(remove(document(), 'headline')).toEqual({ document: expect.anything(), select: 'plans' });
    expect(remove(document(), 'plans')?.select).toBe('headline');
    expect(remove(remove(document(), 'planName')!.document, 'planButton')?.select).toBe('plan');
    expect(childIds(remove(document(), 'plans')!.document, 'root')).toEqual(['headline']);
  });

  it('refuses the root and a list\'s item', () => {
    expect(remove(document(), 'root')).toBeNull();
    expect(remove(document(), 'plan')).toBeNull();
  });
});

describe('setLabel, setTag and setPreview', () => {
  it('renames an element; one added since the last Apply takes the new label\'s id too', () => {
    const added = add(document(), null, 'text', rules)!.document;
    const renamed = setLabel(added, 'text', 'Price note', ['root', 'headline', 'plans', 'plan', 'planName', 'planButton'], rules);

    expect(find(renamed!.document.root, 'priceNote')?.element.label).toBe('Price note');
    expect(renamed!.select).toBe('priceNote');
  });

  it('keeps an applied element\'s id, so its content stays', () => {
    const renamed = setLabel(document(), 'planName', 'Plan title', ['planName'], rules);

    expect(find(renamed!.document.root, 'planName')?.element.label).toBe('Plan title');
  });

  it('refuses a label the server would refuse', () => {
    expect(setLabel(document(), 'planName', '<b>Name</b>', [], rules)).toBeNull();
  });

  it('sets a tag the kind takes and a list\'s preview count within the limits', () => {
    expect(find(setTag(document(), 'headline', 'h3', rules)!.document.root, 'headline')?.element.tag).toBe('h3');
    expect(setTag(document(), 'headline', 'div', rules)).toBeNull();
    expect(setTag(document(), 'planButton', 'p', rules)).toBeNull();
    expect(find(setPreview(document(), 'plans', 5, rules)!.document.root, 'plans')?.element.preview).toBe(5);
    expect(setPreview(document(), 'plans', 9, rules)).toBeNull();
    expect(setPreview(document(), 'plans', 2.5, rules)).toBeNull();
    expect(setPreview(document(), 'headline', 2, rules)).toBeNull();
  });
});
