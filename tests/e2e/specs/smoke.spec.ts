import { watchConsole } from '../console-errors';
import {
  retriesNetworkChange,
  retryNetworkChange,
  retryNetworkChanges,
  settleFailedNavigation,
} from '../network-change';
import { expect, serveRemoteCopies, test } from '../test';

test('the CP opens logged in', async ({ page }) => {
  await page.goto('/admin/dashboard');
  await expect(page).not.toHaveURL(/login/);
  await expect(page.locator('#global-sidebar')).toBeVisible();
});

// The harness's retry of a navigation the host's network change aborts (network-change.ts), on a page whose navigations
// fail as Chromium's do when the Wi-Fi roams: no browser makes that error on request.
const ROAM = 'net::ERR_NETWORK_CHANGED at https://fields-library-e2e.ddev.site/docs';
const RETRIED = /^net::ERR_NETWORK_CHANGED on \/docs at \d\d:\d\d:\d\d: the navigation was retried once$/;

/**
 * @pre engine is a Playwright browser type's name.
 * @post Returns a context of that browser, as far as settleFailedNavigation() reads it.
 */
function contextOf(engine: string) {
  return { browser: () => ({ browserType: () => ({ name: () => engine }) }) };
}

/**
 * @pre failures are the errors the page's first navigations throw, in order.
 * @post Returns a Chromium page at /docs whose goto and reload throw those errors first and then resolve to null, and
 *       the list of the navigations and the waits for the browser's error page it was asked for.
 */
function roamingPage(...failures: Error[]) {
  const calls: string[] = [];
  const navigate = async (what: string): Promise<null> => {
    calls.push(what);
    const failure = failures.shift();
    if (failure) {
      throw failure;
    }
    return null;
  };
  const page = {
    goto: (url: string) => navigate(`goto ${url}`),
    reload: () => navigate('reload'),
    url: () => '/docs',
    mainFrame: () => ({}),
    waitForEvent: async () => {
      calls.push('wait for the error page');
    },
    context: () => contextOf('chromium'),
  };
  return { calls, page };
}

test.describe('a navigation the host\'s network change aborts', () => {
  test('is retried once by goto, after the browser\'s error page, and recorded', async () => {
    const { calls, page } = roamingPage(new Error(`page.goto: ${ROAM}`));
    const events: string[] = [];
    retryNetworkChange(page, (event) => events.push(event));

    await page.goto('/docs');

    expect(calls).toEqual(['goto /docs', 'wait for the error page', 'goto /docs']);
    expect(events).toHaveLength(1);
    expect(events[0]).toMatch(RETRIED);
  });

  test('is retried once by reload, after the browser\'s error page, and recorded', async () => {
    const { calls, page } = roamingPage(new Error(`page.reload: ${ROAM}`));
    const events: string[] = [];
    retryNetworkChange(page, (event) => events.push(event));

    await page.reload();

    expect(calls).toEqual(['reload', 'wait for the error page', 'reload']);
    expect(events).toHaveLength(1);
    expect(events[0]).toMatch(RETRIED);
  });

  test('fails the navigation when the retry meets a second one, recorded once', async () => {
    const { calls, page } = roamingPage(new Error(`page.goto: ${ROAM}`), new Error(`page.goto: ${ROAM}`));
    const events: string[] = [];
    retryNetworkChange(page, (event) => events.push(event));

    await expect(page.goto('/docs')).rejects.toThrow('net::ERR_NETWORK_CHANGED');

    expect(calls).toEqual(['goto /docs', 'wait for the error page', 'goto /docs']);
    expect(events).toHaveLength(1);
  });

  test('is the only failure retried', async () => {
    const { calls, page } = roamingPage(new Error('page.goto: net::ERR_CONNECTION_REFUSED at https://fields-library-e2e.ddev.site/docs'));
    const events: string[] = [];
    retryNetworkChange(page, (event) => events.push(event));

    await expect(page.goto('/docs')).rejects.toThrow('net::ERR_CONNECTION_REFUSED');

    expect(calls).toEqual(['goto /docs']);
    expect(events).toEqual([]);
  });

  test('is retried once however often its page is wrapped', async () => {
    const { calls, page } = roamingPage(new Error(`page.goto: ${ROAM}`), new Error(`page.goto: ${ROAM}`));
    retryNetworkChange(page, () => {});
    retryNetworkChange(page, () => {});

    await expect(page.goto('/docs')).rejects.toThrow('net::ERR_NETWORK_CHANGED');

    expect(calls).toEqual(['goto /docs', 'wait for the error page', 'goto /docs']);
  });

  test('is retried in every page of the fixture\'s context and of a context that asks for it', async ({ browser, context, page }) => {
    const later = await context.newPage();
    const own = await browser.newContext();
    await serveRemoteCopies(own);
    retryNetworkChanges(own);

    expect([page, later, await own.newPage()].map(retriesNetworkChange)).toEqual([true, true, true]);
    expect(retriesNetworkChange(roamingPage().page)).toBe(false);
    await own.close();
  });

  test('leaves the errors of the browser\'s own error page out of the page\'s, and counts the page\'s', async ({ page }) => {
    const problems = watchConsole(page);
    await page.addInitScript(() => window.localStorage.setItem('fields-library:reconcile', '1'));

    // A navigation that fails leaves the browser's own error page, as one the network change aborts does before its
    // retry, and the init script runs in it too.
    await page.route('**/unreachable', (route) => route.abort('connectionrefused'));
    await expect(page.goto('/unreachable')).rejects.toThrow();
    await settleFailedNavigation(page);
    await page.goto('/docs');
    await page.evaluate(() => setTimeout(() => {
      throw new Error('the page\'s own');
    }));

    await expect.poll(() => problems).toEqual(['pageerror: the page\'s own']);
  });
});

