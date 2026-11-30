#!/usr/bin/env node
// Writes src/brand/font-metrics.json: the metrics of every Google Fonts family and of the system fonts a fallback is
// built on (Arial, Times New Roman, Courier New), from @capsizecss/metrics, the data next/font and Fontaine use. Per
// family, of its regular style: [category, unitsPerEm, ascent, descent, lineGap, xWidthAvg of its latin subset].
// FontFallback.php reads it to size each Brand font's fallback (docs/specs/P4-BRAND.md §6).
//
// Usage: node scripts/build-font-metrics.mjs [--check]   (--check: exit 1 when the file is not what it would write)
import { readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const out = resolve(root, 'src/brand/font-metrics.json');
const version = JSON.parse(readFileSync(require.resolve('@capsizecss/metrics/package.json'), 'utf8')).version;
const { entireMetricsCollection } = require('@capsizecss/metrics/entireMetricsCollection');

const fonts = {};
for (const metrics of Object.values(entireMetricsCollection)) {
  fonts[metrics.familyName] = [
    metrics.category,
    metrics.unitsPerEm,
    metrics.ascent,
    metrics.descent,
    metrics.lineGap,
    metrics.subsets?.latin?.xWidthAvg ?? metrics.xWidthAvg,
  ];
}
const families = Object.keys(fonts).sort((a, b) => (a < b ? -1 : a > b ? 1 : 0));
const text = [
  '{',
  `  "source": "@capsizecss/metrics ${version} (MIT): [category, unitsPerEm, ascent, descent, lineGap, xWidthAvg]",`,
  '  "fonts": {',
  families.map((family) => `    ${JSON.stringify(family)}: ${JSON.stringify(fonts[family])}`).join(',\n'),
  '  }',
  '}',
  '',
].join('\n');

if (process.argv.includes('--check')) {
  let current = '';
  try {
    current = readFileSync(out, 'utf8');
  } catch {
    // A missing file is stale.
  }
  if (current !== text) {
    console.error('src/brand/font-metrics.json is stale: run node scripts/build-font-metrics.mjs');
    process.exit(1);
  }
  console.log(`src/brand/font-metrics.json is current (${families.length} families).`);
} else {
  writeFileSync(out, text);
  console.log(`Wrote src/brand/font-metrics.json: ${families.length} families from @capsizecss/metrics ${version}.`);
}
