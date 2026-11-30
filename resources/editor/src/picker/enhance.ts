/**
 * Turns every PresetField wrapper (`[data-fl-preset-picker]`, §7.5) into the thumbnail combobox: a Vue
 * app mounted in front of the wrapper's native select, which is then hidden but stays the form field.
 * Wrappers added later (Matrix blocks, slideouts, element editor re-renders) are enhanced by a
 * MutationObserver; apps whose wrapper left the document are unmounted.
 */
import { type App, createApp, h } from 'vue';
import '../shell/theme.css';
import { watchWrappers, type WrapperWatch } from '../shell/wrappers';
import PresetPicker from './PresetPicker.vue';
import type { PickerData } from './types';

const ATTRIBUTE = 'data-fl-preset-picker';
const ENHANCED = 'data-fl-picker-ready';

/**
 * @pre none.
 * @post Returns the picker data of wrapper's JSON, or null when it is missing or malformed.
 */
export function readPickerData(wrapper: Element): PickerData | null {
  try {
    const data = JSON.parse(wrapper.getAttribute(ATTRIBUTE) ?? '') as PickerData;
    return typeof data === 'object' && data !== null && Array.isArray(data.options) && typeof data.labels === 'object' ? data : null;
  } catch {
    return null;
  }
}

/** The enhancer: what it mounted, and how to stop. */
export type PickerEnhancer = WrapperWatch;

/**
 * @pre wrapper holds a select and valid picker data.
 * @post Returns the app mounted in a new element before the select, which is hidden with an inline
 *       display (Craft's .select display rule beats [hidden]); null when the wrapper has no select or no
 *       valid data.
 */
export function enhanceWrapper(wrapper: HTMLElement): App | null {
  const select = wrapper.querySelector('select');
  const data = readPickerData(wrapper);
  if (select === null || data === null) {
    return null;
  }
  const host = document.createElement('div');
  host.className = 'fl-preset-picker__app';
  const selectBox = select.closest<HTMLElement>('.select') ?? select;
  selectBox.before(host);
  selectBox.style.display = 'none';
  wrapper.setAttribute(ENHANCED, '');
  const app = createApp({ render: () => h(PresetPicker, { data, select }) });
  app.mount(host);
  return app;
}

/**
 * @pre wrapper was enhanced by enhanceWrapper().
 * @post Its select shows again and the app's element is gone.
 */
function restoreWrapper(wrapper: HTMLElement): void {
  const box = wrapper.querySelector('select')?.closest<HTMLElement>('.select') ?? wrapper.querySelector('select');
  if (box !== null) {
    box.style.display = '';
  }
  wrapper.querySelector('.fl-preset-picker__app')?.remove();
}

/**
 * @pre root is attached to a document.
 * @post Returns the enhancer; the wrappers under root are enhanced now and as they appear.
 */
export function startPickers(root: ParentNode & Node = document.body): PickerEnhancer {
  return watchWrappers(root, ATTRIBUTE, ENHANCED, enhanceWrapper, restoreWrapper);
}
