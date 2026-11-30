import type { StructureDocument, StructureElement, StructureKind, StructureLimits, StructureRules } from '../types/structure';

/**
 * Structure mode's operations on a draft (docs/specs/STRUCTURE-MODE.md §4.6). Each takes a document and returns a new one
 * with the element to select, or null where the server's rules refuse the change (a list in a list, the root moved,
 * past a limit), so the UI disables what it cannot do. The rules come from the boot; the server validates every draft
 * again on preview and apply.
 */

/** A change: the new document and the element to select. */
export interface StructureEdit {
  readonly document: StructureDocument;
  readonly select: string;
}

/** Where an element is: its parent (a box, or the list whose item it is), its place among a box's children, its depth. */
export interface Located {
  readonly element: StructureElement;
  readonly parent: StructureElement | null;
  /** Its index in parent.children; -1 for the root and a list's item. */
  readonly index: number;
  /** 1 for the root. */
  readonly depth: number;
  /** Whether a list's item holds it (the item itself included). */
  readonly inList: boolean;
}

// The Latin letters Unicode does not decompose, as Craft's toAscii() writes them.
const LETTERS: Readonly<Record<string, string>> = { ß: 'ss', æ: 'ae', Æ: 'Ae', ø: 'o', Ø: 'O', œ: 'oe', Œ: 'Oe', ł: 'l', Ł: 'L', đ: 'd', Đ: 'D', ð: 'd', Ð: 'D', þ: 'th', Þ: 'Th' };

type Mutable = { -readonly [K in keyof StructureElement]: StructureElement[K] } & { children?: Mutable[]; item?: Mutable };

/**
 * @pre none.
 * @post Returns where element id is under root, or null when no element has it.
 */
export function find(root: StructureElement, id: string): Located | null {
  const visit = (element: StructureElement, parent: StructureElement | null, index: number, depth: number, inList: boolean): Located | null => {
    if (element.id === id) {
      return { element, parent, index, depth, inList };
    }
    if (element.item !== undefined) {
      const found = visit(element.item, element, -1, depth + 1, true);
      if (found !== null) {
        return found;
      }
    }
    for (const [i, child] of (element.children ?? []).entries()) {
      const found = visit(child, element, i, depth + 1, inList);
      if (found !== null) {
        return found;
      }
    }
    return null;
  };
  return visit(root, null, -1, 1, false);
}

/**
 * @pre none.
 * @post Returns how many elements element is, itself and all it holds.
 */
export function count(element: StructureElement): number {
  return 1 + (element.item !== undefined ? count(element.item) : 0) + (element.children ?? []).reduce((sum, child) => sum + count(child), 0);
}

/**
 * @pre none.
 * @post Returns every id under element, itself first.
 */
export function idsOf(element: StructureElement): string[] {
  return [element.id, ...(element.item !== undefined ? idsOf(element.item) : []), ...(element.children ?? []).flatMap(idsOf)];
}

/**
 * @pre none.
 * @post Returns how many levels element spans: 1 for an element that holds nothing.
 */
function height(element: StructureElement): number {
  return 1 + Math.max(0, ...[...(element.item !== undefined ? [element.item] : []), ...(element.children ?? [])].map(height));
}

/**
 * @pre none.
 * @post Returns whether element holds a list, itself included.
 */
function holdsList(element: StructureElement): boolean {
  return element.kind === 'list' || (element.children ?? []).some(holdsList);
}

/**
 * @pre none.
 * @post Returns a new element id from label, as `StructureDocument::id()` makes one (tests/fixtures/structure/ids.json
 *       holds both to the same cases): its words in plain Latin letters as one
 *       camelCase word, 'element' first when it would start with a digit or be empty, cut to limits.id; an id Craft
 *       reserves renamed as the importer renames it, else with 'Field' after it, cut to fit; then the next free number
 *       when taken holds it, whatever its case, the id cut so the number fits.
 */
export function idFor(label: string, taken: ReadonlyArray<string>, rules: Pick<StructureRules, 'reserved' | 'renames'> & { readonly limits: Pick<StructureLimits, 'id'> }): string {
  const ascii = label.normalize('NFKD').replace(/[\u0300-\u036f]/g, '').replace(/[\u00df\u00c6\u00e6\u00d8\u00f8\u0152\u0153\u0141\u0142\u0110\u0111\u00d0\u00f0\u00de\u00fe]/g, (letter) => LETTERS[letter] ?? letter);
  const words = ascii.split(/[^A-Za-z0-9]+/).filter((word) => word !== '');
  let id = words.map((word, i) => (i === 0 ? word.toLowerCase() : word.charAt(0).toUpperCase() + word.slice(1).toLowerCase())).join('');
  if (id === '' || /^[0-9]/.test(id)) {
    id = `element${id.charAt(0).toUpperCase()}${id.slice(1)}`;
  }
  const max = rules.limits.id;
  id = id.slice(0, max);
  id = rules.renames[id] ?? (rules.reserved.includes(id.toLowerCase()) ? `${id.slice(0, max - 5)}Field` : id);
  const lower = new Set(taken.map((t) => t.toLowerCase()));
  let numbered = id;
  for (let n = 2; lower.has(numbered.toLowerCase()); n++) {
    numbered = `${id.slice(0, max - String(n).length)}${n}`;
  }
  return numbered;
}

