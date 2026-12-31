import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test, type Locator, type Page } from '../test';
import { pick, rows } from '../select-menu';
import { watchConsole } from '../console-errors';
import { siteRoot as SITE_ROOT } from '../site';

// Verifier P4 (P4-CONTRACTS §10), READ-ONLY: the EI §3 parity rows and EI §4 quirks that the other specs do
// not observe, checked live in the CP. Edits stay in the page's store and are undone or dropped with the
// page; save, delete and preview failures are answered by route mocks, so no request writes.

const EDITOR = '/admin/fields-library/presets';
const API = '/admin/fields-library/api';
const HERO_SPLIT = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
const NAV_START = '66f46f17-7ee5-48b8-9012-27d78ac53af3';
const shots = process.env.FL_E2E_SHOTS ?? null;

// The library's components as the CP the fixture runs reads them: its plugin's export of every component.php
// (schemas/manifests.json, which Pest holds current). The site adds its own packages
// (fields-library/components/<handle>/); the presets index lists the hand-made ones the same way, the ones imported
// from Figma under Imports.
const MANIFESTS: Record<string, { variants: Record<string, { layer?: boolean }> }> = JSON.parse(readFileSync(join(SITE_ROOT, 'plugins/fields-library/schemas/manifests.json'), 'utf8')).components;
const SITE_PACKAGES = join(SITE_ROOT, 'fields-library/components');
const LIBRARY = Object.keys(MANIFESTS).length;
// Every site package, imports included: the index lists the library by category, then Custom, then Imported.
const COMPONENTS = LIBRARY + (existsSync(SITE_PACKAGES) ? readdirSync(SITE_PACKAGES).filter((name) => existsSync(join(SITE_PACKAGES, name, 'component.php'))).length : 0);
// Each variant drawn on a layer above the page (the Section's popup and cursor label) is an index entry of its own,
// after its component (ComponentIndex.vue's listedEntries()).
const LAYERS = Object.entries(MANIFESTS).flatMap(([component, manifest]) => Object.entries(manifest.variants).filter(([, variant]) => variant.layer === true).map(([variant]) => [component, variant] as const));
// The hooks the renderer adds in preview mode only, which the site render and so the source view never carry
// (P4-CONTRACTS §4.2; data-fl-pinned, HOOKS.md §1.5). Production markup has data-fl-* attributes of its own (a
// carousel's, a tab's), so the view is read for these, as attributes.
const EDITOR_HOOKS = ['data-fl-node', 'data-fl-static', 'data-fl-component', 'data-fl-preset', 'data-fl-server', 'data-fl-pinned'];

/**
 * @pre none.
 * @post When FL_E2E_SHOTS names a directory, a screenshot <name>.png of the page is written there.
 */
async function shot(page: Page, name: string): Promise<void> {
  if (shots !== null) {
    await page.screenshot({ path: `${shots}/V-${name}.png` });
  }
}

/**
 * @pre page is logged in.
 * @post Returns the uid of the first preset of component (of variant when given), non-default first.
 */
async function uidOf(page: Page, component: string, variant?: string): Promise<string> {
  const response = await page.request.get(`${API}/presets?component=${component}`, { headers: { Accept: 'application/json' } });
  const list = ((await response.json()) as { data: Array<{ uid: string; variant: string; isDefault: boolean; sortOrder: number }> }).data
    .filter((preset) => variant === undefined || preset.variant === variant)
    .sort((a, b) => Number(a.isDefault) - Number(b.isDefault) || a.sortOrder - b.sortOrder);
  return list[0]!.uid;
}

/**
 * @pre none.
 * @post The editor of preset uid is open with its frame ready.
 */
async function openEditor(page: Page, component: string, uid: string): Promise<void> {
  await page.goto(`${EDITOR}/${component}/${uid}`);
  await expect(page.locator('[data-fl-editor]')).toBeVisible();
  await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
  const advanced = page.locator('#fl-ed-panel [data-fl-panel-depth] [data-depth="advanced"]');
  await advanced.click();
  await expect(advanced).toHaveAttribute('aria-pressed', 'true');
}

/**
 * @pre the editor is open.
 * @post Returns the boot data of the page.
 */
async function bootOf(page: Page): Promise<Record<string, any>> {
  return JSON.parse((await page.locator('#fl-editor').getAttribute('data-boot'))!);
}

/**
 * @pre the editor is open.
 * @post Node id is selected in the tree.
 */
async function select(page: Page, id: string): Promise<void> {
  await page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${id}"]`).click();
  await expect(page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${id}"]`)).toHaveAttribute('aria-selected', 'true');
}

/**
 * @pre the editor is open.
 * @post Panel section id is expanded; returns its body.
 */
async function section(page: Page, id: string): Promise<Locator> {
  const head = page.locator(`#fl-ed-panel button[aria-controls="fl-panel-section-${id}"]`);
  if ((await head.getAttribute('aria-expanded')) !== 'true') {
    await head.click();
  }
  return page.locator(`#fl-panel-section-${id}`);
}

/**
 * @pre the editor is open.
 * @post Every panel section is expanded.
 */
async function expandAll(page: Page): Promise<void> {
  const heads = page.locator('#fl-ed-panel button.fl-psec__head[aria-expanded="false"]');
  for (let guard = 0; guard < 40 && (await heads.count()) > 0; guard++) {
    await heads.first().click();
  }
}

/**
 * @pre the editor is open.
 * @post Resolves once no preview render is scheduled or in flight.
 */
async function settled(page: Page): Promise<void> {
  await expect(page.locator('.fl-pv-bar__pending')).toHaveCount(0, { timeout: 10_000 });
}

/**
 * @pre the editor is open.
 * @post Returns the frame of the preview.
 */
function frameOf(page: Page) {
  return page.frame({ url: /fields-library\/preview\/.*editor=1/ })!;
}

/**
 * @pre the editor is open.
 * @post Returns the number of overlay boxes of kind in the frame's shadow overlay.
 */
async function overlayCount(page: Page, kind: string): Promise<number> {
  return frameOf(page).evaluate((k) => document.querySelector('[data-fl-editor-overlay]')?.shadowRoot?.querySelectorAll(`.box.${k}`).length ?? -1, kind);
}

/**
 * @pre the editor is open.
 * @post Every change in the history is undone; the preset is not dirty.
 */
async function undoAll(page: Page): Promise<void> {
  const undo = page.locator('[data-action="undo"]');
  for (let guard = 0; guard < 30 && (await undo.isEnabled()); guard++) {
    await undo.click();
  }
  await expect(page.locator('.fl-ed-header__dirty')).not.toContainText('Unsaved');
}

test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => window.localStorage.setItem('fields-library:reconcile', '1'));
});