test.describe('a navigation after a failed one', () => {
  test('is not interrupted by the browser\'s error page', async ({ page }) => {
    await page.route('**/unreachable', (route) => route.abort('connectionrefused'));

    // Sent at once, two in three of these navigations met the error page's commit in Chromium.
    for (let round = 0; round < 20; round++) {
      await expect(page.goto('/unreachable')).rejects.toThrow();
      await settleFailedNavigation(page);
      await page.goto('/docs');
    }
  });

  test('is not interrupted by the error page of a failure that started on another one', async ({ page }) => {
    await page.route('**/unreachable', (route) => route.abort('connectionrefused'));

    for (let round = 0; round < 20; round++) {
      await expect(page.goto('/unreachable')).rejects.toThrow();
      await settleFailedNavigation(page);
      await expect(page.goto('/unreachable')).rejects.toThrow();
      await settleFailedNavigation(page);
      await page.goto('/docs');
    }
  });

  test('waits for the browser\'s error page in Chromium and Firefox, not in WebKit, even when the page is on one already', async () => {
    const waits = async (engine: string, url: string) => {
      const calls: string[] = [];
      const page = { url: () => url, mainFrame: () => ({ url: () => url }), waitForEvent: async () => {
        calls.push('wait');
      }, context: () => contextOf(engine) };
      await settleFailedNavigation(page);
      return calls.length;
    };

    expect([
      await waits('chromium', 'https://fields-library-e2e.ddev.site/docs'),
      await waits('firefox', 'https://fields-library-e2e.ddev.site/docs'),
      await waits('webkit', 'https://fields-library-e2e.ddev.site/docs'),
      await waits('chromium', 'chrome-error://chromewebdata/'),
    ]).toEqual([1, 1, 0, 1]);
  });

  test('goes on when the error page has not come within the bound', async () => {
    const page = { mainFrame: () => ({}), waitForEvent: async () => {
      throw new Error('page.waitForEvent: Timeout 2000ms exceeded while waiting for event "framenavigated"');
    }, context: () => contextOf('chromium') };

    await expect(settleFailedNavigation(page)).resolves.toBeUndefined();
  });
});
