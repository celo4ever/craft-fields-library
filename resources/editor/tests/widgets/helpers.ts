/**
 * Widget test setup: a fresh Pinia whose boot store holds a real bootstrap (the exported registry with
 * its display data, a shipped preset), and a mount helper that provides that Pinia.
 */
import { type Pinia, createPinia, setActivePinia } from 'pinia';
import { type ComponentMountingOptions, mount } from '@vue/test-utils';
import type { Component } from 'vue';
import type { FetchLike } from '../../src/api/http';
import { useBootStore } from '../../src/store/boot';
import type { Bootstrap } from '../../src/types/api';
import { bootFor, shipped } from '../core/support';
import { fakeServer } from '../store/helpers';

/** Brand variables the tests check swatches and sizes against. */
export const BRAND_VARS: Readonly<Record<string, string>> = {
  '--fl-primary-500': '#4000ff',
  '--fl-neutral-800': '#222222',
  '--fl-c-navy': '#10162b',
  '--fl-ground-page-ink': 'var(--fl-neutral-800)',
  '--fl-ground-page-ink-muted': 'var(--fl-neutral-800)',
  '--fl-text-display': '105px',
  '--fl-text-h1': '56px',
  '--fl-text-h1-weight': '700',
  '--fl-text-h1-leading': '1.25',
  '--fl-text-h2': '2rem',
  '--fl-text-body-md': '16px',
  '--fl-text-h1--base': '40px',
};

/** What setupWidgets returns. */
export interface WidgetEnv {
  readonly pinia: Pinia;
  readonly boot: ReturnType<typeof useBootStore>;
}

/**
 * @pre none.
 * @post A fresh Pinia is active and its boot store holds the hero/split bootstrap with BRAND_VARS and the
 *       overrides; requests go to fetch (a fake server answering `{ok: true, data: []}` by default).
 */
export function setupWidgets(overrides: Partial<Bootstrap> = {}, fetch: FetchLike = fakeServer().fetch): WidgetEnv {
  const pinia = createPinia();
  setActivePinia(pinia);
  const boot = useBootStore();
  boot.init(bootFor(shipped('hero', 'split'), { brand: { vars: BRAND_VARS, fonts: [] }, ...overrides }), { fetch });
  return { pinia, boot };
}

/**
 * @pre setupWidgets ran and env is its result.
 * @post Returns the mounted component, attached to the document so focus can be checked.
 */
export function mountWidget<C extends Component>(component: C, env: WidgetEnv, options: ComponentMountingOptions<C> = {}) {
  return mount(component, {
    attachTo: document.body,
    ...options,
    global: { plugins: [env.pinia], ...(options.global ?? {}) },
  } as ComponentMountingOptions<C>);
}

/** Props of a widget at base scope with nothing set. */
export function baseProps(group: string, extra: Record<string, unknown> = {}) {
  return { group, value: null, inherited: null, scope: { bp: 'base', state: null }, disabled: false, ...extra };
}
