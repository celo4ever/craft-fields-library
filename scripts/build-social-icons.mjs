#!/usr/bin/env node
// Writes src/social/networks.json: the social networks a social link chooses (the Company global's «Network»), each
// with its label and its icon from bootstrap-icons, drawn in currentColor so a preset colours it. social\Networks reads
// it: the field's options and the icon a footer draws.
//
// Usage: node scripts/build-social-icons.mjs [--check]   (--check: exit 1 when the file is not what it would write)
import { readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const out = resolve(root, 'src/social/networks.json');
const pkg = dirname(require.resolve('bootstrap-icons/package.json'));
const version = JSON.parse(readFileSync(resolve(pkg, 'package.json'), 'utf8')).version;

// The field's order: the most used networks first. slug (the stored value) => [label, bootstrap-icons name]
const NETWORKS = {
  facebook: ['Facebook', 'facebook'],
  instagram: ['Instagram', 'instagram'],
  linkedin: ['LinkedIn', 'linkedin'],
  x: ['X', 'twitter-x'],
  youtube: ['YouTube', 'youtube'],
  tiktok: ['TikTok', 'tiktok'],
  threads: ['Threads', 'threads'],
  bluesky: ['Bluesky', 'bluesky'],
  mastodon: ['Mastodon', 'mastodon'],
  pinterest: ['Pinterest', 'pinterest'],
  github: ['GitHub', 'github'],
  dribbble: ['Dribbble', 'dribbble'],
  behance: ['Behance', 'behance'],
  vimeo: ['Vimeo', 'vimeo'],
  twitch: ['Twitch', 'twitch'],
  discord: ['Discord', 'discord'],
  reddit: ['Reddit', 'reddit'],
  whatsapp: ['WhatsApp', 'whatsapp'],
  telegram: ['Telegram', 'telegram'],
  spotify: ['Spotify', 'spotify'],
  medium: ['Medium', 'medium'],
  snapchat: ['Snapchat', 'snapchat'],
};

const entries = Object.entries(NETWORKS).map(([slug, [label, icon]]) => {
  const svg = readFileSync(resolve(pkg, 'icons', `${icon}.svg`), 'utf8');
  const viewBox = /viewBox="([^"]+)"/.exec(svg)?.[1];
  const inner = /<svg[^>]*>([\s\S]*)<\/svg>/.exec(svg)?.[1].replace(/\s+/g, ' ').trim();
  if (!viewBox || !inner) {
    throw new Error(`bootstrap-icons/icons/${icon}.svg has no viewBox or no drawing`);
  }
  return `    ${JSON.stringify(slug)}: ${JSON.stringify([label, viewBox, inner])}`;
});
const text = [
  '{',
  `  "source": "bootstrap-icons ${version} (MIT): slug => [label, viewBox, drawing]",`,
  '  "networks": {',
  entries.join(',\n'),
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
    console.error('src/social/networks.json is stale: run node scripts/build-social-icons.mjs');
    process.exit(1);
  }
  console.log(`src/social/networks.json is current (${entries.length} networks).`);
} else {
  writeFileSync(out, text);
  console.log(`Wrote src/social/networks.json: ${entries.length} networks from bootstrap-icons ${version}.`);
}
