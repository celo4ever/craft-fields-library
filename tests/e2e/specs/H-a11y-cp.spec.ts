import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test, type Locator, type Page } from '../test';
import { audit, checkContrast, report, type Finding } from '../a11y';
import { siteRoot } from '../site';

// The CP pages the plugin renders, in every state a person opens on them (docs/specs/A11Y.md §5): axe over WCAG 2.2 AA
// within the plugin's own markup (a page's main region; on a global set, its preset picker), Craft's chrome and fields
// being Craft's; then the keyboard patterns of the plugin's own widgets and a visible focus, which axe does not test.
// Read-only: a dialog is cancelled and nothing is saved.
const PRESETS = '/admin/fields-library/presets';
const HERO_SPLIT = `${PRESETS}/hero/de2cb205-d3a0-4dca-8ebd-d0872887cdf7`;
const AREA = 'KrkP1G5sLn8BNfmwEgMTyo';
const IMPORTS = '/admin/fields-library/imports';
const AREA_COMPARISON = `${IMPORTS}/${AREA}/area-comparison/54b9cbe5-47e1-48d0-87c6-ce514e0119b4`;
const TEMPLATE = 'c0ffee00-7e3a-4f1b-9c2d-1a2b3c4d5e6f';
const MAIN = '#main-content';
const PICKER = '[data-fl-preset-picker]';
const SITE_FACTS = join(siteRoot, 'storage/e2e-fixture-site.json');
const LINKED_ID = existsSync(SITE_FACTS) ? Number(JSON.parse(readFileSync(SITE_FACTS, 'utf8')).linkedPageId ?? 0) : 0;

test.use({ actionTimeout: 10_000 });

/**
 * @pre none.
 * @post url is open and settled: its network quiet and its fonts loaded.
 */
async function visit(page: Page, url: string): Promise<void> {
  await page.goto(url);
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
}

/**
 * @pre page shows the plugin's markup in scope, settled.
 * @post Returns the findings axe reports within scope that a11y-known.json does not accept.
 */
function auditIn(page: Page, label: string, scope: string = MAIN): Promise<Finding[]> {
  return audit(page, `cp/${label}`, { include: [scope] });
}

/**
 * @pre the editor is open.
 * @post Returns the tree row of node id.
 */
function row(page: Page, id: string): Locator {
  return page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${id}"]`);
}

/**
 * @pre the editor is open on an element.
 * @post Panel section id is expanded.
 */
async function expand(page: Page, id: string): Promise<void> {
  const head = page.locator(`#fl-ed-panel button[aria-controls="fl-panel-section-${id}"]`);
  if ((await head.getAttribute('aria-expanded')) !== 'true') {
    await head.click();
  }
}

/**
 * @pre the editor's page is open.
 * @post The editor is mounted and its preview frame ready.
 */
async function editorReady(page: Page): Promise<void> {
  await expect(page.locator('[data-fl-editor]')).toBeVisible();
  await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
}

/**
 * @pre the seed installed pricing-cards, the component Structure mode made (tests/e2e/README.md).
 * @post Its first preset's editor is open in Structure mode, its preview ready.
 */
async function structureMode(page: Page): Promise<void> {
  await visit(page, `${PRESETS}/pricing-cards`);
  await visit(page, (await page.locator('.fl-pl-card__link').first().getAttribute('href')) ?? '');
  await editorReady(page);
  await page.click('[data-action="mode-structure"]');
  await expect(page.locator('[data-fl-structure-tree]')).toBeVisible();
}

