// Where Verify runs (docs/internal/figma/PLAN.md, F4), in any project the plugin is installed in: the site, the command Craft
// runs with there, an import's workspace and the Playwright that measures it. Pure: the file system and the
// environment come in as values and functions.

import { dirname, isAbsolute, join, resolve } from 'node:path';

/** The Node major version Verify's scripts need (top-level await, createRequire, Tailwind's and Playwright's packages). */
export const NODE_MAJOR = 20;

/**
 * @pre exists(path) tells whether path exists.
 * @post Returns the nearest folder from start up that holds a Craft project (its `craft` and `composer.json`), or null.
 */
export function siteRoot(start, exists) {
  for (let dir = resolve(start); ; dir = dirname(dir)) {
    if (exists(join(dir, 'craft')) && exists(join(dir, 'composer.json'))) {
      return dir;
    }
    if (dirname(dir) === dir) {
      return null;
    }
  }
}

/**
 * @pre env is the process environment; exists(path) tells whether path exists; onPath(command) whether a command runs.
 * @post Returns the command Craft runs with, as its words: FL_CRAFT's, else `ddev craft` in a DDEV project (its
 *       .ddev/config.yaml) where ddev runs, else `php craft`.
 */
export function craftCommand(site, env, exists, onPath) {
  const declared = (env.FL_CRAFT ?? '').trim();
  if (declared !== '') {
    return declared.split(/\s+/);
  }
  return exists(join(site, '.ddev', 'config.yaml')) && onPath('ddev') ? ['ddev', 'craft'] : ['php', 'craft'];
}

/**
 * @pre handle is a component handle.
 * @post Returns the import's workspace on this machine: FL_WORKSPACE (relative to the site, or absolute), else
 *       <site>/storage/fields-library/figma/<handle>, where figma/render writes under Craft's default storage.
 */
export function workspaceOf(site, handle, env) {
  const declared = (env.FL_WORKSPACE ?? '').trim();
  if (declared !== '') {
    return isAbsolute(declared) ? declared : join(site, declared);
  }
  return join(site, 'storage', 'fields-library', 'figma', handle);
}

/**
 * @pre resolvable(dir) tells whether @playwright/test resolves from dir.
 * @post Returns the folder Playwright is taken from: the site's (its devDependencies), else the plugin's tests/e2e (the
 *       plugin's own checkout); null when neither has it.
 */
export function playwrightDir(site, plugin, resolvable) {
  return [site, join(plugin, 'tests', 'e2e')].find((dir) => resolvable(dir)) ?? null;
}

/**
 * @pre version is a Node version string (v26.12.1).
 * @post Returns whether it is NODE_MAJOR or later.
 */
export function nodeSupported(version) {
  return Number.parseInt(String(version).replace(/^v/, ''), 10) >= NODE_MAJOR;
}
