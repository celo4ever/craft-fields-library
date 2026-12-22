import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, test, type Locator, type Page } from '../test';
import { siteRoot } from '../site';

// A control a site raises above an Entries card's link as a whole keeps its own click and the keyboard. Raising means
// Position Relative and a Stack order above the link (docs/specs/CARD-LINK.md; the guide's «Link a card as a whole»).
// The card keeps its item looks while the pointer or the focus is on that control.
//
// Read on the shipped Portfolio grid, whose cards are linked as a whole, with its button shown and raised (z-10) in the
// posted settings. The same button left in the flow lies under the link, which takes its click, so the click check can
// fail. The preset is the file of the plugin the fixture site runs, rendered by the CP's preview from a POST (the
// editor's own render, which writes nothing), and every look a check expects is read from that file. READ-ONLY.

const PRESET = resolve(siteRoot, 'plugins/fields-library/src/components/entries/presets/portfolio-grid.json');
const RENDER = '/fl-card-link/';
const SIZE = { width: 1280, height: 800 };

test.use({ viewport: SIZE });

type Style = Record<string, unknown>;
type Preset = { component: string; variant: string; uid: string; settings: { nodes: Record<string, { style: Style }> } };

/**
 * @pre page is signed in to the CP.
 * @post The shipped Portfolio grid is shown with its button visible, raised above the card's link when raise is true
 *       (nothing is saved). Returns:
 *       - the first card's button and link, and their anchors' marks (data-fl-node);
 *       - a reader of its picture's opacity once the transition is done;
 *       - the preset's opacities for that picture at rest, on item hover and on item focus.
 */
async function portfolio(page: Page, raise: boolean) {
  const preset = JSON.parse(readFileSync(PRESET, 'utf8')) as Preset;
  const nodes = structuredClone(preset.settings.nodes);
  const button = { ...nodes.button.style };
  delete button.visibility;
  nodes.button = { ...nodes.button, style: raise ? { ...button, position: 'relative', zIndex: '10' } : button };
  await page.goto('/admin/fields-library/presets');
  const token = await page.evaluate(() => (window as unknown as { Craft: { csrfTokenValue: string } }).Craft.csrfTokenValue);
  await page.route(`**${RENDER}`, async (route) => {
    const response = await route.fetch({
      url: new URL('/admin/fields-library/preview', route.request().url()).toString(),
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'text/html', 'X-CSRF-Token': token },
      postData: JSON.stringify({ component: preset.component, variant: preset.variant, settings: { ...preset.settings, nodes }, presetUid: preset.uid }),
    });
    await route.fulfill({ response });
  });
  await page.goto(RENDER, { waitUntil: 'networkidle' });
  const card = page.locator('[data-fl-node="item"]').first();
  const picture = card.locator('[data-fl-node="image"]');
  const opacity = async (): Promise<number> => {
    await picture.evaluate((el) => Promise.all(el.getAnimations().map((animation) => animation.finished)));
    return Number(await picture.evaluate((el) => getComputedStyle(el).opacity));
  };
  const look = nodes.image.style.opacity as Record<'base' | 'itemHover' | 'itemFocus', string>;
  return {
    button: card.locator('[data-fl-node="button"]'),
    link: card.locator('[data-fl-node="link"]'),
    picture,
    opacity,
    looks: { rest: Number(look.base) / 100, hover: Number(look.itemHover) / 100, focus: Number(look.itemFocus) / 100 },
  };
}

/**
 * @pre page shows the render; target is visible.
 * @post Returns the data-fl-node of the anchor a real mouse click at target's centre reaches, its navigation cancelled.
 */
async function clicked(page: Page, target: Locator): Promise<string | null> {
  await page.evaluate(() => {
    const w = window as unknown as { flClicked?: string | null };
    w.flClicked = undefined;
    window.addEventListener('click', (event) => {
      w.flClicked = (event.target as Element).closest('a')?.getAttribute('data-fl-node') ?? null;
      event.preventDefault();
    }, { capture: true, once: true });
  });
  const box = (await target.boundingBox())!;
  await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
  return page.evaluate(() => (window as unknown as { flClicked?: string | null }).flClicked ?? null);
}

/**
 * @pre page shows the render.
 * @post The keyboard has moved focus forward until target holds it, within ten presses; fails otherwise.
 */
async function tabTo(page: Page, target: Locator, browserName: string): Promise<void> {
  for (let i = 0; i < 10 && !(await target.evaluate((el) => el === document.activeElement)); i++) {
    await page.keyboard.press(browserName === 'webkit' ? 'Alt+Tab' : 'Tab');
  }
  expect(await target.evaluate((el) => el === document.activeElement)).toBe(true);
}

test('a control raised above a card\'s link takes its own click, the rest of the card the link\'s, and one left in the flow lies under the link', async ({ page }) => {
  const raised = await portfolio(page, true);
  expect(await clicked(page, raised.button)).toBe('button');
  expect(await clicked(page, raised.picture)).toBe('link');
  const flat = await portfolio(page, false);
  expect(await clicked(page, flat.button)).toBe('link');
});

test('the keyboard reaches a raised control with its focus ring, then the card\'s link, and the card shows its item focus look meanwhile', async ({ page, browserName }) => {
  const { button, link, opacity, looks } = await portfolio(page, true);
  const ring = (): Promise<string> => button.evaluate((el) => {
    const style = getComputedStyle(el);
    return `${style.outlineStyle} ${style.outlineWidth} ${style.boxShadow}`;
  });
  const rest = await ring();
  expect(await opacity()).toBe(looks.rest);
  await tabTo(page, button, browserName);
  expect(await button.evaluate((el) => el.matches(':focus-visible'))).toBe(true);
  expect(await ring()).not.toBe(rest);
  expect(await opacity()).toBe(looks.focus);
  await page.keyboard.press(browserName === 'webkit' ? 'Alt+Tab' : 'Tab');
  expect(await link.evaluate((el) => el === document.activeElement)).toBe(true);
});

test('a card keeps its hover look while the pointer is on a raised control, and drops it once the pointer leaves', async ({ page }) => {
  const { button, opacity, looks } = await portfolio(page, true);
  await page.mouse.move(0, 0);
  expect(await opacity()).toBe(looks.rest);
  await button.hover();
  expect(await opacity()).toBe(looks.hover);
  await page.mouse.move(0, 0);
  expect(await opacity()).toBe(looks.rest);
});