test.describe('the CP meets WCAG 2.2 AA (axe)', () => {
  test('the presets index, a component\'s grid with its menu and delete dialog open, and the create form', async ({ page }) => {
    const remaining: Finding[] = [];
    await visit(page, PRESETS);
    remaining.push(...(await auditIn(page, 'presets/index')));

    await visit(page, `${PRESETS}/hero`);
    remaining.push(...(await auditIn(page, 'presets/grid')));
    const card = page.locator('[data-fl-grid] [data-preset]').first();
    await card.locator('[data-action="menu"]').click();
    await expect(card.locator('[role="menu"]')).toBeVisible();
    remaining.push(...(await auditIn(page, 'presets/grid/menu')));
    await card.locator('[role="menuitem"]', { hasText: 'Delete…' }).click();
    // A preset in use answers with an alert dialog that lists its users, one free with a confirmation.
    const dialog = page.locator('[role="dialog"], [role="alertdialog"]');
    await expect(dialog).toBeVisible();
    remaining.push(...(await auditIn(page, 'presets/grid/delete', '[role="dialog"], [role="alertdialog"]')));
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);

    await visit(page, `${PRESETS}/hero/new`);
    remaining.push(...(await auditIn(page, 'presets/new')));
    expect(remaining, report(remaining)).toEqual([]);
  });

  test('the editor: on load, an element\'s Base and Hover panels, its popovers, the Advanced box and the header\'s popovers', async ({ page }) => {
    const remaining: Finding[] = [];
    await visit(page, HERO_SPLIT);
    await editorReady(page);
    remaining.push(...(await auditIn(page, 'editor/load')));

    await row(page, 'heading.title').click();
    await expand(page, 'typography');
    remaining.push(...(await auditIn(page, 'editor/element')));
    await page.locator('#fl-panel-section-typography .fl-grow[data-group="textStyle"] .fl-prop [data-action="values"]').click();
    // The popover covers the widget under it while open: what it covers was measured above.
    remaining.push(...(await auditIn(page, 'editor/values', '[id^="fl-prop-values-"]')));
    await page.keyboard.press('Escape');
    // The plugin's select open, with its search box, headings and rows.
    await page.locator('#fl-panel-section-typography .fl-grow[data-group="textSize"] [data-select-trigger]').click();
    remaining.push(...(await auditIn(page, 'editor/select', '#fl-panel-section-typography .fl-grow[data-group="textSize"] [data-select-menu]')));
    await page.keyboard.press('Escape');

    // The colour list open, with its groups, strips and swatches.
    await page.locator('#fl-panel-section-typography .fl-grow[data-group="textColor"] [data-select-trigger]').click();
    remaining.push(...(await auditIn(page, 'editor/colours', '#fl-panel-section-typography .fl-grow[data-group="textColor"] [data-select-menu]')));
    await page.keyboard.press('Escape');

    await page.locator('#fl-ed-panel .fl-panel__state[data-state="hover"]').click();
    remaining.push(...(await auditIn(page, 'editor/hover')));
    await page.locator('#fl-ed-panel .fl-panel__state[data-state="base"]').click();

    await row(page, 'content').click();
    const advanced = page.locator('#fl-ed-panel [data-fl-panel-depth] [data-depth="advanced"]');
    await advanced.click();
    await expect(advanced).toHaveAttribute('aria-pressed', 'true');
    await expand(page, 'advanced');
    remaining.push(...(await auditIn(page, 'editor/advanced')));

    await page.getByRole('button', { name: 'Details' }).click();
    await expect(page.locator('[data-fl-preset-details]')).toBeVisible();
    remaining.push(...(await auditIn(page, 'editor/details')));
    await page.keyboard.press('Escape');
    await page.locator('[data-fl-review-button] > button').click();
    await expect(page.locator('[data-fl-review-form]')).toBeVisible();
    remaining.push(...(await auditIn(page, 'editor/review-flag')));
    await page.keyboard.press('Escape');
    expect(remaining, report(remaining)).toEqual([]);
  });

  test('the editor in context: a template\'s page around its Hero, another block clicked, and «View in context» open', async ({ page }) => {
    const remaining: Finding[] = [];
    await visit(page, `${HERO_SPLIT}?context=template:${TEMPLATE}&slot=c0ffee02-7e3a-4f1b-9c2d-1a2b3c4d5e6f`);
    await editorReady(page);
    await expect(page.locator('[data-fl-context]')).toBeVisible();
    remaining.push(...(await auditIn(page, 'editor/context')));
    await page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-block-component="cta"]').locator('h1, h2, h3, p').first().click();
    await expect(page.locator('[data-fl-elsewhere]')).toBeVisible();
    remaining.push(...(await auditIn(page, 'editor/context-elsewhere', '[data-fl-elsewhere]')));
    await page.locator('[data-fl-contexts] [data-action="menu"]').click();
    await expect(page.locator('[data-fl-contexts] [role="menu"]')).toBeVisible();
    remaining.push(...(await auditIn(page, 'editor/contexts-menu', '[data-fl-contexts]')));
    await page.keyboard.press('Escape');
    await expect(page.locator('[data-fl-contexts] [data-action="menu"]')).toBeFocused();
    expect(remaining, report(remaining)).toEqual([]);
  });

  test('a page\'s Template field, linked and free, and a linked Section\'s preset read-only', async ({ page }) => {
    test.skip(LINKED_ID === 0, 'The fixture has no linked page (seed-fixture-content.php).');
    const remaining: Finding[] = [];
    await visit(page, `/admin/entries/pages/${LINKED_ID}`);
    await expect(page.locator('[data-fl-page-template]').first()).toBeVisible();
    remaining.push(...(await auditIn(page, 'entry/template-linked', '[data-fl-page-template]')));
    await page.locator('[data-attribute="fl_sections_engine"] .element.card').nth(1).locator('.edit-btn').click();
    await expect(page.locator('.slideout:visible [data-fl-preset-linked]').first()).toBeVisible();
    remaining.push(...(await auditIn(page, 'entry/preset-linked', '.slideout [data-fl-preset-linked]')));
    await visit(page, '/admin/entries/fixtureKit');
    await page.locator('#main a.title, .element a[href*="/fixtureKit/"]').first().click();
    await expect(page.locator('[data-fl-page-template="free"]')).toBeVisible();
    remaining.push(...(await auditIn(page, 'entry/template-free', '[data-fl-page-template="free"]')));
    expect(remaining, report(remaining)).toEqual([]);
  });

  test('an imported preset\'s editor, its Review tab included', async ({ page }) => {
    const remaining: Finding[] = [];
    await visit(page, AREA_COMPARISON);
    await editorReady(page);
    remaining.push(...(await auditIn(page, 'import-editor/load')));
    const review = page.locator('[data-fl-panel-modes] [role="tab"]', { hasText: 'Review' });
    await review.click();
    await expect(review).toHaveAttribute('aria-selected', 'true');
    remaining.push(...(await auditIn(page, 'import-editor/review')));
    expect(remaining, report(remaining)).toEqual([]);
  });

  test('the Brand page: each tab, and the contrast card with a result', async ({ page }) => {
    test.setTimeout(120_000);
    const remaining: Finding[] = [];
    await visit(page, '/admin/fields-library/brand');
    await expect(page.locator('[data-contrast-live]')).toContainText('Contrast', { timeout: 20_000 });
    remaining.push(...(await auditIn(page, 'brand/colours')));
    // More colours and Advanced open, each from its heading by keyboard: their cards are audited too.
    for (const fold of ['more', 'advanced']) {
      await page.locator(`[data-fold="${fold}"] .fl-brand-fold__head`).focus();
      await page.keyboard.press('Enter');
      await expect(page.locator(`[data-fold="${fold}"] .fl-brand-fold__head`)).toHaveAttribute('aria-expanded', 'true');
    }
    remaining.push(...(await auditIn(page, 'brand/colours-open')));
    await checkContrast(page);
    await expect(page.locator('[data-contrast-summary]')).toContainText('presets');
    remaining.push(...(await auditIn(page, 'brand/contrast')));
    for (const tab of ['typography', 'spacing', 'figma']) {
      await page.locator(`#fl-brand-tab-${tab}`).click();
      if (tab === 'figma') {
        await expect(page.locator('[data-fl-figma-export]')).toBeVisible();
      }
      if (tab === 'typography') {
        // A text style open, so its editor is audited too.
        await page.locator('[data-action="toggle-style"]').first().click();
        await expect(page.locator('.fl-brand-ts__editor').first()).toBeVisible();
      }
      remaining.push(...(await auditIn(page, `brand/${tab}`)));
    }
    expect(remaining, report(remaining)).toEqual([]);
  });

  test('the Templates pages: the list, a template\'s page with its whole page previewed, and its Add a block dialog', async ({ page }) => {
    test.setTimeout(90_000);
    const remaining: Finding[] = [];
    await visit(page, '/admin/fields-library/templates');
    await expect(page.locator('[data-template="fixture-landing"]')).toBeVisible();
    remaining.push(...(await auditIn(page, 'templates/list')));
    await visit(page, `/admin/fields-library/templates/${TEMPLATE}`);
    await expect(page.frameLocator('iframe.fl-tp__frame').locator('[data-fl-component="hero"]')).toBeVisible({ timeout: 20_000 });
    remaining.push(...(await auditIn(page, 'templates/edit')));
    await page.locator('[data-action="add-block"]').first().click();
    await expect(page.locator('.fl-tb__choice').first()).toBeVisible();
    remaining.push(...(await auditIn(page, 'templates/add-block', '[role="dialog"]')));
    await page.keyboard.press('Escape');
    expect(remaining, report(remaining)).toEqual([]);
  });

  test('the Imports pages: the index, a file\'s page filtered, an import\'s grid and its review page with the problem form', async ({ page }) => {
    const remaining: Finding[] = [];
    await visit(page, IMPORTS);
    remaining.push(...(await auditIn(page, 'imports/index')));
    await visit(page, `${IMPORTS}/${AREA}`);
    remaining.push(...(await auditIn(page, 'imports/file')));
    await visit(page, `${IMPORTS}/${AREA}?station=ok`);
    remaining.push(...(await auditIn(page, 'imports/file-filtered')));
    await visit(page, `${IMPORTS}/${AREA}/area-hero`);
    remaining.push(...(await auditIn(page, 'imports/grid')));
    await visit(page, `${IMPORTS}/${AREA}/area-hero/review`);
    await expect(page.locator('[data-fl-review]')).toBeVisible();
    remaining.push(...(await auditIn(page, 'imports/review')));
    expect(remaining, report(remaining)).toEqual([]);
  });

  test('Structure mode: its tree and panel, an element selected, the Discard dialog, and New component\'s dialog', async ({ page }) => {
    const remaining: Finding[] = [];
    await visit(page, PRESETS);
    await page.click('[data-action="new-component"]');
    await expect(page.locator('[data-fl-new-component]')).toBeVisible();
    remaining.push(...(await auditIn(page, 'structure/new-component')));
    await page.keyboard.press('Escape');

    await structureMode(page);
    remaining.push(...(await auditIn(page, 'structure/load')));
    await page.click('[data-fl-structure-tree] [data-element-id="headline"]');
    remaining.push(...(await auditIn(page, 'structure/element')));
    // A change to the draft only: the read-only rule holds, nothing is applied.
    await page.click('[data-fl-structure-panel] [data-add="text"]');
    await page.click('[data-action="discard-structure"]');
    await expect(page.getByRole('alertdialog')).toBeVisible();
    remaining.push(...(await auditIn(page, 'structure/discard')));
    await page.click('[data-action="confirm-discard"]');
    expect(remaining, report(remaining)).toEqual([]);
  });

  test('the preset picker on a global set, closed and open', async ({ page }) => {
    const remaining: Finding[] = [];
    await visit(page, '/admin/globals/fl_global_nav');
    const picker = page.locator(PICKER).first();
    await expect(picker).toBeVisible();
    remaining.push(...(await auditIn(page, 'picker/closed', PICKER)));
    await picker.locator('[data-action="open-picker"]').click();
    await expect(picker.locator('[role="listbox"] [role="option"]').first()).toBeVisible();
    remaining.push(...(await auditIn(page, 'picker/open', PICKER)));
    await page.keyboard.press('Escape');
    expect(remaining, report(remaining)).toEqual([]);
  });
});