/**
 * @pre none.
 * @post Returns whether label is a name the server takes: 1 to limits.label characters of its rule.
 */
export function isLabel(label: string, rules: Pick<StructureRules, 'limits'>): boolean {
  return [...label].length <= rules.limits.label && new RegExp(rules.limits.labelPattern, 'u').test(label);
}

/**
 * @pre none.
 * @post Returns a deep, writable copy of document.
 */
function clone(document: StructureDocument): StructureDocument & { root: Mutable } {
  return JSON.parse(JSON.stringify(document)) as StructureDocument & { root: Mutable };
}

/**
 * @pre id is under root.
 * @post Returns the writable element id under root.
 */
function writable(root: Mutable, id: string): Mutable {
  return find(root, id)!.element as Mutable;
}

/**
 * @pre none.
 * @post Returns a new element of kind on its starting label and tag, its ids free of taken (a list with its item box).
 */
function newElement(kind: StructureKind, taken: string[], rules: StructureRules): Mutable {
  const label = rules.palette[kind].label;
  const id = idFor(label, taken, rules);
  taken.push(id);
  const tag = rules.palette[kind].tags[0];
  const element: Mutable = { id, kind, ...(tag !== undefined ? { tag } : {}), label };
  if (kind === 'box') {
    element.children = [];
  }
  if (kind === 'list') {
    element.preview = 3;
    element.item = newElement('box', taken, { ...rules, palette: { ...rules.palette, box: { label: 'Item', tags: rules.palette.box.tags } } });
  }
  return element;
}

/**
 * @pre none.
 * @post Returns document with a new element of kind inside the selected box (at its end), else after the selected
 *       element, else at the end of the root, selected; null for a list inside a list's item, or past the element or
 *       depth limit.
 */
export function add(document: StructureDocument, selected: string | null, kind: StructureKind, rules: StructureRules): StructureEdit | null {
  const at = find(document.root, selected ?? document.root.id) ?? find(document.root, document.root.id)!;
  const into = at.element.kind === 'box';
  const container = into ? at : find(document.root, at.parent!.id)!;
  const draft = clone(document);
  const element = newElement(kind, idsOf(document.root), rules);
  if ((kind === 'list' && container.inList) || count(document.root) + count(element) > rules.limits.elements || container.depth + height(element) > rules.limits.depth) {
    return null;
  }
  const children = writable(draft.root, container.element.id).children!;
  children.splice(into ? children.length : at.index + 1, 0, element);
  return { document: draft, select: element.id };
}

/**
 * @pre none.
 * @post Returns document with element id moved one place up (-1) or down (1) among its box's children; null for the
 *       root, a list's item, or at the end it moves past.
 */
export function move(document: StructureDocument, id: string, direction: -1 | 1): StructureEdit | null {
  const at = find(document.root, id);
  if (at === null || at.index < 0) {
    return null;
  }
  const target = at.index + direction;
  if (target < 0 || target >= at.parent!.children!.length) {
    return null;
  }
  const draft = clone(document);
  const children = writable(draft.root, at.parent!.id).children!;
  [children[at.index], children[target]] = [children[target]!, children[at.index]!];
  return { document: draft, select: id };
}

/**
 * @pre none.
 * @post Returns document with element id moved to the end of the box before it; null when it has none (the first
 *       child, the root, a list's item, the element before is no box) or past the depth limit.
 */
export function indent(document: StructureDocument, id: string, limits: Pick<StructureLimits, 'depth'> = { depth: Infinity }): StructureEdit | null {
  const at = find(document.root, id);
  const before = at !== null && at.index > 0 ? at.parent!.children![at.index - 1]! : null;
  if (at === null || before === null || before.kind !== 'box' || at.depth + height(at.element) > limits.depth) {
    return null;
  }
  const draft = clone(document);
  const element = writable(draft.root, at.parent!.id).children!.splice(at.index, 1)[0]!;
  writable(draft.root, before.id).children!.push(element);
  return { document: draft, select: id };
}

