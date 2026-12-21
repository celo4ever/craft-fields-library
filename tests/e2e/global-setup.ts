import { execFileSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium, webkit, type BrowserType, type FullConfig, type FullProject } from '@playwright/test';
import { gotoFresh, retryNetworkChange } from './network-change';
import { siteRoot, siteUrl } from './site';

const here = dirname(fileURLToPath(import.meta.url));
const ENGINES: Readonly<Record<string, BrowserType>> = { chromium, webkit };

/**
 * @pre  DDEV runs the E2E fixture site at siteRoot (site.ts) and its single user is FL_E2E_USER (default 'admin');
 *       project is a configured project; record prints an environment event of the sign-in
 * @post path holds a logged-in CP session of that user, a new one, created through `craft users/impersonate` in the
 *       project's own engine and device profile (Craft binds a session to its user agent, so a session of one engine
 *       does not log another in)
 */
export async function signIn(project: FullProject, path: string, record: (event: string) => void): Promise<void> {
  const user = process.env.FL_E2E_USER ?? 'admin';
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
  retryNetworkChange(page, record);
  await gotoFresh(page, impersonation, 'the impersonation URL', record);
  await page.goto('/admin/dashboard');
  if (page.url().includes('/login')) {
    throw new Error(`Impersonation did not log ${project.name} in`);
  }
  mkdirSync(dirname(path), { recursive: true });
  await context.storageState({ path });
  await browser.close();
}

/**
 * @pre  as signIn()'s, for every configured project
 * @post .auth/admin.<project>.json holds a logged-in CP session for every configured project (Playwright hands
 *       global setup all of them, whichever --project a run selects): the session a context a spec opens itself takes
 *       through the project's storageState; each worker signs in on its own (test.ts)
 */
export default async function globalSetup(config: FullConfig): Promise<void> {
  for (const project of config.projects) {
    // A run's sign-in lost to the host's network change would lose the whole run: its retry is printed in the run's
    // log, which scripts/release-suite.sh lists with the specs' own.
    await signIn(project, resolve(here, `.auth/admin.${project.name}.json`), (event) => console.log(`environment, global setup in ${project.name}: ${event}`));
  }
}
