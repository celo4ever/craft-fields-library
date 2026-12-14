import { expect, type Locator, type Page, test } from '../test';

// Read-only checks of the editor widgets (agent A, P4-CONTRACTS §6.2) in the live CP editor: nothing is
// saved. Hero "split" is the shipped preset: title textStyle {base: h2, md: h1, lg: h1}, textColor ink,
// section paddingAll md, button ref to a button-style preset.
const HERO_SPLIT = '/admin/fields-library/presets/hero/de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
const BUTTON_PRIMARY = '/admin/fields-library/presets/button-style/427378fc-e682-4fdc-9d80-7f551f488c8e';

/**
 * @pre the editor page is open.
 * @post The tree node is selected and the panel section `section` is expanded; returns the panel.
 */
async function selectNode(page: Page, nodeId: string, section: string): Promise<Locator> {
  await page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${nodeId}"]`).click();
  const head = page.locator(`button[aria-controls="fl-panel-section-${section}"]`);
  if ((await head.getAttribute('aria-expanded')) !== 'true') {
    await head.click();
  }
  return page.locator(`#fl-panel-section-${section}`);
}

test.describe('editor widgets (read-only)', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto(HERO_SPLIT);
    await expect(page.locator('[data-fl-editor]')).toBeVisible();
  });

  test('the overrides list the Brand\'s sizes under their text style and say what the style gives', async ({ page }) => {
    const typo = await selectNode(page, 'heading.title', 'typography');
    const size = typo.locator('[data-widget="select"][data-group="textSize"] [data-select-menu]');
    await expect(size.locator('[data-select-trigger]')).toHaveText('From the text style');
    await size.locator('[data-select-trigger]').click();
    expect(await size.locator('[role="group"]').count()).toBeGreaterThan(0);
    await expect(size.locator('[role="option"][data-value=""]')).toHaveText('From the text style');
    await page.keyboard.press('Escape');
    await expect(typo.locator('.fl-grow[data-group="textSize"] [data-from-style]')).toContainText('px');
    await expect(typo.locator('.fl-grow[data-group="lineHeight"] [data-from-style]')).toContainText(' · ');
    // The title sets its own weight, a strip of named weights.
    await expect(typo.locator('.fl-grow[data-group="fontWeight"] [data-from-style]')).toHaveCount(0);
    await expect(typo.locator('[data-widget="segmented"][data-group="fontWeight"] button[data-value="semibold"]')).toHaveText('Semibold');
    await expect(typo.locator('[data-widget="segmented"][data-group="fontWeight"] button[data-value="semibold"]')).toHaveAttribute('aria-pressed', 'true');
  });

  test('typography widgets show the stored values, brand swatches and the cascade', async ({ page }) => {
    const typo = await selectNode(page, 'heading.title', 'typography');
    const size = typo.locator('[data-widget="textSizeList"]');
    await expect(size.locator('button[data-value="h2"]')).toHaveAttribute('aria-pressed', 'true');
    // The list folds to the title's style; the others are one click away.
    await expect(size.locator('button.fl-ts__row')).toHaveCount(1);
    await size.locator('[data-action="all-styles"]').click();
    await expect(size.locator('button[data-value="h1"]')).toContainText('px');

    // The title's colour is the ink token «Text», shown on the colour list's trigger in the Brand's neutral 800 it
    // takes on the page.
    const colour = typo.locator('[data-widget="colorDots"][data-group="textColor"] [data-select-trigger]');
    await expect(colour).toHaveAttribute('data-selected', 'ink');
    await expect(colour).toContainText('Text');
    const colours = await colour.locator('[data-select-swatch]').evaluate((el) => ({
      root: getComputedStyle(el.closest('[data-widget]') as Element).getPropertyValue('--fl-neutral-800').trim(),
      bg: getComputedStyle(el, '::after').backgroundColor,
    }));
    expect(colours.root).not.toBe('');
    expect(colours.bg).not.toBe('rgba(0, 0, 0, 0)');

    // P7: the label says where the value comes from; its values popover lists every stored breakpoint.
    const label = typo.locator('.fl-grow[data-group="textStyle"] .fl-prop');
    await expect(label).toHaveAttribute('data-status', 'set');
    await label.locator('[data-action="values"]').click();
    await expect(label.locator('[data-key="md"]')).toHaveCount(1);
    await label.locator('[data-action="values"]').click();

    await page.locator('.fl-bps__tab[data-bp="sm"]').click();
    await expect(label).toHaveAttribute('data-status', 'inherited');
    await expect(size.locator('button[data-value="h2"]')).toHaveClass(/is-inherited/);
    await expect(size.locator('button[data-value="h2"]')).toHaveAttribute('aria-pressed', 'false');
    await expect(size.locator('[data-inherited-caption]')).toHaveText('inherited from Base');
  });

  test('a picked value keeps focus on its button (Q14) and uses aria-pressed (Q33)', async ({ page }) => {
    const typo = await selectNode(page, 'heading.title', 'typography');
    const center = typo.locator('[data-widget="alignButtons"] button[data-value="center"]');
    await expect(center).toHaveAttribute('aria-pressed', 'false');
    // Picked from the keyboard, the way focus matters: WebKit, as Safari, does not focus a button a click presses.
    await center.focus();
    await center.press('Enter');
    await expect(center).toHaveAttribute('aria-pressed', 'true');
    expect(await center.evaluate((el) => el === document.activeElement)).toBe(true);
  });

  test('the box model reads the padding domain from the registry (E35)', async ({ page }) => {
    // Split's section sets its padding on the Y axis (paddingY md): the sides show apart, top and bottom taking
    // the axis's value, the sides without one empty.
    const spacing = await selectNode(page, 'section', 'spacing');
    const box = spacing.locator('[data-widget="boxModel"][data-domain="padding"]');
    await expect(box).not.toHaveClass(/is-linked/);
    await expect(box.locator('button[data-action="link"]')).toHaveAttribute('aria-pressed', 'false');
    for (const side of ['top', 'bottom']) {
      await expect(box.locator(`[data-slot="${side}"] [data-select-trigger]`)).toHaveClass(/is-inherited/);
    }
    for (const side of ['left', 'right']) {
      await expect(box.locator(`[data-slot="${side}"] [data-select-trigger]`)).not.toHaveClass(/is-inherited|is-set/);
    }
  });

  test('the box model reads the border width domain: a side set alone, the others none (J8 S4)', async ({ page }, testInfo) => {
    // Footer «spacious»: its grid draws a 1 px bottom border (borderWidthBottom thin, borderSide before 2.5.0).
    await page.goto('/admin/fields-library/presets/footer/74885068-be7b-4a79-91a9-014f0e7f2935');
    await expect(page.locator('[data-fl-editor]')).toBeVisible();
    const border = await selectNode(page, 'grid', 'border');
    const box = border.locator('[data-widget="boxModel"][data-domain="border"]');
    await expect(box).toBeVisible();
    await expect(box).not.toHaveClass(/is-linked/);
    await expect(box.locator('[data-slot="bottom"] [data-select-trigger]')).toHaveAttribute('data-selected', 'thin');
    await expect(box.locator('[data-slot="top"] [data-select-trigger]')).toHaveAttribute('data-selected', '');
    await box.screenshot({ path: testInfo.outputPath('border-box.png') });
  });

  test('the stroke widget reads a Figma stroke on one side, a half pixel in its brand colour, never a custom shadow (P14)', async ({ page }, testInfo) => {
    // Area «Comparison»: each row draws a 0.5 px divider at its bottom, a stroke since 2.9.0 (a custom shadow before).
    await page.goto('/admin/fields-library/imports/KrkP1G5sLn8BNfmwEgMTyo/area-comparison/54b9cbe5-47e1-48d0-87c6-ce514e0119b4');
    await expect(page.locator('[data-fl-editor]')).toBeVisible();
    const border = await selectNode(page, 'row', 'border');
    const stroke = border.locator('[data-widget="stroke"]');
    await expect(stroke).toBeVisible();
    await expect(stroke.locator('[data-action="link"]')).toHaveAttribute('aria-pressed', 'false');
    await expect(stroke.locator('[data-side="bottom"] input')).toHaveValue('0.5');
    await expect(stroke.locator('[data-side="top"] input')).toHaveValue('0');
    await expect(stroke.locator('[data-field="opacity"] input')).toHaveValue('100');
    await expect(stroke.locator('[data-field="colour"] [data-select-trigger]')).toHaveAttribute('data-selected', 'dividers-divider-1');
    await expect(page.locator('#fl-ed-panel [data-custom="shadow"]')).toHaveCount(0);
    await stroke.screenshot({ path: testInfo.outputPath('stroke.png') });

    // A new width shows in the preview at once; nothing is saved.
    const bottom = stroke.locator('[data-side="bottom"] input');
    await bottom.fill('2');
    await bottom.press('Enter');
    const row = page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-node="row"]').first();
    await expect(row).toHaveClass(/inset-shadow-\[0px_-2px_0px_0px_var\(--fl-c-dividers-divider-1\)\]/);
    expect(await row.evaluate((el) => getComputedStyle(el).boxShadow)).toMatch(/0px -2px 0px 0px inset/);
  });

  test('the colour widgets list their colours in groups, the design\'s by their Brand names, and paint every one they offer (P7 §6g)', async ({ page }, testInfo) => {
    // The colour list: the colours that follow the background, each Brand scale as a strip, the single colours by
    // their Brand names («navy / bg»), then the fixed ones; a colour the Brand does not write is not offered.
    const controls = (await (await page.request.get('/admin/fields-library/api/controls', { headers: { Accept: 'application/json' } })).json()).data as {
      display: { values: { borderColor: Record<string, { label?: string }> } };
    };
    const names = controls.display.values.borderColor;
    await page.goto('/admin/fields-library/imports/KrkP1G5sLn8BNfmwEgMTyo/area-comparison/54b9cbe5-47e1-48d0-87c6-ce514e0119b4');
    await expect(page.locator('[data-fl-editor]')).toBeVisible();
    const border = await selectNode(page, 'row', 'border');
    /**
     * @pre group is a colour group the border section shows.
     * @post Returns its colour list's options in order, each with its heading, name and painted colour; the list is
     *       left open.
     */
    const listed = async (group: string) => {
      const menu = border.locator(`[data-widget="colorDots"][data-group="${group}"] [data-select-menu]`);
      await menu.locator('[data-select-trigger]').click();
      return menu.locator('[role="option"]').evaluateAll((options) =>
        options.map((option) => {
          const heading = option.closest('[role="group"]');
          const cell = option.matches('.fl-sm__cell');
          const chip = cell ? option : option.querySelector('.fl-sm__swatch');
          return {
            value: option.getAttribute('data-value') ?? '',
            group: heading === null ? null : (option.ownerDocument.getElementById(heading.getAttribute('aria-labelledby') ?? '')?.textContent ?? null),
            label: cell ? option.getAttribute('aria-label') : (option.querySelector('.fl-sm__label')?.textContent?.trim() ?? ''),
            paint: chip === null ? null : getComputedStyle(chip, cell ? null : '::after').backgroundColor,
          };
        }),
      );
    };

    const borders = await listed('borderColor');
    const order = [...new Set(borders.map((row) => row.group))];
    expect(order[0]).toBeNull();
    expect(order[1]).toBe('Follows the background');
    expect(order.slice(-2)).toEqual(['Single colours', 'Fixed colours']);
    const singles = borders.filter((row) => row.group === 'Single colours');
    expect(singles.length).toBeGreaterThan(0);
    expect(singles.map((row) => row.label)).toEqual(singles.map((row) => names[row.value]?.label ?? row.value));
    expect(singles.some((row) => / \/ /.test(row.label ?? ''))).toBe(true);
    expect(borders.filter((row) => row.value !== '' && row.value !== 'transparent' && row.paint === 'rgba(0, 0, 0, 0)')).toEqual([]);
    await border.screenshot({ path: testInfo.outputPath('palette.png') });
    await page.keyboard.press('Escape');

    const outlines = await listed('outlineColor');
    expect(outlines.filter((row) => row.value !== '' && row.value !== 'transparent' && row.paint === 'rgba(0, 0, 0, 0)')).toEqual([]);
    await page.keyboard.press('Escape');
  });

  test('the style picker lists the button styles with lazy preview thumbnails (E52)', async ({ page }) => {
    const section = await selectNode(page, 'button', 'style');
    const picker = section.locator('[data-widget="stylePicker"]');
    await expect(picker).toBeVisible();
    const radios = picker.locator('input[type="radio"]');
    await expect(radios.first()).toBeVisible();
    expect(await radios.count()).toBeGreaterThan(1);
    expect(await picker.locator('input[type="radio"]:checked').count()).toBe(1);
    // Each style component lists under its name, folded to the style in use and the defaults: a button style's item.
    const item = picker.locator('.fl-sp__item').filter({ has: page.locator('a[href*="/presets/button-style/"]') }).first();
    await item.scrollIntoViewIfNeeded();
    await expect(item.locator('iframe')).toHaveAttribute('src', /\/fields-library\/preview\/[0-9a-f-]{36}\?thumb=1$/);
    await expect(item.locator('a')).toHaveAttribute('href', /\/fields-library\/presets\/button-style\/[0-9a-f-]{36}$/);
  });

  test('offers the values the Figma importer translates, each named and drawn in the preview: Justify, an order, Between (PLAN.md §33)', async ({ page }) => {
    const frame = page.frameLocator('iframe[data-fl-frame]');
    const pick = async (group: string, value: string, label: string): Promise<void> => {
      const option = page.locator(`#fl-ed-panel [data-group="${group}"] [data-value="${value}"]`);
      await expect(option).toHaveAttribute('title', label);
      await option.click();
      await expect(option).toHaveAttribute('aria-pressed', 'true');
    };
    await selectNode(page, 'heading.title', 'typography');
    await pick('textAlign', 'justify', 'Justify');
    await expect(frame.locator('[data-fl-node="heading.title"]')).toHaveClass(/(^|\s)text-justify(\s|$)/);
    await selectNode(page, 'button', 'flex-child');
    await expect(page.locator('#fl-ed-panel [data-group="order"] [data-value]')).toHaveCount(15);
    await expect(page.locator('#fl-ed-panel [data-group="order"] [data-value="none"]')).toHaveAttribute('title', 'As placed');
    await pick('order', '3', '3');
    await expect(frame.locator('[data-fl-node="button"]').first()).toHaveClass(/(^|\s)order-3(\s|$)/);
    // Nothing above is saved: the button style's editor opens on its stored settings.
    await page.goto(BUTTON_PRIMARY);
    await expect(page.locator('[data-fl-editor]')).toBeVisible();
    await selectNode(page, 'button', 'button');
    await pick('contentAlign', 'between', 'Between');
    await expect(frame.locator('[data-fl-node="button"]').first()).toHaveClass(/(^|\s)justify-between(\s|$)/);
  });

  test('the asset picker of a shipped preset holds no site asset and opens Craft’s asset selector (E57)', async ({ page }) => {
    const samples = await selectNode(page, 'heading.title', 'preview-content');
    const visual = samples.locator('[data-widget="assetPicker"][data-sample="visual"]');
    await expect(visual).toBeVisible();
    await expect(visual.locator('img')).toHaveCount(0);
    await expect(visual.locator('[data-asset-title]')).toHaveText('No image');
    await visual.locator('button[data-action="choose"]').click();
    const modal = page.locator('.modal.elementselectormodal').last();
    await expect(modal).toBeVisible();
    await modal.locator('.buttons .btn:not(.submit)').first().click();
    await expect(modal).toBeHidden();
    await expect(visual.locator('[role="alert"]')).toHaveCount(0);
  });

  test('a pressed control keeps its look under the pointer: a pill, a preview toolbar button, «Activates on» (#338)', async ({ page }) => {
    /**
     * @pre button is pressed and shown.
     * @post Its background and text colour under the pointer equal those it has with the pointer away.
     */
    async function keepsLook(button: Locator, what: string): Promise<void> {
      await expect(button, what).toHaveAttribute('aria-pressed', 'true');
      await page.mouse.move(0, 0);
      const [background, color] = await button.evaluate((el) => {
        const style = getComputedStyle(el);
        return [style.backgroundColor, style.color];
      });
      await button.hover();
      await expect(button, `${what}: its background under the pointer`).toHaveCSS('background-color', background);
      await expect(button, `${what}: its text under the pointer`).toHaveCSS('color', color);
    }

    const typo = await selectNode(page, 'heading.title', 'typography');
    const center = typo.locator('[data-widget="alignButtons"] button[data-value="center"]');
    await center.click();
    await keepsLook(center, 'the alignment pill');

    const hand = page.locator('[data-action="hand"]');
    await hand.click();
    await keepsLook(hand, 'the Hand tool');

    await page.locator('#fl-ed-panel [data-fl-state-tabs] [data-state="hover"]').click();
    await keepsLook(page.locator('#fl-ed-panel [data-fl-state-choice] button[aria-pressed="true"]'), '«Activates on»');
  });

  /**
   * @pre the box model of the selected node is shown.
   * @post Returns the px by which the widget (or anything in it) passes the panel's right edge, and whether
   *       the panel scrolls sideways.
   */
  async function boxOverflow(page: Page, domain: string): Promise<{ past: number; panelScrolls: boolean; boxScrolls: boolean }> {
    return page.locator(`[data-widget="boxModel"][data-domain="${domain}"]`).evaluate((box) => {
      const panel = document.querySelector('#fl-ed-panel') as HTMLElement;
      const edge = Math.min(panel.getBoundingClientRect().right, (box.parentElement as HTMLElement).getBoundingClientRect().right);
      const rights = [box, ...Array.from(box.querySelectorAll('*'))].map((el) => el.getBoundingClientRect().right);
      return {
        past: Math.max(0, ...rights.map((right) => right - edge)),
        panelScrolls: panel.scrollWidth > panel.clientWidth + 1,
        boxScrolls: box.scrollWidth > box.clientWidth + 1,
      };
    });
  }

  for (const scheme of ['light', 'dark'] as const) {
    test(`the box model fits the panel at 340 px and at the 280 px minimum, linked and unlinked (${scheme})`, async ({ page }) => {
      await page.emulateMedia({ colorScheme: scheme });
      await page.reload();
      await expect(page.locator('[data-fl-editor]')).toBeVisible();
      const panel = page.locator('#fl-ed-panel');
      for (const width of [340, 280]) {
        if (width === 280) {
          await page.locator('[role="separator"][aria-label="Resize the settings panel"]').press('Home');
        }
        await expect.poll(async () => Math.round((await panel.boundingBox())?.width ?? 0)).toBe(width);
        // Split's content sets paddingX (the sides apart); its titles column sets none (one value for all).
        for (const [node, linked] of [['content', false], ['titlesCol', true]] as const) {
          for (const bp of ['base', 'sm', 'xl']) {
            await page.locator(`.fl-bps__tab[data-bp="${bp}"]`).click();
            await selectNode(page, node, 'spacing');
            const box = page.locator('[data-widget="boxModel"][data-domain="padding"]');
            await expect(box).toBeVisible();
            if (linked) {
              await expect(box).toHaveClass(/is-linked/);
            } else {
              await expect(box).not.toHaveClass(/is-linked/);
            }
            const result = await boxOverflow(page, 'padding');
            expect(result, `${node} at ${bp}, panel ${width}px`).toEqual({ past: 0, panelScrolls: false, boxScrolls: false });
          }
        }
      }
    });
  }
});
