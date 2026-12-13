import { expect, test, type Page } from '../test';
import { pick } from '../select-menu';
import { watchConsole } from '../console-errors';

// Agent C (preview), read-only: nothing here saves. P4-CONTRACTS §4, §6.3.
const HERO_SPLIT = '/admin/fields-library/presets/hero/de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
const NAV_LEFT = '/admin/fields-library/presets/nav/66f46f17-7ee5-48b8-9012-27d78ac53af3';
const BUTTON_PRIMARY = '/admin/fields-library/presets/button-style/427378fc-e682-4fdc-9d80-7f551f488c8e';
const AREA_NAV = '/admin/fields-library/presets/area-nav/45eddc2b-16d0-4874-9fb5-48c7daa1c88f';

/**
 * @pre the editor page is open.
 * @post The preview frame's bridge reported ready.
 */
async function frameReady(page: Page): Promise<void> {
  await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
}

test.describe('preview pane (C)', () => {
  test.beforeEach(async ({ page }) => {
    await page.addInitScript(() => window.localStorage.setItem('fields-library:reconcile', '1'));
  });

  test('loads the frame with the bridge, follows the viewport and zoom, selects from the frame', async ({ page }) => {
    const problems = watchConsole(page, { reconcile: true });
    await page.goto(HERO_SPLIT);
    await frameReady(page);
    const iframe = page.locator('iframe[data-fl-frame]');
    const frame = page.frameLocator('iframe[data-fl-frame]');

    await expect(frame.locator('[data-fl-component="hero"]')).toHaveCount(1);
    await expect(iframe).toHaveCSS('width', '390px');
    await expect(page.locator('[data-fl-viewport]')).toContainText('390 px');

    const overlayBoxes = (selector: string) =>
      page.frame({ url: /fields-library\/preview/ })!.evaluate((sel) => document.querySelector('[data-fl-editor-overlay]')?.shadowRoot?.querySelectorAll(sel).length ?? -1, selector);
    await expect.poll(() => overlayBoxes('.ann')).toBe(0);
    await page.locator('[data-action="annotations"]').click();
    await expect.poll(() => overlayBoxes('.ann')).toBeGreaterThan(3);

    await frame.locator('[data-fl-node="heading.title"]').click();
    await expect.poll(() => overlayBoxes('.select')).toBe(1);
    await expect(page.locator('[aria-selected="true"]').first()).toBeVisible();

    await pick(page.locator('#fl-pv-zoom'), '50');
    await expect(iframe).toHaveAttribute('style', /scale\(0\.5\)/);
    await pick(page.locator('#fl-pv-zoom'), 'fit');

    await page.locator('[data-action="source"]').click();
    const code = page.locator('.fl-pv-src__code');
    await expect(code).toContainText('The platform modern teams build on');
    await expect(code).not.toContainText('data-fl-node');
    await page.locator('[data-action="source"]').click();
    await expect(iframe).toBeVisible();

    await expect(page.locator('[data-fl-preview] [role="alert"]')).toHaveCount(0);
    expect(problems).toEqual([]);
  });

  test('patches a style change at once and keeps it after the server render', async ({ page }) => {
    const problems = watchConsole(page, { reconcile: true });
    await page.goto(HERO_SPLIT);
    await frameReady(page);
    const frame = page.frameLocator('iframe[data-fl-frame]');
    await frame.locator('[data-fl-node="heading.title"]').click();
    const section = page.locator('#fl-ed-panel [data-section="typography"] button').first();
    await section.waitFor({ timeout: 5_000 }).catch(() => undefined);
    test.skip((await section.count()) === 0, 'The settings panel (B) is not built yet.');
    await section.click();
    const option = page.locator('#fl-ed-panel [data-group="textAlign"] [data-value="center"]').first();
    await option.waitFor({ timeout: 2_000 }).catch(() => undefined);
    test.skip((await option.count()) === 0, 'The settings panel (B) does not offer textAlign.');
    const title = frame.locator('[data-fl-node="heading.title"]');
    await expect(title).not.toHaveClass(/(^|\s)text-center(\s|$)/);
    await option.click();
    await expect(title).toHaveClass(/(^|\s)text-center(\s|$)/, { timeout: 200 });
    await page.waitForTimeout(1_200);
    await expect(title).toHaveClass(/(^|\s)text-center(\s|$)/);
    await expect(page.locator('[data-fl-preview] [role="alert"]')).toHaveCount(0);
    expect(problems).toEqual([]);
  });

  test('tells a site\'s own script of each server render: fl:render on the new root (HOOKS.md §11)', async ({ page }) => {
    const problems = watchConsole(page, { reconcile: true });
    await page.goto(HERO_SPLIT);
    await frameReady(page);
    const preview = page.frame({ url: /fields-library\/preview/ })!;
    await preview.evaluate(() => {
      const seen: (string | null)[] = [];
      (window as unknown as { flRenders: (string | null)[] }).flRenders = seen;
      document.addEventListener('fl:render', (event) => seen.push((event.target as Element).getAttribute('data-fl-component')));
    });
    const renders = () => preview.evaluate(() => (window as unknown as { flRenders: (string | null)[] }).flRenders);
    const frame = page.frameLocator('iframe[data-fl-frame]');
    await frame.locator('[data-fl-node="heading.title"]').click();
    const section = page.locator('#fl-ed-panel [data-section="typography"] button').first();
    await section.waitFor({ timeout: 5_000 }).catch(() => undefined);
    test.skip((await section.count()) === 0, 'The settings panel (B) is not built yet.');
    await section.click();
    const option = page.locator('#fl-ed-panel [data-group="textAlign"] [data-value="center"]').first();
    await option.waitFor({ timeout: 2_000 }).catch(() => undefined);
    test.skip((await option.count()) === 0, 'The settings panel (B) does not offer textAlign.');
    expect(await renders()).toEqual([]);
    await option.click();

    await expect.poll(renders, { timeout: 5_000 }).toEqual(['hero']);
    await expect(frame.locator('[data-fl-node="heading.title"]')).toHaveClass(/(^|\s)text-center(\s|$)/);
    expect(problems).toEqual([]);
  });

  test('shows hover styles of the selected node while the Hover state is edited (PV8)', async ({ page }) => {
    const problems = watchConsole(page, { reconcile: true });
    await page.goto(HERO_SPLIT);
    await frameReady(page);
    const frame = page.frameLocator('iframe[data-fl-frame]');
    const title = frame.locator('[data-fl-node="heading.title"]');
    await title.click();
    const hover = page.locator('#fl-ed-panel .fl-panel__state[data-state="hover"]');
    await hover.waitFor({ timeout: 5_000 }).catch(() => undefined);
    test.skip((await hover.count()) === 0, 'The settings panel (B) has no state switcher.');
    await hover.click();
    await expect(title).toHaveAttribute('data-fl-force-hover', '');
    await page.locator('#fl-ed-panel [data-section="typography"] button').first().click();
    await pick(page.locator('#fl-ed-panel [data-group="textColor"]').first(), 'primary-500');
    // The active Brand's primary 500, resolved in the frame, whichever design system's Brand is loaded.
    const primary = await title.evaluate((element) => {
      const probe = element.ownerDocument.createElement('span');
      probe.style.color = 'var(--fl-primary-500)';
      element.ownerDocument.body.append(probe);
      const color = getComputedStyle(probe).color;
      probe.remove();
      return color;
    });
    await expect(title).toHaveCSS('color', primary);
    await page.locator('#fl-ed-panel .fl-panel__state[data-state="base"]').click();
    await expect(title).not.toHaveAttribute('data-fl-force-hover', '');
    await expect(title).not.toHaveCSS('color', primary);
    expect(problems).toEqual([]);
  });

  test('moves the preview like Figma: Space+drag over the frame, the wheel, the hand tool; a click with Space held selects nothing (P7)', async ({ page }) => {
    const problems = watchConsole(page, { reconcile: true });
    await page.goto(HERO_SPLIT);
    await frameReady(page);
    const stage = page.locator('[data-fl-stage]');
    const offset = async (): Promise<{ x: number; y: number }> =>
      stage.evaluate((el) => {
        const m = /translate\((-?[\d.]+)px, (-?[\d.]+)px\)/.exec((el as HTMLElement).style.transform);
        return { x: Number(m?.[1]), y: Number(m?.[2]) };
      });
    const frameBox = (await page.locator('iframe[data-fl-frame]').boundingBox())!;
    const over = { x: frameBox.x + frameBox.width / 2, y: frameBox.y + 120 };

    const start = await offset();
    await page.mouse.move(over.x, over.y);
    await page.keyboard.down('Space');
    await expect(page.locator('[data-fl-canvas]')).toHaveClass(/is-hand/);
    await page.mouse.down();
    await page.mouse.move(over.x - 60, over.y - 80, { steps: 5 });
    await page.mouse.up();
    await page.keyboard.up('Space');
    expect(await offset()).toEqual({ x: start.x - 60, y: start.y - 80 });
    await expect(page.locator('#fl-ed-tree [role="treeitem"][aria-selected="true"]')).toHaveCount(0);

    const before = await offset();
    await page.mouse.move(over.x - 60, over.y - 80);
    await page.mouse.wheel(0, 200);
    await expect.poll(offset).toEqual({ x: before.x, y: before.y - 200 });

    await page.locator('[data-action="hand"]').click();
    await expect(page.locator('[data-action="hand"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('[data-fl-shield]')).toBeVisible();
    await page.locator('[data-action="hand"]').click();
    await expect(page.locator('[data-fl-shield]')).toHaveCount(0);
    expect(problems).toEqual([]);
  });

  test('opens a nav dropdown while something in it is selected, with no state buttons (P7)', async ({ page }) => {
    const problems = watchConsole(page, { reconcile: true });
    await page.goto(NAV_LEFT);
    await frameReady(page);
    const frame = page.frameLocator('iframe[data-fl-frame]');
    await expect(page.locator('[data-preview-state]')).toHaveCount(0);

    // One breakpoint drives the tab, the frame width and the rendered nav (Q8): desktop links show at lg.
    await expect(frame.locator('[data-fl-node="links"] ul').first()).toBeHidden();
    await page.locator('#fl-ed-panel .fl-bps__tabs [data-bp="lg"]').click();
    await expect(page.locator('iframe[data-fl-frame]')).toHaveCSS('width', '1024px');
    await expect(frame.locator('[data-fl-node="links"] ul').first()).toBeVisible();

    await page.locator('#fl-ed-tree [role="treeitem"][data-node-id="dropdownLink"]').click();
    await expect(frame.locator('[data-fl-dropdown]').first()).toHaveAttribute('data-fl-pinned', 'dropdownOpen');
    // Open, the panel shows; closed, it takes its preset's Closed look (P15: the runtime marks it data-fl-open).
    await expect(frame.locator('[data-fl-dropdown-panel]').first()).toHaveCSS('opacity', '1');
    await page.waitForTimeout(1_000);
    await expect(frame.locator('[data-fl-dropdown-panel]').first()).toHaveCSS('opacity', '1');
    await page.locator('#fl-ed-tree [role="treeitem"][data-node-id="link"]').click();
    await expect(frame.locator('[data-fl-dropdown-panel]').first()).not.toHaveAttribute('data-fl-open', /.*/);
    expect(problems).toEqual([]);
  });

  test('keeps an imported menu open while its panel is selected: the pin names its own state (HOOKS.md §1.5)', async ({ page }) => {
    const problems = watchConsole(page, { reconcile: true });
    await page.goto(`${AREA_NAV}?node=menuPanel&breakpoint=base`);
    await frameReady(page);
    const menu = page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-node="menuPanel"]');
    await expect(menu).toHaveAttribute('data-fl-pinned', 'menuOpen');
    await page.waitForTimeout(1_000);
    await expect(menu).toBeVisible();
    await page.locator('#fl-ed-tree [role="treeitem"]').first().click();
    await expect(menu).toBeHidden();
    expect(problems).toEqual([]);
  });

  test('shows a style preset as a specimen: centred on a transparent page over the dotted canvas (P7)', async ({ page }) => {
    const problems = watchConsole(page, { reconcile: true });
    await page.goto(BUTTON_PRIMARY);
    await frameReady(page);
    await expect(page.locator('[data-fl-canvas]')).toHaveAttribute('data-fl-specimen', 'light');
    const frame = page.frameLocator('iframe[data-fl-frame]');
    await expect(frame.locator('body')).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
    await expect(frame.locator('body')).toHaveCSS('justify-content', 'center');
    const button = frame.locator('[data-fl-node="button"]');
    const box = await button.boundingBox();
    const frameBox = await page.locator('iframe[data-fl-frame]').boundingBox();
    expect(box !== null && frameBox !== null).toBe(true);
    // Centred, and well inside the frame on every side.
    expect(Math.abs(box!.x + box!.width / 2 - (frameBox!.x + frameBox!.width / 2))).toBeLessThan(4);
    expect(box!.y).toBeGreaterThan(frameBox!.y + 16);
    await page.locator('[data-canvas-tone="dark"]').click();
    await expect(page.locator('[data-fl-canvas]')).toHaveAttribute('data-fl-specimen', 'dark');
    expect(problems).toEqual([]);
  });
});

test('the preview frame times a hover by an unsaved transition, and changes at once under reduced motion', async ({ page }) => {
  // Classes no stored preset uses, so the site's CSS lacks them and the frame's Tailwind runtime compiles them, as it
  // does a draft's: the transition groups write theirs under motion-safe: (docs/specs/A11Y.md).
  const DRAFT = 'bg-[#654321] hover:bg-[#123456] motion-safe:transition-colors motion-safe:duration-[777ms]';
  for (const reducedMotion of ['no-preference', 'reduce'] as const) {
    await page.emulateMedia({ reducedMotion });
    await page.goto('/admin/fields-library/preview/427378fc-e682-4fdc-9d80-7f551f488c8e');
    await page.mouse.move(0, 0);
    await page.evaluate((classes) => {
      const box = document.createElement('div');
      box.id = 'fl-e2e-draft';
      box.className = `${classes} w-24 h-24`;
      document.body.prepend(box);
    }, DRAFT);
    const box = page.locator('#fl-e2e-draft');
    await expect(box).toHaveCSS('background-color', 'rgb(101, 67, 33)');
    await box.hover();

    const running = await page.evaluate(() =>
      document.getAnimations().filter((animation) => animation instanceof CSSTransition)
        .map((animation) => `${(animation as CSSTransition).transitionProperty} ${String(animation.effect?.getComputedTiming().duration)}`),
    );
    if (reducedMotion === 'reduce') {
      expect(running).toEqual([]);
      await expect(box).toHaveCSS('background-color', 'rgb(18, 52, 86)');
    } else {
      expect(running).toContain('background-color 777');
    }
  }
});
