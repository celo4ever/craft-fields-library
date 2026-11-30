import { mountTemplates } from './mount';

const el = document.querySelector<HTMLElement>('#fl-templates[data-boot]');
if (el !== null) {
  mountTemplates(el);
}
