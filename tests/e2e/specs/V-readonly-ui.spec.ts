import { expect, test, type Page } from '../test';
import { pick } from '../select-menu';

// Verifier P4 (N6, §7.3), READ-ONLY: read-only mode as far as the UI shows it without changing config.
// The CP pages' data-boot JSON reaches the apps with canEdit false (rewritten in the browser before the
// module scripts run); every write request a page attempts is recorded and aborted, and must not happen.
// The server-side 403 (allowAdminChanges false) needs a config override and is the orchestrator's live check.

/**
 * @pre none.
 * @post Every data-boot JSON is patched to canEdit false before the apps boot; returns the list that
 *       collects (and aborts) any write request.
 */
async function readOnly(page: Page): Promise<string[]> {
  const writes: string[] = [];
  await page.route(/\/admin\/fields-library\/(api\/(presets|brand|templates)|presets\/[^/]+\/new)/, async (route) => {
    if (route.request().method() === 'POST' && !/\/review$/.test(route.request().url())) {
      writes.push(route.request().url());
      await route.abort();
      return;
    }
    await route.fallback();
  });
  await page.addInitScript(() => {
    const patch = (el: Element): void => {
      const raw = el.getAttribute('data-boot');
      if (raw !== null && !el.hasAttribute('data-v-ro')) {
        const data = JSON.parse(raw);
        data.canEdit = false;
        el.setAttribute('data-boot', JSON.stringify(data));
        el.setAttribute('data-v-ro', '');
      }
    };
    new MutationObserver((records) => {
      for (const record of records) {
        record.addedNodes.forEach((node) => {
          if (node instanceof Element) {
            if (node.hasAttribute('data-boot')) {
              patch(node);
            }
            node.querySelectorAll('[data-boot]').forEach(patch);
          }
        });
      }
    }).observe(document, { childList: true, subtree: true });
  });
  return writes;
}

