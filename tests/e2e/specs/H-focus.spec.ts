import { readFileSync, readdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Page } from '../test';

// Keyboard focus and press on every shipped preset (the motion standard's press and focus, WCAG 2.4.7): each element a
// visitor reaches with the Tab key draws a solid outline of at least 2 px that it lacks at rest, which nothing around
// it clips, and keeps it in forced colours (Windows' high contrast), which drop box shadows; a button style shrinks to
// 97 % while pressed; and a box that holds such an element takes its hover look while the element inside it has the
// keyboard focus (Focus inside), and not after a click on it once the pointer has left, read on a FAQ item; a card's
// element takes its item hover look while the card, or something in it, has the keyboard focus (Item focus), and not
// after a click once the pointer has left, read on a Portfolio grid card. The presets are the files of the plugin the fixture site runs, rendered by
// the CP's preview from a POST (the editor's own render, which writes nothing); a style they refer to (a button's) is
// the stored one, so run it with that plugin's presets installed (presets/install between db.sh snapshot and restore),
// as a site that updates gets them. A checkbox or a radio the forms plugin hides is read on the label that draws it,
// whose Option focus shows its focus, and a link in an option's text on itself. READ-ONLY.

const here = dirname(fileURLToPath(import.meta.url));
const plugin = resolve(here, '../../..');
const siteRoot = process.env.FL_E2E_SITE_ROOT ?? resolve(plugin, '../..');
const COMPONENTS = resolve(siteRoot, 'plugins/fields-library/src/components');
const RENDER = '/fl-h-focus/';

type Shipped = { component: string; handle: string; uid: string; variant: string; settings: unknown };

/**
 * @pre the fixture site's plugin is at plugins/fields-library.
 * @post Returns every preset that plugin ships, from src/components/<component>/presets/*.json.
 */
function shipped(): Shipped[] {
  return readdirSync(COMPONENTS)
    .filter((c) => !c.startsWith('_'))
    .flatMap((c) => {
      let files: string[];
      try {
        files = readdirSync(resolve(COMPONENTS, c, 'presets')).filter((f) => f.endsWith('.json')).sort();
      } catch {
        return [];
      }
      return files.map((f) => JSON.parse(readFileSync(resolve(COMPONENTS, c, 'presets', f), 'utf8')) as Shipped);
    });
}

/**
 * @pre page is signed in to the CP.
 * @post A request to RENDER<component>/<handle> answers the CP preview of that shipped preset's settings, posted with
 *       the session's CSRF token.
 */
async function servePreviews(page: Page, presets: Shipped[]): Promise<void> {
  await page.goto('/admin/fields-library/presets');
  const token = await page.evaluate(() => (window as unknown as { Craft: { csrfTokenValue: string } }).Craft.csrfTokenValue);
  const byPath = new Map(presets.map((p) => [`${RENDER}${p.component}/${p.handle}`, p]));
  await page.route(`**${RENDER}**`, async (route) => {
    const preset = byPath.get(new URL(route.request().url()).pathname)!;
    const response = await route.fetch({
      url: new URL('/admin/fields-library/preview', route.request().url()).toString(),
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'text/html', 'X-CSRF-Token': token },
      postData: JSON.stringify({ component: preset.component, variant: preset.variant, settings: preset.settings, presetUid: preset.uid }),
    });
    await route.fulfill({ response });
  });
}

type Stop = { name: string; style: string; width: number; offset: number; rest: string; clipped: string | null; square: string | null };

/**
 * @pre page shows a preview; key is the engine's Tab.
 * @post Tabs from the top of the document through every element the keyboard reaches (a scene's shadow root and an
 *       embedded frame left out, being their own documents) and returns, for each, its node and text, its outline
 *       once its transition is done, its outline style at rest (read once the focus has moved on), the first
 *       ancestor that clips its outline, if any, and the rounded box whose corners a square outside ring passes, if
 *       any; a control the forms plugin hides and draws on its label (a checkbox's or a radio's clipped 1 px input) is
 *       read on that label.
 */
