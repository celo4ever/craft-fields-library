// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import type { App } from 'vue';
import { mountListing } from '../../src/pages/index/mount';
import { navigation } from '../../src/presets/navigation';
import type { ListingBoot } from '../../src/presets/types';
import { fakeServer, type FakeServer } from '../store/helpers';
import { listingBoot, URLS } from './support';

// New component in the presets index (docs/specs/STRUCTURE-MODE.md §3, §4.6): offered to an admin in devMode, its handle
// following its name, Craft's password prompt once when the server asks, then the new default preset's editor.

let app: App | null = null;

/**
 * @pre none.
 * @post Returns the index mounted on a fresh host from boot, with server's fetch.
 */
async function mountIndex(boot: ListingBoot, server: FakeServer = fakeServer()): Promise<HTMLElement> {
  const host = document.createElement('div');
  host.id = 'fl-presets';
  host.setAttribute('data-boot', JSON.stringify(boot));
  document.body.append(host);
  app = mountListing(host, { fetch: server.fetch });
  await flushPromises();
  return host;
}

/**
 * @pre the index offers New component.
 * @post The dialog is open, its name typed.
 */
async function openWith(host: HTMLElement, name: string): Promise<HTMLInputElement> {
  host.querySelector<HTMLButtonElement>('[data-action="new-component"]')!.click();
  // The dialog is a chunk of its own, loaded the first time it opens.
  const input = await vi.waitFor(() => {
    const found = document.querySelector<HTMLInputElement>('[data-fl-new-component] [data-field="name"]');
    if (found === null) {
      throw new Error('The dialog is not open yet.');
    }
    return found;
  });
  input.value = name;
  input.dispatchEvent(new Event('input'));
  await flushPromises();
  return input;
}

const submit = async (): Promise<void> => {
  document.querySelector<HTMLFormElement>('[data-fl-new-component]')!.dispatchEvent(new Event('submit', { cancelable: true }));
  await flushPromises();
};

const created = (preset = 'new-preset-uid') => [200, { ok: true, data: { handle: 'news-cards', files: ['structure.json'], migration: 'm261126_000000_fl_component_news_cards.php', preset, apply: true } }] as [number, unknown];

beforeEach(() => {
  vi.spyOn(navigation, 'assign').mockImplementation(() => undefined);
});

afterEach(() => {
  app?.unmount();
  app = null;
  document.body.innerHTML = '';
  delete (globalThis as { Craft?: unknown }).Craft;
  vi.restoreAllMocks();
});

describe('New component', () => {
  it('is offered only where the boot says Structure mode is, and never while read-only', async () => {
    expect((await mountIndex(listingBoot(null))).querySelector('[data-action="new-component"]')).toBeNull();
    app?.unmount();
    expect((await mountIndex(listingBoot(null, { structure: true, canEdit: false }))).querySelector('[data-action="new-component"]')).toBeNull();
    app?.unmount();
    expect((await mountIndex(listingBoot(null, { structure: true }))).querySelector('[data-action="new-component"]')).not.toBeNull();
  });

  it('makes the component from its name, handle and kind, then opens its default preset\'s editor', async () => {
    const server = fakeServer();
    server.queue(created());
    const host = await mountIndex(listingBoot(null, { structure: true }), server);
    await openWith(host, 'News cards');

    expect(document.querySelector<HTMLInputElement>('[data-fl-new-component] [data-field="handle"]')!.value).toBe('news-cards');
    document.querySelector<HTMLInputElement>('[data-field="engine-sections"]')!.click();
    await submit();

    const request = server.requests.find((req) => req.url.endsWith('/structure/create'));
    expect(request?.body).toEqual({ handle: 'news-cards', name: 'News cards', engine: 'sections' });
    expect(navigation.assign).toHaveBeenCalledWith(`${URLS.presets}/news-cards/new-preset-uid`);
  });

  it('proposes a free handle, and refuses a typed one another component takes before sending anything', async () => {
    const server = fakeServer();
    const host = await mountIndex(listingBoot(null, { structure: true }), server);
    await openWith(host, 'Hero');
    const handle = document.querySelector<HTMLInputElement>('[data-fl-new-component] [data-field="handle"]')!;
    expect(handle.value).toBe('hero-2');

    handle.value = 'hero';
    handle.dispatchEvent(new Event('input'));
    await submit();

    expect(document.querySelector('[data-fl-new-component]')!.textContent).toContain('Another component already uses this handle.');
    expect(server.requests.filter((req) => req.url.includes('/structure/'))).toEqual([]);
  });

  it('asks for Craft\'s password once when the server wants an elevated session', async () => {
    const server = fakeServer();
    server.queue([403, { ok: false, errors: [{ path: '', code: 'elevated_session', message: 'Confirm your password.' }] }], created());
    let asked = 0;
    (globalThis as { Craft?: unknown }).Craft = { elevatedSessionManager: { requireElevatedSession: (ok: () => void) => { asked++; ok(); } } };
    const host = await mountIndex(listingBoot(null, { structure: true }), server);
    await openWith(host, 'News cards');
    await submit();

    expect(asked).toBe(1);
    expect(navigation.assign).toHaveBeenCalledTimes(1);
  });

  it('shows the server\'s refusal at its field', async () => {
    const server = fakeServer();
    server.queue([409, { ok: false, errors: [{ path: 'handle', code: 'handle_taken', message: 'A folder already holds news-cards.' }] }]);
    const host = await mountIndex(listingBoot(null, { structure: true }), server);
    await openWith(host, 'News cards');
    await submit();

    expect(document.querySelector('[data-fl-new-component]')!.textContent).toContain('A folder already holds news-cards.');
    expect(navigation.assign).not.toHaveBeenCalled();
  });

  it('opens the presets grid when the default preset could not be installed', async () => {
    const server = fakeServer();
    server.queue([200, { ok: true, data: { handle: 'news-cards', files: [], migration: null, preset: 'p', apply: true }, warnings: [{ path: 'presets', code: 'preset_not_saved', message: 'The default preset was not installed.' }] }]);
    const host = await mountIndex(listingBoot(null, { structure: true }), server);
    await openWith(host, 'News cards');
    await submit();

    expect(navigation.assign).toHaveBeenCalledWith(`${URLS.presets}/news-cards`);
  });
});
