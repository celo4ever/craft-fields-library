import { execFileSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium, firefox, webkit, type BrowserType, type FullConfig } from '@playwright/test';
import { gotoFresh, retryNetworkChange } from './network-change';
import { siteRoot, siteUrl } from './site';

const here = dirname(fileURLToPath(import.meta.url));
const ENGINES: Readonly<Record<string, BrowserType>> = { chromium, firefox, webkit };

/**
 * @pre  DDEV runs the E2E fixture site at siteRoot (site.ts) and its single user is FL_E2E_USER
 *       (default 'admin')
 * @post .auth/admin.<project>.json holds a logged-in CP session for every configured project (Playwright hands
 *       global setup all of them, whichever --project a run selects), created through
 *       `craft users/impersonate` in that project's own engine and device profile (Craft binds a session to its
 *       user agent, so a session of one engine does not log another in)
 */
export default async function globalSetup(config: FullConfig): Promise<void> {
  const user = process.env.FL_E2E_USER ?? 'admin';
  mkdirSync(resolve(here, '.auth'), { recursive: true });
  for (const project of config.projects) {
    const baseURL = project.use.baseURL ?? siteUrl;
    // Each call a new impersonation URL: Craft deletes its token once used, so a retry takes a new one.
    const impersonation = (): string => {
      const output = execFileSync('ddev', ['craft', 'users/impersonate', user], { cwd: siteRoot, encoding: 'utf8' });
      const url = output.match(/https?:\/\/\S+/)?.[0];
      if (!url) {
        throw new Error(`No impersonation URL in: ${output}`);
      }
      return url.replace(/^https?:\/\/[^/]+/, baseURL);
    };
    const { viewport, userAgent, deviceScaleFactor, isMobile, hasTouch } = project.use;
    const browser = await ENGINES[project.use.browserName ?? 'chromium'].launch();
    const context = await browser.newContext({ viewport, userAgent, deviceScaleFactor, isMobile, hasTouch, ignoreHTTPSErrors: true, baseURL });
    const page = await context.newPage();
    // A run's sign-in lost to the host's network change would lose the whole run: its retry is printed in the run's
    // log, which scripts/release-suite.sh lists with the specs' own.
    const record = (event: string) => console.log(`environment, global setup in ${project.name}: ${event}`);
    retryNetworkChange(page, record);
    await gotoFresh(page, impersonation, 'the impersonation URL', record);
    await page.goto('/admin/dashboard');
    if (page.url().includes('/login')) {
      throw new Error(`Impersonation did not log ${project.name} in`);
    }
    await context.storageState({ path: resolve(here, `.auth/admin.${project.name}.json`) });
    await browser.close();
  }
}
