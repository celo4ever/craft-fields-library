import { defineConfig, devices } from '@playwright/test';

// Editor v2 end-to-end tests (docs/specs/P4-CONTRACTS.md §9). They run on the host with Node 26 against the
// DDEV site; global-setup.ts logs the single Craft Solo user in through an impersonation URL.
export default defineConfig({
  testDir: './specs',
  // Where a run writes (traces, the audits' reports, the performance report): FL_E2E_OUTPUT, a relative one from this
  // folder, else test-results here. The release suite gives each of its steps a folder of its run's, outside the site's
  // synced tree, whose watcher would otherwise take every frame of the traces a step records until its worker stops.
  outputDir: process.env.FL_E2E_OUTPUT || undefined,
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [['list'], ['html', { open: 'never' }]],
  globalSetup: './global-setup.ts',
  use: {
    baseURL: process.env.FL_E2E_BASE_URL ?? 'https://fields-library.ddev.site',
    ignoreHTTPSErrors: true,
    trace: 'retain-on-failure',
  },
  // Chromium is the daily run; Firefox and WebKit run engines.json's spec files in the release gate, every spec in the
  // weekly full run (scripts/release-suite.sh [--full]) or on request (--project=firefox --project=webkit). Each project
  // logs in with its own engine (global-setup.ts).
  projects: [
    { name: 'chromium', use: { ...devices['Desktop Chrome'], viewport: { width: 1600, height: 1000 }, storageState: '.auth/admin.chromium.json' } },
    { name: 'firefox', use: { ...devices['Desktop Firefox'], viewport: { width: 1600, height: 1000 }, storageState: '.auth/admin.firefox.json' } },
    { name: 'webkit', use: { ...devices['Desktop Safari'], viewport: { width: 1600, height: 1000 }, storageState: '.auth/admin.webkit.json' } },
  ],
});