test.describe('the CP\'s own widgets work by keyboard', () => {
  test('a card\'s action menu: Enter opens it on its first item, the arrows move, Escape closes it back on its button', async ({ page }) => {
    await visit(page, `${PRESETS}/hero`);
    const card = page.locator('[data-fl-grid] [data-preset]').first();
    const button = card.locator('[data-action="menu"]');
    await button.focus();
    await page.keyboard.press('Enter');
    const items = card.locator('[role="menu"] [role="menuitem"]');
    await expect(items.first()).toBeFocused();
    await page.keyboard.press('ArrowDown');
    await expect(items.nth(1)).toBeFocused();
    await page.keyboard.press('ArrowUp');
    await expect(items.first()).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(card.locator('[role="menu"]')).toBeHidden();
    await expect(button).toBeFocused();
  });

  test('a template\'s outline: Alt with an arrow moves a block in the draft, focus following it; Escape closes Add a block on its button', async ({ page }) => {
    await visit(page, `/admin/fields-library/templates/${TEMPLATE}`);
    const modules = page.locator('.fl-te__module');
    await expect(modules).toHaveCount(3);
    const down = page.locator('[data-slot="c0ffee04-7e3a-4f1b-9c2d-1a2b3c4d5e6f"] [data-tool="down"]');
    await down.focus();
    await page.keyboard.press('Alt+ArrowDown');
    await expect(page.locator('.fl-te__section').nth(1).locator('.fl-te__module').first()).toHaveAttribute('data-component', 'cta');
    await expect(page.locator('[data-slot="c0ffee04-7e3a-4f1b-9c2d-1a2b3c4d5e6f"] [data-tool]:not(:disabled)').first()).toBeFocused();
    const add = page.locator('[data-action="add-block"]').first();
    await add.focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('[role="dialog"]')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.locator('[role="dialog"]')).toBeHidden();
    await expect(add).toBeFocused();
  });

  test('the structure tree: the arrows move focus, and Alt with an arrow moves an element in the draft, focus following it', async ({ page }) => {
    await structureMode(page);
    const tree = page.locator('[data-fl-structure-tree] [role="tree"]');
    const rowOf = (id: string) => tree.locator(`[role="treeitem"][data-element-id="${id}"]`);
    await rowOf('root').click();
    await rowOf('root').focus();
    await page.keyboard.press('ArrowDown');
    await expect(rowOf('headline')).toBeFocused();
    await page.keyboard.press('Alt+ArrowDown');
    await expect(rowOf('headline')).toBeFocused();
    const order = await tree.locator('[role="treeitem"][aria-level="2"]').evaluateAll((rows) => rows.map((row) => row.getAttribute('data-element-id')));
    expect(order).toEqual(['plans', 'headline']);
    await page.click('[data-action="discard-structure"]');
    await page.click('[data-action="confirm-discard"]');
  });

  test('a dialog takes the focus, keeps Tab inside, and Escape gives it back to what opened it', async ({ page }) => {
    await visit(page, `${PRESETS}/hero`);
    const card = page.locator('[data-fl-grid] [data-preset]').first();
    await card.locator('[data-action="menu"]').focus();
    await page.keyboard.press('Enter');
    const item = card.locator('[role="menuitem"]', { hasText: 'Rename…' });
    await item.focus();
    await page.keyboard.press('Enter');
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    expect(await dialog.evaluate((el) => el.contains(document.activeElement))).toBe(true);
    for (let i = 0; i < 6; i++) {
      await page.keyboard.press('Tab');
      expect(await dialog.evaluate((el) => el.contains(document.activeElement)), `Tab ${i + 1} left the dialog`).toBe(true);
    }
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await expect(card.locator('[data-action="menu"]')).toBeFocused();
  });

  test('the editor\'s Design and Review tabs move with the arrows', async ({ page }) => {
    await visit(page, AREA_COMPARISON);
    await editorReady(page);
    const tabs = page.locator('[data-fl-panel-modes] [role="tab"]');
    await tabs.first().focus();
    await page.keyboard.press('ArrowRight');
    await expect(tabs.nth(1)).toBeFocused();
    await expect(tabs.nth(1)).toHaveAttribute('aria-selected', 'true');
    await page.keyboard.press('Home');
    await expect(tabs.first()).toHaveAttribute('aria-selected', 'true');
  });

  test('the picker\'s list opens from its button, the arrows move its active option, and Escape closes it', async ({ page }) => {
    await visit(page, '/admin/globals/fl_global_nav');
    const picker = page.locator(PICKER).first();
    const trigger = picker.locator('[data-action="open-picker"]');
    const select = picker.locator('select');
    const before = await select.inputValue();
    await trigger.focus();
    await page.keyboard.press('Enter');
    await expect(picker.locator('[role="listbox"] [role="option"]').first()).toBeVisible();
    const active = () => picker.locator('[aria-activedescendant]').first().getAttribute('aria-activedescendant');
    const first = await active();
    await page.keyboard.press('ArrowDown');
    await expect.poll(active).not.toBe(first);
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
    expect(await select.inputValue()).toBe(before);
  });

  test('the plugin\'s select opens from its button on the arrows or a press, its arrows move, Enter picks and Escape closes it back on the button', async ({ page }) => {
    await visit(page, HERO_SPLIT);
    await editorReady(page);
    await row(page, 'heading.title').click();
    await expand(page, 'tag');
    const menu = page.locator('#fl-ed-panel [data-fl-tag-choice] [data-select-menu]');
    const trigger = menu.locator('[data-select-trigger]');
    const before = await trigger.getAttribute('data-selected');
    await trigger.focus();
    await page.keyboard.press('ArrowDown');
    await expect(menu.locator('[role="listbox"] [role="option"]').first()).toBeVisible();
    await expect(menu.locator('[role="listbox"]')).toBeFocused();
    const active = () => menu.locator('[role="listbox"]').getAttribute('aria-activedescendant');
    const first = await active();
    await page.keyboard.press('ArrowDown');
    await expect.poll(active).not.toBe(first);
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
    await expect(trigger).toHaveAttribute('data-selected', before ?? '');
    await page.keyboard.press('Enter');
    await expect(menu.locator('[role="listbox"]')).toBeFocused();
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Enter');
    await expect(trigger).toBeFocused();
    await expect(trigger).not.toHaveAttribute('data-selected', before ?? '');
  });

  test('every control the keyboard reaches in the editor shows its focus', async ({ page }) => {
    await visit(page, HERO_SPLIT);
    await editorReady(page);
    await row(page, 'heading.title').click();
    await page.locator('#fl-ed-tree [role="treeitem"][data-node-id="heading.title"]').focus();
    const unseen: string[] = [];
    for (let i = 0; i < 80; i++) {
      await page.keyboard.press('Tab');
      const focus = await page.evaluate(() => {
        const el = document.activeElement as HTMLElement | null;
        if (el === null || el === document.body || el.closest('#main-content') === null || el.tagName === 'IFRAME') {
          return null;
        }
        const style = getComputedStyle(el);
        const ring = (style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0) || style.boxShadow !== 'none';
        return ring ? '' : `${el.tagName.toLowerCase()}${el.id ? `#${el.id}` : ''}.${[...el.classList].join('.')} "${(el.getAttribute('aria-label') ?? el.textContent ?? '').trim().slice(0, 30)}"`;
      });
      if (focus) {
        unseen.push(focus);
      }
    }
    expect([...new Set(unseen)]).toEqual([]);
  });
});
