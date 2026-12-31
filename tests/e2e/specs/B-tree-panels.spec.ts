import { expect, type Page, test } from '../test';
import { pick } from '../select-menu';

// Read-only checks of the tree and the settings panel (agent B, P4-CONTRACTS §6.1) in the live CP editor.
// Edits stay in the page's store: nothing is saved.
const EDITOR = '/admin/fields-library/presets';
const HERO_SPLIT = `${EDITOR}/hero/de2cb205-d3a0-4dca-8ebd-d0872887cdf7`;
const CTA_TEXT_LEFT = `${EDITOR}/cta/881b8300-c45e-43a8-b129-39b0cb18ee9f`;
const NAV_END = `${EDITOR}/nav/3b77c581-d2b8-47ab-a3a3-d0e83725a17d`;

/**
 * @pre none.
 * @post The editor page at url is open and its tree is drawn; page errors are collected into errors.
 */
async function open(page: Page, url: string, errors: string[]): Promise<void> {
  page.on('pageerror', (error) => errors.push(error.message));
  await page.goto(url);
  await expect(page.locator('[data-fl-editor]')).toBeVisible();
  await expect(page.locator('#fl-ed-tree [role="tree"]')).toBeVisible();
  const advanced = page.locator('#fl-ed-panel [data-fl-panel-depth] [data-depth="advanced"]');
  await advanced.click();
  await expect(advanced).toHaveAttribute('aria-pressed', 'true');
}

/**
 * @pre the editor page is open.
 * @post Returns the tree row of node id.
 */
function row(page: Page, id: string) {
  return page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${id}"]`);
}

/**
 * @pre the editor page is open.
 * @post Panel section id is expanded.
 */
async function expand(page: Page, id: string): Promise<void> {
  const head = page.locator(`#fl-ed-panel button[aria-controls="fl-panel-section-${id}"]`);
  if ((await head.getAttribute('aria-expanded')) !== 'true') {
    await head.click();
  }
}

