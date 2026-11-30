/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { gzipSync } from 'node:zlib';
import { describe, expect, it } from 'vitest';

// The editor bundle's budget (docs/specs/PERFORMANCE.md): what each CP page loads, its entry module with every chunk it
// imports and their CSS, gzipped, against tests/perf/budgets.json. The committed bundle is the build of the sources
// (the CI checks it), so this measures what a site serves. axe-core, which the Brand page loads only to check
// contrast, is no part of a page's load.
const bundle = resolve(__dirname, '../../../src/assetbundles/editor');
const manifest: Record<string, { file: string; isEntry?: boolean; imports?: string[]; css?: string[] }> = JSON.parse(readFileSync(resolve(bundle, '.vite/manifest.json'), 'utf8'));
const budgets: Record<string, number> = JSON.parse(readFileSync(resolve(__dirname, '../../../tests/perf/budgets.json'), 'utf8')).bundleGzipKb;

/**
 * @pre key is a manifest key.
 * @post Returns the files a page loads for it: its module, its CSS and those of every chunk it imports, once each.
 */
function files(key: string, seen: Set<string> = new Set()): string[] {
  const chunk = manifest[key];
  if (chunk === undefined || seen.has(key)) {
    return [];
  }
  seen.add(key);
  return [...new Set([chunk.file, ...(chunk.css ?? []), ...(chunk.imports ?? []).flatMap((imported) => files(imported, seen))])];
}

const entries = Object.entries(manifest)
  .filter(([, chunk]) => chunk.isEntry === true)
  .map(([key]) => ({ key, name: key.startsWith('frame/') ? 'frame' : (key.split('/')[1] as string) }));

describe('the editor bundle stays within its budget', () => {
  it('has a budget for every page entry', () => {
    expect(entries.map((e) => e.name).sort()).toEqual(Object.keys(budgets).sort());
  });

  it.each(entries)('$name loads within its gzipped budget', ({ key, name }) => {
    const kb = files(key).reduce((sum, file) => sum + gzipSync(readFileSync(resolve(bundle, file))).length, 0) / 1024;
    expect(kb, `${name}: ${kb.toFixed(1)} KB gzipped`).toBeLessThanOrEqual(budgets[name] as number);
  });
});
