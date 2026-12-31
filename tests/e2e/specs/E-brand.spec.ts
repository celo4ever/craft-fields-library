import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Locator, type Page } from '../test';
import { audit, checkContrast, report } from '../a11y';
import { corners } from '../corners';
import { pick } from '../select-menu';

// Brand v2 (docs/specs/P4-BRAND.md), read-only checks: nothing here saves. The page and API are reached through
// their CP URL rules (BrandController::cpUrlRules()); until the orchestrator merges them into BaseFields, the
// same actions are reached through Craft's action URLs.

const PAGE_ROUTE = '/admin/fields-library/brand';
const PAGE_ACTION = '/admin/actions/fields-library/brand/index';
const API_ROUTE = '/admin/fields-library/api/brand';
const API_ACTION = '/admin/actions/fields-library/brand/get';

// The shipped Primary button style: white text on primary-500.
const PRIMARY_BUTTON: string = JSON.parse(readFileSync(resolve(dirname(fileURLToPath(import.meta.url)), '../../../src/components/button-style/presets/primary.json'), 'utf8')).uid;

/**
 * @pre the session is logged in.
 * @post Returns the URL that serves `route` (the CP rule), or `action` when the rule is not registered yet.
 */
async function reachable(page: Page, route: string, action: string): Promise<string> {
  const response = await page.request.get(route, { headers: { Accept: 'application/json' } });
  return response.status() === 404 ? action : route;
}

/**
 * @pre the session is logged in.
 * @post The Brand page is open and mounted.
 */
async function openBrand(page: Page): Promise<void> {
  await page.goto(await reachable(page, PAGE_ROUTE, PAGE_ACTION));
  await expect(page.locator('[data-fl-brand]')).toBeVisible();
}

/**
 * @pre a and b are computed colours, rgb() or rgba(), b opaque.
 * @post Returns their WCAG contrast ratio, a over b.
 */
function contrast(a: string, b: string): number {
  const channels = (colour: string): number[] => (colour.match(/[\d.]+/g) ?? []).map(Number);
  expect(channels(b)[3] ?? 1, `${b} is opaque`).toBe(1);
  const luminance = (colour: string): number => {
    const [r, g, bl] = channels(colour).slice(0, 3).map((c) => (c / 255 <= 0.04045 ? c / 255 / 12.92 : ((c / 255 + 0.055) / 1.055) ** 2.4));
    return 0.2126 * r + 0.7152 * g + 0.0722 * bl;
  };
  const [high, low] = [luminance(a), luminance(b)].sort((x, y) => y - x);
  return (high + 0.05) / (low + 0.05);
}

