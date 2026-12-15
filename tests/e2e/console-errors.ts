import type { Page } from '@playwright/test';

// What a spec counts as the page's errors, the same in every spec. Firefox logs a font download it cancels because
// the page navigates away as a console error (NS_BINDING_ABORTED, status 2152398850), and a navigation that fails in
// Chromium leaves its own error page, where a spec's init script raises what that page denies it (its storage, before
// the harness retries a navigation the network change aborts): both are the navigation's, never the page's, so no
// spec counts them.
const NAVIGATION_ABORT = /status=2152398850/;
const BROWSER_ERROR_PAGE = 'chrome-error://';
const FAILED_RESOURCE = /Failed to load resource/;
const RECONCILE = 'Preview reconcile';

/**
 * @pre page is the spec's page, before the actions whose errors it collects.
 * @post Returns the list the page's errors are added to from now on, each `pageerror: <message>` or
 *       `<console type>: <text>`: every page error but one raised in Chromium's own error page, and every console error
 *       but a font download Firefox cancels on a navigation; with failedResources false, no resource that fails to load
 *       either; with reconcile true, also the editor preview's «Preview reconcile» warnings.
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
    const error = message.type() === 'error' && !NAVIGATION_ABORT.test(text) && (failedResources || !FAILED_RESOURCE.test(text));
    if (error || (reconcile && text.includes(RECONCILE))) {
      problems.push(`${message.type()}: ${text}`);
    }
  });
  return problems;
}
