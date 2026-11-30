/**
 * Caret geometry for a textarea (E46): a textarea exposes no caret coordinates, so a hidden mirror element
 * with the same text layout measures where the character at a position sits.
 */

const MIRROR_PROPS = [
  'boxSizing',
  'width',
  'paddingTop',
  'paddingRight',
  'paddingBottom',
  'paddingLeft',
  'borderTopWidth',
  'borderRightWidth',
  'borderBottomWidth',
  'borderLeftWidth',
  'fontFamily',
  'fontSize',
  'fontWeight',
  'fontStyle',
  'letterSpacing',
  'lineHeight',
  'textTransform',
  'wordSpacing',
  'tabSize',
] as const;

/** A caret box, relative to the textarea's border box. */
export interface CaretBox {
  readonly top: number;
  readonly left: number;
  readonly height: number;
}

/**
 * @pre textarea is attached to the document; 0 <= position <= textarea.value.length.
 * @post Returns the box of the character at position relative to the textarea's top-left corner, with the
 *       textarea's scroll offset applied; the mirror is removed again.
 */
export function caretBox(textarea: HTMLTextAreaElement, position: number): CaretBox {
  const doc = textarea.ownerDocument;
  const mirror = doc.createElement('div');
  const style = doc.defaultView?.getComputedStyle(textarea);
  if (style !== undefined) {
    for (const prop of MIRROR_PROPS) {
      mirror.style[prop] = style[prop];
    }
  }
  mirror.style.position = 'absolute';
  mirror.style.visibility = 'hidden';
  mirror.style.whiteSpace = 'pre-wrap';
  mirror.style.overflowWrap = 'break-word';
  mirror.style.top = '0';
  mirror.style.left = '0';
  mirror.textContent = textarea.value.slice(0, position);
  const marker = doc.createElement('span');
  marker.textContent = textarea.value.slice(position) || '.';
  mirror.appendChild(marker);
  doc.body.appendChild(mirror);
  const lineHeight = Number.parseFloat(style?.lineHeight ?? '');
  const box: CaretBox = {
    top: marker.offsetTop - textarea.scrollTop,
    left: marker.offsetLeft - textarea.scrollLeft,
    height: marker.offsetHeight || (Number.isFinite(lineHeight) ? lineHeight : 16),
  };
  mirror.remove();
  return box;
}
