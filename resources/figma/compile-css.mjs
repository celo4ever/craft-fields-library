// The site's Tailwind CSS for one HTML file (docs/internal/figma/PLAN.md §3, tool 3): src/css/app.css compiled for
// the classes the file uses, which is what a page with that markup gets on the site. figma/render runs it
// inside DDEV, where the site's Tailwind native modules match the platform. A Brand CSS file, when given, takes the
// place of the site's src/css/_fl-brand.css (figma/render: the Brand at its Figma file's values, the site's or
// --brand's, such as a design system's fixtures under their own Brand).
//
// Usage: node compile-css.mjs <site root> <html file> <out css file> [brand css file]

import { readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { pathToFileURL } from 'node:url';

const [, , site, html, out, brand] = process.argv;
if (!site || !html || !out) {
  console.error('usage: node compile-css.mjs <site root> <html file> <out css file> [brand css file]');
  process.exit(64);
}
const BRAND_IMPORT = /@import\s+["']\.\/_fl-brand\.css["'];/;
const require = createRequire(join(site, 'package.json'));
const { compile } = await import(pathToFileURL(require.resolve('@tailwindcss/node')).href);
const { Scanner } = require('@tailwindcss/oxide');

const entry = join(site, 'src/css/app.css');
let source = readFileSync(entry, 'utf8');
if (brand) {
  if (!BRAND_IMPORT.test(source)) {
    console.error(`${entry} does not import ./_fl-brand.css, so the Brand ${brand} has no place to go`);
    process.exit(65);
  }
  source = source.replace(BRAND_IMPORT, () => readFileSync(brand, 'utf8'));
}
// The page writes its classes through Twig's HTML escaping (`[&_ul]:list-disc` as `[&amp;_ul]:list-disc`), and the
// site's Tailwind reads them unescaped from the templates: the scanner reads the page decoded the same way.
const NAMED = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'" };
const decoded = (text) => text.replace(/&(?:#(\d+)|#x([0-9a-f]+)|(amp|lt|gt|quot|apos));/gi, (_, dec, hex, name) =>
  dec ? String.fromCodePoint(Number(dec)) : hex ? String.fromCodePoint(parseInt(hex, 16)) : NAMED[name.toLowerCase()]);
const compiler = await compile(source, { base: dirname(entry), onDependency: () => {} });
const candidates = new Scanner({}).scanFiles([{ content: decoded(readFileSync(html, 'utf8')), extension: 'html' }]);
writeFileSync(out, compiler.build(candidates));
console.log(`${candidates.length} candidates → ${out}`);
