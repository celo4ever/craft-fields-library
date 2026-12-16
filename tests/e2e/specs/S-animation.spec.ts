import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test, type Locator, type Page } from '../test';

// Animations (docs/specs/ANIMATIONS.md, resources/runtime/HOOKS.md §20) on the fixture site's /fixture-animation: the study
// artifact's palette scene pasted in a Content block's visual, its --struct on the Brand's primary-600, and Features cards
// holding the same scene in its own colours, a dot of our own and an image, a Hero with the owner's Grow, then a Content
// block on Card and a Features block on Split showcase with the palette scene, whose pause controls H-focus measures
// (fixture-animation-pauses.php). Each scene draws in a capsule of its own, plays
// with a pause control, stands still under reduced motion until played, and its field shows it in the entry editor.
// READ-ONLY.

// The Content block's entry id, which the seed records (seed-fixture-content.php).
const SITE_FACTS = process.env.FL_E2E_SITE_ROOT ? join(process.env.FL_E2E_SITE_ROOT, 'storage/e2e-fixture-site.json') : null;
const BLOCK_ID = SITE_FACTS !== null && existsSync(SITE_FACTS) ? String(JSON.parse(readFileSync(SITE_FACTS, 'utf8')).animationBlockId ?? '') : '';

const hosts = (page: Page): Locator => page.locator('[data-fl-animation]');
const controlOf = (host: Locator): Locator => host.locator('xpath=..').locator(':scope > [data-fl-animation-control]');

/**
 * @pre el is attached.
 * @post Returns el's computed colour, its animation's name, play state and delay.
 */
async function lookOf(el: Locator): Promise<{ color: string; name: string; state: string; delay: string }> {
  return el.evaluate((node) => {
    const style = getComputedStyle(node);
    return { color: style.color, name: style.animationName, state: style.animationPlayState, delay: style.animationDelay };
  });
}

/**
 * @pre the page holds the Brand's CSS.
 * @post Returns the colour the Brand's variable draws, as a computed colour.
 */
async function brandColor(page: Page, variable: string): Promise<string> {
  return page.evaluate((name) => {
    const probe = document.createElement('span');
    probe.style.color = `var(${name})`;
    document.body.append(probe);
    const color = getComputedStyle(probe).color;
    probe.remove();
    return color;
  }, variable);
}

test('draws each pasted scene in a capsule of its own, a chosen colour by the Brand\'s variable and the others as pasted', async ({ page }) => {
  await page.goto('/fixture-animation');
  await expect(hosts(page)).toHaveCount(7);
  const [content, palette, pulse] = await hosts(page).all();

  expect(await content!.evaluate((node) => node.shadowRoot !== null)).toBe(true);
  await expect(content!).toHaveAttribute('role', 'img');
  await expect(content!).toHaveAttribute('aria-label', 'The palette lights up its elements one by one');
  await expect(content!.locator('.pchip')).toHaveCount(10);
  expect((await lookOf(content!.locator('.pchip b').first())).color).toBe(await brandColor(page, '--fl-primary-600'));

  await expect(palette!).toHaveAttribute('aria-hidden', 'true');
  expect((await lookOf(palette!.locator('.pchip b').first())).color).toBe('rgb(46, 85, 245)');
  await expect(pulse!).toHaveAttribute('aria-label', 'A dot that beats');
  await expect(page.getByRole('heading', { name: 'Still' }).locator('xpath=..').locator('img')).toHaveCount(1);
});

test('a card on Illustrated Cards shows its scene across the card, on a 16:9 stage', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/fixture-animation');
  const card = hosts(page).nth(1);
  await card.scrollIntoViewIfNeeded();
  const [stage, scene] = await Promise.all([card.locator('xpath=..').boundingBox(), card.boundingBox()]);
  expect(stage).not.toBeNull();
  expect(scene).not.toBeNull();

  expect(stage?.width ?? 0).toBeGreaterThanOrEqual(300);
  expect((stage?.width ?? 0) / (stage?.height ?? 1)).toBeCloseTo(16 / 9, 1);
  expect(scene?.width ?? 0).toBeCloseTo(stage?.width ?? 0, 0);
  expect(scene?.height ?? 0).toBeCloseTo(stage?.height ?? 0, 0);
});

