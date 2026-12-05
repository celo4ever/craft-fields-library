// Fields Library's helper for the site's Vite dev server. The site's CSS reads the files the plugin exports
// (src/css/_fl-brand.css, _fl-safelist.txt, _fl-layers.css, _fl-sources.css) from what Project Config holds (the presets,
// the Brand and the page templates, config/project/fieldsLibrary/) and from the site's packages (fields-library/components/).
// A build exports them first; the dev server does it whenever those sources change, so a value saved in the editor shows
// on the site without `npm run build`. Plain ES module with Node's own modules only.

import { execFile } from 'node:child_process';
import { join, sep } from 'node:path';

// What the exports read, relative to the project root, and Craft's record of each Project Config change that reached
// the database (storage/config-deltas): a change from git (a pull, a checkout) reaches it only once craft up applies it.
const SOURCES = ['config/project/fieldsLibrary', 'fields-library/components', 'storage/config-deltas'];
// The exports the site's `npm run build` runs before Vite, in its order.
const EXPORTS = [['fields-library/brand/export'], ['fields-library/css/export']];
// A save writes several files at once (an import writes dozens): the exports run once they settle.
const SETTLE_MS = 300;

/**
 * @pre args is a command and its arguments; cwd the project root.
 * @post Resolves with whether the command exited 0 and its output (stdout, then stderr).
 * @param {string[]} args
 * @param {string} cwd
 * @returns {Promise<{ok: boolean, output: string}>}
 */
function exec(args, cwd) {
  return new Promise((resolve) => {
    execFile(args[0], args.slice(1), { cwd }, (error, stdout, stderr) => {
      resolve({ ok: error === null, output: `${stdout}${stderr}`.trim() });
    });
  });
}

/**
 * @pre Used as a plugin of the site's Vite config; the dev server runs where `craft` reaches the site (with DDEV, in
 *      its web container).
 * @post Under `vite` (serve) only: once a change under config/project/fieldsLibrary/, fields-library/components/ or
 *       storage/config-deltas/ settles, runs the Brand and CSS exports in order, then reloads the pages the dev server
 *       serves; an export that wrote its files though some presets do not compile is a warning naming them; a failed
 *       export is logged with its command and output, the next ones skipped, and the server keeps running. A change
 *       while the exports run makes them run once more after.
 * @param {{craft?: string[], root?: string, run?: (args: string[], cwd: string) => Promise<{ok: boolean, output: string}>}} [options]
 *        craft: the command that runs Craft's console; root: the project root, Vite's by default; run: how a command
 *        runs (the tests pass their own).
 * @returns {import('vite').Plugin}
 */
export function fieldsLibraryDev({ craft = ['php', 'craft'], root, run = exec } = {}) {
  return {
    name: 'fields-library:dev-presets',
    apply: 'serve',
    configureServer(server) {
      const base = root ?? server.config.root;
      const sources = SOURCES.map((dir) => join(base, dir));
      const logger = server.config.logger;
      let timer = null;
      let running = false;
      let again = false;

      const exportAll = async () => {
        for (const command of EXPORTS) {
          const args = [...craft, ...command];
          const { ok, output } = await run(args, base);
          // css/export writes its files and still exits 1 when a preset does not compile (a token the Brand lacks):
          // the site's CSS follows, and those presets are named.
          if (!ok && /^Wrote /m.test(output)) {
            const problems = output.split('\n').filter((line) => line.startsWith('Does not compile')).join('\n');
            logger.warn(`[fields-library] ${args.join(' ')} wrote the site's CSS sources, but some presets do not compile:\n${problems}`, { timestamp: true });
            continue;
          }
          if (!ok) {
            logger.error(`[fields-library] ${args.join(' ')} failed, so the site's CSS keeps its last export:\n${output}`, { timestamp: true });

            return;
          }
        }
        logger.info('[fields-library] presets and Brand exported for the site\'s CSS', { timestamp: true });
        server.ws.send({ type: 'full-reload' });
      };
      const settle = async () => {
        if (running) {
          again = true;

          return;
        }
        running = true;
        await exportAll();
        running = false;
        if (again) {
          again = false;
          await settle();
        }
      };
      const changed = (file) => {
        if (!sources.some((dir) => file === dir || file.startsWith(dir + sep))) {
          return;
        }
        clearTimeout(timer);
        timer = setTimeout(settle, SETTLE_MS);
      };

      server.watcher.add(sources);
      for (const event of ['add', 'change', 'unlink']) {
        server.watcher.on(event, changed);
      }
    },
  };
}
