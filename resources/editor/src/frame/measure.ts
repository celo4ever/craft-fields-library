import { isOverlay } from './hooks';

/**
 * @pre style is el's computed style.
 * @post Returns true when el clips its content (an overflow other than visible on either axis), so its
 *       descendants cannot reach below its own box.
 */
function clips(style: CSSStyleDeclaration): boolean {
  const x = style.overflowX || style.overflow;
  const y = style.overflowY || style.overflow;
  return (x !== '' && x !== 'visible') || (y !== '' && y !== 'visible');
}

/**
 * @pre el is in win's document.
 * @post Returns the lowest viewport y (px) el or any descendant it does not clip reaches, margin included;
 *       0 for display:none and position:fixed subtrees (they never extend the document). An invisible box
 *       (a closed dropdown panel) does not count, its visible descendants do.
 */
function extent(el: Element, win: Window): number {
  const style = win.getComputedStyle(el);
  if (style.display === 'none' || style.position === 'fixed') {
    return 0;
  }
  const rect = el.getBoundingClientRect();
  const visible = style.visibility !== 'hidden' && style.visibility !== 'collapse' && (rect.height > 0 || rect.width > 0);
  let bottom = visible ? rect.bottom + (parseFloat(style.marginBottom) || 0) : 0;
  if (!clips(style) && el.namespaceURI !== 'http://www.w3.org/2000/svg') {
    for (const child of el.children) {
      bottom = Math.max(bottom, extent(child, win));
    }
  }
  return bottom;
}

/**
 * The frame's content height for auto height (E67). It walks the component markup instead of reading
 * `scrollHeight`, which never drops below the frame's own height, so the frame can also shrink; content
 * that a clipping box hides (marquees, carousels, accordions) does not count, an open dropdown panel does.
 *
 * @pre doc's body holds the component markup (and possibly the bridge overlay, which is ignored).
 * @post Returns the document y (px, rounded up) of the lowest visible point of the markup, at least 0.
 */
export function contentHeight(doc: Document): number {
  const win = doc.defaultView;
  const body = doc.body;
  if (win === null || body === null) {
    return 0;
  }
  let bottom = 0;
  for (const child of body.children) {
    if (!isOverlay(child)) {
      bottom = Math.max(bottom, extent(child, win));
    }
  }
  const bodyStyle = win.getComputedStyle(body);
  const padding = (parseFloat(bodyStyle.paddingBottom) || 0) + (parseFloat(bodyStyle.borderBottomWidth) || 0);
  return Math.max(0, Math.ceil(bottom + win.scrollY + (bottom > 0 ? padding : 0)));
}
