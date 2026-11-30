import { expect, test, type Locator, type Page } from '@playwright/test';

// A Section's shape dividers (docs/specs/DIVIDERS.md) on the fixture site: Wave band and Slant band through the user guide's
// live previews of the shipped presets, each ending in its shape at its bottom edge only, and the editor's Shape
// swatches. READ-ONLY: the editor's pick is never saved.

const PREVIEW = '/docs/preview/section/band-dark-wave';
const SLANT_PREVIEW = '/docs/preview/section/band-slant';
const BAND_DARK_WAVE = '/admin/fields-library/presets/section/ec327190-ced9-4343-9a4d-4c031b20a18a';

/**
 * @pre el is visible.
 * @post Returns the colour painted at (x, y), fractions of el's box, read from a screenshot of it decoded in a blank
 *       page, so what the divider and the band behind it draw is measured, not their styles.
 */
async function colourAt(page: Page, el: Locator, x: number, y: number): Promise<[number, number, number]> {
  const png = await el.screenshot({ animations: 'disabled' });
  const blank = await page.context().newPage();
  try {
    return await blank.evaluate(
      async ({ src, x, y }) => {
        const img = new Image();
        img.src = src;
        await img.decode();
        const canvas = document.createElement('canvas');
        canvas.width = img.width;
        canvas.height = img.height;
        const context = canvas.getContext('2d');
        if (context === null) {
          throw new Error('no 2d context');
        }
        context.drawImage(img, 0, 0);
        const [r, g, b] = context.getImageData(Math.floor(x * (img.width - 1)), Math.floor(y * (img.height - 1)), 1, 1).data;
        return [r, g, b] as [number, number, number];
      },
      { src: `data:image/png;base64,${png.toString('base64')}`, x, y },
    );
  } finally {
    await blank.close();
  }
}

const white = (c: [number, number, number]): boolean => c.every((v) => v > 235);
const dark = (c: [number, number, number]): boolean => c.every((v) => v < 80);

for (const [width, height] of [[1280, 64], [375, 40]] as const) {
  test(`Wave band ends in a white wave at its bottom edge only, and Slant band in a white slant, at ${width} px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    for (const [url, shape] of [[PREVIEW, 'wave'], [SLANT_PREVIEW, 'slant']] as const) {
      await page.goto(url);
      const section = page.locator('[data-fl-component="section"]').first();
      const bottom = section.locator('[data-fl-node="dividerBottom"]');
      await expect(bottom).toBeVisible();
      await expect(section.locator('[data-fl-node="dividerTop"]'), `${shape}: no top divider`).toHaveCount(0);

      const band = (await section.boundingBox())!;
      const box = (await bottom.boundingBox())!;
      expect(Math.abs(box.x - band.x), shape).toBeLessThan(1);
      expect(Math.abs(box.width - band.width), shape).toBeLessThan(1);
      expect(Math.abs(box.height - height), shape).toBeLessThan(1);
      expect(Math.abs(box.y + box.height - (band.y + band.height)), shape).toBeLessThan(1);
      expect(await bottom.getAttribute('aria-hidden')).toBe('true');
      if (shape === 'wave') {
        // The wave's crest stands at a quarter of the width, its trough at three quarters: halfway down, the first is
        // inside the white shape and the second shows the dark band through it.
        expect(white(await colourAt(page, bottom, 0.25, 0.5)), 'the crest is white').toBe(true);
        expect(dark(await colourAt(page, bottom, 0.75, 0.5)), 'the band shows above the trough').toBe(true);
      } else {
        // The slant rises from the bottom-left corner to the top-right one: halfway down, three quarters across is
        // inside the white shape and a quarter across shows the grey band, a colour of its own.
        const inside = await colourAt(page, bottom, 0.75, 0.5);
        const outside = await colourAt(page, bottom, 0.25, 0.5);
        expect(inside.every((v) => v >= 253), 'the slant is white').toBe(true);
        expect(outside.some((v, i) => Math.abs(v - inside[i]!) > 3), 'the band shows above the slant').toBe(true);
      }
    }
  });
}

test('the editor offers the twelve shapes on a divider as swatches, and a pick redraws it in the frame', async ({ page }) => {
  await page.goto(BAND_DARK_WAVE);
  await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
  const frame = page.frameLocator('iframe[data-fl-frame]');
  await page.locator('#fl-ed-tree [role="treeitem"][data-node-id="dividerBottom"]').click();
  const head = page.locator('button[aria-controls="fl-panel-section-shape"]');
  if ((await head.getAttribute('aria-expanded')) !== 'true') {
    await head.click();
  }
  const panel = page.locator('#fl-panel-section-shape');
  const shapes = panel.locator('[data-widget="pills"][data-group="shape"] button[data-value]');

  await expect(shapes).toHaveCount(12);
  await expect(shapes.filter({ has: page.locator('[data-preview]') })).toHaveCount(12);
  await expect(panel.locator('[data-group="shapeRepeat"] button[data-value]')).toHaveCount(6);
  await expect(shapes.and(page.locator('[data-value="wave"]'))).toHaveAttribute('aria-pressed', 'true');
  await shapes.and(page.locator('[data-value="zigzag"]')).click();
  await expect(frame.locator('[data-fl-node="dividerBottom"]')).toHaveClass(/(^|\s)fl-shape-zigzag(\s|$)/);
  // Wave band shows its bottom divider only: the top one, hidden, is left out of the frame.
  await expect(frame.locator('[data-fl-node="dividerTop"]')).toHaveCount(0);
});
