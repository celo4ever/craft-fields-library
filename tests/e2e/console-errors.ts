import type { Page } from '@playwright/test';

// What a spec counts as the page's errors, the same in every spec. A navigation that fails in Chromium leaves its own
// error page, where a spec's init script raises what that page denies it (its storage, before the harness retries a
// navigation the network change aborts): that is the navigation's, never the page's, so no spec counts it.
const BROWSER_ERROR_PAGE = 'chrome-error://';
const FAILED_RESOURCE = /Failed to load resource/;
const RECONCILE = 'Preview reconcile';

/**
 * @pre page is the spec's page, before the actions whose errors it collects.
 * @post Returns the list the page's errors are added to from now on, each `pageerror: <message>` or
 *       `<console type>: <text>`: every page error but one raised in Chromium's own error page, and every console error;
 *       with failedResources false, no resource that fails to load; with reconcile true, also the editor preview's
 *       «Preview reconcile» warnings.
 */
export function watchConsole(page: Page, options: { failedResources?: boolean; reconcile?: boolean } = {}): string[] {
  const { failedResources = true, reconcile = false } = options;
  const problems: string[] = [];
  page.on('pageerror', (error) => {
    if (!page.url().startsWith(BROWSER_ERROR_PAGE)) {
      problems.push(`pageerror: ${error.message}`);
    }
  });
  page.on('console', (message) => {
    const text = message.text();
    const error = message.type() === 'error' && (failedResources || !FAILED_RESOURCE.test(text));
    if (error || (reconcile && text.includes(RECONCILE))) {
      problems.push(`${message.type()}: ${text}`);
    }
  });
  return problems;
}
