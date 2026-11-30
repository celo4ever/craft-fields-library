import type { PreviewRequest } from '../types/api';

/** The CSRF field Craft expects on a form post. */
export interface CsrfField {
  readonly name: string;
  readonly value: string;
}

/**
 * @pre none.
 * @post Returns the form fields of `POST preview` (P3 §5.1) for request: component, variant, settings as
 *       JSON, repeat and states (comma list) when set, presetUid when known, and the CSRF token. Without
 *       `editor`, the page is the plain preview document at native scale (E74).
 */
export function previewFormFields(request: PreviewRequest, csrf: CsrfField | null): Array<[string, string]> {
  const fields: Array<[string, string]> = [['component', request.component]];
  if (request.variant !== undefined) {
    fields.push(['variant', request.variant]);
  }
  if (request.settings !== undefined) {
    fields.push(['settings', JSON.stringify(request.settings)]);
  }
  if (request.repeat !== undefined && request.repeat !== null) {
    fields.push(['repeat', String(request.repeat)]);
  }
  if (request.states !== undefined && request.states.length > 0) {
    fields.push(['states', request.states.join(',')]);
  }
  if (request.presetUid !== undefined && request.presetUid !== null && request.presetUid !== '') {
    fields.push(['presetUid', request.presetUid]);
  }
  if (request.context !== undefined && request.slot !== undefined) {
    fields.push(['context', request.context], ['slot', request.slot]);
  }
  if (csrf !== null && csrf.name !== '') {
    fields.push([csrf.name, csrf.value]);
  }
  return fields;
}

/**
 * Opens the current, possibly unsaved, preview in a new window (E74): a hidden form posted to the preview
 * route with a `_blank` target, so it carries the working settings, not the saved ones.
 *
 * @pre called from a user gesture (popup blockers allow form targets then); action is the preview URL.
 * @post A form was submitted to action in a new browsing context and removed again.
 */
export function openPreviewWindow(doc: Document, action: string, fields: ReadonlyArray<readonly [string, string]>): void {
  const form = doc.createElement('form');
  form.method = 'post';
  form.action = action;
  form.target = '_blank';
  form.setAttribute('rel', 'noopener');
  form.hidden = true;
  for (const [name, value] of fields) {
    const input = doc.createElement('input');
    input.type = 'hidden';
    input.name = name;
    input.value = value;
    form.append(input);
  }
  doc.body.append(form);
  form.submit();
  form.remove();
}
