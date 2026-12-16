import { test, type BrowserContext, type Frame, type Page } from '@playwright/test';

// Chromium aborts every request in flight when the host's network changes (a Wi-Fi roam), one to a site on this
// machine included, and a navigation it aborts fails with net::ERR_NETWORK_CHANGED: a spec would fail for the
// environment's sake. A page's goto and reload, the navigations that only read, retry it once and record it, so a run
// shows what its passes needed; a click or a submit is never retried, since it may post twice. Each record carries the
// host's clock time, which scripts/release-suite.sh lines up with the network changes it logged.
export const NETWORK_CHANGED = 'net::ERR_NETWORK_CHANGED';
const RETRIES = Symbol('retries a network change');

// A navigation that fails leaves the browser's own error page, which commits up to a few tens of milliseconds after the
// goto has rejected and interrupts a navigation started before then: Chromium's at chrome-error://chromewebdata/,
// Firefox's at the URL that failed. The main frame's next commit is waited for, not a URL: Firefox's error page keeps
// the failed URL, and a failure that starts on Chromium's keeps the old one's URL until the new one commits. WebKit
// commits no such page. The bound only ends a wait for a commit that never comes.
const COMMIT_BOUND = 2000;

/** The part of a page settleFailedNavigation() reads, which a Playwright page has. */
export interface Settling {
  mainFrame(): object;
  waitForEvent(
    event: 'framenavigated',
    options: { predicate: (frame: Frame) => boolean; timeout: number },
  ): Promise<unknown>;
  context(): { browser(): { browserType(): { name(): string } } | null };
}

/**
 * @pre page's last navigation has just failed.
 * @post Resolves once Chromium or Firefox has committed the failed navigation's error page in page's main frame, or
 *       after COMMIT_BOUND ms without it; at once in WebKit, which commits none.
 */
export async function settleFailedNavigation(page: Settling): Promise<void> {
  if (page.context().browser()?.browserType().name() === 'webkit') {
    return;
  }
  const main = page.mainFrame();
  const committed = (frame: Frame) => frame === main;
  await page.waitForEvent('framenavigated', { predicate: committed, timeout: COMMIT_BOUND }).catch(() => {});
}

/**
 * @pre page is a Playwright page, or an object with its goto, reload and url and what settleFailedNavigation() reads;
 *      record takes one event's description.
 * @post page.goto and page.reload retry once a navigation that fails with net::ERR_NETWORK_CHANGED, calling record
 *       and settling the failed navigation before the retry; another failure, or a second network change, is thrown
 *       as it is. A page is wrapped once.
 */
export function retryNetworkChange(
  page: Pick<Page, 'goto' | 'reload' | 'url'> & Settling,
  record: (event: string) => void,
): void {
  const marked = page as typeof page & { [RETRIES]?: true };
  if (marked[RETRIES]) {
    return;
  }
  marked[RETRIES] = true;
  const goto = page.goto.bind(page);
  const reload = page.reload.bind(page);
  page.goto = (url, options) => once(page, () => goto(url, options), url, record);
  page.reload = (options) => once(page, () => reload(options), page.url(), record);
}

/**
 * @pre navigate starts a navigation of page to url; record is retryNetworkChange()'s.
 * @post Resolves to navigate()'s result, navigate run a second time after record (given the failure's local time,
 *       HH:MM:SS) and settleFailedNavigation() when the first failed with net::ERR_NETWORK_CHANGED; rejects with any
 *       other failure, or with the second one.
 */
async function once<T>(
  page: Settling,
  navigate: () => Promise<T>,
  url: string,
  record: (event: string) => void,
): Promise<T> {
  try {
    return await navigate();
  } catch (error) {
    if (!(error instanceof Error) || !error.message.includes(NETWORK_CHANGED)) {
      throw error;
    }
    record(`${NETWORK_CHANGED} on ${url} at ${new Date().toTimeString().slice(0, 8)}: the navigation was retried once`);
    await settleFailedNavigation(page);
    return navigate();
  }
}

/**
 * @pre page is a Playwright page, or an object retryNetworkChange() takes.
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