test.describe('shell and tree (E1, E4, E5, E6, E7, E12, E71, Q37)', () => {
  test('three panes at 260/340 px, pane toggles and Expand, tree section collapse', async ({ page }) => {
    const problems = watchConsole(page, { failedResources: false, reconcile: true });
    await openEditor(page, 'hero', HERO_SPLIT);
    expect(Math.round((await page.locator('#fl-ed-tree').boundingBox())!.width)).toBe(260);
    expect(Math.round((await page.locator('#fl-ed-panel').boundingBox())!.width)).toBe(340);
    await shot(page, 'editor-hero-split');

    const tree = page.locator('[data-action="toggle-tree"]');
    const panel = page.locator('[data-action="toggle-panel"]');
    const expand = page.locator('.fl-ed-header [data-action="expand"]');
    await expect(tree).toHaveAttribute('aria-pressed', 'true');
    await tree.click();
    await expect(page.locator('#fl-ed-tree')).toBeHidden();
    await expect(tree).toHaveAttribute('aria-pressed', 'false');
    await tree.click();
    await expect(page.locator('#fl-ed-tree')).toBeVisible();
    await panel.click();
    await expect(page.locator('#fl-ed-panel')).toBeHidden();
    await panel.click();
    await expect(page.locator('#fl-ed-panel')).toBeVisible();
    await expand.click();
    await expect(page.locator('#fl-ed-tree')).toBeHidden();
    await expect(page.locator('#fl-ed-panel')).toBeHidden();
    await expect(expand).toHaveAttribute('aria-pressed', 'true');
    await expand.click();
    await expect(page.locator('#fl-ed-tree')).toBeVisible();
    await expect(page.locator('#fl-ed-panel')).toBeVisible();

    await page.locator('[data-action="toggle-tree-section"]').click();
    await expect(page.locator('#fl-tree-body')).toBeHidden();
    await page.locator('[data-action="toggle-tree-section"]').click();
    await expect(page.locator('#fl-tree-body')).toBeVisible();
    await expect(page.locator('.fl-ed-header__dirty')).not.toContainText('Unsaved');
    expect(problems).toEqual([]);
  });

  test('the Craft sidebar is not collapsed by the editor (E4 DROP, Q32)', async ({ page }) => {
    await page.goto('/admin/dashboard');
    const before = await page.evaluate(() => ({ html: document.documentElement.className, body: document.body.className, width: document.querySelector('#global-sidebar')?.getBoundingClientRect().width ?? null }));
    await openEditor(page, 'hero', HERO_SPLIT);
    await page.goto('/admin/dashboard');
    const after = await page.evaluate(() => ({ html: document.documentElement.className, body: document.body.className, width: document.querySelector('#global-sidebar')?.getBoundingClientRect().width ?? null }));
    expect(after).toEqual(before);
  });

  test('the editor skin is light only, even when the OS prefers dark (E7, owner decision)', async ({ page }) => {
    await page.emulateMedia({ colorScheme: 'light' });
    await openEditor(page, 'hero', HERO_SPLIT);
    const light = await page.locator('#fl-ed-panel').evaluate((el) => getComputedStyle(el).backgroundColor);
    await page.emulateMedia({ colorScheme: 'dark' });
    await page.reload();
    await expect(page.locator('[data-fl-editor]')).toBeVisible();
    const dark = await page.locator('#fl-ed-panel').evaluate((el) => getComputedStyle(el).backgroundColor);
    expect(dark).toBe(light);
    expect(await page.locator('[data-fl-editor]').evaluate((el) => getComputedStyle(el).colorScheme)).toBe('light');
    await shot(page, 'editor-os-dark');
  });

  test('tree hover outlines the frame node; frame hover marks the tree row; a frame click reveals both collapsed panes (E12, E71, Q37)', async ({ page }) => {
    const problems = watchConsole(page, { failedResources: false, reconcile: true });
    await openEditor(page, 'hero', HERO_SPLIT);
    await page.locator('#fl-ed-tree [role="treeitem"][data-node-id="heading.title"]').hover();
    await expect.poll(() => overlayCount(page, 'hover')).toBe(1);
    await page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-node="heading.subtitle"]').first().hover();
    await expect(page.locator('#fl-ed-tree [role="treeitem"][data-node-id="heading.subtitle"]')).toHaveClass(/is-hover/);

    await page.locator('.fl-ed-header [data-action="expand"]').click();
    await expect(page.locator('#fl-ed-tree')).toBeHidden();
    await page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-node="heading.title"]').first().click();
    await expect(page.locator('#fl-ed-tree')).toBeVisible();
    await expect(page.locator('#fl-ed-panel')).toBeVisible();
    await expect(page.locator('#fl-ed-tree [role="treeitem"][data-node-id="heading.title"]')).toHaveAttribute('aria-selected', 'true');
    await expect.poll(() => overlayCount(page, 'select')).toBe(1);
    expect(problems).toEqual([]);
  });
});

