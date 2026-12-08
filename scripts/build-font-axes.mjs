#!/usr/bin/env node
// Writes src/brand/font-axes.json: the optical size axis (opsz, its min and max) of every Google Fonts family that has
// one, from Google's own font metadata. BrandFonts.php and the editor's brand/css.ts request that axis with the family,
// so the browser sizes the glyphs optically (font-optical-sizing: auto), as Figma draws the font; without it Google
// serves the static instance at the axis's default (docs/specs/P4-BRAND.md §6).
//
// Google's list grows, so the file is refreshed on purpose, not checked in CI: run it when a Brand font is new.
//
// A family Figma draws at a static optical size is left out, so the browser draws the static instance too. Figma's
// Inter is its own build: Ilumnia's Intro, 40 px Inter in a 1100 px box, holds a line fewer with the axis (bench,
// 2026-11-10), while DM Sans matches Figma only with it (fields-library-web's home, Area).
//
// Usage: node scripts/build-font-axes.mjs
import { writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const METADATA = 'https://fonts.google.com/metadata/fonts';
const FIGMA_STATIC = ['Inter'];
const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const out = resolve(root, 'src/brand/font-axes.json');

const response = await fetch(METADATA);
if (!response.ok) {
  console.error(`${METADATA} answered ${response.status}.`);
  process.exit(1);
}
// The metadata starts with a guard line before its JSON.
const raw = await response.text();
const { familyMetadataList } = JSON.parse(raw.slice(raw.indexOf('{')));

const fonts = {};
for (const font of familyMetadataList) {
  const opsz = (font.axes ?? []).find((axis) => axis.tag === 'opsz');
  if (opsz && !FIGMA_STATIC.includes(font.family)) {
    fonts[font.family] = [opsz.min, opsz.max];
  }
}
const families = Object.keys(fonts).sort((a, b) => (a < b ? -1 : a > b ? 1 : 0));
const fetched = new Date().toISOString().slice(0, 10);
writeFileSync(out, [
  '{',
  `  "source": "${METADATA} (${fetched}): the opsz axis, [min, max]; left out, as Figma draws them static: ${FIGMA_STATIC.join(', ')}",`,
  '  "fonts": {',
  families.map((family) => `    ${JSON.stringify(family)}: ${JSON.stringify(fonts[family])}`).join(',\n'),
  '  }',
  '}',
  '',
].join('\n'));
console.log(`Wrote src/brand/font-axes.json: ${families.length} families with an optical size.`);