test.describe('tree and panels (read-only)', () => {
  let errors: string[] = [];

  test.beforeEach(() => {
    errors = [];
  });

  test.afterEach(() => {
    expect(errors).toEqual([]);
  });

  test('the tree is an ARIA tree with keyboard moves, selection and breadcrumb (E9–E17, Q33)', async ({ page }) => {
    await open(page, HERO_SPLIT, errors);
    // The section's background video, its image's video and animation and their pause controls are elements too (P15).
    await expect(page.locator('#fl-ed-tree [role="treeitem"]')).toHaveCount(24);
    await expect(row(page, 'button')).toHaveAttribute('aria-level', '5');
    await expect(row(page, 'button').locator('[data-fl-dot]')).toHaveCount(1);
    await expect(page.locator('#fl-ed-panel [data-fl-empty="selection"]')).toBeVisible();

    await row(page, 'section').focus();
    await page.keyboard.press('ArrowDown');
    await expect(row(page, 'bgVideo')).toBeFocused();
    await row(page, 'content').focus();
    await page.keyboard.press('Enter');
    await expect(row(page, 'content')).toHaveAttribute('aria-selected', 'true');
    await expect(page.locator('[data-fl-breadcrumb] .fl-tree__crumb-btn')).toHaveText(['Section', 'Container']);
    await expect(page.locator('#fl-ed-panel .fl-panel__title')).toContainText('Container');

    await page.keyboard.press('ArrowLeft');
    await expect(row(page, 'content')).toHaveAttribute('aria-expanded', 'false');
    await expect(page.locator('#fl-ed-tree [role="treeitem"]')).toHaveCount(6);
    await page.keyboard.press('ArrowRight');
    await expect(page.locator('#fl-ed-tree [role="treeitem"]')).toHaveCount(24);
  });

  test('the tree filters nav nodes per viewport with the breakpoint tab, keeping the end CTA (Q8, P2 §10.6)', async ({ page }) => {
    await open(page, NAV_END, errors);
    await expect(page.locator('.fl-bps__tab[data-bp="base"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(row(page, 'cta')).toHaveAttribute('aria-level', '3');
    await expect(row(page, 'links')).toHaveCount(0);
    await expect(row(page, 'mobileMenu')).toHaveCount(1);

    await page.locator('.fl-bps__tab[data-bp="lg"]').click();
    await expect(row(page, 'links')).toHaveCount(1);
    await expect(row(page, 'mobileMenu')).toHaveCount(0);
    // At lg the CTA sits in its wrappers, elements of their own (P15).
    await expect(row(page, 'cta')).toHaveAttribute('aria-level', '5');
  });

  test('hidden nodes are dimmed; the panel selects the hidden ancestor and shows it at the breakpoint (E13, P8)', async ({ page }) => {
    await open(page, CTA_TEXT_LEFT, errors);
    await expect(row(page, 'image')).toHaveClass(/is-hidden/);
    await expect(row(page, 'imageCol').locator('[data-action="visibility"]')).toHaveClass(/is-off/);
    await row(page, 'image').click();
    const notice = page.locator('#fl-ed-panel [data-fl-hidden]');
    await expect(notice).toContainText('Image column');
    await notice.locator('[data-action="select-hidden"]').click();
    await expect(row(page, 'imageCol')).toHaveAttribute('aria-selected', 'true');
    await expect(notice).toContainText('hidden on mobile');
    await notice.locator('[data-action="show-here"]').click();
    await expect(row(page, 'image')).not.toHaveClass(/is-hidden/);
    await expect(notice).toHaveCount(0);
    await expect(page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-node="imageCol"]')).toHaveCount(1);
  });

  test('a row eye hides its node at the previewed breakpoint only, like a Figma layer (P8)', async ({ page }) => {
    await open(page, HERO_SPLIT, errors);
    const subtitle = row(page, 'heading.subtitle');
    const inFrame = page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-node="heading.subtitle"]');
    await subtitle.hover();
    await subtitle.locator('[data-action="visibility"]').click();
    await expect(subtitle).toHaveClass(/is-hidden/);
    await expect(subtitle).toHaveAttribute('aria-selected', 'false');
    await expect(inFrame).toHaveClass(/(^| )max-sm:hidden!( |$)/);
    await expect(inFrame).toBeHidden();
    await page.locator('.fl-bps__tab[data-bp="lg"]').click();
    await expect(subtitle).not.toHaveClass(/is-hidden/);
    await expect(inFrame).toBeVisible();
    await subtitle.hover();
    await subtitle.locator('[data-action="visibility"]').click();
    await expect(subtitle).toHaveClass(/is-hidden/);
    await expect(inFrame).toHaveClass(/(^| )lg:max-xl:hidden!( |$)/);
    await expect(inFrame).toBeHidden();
  });

  test('sections, overrides, the hover switcher and preset toggles (E18–E22, E42, E50, N9)', async ({ page }) => {
    await open(page, HERO_SPLIT, errors);
    await row(page, 'heading.title').click();
    const typography = page.locator('#fl-ed-panel button[aria-controls="fl-panel-section-typography"]');
    await expect(typography).toHaveAttribute('aria-expanded', 'false');
    // Text style, weight, colour and balance: the line height is the Brand text style's (plugin schema 2.13.0).
    await expect(typography.locator('.fl-psec__badge')).toContainText('4');
    await expand(page, 'typography');
    await expect(page.locator('#fl-panel-section-typography [data-group="textStyle"]').first()).toBeVisible();

    await expect(page.locator('#fl-ed-panel [data-section="transition"]')).toHaveCount(0);
    await page.locator('#fl-ed-panel .fl-panel__state[data-state="hover"]').click();
    await expect(page.locator('#fl-ed-panel [data-fl-state-note]')).toBeVisible();
    await expect(page.locator('#fl-panel-section-typography .fl-grow[data-group="textColor"]')).toBeVisible();
    await expect(page.locator('#fl-panel-section-typography .fl-grow[data-group="textStyle"]')).toHaveCount(0);
    await expect(page.locator('#fl-ed-panel [data-section="hover-effect"]')).toBeVisible();
    await expect(page.locator('#fl-ed-panel [data-section="transition"]')).toBeVisible();
    await expect(page.locator('#fl-ed-panel [data-chips]')).toHaveCount(0);
    await page.locator('#fl-ed-panel .fl-panel__state[data-state="base"]').click();
    await expect(page.locator('#fl-ed-panel [data-section="transition"]')).toHaveCount(0);

    await expand(page, 'visibility');
    await expect(page.locator('#fl-panel-section-visibility [role="switch"]'), 'no preset-wide switch on the title').toHaveCount(0);
    await expect(page.locator('#fl-panel-section-visibility .fl-vis__chip')).toHaveCount(5);
    await expect(page.locator('#fl-ed-panel')).not.toContainText('Whole preset');

    await row(page, 'button').click();
    await expect(page.locator('#fl-ed-panel [data-fl-style-note]')).toBeVisible();
    await expect(page.locator('#fl-ed-panel .fl-grow[data-group="buttonVariant"]')).toHaveCount(0);
  });

  test('the Advanced box suggests classes and flags conflicts (E44–E47, N15)', async ({ page }) => {
    await open(page, HERO_SPLIT, errors);
    await row(page, 'content').click();
    await expand(page, 'advanced');
    const box = page.locator('#fl-panel-section-advanced textarea');
    // The container's centred text below lg is its Text align value since 2.19.0, no free class (P15).
    await expect(box).toHaveValue('');
    await box.click();
    await box.press('End');
    await box.pressSequentially(' md:text-cen');
    const list = page.locator('#fl-panel-section-advanced [role="listbox"]');
    await expect(list).toBeVisible();
    await expect(list.locator('[role="option"]', { hasText: 'md:text-center' })).toHaveCount(1);
    await box.press('Escape');
    await expect(list).toBeHidden();
    await box.pressSequentially('ter flex');
    await box.blur();
    await expect(page.locator('#fl-panel-section-advanced [data-fl-conflicts] code')).toHaveText(['flex']);
  });
  test('a text takes another HTML tag in the preview, with the same classes (P12)', async ({ page }) => {
    await open(page, HERO_SPLIT, errors);
    const title = page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-node="heading.title"]');
    await expect(title).toHaveJSProperty('tagName', 'H1');
    const classes = await title.getAttribute('class');
    await row(page, 'heading.title').click();
    await expand(page, 'tag');
    await pick(page.locator('#fl-ed-panel [data-fl-tag-choice]'), 'h2');
    await expect(title).toHaveJSProperty('tagName', 'H2');
    expect(await title.getAttribute('class')).toBe(classes);
    await expect(page.locator('#fl-ed-panel [data-fl-node-tag]')).toHaveText('h2');
    await row(page, 'heading.description').click();
    await expect(page.locator('#fl-ed-panel [data-section="tag"]'), 'a rich text keeps its div').toHaveCount(0);
    expect(errors).toEqual([]);
  });

  test('the search box narrows the panel to the properties its words find, and Escape gives it back (roadmap #245)', async ({ page }) => {
    await open(page, HERO_SPLIT, errors);
    await row(page, 'heading.title').click();
    const panel = page.locator('#fl-ed-panel');
    await expand(page, 'typography');
    const before = await panel.locator('[data-section]').evaluateAll((sections) => sections.map((section) => section.getAttribute('data-section')));
    const box = panel.locator('[data-fl-panel-search] input');
    await box.fill('colour');
    await expect(panel.locator('[data-section="tag"]')).toHaveCount(0);
    await expect(panel.locator('[data-section="typography"] .fl-grow[data-group="textColor"]')).toBeVisible();
    const heads = panel.locator('.fl-psec__head');
    expect(await heads.count()).toBeGreaterThan(0);
    for (const expanded of await heads.evaluateAll((items) => items.map((item) => item.getAttribute('aria-expanded')))) {
      expect(expanded).toBe('true');
    }
    const groups = await panel.locator('.fl-grow[data-group]').evaluateAll((rows) => rows.map((item) => item.getAttribute('data-group') ?? ''));
    expect(groups.length).toBeGreaterThan(0);
    expect(groups.filter((group) => !/color/i.test(group))).toEqual([]);

    await box.fill('zebra');
    await expect(panel.locator('[data-fl-empty="search"]')).toHaveText('No property matches “zebra”.');

    await box.press('Escape');
    await expect(box).toHaveValue('');
    await expect.poll(() => panel.locator('[data-section]').evaluateAll((sections) => sections.map((section) => section.getAttribute('data-section')))).toEqual(before);
    await expect(panel.locator('button[aria-controls="fl-panel-section-typography"]')).toHaveAttribute('aria-expanded', 'true');
  });
});
