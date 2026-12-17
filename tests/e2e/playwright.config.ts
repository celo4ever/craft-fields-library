import { execFileSync } from 'node:child_process';
import { realpathSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig, devices } from '@playwright/test';
import { siteRoot, siteUrl } from './site';

const here = dirname(fileURLToPath(import.meta.url));

/**
 * @pre  path is a folder.
 * @post Returns the commit its git checkout holds and whether a tracked file differs from it, or null when it is none.
 */
function checkout(path: string): { sha: string; dirty: boolean } | null {
  try {
    const git = (...args: string[]): string => execFileSync('git', ['-C', path, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
    return { sha: git('rev-parse', 'HEAD'), dirty: git('status', '--porcelain', '--untracked-files=no') !== '' };
  } catch {
    return null;
  }
}

/**
 * @pre  siteRoot is a Craft site's checkout.
 * @post Returns the folder the site loads the plugin from, or null when it has none.
 */
function sitePlugin(): string | null {
  try {
    return realpathSync(join(siteRoot, 'vendor/celo4ever/craft-fields-library'));
  } catch {
    return null;
  }
}

const sitePluginRoot = sitePlugin();

/**
 * @pre  path is a folder.
 * @post Returns the commit its notes checkout holds, the tree of its fixtures/ and whether fixtures/ has uncommitted
 *       changes, or null when it is no checkout or holds no fixtures/.
 */
function notesCheckout(path: string): { sha: string; fixtures: string; dirty: boolean } | null {
  try {
    const git = (...args: string[]): string => execFileSync('git', ['-C', path, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
    return { sha: git('rev-parse', 'HEAD'), fixtures: git('rev-parse', 'HEAD:fixtures'), dirty: git('status', '--porcelain', '--', 'fixtures') !== '' };
  } catch {
    return null;
  }
}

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
  // A test.only would run that test alone and leave the rest of its file unrun, so a proof of the file would pass short.
  forbidOnly: true,
  reporter: [['list'], ['html', { open: 'never' }]],
  // The run's report records the commits it ran: the specs' checkout and the plugin the site loads (specs-for.mjs
  // --proof reads both), so a PR's browser proof is read from the run, never claimed beside it; and the fixture's other
  // two checkouts, which fixture.json pins: the site's commit (its tree always holds the seed's changes) and the notes'
  // fixtures/ tree the seed and the specs read.
  metadata: {
    specsSha: checkout(resolve(here, '../..')),
    siteSha: sitePluginRoot ? checkout(sitePluginRoot) : null,
    fixtureSite: checkout(siteRoot)?.sha ?? null,
    fixtureNotes: sitePluginRoot ? notesCheckout(join(sitePluginRoot, 'docs/internal')) : null,
  },
  globalSetup: './global-setup.ts',
  use: {
    baseURL: siteUrl,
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
