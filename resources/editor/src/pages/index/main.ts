import { mountListing } from './mount';

const el = document.querySelector<HTMLElement>('#fl-presets[data-boot]');
if (el !== null) {
  mountListing(el);
}