test.describe('V · read-only UI (simulated canEdit false)', () => {
  test('editor: notice; no save, undo or redo; every panel control disabled; Advanced read-only; view tools and review still work', async ({ page }) => {
    const writes = await readOnly(page);
    await page.goto('/admin/fields-library/presets/hero/de2cb205-d3a0-4dca-8ebd-d0872887cdf7');
    await expect(page.locator('[data-fl-editor]')).toBeVisible();
    await expect(page.locator('#fl-editor')).toHaveAttribute('data-v-ro', '');
    await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
    const advanced = page.locator('#fl-ed-panel [data-fl-panel-depth] [data-depth="advanced"]');
    await advanced.click();
    await expect(advanced).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('[data-fl-readonly]')).toBeVisible();
    await expect(page.locator('[data-fl-readonly]')).toContainText('Read-only');
    await expect(page.locator('[data-action="save"]')).toHaveCount(0);
    await expect(page.locator('[data-action="undo"]')).toHaveCount(0);
    await expect(page.locator('[data-action="redo"]')).toHaveCount(0);

    for (const nodeId of ['section', 'content', 'heading.title', 'button', 'image']) {
      await page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${nodeId}"]`).click();
      await expect(page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${nodeId}"]`)).toHaveAttribute('aria-selected', 'true');
      const heads = page.locator('#fl-ed-panel button.fl-psec__head[aria-expanded="false"]');
      for (let guard = 0; guard < 40 && (await heads.count()) > 0; guard++) {
        await heads.first().click();
      }
      const enabled = await page.locator('#fl-ed-panel').evaluate((panel) =>
        [
          ...panel.querySelectorAll(
            '[data-widget] button, [data-widget] input, [role="switch"], [data-option] button, [data-action="show-here"], [data-action="clear-inactive"]',
          ),
        ]
          // The label's values popover only jumps between breakpoints and copies the class, and the text styles' and the
          // style picker's «Show all» only unfold their lists: view tools.
          .filter((el) => !(el as HTMLButtonElement).disabled && el.closest('.fl-prop') === null && (el as HTMLElement).dataset.action !== 'all-styles' && !el.hasAttribute('data-sp-more'))
          .map((el) => el.outerHTML.slice(0, 100)),
      );
      expect(enabled, `${nodeId}: no enabled control in the panel`).toEqual([]);
      await expect(page.locator('#fl-ed-tree [data-action="visibility"]:enabled'), `${nodeId}: no enabled eye in the tree`).toHaveCount(0);
      await expect(page.locator('#fl-ed-panel [data-action="reset"]'), `${nodeId}: no reset when read-only`).toHaveCount(0);
      await expect(page.locator('#fl-ed-panel [data-fl-advanced] textarea')).toHaveAttribute('readonly', '');
    }

    // Details: name and handle fields are disabled.
    await page.getByRole('button', { name: 'Details' }).click();
    const details = page.locator('[data-fl-preset-details]');
    await expect(details).toBeVisible();
    const editable = await details.evaluate((el) => [...el.querySelectorAll('input, select, textarea, button[type="submit"]')].filter((c) => !(c as HTMLInputElement).disabled && !(c as HTMLInputElement).readOnly).length);
    expect(editable, 'no editable details field').toBe(0);
    await page.keyboard.press('Escape');

    // Shortcuts do nothing; the view (tabs, zoom) still works; the review button stays.
    await page.locator('[data-fl-canvas]').focus();
    await page.keyboard.press('ControlOrMeta+s');
    await page.keyboard.press('ControlOrMeta+z');
    await page.locator('.fl-bps__tab[data-bp="lg"]').click();
    await expect(page.locator('iframe[data-fl-frame]')).toHaveCSS('width', '1024px');
    await pick(page.locator('#fl-pv-zoom'), '50');
    await expect(page.locator('iframe[data-fl-frame]')).toHaveAttribute('style', /scale\(0\.5\)/);
    await expect(page.locator('[data-fl-review-button] > button')).toBeEnabled();
    await expect(page.locator('.fl-ed-header__dirty')).not.toContainText('Unsaved');
    expect(writes).toEqual([]);
  });

  test('presets index and grid: no import, new, rename, duplicate, default or delete; cards open as View; review stays', async ({ page }) => {
    const writes = await readOnly(page);
    await page.goto('/admin/fields-library/presets');
    await expect(page.locator('[data-fl-index]')).toBeVisible();
    await expect(page.locator('[data-action="import"]')).toHaveCount(0);
    await page.goto('/admin/fields-library/presets/hero');
    await expect(page.locator('[data-preset="split"]')).toBeVisible();
    await expect(page.locator('[data-action="new"]')).toHaveCount(0);
    await page.locator('[data-preset="split"] [data-action="menu"]').click();
    await expect(page.locator('[data-preset="split"] [role="menu"] [role="menuitem"]')).toHaveText(['View', 'Mark for review…', 'Export']);
    await page.keyboard.press('Escape');
    expect(writes).toEqual([]);
  });

  test('Brand: notice, every input disabled, no Save, no Recalculate, no add colour; Cmd/Ctrl+S does nothing', async ({ page }) => {
    const writes = await readOnly(page);
    await page.goto('/admin/fields-library/brand');
    await expect(page.locator('[data-fl-brand]')).toBeVisible();
    await expect(page.locator('.fl-brand__readonly')).toBeVisible();
    await expect(page.locator('[data-action="save"]')).toHaveCount(0);
    await expect(page.locator('[data-action="add-extra"]')).toHaveCount(0);
    for (const tab of ['colors', 'typography', 'spacing', 'figma']) {
      await page.locator(`#fl-brand-tab-${tab}`).click();
      if (tab === 'figma') {
        await expect(page.locator('[data-fl-figma-export]')).toBeVisible();
      }
      // :disabled, not .disabled: a radio inside a disabled fieldset (the Figma tab's choices) is disabled too.
      const enabled = await page.locator('[data-fl-brand]').evaluate((root) =>
        [...root.querySelectorAll('input, select, textarea')]
          .filter((el) => !el.matches(':disabled') && el.id !== 'fl-brand-cp-preset' && !el.matches('[name="fl-brand-type-bp"]'))
          .map((el) => el.outerHTML.slice(0, 100)),
      );
      expect(enabled, `${tab}: no enabled brand input`).toEqual([]);
    }
    // A load is offered only with an export that reads; read-only, it never runs.
    if ((await page.locator('[data-action="figma-load"]').count()) > 0) {
      await expect(page.locator('[data-action="figma-load"]')).toBeDisabled();
    }
    await expect(page.locator('[data-action="recalculate"]')).toHaveCount(0);
    await page.keyboard.press('ControlOrMeta+s');
    await expect(page.locator('[data-dirty]')).toHaveCount(0);
    expect(writes).toEqual([]);
  });

  test('Templates: the list offers no New template or Delete; a template\'s page has no tools, no Save, every input disabled but New page from template; Cmd/Ctrl+S does nothing', async ({ page }) => {
    const writes = await readOnly(page);
    await page.goto('/admin/fields-library/templates');
    await expect(page.locator('[data-template="fixture-landing"]')).toBeVisible();
    await expect(page.locator('[data-action="new-template"]')).toHaveCount(0);
    await expect(page.locator('[data-action="delete"]')).toHaveCount(0);
    await page.goto('/admin/fields-library/templates/c0ffee00-7e3a-4f1b-9c2d-1a2b3c4d5e6f');
    await expect(page.locator('[data-fl-template-editor]')).toBeVisible();
    await expect(page.locator('[data-action="save"], [data-action="undo"], [data-tool], [data-action="add-section"], [data-action="add-block"]')).toHaveCount(0);
    // A page made from the template is content, not a change to the template, so it stays offered where admin changes
    // are off (PAGE-TEMPLATES.md §4.6).
    await expect(page.locator('[data-fl-new-page]')).toBeVisible();
    const enabled = await page.locator('[data-fl-template-editor] .fl-te__side').evaluate((side) =>
      [...side.querySelectorAll('input, select, textarea, button')].filter((el) => !el.matches(':disabled') && el.closest('[data-fl-new-page]') === null).map((el) => el.outerHTML.slice(0, 100)),
    );
    expect(enabled, 'no enabled control in the outline').toEqual([]);
    await page.keyboard.press('ControlOrMeta+s');
    expect(writes).toEqual([]);
  });
});