test('keeps its CSS in and the page\'s out', async ({ page }) => {
  await page.goto('/fixture-animation');
  const outside = await page.evaluate(() => {
    const style = document.createElement('style');
    style.textContent = '.pchip { outline: 5px solid red; }';
    document.head.append(style);
    const chip = document.createElement('span');
    chip.className = 'pchip';
    chip.textContent = 'outside';
    document.body.append(chip);
    const look = getComputedStyle(chip);
    return { padding: look.paddingLeft, animation: look.animationName };
  });

  expect(outside).toEqual({ padding: '0px', animation: 'none' });
  expect(await hosts(page).first().locator('.pchip').first().evaluate((node) => getComputedStyle(node).outlineStyle)).toBe('none');
});

test('keeps a scene that tries to cover the page inside its box (the security review of 2026-11-26)', async ({ page }) => {
  await page.goto('/fixture-animation');
  const host = hosts(page).nth(3);
  await host.scrollIntoViewIfNeeded();
  const box = await host.boundingBox();
  const overlay = await host.locator('.o').boundingBox();

  expect(box).not.toBeNull();
  expect(overlay).not.toBeNull();
  expect(overlay!.x).toBeGreaterThanOrEqual(box!.x - 1);
  expect(overlay!.y).toBeGreaterThanOrEqual(box!.y - 1);
  expect(overlay!.x + overlay!.width).toBeLessThanOrEqual(box!.x + box!.width + 1);
  expect(overlay!.y + overlay!.height).toBeLessThanOrEqual(box!.y + box!.height + 1);
  expect(await page.evaluate(() => document.elementFromPoint(5, 5)?.closest('[data-fl-animation]') === null)).toBe(true);
});

test('its pause control outranks the scene\'s own !important (the capsule\'s cascade layer)', async ({ page }) => {
  await page.goto('/fixture-animation');
  const host = hosts(page).nth(3);
  await host.scrollIntoViewIfNeeded();
  const overlay = host.locator('.o');
  expect((await lookOf(overlay)).state).toBe('running');

  await controlOf(host).click();
  await expect(host).toHaveAttribute('data-fl-animation', 'paused');
  expect((await lookOf(overlay)).state).toBe('paused');
});

test('draws an SVG scene whole, its clip path included: Grow\'s wipe hides the CMS screen to show the site', async ({ page }) => {
  await page.goto('/fixture-animation');
  const grow = hosts(page).nth(4);
  await grow.scrollIntoViewIfNeeded();
  await expect(grow).toHaveAttribute('aria-label', 'Pages added in the CMS grow the site\'s tree');

  // The CMS screen's title takes a point while the screen shows (30 % of the loop), and none once the clip path has
  // wiped it away (75 %): hit testing follows the clip path, which a scene without it would not have.
  const hits = await grow.evaluate(async (host) => {
    const root = host.shadowRoot as ShadowRoot;
    const title = [...root.querySelectorAll('text')].find((text) => text.textContent === 'Pages') as SVGTextElement;
    const at = async (ms: number): Promise<boolean> => {
      for (const animation of root.getAnimations()) {
        animation.pause();
        animation.currentTime = ms;
      }
      await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
      const box = title.getBoundingClientRect();
      return root.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2) === title;
    };
    return { shown: await at(3000), wiped: await at(7500), clip: root.querySelector('[clip-path]')?.getAttribute('clip-path') };
  });
  expect(hits).toEqual({ shown: true, wiped: false, clip: 'url(#grow-admin-clip)' });
});

test('plays its chips in turn, each by its index', async ({ page }) => {
  await page.goto('/fixture-animation');
  const host = hosts(page).first();
  await expect(host).toHaveAttribute('data-fl-animation', 'playing');
  const chips = await host.locator('.pchip').all();

  const looks = await Promise.all(chips.map(lookOf));
  expect(looks.map((look) => look.name)).toEqual(Array(10).fill('pchip'));
  expect(looks.map((look) => look.state)).toEqual(Array(10).fill('running'));
  expect(looks.map((look) => look.delay)).toEqual(['0s', '0.6s', '1.2s', '1.8s', '2.4s', '3s', '3.6s', '4.2s', '4.8s', '5.4s']);
});

