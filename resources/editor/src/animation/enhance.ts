/**
 * Turns every Animation field wrapper (`[data-fl-animation-input]`, docs/specs/ANIMATIONS.md) into its input: a Vue app
 * mounted in front of the fallback's fields, which are hidden and disabled so only the app's fields post, under the
 * names Craft gave them.
 */
import { type App, createApp, h } from 'vue';
import '../shell/theme.css';
import { watchWrappers, type WrapperWatch } from '../shell/wrappers';
import AnimationInput from './AnimationInput.vue';
import { namesFrom, readAnimationData } from './scene';

const ATTRIBUTE = 'data-fl-animation-input';
const ENHANCED = 'data-fl-animation-ready';
const FALLBACK = '.fl-animation-input__fallback';

/**
 * @pre none.
 * @post Returns the fallback's form fields.
 */
function fallbackFields(fallback: Element): HTMLInputElement[] {
  return [...fallback.querySelectorAll<HTMLInputElement>('textarea, input')];
}

/**
 * @pre wrapper holds the fallback and valid data.
 * @post Returns the app mounted in a new element before the fallback, which is hidden and its fields disabled; null
 *       when the wrapper has no fallback paste box or no valid data.
 */
export function enhanceAnimation(wrapper: HTMLElement): App | null {
  const fallback = wrapper.querySelector<HTMLElement>(FALLBACK);
  const textarea = fallback?.querySelector('textarea') ?? null;
  const data = readAnimationData(wrapper);
  const names = textarea === null ? null : namesFrom(textarea.name);
  if (fallback === null || fallback === undefined || textarea === null || data === null || names === null) {
    return null;
  }
  const host = document.createElement('div');
  host.className = 'fl-animation-input__app';
  fallback.before(host);
  fallback.style.display = 'none';
  for (const field of fallbackFields(fallback)) {
    field.disabled = true;
  }
  wrapper.setAttribute(ENHANCED, '');
  // The app's paste box takes the id Craft's field label points at; the fallback's gets it back on restore.
  const inputId = textarea.id;
  const describedBy = textarea.getAttribute('aria-describedby');
  textarea.dataset.flId = inputId;
  textarea.removeAttribute('id');
  const app = createApp({ render: () => h(AnimationInput, { data, names, inputId, describedBy }) });
  app.mount(host);
  return app;
}

/**
 * @pre wrapper was enhanced by enhanceAnimation().
 * @post The fallback shows and posts again and the app's element is gone.
 */
function restoreAnimation(wrapper: HTMLElement): void {
  const fallback = wrapper.querySelector<HTMLElement>(FALLBACK);
  if (fallback !== null) {
    fallback.style.display = '';
    for (const field of fallbackFields(fallback)) {
      field.disabled = false;
    }
    const textarea = fallback.querySelector('textarea');
    if (textarea !== null && (textarea.dataset.flId ?? '') !== '') {
      textarea.id = textarea.dataset.flId as string;
      delete textarea.dataset.flId;
    }
  }
  wrapper.querySelector('.fl-animation-input__app')?.remove();
}

/**
 * @pre root is attached to a document.
 * @post Returns the enhancer; the wrappers under root are enhanced now and as they appear.
 */
export function startAnimationInputs(root: ParentNode & Node = document.body): WrapperWatch {
  return watchWrappers(root, ATTRIBUTE, ENHANCED, enhanceAnimation, restoreAnimation);
}