async function tabThrough(page: Page, key: string): Promise<Stop[]> {
  await page.evaluate(() => {
    (document.activeElement as HTMLElement | null)?.blur();
    window.scrollTo(0, 0);
  });
  const stops: Stop[] = [];
  for (let guard = 0; guard < 120; guard++) {
    await page.keyboard.press(key);
    // Past the page's last element Firefox keeps the focus on it, where Chromium and WebKit move it out of the page: it
    // is blurred, so its rest outline is read as the others' are.
    await page.evaluate(() => {
      const last = document.querySelector<HTMLElement>('[data-fl-h-focus-last]');
      if (last !== null && last === document.activeElement) last.blur();
    });
    // The element just left still runs its transition back to rest; its rest outline is read once it has done.
    await page.waitForFunction(
      () => [document.activeElement, document.querySelector('[data-fl-h-focus-last]')].every((el) => (el?.getAnimations() ?? []).every((a) => a.playState !== 'running')),
      undefined,
      { polling: 50, timeout: 5_000 },
    );
    const step = await page.evaluate(() => {
      const last = document.querySelector('[data-fl-h-focus-last]');
      last?.removeAttribute('data-fl-h-focus-last');
      const rest = last === null ? null : getComputedStyle(last).outlineStyle;
      const el = document.activeElement as HTMLElement | null;
      if (el === null || el === document.body || el.hasAttribute('data-fl-h-focus-seen')) return { rest, stop: null, done: true };
      el.setAttribute('data-fl-h-focus-seen', '');
      if (el.tagName === 'IFRAME' || el.shadowRoot !== null) return { rest, stop: null, done: false };
      const hidden = el.getBoundingClientRect();
      const label = (el as HTMLInputElement).labels?.[0];
      const shown = label !== undefined && (hidden.width <= 1 || hidden.height <= 1) ? label : el;
      shown.setAttribute('data-fl-h-focus-last', '');
      const style = getComputedStyle(shown);
      const width = parseFloat(style.outlineWidth);
      const offset = parseFloat(style.outlineOffset);
      // A negative offset draws the ring inside the box: only what passes its edge can be clipped.
      const reach = style.outlineStyle === 'none' ? 0 : Math.max(0, offset + width);
      const box = shown.getBoundingClientRect();
      const ring = { left: box.left - reach, right: box.right + reach, top: box.top - reach, bottom: box.bottom + reach };
      let clipped: string | null = null;
      for (let a = shown.parentElement; a !== null && clipped === null; a = a.parentElement) {
        const s = getComputedStyle(a);
        const r = a.getBoundingClientRect();
        const inner = { left: r.left + parseFloat(s.borderLeftWidth), right: r.right - parseFloat(s.borderRightWidth), top: r.top + parseFloat(s.borderTopWidth), bottom: r.bottom - parseFloat(s.borderBottomWidth) };
        const x = s.overflowX !== 'visible' && (ring.left < inner.left - 0.5 || ring.right > inner.right + 0.5);
        const y = s.overflowY !== 'visible' && (ring.top < inner.top - 0.5 || ring.bottom > inner.bottom + 0.5);
        if (x || y) clipped = a.closest('[data-fl-node]')?.getAttribute('data-fl-node') ?? a.tagName.toLowerCase();
      }
      // An outline follows its element's corners: a square element that fills a rounded box (no margin on it or on the
      // boxes between, no padding in them or in the rounded box) draws its outside ring square past the box's corners.
      const sum = (s: CSSStyleDeclaration, sides: string[]) => sides.reduce((total, side) => total + parseFloat(s.getPropertyValue(side)), 0);
      const corners = ['border-top-left-radius', 'border-top-right-radius', 'border-bottom-right-radius', 'border-bottom-left-radius'];
      const margins = ['margin-top', 'margin-right', 'margin-bottom', 'margin-left'];
      const paddings = ['padding-top', 'padding-right', 'padding-bottom', 'padding-left'];
      let square: string | null = null;
      if (style.outlineStyle !== 'none' && offset >= 0 && sum(style, corners) === 0 && sum(style, margins) === 0) {
        for (let a = shown.parentElement; a !== null; a = a.parentElement) {
          const s = getComputedStyle(a);
          if (sum(s, corners) > 0) {
            if (sum(s, paddings) === 0) square = a.closest('[data-fl-node]')?.getAttribute('data-fl-node') ?? a.tagName.toLowerCase();
            break;
          }
          if (sum(s, paddings) > 0 || sum(s, margins) > 0) break;
        }
      }
      const node = el.closest('[data-fl-node]')?.getAttribute('data-fl-node') ?? el.tagName.toLowerCase();
      const text = (el.textContent ?? '').trim() || (el.getAttribute('aria-label') ?? '') || (shown.textContent ?? '').trim();
      const name = `${node} <${el.tagName.toLowerCase()}>${shown === el ? '' : ' › label'} «${text.slice(0, 30)}»`;
      return { rest, stop: { name, style: style.outlineStyle, width, offset, rest: '', clipped, square }, done: false };
    });
    if (step.rest !== null && stops.length > 0) stops[stops.length - 1].rest = step.rest;
    if (step.done) break;
    if (step.stop !== null) stops.push(step.stop);
  }
  return stops;
}