/**
 * @pre none.
 * @post Returns document with element id moved out of its box, right after it; out of a list's item, right after the
 *       list; null for the root, what the root holds and a list's item.
 */
export function outdent(document: StructureDocument, id: string): StructureEdit | null {
  const at = find(document.root, id);
  if (at === null || at.index < 0 || at.parent!.id === document.root.id) {
    return null;
  }
  const box = find(document.root, at.parent!.id)!;
  const after = box.index < 0 ? find(document.root, box.parent!.id)! : box;
  const draft = clone(document);
  const element = writable(draft.root, box.element.id).children!.splice(at.index, 1)[0]!;
  writable(draft.root, after.parent!.id).children!.splice(after.index + 1, 0, element);
  return { document: draft, select: id };
}

/**
 * @pre none.
 * @post Returns document with a copy of element id right after it, selected: the copy and all it holds on new ids,
 *       each its original's numbered (planName → planName2); null for the root, a list's item, or past the element
 *       limit.
 */
export function duplicate(document: StructureDocument, id: string, rules: StructureRules): StructureEdit | null {
  const at = find(document.root, id);
  if (at === null || at.index < 0 || count(document.root) + count(at.element) > rules.limits.elements) {
    return null;
  }
  const taken = new Set(idsOf(document.root).map((t) => t.toLowerCase()));
  const renumber = (element: Mutable): Mutable => {
    // A copy is numbered after its original's id, which is already one the server takes.
    const base = element.id.replace(/[0-9]+$/, '');
    const numbered = (n: number): string => `${base.slice(0, rules.limits.id - String(n).length)}${n}`;
    let copyId = numbered(2);
    for (let n = 3; taken.has(copyId.toLowerCase()); n++) {
      copyId = numbered(n);
    }
    taken.add(copyId.toLowerCase());
    const copy: Mutable = { ...element, id: copyId };
    if (element.item !== undefined) {
      copy.item = renumber(element.item);
    }
    if (element.children !== undefined) {
      copy.children = element.children.map(renumber);
    }
    return copy;
  };
  const draft = clone(document);
  const copy = renumber(JSON.parse(JSON.stringify(at.element)) as Mutable);
  writable(draft.root, at.parent!.id).children!.splice(at.index + 1, 0, copy);
  return { document: draft, select: copy.id };
}

/**
 * @pre none.
 * @post Returns document without element id, its next sibling selected, else the one before, else its box; null for
 *       the root and a list's item.
 */
export function remove(document: StructureDocument, id: string): StructureEdit | null {
  const at = find(document.root, id);
  if (at === null || at.index < 0) {
    return null;
  }
  const siblings = at.parent!.children!;
  const select = siblings[at.index + 1]?.id ?? siblings[at.index - 1]?.id ?? at.parent!.id;
  const draft = clone(document);
  writable(draft.root, at.parent!.id).children!.splice(at.index, 1);
  return { document: draft, select };
}

/**
 * @pre applied are the ids of the document as last applied.
 * @post Returns document with element id named label; an element added since the last Apply (its id not in applied,
 *       the root aside) takes label's id too, so its field is named after it, while an applied one keeps its id and
 *       its content; null for a label the server refuses.
 */
export function setLabel(document: StructureDocument, id: string, label: string, applied: ReadonlyArray<string>, rules: StructureRules): StructureEdit | null {
  if (find(document.root, id) === null || !isLabel(label, rules)) {
    return null;
  }
  const draft = clone(document);
  const element = writable(draft.root, id);
  element.label = label;
  if (id !== document.root.id && !applied.includes(id)) {
    element.id = idFor(label, idsOf(document.root).filter((other) => other !== id), rules);
  }
  return { document: draft, select: element.id };
}

/**
 * @pre none.
 * @post Returns document with element id on tag; null for a tag its kind does not take.
 */
export function setTag(document: StructureDocument, id: string, tag: string, rules: StructureRules): StructureEdit | null {
  const at = find(document.root, id);
  if (at === null || !rules.palette[at.element.kind].tags.includes(tag)) {
    return null;
  }
  const draft = clone(document);
  writable(draft.root, id).tag = tag;
  return { document: draft, select: id };
}

/**
 * @pre none.
 * @post Returns document with list id previewing preview items; null for no list or a count outside the limits.
 */
export function setPreview(document: StructureDocument, id: string, preview: number, rules: StructureRules): StructureEdit | null {
  const at = find(document.root, id);
  if (at === null || at.element.kind !== 'list' || !Number.isInteger(preview) || preview < rules.limits.previewMin || preview > rules.limits.previewMax) {
    return null;
  }
  const draft = clone(document);
  writable(draft.root, id).preview = preview;
  return { document: draft, select: id };
}
