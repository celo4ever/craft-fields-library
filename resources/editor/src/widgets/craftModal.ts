/**
 * Craft's asset selector modal (API3, E57), as the CP page provides it on `window.Craft`. The editor
 * stores asset uids; the modal answers with element ids, which the asset picker resolves through
 * `GET api/assets/<id>`.
 */

/** The element-info object Craft's modal passes to onSelect (`Craft.getElementInfo()`). */
export interface PickedElement {
  readonly id: number;
  readonly label?: string;
  readonly url?: string;
}

/** The part of `Craft.createElementSelectorModal()` the picker uses. */
export interface ElementSelectorSettings {
  readonly multiSelect: boolean;
  readonly criteria?: Readonly<Record<string, unknown>>;
  readonly modalTitle?: string;
  readonly onSelect: (elements: ReadonlyArray<PickedElement>) => void;
  readonly onCancel: () => void;
}

/** The `Craft` global as far as the picker needs it. */
export interface CraftGlobal {
  createElementSelectorModal(elementType: string, settings: ElementSelectorSettings): unknown;
}

/** Craft's asset element class, the modal's element type. */
export const ASSET_ELEMENT_TYPE = 'craft\\elements\\Asset';

/**
 * @pre none.
 * @post Returns the page's Craft global when it offers createElementSelectorModal, else null (tests, a
 *       page outside the CP).
 */
export function craftGlobal(): CraftGlobal | null {
  const craft = (globalThis as { Craft?: Partial<CraftGlobal> }).Craft;
  return craft !== undefined && typeof craft.createElementSelectorModal === 'function' ? (craft as CraftGlobal) : null;
}

/** Options of openAssetModal. */
export interface AssetModalOptions {
  /** Craft asset kinds to offer (`image`, `video`…); all kinds when empty. */
  readonly kinds?: ReadonlyArray<string>;
  readonly title?: string;
}

/**
 * @pre none.
 * @post Opens Craft's single-select asset modal and resolves to the chosen element, or null when it is
 *       cancelled; rejects when the page has no Craft modal.
 */
export function openAssetModal(options: AssetModalOptions = {}): Promise<PickedElement | null> {
  const craft = craftGlobal();
  if (craft === null) {
    return Promise.reject(new Error('The Craft asset selector is not available on this page.'));
  }
  return new Promise((resolve) => {
    craft.createElementSelectorModal(ASSET_ELEMENT_TYPE, {
      multiSelect: false,
      ...(options.kinds !== undefined && options.kinds.length > 0 ? { criteria: { kind: [...options.kinds] } } : {}),
      ...(options.title !== undefined ? { modalTitle: options.title } : {}),
      onSelect: (elements) => resolve(elements[0] ?? null),
      onCancel: () => resolve(null),
    });
  });
}