test('pauses and plays again from its control, by pointer and by keyboard (WCAG 2.2.2)', async ({ page }) => {
  await page.goto('/fixture-animation');
  const host = hosts(page).first();
  const control = controlOf(host);
  const chip = host.locator('.pchip').first();
  await expect(control).toBeVisible();
  await expect(control).toHaveAccessibleName('Pause animation');
  await expect(control).toHaveAttribute('aria-pressed', 'false');

  await control.click();
  await expect(control).toHaveAttribute('aria-pressed', 'true');
  await expect(host).toHaveAttribute('data-fl-animation', 'paused');
  expect((await lookOf(chip)).state).toBe('paused');

  await control.focus();
  await page.keyboard.press('Enter');
  await expect(control).toHaveAttribute('aria-pressed', 'false');
  await expect(host).toHaveAttribute('data-fl-animation', 'playing');
  expect((await lookOf(chip)).state).toBe('running');
});

test('under reduced motion a scene starts still, its control pressed, and plays when asked', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto('/fixture-animation');
  const pulse = hosts(page).nth(2);
  const control = controlOf(pulse);
  const dot = pulse.locator('.dot');
  await pulse.scrollIntoViewIfNeeded();

  await expect(control).toHaveAttribute('aria-pressed', 'true');
  await expect(pulse).toHaveAttribute('data-fl-animation', 'paused');
  expect(await lookOf(dot)).toMatchObject({ name: 'beat', state: 'paused' });

  await control.click();
  await expect(pulse).toHaveAttribute('data-fl-animation', 'playing');
  expect((await lookOf(dot)).state).toBe('running');
});

test('the entry editor shows the scene, a Brand colour for each of its colours and its description', async ({ page }) => {
  test.skip(BLOCK_ID === '', 'The seed records the Content block\'s id (FL_E2E_SITE_ROOT).');
  await page.goto(`/admin/edit/${BLOCK_ID}`);
  // A Content block's image and animation are in its Media tab.
  await page.getByRole('tab', { name: 'Media' }).click();
  const input = page.locator('.fl-an');
  await expect(input).toBeVisible();

  await expect(input.locator('textarea')).toHaveValue(/<span class="pchip" style="--i: 0">/);
  await expect(input.locator('.fl-an__stage .pchip')).toHaveCount(10);
  await expect(input.locator('.fl-an__var')).toHaveText(['--panel', '--line', '--struct', '--struct-soft']);
  await expect(input.locator('.fl-an__color').nth(2).getByRole('button')).toContainText('Primary 600');
  await expect(input.locator('.fl-an__color').nth(0).getByRole('button')).toContainText('Keep its colour');
  await expect(input.getByLabel('Description')).toHaveValue('The palette lights up its elements one by one');
});

test('the entry editor\'s colour menu opens under its button inside Craft\'s slideout, not off to its side', async ({ page }) => {
  test.skip(BLOCK_ID === '', 'The seed records the Content block\'s id (FL_E2E_SITE_ROOT).');
  // The slideout's panel has will-change: transform and container-type: inline-size, either of which makes it the
  // containing block of a position: fixed popup: the menu must sit in the top layer to open where its button is.
  await page.goto('/admin/dashboard');
  await page.evaluate((id) => {
    (window as unknown as { Craft: { createElementEditor(type: string, settings: { elementId: number }): unknown } }).Craft.createElementEditor('craft\\elements\\Entry', { elementId: Number(id) });
  }, BLOCK_ID);
  const slideout = page.locator('.slideout');
  await slideout.getByRole('tab', { name: 'Media' }).click();
  const button = slideout.locator('.fl-an__color').first().getByRole('button');
  await button.click();
  const popup = slideout.locator('.fl-sm__popup');
  await expect(popup.getByRole('listbox')).toBeVisible();

  const [trigger, menu] = await Promise.all([button.boundingBox(), popup.boundingBox()]);
  const view = page.viewportSize();
  expect(trigger).not.toBeNull();
  expect(menu).not.toBeNull();
  // It opens below its button, or above it where the window has more room there, a few pixels from it either way.
  const gap = (await popup.evaluate((element) => element.classList.contains('is-above')))
    ? (trigger?.y ?? 0) - ((menu?.y ?? 0) + (menu?.height ?? 0))
    : (menu?.y ?? 0) - ((trigger?.y ?? 0) + (trigger?.height ?? 0));
  expect(Math.abs((menu?.x ?? 0) - (trigger?.x ?? 0))).toBeLessThan(2);
  expect(gap).toBeGreaterThanOrEqual(0);
  expect(gap).toBeLessThan(12);
  expect(menu?.y ?? -1).toBeGreaterThanOrEqual(0);
  expect((menu?.x ?? 0) + (menu?.width ?? 0)).toBeLessThanOrEqual(view?.width ?? 0);
});
