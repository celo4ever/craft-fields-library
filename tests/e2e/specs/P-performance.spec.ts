import { execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Page } from '../test';

// The performance budget (docs/specs/PERFORMANCE.md): each site page's server time, database queries, weight and Core
// Web Vitals, and the editor's load, against tests/perf/budgets.json. Read-only. Chromium only: a phone's network and
// CPU are emulated through CDP, which Firefox and WebKit do not have. Every run writes perf/report.json in its output
// folder; FL_PERF_MEASURE=1 only measures, to set the budgets from. Runs against the E2E fixture site
// (tests/e2e/README.md): `questions()`'s `ddev mysql` assumes it is invoked from inside that site's own nested plugin
// checkout, same as README.md's documented way to run this suite there.
const here = dirname(fileURLToPath(import.meta.url));
// The site under test: the fixture checkout the run points at, else the one this plugin sits in.
const siteRoot = process.env.FL_E2E_SITE_ROOT ?? resolve(here, '../../../../..');
const BUDGETS = JSON.parse(readFileSync(resolve(here, '../../perf/budgets.json'), 'utf8'));
const MEASURE_ONLY = process.env.FL_PERF_MEASURE === '1';

const PAGES = ['/fixture-kit'];
const EDITORS: Readonly<Record<string, string>> = {
  library: '/admin/fields-library/presets/hero/de2cb205-d3a0-4dca-8ebd-d0872887cdf7',
  import: '/admin/fields-library/imports/KrkP1G5sLn8BNfmwEgMTyo/area-comparison/54b9cbe5-47e1-48d0-87c6-ce514e0119b4',
};
// Lighthouse's mobile run: a slow 4G network and a CPU four times slower than the host's.
const SLOW_4G = { offline: false, latency: 150, downloadThroughput: (1638.4 * 1024) / 8, uploadThroughput: (750 * 1024) / 8 };
const RUNS = 5;

const report: Record<string, Record<string, unknown>> = {};

// It measures what a phone downloads, Google's compressed font stylesheet included, and the editor's preview with the
// script it loads, so it asks the internet itself (test.ts).
test.use({ remoteCopies: false });

test.skip(({ browserName }) => browserName !== 'chromium', 'CDP emulation is Chromium only');
test.describe.configure({ mode: 'serial' });

test.afterAll(({}, testInfo) => {
  const file = resolve(testInfo.project.outputDir, 'perf', 'report.json');
  mkdirSync(dirname(file), { recursive: true });
  writeFileSync(file, JSON.stringify(report, null, 2) + '\n');
});

/**
 * @pre values is not empty.
 * @post Returns their median.
 */
function median(values: number[]): number {
  const sorted = [...values].sort((a, b) => a - b);
  const mid = Math.floor(sorted.length / 2);
  return sorted.length % 2 === 1 ? (sorted[mid] as number) : ((sorted[mid - 1] as number) + (sorted[mid] as number)) / 2;
}

/**
 * @pre the budget names key's limit (the path within budgets.json), or MEASURE_ONLY.
 * @post Records value against its limit in the report and, unless MEASURE_ONLY, expects it within the limit.
 */
function check(key: string, value: number): void {
  const limit = key.split('.').reduce<unknown>((node, part) => (node as Record<string, unknown> | undefined)?.[part], BUDGETS) as number | undefined;
  const [group, ...rest] = key.split('.');
  report[group as string] = { ...(report[group as string] ?? {}), [rest.join('.')]: { value: Math.round(value * 1000) / 1000, limit: limit ?? null } };
  if (!MEASURE_ONLY) {
    expect(limit, `${key} has no budget`).toBeDefined();
    expect(value, `${key}: ${value} over its budget of ${limit}`).toBeLessThanOrEqual(limit as number);
  }
}

/**
 * @pre DDEV runs the site.
 * @post Returns the database server's count of statements so far.
 */
function questions(): number {
  const out = execFileSync('ddev', ['mysql', '-N', '-e', "SHOW GLOBAL STATUS LIKE 'Questions'"], { cwd: siteRoot, encoding: 'utf8' });
  return Number(out.trim().split(/\s+/)[1]);
}

/**
 * @pre page is open.
 * @post Resolves once its fonts are loaded and its network is quiet.
 */
async function settle(page: Page): Promise<void> {
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
}

/**
 * @pre the page is open at the top.
 * @post The page is scrolled to its end a screen at a time, so every lazy image has loaded, and settled.
 */
async function scrollThrough(page: Page): Promise<void> {
  await page.evaluate(async () => {
    for (let y = 0; y < document.documentElement.scrollHeight; y += window.innerHeight / 2) {
      window.scrollTo(0, y);
      await new Promise((r) => setTimeout(r, 60));
    }
  });
  await settle(page);
}

