import { EventEmitter } from 'node:events';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fieldsLibraryDev } from '../../resources/build/dev-presets.js';

/**
 * @pre outcomes are the results the commands give, in turn (each {ok, output}; ok when they run out).
 * @post Returns a dev server stand-in rooted at /site with the plugin configured on it, the commands run and what
 *       it logged and sent.
 * @param {Array<{ok: boolean, output: string}>} [outcomes]
 * @param {Record<string, unknown>} [options]
 */
function serve(outcomes = [], options = {}) {
  const watcher = new EventEmitter();
  watcher.added = [];
  watcher.add = (paths) => watcher.added.push(...paths);
  const runs = [];
  const log = { info: [], warn: [], error: [] };
  const sent = [];
  const server = {
    config: { root: '/site', logger: { info: (m) => log.info.push(m), warn: (m) => log.warn.push(m), error: (m) => log.error.push(m) } },
    watcher,
    ws: { send: (payload) => sent.push(payload) },
  };
  const run = async (args, cwd) => {
    runs.push({ command: args.join(' '), cwd });

    return outcomes.shift() ?? { ok: true, output: '' };
  };
  const plugin = fieldsLibraryDev({ run, ...options });
  plugin.configureServer(server);

  return { plugin, watcher, runs, log, sent };
}

/**
 * @pre the fake timers run.
 * @post The settle delay has passed and the exports it started have finished.
 */
async function settled() {
  await vi.advanceTimersByTimeAsync(300);
}

describe('the dev server exports the site CSS\'s sources as they change (dev-presets)', () => {
  beforeEach(() => vi.useFakeTimers());
  afterEach(() => vi.useRealTimers());

  it('runs only under the dev server, and watches the presets\' Project Config and the site\'s packages', () => {
    const { plugin, watcher } = serve();

    expect(plugin.apply).toBe('serve');
    expect(watcher.added).toEqual(['/site/config/project/fieldsLibrary', '/site/fields-library/components', '/site/storage/config-deltas']);
  });

  it('runs the Brand and CSS exports once for a burst of saves, in the build\'s order, then reloads the page', async () => {
    const { watcher, runs, sent } = serve();
    watcher.emit('change', '/site/config/project/fieldsLibrary/componentPresets/home-header/default--a.yaml');
    watcher.emit('add', '/site/config/project/fieldsLibrary/brand.yaml');
    watcher.emit('unlink', '/site/fields-library/components/home-intro/presets/default.json');
    await settled();

    expect(runs).toEqual([
      { command: 'php craft fields-library/brand/export', cwd: '/site' },
      { command: 'php craft fields-library/css/export', cwd: '/site' },
    ]);
    expect(sent).toEqual([{ type: 'full-reload' }]);
  });

  it('exports once craft up applies a change from git: Craft records it in storage/config-deltas', async () => {
    const { watcher, runs, sent } = serve();
    watcher.emit('change', '/site/storage/config-deltas/delta.yaml');
    await settled();

    expect(runs.map((r) => r.command)).toEqual(['php craft fields-library/brand/export', 'php craft fields-library/css/export']);
    expect(sent).toEqual([{ type: 'full-reload' }]);
  });

  it('ignores every other file, a folder that only starts like a source among them', async () => {
    const { watcher, runs, sent } = serve();
    watcher.emit('change', '/site/src/css/_fl-safelist.txt');
    watcher.emit('change', '/site/config/project/project.yaml');
    watcher.emit('change', '/site/config/project/fieldsLibraryOld/a.yaml');
    await settled();

    expect(runs).toEqual([]);
    expect(sent).toEqual([]);
  });

  it('logs a failed export with its command and output, skips the rest and keeps serving', async () => {
    const { watcher, runs, log, sent } = serve([{ ok: false, output: 'Database connection failed' }]);
    watcher.emit('change', '/site/config/project/fieldsLibrary/brand.yaml');
    await settled();

    expect(runs.map((r) => r.command)).toEqual(['php craft fields-library/brand/export']);
    expect(log.error[0]).toContain('php craft fields-library/brand/export failed');
    expect(log.error[0]).toContain('Database connection failed');
    expect(sent).toEqual([]);

    watcher.emit('change', '/site/config/project/fieldsLibrary/brand.yaml');
    await settled();

    expect(runs).toHaveLength(3);
    expect(sent).toEqual([{ type: 'full-reload' }]);
  });

  it('reloads, with a warning naming them, when the CSS export wrote its files though some presets do not compile', async () => {
    const { watcher, runs, log, sent } = serve([
      { ok: true, output: '' },
      { ok: false, output: 'Presets 3, nodes 9, tokens 7\nWrote /site/src/css/_fl-safelist.txt\nDoes not compile: abc button: style.textStyle: Unknown value "h4"' },
    ]);
    watcher.emit('change', '/site/config/project/fieldsLibrary/componentPresets/nav/a.yaml');
    await settled();

    expect(runs).toHaveLength(2);
    expect(log.error).toEqual([]);
    expect(log.warn[0]).toContain('Does not compile: abc button');
    expect(sent).toEqual([{ type: 'full-reload' }]);
  });

  it('runs the exports once more for a change made while they run', async () => {
    let release;
    const gate = new Promise((resolve) => { release = resolve; });
    const watcher = new EventEmitter();
    watcher.add = () => {};
    const runs = [];
    const plugin = fieldsLibraryDev({ run: async (args) => { runs.push(args.join(' ')); if (runs.length === 1) await gate; return { ok: true, output: '' }; } });
    plugin.configureServer({ config: { root: '/site', logger: { info() {}, error() {} } }, watcher, ws: { send() {} } });

    watcher.emit('change', '/site/config/project/fieldsLibrary/a.yaml');
    await settled();
    watcher.emit('change', '/site/config/project/fieldsLibrary/b.yaml');
    await settled();
    expect(runs).toHaveLength(1);
    release();
    await vi.runAllTimersAsync();

    expect(runs).toEqual([
      'php craft fields-library/brand/export',
      'php craft fields-library/css/export',
      'php craft fields-library/brand/export',
      'php craft fields-library/css/export',
    ]);
  });

  it('runs Craft through the command and from the root it is given', async () => {
    const { watcher, runs } = serve([], { craft: ['ddev', 'craft'], root: '/elsewhere' });
    watcher.emit('change', '/elsewhere/fields-library/components/x/component.php');
    await settled();

    expect(runs[0]).toEqual({ command: 'ddev craft fields-library/brand/export', cwd: '/elsewhere' });
  });
});
