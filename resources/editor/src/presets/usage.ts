/**
 * Pure wording of a preset's users (API5, owner decision §0.1.4): who chose the preset, and who relies on
 * it because it is its component's default (content values with no preset of their own, and presets whose
 * elements have no style picked). The delete dialog, the usage list and the default toggle's notice read
 * these, so the three name the users the same way.
 */
import type { ContentUsage, Usage } from '../types/api';

/** How many users of each kind block a change: those that chose the preset, those that rely on it as the default. */
export interface UsageKinds {
  readonly direct: number;
  readonly relyingContent: number;
  readonly relyingPresets: number;
}

/**
 * @pre none.
 * @post Returns true when item renders the preset only because it is its component's default.
 */
export function reliesOnDefault(item: Pick<ContentUsage, 'via'>): boolean {
  return item.via === 'default';
}

/**
 * @pre none.
 * @post Returns the item's place, `<title> › <field label>`: the element (`Element <id>` when untitled, «A place you
 *       can’t view» when the current user may not view it) and the field's label in its layout (its handle when the
 *       label is missing).
 */
export function contentPlace(item: Pick<ContentUsage, 'title' | 'elementId' | 'hidden' | 'fieldName' | 'field'>): string {
  const place = item.hidden === true ? 'A place you can’t view' : (item.title ?? `Element ${item.elementId}`);
  return `${place} › ${item.fieldName !== undefined && item.fieldName !== '' ? item.fieldName : item.field}`;
}

/**
 * @pre none.
 * @post Returns the counts of usage's blocking users by kind; revisions never block, so they are not counted. A page
 *       template chose its presets, so it counts as direct.
 */
export function usageKinds(usage: Usage): UsageKinds {
  const content = usage.content.filter((item) => item.type !== 'revision');
  return {
    direct: content.filter((item) => !reliesOnDefault(item)).length + usage.presets.filter((item) => item.via !== 'default').length + (usage.templates ?? []).length,
    relyingContent: content.filter(reliesOnDefault).length,
    relyingPresets: usage.presets.filter((item) => item.via === 'default').length,
  };
}

/**
 * @pre usage blocks the delete of a preset of component (undefined when unknown).
 * @post Returns the delete dialog's refusal: change the users that chose it, make another preset the default
 *       for the users that rely on it, or both.
 */
export function deleteBlockedText(usage: Usage, component?: string): string {
  const kinds = usageKinds(usage);
  const kind = component === undefined ? '' : `${component} `;
  const relying = kinds.relyingContent + kinds.relyingPresets > 0;
  if (!relying) {
    return 'This preset is still in use, so it cannot be deleted. Change these to another preset first, then delete it.';
  }
  if (kinds.direct === 0) {
    return `This preset is the ${kind}default and these rely on it, so it cannot be deleted. Make another ${kind}preset the default first, then delete it.`;
  }
  return `This preset is still in use, so it cannot be deleted. Change the ones that chose it to another preset and make another ${kind}preset the default for the ones that rely on it, then delete it.`;
}

/**
 * @pre usage is the 409 `in_use` refusal of taking the default away from the preset named name.
 * @post Returns the notice saying it stays the default and who still relies on it: blocks with no preset of
 *       their own, presets that fall back to it, or both.
 */
export function defaultKeptText(name: string, usage: Usage): string {
  const kinds = usageKinds(usage);
  if (kinds.relyingContent > 0 && kinds.relyingPresets > 0) {
    return `“${name}” stays the default: blocks and presets still rely on it.`;
  }
  if (kinds.relyingContent > 0) {
    return `“${name}” stays the default: blocks with no preset of their own still rely on it.`;
  }
  return `“${name}” stays the default: presets still fall back to it.`;
}
