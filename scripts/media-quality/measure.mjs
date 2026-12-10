#!/usr/bin/env node
/**
 * Measures which WebP quality keeps each class of image indistinguishable from its source: every image of a corpus is
 * encoded through Craft's own transforms (encode.php, in a DDEV Craft site's container) at each width of the ladder
 * and each quality, decoded with libwebp's dwebp and scored with SSIMULACRA2 on this host against the pixels Craft
 * delivers losslessly (its WebP at quality 100, decoded the same way). A class's quality is the lowest at which every
 * one of its images scores at least the threshold at every width, its worst image deciding, never the average; the
 * report gives it at 90 ("visually lossless": not told apart in a flicker test at 1:1), 85 ("excellent": not told
 * apart flipping in place at 1:1, the threshold AssetView's qualities meet) and 80 ("very high": side by side). A
 * JPEG is a photo, anything else a graphic. An image in the corpus's stress/ folder is a stress test, a case built to
 * be the worst: it is reported on its own and decides no class.
 *
 * Writes results.json (every scored encode, the sources, the cost) and report.md to <out>. The work folder is the
 * site's storage/media-quality, which Mutagen syncs (the fixture site keeps storage/runtime in its container); each
 * image's files are removed once scored.
 *
 *   node scripts/media-quality/measure.mjs <corpus> <site> [<out>]
 */