test.describe('panel rules (E19, E21, E22, E23, E24, E26, E38, E41, N10, N16, Q5, Q11, Q12)', () => {
  test('an image node offers background, border and hover-effect groups (N16, Q5)', async ({ page }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    const boot = await bootOf(page);
    const image = (function find(nodes: any[]): any {
      for (const n of nodes) {
        if (n.id === 'image') return n;
        const f = find(n.children ?? []);
        if (f) return f;
      }
      return null;
    })(boot.manifest.variants.default.nodes);
    expect(image.allowedGroups).toEqual(expect.arrayContaining(['bgColor', 'borderWidth', 'borderColor', 'opacity', 'scale']));
    await select(page, 'image');
    await expandAll(page);
    for (const group of ['bgColor', 'borderColor', 'opacity', 'scale']) {
      await expect(page.locator(`#fl-ed-panel .fl-grow[data-group="${group}"]`), group).toHaveCount(1);
    }
    // The border width is a box-model domain since plugin schema 2.5.0 (J8 S4): one box row for its sides.
    await expect(page.locator('#fl-ed-panel [data-widget="boxModel"][data-domain="border"]'), 'the border width box').toHaveCount(1);
  });

  test('border groups sit in the Button section for button profiles (E21, sectionOverrides)', async ({ page }) => {
    const uid = await uidOf(page, 'button-style');
    await openEditor(page, 'button-style', uid);
    const boot = await bootOf(page);
    const node = boot.manifest.variants.default.nodes[0];
    await select(page, node.id);
    const button = await section(page, 'button');
    if (node.allowedGroups.includes('borderColor')) {
      await expect(button.locator('.fl-grow[data-group="borderColor"]'), 'borderColor in Button').toHaveCount(1);
    }
    if (node.allowedGroups.includes('borderWidth')) {
      await expect(button.locator('[data-widget="boxModel"][data-domain="border"]'), 'the border width box in Button (J8 S4)').toHaveCount(1);
    }
    if (node.allowedGroups.includes('borderRadius')) {
      await expect(button.locator('[data-widget="corners"]'), 'the radius in Button (P7 corner widget)').toHaveCount(1);
    }
    await expect(page.locator('#fl-ed-panel button[aria-controls="fl-panel-section-border"]')).toHaveCount(0);
    await shot(page, 'button-style-button-section');
  });

  test('visibleWhen follows the active tab with the mobile-first cascade (E22, Q11, N10)', async ({ page }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    await expect(page.locator('.fl-bps__tab')).toHaveCount(5);
    expect(await page.locator('.fl-bps__tab').evaluateAll((els) => els.map((el) => el.getAttribute('data-bp')))).toEqual(['base', 'sm', 'md', 'lg', 'xl']);
    await select(page, 'content');
    const layout = await section(page, 'flex-grid');
    await expect(layout.locator('.fl-grow[data-group="flexDirection"]')).toHaveCount(1);
    await layout.locator('[data-widget][data-group="containerDisplay"] button[data-value="none"]').click();
    await expect(page.locator('#fl-ed-panel .fl-grow[data-group="flexDirection"]')).toHaveCount(0);
    await page.locator('.fl-bps__tab[data-bp="md"]').click();
    await expect(page.locator('#fl-ed-panel .fl-grow[data-group="flexDirection"]')).toHaveCount(0);
    await page.locator('#fl-panel-section-flex-grid [data-widget][data-group="containerDisplay"] button[data-value="flex"]').click();
    await expect(page.locator('#fl-ed-panel .fl-grow[data-group="flexDirection"]'), 'hidden md:flex gets flex controls at md (Q11)').toHaveCount(1);
    await page.locator('.fl-bps__tab[data-bp="xl"]').click();
    await expect(page.locator('#fl-ed-panel .fl-grow[data-group="flexDirection"]'), 'xl inherits md').toHaveCount(1);
    await page.locator('.fl-bps__tab[data-bp="sm"]').click();
    await expect(page.locator('#fl-ed-panel .fl-grow[data-group="flexDirection"]'), 'sm inherits base none').toHaveCount(0);
    await undoAll(page);
  });

  test('clearing containerDisplay at one breakpoint clears its dependents there only (E41, Q12)', async ({ page }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    const boot = await bootOf(page);
    expect(boot.preset.settings.nodes.content.style.flexDirection).toEqual({ base: 'column', lg: 'row' });
    await select(page, 'content');
    await section(page, 'flex-grid');
    await page.locator('.fl-bps__tab[data-bp="lg"]').click();
    const display = page.locator('#fl-panel-section-flex-grid [data-widget][data-group="containerDisplay"] button[data-value="flex"]');
    await display.click();
    await expect(display).toHaveAttribute('aria-pressed', 'true');
    await display.click();
    const label = page.locator('#fl-ed-panel .fl-grow[data-group="flexDirection"] .fl-prop');
    await expect(label).toHaveAttribute('data-status', 'inherited');
    await label.locator('[data-action="values"]').click();
    await expect(label.locator('[data-key="lg"]')).toHaveCount(0);
    await expect(label.locator('[data-key="base"]')).toHaveCount(1);
    await label.locator('[data-action="values"]').click();
    await expect(page.locator('.fl-ed-header__dirty')).toContainText('Unsaved');
    await expect(page.locator('[data-action="undo"]')).toHaveAttribute('title', /Clear display \(lg\)/);
    await undoAll(page);
  });

  test('an element in a flex parent offers its flex child controls, its stored values among them (P11, E23)', async ({ page }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    await select(page, 'imageCol');
    const child = await section(page, 'flex-child');
    for (const group of ['alignSelf', 'order', 'flexGrow', 'flexShrink']) {
      await expect(child.locator(`.fl-grow[data-group="${group}"]`), group).toHaveCount(1);
    }
    await expect(page.locator('#fl-ed-panel [data-inactive="flexShrink"]')).toHaveCount(0);
    await expect(child.locator('.fl-grow[data-group="flexShrink"] input[type="checkbox"], .fl-grow[data-group="flexShrink"] [role="switch"], .fl-grow[data-group="flexShrink"] [aria-checked], .fl-grow[data-group="flexShrink"] [aria-pressed="true"]').first()).toBeVisible();
  });

  test('the label popover copies the prefixed class; Advanced tokens of a group show a Custom note; text inputs keep native undo (E26, N1, P7)', async ({ page }) => {
    // What the editor writes to the clipboard, recorded in every engine: only Chromium lets a test read the clipboard.
    await page.addInitScript(() => {
      const copied: string[] = [];
      Object.assign(window, { flCopied: copied });
      navigator.clipboard.writeText = async (text: string) => { copied.push(text); };
    });
    await openEditor(page, 'hero', HERO_SPLIT);
    await select(page, 'heading.title');
    const typo = await section(page, 'typography');
    await page.locator('.fl-bps__tab[data-bp="md"]').click();
    const label = typo.locator('.fl-grow[data-group="textStyle"] .fl-prop');
    await label.locator('[data-action="values"]').click();
    const copy = label.locator('[data-action="copy"]');
    const title = (await label.locator('.fl-prop__class').textContent())!.trim();
    expect(title).toMatch(/^md:/);
    await copy.click();
    expect(await page.evaluate(() => (window as unknown as { flCopied: string[] }).flCopied.at(-1))).toBe(title);

    await page.locator('.fl-bps__tab[data-bp="base"]').click();
    await page.locator('#fl-ed-panel [data-widget][data-group="textAlign"] button[data-value="right"]').click();
    const right = page.locator('#fl-ed-panel [data-widget][data-group="textAlign"] button[data-value="right"]');
    await expect(right).toHaveAttribute('aria-pressed', 'true');
    const advanced = await section(page, 'advanced');
    const box = advanced.locator('textarea');
    await box.click();
    await box.pressSequentially('zzz');
    await box.press('ControlOrMeta+z');
    await expect(right, 'Cmd/Ctrl+Z in a text input is the input’s own undo, not the editor’s (N1)').toHaveAttribute('aria-pressed', 'true');
    await box.fill('md:text-center');
    await box.blur();
    await expect(page.locator('#fl-ed-panel .fl-grow[data-group="textAlign"] [data-custom]')).toBeVisible();
    await undoAll(page);
    await expect(page.locator('#fl-ed-panel .fl-grow[data-group="textAlign"] [data-custom]')).toHaveCount(0);
  });

  test('a responsive group writes at the active tab (E38, N10)', async ({ page }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    await select(page, 'heading.title');
    await section(page, 'typography');
    await page.locator('.fl-bps__tab[data-bp="sm"]').click();
    await page.locator('#fl-ed-panel [data-widget][data-group="textAlign"] button[data-value="right"]').click();
    const label = page.locator('#fl-ed-panel .fl-grow[data-group="textAlign"] .fl-prop');
    await expect(label).toHaveAttribute('data-status', 'set');
    await page.locator('.fl-bps__tab[data-bp="base"]').click();
    await expect(label).not.toHaveAttribute('data-status', 'set');
    await page.locator('.fl-bps__tab[data-bp="sm"]').click();
    await expect(page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-node="heading.title"]').first()).toHaveClass(/(^|\s)sm:text-right(\s|$)/);
    await undoAll(page);
  });
});

