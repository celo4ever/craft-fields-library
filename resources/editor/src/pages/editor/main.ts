import { mountEditor } from './mount';

const el = document.querySelector<HTMLElement>('#fl-editor[data-boot]');
if (el !== null) {
  mountEditor(el);
}
