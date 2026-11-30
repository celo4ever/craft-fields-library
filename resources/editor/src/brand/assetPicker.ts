/**
 * The font file picker: Craft's own asset element-selector modal.
 */
import type { PendingFile } from './store';

/** The slice of an element Craft's selector modal returns. */
interface SelectedElement {
  readonly id: number | string;
  readonly label?: string;
  readonly url?: string | null;
}

/** The slice of the Craft CP global the picker uses. */
interface CraftGlobal {
  createElementSelectorModal(elementType: string, settings: Record<string, unknown>): unknown;
}

/**
 * @pre none.
 * @post Returns the Craft CP global when the page has one, else null.
 */
export function craftGlobal(): CraftGlobal | null {
  const craft = (globalThis as { Craft?: Partial<CraftGlobal> }).Craft;
  return craft !== undefined && typeof craft.createElementSelectorModal === 'function' ? (craft as CraftGlobal) : null;
}

/**
 * @pre onPick takes the picked file.
 * @post When the Craft CP is present, its asset selector modal is open for one asset and a selection calls
 *       onPick({id, label, url}); returns false (nothing opened) without the Craft CP.
 */
export function openFontFilePicker(onPick: (file: PendingFile) => void): boolean {
  const craft = craftGlobal();
  if (craft === null) {
    return false;
  }
  craft.createElementSelectorModal('craft\\elements\\Asset', {
    multiSelect: false,
    resizable: true,
    onSelect: (elements: ReadonlyArray<SelectedElement>) => {
      const element = elements[0];
      const id = element !== undefined ? Number(element.id) : NaN;
      if (element !== undefined && Number.isInteger(id) && id > 0) {
        onPick({ id, label: element.label ?? `Asset ${id}`, url: element.url ?? null });
      }
    },
  });
  return true;
}
