import { readFileSync, readdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Page } from '@playwright/test';

// No shipped preset depends on the site's body rule (docs/specs/P15-EVERY-VALUE.md, follow-ups; plugin schema 2.20.0):
// in the guide's preview of every shipped preset, each text draws the same with the site's body rule neutralised, its
// type and its ink its preset's. READ-ONLY.

const here = dirname(fileURLToPath(import.meta.url));
const plugin = resolve(here, '../../..');
const PROPS = ['font-family', 'font-size', 'font-weight', 'line-height', 'letter-spacing', 'color'];
// What the site's body rule (src/css/app.css) sets, put back to the browser's own.
const NO_BODY_RULE = 'body { font: initial !important; letter-spacing: normal !important; color: initial !important; }';

/**
 * @pre none.
 * @post Returns every shipped preset as '<component>/<handle>', from src/components/<component>/presets/*.json.
 */
function shipped(): string[] {
  const components = resolve(plugin, 'src/components');
  return readdirSync(components)
    .filter((c) => !c.startsWith('_'))
    .flatMap((c) => {
      let files: string[];
      try {
        files = readdirSync(resolve(components, c, 'presets')).filter((f) => f.endsWith('.json')).sort();
      } catch {
        return [];
      }
      return files.map((f) => {
        const preset = JSON.parse(readFileSync(resolve(components, c, 'presets', f), 'utf8'));
        return `${preset.component as string}/${preset.handle as string}`;
      });
    });
}

/**
 * @pre page shows a preview.
 * @post Returns, for every shown element holding text of its own, keyed by its node and its place among that node's
 *       elements, the values of PROPS it computes.
 */
async function texts(page: Page): Promise<Record<string, string[]>> {
  return page.evaluate((props) => {
    const out: Record<string, string[]> = {};
    const seen: Record<string, number> = {};
    for (const el of document.querySelectorAll('body *')) {
      const own = [...el.childNodes].some((n) => n.nodeType === Node.TEXT_NODE && (n.textContent ?? '').trim() !== '');
      const style = getComputedStyle(el);
      if (!own || style.display === 'none' || style.visibility === 'hidden') {
        continue;
      }
      const node = el.closest('[data-fl-node]')?.getAttribute('data-fl-node') ?? el.tagName.toLowerCase();
      seen[node] = (seen[node] ?? 0) + 1;
      out[`${node}#${seen[node]}`] = props.map((p) => style.getPropertyValue(p));
    }
    return out;
  }, PROPS);
}

test('every shipped preset draws its texts in its own type and ink, whatever the site\'s body rule', async ({ page }) => {
  test.setTimeout(300_000);
  const dependent: string[] = [];
  for (const preset of shipped()) {
    await page.goto(`/docs/preview/${preset}`, { waitUntil: 'networkidle' });
    const before = await texts(page);
    await page.addStyleTag({ content: NO_BODY_RULE });
    const after = await texts(page);
    for (const [key, values] of Object.entries(before)) {
      const changed = PROPS.filter((_, i) => after[key] !== undefined && after[key][i] !== values[i]);
      if (changed.length > 0) {
        dependent.push(`${preset} › ${key}: ${changed.join(', ')}`);
      }
    }
  }
  expect(dependent).toEqual([]);
});
