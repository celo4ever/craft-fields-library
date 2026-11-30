/**
 * Value previews from `display.values.<g>.<v>.preview`: inline CSS (camelCase properties) whose
 * `var(--fl-…)` references resolve through the brand variables set on the widget root.
 */
import type { WidgetOption } from './types';

/** Preview properties that only change how text looks: such a preview is drawn on sample text. */
const TYPE_PROPERTIES = new Set(['fontWeight', 'fontSize', 'fontFamily', 'fontStyle', 'letterSpacing', 'lineHeight', 'textTransform']);

/**
 * @pre none.
 * @post Returns the preview as a Vue style object, keeping only CSS property names (camelCase or custom
 *       properties) with string values.
 */
export function previewStyle(preview: Readonly<Record<string, string>> | null): Record<string, string> {
  const style: Record<string, string> = {};
  for (const [name, value] of Object.entries(preview ?? {})) {
    if (/^(?:[a-zA-Z]+|--[\w-]+)$/.test(name) && typeof value === 'string') {
      style[name] = value;
    }
  }
  return style;
}

/**
 * @pre none.
 * @post Returns true when the preview is a mask, a shape drawn as a swatch of it (a Section divider's, DisplayBuilder).
 */
export function isShapePreview(preview: Readonly<Record<string, string>> | null): boolean {
  return typeof preview?.maskImage === 'string';
}

/**
 * @pre none.
 * @post Returns the text a preview is drawn on: none for a shape, `Aa` when the preview only changes typography,
 *       else the option's label.
 */
export function previewText(option: WidgetOption): string {
  if (isShapePreview(option.preview)) {
    return '';
  }
  const keys = Object.keys(option.preview ?? {});
  return keys.length > 0 && keys.every((key) => TYPE_PROPERTIES.has(key)) ? 'Aa' : option.label;
}