test.describe('widgets (E27–E35, E52, E54, E57, E60, E111, N12)', () => {
  test('the colour list offers the brand palette only, every colour the Brand writes, and the 300 stop resolves [owner §0.1.2, REG9, P7 §6g]', async ({ page }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    const boot = await bootOf(page);
    await select(page, 'heading.title');
    const typo = await section(page, 'typography');
    const colour = typo.locator('[data-widget="colorDots"][data-group="textColor"]');
    await expect(colour.locator('input')).toHaveCount(0);
    // Every value of the group whose swatch's Brand variables the Brand writes, and the empty choice; a colour of a
    // scale the Brand switched off paints nothing and is not offered.
    const swatches: Record<string, { swatch?: string }> = (boot.display ?? boot.registry.display).values.textColor;
    const writes = (value: string): boolean => [...(swatches[value]?.swatch ?? '').matchAll(/var\((--fl-[a-z0-9-]+)\)/g)].every(([, name]) => boot.brand.vars[name!] !== undefined);
    const expected = (boot.registry.groups.textColor.values as { value: string }[]).map(({ value }) => value).filter(writes);
    expect([...(await rows(colour))].sort()).toEqual(['', ...expected].sort());
    await colour.locator('[data-select-trigger]').click();
    const swatch = await colour.locator('[role="option"][data-value="primary-300"]').evaluate((el) => getComputedStyle(el).backgroundColor);
    expect(swatch).not.toBe('rgba(0, 0, 0, 0)');
    expect(boot.brand.vars['--fl-primary-300']).toMatch(/^#[0-9a-f]{6}$/);
    expect(boot.brand.vars['--fl-neutral-300']).toMatch(/^#[0-9a-f]{6}$/);
    await page.keyboard.press('Escape');
    await expect(page.locator('[data-fl-editor] input[type="color"]')).toHaveCount(0);
  });

  test('toggle, sized, focal grid, segmented and pills widgets use aria-pressed; weight pills show their preview (E28–E34, Q33)', async ({ page }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    await select(page, 'content');
    await expandAll(page);
    await expect(page.locator('#fl-ed-panel [data-widget="toggle"][data-group="centerX"] button[aria-pressed]')).toHaveCount(1);
    expect(await page.locator('#fl-ed-panel [data-widget="segmented"] button[data-value]').evaluateAll((els) => els.every((el) => el.hasAttribute('aria-pressed')))).toBe(true);
    await select(page, 'section');
    await expandAll(page);
    await expect(page.locator('#fl-ed-panel [data-widget="sized"][data-group="imageWidth"]')).toBeVisible();
    expect(await page.locator('#fl-ed-panel [data-widget="sized"] button[data-value]').evaluateAll((els) => els.every((el) => el.hasAttribute('aria-pressed')))).toBe(true);
    await select(page, 'image');
    await expandAll(page);
    const focal = page.locator('#fl-ed-panel [data-widget="focalGrid"][data-group="objectPosition"]');
    await expect(focal).toBeVisible();
    await expect(focal.locator('button[data-value]')).toHaveCount(9);
    await expect(focal.locator('button[data-value="center"]')).toHaveAttribute('aria-pressed', 'true');
    expect(await page.locator('#fl-ed-panel [data-widget="textSizeList"] button[data-value], #fl-ed-panel [data-widget="alignButtons"] button[data-value]').evaluateAll((els) => els.every((el) => el.hasAttribute('aria-pressed')))).toBe(true);

    await select(page, 'heading.title');
    await expandAll(page);
    const weights = page.locator('#fl-ed-panel [data-widget="segmented"][data-group="fontWeight"] button[data-value]');
    expect(await weights.count()).toBeGreaterThan(0);
    expect(await weights.evaluateAll((els) => els.every((el) => el.hasAttribute('aria-pressed') && (el.textContent ?? '').trim() !== ''))).toBe(true);
  });

  test('testimonials pick a card preset with an edit link (E54, §0.2.9); bg nodes get image pickers (E57)', async ({ page }) => {
    const uid = await uidOf(page, 'testimonials', 'grid');
    await openEditor(page, 'testimonials', uid);
    await select(page, 'section');
    const card = await section(page, 'ref-card');
    await expect(card.locator('[data-widget="stylePicker"]')).toBeVisible();
    await expect(card.locator('.fl-sp__item a').first()).toHaveAttribute('href', /\/fields-library\/presets\/testimonials-card\/[0-9a-f-]{36}$/);

    const cta = await uidOf(page, 'cta');
    await openEditor(page, 'cta', cta);
    const boot = await bootOf(page);
    const bgNode = (function find(nodes: any[]): any {
      for (const n of nodes) {
        if (n.background) return n;
        const f = find(n.children ?? []);
        if (f) return f;
      }
      return null;
    })(boot.manifest.variants[boot.preset.variant].nodes);
    await select(page, bgNode.id);
    await expect((await section(page, 'background')).locator('[data-widget="assetPicker"][data-bg="image"]')).toBeVisible();
    await page.locator('#fl-ed-panel .fl-panel__state[data-state="hover"]').click();
    await expect((await section(page, 'background')).locator('[data-widget="assetPicker"][data-bg="hover"]')).toBeVisible();
    await page.locator('#fl-ed-panel .fl-panel__state[data-state="base"]').click();
  });

  test('Details hold name, handle and the default flag; the variant is read-only in the header (E3, E60, N12)', async ({ page }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    await expect(page.locator('.fl-ed-header__variant')).toHaveText('Hero');
    await page.getByRole('button', { name: 'Details' }).click();
    const details = page.locator('[data-fl-preset-details]');
    await expect(details.locator('input[data-field="name"]')).toHaveValue('Split');
    await expect(details.locator('input[data-field="handle"]')).toHaveValue('split');
    // Split is the Hero's shipped default.
    await expect(details.locator('input[data-field="isDefault"]')).toBeChecked();
    await details.locator('input[data-field="handle"]').fill('Bad Handle');
    await details.locator('input[data-field="handle"]').blur();
    await expect(details).toContainText(/lower|kebab|letter/i);
    await page.keyboard.press('Escape');
  });

  test('the Advanced box suggests brand tokens inside var( (E46, E111)', async ({ page }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    await select(page, 'section');
    const box = (await section(page, 'advanced')).locator('textarea');
    await box.click();
    await box.press('End');
    await box.pressSequentially(' bg-[var(--fl-pri');
    const list = page.locator('#fl-panel-section-advanced [role="listbox"]');
    await expect(list).toBeVisible();
    await expect(list.locator('[role="option"]', { hasText: 'primary-300' })).toHaveCount(1);
    await box.press('Escape');
    await box.blur();
    await undoAll(page);
  });
});

test.describe('preview (E61–E79, Q15–Q19, Q29, Q34, Q35, Q36, Q10)', () => {
  test('the preview draws a draft\'s classes with jsdelivr unreachable, its compiler being the plugin\'s own', async ({ page }) => {
    // A class no stored preset uses, so the site's CSS lacks it and only the frame's Tailwind browser build draws it.
    await page.route('https://cdn.jsdelivr.net/**', (route) => route.abort('internetdisconnected'));
    await page.goto(`/admin/fields-library/preview/${HERO_SPLIT}`);
    await page.evaluate(() => {
      const box = document.createElement('div');
      box.id = 'fl-e2e-offline';
      box.className = 'bg-[#2b6a4f] w-24 h-24';
      document.body.prepend(box);
    });
    await expect(page.locator('#fl-e2e-offline')).toHaveCSS('background-color', 'rgb(43, 106, 79)');
  });

  test('the frame document: pinned Tailwind from the control panel, brand CSS and fonts, the bridge; no carousel library of its own, no script inside the component (E63, Q35, Q36, Q10)', async ({ page }) => {
    await openEditor(page, 'nav', NAV_START);
    const facts = await frameOf(page).evaluate(() => ({
      origin: location.origin,
      tailwind: [...document.querySelectorAll('script[src]')].map((s) => (s as HTMLScriptElement).src).filter((s) => s.includes('tailwindcss')),
      flickity: [...document.querySelectorAll('script[src]')].map((s) => s.getAttribute('src')).filter((s) => s!.includes('flickity')),
      fonts: [...document.querySelectorAll('link[rel="stylesheet"]')].map((l) => l.getAttribute('href')).filter((h) => h!.includes('fonts.googleapis.com')),
      brand: [...document.querySelectorAll('style')].some((s) => s.textContent!.includes('--fl-primary-300')),
      bridge: [...document.querySelectorAll('script[type="module"][src]')].map((s) => s.getAttribute('src')).filter((s) => /frame\.js/.test(s!)),
      inner: document.querySelectorAll('[data-fl-component] script').length,
      manrope: [...document.fonts].some((f) => f.family.replace(/"/g, '') === 'Manrope'),
    }));
    // The compiler ships in the editor bundle (PreviewController::TAILWIND_BROWSER), so a preview asks no other origin.
    expect(facts.tailwind).toHaveLength(1);
    expect(new URL(facts.tailwind[0]!).origin).toBe(facts.origin);
    expect(facts.tailwind[0]).toMatch(/\/assets\/tailwindcss-browser\.js(\?|$)/);
    // The carousels run on the Embla Carousel the site's own build passes the runtime (HOOKS.md §8).
    expect(facts.flickity).toEqual([]);
    expect(facts.fonts.length).toBeGreaterThan(0);
    expect(facts.brand).toBe(true);
    expect(facts.bridge.length).toBe(1);
    expect(facts.inner).toBe(0);
  });

  test('base tab at 390 px; every tab at its real width, scaled to fit; zoom 25–200 and Fit; pan and auto height; the view never dirties (E64–E67, Q15, Q15b, Q16, Q17, P7)', async ({ page }) => {
    const problems = watchConsole(page, { failedResources: false, reconcile: true });
    await openEditor(page, 'hero', HERO_SPLIT);
    const iframe = page.locator('iframe[data-fl-frame]');
    await expect(page.locator('.fl-bps__tab[data-bp="base"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(iframe).toHaveCSS('width', '390px');
    await page.locator('.fl-bps__tab[data-bp="xl"]').click();
    await expect(iframe).toHaveCSS('width', '1440px');
    const scale = await iframe.evaluate((el) => Number(/scale\(([\d.]+)\)/.exec((el as HTMLElement).style.transform)?.[1] ?? '1'));
    expect(scale).toBeLessThan(1);
    expect(await frameOf(page).evaluate(() => window.matchMedia('(min-width: 1280px)').matches)).toBe(true);
    await shot(page, 'editor-xl-fit');

    await pick(page.locator('#fl-pv-zoom'), '200');
    await expect(iframe).toHaveAttribute('style', /scale\(2\)/);
    await expect(page.locator('[data-action="zoom-in"]')).toBeDisabled();
    // P7: a free canvas, as in Figma: the stage moves by a pan offset, never by scrolling.
    const canvas = page.locator('[data-fl-canvas]');
    const stage = page.locator('[data-fl-stage]');
    const offset = async (): Promise<{ x: number; y: number }> =>
      stage.evaluate((el) => {
        const m = /translate\((-?[\d.]+)px, (-?[\d.]+)px\)/.exec((el as HTMLElement).style.transform);
        return { x: Number(m?.[1]), y: Number(m?.[2]) };
      });
    expect(await canvas.evaluate((el) => getComputedStyle(el).overflow)).toBe('hidden');
    const box = (await canvas.boundingBox())!;
    const start = await offset();
    // At 200% the frame fills the canvas: a middle-button drag over it moves the stage.
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.mouse.down({ button: 'middle' });
    await page.mouse.move(box.x + box.width / 2 - 40, box.y + box.height / 2 - 30, { steps: 4 });
    await page.mouse.up({ button: 'middle' });
    expect(await offset()).toEqual({ x: start.x - 40, y: start.y - 30 });
    await page.keyboard.press('Shift+Digit1');
    await expect(page.locator('#fl-pv-zoom')).toHaveAttribute('data-selected', 'fit');
    expect((await offset()).y).toBe(24);
    await pick(page.locator('#fl-pv-zoom'), '200');

    await pick(page.locator('#fl-pv-zoom'), '25');
    await expect(iframe).toHaveAttribute('style', /scale\(0\.25\)/);
    await expect(page.locator('[data-action="zoom-out"]')).toBeDisabled();
    await pick(page.locator('#fl-pv-zoom'), 'fit');
    await canvas.hover();
    await page.keyboard.down('Control');
    await page.mouse.wheel(0, -300);
    await page.keyboard.up('Control');
    await expect(page.locator('#fl-pv-zoom')).not.toHaveAttribute('data-selected', 'fit');

    const heights = await page.evaluate(() => {
      const frame = document.querySelector('iframe[data-fl-frame]') as HTMLIFrameElement;
      return { frame: frame.getBoundingClientRect().height / Number(/scale\(([\d.]+)\)/.exec(frame.style.transform)?.[1] ?? '1'), doc: frame.contentDocument!.documentElement.scrollHeight };
    });
    expect(Math.abs(heights.frame - heights.doc)).toBeLessThan(4);
    await expect(page.locator('.fl-ed-header__dirty')).not.toContainText('Unsaved');
    await expect(page.locator('[data-action="save"]')).toBeDisabled();
    expect(problems).toEqual([]);
  });

  test('Items follow the variant (columns 4, feature list 6, entries featured 3) and re-render without dirtying (E68, N13)', async ({ page }) => {
    // Opens four editors in turn, each waiting for its preview frame: more than the default 30 s under a full run.
    test.setTimeout(120_000);
    for (const [component, variant, count] of [['columns', 'default', 4], ['feature', 'list', 6], ['entries', 'featured', 3]] as const) {
      await openEditor(page, component, await uidOf(page, component, variant));
      await expect(page.locator('#fl-pv-repeat')).toHaveValue(String(count));
    }
    await openEditor(page, 'columns', await uidOf(page, 'columns'));
    const counts = () => frameOf(page).evaluate(() => {
      const map: Record<string, number> = {};
      document.querySelectorAll('[data-fl-node]').forEach((el) => (map[el.getAttribute('data-fl-node')!] = (map[el.getAttribute('data-fl-node')!] ?? 0) + 1));
      return map;
    });
    const before = await counts();
    await page.locator('#fl-pv-repeat').fill('2');
    await page.locator('#fl-pv-repeat').press('Enter');
    await settled(page);
    await expect.poll(async () => Object.entries(await counts()).some(([id, n]) => before[id] === 4 && n === 2)).toBe(true);
    await expect(page.locator('.fl-ed-header__dirty')).not.toContainText('Unsaved');
  });

  test('annotations toggle, off when the editor opens, and the spacing overlay (E69, E70, P7)', async ({ page }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    await expect(page.locator('[data-action="annotations"]')).toHaveAttribute('aria-pressed', 'false');
    await expect.poll(() => overlayCount(page, 'ann')).toBe(0);
    await page.locator('[data-action="annotations"]').click();
    await expect.poll(() => overlayCount(page, 'ann')).toBeGreaterThan(3);
    await page.locator('[data-action="annotations"]').click();
    await expect.poll(() => overlayCount(page, 'ann')).toBe(0);
    await page.locator('[data-action="spacing"]').click();
    await expect(page.locator('[data-action="spacing"]')).toHaveAttribute('aria-pressed', 'true');
    await select(page, 'section');
    await expect.poll(() => overlayCount(page, 'padding')).toBeGreaterThan(0);
    await shot(page, 'spacing-overlay');
  });

  test('source view: production markup without editor hooks, in sync with an edit; back to an up-to-date frame (E73, Q18, Q19)', async ({ page }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    await expect(page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-node]').first()).toBeAttached();
    await page.locator('[data-action="source"]').click();
    const code = page.locator('.fl-pv-src__code');
    await expect(code).toBeVisible();
    const hooked = await code.evaluate((el, hooks) => {
      const doc = new DOMParser().parseFromString(el.textContent ?? '', 'text/html');
      return [...doc.body.querySelectorAll('*')].flatMap((e) => hooks.filter((hook) => e.hasAttribute(hook)).map((hook) => `${e.tagName.toLowerCase()}[${hook}]`));
    }, EDITOR_HOOKS);
    expect(hooked, 'editor hooks in the source view').toEqual([]);
    await select(page, 'heading.title');
    await section(page, 'typography');
    await page.locator('#fl-ed-panel [data-widget][data-group="textAlign"] button[data-value="right"]').click();
    await expect(code).toContainText('text-right', { timeout: 10_000 });
    await page.locator('[data-action="source"]').click();
    await expect(page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-node="heading.title"]').first()).toHaveClass(/(^|\s)text-right(\s|$)/);
    await undoAll(page);
  });

  test('open in a new window shows the working preview at native scale (E74)', async ({ page, context }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    const popup = context.waitForEvent('page');
    await page.locator('[data-action="open-window"]').click();
    const win = await popup;
    await win.waitForLoadState();
    await expect(win.locator('[data-fl-component="hero"]').first()).toBeAttached();
    await win.close();
  });

  test('thumbnail modes render without the bridge (E75)', async ({ page }) => {
    for (const query of ['thumb=1', 'thumb=1&transparent=1']) {
      const response = await page.request.get(`/admin/fields-library/preview/${HERO_SPLIT}?${query}`);
      expect(response.status()).toBe(200);
      const html = await response.text();
      expect(html).toContain('data-fl-component="hero"');
      expect(html).not.toMatch(/editor\/frame\.js/);
    }
  });

  test('runtime carousels and the FAQ accordion work in the frame (E77, E78)', async ({ page }) => {
    await openEditor(page, 'carousel', await uidOf(page, 'carousel'));
    await expect(page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-carousel] [data-fl-carousel-control]:not([hidden])').first()).toBeAttached({ timeout: 10_000 });
    await openEditor(page, 'faqs', await uidOf(page, 'faqs', 'columns'));
    const toggle = page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-faq-toggle]').first();
    const was = await toggle.getAttribute('aria-expanded');
    await toggle.click();
    await expect(toggle).not.toHaveAttribute('aria-expanded', was ?? 'x');
  });

  test('the runtime fx text swap builds its layers in the frame (E79)', async ({ page }) => {
    await openEditor(page, 'button-style', await uidOf(page, 'button-style'));
    const boot = await bootOf(page);
    await select(page, boot.manifest.variants.default.nodes[0].id);
    await page.locator('#fl-ed-panel .fl-panel__state[data-state="hover"]').click();
    await expandAll(page);
    await page.locator('#fl-ed-panel [data-widget][data-group="hoverEffect"] button[data-value="text-swap"]').click();
    await settled(page);
    await expect.poll(() => frameOf(page).evaluate(() => document.querySelectorAll('[data-fl-fx-layer]').length)).toBeGreaterThanOrEqual(2);
    await undoAll(page);
  });

  test('forged messages are ignored on both sides: wrong source (Q34)', async ({ page }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    await page.evaluate(() => window.postMessage({ v: 1, type: 'select', nodeId: 'section', component: 'hero', presetUid: '' }, '*'));
    await page.waitForTimeout(300);
    await expect(page.locator('#fl-ed-tree [role="treeitem"][aria-selected="true"]')).toHaveCount(0);
    await frameOf(page).evaluate(() => window.postMessage({ v: 1, type: 'replace', html: '<p id="forged">forged</p>' }, '*'));
    await page.waitForTimeout(300);
    await expect(page.frameLocator('iframe[data-fl-frame]').locator('#forged')).toHaveCount(0);
    await expect(page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-component="hero"]').first()).toBeAttached();
  });

  test('a failed render shows in the editor, never in the frame; Retry recovers (Q29)', async ({ page }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    await page.route(/\/fields-library\/preview\?format=json/, (route) =>
      route.fulfill({ status: 500, contentType: 'application/json', body: JSON.stringify({ ok: false, errors: [{ path: '', code: 'server_error', message: 'Mocked render failure.' }] }) }),
    );
    await select(page, 'heading.title');
    await section(page, 'typography');
    await page.locator('#fl-ed-panel [data-widget][data-group="textAlign"] button[data-value="right"]').click();
    const alert = page.locator('[data-fl-preview] [role="alert"]');
    await expect(alert).toContainText('Mocked render failure.');
    await expect(page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-component="hero"]').first()).toBeAttached();
    await shot(page, 'render-error');
    await page.unroute(/\/fields-library\/preview\?format=json/);
    await alert.locator('[data-action="retry"]').click();
    await expect(alert).toHaveCount(0);
    await undoAll(page);
  });
});

test.describe('save flows against a mocked API (E80, E82, E83, E84, N11, N17, Q7, Q23, API6)', () => {
  /**
   * @pre the editor is open.
   * @post One in-memory edit is made: heading.title textAlign right at base.
   */
  async function edit(page: Page): Promise<void> {
    await select(page, 'heading.title');
    await section(page, 'typography');
    await page.locator('#fl-ed-panel [data-widget][data-group="textAlign"] button[data-value="right"]').click();
    await expect(page.locator('.fl-ed-header__dirty')).toContainText('Unsaved changes');
  }

  test('a refused save maps errors to node and breakpoint; a warned save clears dirty and shows the toast and warnings', async ({ page }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    const boot = await bootOf(page);
    const target = new RegExp(`/admin/fields-library/api/presets/${HERO_SPLIT}$`);
    const sent: Array<Record<string, unknown>> = [];
    await page.route(target, async (route) => {
      const body = route.request().postDataJSON() as Record<string, unknown>;
      sent.push(body);
      if (sent.length === 1) {
        await route.fulfill({
          status: 400,
          contentType: 'application/json',
          body: JSON.stringify({ ok: false, errors: [{ path: 'settings.nodes.heading.title.style.textSize.md', code: 'invalid_value', message: 'Unknown value "huge" for group textSize.' }] }),
        });
        return;
      }
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ ok: true, data: { ...boot.preset, settings: body.settings, version: 'mock-2' }, warnings: [{ path: 'settings.nodes.button.ref', code: 'dangling_ref', message: 'References preset 1111, which does not exist.' }] }),
      });
    });
    await edit(page);
    await page.locator('[data-fl-canvas]').focus();
    await page.keyboard.press('ControlOrMeta+s');
    const errors = page.locator('.fl-ed-messages__block--error');
    await expect(errors).toContainText('Unknown value "huge"');
    expect(sent[0]!.expectedVersion).toBe(boot.preset.version);
    await expect(page.locator('.fl-ed-header__dirty')).toContainText('Unsaved');
    await shot(page, 'save-error');
    await page.locator('.fl-bps__tab[data-bp="base"]').click();
    await select(page, 'section');
    await errors.locator('.fl-ed-messages__where').first().click();
    await expect(page.locator('#fl-ed-tree [role="treeitem"][data-node-id="heading.title"]')).toHaveAttribute('aria-selected', 'true');
    await expect(page.locator('.fl-bps__tab[data-bp="md"]')).toHaveAttribute('aria-pressed', 'true');

    await page.locator('[data-action="save"]').click();
    await expect(page.locator('[data-fl-toast]')).toBeVisible();
    await expect(page.locator('.fl-ed-header__dirty')).not.toContainText('Unsaved');
    await expect(page.locator('.fl-ed-messages__block--warning')).toContainText('does not exist');
    await expect(page.locator('.fl-ed-messages__block--error')).toHaveCount(0);
    expect(sent[1]!.expectedVersion).toBe(boot.preset.version);
    await shot(page, 'save-warning');
  });

  test('a 409 opens the conflict dialog; Reload takes the other version (API6)', async ({ page }) => {
    await openEditor(page, 'hero', HERO_SPLIT);
    const boot = await bootOf(page);
    await page.route(new RegExp(`/admin/fields-library/api/presets/${HERO_SPLIT}$`), (route) =>
      route.fulfill({
        status: 409,
        contentType: 'application/json',
        body: JSON.stringify({ ok: false, errors: [{ path: 'expectedVersion', code: 'version_conflict', message: 'Changed elsewhere.' }], data: { ...boot.preset, name: 'Split (theirs)', version: 'theirs' } }),
      }),
    );
    await edit(page);
    await page.locator('[data-action="save"]').click();
    const dialog = page.locator('[data-fl-conflict] [role="alertdialog"]');
    await expect(dialog).toBeVisible();
    await shot(page, 'conflict');
    await dialog.locator('[data-choice="reload"]').click();
    await expect(dialog).toHaveCount(0);
    await expect(page.locator('.fl-ed-header__name')).toHaveText('Split (theirs)');
    await expect(page.locator('.fl-ed-header__dirty')).not.toContainText('Unsaved');
  });

  test('beforeunload asks only while dirty (E83, Q7)', async ({ context }) => {
    const clean = await context.newPage();
    await openEditor(clean, 'hero', HERO_SPLIT);
    await clean.locator('#fl-ed-tree [role="treeitem"]').first().click();
    const cleanDialogs: string[] = [];
    clean.on('dialog', (d) => (cleanDialogs.push(d.type()), void d.accept()));
    await clean.close({ runBeforeUnload: true });
    await new Promise((resolve) => setTimeout(resolve, 500));
    expect(cleanDialogs).toEqual([]);

    const dirty = await context.newPage();
    await openEditor(dirty, 'hero', HERO_SPLIT);
    await edit(dirty);
    const asked = new Promise<string>((resolve) => dirty.on('dialog', (d) => (resolve(d.type()), void d.accept())));
    await dirty.close({ runBeforeUnload: true });
    expect(await asked).toBe('beforeunload');
  });
});

test.describe('pages, routes and language (E86, E87, E90, E92, Q1, Q22, Q30, Q31, E113)', () => {
  test('the index lists the 24 components by category, then every site package under Custom or Imported; hero-carousel and testimonials-card are their own (E86, E87, E90, E92)', async ({ page }) => {
    await page.goto('/admin/fields-library');
    const index = page.locator('[data-fl-index]');
    await expect(index).toBeVisible();
    // Each layer variant (the Section's popups, its cursor label) is an entry of its own, a card and a sidebar link
    // after its component.
    await expect(index.locator('[data-component]')).toHaveCount(COMPONENTS + LAYERS.length);
    for (const [component, variant] of LAYERS) {
      await expect(index.locator(`[data-component="${component}"][data-variant="${variant}"]`), `${component} › ${variant}`).toBeVisible();
    }
    await expect(index.locator('[data-component="hero-carousel"]')).toBeVisible();
    await expect(index.locator('[data-category="styles"] [data-component="testimonials-card"]')).toBeVisible();
    await expect(page.locator('#sidebar [data-fl-component]')).toHaveCount(COMPONENTS + LAYERS.length);
  });

  test('v1 routes are gone; the editor crumbs point at the component listing; the plugin settings page holds the header and footer (Q1, Q30 amended 2026-11-14, Q31)', async ({ page }) => {
    for (const url of ['/admin/fields-library/module/hero', '/admin/fields-library/module/hero/1/edit']) {
      expect((await page.request.get(url)).status(), url).toBe(404);
    }
    await page.goto('/admin/settings/plugins/fields-library');
    await expect(page.locator('select[name="settings[globals][nav]"]')).toBeVisible();
    await expect(page.locator('select[name="settings[globals][footer]"]')).toBeVisible();
    await openEditor(page, 'hero', HERO_SPLIT);
    await expect(page.locator('a[href$="/admin/fields-library/presets/hero"]').first()).toBeAttached();
    await expect(page.locator('form form')).toHaveCount(0);
  });

  test('the v1 controller is closed: its pages and actions are not reachable through action URLs (Q1, Q2, §7.3)', async ({ page }) => {
    for (const url of ['/admin/actions/fields-library/main/index', '/admin/actions/fields-library/main/view-module?moduleType=hero', '/admin/actions/fields-library/main/edit-brand']) {
      expect([403, 404], url).toContain((await page.request.get(url, { maxRedirects: 0 })).status());
    }
  });

  test('no Spanish UI strings in the editor, the index or Brand (Q22)', async ({ page }) => {
    const words = /\b(Columna|Imagen|Fondo|Estructura|Secundaria|secundaria|Tarjeta|Título|Botón|Enlace|Guardar)\b/;
    await openEditor(page, 'hero', HERO_SPLIT);
    await expandAll(page);
    for (const id of ['section', 'content', 'image']) {
      await select(page, id);
      await expandAll(page);
      expect(await page.locator('[data-fl-editor]').innerText()).not.toMatch(words);
    }
    await page.goto('/admin/fields-library/presets/hero');
    await expect(page.locator('[data-preset="split"]')).toBeVisible();
    expect(await page.locator('#main').innerText()).not.toMatch(words);
    await page.goto('/admin/fields-library/brand');
    for (const tab of ['colors', 'typography', 'spacing']) {
      await page.locator(`#fl-brand-tab-${tab}`).click();
      const text = await page.locator('[data-fl-brand]').evaluate((root) => {
        const clone = root.cloneNode(true) as HTMLElement;
        clone.querySelectorAll('input, [data-select-trigger] .fl-sm__value, textarea, .fl-brand-pv__specimen-row, pre').forEach((el) => el.remove());
        return clone.innerText;
      });
      expect(text, tab).not.toMatch(words);
    }
  });

  test('every field has an accessible name and every button a label, in the editor, the index and Brand (E113)', async ({ page }) => {
    const unnamed = (root: string) =>
      page.locator(root).evaluate((el) => {
        const missing: string[] = [];
        const named = (c: Element): boolean =>
          ((c as HTMLInputElement).labels?.length ?? 0) > 0 || c.hasAttribute('aria-label') || c.hasAttribute('aria-labelledby') || c.hasAttribute('title');
        el.querySelectorAll('input:not([type="hidden"]), select, textarea').forEach((c) => {
          if (!named(c)) missing.push(c.outerHTML.slice(0, 120));
        });
        el.querySelectorAll('button').forEach((b) => {
          if ((b.textContent ?? '').trim() === '' && !b.hasAttribute('aria-label') && !b.hasAttribute('aria-labelledby') && !b.hasAttribute('title')) missing.push(b.outerHTML.slice(0, 120));
        });
        return missing;
      });
    await openEditor(page, 'hero', HERO_SPLIT);
    for (const id of ['section', 'content', 'heading.title', 'button', 'image']) {
      await select(page, id);
      await expandAll(page);
      expect(await unnamed('[data-fl-editor]'), id).toEqual([]);
    }
    await page.goto('/admin/fields-library/presets/hero');
    await expect(page.locator('[data-preset="split"]')).toBeVisible();
    expect(await unnamed('#fl-presets')).toEqual([]);
    await page.goto('/admin/fields-library/brand');
    for (const tab of ['colors', 'typography', 'spacing']) {
      await page.locator(`#fl-brand-tab-${tab}`).click();
      expect(await unnamed('[data-fl-brand]'), tab).toEqual([]);
    }
    await openEditor(page, 'hero', HERO_SPLIT);
    await page.keyboard.press('Tab');
    await page.locator('[data-action="toggle-tree"]').focus();
    const ring = await page.locator('[data-action="toggle-tree"]').evaluate((el) => {
      const s = getComputedStyle(el);
      return s.boxShadow !== 'none' || (s.outlineStyle !== 'none' && s.outlineWidth !== '0px');
    });
    expect(ring, 'visible focus ring (Q33)').toBe(true);
  });
});

test.describe('Brand page (E96–E110, Q25, Q27, N8)', () => {
  test('secondary off hides its scale (Q27); extra colours add and remove; gradient, audits, fonts, a specimen row per text style; Cmd/Ctrl+S posts with expectedVersion', async ({ page }) => {
    const posts: Array<Record<string, unknown>> = [];
    await page.route(/\/admin\/fields-library\/api\/brand$/, async (route) => {
      if (route.request().method() === 'POST') {
        posts.push(route.request().postDataJSON() as Record<string, unknown>);
        await route.abort();
        return;
      }
      await route.fallback();
    });
    await page.goto('/admin/fields-library/brand');
    await expect(page.locator('[data-fl-brand]')).toBeVisible();
    const boot = JSON.parse((await page.locator('#fl-brand').getAttribute('data-boot'))!);
    const groups = boot.brand.colorGroups as { slug: string; enabled: boolean }[];
    const extras = groups.filter((g) => !['primary', 'secondary', 'neutral'].includes(g.slug)).length;
    await expect(page.locator('[data-scale]')).toHaveCount(groups.filter((g) => g.enabled).length);
    await expect(page.locator('[data-css="colors"]')).toContainText('--fl-neutral-300:');
    await expect(page.locator('[data-css="colors"]')).toContainText('--fl-primary-900:');

    // The secondary accent, the Other colours and the gradient are in More colours, folded until opened.
    await page.locator('[data-fold="more"] .fl-brand-fold__head').click();
    const secondary = page.locator('#fl-brand-secondary-on');
    const on = (await secondary.getAttribute('aria-checked')) === 'true';
    await secondary.click();
    await expect(page.locator('[data-scale="secondary"]')).toHaveCount(on ? 0 : 1);
    await expect(page.locator('[data-dirty]')).toBeVisible();
    await secondary.click();
    await expect(page.locator('[data-dirty]')).toHaveCount(0);

    await page.locator('[data-action="add-extra"]').click();
    await expect(page.locator('[data-extra-row]')).toHaveCount(extras + 1);
    await page.locator('[data-extra-row] [data-action="remove-extra"]').last().click();
    await expect(page.locator('[data-extra-row]')).toHaveCount(extras);
    await expect(page.locator('[data-dirty]')).toHaveCount(0);

    await expect(page.locator('#fl-brand-gradient-on')).toBeVisible();
    await expect(page.locator('.fl-brand-audit__item').first()).toBeVisible();
    await page.locator('#fl-brand-tab-typography').click();
    await expect(page.locator('.fl-brand-pv__specimen-row')).toHaveCount((boot.brand.textStyles as unknown[]).length);
    for (const source of await page.locator('[id^="fl-brand-font-"][id$="-source"]').all()) {
      expect(await rows(source)).toHaveLength(3);
    }
    await expect(page.locator('.fl-brand-audit__item').first()).toBeVisible();
    await page.locator('#fl-brand-tab-colors').click();

    await page.locator('#fl-brand-primary-role').fill('Changed in the verifier (not saved)');
    await page.keyboard.press('ControlOrMeta+s');
    await expect.poll(() => posts.length).toBe(1);
    expect(posts[0]!.expectedVersion).toBe(boot.version);
    await expect(page.locator('[data-dirty]'), 'a failed save keeps the page dirty (Q25)').toBeVisible();
    await shot(page, 'brand-dirty');
  });
});