import { execFile } from 'node:child_process';
import { cpSync, mkdirSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { availableParallelism } from 'node:os';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { promisify } from 'node:util';

const run = promisify(execFile);
export const THRESHOLD = 85;
const THRESHOLDS = [90, 85, 80];
const WORK = 'storage/media-quality';
const COST_WIDTHS = [2560, 2880, 3840];
const ENCODERS = 2;

/**
 * @pre rows are scored encodes {image, class, width, q, sharp, score}.
 * @post For each class and sharp YUV setting, in that order, the lowest quality at which every image of the class
 *       scores at least threshold at every width it was measured at, and its worst image there; where no quality
 *       does, q is null and worst is the image and width whose best score is lowest, with that score.
 * @param {Array<{image: string, class: string, width: number, q: number, sharp: boolean, score: number}>} rows
 * @param {number} [threshold]
 * @returns {Array<{class: string, sharp: boolean, q: number | null, worst: {image: string, width: number, score: number}}>}
 */
export function lowestQuality(rows, threshold = THRESHOLD) {
  const groups = Map.groupBy(rows, (row) => `${row.class}|${row.sharp}`);

  return [...groups.keys()].sort().map((key) => {
    const group = groups.get(key) ?? [];
    const pairs = Map.groupBy(group, (row) => `${row.image}|${row.width}`);
    const qualities = [...new Set(group.map((row) => row.q))].sort((a, b) => a - b);
    const { class: kind, sharp } = group[0];
    for (const q of qualities) {
      const at = [...pairs.values()].map((pair) => pair.find((row) => row.q === q));
      if (at.every((row) => row !== undefined && row.score >= threshold)) {
        const worst = at.reduce((low, row) => (row.score < low.score ? row : low));
        return { class: kind, sharp, q, worst: { image: worst.image, width: worst.width, score: worst.score } };
      }
    }
    const best = [...pairs.values()].map((pair) => pair.reduce((high, row) => (row.score > high.score ? row : high)));
    const worst = best.reduce((low, row) => (row.score < low.score ? row : low));
    return { class: kind, sharp, q: null, worst: { image: worst.image, width: worst.width, score: worst.score } };
  });
}

/**
 * @pre tasks are functions returning promises; limit ≥ 1.
 * @post Runs them, at most limit at once, and resolves to their results in order.
 * @template T
 * @param {Array<() => Promise<T>>} tasks
 * @param {number} limit
 * @returns {Promise<T[]>}
 */
async function pool(tasks, limit) {
  const results = new Array(tasks.length);
  let next = 0;
  const worker = async () => {
    while (next < tasks.length) {
      const index = next++;
      results[index] = await tasks[index]();
    }
  };
  await Promise.all(Array.from({ length: Math.min(limit, tasks.length) }, worker));
  return results;
}

/**
 * @pre site is a DDEV Craft site with encode.php under its WORK folder; args are encode.php's arguments.
 * @post The JSON lines encode.php printed, parsed.
 * @param {string} site
 * @param {string[]} args
 * @returns {Promise<Array<Record<string, any>>>}
 */
async function encode(site, args) {
  const { stdout } = await run('ddev', ['exec', 'php', `${WORK}/encode.php`, ...args], { cwd: site, maxBuffer: 64 * 1024 * 1024 });
  return stdout.split('\n').filter((line) => line.startsWith('{')).map((line) => JSON.parse(line));
}

/**
 * @pre reference is a PNG; file a WebP or an image ssimulacra2 reads; scratch a path to write a PNG to.
 * @post SSIMULACRA2's score of file against reference, a WebP decoded with dwebp first.
 * @param {string} reference
 * @param {string} file
 * @param {string} scratch
 * @returns {Promise<number>}
 */
async function score(reference, file, scratch) {
  let distorted = file;
  if (file.endsWith('.webp')) {
    await run('dwebp', ['-quiet', file, '-o', scratch]);
    distorted = scratch;
  }
  const { stdout } = await run('ssimulacra2', [reference, distorted]);
  if (distorted === scratch) {
    rmSync(scratch);
  }
  return Number.parseFloat(stdout);
}

/**
 * @pre corpus is a folder of images in subfolders; site a DDEV Craft site.
 * @post Every image encoded and scored, its work files removed: the sources, the scored WebP and own-format rows.
 * @param {string} corpus
 * @param {string} site
 * @returns {Promise<{sources: Array<Record<string, any>>, rows: Array<Record<string, any>>}>}
 */
async function measure(corpus, site) {
  const work = path.join(site, WORK);
  mkdirSync(work, { recursive: true });
  cpSync(fileURLToPath(new URL('encode.php', import.meta.url)), path.join(work, 'encode.php'));
  cpSync(corpus, path.join(work, 'corpus'), { recursive: true });
  await run('ddev', ['mutagen', 'sync'], { cwd: site });
  const images = readdirSync(corpus, { recursive: true, withFileTypes: true })
    .filter((entry) => entry.isFile() && /\.(png|jpe?g)$/i.test(entry.name))
    .map((entry) => path.relative(corpus, path.join(entry.parentPath, entry.name)));
  const sources = [];
  const rows = [];
  const scorers = Math.max(1, availableParallelism() - ENCODERS);

  await pool(
    images.map((image, index) => async () => {
      const out = `${WORK}/out/${index}`;
      const lines = await encode(site, [`${WORK}/corpus`, image, out]);
      await run('ddev', ['mutagen', 'sync'], { cwd: site });
      const folder = path.join(site, out);
      const references = new Map();
      for (const line of lines.filter((entry) => entry.kind === 'reference')) {
        const decoded = path.join(folder, `reference-${line.width}.png`);
        await run('dwebp', ['-quiet', path.join(folder, line.file), '-o', decoded]);
        references.set(line.width, decoded);
      }
      const scored = lines.filter((line) => line.kind === 'webp' || line.kind === 'own');
      await pool(
        scored.map((line, n) => async () => {
          line.score = await score(references.get(line.width), path.join(folder, line.file), path.join(folder, `scratch-${n}.png`));
        }),
        scorers,
      );
      sources.push(...lines.filter((line) => line.kind === 'source'));
      rows.push(...scored);
      rmSync(folder, { recursive: true });
      console.log(`${image}: ${scored.length} scored`);
    }),
    ENCODERS,
  );
  return { sources, rows };
}

/**
 * @pre sources are encode.php's source lines; site has the corpus under its WORK folder.
 * @post The peak memory and each step's time of a WebP at the cost widths, for each class's widest image, one width
 *       per process and one process at a time, so the times are not shared with another encode.
 * @param {Array<Record<string, any>>} sources
 * @param {string} site
 * @returns {Promise<Array<Record<string, any>>>}
 */
async function cost(sources, site) {
  const lines = [];
  for (const kind of ['graphic', 'photo']) {
    const widest = sources.filter((source) => source.class === kind).sort((a, b) => b.width - a.width)[0];
    for (const width of COST_WIDTHS.filter((step) => widest !== undefined && step <= widest.width)) {
      lines.push(...(await encode(site, ['--cost', `${WORK}/corpus`, widest.image, String(width), `${WORK}/cost`])));
    }
  }
  rmSync(path.join(site, WORK, 'cost'), { recursive: true, force: true });
  return lines;
}

/**
 * @pre values are numbers.
 * @post Their sum.
 * @param {number[]} values
 */
const sum = (values) => values.reduce((total, value) => total + value, 0);

/**
 * @pre image is a corpus path.
 * @post Whether it is a stress test: in the corpus's stress/ folder.
 * @param {string} image
 */
const stress = (image) => image.startsWith('stress/');

/**
 * @pre rows are one class's (or the stress tests') scored encodes; today their WebP 82 encodes.
 * @post A table of every encoding among rows: its worst and median score, its weight and its weight against today.
 * @param {Array<Record<string, any>>} rows
 * @param {number} today
 * @returns {string[]}
 */
function encodings(rows, today) {
  const kb = (bytes) => `${Math.round(bytes / 1024)}`;
  const groups = Map.groupBy(rows, (row) => {
    if (row.kind === 'own') {
      return row.format;
    }
    return row.q === 100 ? 'WebP lossless (the reference)' : `WebP ${row.q}${row.sharp ? ' + sharp YUV' : ''}`;
  });
  const lines = ['| Encoding | Worst | Median | Weight | Against WebP 82 |', '|---|---|---|---|---|'];
  for (const [label, list] of groups) {
    const unique = label.startsWith('WebP lossless') ? list.filter((row) => !row.sharp) : list;
    const scores = unique.map((row) => row.score).sort((a, b) => a - b);
    const weight = sum(unique.map((row) => row.bytes));
    lines.push(`| ${label} | ${scores[0].toFixed(1)} | ${scores[Math.floor(scores.length / 2)].toFixed(1)} | ${kb(weight)} KB | ×${(weight / today).toFixed(2)} |`);
  }
  return lines;
}

/**
 * @pre the measured sources, rows and cost.
 * @post The report in Markdown: each class's lowest quality at each threshold, every encoding's worst and median score
 *       and weight against today's WebP 82, the stress tests, the lowest quality per width and per image, what sharp
 *       YUV gains, the colour profiles kept, the cost, and any score that fell as quality rose.
 * @param {{sources: Array<Record<string, any>>, rows: Array<Record<string, any>>, cost: Array<Record<string, any>>}} results
 * @returns {string}
 */
export function report({ sources, rows, cost: costs }) {
  const webp = rows.filter((row) => row.kind === 'webp');
  const decided = webp.filter((row) => !stress(row.image));
  const at = (list, q, sharp) => list.filter((row) => row.q === q && row.sharp === sharp);
  const weightOf = (list) => sum(list.map((row) => row.bytes));
  const first = sources[0] ?? {};
  const classes = ['graphic', 'photo'];
  const lines = [
    '# WebP quality, measured',
    '',
    "SSIMULACRA2's own anchors: 90 very high quality, not told apart from the original side by side at 1:1; 70 high quality, artifacts hard to notice without the original; 50 medium; 30 low. Each encode is scored against the pixels Craft delivers losslessly (its WebP at quality 100, lossless, VP8L), so a score measures only what the lossy encoding loses.",
    '',
    `${first.imagemagick}, libwebp ${first.libwebp} (encoder), Craft ${first.craft}. ${sources.length} images: ${sources.filter((s) => !stress(s.image) && s.class === 'graphic').length} graphics, ${sources.filter((s) => !stress(s.image) && s.class === 'photo').length} photos, ${sources.filter((s) => stress(s.image)).length} stress test; ${new Set(webp.map((row) => `${row.image}|${row.width}`)).size} image widths.`,
    '',
    '## Each class, by threshold',
    '',
    '| Threshold | Class | Sharp YUV | Lowest quality | Worst image there | Weight against WebP 82 |',
    '|---|---|---|---|---|---|',
  ];
  for (const threshold of THRESHOLDS) {
    for (const result of lowestQuality(decided, threshold)) {
      const group = decided.filter((row) => row.class === result.class);
      const there = result.q === null ? 0 : weightOf(at(group, result.q, result.q === 100 ? false : result.sharp));
      lines.push(`| ${threshold} | ${result.class} | ${result.sharp ? 'on' : 'off'} | ${result.q === 100 ? '100 (lossless)' : (result.q ?? 'none')} | ${result.q === 100 ? 'every image identical to the reference' : `${result.worst.image} at ${result.worst.width}: ${result.worst.score.toFixed(1)}`} | ${result.q === null ? '' : `×${(there / weightOf(at(group, 82, false))).toFixed(2)}`} |`);
    }
  }

  for (const kind of classes) {
    const group = rows.filter((row) => row.class === kind && !stress(row.image));
    lines.push('', `## Every encoding of a ${kind}`, '', ...encodings(group, weightOf(at(group.filter((row) => row.kind === 'webp'), 82, false))));
  }
  const tests = rows.filter((row) => stress(row.image));
  if (tests.length > 0) {
    lines.push('', `## Stress tests: ${[...new Set(tests.map((row) => row.image))].join(', ')}`, '', ...encodings(tests, weightOf(at(tests.filter((row) => row.kind === 'webp'), 82, false))));
  }

  lines.push('', '## Each width, stress tests apart (lowest quality, sharp YUV off | on)', '', '| Class | Width | At 90 | At 85 | At 80 | Worst at 82 |', '|---|---|---|---|---|---|');
  for (const kind of classes) {
    for (const width of [...new Set(decided.filter((row) => row.class === kind).map((row) => row.width))].sort((a, b) => a - b)) {
      const group = decided.filter((row) => row.class === kind && row.width === width);
      const cells = THRESHOLDS.map((threshold) => [false, true].map((sharp) => lowestQuality(group.filter((row) => row.sharp === sharp), threshold)[0]?.q ?? 'none').join(' \\| '));
      lines.push(`| ${kind} | ${width} | ${cells.join(' | ')} | ${Math.min(...at(group, 82, false).map((row) => row.score)).toFixed(1)} |`);
    }
  }

  lines.push('', '## Each image (lowest quality, sharp YUV off | on)', '', '| Image | Widths | At 90 | At 85 | At 80 | Worst at 82 | Sharp YUV at 82: score, weight |', '|---|---|---|---|---|---|---|');
  for (const source of sources) {
    const group = webp.filter((row) => row.image === source.image);
    const cells = THRESHOLDS.map((threshold) => [false, true].map((sharp) => lowestQuality(group.filter((row) => row.sharp === sharp), threshold)[0]?.q ?? 'none').join(' \\| '));
    const plain = at(group, 82, false);
    const sharp = at(group, 82, true);
    const gain = sum(sharp.map((row) => row.score)) / sharp.length - sum(plain.map((row) => row.score)) / plain.length;
    const weight = weightOf(sharp) / weightOf(plain) - 1;
    lines.push(`| ${source.image} | ${[...new Set(group.map((row) => row.width))].join(', ')} | ${cells.join(' | ')} | ${Math.min(...plain.map((row) => row.score)).toFixed(1)} | ${gain >= 0 ? '+' : ''}${gain.toFixed(1)}, ${weight >= 0 ? '+' : ''}${(weight * 100).toFixed(1)} % |`);
  }

  lines.push('', '## Colour profiles', '');
  for (const image of sources.filter((source) => source.icc).map((source) => source.image)) {
    const kept = webp.filter((row) => row.image === image);
    lines.push(`- ${image}: ${kept.filter((row) => row.icc).length} of ${kept.length} WebP files keep its profile.`);
  }

  lines.push('', '## Cost, one encode at a time', '', '| Image | Width | Peak memory | Before loading | Load | Scale | WebP 82 | Sharp YUV | Lossless |', '|---|---|---|---|---|---|---|---|---|');
  const ms = (value) => `${Math.round(value)} ms`;
  for (const line of costs) {
    lines.push(`| ${line.image} | ${line.width} | ${Math.round(line.peakKb / 1024)} MB | ${Math.round(line.idleKb / 1024)} MB | ${ms(line.loadMs)} | ${ms(line.scaleMs)} | ${ms(line.encodeMs)} | ${ms(line.sharpMs)} | ${ms(line.losslessMs)} |`);
  }

  const falls = [];
  for (const pair of Map.groupBy(webp, (row) => `${row.image}|${row.width}|${row.sharp}`).values()) {
    const ordered = [...pair].sort((a, b) => a.q - b.q);
    ordered.slice(1).forEach((row, index) => {
      if (row.score < ordered[index].score - 0.5) {
        falls.push(`- ${row.image} at ${row.width}, sharp YUV ${row.sharp ? 'on' : 'off'}: ${ordered[index].score.toFixed(1)} at ${ordered[index].q}, ${row.score.toFixed(1)} at ${row.q}`);
      }
    });
  }
  lines.push('', '## Scores that fell as quality rose (by more than 0.5)', '', ...(falls.length > 0 ? falls : ['None.']), '');
  return lines.join('\n');
}

if (process.argv[1] !== undefined && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const [corpus, site, out = path.join(site ?? '.', WORK, 'results')] = process.argv.slice(2);
  if (corpus === undefined || site === undefined) {
    console.error('Usage: node scripts/media-quality/measure.mjs <corpus> <site> [<out>]');
    process.exit(2);
  }
  const started = Date.now();
  const measured = await measure(path.resolve(corpus), path.resolve(site));
  const results = { threshold: THRESHOLD, measuredAt: new Date().toISOString(), ...measured, cost: await cost(measured.sources, path.resolve(site)) };
  mkdirSync(out, { recursive: true });
  writeFileSync(path.join(out, 'results.json'), `${JSON.stringify(results, null, 1)}\n`);
  writeFileSync(path.join(out, 'report.md'), `${report(results)}\nMeasured in ${Math.round((Date.now() - started) / 60000)} min.\n`);
  console.log(`${path.join(out, 'report.md')}`);
}
