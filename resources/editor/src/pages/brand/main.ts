import { mountBrand } from './mount';

const el = document.querySelector<HTMLElement>('#fl-brand[data-boot]');
if (el !== null) {
  mountBrand(el);
}
