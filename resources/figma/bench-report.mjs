// The bench's table (bin/figma-bench): for every fixture workspace, its fidelity (nodes within tolerance, look and
// focus checks that hold, differing pixels at rest, on hover, per tab, per item hover, per preset and with a phone menu
// open; the layout problems of the range check, docs/figma/CONTRACTS.md §8) and its issue counts per module, the design
// contract's included, against the baseline (bench.mjs), and against the fidelity targets, with the causes its
// fixture.json writes for the ones it misses. With --save, the baseline becomes this run. Exits 1 when a fixture lost
// nodes within tolerance, gained differing pixels, look or focus checks, range problems, errors or contract issues, so
// a regression is visible, or misses a target with no cause written, or past the pixel limit.
//
// Usage: node bench-report.mjs <bench dir> <baseline json> [--save]

import { existsSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { compare, measure, targets } from './bench.mjs';

const [, , benchDir, baselineFile, flag] = process.argv;
const read = (file) => JSON.parse(readFileSync(file, 'utf8'));
const baseline = existsSync(baselineFile) ? read(baselineFile) : { fixtures: {} };
const run = { fixtures: {} };
let regressed = false;
let missed = false;
const causes = [];

const pad = (s, n) => String(s).padEnd(n);

console.log(pad('fixture', 20) + pad('nodes ok', 12) + pad('looks ok', 12) + pad('focus ok', 12) + pad('pixels off', 13) + pad('on hover', 11) + pad('tabs', 9) + pad('items', 9) + pad('presets', 10) + pad('menu', 9) + pad('range', 8) + pad('issues i/w/e', 16) + pad('targets', 30) + 'vs baseline');
for (const name of readdirSync(benchDir).sort()) {
  const dir = join(benchDir, name);
  if (!existsSync(join(dir, 'verify/fidelity.json'))) {
    continue;
  }
  const issues = ['structure', 'styles', 'content'].flatMap((doc) => read(join(dir, `${doc}.json`)).issues);
  const result = measure(read(join(dir, 'verify/fidelity.json')), issues);
  run.fixtures[name] = result;
  const { change, regressed: worse } = compare(result, baseline.fixtures[name]);
  regressed = regressed || worse;
  const known = existsSync(join(dir, 'fixture.json')) ? read(join(dir, 'fixture.json')).known ?? {} : {};
  const goal = targets(result, known);
  missed = missed || goal.missed.length > 0;
  causes.push(...goal.known.map((key) => `  ${name} ${key}: ${known[key]}`), ...goal.stale.map((key) => `  ${name} ${key}: met, its cause is no longer needed`));
  const met = goal.missed.length > 0 ? `MISSED ${goal.missed.join('; ')}` : goal.known.length > 0 ? `known ${goal.known.join(', ')}` : 'ok';
  console.log(pad(name, 20) + pad(`${result.withinTolerance}/${result.nodes}`, 12) + pad(result.looks === null ? '—' : `${result.looksWithin}/${result.looks}`, 12) + pad(result.focus === null ? '—' : `${result.focusWithin}/${result.focus}`, 12) + pad(`${result.pixelsDiffering} %`, 13) + pad(result.hoverPixelsDiffering === null ? '—' : `${result.hoverPixelsDiffering} %`, 11) + pad(result.tabPixelsDiffering === null ? '—' : `${result.tabPixelsDiffering} %`, 9) + pad(result.itemPixelsDiffering === null ? '—' : `${result.itemPixelsDiffering} %`, 9) + pad(result.presetPixelsDiffering === null ? '—' : `${result.presetPixelsDiffering} %`, 10) + pad(result.menuPixelsDiffering === null ? '—' : `${result.menuPixelsDiffering} %`, 9) + pad(result.rangeProblems === null ? '—' : result.rangeProblems, 8) + pad(`${result.issues.info}/${result.issues.warning}/${result.issues.error}`, 16) + pad(met, 30) + change);
}
if (causes.length > 0) {
  console.log(`\ntargets missed for a written cause (fixture.json known):\n${causes.join('\n')}`);
}

if (flag === '--save') {
  writeFileSync(baselineFile, JSON.stringify(run, null, 2) + '\n');
  console.log(`baseline saved: ${baselineFile}`);
} else if (regressed || missed) {
  process.exit(1);
}
