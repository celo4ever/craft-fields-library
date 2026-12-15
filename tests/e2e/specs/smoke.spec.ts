import { watchConsole } from '../console-errors';
import { retriesNetworkChange, retryNetworkChange, retryNetworkChanges } from '../network-change';
import { expect, serveRemoteCopies, test } from '../test';

test('the CP opens logged in', async ({ page }) => {
  await page.goto('/admin/dashboard');
  await expect(page).not.toHaveURL(/login/);
  await expect(page.locator('#global-sidebar')).toBeVisible();
});

// The harness's retry of a navigation the host's network change aborts (network-change.ts), on a page whose navigations
// fail as Chromium's do when the Wi-Fi roams: no browser makes that error on request.
const ROAM = 'net::ERR_NETWORK_CHANGED at https://fields-library-e2e.ddev.site/docs';

/**
 * @pre failures are the errors the page's first navigations throw, in order.
 * @post Returns a page at /docs whose goto and reload throw those errors first and then resolve to null, and the list
 *       of the navigations it was asked for.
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
  const page = { goto: (url: string) => navigate(`goto ${url}`), reload: () => navigate('reload'), url: () => '/docs' };
  return { calls, page };
}

test.describe('a navigation the host\'s network change aborts', () => {
  test('is retried once by goto and recorded', async () => {
    const { calls, page } = roamingPage(new Error(`page.goto: ${ROAM}`));
    const events: string[] = [];
    retryNetworkChange(page, (event) => events.push(event));

    await page.goto('/docs');

    expect(calls).toEqual(['goto /docs', 'goto /docs']);
    expect(events).toEqual(['net::ERR_NETWORK_CHANGED on /docs: the navigation was retried once']);
  });

  test('is retried once by reload and recorded', async () => {
    const { calls, page } = roamingPage(new Error(`page.reload: ${ROAM}`));
    const events: string[] = [];
    retryNetworkChange(page, (event) => events.push(event));

    await page.reload();

    expect(calls).toEqual(['reload', 'reload']);
    expect(events).toEqual(['net::ERR_NETWORK_CHANGED on /docs: the navigation was retried once']);
  });

  test('fails the navigation when the retry meets a second one, recorded once', async () => {
    const { calls, page } = roamingPage(new Error(`page.goto: ${ROAM}`), new Error(`page.goto: ${ROAM}`));
    const events: string[] = [];
    retryNetworkChange(page, (event) => events.push(event));

    await expect(page.goto('/docs')).rejects.toThrow('net::ERR_NETWORK_CHANGED');

    expect(calls).toEqual(['goto /docs', 'goto /docs']);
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

    expect(calls).toEqual(['goto /docs', 'goto /docs']);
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
    await page.goto('/docs');
    await page.evaluate(() => setTimeout(() => {
      throw new Error('the page\'s own');
    }));

    await expect.poll(() => problems).toEqual(['pageerror: the page\'s own']);
  });
});