test.describe('Brand v2 (read-only)', () => {
  test('GET api/brand answers the stored brand from Project Config', async ({ page }) => {
    const response = await page.request.get(await reachable(page, API_ROUTE, API_ACTION), { headers: { Accept: 'application/json' } });
    expect(response.status()).toBe(200);
    const body = await response.json();
    expect(body.ok).toBe(true);
    expect(Object.keys(body.data)).toEqual(['brand', 'version', 'canEdit', 'mayLink', 'assets', 'marks', 'provenance']);
    const brand = body.data.brand as { schema: number; colors: { slug: string; hex: string }[]; textStyles: { slug: string; letterSpacings: { base: number } }[]; marks: unknown[] };
    expect(brand.schema).toBe(2);
    expect(brand.colors.find((c) => c.slug === 'primary-500')?.hex).toMatch(/^#[0-9a-f]{6}$/);
    expect(Array.isArray(brand.marks)).toBe(true);
    expect(brand.textStyles.map((s) => s.slug)).toEqual(expect.arrayContaining(['display', 'h1', 'h2', 'h3', 'body-lg', 'body-md', 'body-sm', 'caption']));
    expect(brand.textStyles.every((s) => typeof s.letterSpacings.base === 'number')).toBe(true);
    expect(typeof body.data.version).toBe('string');
  });

  test('POST api/brand without the CSRF token is refused, writing nothing', async ({ page }) => {
    const url = (await reachable(page, API_ROUTE, API_ACTION)).replace('/brand/get', '/brand/save');
    const response = await page.request.post(url, { data: { brand: {} }, headers: { Accept: 'application/json' } });
    expect(response.status()).toBeGreaterThanOrEqual(400);
  });

  test('the page shows the brand, marks edits dirty and previews them live, unsaved', async ({ page }) => {
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await openBrand(page);
    const before = await (await page.request.get(API_ROUTE, { headers: { Accept: 'application/json' } })).json();

    const primary = page.locator('#fl-brand-primary-hex');
    const stored = await primary.inputValue();
    expect(stored).toMatch(/^[0-9a-f]{6}$/);
    await expect(page.locator('[data-dirty]')).toHaveCount(0);
    await expect(page.locator('[data-scale]').first()).toHaveAttribute('data-scale', 'primary');
    await expect(page.locator('[data-css="colors"]')).toContainText('--fl-primary-300:');

    await primary.fill('ff0000');
    await expect(page.locator('[data-dirty]')).toHaveText('Unsaved changes');
    await expect(page.locator('[data-css="colors"]')).toContainText('--fl-primary-500: #ff0000;');

    const frame = page.frameLocator('[data-brand-frame]');
    await expect(frame.locator('#fl-brand-live')).toHaveCount(1, { timeout: 15000 });
    await expect
      .poll(async () => frame.locator('html').evaluate((el) => getComputedStyle(el).getPropertyValue('--fl-primary-500').trim()), { timeout: 10000 })
      .toBe('#ff0000');

    // Typing the stored 500 back does not undo the edit: the field generates the whole scale from one colour, and the
    // Brand's stops are its Figma file's, designed rather than generated. Leaving the page, its leave prompt accepted,
    // drops the draft.
    page.on('dialog', (dialog) => void dialog.accept());
    await page.reload();
    await expect(page.locator('[data-fl-brand]')).toBeVisible();
    await expect(primary).toHaveValue(stored);
    await expect(page.locator('[data-dirty]')).toHaveCount(0);
    const after = await (await page.request.get(API_ROUTE, { headers: { Accept: 'application/json' } })).json();
    expect(after.data.version).toBe(before.data.version);
    expect(errors).toEqual([]);
  });

  test('the Figma tab shows the Brand\'s source and the export on disk, opens from its URL, and reads without writing (BRAND-TOKENS.md phase 5)', async ({ page }) => {
    await page.goto(`${PAGE_ROUTE}?tab=figma`);
    await expect(page.locator('#fl-brand-tab-figma')).toHaveAttribute('aria-selected', 'true');
    await expect(page.locator('[data-fl-figma-source]')).toBeVisible();
    await expect(page.locator('[data-fl-figma-export]')).toHaveAttribute('data-state', /^(missing|unreadable|refused|invalid|ready)$/);
    await expect(page.locator('aside[aria-label="Live preview"]')).toHaveCount(0);
    const response = await page.request.get(`${API_ROUTE}/figma`, { headers: { Accept: 'application/json' } });
    expect(response.status()).toBe(200);
    const body = await response.json();
    expect(Object.keys(body.data)).toEqual(['source', 'export', 'rows', 'errors', 'notes', 'unfilled', 'version']);
    const brand = await (await page.request.get(API_ROUTE, { headers: { Accept: 'application/json' } })).json();
    expect(body.data.version).toBe(brand.data.version);
  });

  test('the type scale opens a style from the keyboard, and its breakpoint moves with the arrows', async ({ page }) => {
    await page.goto(`${PAGE_ROUTE}?tab=typography`);
    const toggle = page.locator('[data-action="toggle-style"]').first();
    await toggle.focus();
    await page.keyboard.press('Enter');
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(page.locator('.fl-brand-ts__editor').first()).toBeVisible();
    await page.keyboard.press('Space');
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');

    await page.locator('[data-fl-type-breakpoint] [data-bp="base"]').focus();
    await page.keyboard.press('ArrowRight');
    await expect(page.locator('[data-fl-type-breakpoint] [data-bp="sm"]')).toBeChecked();
    // A badge is a tag beside its label, never a bar across its column.
    const badge = page.locator('.fl-brand-badge').first();
    expect((await badge.boundingBox())?.width ?? 0).toBeLessThan(120);
  });

  test('Recalculate marks the page dirty (Q25), and tabs switch with the keyboard', async ({ page }) => {
    await openBrand(page);
    await page.locator('#fl-brand-tab-colors').focus();
    await page.keyboard.press('ArrowRight');
    await expect(page.locator('#fl-brand-tab-typography')).toHaveAttribute('aria-selected', 'true');
    // One specimen row per text style of the Brand, the library's eight and the ones its Figma files add, in order.
    const styles = JSON.parse((await page.locator('#fl-brand').getAttribute('data-boot')) ?? '{}').brand.textStyles as { slug: string }[];
    expect(styles.length).toBeGreaterThanOrEqual(8);
    await expect(page.locator('.fl-brand-pv__specimen-row')).toHaveCount(styles.length);
    expect(await page.locator('.fl-brand-pv__specimen-row').evaluateAll((rows) => rows.map((row) => row.getAttribute('data-style')))).toEqual(styles.map((style) => style.slug));
    await page.keyboard.press('ArrowRight');
    await expect(page.locator('#fl-brand-tab-spacing')).toHaveAttribute('aria-selected', 'true');

    await page.locator('#fl-brand-spacing-base').fill('5px');
    await page.locator('[data-action="recalculate"]').click();
    await expect(page.locator('#fl-brand-spacing-2xl')).toHaveValue('160px');
    await expect(page.locator('[data-dirty]')).toBeVisible();
  });

  test('Export downloads the whole Brand, and importing that file back previews no change and writes nothing', async ({ page }) => {
    await openBrand(page);
    const before = await (await page.request.get(API_ROUTE, { headers: { Accept: 'application/json' } })).json();
    const download = page.waitForEvent('download');
    await page.locator('[data-action="export-brand"]').click();
    const file = await download;
    expect(file.suggestedFilename()).toMatch(/^brand-[a-z0-9-]+-\d{4}-\d{2}-\d{2}\.json$/);
    const path = await file.path();
    const saved = JSON.parse(readFileSync(path, 'utf8'));
    expect(saved.schema).toBe('fields-library-brand@2');
    expect(saved.brand.schema).toBe(2);
    // The file holds the Figma file the active Brand was loaded from, whichever design system's it is.
    expect(saved.brand.source?.fileKey ?? null).toBe(before.data.brand.source?.fileKey ?? null);

    const preview = page.waitForResponse((r) => r.url().includes('/api/brand/load'));
    await page.locator('[data-field="brand-file"]').setInputFiles(path);
    const answer = await (await preview).json();
    expect(answer.data.dryRun).toBe(true);
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('It holds the Brand this site already has: loading it changes nothing.');
    await expect(dialog.locator('[data-action="confirm-load"]')).toBeDisabled();
    await dialog.locator('[data-action="cancel-load"]').click();
    await expect(dialog).toHaveCount(0);
    const after = await (await page.request.get(API_ROUTE, { headers: { Accept: 'application/json' } })).json();
    expect(after.data.version).toBe(before.data.version);
  });

  test('a light primary shows the texts it puts below WCAG AA, live on the shown preset and on every preset checked, unsaved', async ({ page }) => {
    test.setTimeout(240_000);
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await openBrand(page);
    await pick(page.locator('#fl-brand-cp-preset'), PRIMARY_BUTTON);
    const live = page.locator('[data-contrast-live]');
    await expect(live).toContainText('Contrast: every text meets WCAG AA.', { timeout: 20_000 });

    // White text on a light yellow is 1.5:1.
    await page.locator('#fl-brand-primary-hex').fill('facc15');
    await expect(live).toContainText('below WCAG AA', { timeout: 20_000 });
    await expect(live.locator('[data-contrast-failures] li').first()).toContainText('needs 4.5:1');

    await checkContrast(page);
    await expect(page.locator('[data-contrast-summary]')).toContainText('below WCAG AA in');
    const edit = page.locator('[data-contrast-preset] [data-action="edit-contrast"]').first();
    await expect(edit).toHaveAttribute('href', /\/admin\/fields-library\/presets\/[a-z0-9-]+\/[0-9a-f-]{36}(\?node=.+)?$/);
    await expect(page.locator('[data-contrast-stale]')).toHaveCount(0);

    await page.locator('#fl-brand-primary-hex').fill('ef4444');
    await expect(page.locator('[data-contrast-stale]')).toBeVisible();
    expect(errors).toEqual([]);
  });
});

// The Motion tab's values, under the choice they belong to (docs/specs/MOTION-SYSTEM.md §8): a change replays that
// choice's demo on the stage once its burst of changes is over, Counter's demo rolls the mock button's whole label, and a
// curve field's named curves check the one it holds.
// Read-only as above: nothing is saved, and leaving the page drops the draft.
test.describe('the Motion tab (read-only)', () => {
  test.beforeEach(async ({ page }) => {
    page.on('dialog', (dialog) => void dialog.accept());
    await openBrand(page);
    await page.getByRole('tab', { name: 'Motion' }).click();
    await expect(page.locator('[data-motion-frame]')).toBeVisible();
    const details = page.locator('[data-fold="motion-details"] > .fl-brand-fold__heading > .fl-brand-fold__head');
    if ((await details.getAttribute('aria-expanded')) !== 'true') {
      await details.click();
    }
  });

  test('a value under Button hover replays the button\'s demo once its burst of changes is over, and only that one', async ({ page }) => {
    const before = await (await page.request.get(API_ROUTE, { headers: { Accept: 'application/json' } })).json();
    const group = page.locator('[data-motion-group="buttonHover"]');
    const button = page.frameLocator('[data-motion-frame]').locator('[data-mock-button]');
    await expect(button).toHaveCount(1, { timeout: 15_000 });
    await group.locator('[data-motion-chip="lift"]').click();
    await expect(group.locator('[data-motion-chip="lift"]')).toHaveAttribute('aria-checked', 'true');
    // The chip's own demo plays at once; it is over before the values change.
    await expect(button).toHaveAttribute('data-fl-demo-hover', '');
    await expect(button).not.toHaveAttribute('data-fl-demo-hover', { timeout: 5_000 });

    // Each part a demo hovers from now on, and the field's last input, on the page's clock.
    const field = group.locator('[data-motion-value="liftPx"] input');
    await field.evaluate((input) => {
      const seen = { input: 0, hovered: [] as { at: number; part: string }[] };
      Object.assign(window, { __flDemo: seen });
      input.addEventListener('input', () => { seen.input = performance.now(); });
      const frame = document.querySelector<HTMLIFrameElement>('[data-motion-frame]')!;
      new MutationObserver((records) => {
        for (const record of records) {
          const node = record.target as Element;
          if (node.hasAttribute('data-fl-demo-hover')) seen.hovered.push({ at: performance.now(), part: node.hasAttribute('data-mock-button') ? 'button' : (node.getAttributeNames().find((name) => name.startsWith('data-mock')) ?? node.className) });
        }
      }).observe(frame.contentDocument!, { subtree: true, attributes: true, attributeFilter: ['data-fl-demo-hover'] });
    });
    await field.fill('');
    await field.pressSequentially('10', { delay: 120 });
    await expect(page.locator('[data-dirty]')).toHaveText('Unsaved changes');
    await expect.poll(() => page.evaluate(() => (window as unknown as { __flDemo: { hovered: unknown[] } }).__flDemo.hovered.length), { timeout: 5_000 }).toBeGreaterThan(0);
    await page.waitForTimeout(1_000);
    const seen = await page.evaluate(() => (window as unknown as { __flDemo: { input: number; hovered: { at: number; part: string }[] } }).__flDemo);
    expect(seen.hovered.map((h) => h.part), 'the button\'s demo, once for the burst').toEqual(['button']);
    // At least REPLAY_MS (350) after the last input, wherever the machine's load puts it later.
    expect(seen.hovered[0].at - seen.input, 'it waits for the burst to end').toBeGreaterThanOrEqual(300);
    expect(seen.hovered[0].at - seen.input).toBeLessThan(3_000);

    await page.reload();
    await expect(page.locator('[data-fl-brand]')).toBeVisible();
    const after = await (await page.request.get(API_ROUTE, { headers: { Accept: 'application/json' } })).json();
    expect(after.data.version, 'nothing saved').toBe(before.data.version);
  });

  test('Counter under Button hover rolls the mock button\'s whole label in its demo, as the site does', async ({ page }) => {
    const group = page.locator('[data-motion-group="buttonHover"]');
    await expect(page.frameLocator('[data-motion-frame]').locator('[data-mock-button]')).toHaveCount(1, { timeout: 15_000 });
    // The demo hovers by attribute, so no pointer enters the button: each time it does, its label is read once its roll ends.
    await page.evaluate(() => {
      const doc = document.querySelector<HTMLIFrameElement>('[data-motion-frame]')!.contentDocument!;
      const seen: { travel: string; height: number; inside: number }[] = [];
      Object.assign(window, { __flRoll: seen });
      new MutationObserver((records) => {
        for (const record of records) {
          const node = record.target as HTMLElement;
          const out = node.querySelector<HTMLElement>(':scope > [data-fl-fx-layer="out"]');
          if (!node.hasAttribute('data-mock-button') || !node.hasAttribute('data-fl-demo-hover') || out === null) continue;
          void doc.defaultView!.getComputedStyle(out).transform;
          void Promise.allSettled(out.getAnimations().map((animation) => animation.finished)).then(() => {
            const box = node.getBoundingClientRect();
            const label = out.getBoundingClientRect();
            seen.push({ travel: node.style.getPropertyValue('--fl-fx-travel'), height: node.offsetHeight, inside: Math.max(0, Math.min(label.bottom, box.bottom) - Math.max(label.top, box.top)) });
          });
        }
      }).observe(doc, { subtree: true, attributes: true, attributeFilter: ['data-fl-demo-hover'] });
    });
    await group.locator('[data-motion-chip="roll"]').click();
    await expect(group.locator('[data-motion-chip="roll"]')).toHaveAttribute('aria-checked', 'true');
    await expect.poll(() => page.evaluate(() => (window as unknown as { __flRoll: unknown[] }).__flRoll.length), { message: 'the chip\'s demo rolled the button' }).toBeGreaterThan(0);
    const [roll] = await page.evaluate(() => (window as unknown as { __flRoll: { travel: string; height: number; inside: number }[] }).__flRoll);
    expect(roll.travel, 'the demo measured the travel: the button\'s height').toBe(`${roll.height}px`);
    expect(roll.inside, 'none of the first label is left in the button').toBeCloseTo(0, 0);
  });

  test('Side rail shows on the stage, Rail radius rounding the track and the fill mid-scroll and while the demo sweeps', async ({ page }) => {
    const before = await (await page.request.get(API_ROUTE, { headers: { Accept: 'application/json' } })).json();
    const group = page.locator('[data-motion-group="scrollIndicator"]');
    const chip = group.locator('[data-motion-chip="rail"]');
    const value = (key: string): Locator => group.locator(`[data-motion-value="${key}"] input`);
    const stage = page.frameLocator('[data-motion-frame]');
    const rail = stage.locator('.fl-sys-progress');
    const fill = rail.locator('.fl-sys-progress-fill');
    const width = (): Promise<string> => rail.evaluate((node) => getComputedStyle(node).width);
    const sweeps = (): Promise<number> => rail.evaluate((node) => node.getAnimations().length);
    const RADIUS = 3;
    const round = Array.from({ length: 4 }, () => [RADIUS, RADIUS]);
    const drawn = async (target: Locator): Promise<number[][]> => (await target.evaluate(corners)).map((corner) => corner.map((r) => Math.round(r * 100) / 100));
    await expect(stage.locator('[data-mock-button]')).toHaveCount(1, { timeout: 15_000 });

    await chip.click();
    await expect(chip).toHaveAttribute('aria-checked', 'true');
    // The stage is narrower than 48rem, below which the site hides the rail: it draws the rail as a desktop does.
    await expect(rail, 'the stage shows the rail').toBeVisible();
    expect(await width(), 'as wide as Rail width says').toBe(`${await value('railWidth').inputValue()}px`);
    await expect.poll(sweeps, { message: 'the chip\'s sweep ends' }).toBe(0);
    await value('railWidth').fill(String(2 * RADIUS));
    await value('railRadius').fill(String(RADIUS));
    await expect.poll(width).toBe(`${2 * RADIUS}px`);
    // The values replay the sweep once their burst is over: it starts, then ends.
    await expect.poll(sweeps, { message: 'the values replay the sweep' }).toBeGreaterThan(0);
    await expect.poll(sweeps).toBe(0);

    await rail.evaluate((node) => {
      const mock = node.ownerDocument.scrollingElement!;
      mock.scrollTop = (mock.scrollHeight - mock.clientHeight) / 2;
    });
    const progress = (): Promise<number> => rail.evaluate((node) => Number(node.style.getPropertyValue('--fl-scroll-progress')));
    await expect.poll(progress, { message: 'the mock scrolled to half its room' }).toBeGreaterThan(0.3);
    expect(await progress()).toBeLessThan(0.7);
    expect(await drawn(rail), 'the track mid-scroll').toEqual(round);
    expect(await drawn(fill), 'the fill mid-scroll').toEqual(round);

    // The demo sweeps the scroll's progress itself: caught as it starts and paused, it is read every 25 ms of its
    // 1250, on whatever curve the rhythm gives it. Its corners are the track's wherever the fill is taller than its two
    // rounded ends (a scale of 2 × Rail radius / the rail's height on), as no shorter fill can carry them.
    const caught = rail.evaluate((node) => new Promise<void>((resolve, reject) => {
      const start = performance.now();
      const look = (): void => {
        const [sweep] = node.getAnimations();
        if (sweep !== undefined) {
          sweep.pause();
          resolve();
        } else if (performance.now() - start > 5_000) reject(new Error('no sweep started'));
        else requestAnimationFrame(look);
      };
      look();
    }));
    await chip.click();
    await caught;
    const height = await rail.evaluate((node) => (node as HTMLElement).offsetHeight);
    const scales = new Set<number>();
    const unlike: string[] = [];
    for (let at = 0; at < 1250; at += 25) {
      await rail.evaluate((node, time) => { node.getAnimations()[0].currentTime = time; }, at);
      const scale = await fill.evaluate((node) => new DOMMatrixReadOnly(getComputedStyle(node).transform).d);
      scales.add(Math.round(scale * 1000) / 1000);
      if (scale * height < 2 * RADIUS + 0.01) continue;
      const seen = await drawn(fill);
      if (JSON.stringify(seen) !== JSON.stringify(round)) unlike.push(`${at} ms, scale ${scale}: ${JSON.stringify(seen)}`);
    }
    // Corners alone hold under a sweep that jumps from one keyframe to the next: the values it passes through tell it.
    expect(scales.size, `the sweep passes through its values, not only its keyframes': ${[...scales].join(', ')}`).toBeGreaterThan(3);
    expect(unlike, 'the fill\'s corners as it sweeps').toEqual([]);
    expect(await drawn(rail), 'the track as it sweeps').toEqual(round);
    await rail.evaluate((node) => node.getAnimations()[0].finish());

    await page.reload();
    await expect(page.locator('[data-fl-brand]')).toBeVisible();
    const after = await (await page.request.get(API_ROUTE, { headers: { Accept: 'application/json' } })).json();
    expect(after.data.version, 'nothing saved').toBe(before.data.version);
  });

  test('the checked chip keeps its label legible under the pointer', async ({ page }) => {
    const chip = page.locator('[data-motion-group="scrollIndicator"] [data-motion-chip="rail"]');
    await chip.click();
    await expect(chip).toHaveAttribute('aria-checked', 'true');
    await chip.hover();
    expect(await chip.evaluate((node) => node.matches(':hover')), 'the pointer is on it').toBe(true);
    await chip.evaluate((node) => Promise.all(node.getAnimations().map((animation) => animation.finished)));
    const [ink, ground] = await chip.evaluate((node) => [getComputedStyle(node).color, getComputedStyle(node).backgroundColor]);
    expect(contrast(ink, ground), `${ink} on ${ground}`).toBeGreaterThanOrEqual(4.5);
    const findings = await audit(page, 'brand/motion/chip-checked-hover', { include: ['[data-motion-group="scrollIndicator"] [data-motion-chip="rail"]'] });
    expect(findings, report(findings)).toEqual([]);
  });

  test('a curve chip sets its curve and is the one checked; a curve typed by hand checks its chip, spaces aside', async ({ page }) => {
    const ease = page.locator('[data-motion-group="rhythm"] [data-motion-value="ease"]');
    const field = ease.locator('input');
    const checked = (): Promise<string[]> => ease.locator('[data-curve]').evaluateAll((chips) => chips.filter((chip) => chip.getAttribute('aria-checked') === 'true').map((chip) => chip.getAttribute('data-curve') ?? ''));
    // Each chip names its curve in its title, the value it sets.
    const curve = async (name: string): Promise<string> => (await ease.locator(`[data-curve="${name}"]`).getAttribute('title')) ?? '';
    expect(await curve('Overshoot')).toMatch(/^cubic-bezier\(/);

    await ease.locator('[data-curve="Overshoot"]').click();
    await expect(field).toHaveValue(await curve('Overshoot'));
    await expect.poll(checked).toEqual(['Overshoot']);
    await expect(page.locator('[data-dirty]')).toHaveText('Unsaved changes');

    await field.fill((await curve('Expressive')).replace(/\s+/g, ''));
    await expect.poll(checked, { message: 'typed without its spaces, the curve is still Expressive' }).toEqual(['Expressive']);

    await field.fill('cubic-bezier(0.5, 0, 0.5, 1)');
    await expect.poll(checked, { message: 'a curve no chip names checks none' }).toEqual([]);
  });
});
