// The browser smoke of a test site (bin/test-sites): each page opened in Chromium at 1280 px, its console errors and
// uncaught exceptions collected, the texts it must hold looked for (hidden ones count: a closed tab still renders), a
// full-page screenshot kept. Prints the results as JSON; exits 1 when a page failed.
//
// Usage: node tests/e2e/smoke-site.mjs <base url> <screenshot folder> '[{"path": "/", "expect": ["…"]}, …]'
import { mkdirSync } from 'node:fs';
import { chromium } from 'playwright';

const [, , baseURL, outDir, spec] = process.argv;
const pages = JSON.parse(spec);
mkdirSync(outDir, { recursive: true });
const browser = await chromium.launch();
const results = [];
for (const { path, expect = [] } of pages) {
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 }, ignoreHTTPSErrors: true });
  const errors = [];
  page.on('console', (message) => message.type() === 'error' && errors.push(message.text()));
  page.on('pageerror', (error) => errors.push(String(error)));
  const response = await page.goto(new URL(path, baseURL).href, { waitUntil: 'networkidle' });
  const text = await page.evaluate(() => document.body.textContent ?? '');
  const missing = expect.filter((needle) => !text.includes(needle));
  const screenshot = `${outDir}/${path.replace(/^\/+|\/+$/g, '').replace(/[^a-z0-9]+/gi, '_') || 'home'}.png`;
  await page.screenshot({ path: screenshot, fullPage: true });
  const status = response?.status() ?? 0;
  results.push({ path, status, errors, missing, screenshot, ok: status === 200 && errors.length === 0 && missing.length === 0 });
  await page.close();
}
await browser.close();
console.log(JSON.stringify(results, null, 1));
process.exit(results.every((result) => result.ok) ? 0 : 1);
