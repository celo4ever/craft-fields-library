// Verify an import (docs/internal/figma/PLAN.md §3) in any project: renders its package from the workspace without installing
// it (figma/render, where Craft runs), then measures the render against its Figma versions in a browser (shoot.mjs,
// where the browsers are), in Chromium unless --engine names firefox or webkit. Writes the workspace's
// verify/fidelity.json, render-<bp>.png and diff-<bp>.png. Run from the project: bin/figma-verify (vendor/bin in a
// project) starts it with the Node on the PATH. Where each part comes from is verify-env.mjs's. It exits with the
// shooter's status: 69 when the render's fonts or stylesheets did not load, which it says, and nothing is measured.
//
// Usage: figma-verify <handle> [--engine=chromium|firefox|webkit] [--brand=<Brand file>]

import { existsSync, readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { NODE_MAJOR, craftCommand, nodeSupported, playwrightDir, siteRoot, workspaceOf } from './verify-env.mjs';

const USAGE = 'usage: figma-verify <handle of an import, or of a button or link set> [--engine=chromium|firefox|webkit] [--brand=<Brand file>]';
const [handle, ...options] = process.argv.slice(2);
let engine = 'chromium';
let brand = null;
for (const option of options) {
  if (option.startsWith('--engine=')) {
    engine = option.slice('--engine='.length);
  } else if (option.startsWith('--brand=')) {
    brand = option;
  } else {
    console.error(USAGE);
    process.exit(64);
  }
}
if (!handle || !['chromium', 'firefox', 'webkit'].includes(engine)) {
  console.error(USAGE);
  process.exit(64);
}
if (!nodeSupported(process.version)) {
  console.error(`figma-verify needs Node ${NODE_MAJOR} or later; this is ${process.version}.`);
  process.exit(69);
}

const plugin = dirname(dirname(dirname(fileURLToPath(import.meta.url))));
const site = siteRoot(process.cwd(), existsSync);
if (site === null) {
  console.error('figma-verify runs from a Craft project: no folder from here up holds its craft and composer.json.');
  process.exit(66);
}
const onPath = (command) => spawnSync('sh', ['-c', `command -v ${command}`], { stdio: 'ignore' }).status === 0;
const craft = craftCommand(site, process.env, existsSync, onPath);
// With DDEV's mutagen, the files the container writes reach the host only once synced.
const sync = () => {
  if (craft[0] === 'ddev') {
    spawnSync('ddev', ['mutagen', 'sync'], { cwd: site, stdio: 'ignore' });
  }
};

sync();
const render = spawnSync(craft[0], [...craft.slice(1), 'fields-library/figma/render', handle, ...(brand === null ? [] : [brand])], { cwd: site, stdio: 'inherit' });
if (render.status !== 0) {
  process.exit(render.status ?? 1);
}
sync();

const playwright = playwrightDir(site, plugin, (dir) => {
  try {
    createRequire(join(dir, 'package.json')).resolve('@playwright/test');
    return true;
  } catch {
    return false;
  }
});
if (playwright === null) {
  console.warn([
    `Rendered ${handle}, not measured: @playwright/test is not installed for this project. To measure it here:`,
    '  npm install --save-dev @playwright/test',
    `  npx playwright install ${engine}`,
    "Or measure the installed import in the CP: its review page's «Check automatically».",
  ].join('\n'));
  process.exit(0);
}
const workspace = workspaceOf(site, handle, process.env);
// A button or link set renders its style presets alone (figma/render: kind styles), measured against their variants.
const kind = JSON.parse(readFileSync(join(workspace, 'verify', 'meta.json'), 'utf8')).kind ?? 'component';
const shooter = kind === 'styles' ? 'specimens.mjs' : 'shoot.mjs';
const shoot = spawnSync(process.execPath, [join(plugin, 'resources', 'figma', shooter), workspace, playwright, engine], { cwd: site, stdio: 'inherit' });
process.exit(shoot.status ?? 1);
