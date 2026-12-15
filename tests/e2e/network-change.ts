import { test, type BrowserContext, type Page } from '@playwright/test';

// Chromium aborts every request in flight when the host's network changes (a Wi-Fi roam), one to a site on this
// machine included, and a navigation it aborts fails with net::ERR_NETWORK_CHANGED: a spec would fail for the
// environment's sake. A page's goto and reload, the navigations that only read, retry it once and record it, so a run
// shows what its passes needed; a click or a submit is never retried, since it may post twice.
export const NETWORK_CHANGED = 'net::ERR_NETWORK_CHANGED';
const RETRIES = Symbol('retries a network change');

/**
 * @pre page is a Playwright page, or an object with its goto, reload and url; record takes one event's description.
 * @post page.goto and page.reload retry once a navigation that fails with net::ERR_NETWORK_CHANGED, calling record
 *       before the retry; another failure, or a second network change, is thrown as it is. A page is wrapped once.
 */
export function retryNetworkChange(page: Pick<Page, 'goto' | 'reload' | 'url'>, record: (event: string) => void): void {
  const marked = page as typeof page & { [RETRIES]?: true };
  if (marked[RETRIES]) {
    return;
  }
  marked[RETRIES] = true;
  const goto = page.goto.bind(page);
  const reload = page.reload.bind(page);
  page.goto = (url, options) => once(() => goto(url, options), url, record);
  page.reload = (options) => once(() => reload(options), page.url(), record);
}

/**
 * @pre navigate starts a navigation to url; record is retryNetworkChange()'s.
 * @post Resolves to navigate()'s result, navigate run a second time after record when the first failed with
 *       net::ERR_NETWORK_CHANGED; rejects with any other failure, or with the second one.
 */
async function once<T>(navigate: () => Promise<T>, url: string, record: (event: string) => void): Promise<T> {
  try {
    return await navigate();
  } catch (error) {
    if (!(error instanceof Error) || !error.message.includes(NETWORK_CHANGED)) {
      throw error;
    }
    record(`${NETWORK_CHANGED} on ${url}: the navigation was retried once`);
    return navigate();
  }
}

/**
 * @pre page is a Playwright page, or an object with its goto, reload and url.
 * @post Says whether retryNetworkChange() wrapped page.
 */
export function retriesNetworkChange(page: object): boolean {
  return RETRIES in page;
}

/**
 * @pre context is a browser context of a running test.
 * @post Every page context has and every page it opens retries a network change once, recording it on the running
 *       test as an `environment` annotation, which scripts/release-suite.sh lists.
 */
export function retryNetworkChanges(context: BrowserContext): void {
  const record = (event: string) => test.info().annotations.push({ type: 'environment', description: event });
  for (const page of context.pages()) {
    retryNetworkChange(page, record);
  }
  context.on('page', (page) => retryNetworkChange(page, record));
}