/**
 * @pre none.
 * @post Returns the pages measured.
 */
function pages(): Array<[string, string]> {
  return PAGES.map((path): [string, string] => [path, path]);
}

test('each page answers within its server time and its database queries', async ({ page, request }) => {
  test.setTimeout(300_000);
  // The count read itself is a statement or two of the server's: measured once, taken off every count.
  const first = questions();
  const overhead = questions() - first;
  for (const [key, path] of pages()) {
    await request.get(path);
    const counts: number[] = [];
    for (let i = 0; i < 2; i++) {
      const before = questions();
      await request.get(path);
      counts.push(questions() - before - overhead);
    }
    check(`pages.${key}.queries`, Math.min(...counts));

    const times: number[] = [];
    await page.goto(path);
    for (let i = 0; i < RUNS; i++) {
      await page.goto(path);
      times.push(await page.evaluate(() => {
        const nav = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming;
        return nav.responseStart - nav.requestStart;
      }));
    }
    check(`pages.${key}.serverMs`, median(times));
  }
});

test('each page weighs within its budget on load and scrolled through, at 375 and 1280 px', async ({ page }) => {
  test.setTimeout(300_000);
  const cdp = await page.context().newCDPSession(page);
  await cdp.send('Network.enable');
  await cdp.send('Network.setCacheDisabled', { cacheDisabled: true });
  let bytes = 0;
  page.on('requestfinished', (request) => {
    void request.sizes().then((sizes) => (bytes += sizes.responseBodySize + sizes.responseHeadersSize), () => undefined);
  });
  for (const [key, path] of pages()) {
    for (const width of [375, 1280]) {
      await page.setViewportSize({ width, height: 900 });
      bytes = 0;
      await page.goto(path);
      await settle(page);
      check(`pages.${key}.weightKb.${width}.load`, bytes / 1024);
      await scrollThrough(page);
      check(`pages.${key}.weightKb.${width}.full`, bytes / 1024);
    }
  }
});

test('each page paints its largest content within 2.5 s on a phone\'s network and CPU, and does not shift', async ({ page }) => {
  test.setTimeout(300_000);
  const cdp = await page.context().newCDPSession(page);
  await cdp.send('Network.enable');
  await cdp.send('Network.setCacheDisabled', { cacheDisabled: true });
  for (const [key, path] of pages()) {
    for (const width of [375, 1280]) {
      const phone = width === 375;
      await cdp.send('Network.emulateNetworkConditions', phone ? SLOW_4G : { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
      await cdp.send('Emulation.setCPUThrottlingRate', { rate: phone ? 4 : 1 });
      await page.setViewportSize({ width, height: 900 });
      await page.goto(path, { timeout: 120_000 });
      await settle(page);
      const vitals = await page.evaluate(() => new Promise<{ lcp: number; cls: number }>((done) => {
        let lcp = 0;
        let cls = 0;
        new PerformanceObserver((list) => list.getEntries().forEach((entry) => (lcp = entry.startTime))).observe({ type: 'largest-contentful-paint', buffered: true });
        new PerformanceObserver((list) => list.getEntries().forEach((entry) => {
          const shift = entry as PerformanceEntry & { value: number; hadRecentInput: boolean };
          if (!shift.hadRecentInput) cls += shift.value;
        })).observe({ type: 'layout-shift', buffered: true });
        setTimeout(() => done({ lcp, cls }), 1000);
      }));
      if (phone) {
        check(`pages.${key}.lcpMs375`, vitals.lcp);
      }
      check(`pages.${key}.cls.${width}`, vitals.cls);
    }
  }
  await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
  await cdp.send('Emulation.setCPUThrottlingRate', { rate: 1 });
});

test('the editor is ready, its preview rendered, within its budget', async ({ page }) => {
  test.setTimeout(300_000);
  for (const [key, url] of Object.entries(EDITORS)) {
    const ready: number[] = [];
    const preview: number[] = [];
    for (let i = 0; i <= RUNS; i++) {
      await page.goto(url);
      await page.locator('iframe[data-fl-frame].is-ready').waitFor({ timeout: 30_000 });
      const at = await page.evaluate(() => performance.now());
      const frame = page.frames().find((f) => f.url().includes('/fields-library/preview'));
      const server = frame === undefined ? null : await frame.evaluate(() => {
        const nav = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming | undefined;
        return nav === undefined ? null : nav.responseStart - nav.requestStart;
      });
      // The first load warms the server's caches.
      if (i > 0) {
        ready.push(at);
        if (server !== null) preview.push(server);
      }
    }
    check(`editor.${key}.readyMs`, median(ready));
    if (preview.length > 0) {
      check(`editor.${key}.previewMs`, median(preview));
    }
  }
});