/**
 * @pre stops come from tabThrough().
 * @post Returns one line per stop whose focus draws no solid outline of 2 px or more, draws the one it has at rest,
 *       is clipped, or draws square corners past a rounded box's.
 */
function faults(preset: string, stops: Stop[]): string[] {
  return stops.flatMap((stop) => {
    const where = `${preset} › ${stop.name}`;
    const out: string[] = [];
    if (stop.style !== 'solid' || stop.width < 2) out.push(`${where}: focus outline ${stop.style} ${stop.width}px`);
    if (stop.rest === 'solid') out.push(`${where}: the same outline at rest`);
    if (stop.clipped !== null) out.push(`${where}: outline clipped by ${stop.clipped}`);
    if (stop.square !== null) out.push(`${where}: square outline past the rounded corners of ${stop.square}`);
    return out;
  });
}

test('every element of every shipped preset shows its focus ring by keyboard, in forced colours too, and a button style shrinks while pressed', async ({ page, browserName }) => {
  test.setTimeout(1_200_000);
  const presets = shipped();
  // The glob reached the shipped presets: 90 is the count the library shipped at 1.9.4.
  expect(presets.length).toBeGreaterThanOrEqual(90);
  await servePreviews(page, presets);
  const key = browserName === 'webkit' ? 'Alt+Tab' : 'Tab';
  const found: string[] = [];
  let reached = 0;
  for (const preset of presets) {
    const name = `${preset.component}/${preset.handle}`;
    await page.emulateMedia({ forcedColors: 'none' });
    await page.goto(`${RENDER}${name}`, { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready.then(() => undefined));
    const stops = await tabThrough(page, key);
    reached += stops.length;
    found.push(...faults(name, stops));
    if (browserName === 'chromium') {
      await page.emulateMedia({ forcedColors: 'active' });
      await page.goto(`${RENDER}${name}`, { waitUntil: 'networkidle' });
      found.push(...faults(`${name} (forced colours)`, await tabThrough(page, key)));
    }
    if (preset.component === 'button-style') {
      await page.emulateMedia({ forcedColors: 'none' });
      await page.goto(`${RENDER}${name}`, { waitUntil: 'networkidle' });
      const button = page.locator('[data-fl-node="button"]').first();
      const box = (await button.boundingBox())!;
      await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
      await page.mouse.down();
      await page.waitForFunction(() => (document.querySelector('[data-fl-node="button"]')?.getAnimations() ?? []).every((a) => a.playState !== 'running'), undefined, { polling: 50, timeout: 5_000 });
      const scale = await button.evaluate((el) => getComputedStyle(el).scale);
      await page.mouse.up();
      // A button that does not scale reads none, its scale 1.
      const value = scale === 'none' ? 1 : scale.endsWith('%') ? parseFloat(scale) / 100 : parseFloat(scale.split(' ')[0]);
      if (Math.abs(value - 0.97) > 0.001) found.push(`${name} › button: pressed scale ${scale}`);
    }
  }
  expect(reached).toBeGreaterThan(100);
  expect(found).toEqual([]);
});

/**
 * @pre page is signed in to the CP.
 * @post page shows the shipped FAQ Accordion's preview; returns its first item and a read of the item's background
 *       once its transitions have ended.
 */
async function accordionItem(page: Page) {
  const accordion = shipped().find((preset) => preset.component === 'faqs' && preset.handle === 'accordion');
  expect(accordion).toBeDefined();
  await servePreviews(page, [accordion!]);
  await page.goto(`${RENDER}faqs/accordion`, { waitUntil: 'networkidle' });
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
  const item = page.locator('[data-fl-node="item"]').first();
  const background = async (): Promise<string> => {
    await item.evaluate((el) => Promise.all(el.getAnimations().map((animation) => animation.finished)));
    return item.evaluate((el) => getComputedStyle(el).backgroundColor);
  };
  return { item, background };
}

test('a FAQ item takes its hover look while its question has the keyboard focus (Focus inside)', async ({ page, browserName }) => {
  const { item, background } = await accordionItem(page);
  const rest = await background();
  await item.hover();
  const hovered = await background();
  await page.mouse.move(0, 0);
  expect(await background()).toBe(rest);
  await page.keyboard.press(browserName === 'webkit' ? 'Alt+Tab' : 'Tab');
  expect(await page.evaluate(() => document.activeElement?.getAttribute('data-fl-node'))).toBe('question');
  expect(await item.evaluate((el) => el.contains(document.activeElement))).toBe(true);
  expect(hovered).not.toBe(rest);
  expect(await background()).toBe(hovered);
});

// Chromium and Firefox focus a button a click presses, without :focus-visible; WebKit leaves the focus where it was.
test('a FAQ item drops its hover look once the pointer leaves, even with its question focused by a click', async ({ page }) => {
  const { item, background } = await accordionItem(page);
  const rest = await background();
  await item.locator('[data-fl-node="question"]').click();
  await page.mouse.move(0, 0);
  expect(await background()).toBe(rest);
});

/**
 * @pre page is signed in to the CP.
 * @post The shipped Portfolio grid is shown. Returns its first two cards, a link added to the first card's title (its
 *       click does nothing), and a reader of a card's picture opacity once its transition is done. The shipped cards
 *       hold nothing the keyboard reaches (their button is hidden), so the link stands for a card's title link (the
 *       title lies over the card's lower part, so only a link in it takes a click there), and the second card is made
 *       focusable itself, as a card that is its own link is; the page changes, nothing is saved.
 */
async function portfolioCards(page: Page) {
  const grid = shipped().find((preset) => preset.component === 'entries' && preset.handle === 'portfolio-grid');
  expect(grid).toBeDefined();
  await servePreviews(page, [grid!]);
  await page.goto(`${RENDER}entries/portfolio-grid`, { waitUntil: 'networkidle' });
  const cards = page.locator('[data-fl-node="item"]');
  await cards.first().evaluate((card) => {
    const link = card.ownerDocument.createElement('a');
    link.href = '#';
    link.textContent = 'Open';
    link.setAttribute('data-h-focus', 'link');
    link.addEventListener('click', (event) => event.preventDefault());
    card.querySelector('[data-fl-node="title"]')!.append(link);
  });
  await cards.nth(1).evaluate((card) => card.setAttribute('tabindex', '0'));
  const opacity = async (card: number): Promise<string> => {
    const picture = cards.nth(card).locator('[data-fl-node="image"]');
    await picture.evaluate((el) => Promise.all(el.getAnimations().map((animation) => animation.finished)));
    return picture.evaluate((el) => getComputedStyle(el).opacity);
  };
  return { cards, link: cards.first().locator('[data-h-focus="link"]'), opacity };
}

test('a card takes its hover look while a link in it, or the card itself, has the keyboard focus (Item focus)', async ({ page, browserName }) => {
  const { cards, opacity } = await portfolioCards(page);
  const rest = await opacity(0);
  await cards.first().hover();
  const hovered = await opacity(0);
  await page.mouse.move(0, 0);
  expect(hovered).not.toBe(rest);
  expect(await opacity(0)).toBe(rest);
  for (let i = 0; i < 10 && (await page.evaluate(() => document.activeElement?.getAttribute('data-h-focus'))) !== 'link'; i++) {
    await page.keyboard.press(browserName === 'webkit' ? 'Alt+Tab' : 'Tab');
  }
  expect(await page.evaluate(() => document.activeElement?.getAttribute('data-h-focus'))).toBe('link');
  expect(await opacity(0)).toBe(hovered);
  await page.keyboard.press(browserName === 'webkit' ? 'Alt+Tab' : 'Tab');
  expect(await cards.nth(1).evaluate((card) => card === document.activeElement)).toBe(true);
  expect([await opacity(0), await opacity(1)]).toEqual([rest, hovered]);
});

// Chromium and Firefox focus a link or a focusable box a click presses, without :focus-visible; WebKit leaves the focus
// where it was.
test('a card drops its hover look once the pointer leaves, even with its link or itself focused by a click', async ({ page }) => {
  const { cards, link, opacity } = await portfolioCards(page);
  const rest = await opacity(0);
  await link.click();
  await page.mouse.move(0, 0);
  expect(await opacity(0)).toBe(rest);
  await cards.nth(1).click();
  await page.mouse.move(0, 0);
  expect(await opacity(1)).toBe(rest);
});
