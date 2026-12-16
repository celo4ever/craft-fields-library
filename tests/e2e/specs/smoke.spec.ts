import { watchConsole } from '../console-errors';
import {
  clickToNavigate,
  gotoFresh,
  retriesNetworkChange,
  retryNetworkChange,
  retryNetworkChanges,
  settleFailedNavigation,
  type Clicking,
  type NavigationRequest,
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

const EDITOR = 'https://fields-library-e2e.ddev.site/admin/fields-library/structure/hero';

/**
 * @pre failed is the navigation a click starts and how it fails, or null when it loads; failures are the errors the
 *      page's later gotos throw, in order.
 * @post Returns a Chromium page whose click's navigation loads or fails so, and the list of the clicks, navigations and
 *       waits for the browser's error page it was asked for.
 */
function clickingPage(failed: { method: string; errorText: string } | null, ...failures: Error[]) {
  const calls: string[] = [];
  const main = {};
  const request: NavigationRequest | null = failed && {
    isNavigationRequest: () => true,
    frame: () => main,
    method: () => failed.method,
    url: () => EDITOR,
    failure: () => ({ errorText: failed.errorText }),
  };
  const never = new Promise<never>(() => {});
  const waitForEvent = ((event: string, options?: { predicate: (request: NavigationRequest) => boolean }) => {
    if (event === 'framenavigated') {
      calls.push('wait for the error page');
      return Promise.resolve();
    }
    if (event === 'load') {
      return request ? never : Promise.resolve();
    }
    return request && options?.predicate(request) ? Promise.resolve(request) : never;
  }) as Clicking['waitForEvent'];
  const page = {
    goto: async (url: string) => {
      calls.push(`goto ${url}`);
      const failure = failures.shift();
      if (failure) {
        throw failure;
      }
      return null;
    },
    reload: async () => null,
    url: () => EDITOR,
    mainFrame: () => main,
    waitForEvent,
    context: () => contextOf('chromium'),
  };
  const click = async () => {
    calls.push('click');
  };
  return { calls, click, page };
}

test.describe('a click\'s navigation the host\'s network change aborts', () => {
  test('loads without a retry', async () => {
    const { calls, click, page } = clickingPage(null);
    const events: string[] = [];

    await clickToNavigate(page, click, (event) => events.push(event));

    expect(calls).toEqual(['click']);
    expect(events).toEqual([]);
  });

  test('is taken again once when it was a GET, after the browser\'s error page, and recorded', async () => {
    const { calls, click, page } = clickingPage({ method: 'GET', errorText: 'net::ERR_NETWORK_CHANGED' });
    const events: string[] = [];

    await clickToNavigate(page, click, (event) => events.push(event));

    expect(calls).toEqual(['click', 'wait for the error page', `goto ${EDITOR}`]);
    expect(events).toHaveLength(1);
    expect(events[0]).toMatch(/^net::ERR_NETWORK_CHANGED on \/admin\/fields-library\/structure\/hero at \d\d:\d\d:\d\d: the GET a click started was taken again once$/);
  });

  test('is never taken again when it was a POST', async () => {
    const { calls, click, page } = clickingPage({ method: 'POST', errorText: 'net::ERR_NETWORK_CHANGED' });
    const events: string[] = [];

    await expect(clickToNavigate(page, click, (event) => events.push(event))).rejects.toThrow(`The POST navigation to ${EDITOR} a click started failed: net::ERR_NETWORK_CHANGED`);

    expect(calls).toEqual(['click']);
    expect(events).toEqual([]);
  });

  test('throws another failure untouched', async () => {
    const { calls, click, page } = clickingPage({ method: 'GET', errorText: 'net::ERR_CONNECTION_REFUSED' });

    await expect(clickToNavigate(page, click, () => {})).rejects.toThrow('net::ERR_CONNECTION_REFUSED');

    expect(calls).toEqual(['click']);
  });

  test('fails when its second navigation meets a network change too, on a page that retries its own', async () => {
    const { calls, click, page } = clickingPage({ method: 'GET', errorText: 'net::ERR_NETWORK_CHANGED' }, new Error(`page.goto: ${ROAM}`));
    const events: string[] = [];
    retryNetworkChange(page, (event) => events.push(event));

    await expect(clickToNavigate(page, click, (event) => events.push(event))).rejects.toThrow('net::ERR_NETWORK_CHANGED');

    expect(calls).toEqual(['click', 'wait for the error page', `goto ${EDITOR}`]);
    expect(events).toHaveLength(1);
  });
});

test.describe('a single-use URL\'s navigation the host\'s network change aborts', () => {
  test('is taken again once with a new URL, on a page that retries its own', async () => {
    const { calls, page } = roamingPage(new Error(`page.goto: ${ROAM}`));
    const tokens = ['/impersonate?token=1', '/impersonate?token=2'];
    const events: string[] = [];
    retryNetworkChange(page, () => {});

    await gotoFresh(page, () => tokens.shift() ?? '', 'the impersonation URL', (event) => events.push(event));

    expect(calls).toEqual(['goto /impersonate?token=1', 'wait for the error page', 'goto /impersonate?token=2']);
    expect(events).toHaveLength(1);
    expect(events[0]).toMatch(/^net::ERR_NETWORK_CHANGED on the impersonation URL at \d\d:\d\d:\d\d: the navigation was retried once$/);
  });

  test('fails when the new URL meets a network change too', async () => {
    const { calls, page } = roamingPage(new Error(`page.goto: ${ROAM}`), new Error(`page.goto: ${ROAM}`));
    const tokens = ['/impersonate?token=1', '/impersonate?token=2'];

    await expect(gotoFresh(page, () => tokens.shift() ?? '', 'the impersonation URL', () => {})).rejects.toThrow('net::ERR_NETWORK_CHANGED');

    expect(calls).toEqual(['goto /impersonate?token=1', 'wait for the error page', 'goto /impersonate?token=2']);
  });
});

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
