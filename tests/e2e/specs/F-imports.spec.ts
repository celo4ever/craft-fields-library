import { expect, test, type Page } from '@playwright/test';

// F (P4-CONTRACTS §7.1, docs/figma/ASSEMBLY-LINE.md §7): read-only checks of the CP's two sections, the
// library's presets and the components imported from Figma: the subnav, the presets sidebar without imports, the
// imports table, a Figma file's page, and an imported component's grid, preset editor and create form in their
// Imports context; and the import line's pages: the station chips, the station filter, an item's review page and
// the editor opened on an element. Nothing here saves or writes (F-write-line.spec.ts does, between db.sh snapshot
// and restore).
//
// The site's imports: the eight ilumnia-* packages, from the Figma file aBO6tKTGKPyZFnKAWRG9Vn («Ilumnia
// Duplicate claude code»), six modules and two globals.

const FILE_KEY = 'aBO6tKTGKPyZFnKAWRG9Vn';
const FILE_NAME = 'Ilumnia Duplicate claude code';
const HERO_NAME = 'Ilumnia · Hero';
// fields-library-web's Home file, whose imports, button and link styles the fixture site has from the reference site.
const HOME_FILE_KEY = '8VW2gunA28l3ZGMtMl1Y9X';
const HOME_FILE_NAME = 'Fields Library — Editor style guide';
const GRID = `/admin/fields-library/imports/${FILE_KEY}/ilumnia-hero`;
const HERO_SPLIT = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
const UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';
const shots = process.env.FL_E2E_SHOTS ?? null;

/**
 * @pre none.
 * @post When FL_E2E_SHOTS names a directory, a full-page screenshot <name>.png is written there.
 */
async function shot(page: Page, name: string): Promise<void> {
  if (shots !== null) {
    await page.screenshot({ path: `${shots}/${name}.png`, fullPage: true });
  }
}

/**
 * @pre none.
 * @post Returns the page's console errors and page errors, collected from now on.
 */
function collectErrors(page: Page): string[] {
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(error.message));
  page.on('console', (message) => {
    // A resource that fails to load is no page error, nor a font load Firefox cancels as the page navigates away
    // (NS_BINDING_ABORTED, status 2152398850).
    if (message.type() === 'error' && !/Failed to load resource|status=2152398850/.test(message.text())) {
      errors.push(message.text());
    }
  });
  return errors;
}

/**
 * @pre page is a CP page of the plugin.
 * @post Returns the labels of the plugin's subnav in Craft's global sidebar.
 */
async function subnavLabels(page: Page): Promise<string[]> {
  return (await page.locator('#nav-fields-library-subnav .sidebar-action__label .label').allTextContents()).map((label) => label.trim());
}

/**
 * @pre page is a CP page of the plugin.
 * @post Returns the label of the selected subnav item.
 */
function selectedSubnav(page: Page) {
  return page.locator('#nav-fields-library-subnav .nav-item--sub.sel .sidebar-action__label .label');
}

/**
 * @pre page is a CP page.
 * @post Returns the breadcrumb labels.
 */
async function crumbs(page: Page): Promise<string[]> {
  return (await page.locator('#crumb-list .crumb-link').allTextContents()).map((label) => label.trim());
}

test.describe('the subnav and the presets section', () => {
  test('the subnav has Presets, Templates, Imports, Brand and, for an admin, Settings, and each page selects its own', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto('/admin/fields-library/presets');
    expect(await subnavLabels(page)).toEqual(['Presets', 'Templates', 'Imports', 'Brand', 'Settings']);
    await expect(page.locator('#nav-fields-library-subnav a', { hasText: 'Settings' })).toHaveAttribute('href', /\/admin\/settings\/plugins\/fields-library$/);
    await expect(selectedSubnav(page)).toHaveText('Presets');

    await page.goto('/admin/fields-library/templates');
    await expect(selectedSubnav(page)).toHaveText('Templates');

    await page.goto('/admin/fields-library/imports');
    await expect(selectedSubnav(page)).toHaveText('Imports');

    await page.goto('/admin/fields-library/brand');
    await expect(selectedSubnav(page)).toHaveText('Brand');
    expect(errors).toEqual([]);
  });

  test('the presets sidebar lists the library by category, then Custom, then Imported, and the index Imported a group per Figma file, with no Brand heading', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto('/admin/fields-library/presets');
    const sidebar = page.locator('#sidebar nav[aria-label="Presets"]');
    await expect(sidebar).toBeVisible();
    await expect(sidebar.locator('li.heading .type-heading-small')).toHaveText(['Modules', 'Sections', 'Globals', 'Styles', 'Custom', 'Imported']);
    await expect(sidebar.locator('[data-fl-component="hero"]')).toBeVisible();
    await expect(sidebar.locator('[data-fl-component="key-figures"]')).toHaveAttribute('href', /\/fields-library\/presets\/key-figures$/);
    await expect(sidebar.locator('[data-fl-component="ilumnia-hero"]')).toHaveAttribute('href', new RegExp(`/fields-library/imports/${FILE_KEY}/ilumnia-hero$`));
    await expect(sidebar.locator('[data-fl-component="home-pricing"]')).toContainText('Detached');

    const index = page.locator('[data-fl-index]');
    await expect(index.locator('[data-category]:not([data-category^="imported:"])')).toHaveCount(5);
    // Ilumnia's, Area's and the Home's files, each «Imported · <file name>».
    await expect(index.locator('[data-category^="imported:"]')).toHaveCount(3);
    await expect(index.locator(`[data-category="imported:${FILE_KEY}"] h3`)).toContainText(`Imported · ${FILE_NAME}`);
    await expect(index.locator('[data-category="modules"] [data-component^="ilumnia-"]')).toHaveCount(0);
    await expect(index.locator('[data-category="custom"] [data-component="key-figures"]')).toBeVisible();
    await expect(index.locator(`[data-category="imported:${FILE_KEY}"] [data-component="ilumnia-hero"]`)).toBeVisible();
    await expect(index.locator(`[data-category="imported:${HOME_FILE_KEY}"] [data-component="home-pricing"] [data-fl-mark="detached"]`)).toHaveText('Detached');
    await shot(page, 'presets-library');
    expect(errors).toEqual([]);
  });

  test('a Figma file\'s button and link styles show apart: under Styles on its page, and under «Imported · <file>» in their grid', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto(`/admin/fields-library/imports/${HOME_FILE_KEY}`);
    const styles = page.locator('[data-fl-styles]');
    await expect(styles.locator('h3')).toHaveText('Styles');
    await expect(styles.locator('[data-fl-style] [data-link="editor"]')).toHaveText(['Button · Filled', 'Button · Outline', 'Text link · Primary', 'Text link · Explore', 'Text link · Subtle', 'Text link · OnDark', 'Text link · Nav']);

    await page.goto('/admin/fields-library/presets/button-style');
    const imported = page.locator(`[data-fl-grid] [data-group="imported:${HOME_FILE_KEY}"]`);
    await expect(imported.locator(':scope > h3')).toHaveText(`Imported · ${HOME_FILE_NAME}`);
    await expect(imported.locator('[data-uid]')).toHaveCount(2);
    await expect(page.locator('[data-fl-grid] [data-group=""] [data-preset="primary"]')).toBeVisible();
    expect(errors).toEqual([]);
  });
});

test.describe('the imports section', () => {
  test('All imports lists the Figma file with its eight components, and its row links to the file page', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto('/admin/fields-library/imports');
    const sidebar = page.locator('#sidebar nav[aria-label="Imports"]');
    await expect(sidebar.locator('a.sel[aria-current="page"]')).toContainText('All imports');
    const fileItem = sidebar.locator(`[data-fl-import="${FILE_KEY}"]`);
    await expect(fileItem.locator('.label')).toHaveText(FILE_NAME);
    await expect(fileItem.locator('.fl-nav-count')).toHaveText('8');

    const row = page.locator(`table[data-fl-imports-table] tbody tr[data-import="${FILE_KEY}"]`);
    await expect(row.locator('th a')).toHaveText(FILE_NAME);
    await expect(row.locator('.fl-pl-imports__total')).toHaveText('8');
    await expect(row.locator('[data-fl-counts]')).toHaveText('6 modules · 2 globals');
    await expect(row.locator('[data-link="figma-file"]')).toHaveAttribute('href', `https://www.figma.com/design/${FILE_KEY}`);
    await expect(row.locator('[data-link="figma-file"]')).toHaveAttribute('target', '_blank');
    await shot(page, 'imports-index');

    await row.locator('th a').click();
    await expect(page).toHaveURL(new RegExp(`/admin/fields-library/imports/${FILE_KEY}$`));
    await expect(page.locator('[data-fl-import-page] h2')).toHaveText(FILE_NAME);
    expect(errors).toEqual([]);
  });

  test('the file page shows six modules and two globals as rows, each with its Figma node and its default preset\'s editor', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto(`/admin/fields-library/imports/${FILE_KEY}`);
    await expect(page.locator('#page-heading')).toHaveText(FILE_NAME);
    await expect(selectedSubnav(page)).toHaveText('Imports');
    expect(await crumbs(page)).toEqual(['Fields Library', 'Imports']);
    await expect(page.locator(`#sidebar [data-fl-import="${FILE_KEY}"]`)).toHaveAttribute('aria-current', 'page');

    const view = page.locator('[data-fl-import-page]');
    await expect(view.locator('[data-fl-import-meta]')).toContainText('8 components · changed in Figma');
    await expect(view.locator('[data-category="modules"] [data-component]')).toHaveCount(6);
    await expect(view.locator('[data-category="globals"] [data-component]')).toHaveCount(2);
    await expect(view.locator('[data-component="ilumnia-hero"] [data-link="figma-node"]')).toHaveAttribute('href', `https://www.figma.com/design/${FILE_KEY}?node-id=251-917`);
    await expect(view.locator('[data-component="ilumnia-hero"] h4 a')).toHaveAttribute('href', new RegExp(`/admin/fields-library/imports/${FILE_KEY}/ilumnia-hero/[0-9a-f-]{36}$`));
    await shot(page, 'import-file');
    expect(errors).toEqual([]);
  });

  test('a row\'s preset count opens the component\'s grid in the Imports context', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto(`/admin/fields-library/imports/${FILE_KEY}`);
    await page.locator('[data-component="ilumnia-hero"] [data-link="presets"]').click();
    await expect(page).toHaveURL(new RegExp(`/admin/fields-library/imports/${FILE_KEY}/ilumnia-hero$`));

    expect(await crumbs(page)).toEqual(['Fields Library', 'Imports', FILE_NAME]);
    await expect(selectedSubnav(page)).toHaveText('Imports');
    const fileItem = page.locator(`#sidebar nav[aria-label="Imports"] [data-fl-import="${FILE_KEY}"]`);
    await expect(fileItem).toHaveClass(/\bsel\b/);
    await expect(fileItem).toHaveAttribute('aria-current', 'true');
    await expect(page.locator('[data-fl-import-source]')).toContainText(`Imported from ${FILE_NAME}`);
    await expect(page.locator('[data-fl-import-source] [data-link="figma-node"]')).toHaveAttribute('href', `https://www.figma.com/design/${FILE_KEY}?node-id=251-917`);
    await expect(page.locator('[data-fl-grid] [data-preset]').first()).toBeVisible();
    await shot(page, 'import-grid');
    expect(errors).toEqual([]);
  });

  test('an imported component\'s presets URL leads to its grid under its file, and an unknown file is a 404', async ({ page }) => {
    await page.goto('/admin/fields-library/presets/ilumnia-hero?review=open');
    await expect(page).toHaveURL(new RegExp(`/admin/fields-library/imports/${FILE_KEY}/ilumnia-hero\\?review=open$`));
    await expect(page.locator('[data-field="review-filter"] [data-select-trigger]')).toHaveAttribute('data-selected', 'open');

    const missing = await page.request.get('/admin/fields-library/imports/NoSuchFile0');
    expect(missing.status()).toBe(404);
    const elsewhere = await page.request.get(`/admin/fields-library/imports/${FILE_KEY}/hero`);
    expect(elsewhere.status()).toBe(404);
  });
});

test.describe('an imported component\'s presets', () => {
  /**
   * @pre page is logged in.
   * @post Returns the uid of the first preset of the imported hero's grid, read from its card's link.
   */
  async function firstHeroPreset(page: Page): Promise<string> {
    await page.goto(GRID);
    const href = (await page.locator('[data-fl-grid] [data-preset] h3 a').first().getAttribute('href')) ?? '';
    return href.split('/').pop() ?? '';
  }

  test('a preset opens from its grid in the Imports context, and its back link returns to the grid', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto(GRID);
    const link = page.locator('[data-fl-grid] [data-preset] h3 a').first();
    await expect(link).toHaveAttribute('href', new RegExp(`${GRID}/${UUID}$`));
    await link.click();
    await expect(page).toHaveURL(new RegExp(`${GRID}/${UUID}$`));
    await expect(page.locator('[data-action="save"]')).toBeVisible();

    expect(await crumbs(page)).toEqual(['Fields Library', 'Imports', FILE_NAME, HERO_NAME]);
    await expect(page.locator('#crumb-list .crumb-link').last()).toHaveAttribute('href', new RegExp(`${GRID}$`));
    await expect(selectedSubnav(page)).toHaveText('Imports');
    const back = page.locator('.fl-ed-header__back');
    await expect(back).toHaveAttribute('href', new RegExp(`${GRID}$`));
    await shot(page, 'import-editor');

    await back.click();
    await expect(page).toHaveURL(new RegExp(`${GRID}$`));
    expect(await crumbs(page)).toEqual(['Fields Library', 'Imports', FILE_NAME]);
    expect(errors).toEqual([]);
  });

  test('the create form of an imported component is in the Imports context, and its Cancel returns to the grid', async ({ page }) => {
    await page.goto(`${GRID}/new`);
    expect(await crumbs(page)).toEqual(['Fields Library', 'Imports', FILE_NAME, HERO_NAME]);
    await expect(selectedSubnav(page)).toHaveText('Imports');
    await expect(page.locator('form[data-fl-preset-new]')).toHaveAttribute('action', new RegExp(`${GRID}/new$`));
    await expect(page.locator('form[data-fl-preset-new] a.btn')).toHaveAttribute('href', new RegExp(`${GRID}$`));
    await shot(page, 'import-new');
  });

  test('the presets URLs of an imported preset redirect under its file with the query kept; a library one stays', async ({ page }) => {
    const uid = await firstHeroPreset(page);
    expect(uid).toMatch(new RegExp(`^${UUID}$`));

    await page.goto(`/admin/fields-library/presets/ilumnia-hero/${uid}?from=e2e`);
    await expect(page).toHaveURL(new RegExp(`${GRID}/${uid}\\?from=e2e$`));
    await page.goto('/admin/fields-library/presets/ilumnia-hero/new?variant=default');
    await expect(page).toHaveURL(new RegExp(`${GRID}/new\\?variant=default$`));

    expect((await page.request.get(`/admin/fields-library/imports/OtherFile0/ilumnia-hero/${uid}`)).status()).toBe(404);
    expect((await page.request.get(`/admin/fields-library/imports/${FILE_KEY}/hero/${HERO_SPLIT}`)).status()).toBe(404);
    expect((await page.request.get(`/admin/fields-library/imports/${FILE_KEY}/hero/new`)).status()).toBe(404);

    await page.goto(`/admin/fields-library/presets/hero/${HERO_SPLIT}`);
    await expect(page).toHaveURL(new RegExp(`/admin/fields-library/presets/hero/${HERO_SPLIT}$`));
    expect(await crumbs(page)).toEqual(['Fields Library', 'Hero']);
    await expect(page.locator('.fl-ed-header__back')).toHaveAttribute('href', /\/admin\/fields-library\/presets\/hero$/);
  });
});

const STATIONS = ['In design', 'Ready to import', 'To check', 'Review', 'Ok'];
const SERVICES = '2087:4348';
const REVIEW = `/admin/fields-library/imports/${FILE_KEY}/ilumnia-services/review`;

test.describe('the import line', () => {
  test('the imports table shows the file\'s items by station as chips, each with its count and label, and «Check Figma»', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto('/admin/fields-library/imports');
    const row = page.locator(`table[data-fl-imports-table] tbody tr[data-import="${FILE_KEY}"]`);
    await expect(page.locator('table[data-fl-imports-table] thead th')).toHaveText(['File', 'Components', 'Stations', 'Changed in Figma', 'Figma']);
    const chips = row.locator('[data-fl-station-counts] [data-station]');
    await expect(chips.first()).toBeVisible();
    const texts = (await chips.allTextContents()).map((chip) => chip.replace(/\s+/g, ' ').trim());
    const counts = texts.map((chip) => {
      const [, count, label] = chip.match(/^(\d+) (.+)$/) ?? [];
      expect(STATIONS).toContain(label);
      return Number(count);
    });
    expect(counts.reduce((sum, count) => sum + count, 0)).toBeGreaterThanOrEqual(8);
    await expect(row.locator('[data-action="sync"]')).toHaveText(/Check Figma/);
    await expect(row.locator('[data-action="sync"]')).toHaveAccessibleName(`Check Figma: ${FILE_NAME}`);
    await shot(page, 'line-imports');
    expect(errors).toEqual([]);
  });

  test('a file\'s page filters its items by station with a radio group, kept in the URL', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto(`/admin/fields-library/imports/${FILE_KEY}`);
    const filter = page.locator('fieldset[data-fl-station-filter]');
    await expect(filter.locator('legend')).toHaveText('Station');
    await expect(filter.getByRole('radio')).toHaveCount(6);
    await expect(filter.getByRole('radio', { name: /^All/ })).toBeChecked();
    const items = page.locator('[data-fl-import-page] [data-component], [data-fl-import-page] [data-fl-unimported]');
    const all = Number((await filter.locator('[data-filter="all"] .fl-ln-filter__count').textContent()) ?? '0');
    await expect(items).toHaveCount(all);

    await page.locator('[data-component="ilumnia-services"] [data-link="review"]').waitFor();
    const station = (await page.locator('[data-component="ilumnia-services"] [data-station]').getAttribute('data-station')) ?? '';
    const count = Number((await filter.locator(`[data-filter="${station}"] .fl-ln-filter__count`).textContent()) ?? '0');
    await filter.locator(`input[data-station="${station}"]`).check();
    await expect(page).toHaveURL(new RegExp(`/admin/fields-library/imports/${FILE_KEY}\\?station=${station}$`));
    await expect(items).toHaveCount(count);
    await expect(page.locator('[data-fl-import-page] [data-component] [data-station]').first()).toHaveAttribute('data-station', station);
    await shot(page, 'line-file-filtered');

    await page.reload();
    await expect(filter.locator(`input[data-station="${station}"]`)).toBeChecked();
    await filter.locator('input[data-station="all"]').check();
    await expect(page).toHaveURL(new RegExp(`/admin/fields-library/imports/${FILE_KEY}$`));
    expect(errors).toEqual([]);
  });

  test('the review page of ilumnia-services shows its station, its Figma link, its actions and its history', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto(`/admin/fields-library/imports/${FILE_KEY}/ilumnia-services`);
    // An import with a preset reviews in its default preset's editor, on the panel's Review tab; the page is the full review.
    await expect(page.locator('[data-fl-line-station] [data-link="review"]')).toHaveAttribute('href', new RegExp(`/imports/${FILE_KEY}/ilumnia-services/[0-9a-f-]{36}\\?panel=review$`));
    await page.goto(REVIEW);
    await expect(selectedSubnav(page)).toHaveText('Imports');
    expect(await crumbs(page)).toEqual(['Fields Library', 'Imports', FILE_NAME, 'Ilumnia · Services']);
    await expect(page.locator('#page-heading')).toHaveText('Import review: Ilumnia · Services');

    const review = page.locator('[data-fl-review]');
    await expect(review.locator('header [data-station]')).toBeVisible();
    await expect(review.locator('header [data-link="figma-node"]')).toHaveAttribute('href', `https://www.figma.com/design/${FILE_KEY}?node-id=2087-4348`);
    await expect(review.locator('[data-action="needs-changes"]')).toBeEnabled();
    await expect(review.locator('[data-action="copy-report"]')).toBeVisible();
    await expect(review.locator('[data-fl-history] li').first()).toBeVisible();
    // The history reads each event's data back from the DB's JSON column: a check says what it found.
    await expect(review.locator('[data-fl-history] li[data-event="checked"]').first()).toHaveText(/Checked: \d+ added, \d+ found again, \d+ reopened, \d+ resolved\./);
    await expect(review.locator('[data-fl-history]')).not.toContainText('undefined');
    await shot(page, 'line-review');
    expect(errors).toEqual([]);
  });

  test('the review URL of an imported node leads to its component\'s, and an unknown one is a 404; the API answers the item', async ({ page }) => {
    await page.goto(`/admin/fields-library/imports/${FILE_KEY}/2087-4348/review`);
    await expect(page).toHaveURL(new RegExp(`${REVIEW}$`));
    expect((await page.request.get(`/admin/fields-library/imports/${FILE_KEY}/9-9/review`)).status()).toBe(404);
    expect((await page.request.get(`/admin/fields-library/imports/${FILE_KEY}/hero/review`)).status()).toBe(404);

    const item = await page.request.get(`/admin/fields-library/api/line/items/${FILE_KEY}/2087-4348`, { headers: { Accept: 'application/json' } });
    expect(item.status()).toBe(200);
    const body = (await item.json()) as { ok: boolean; data: { ref: { nodeId: string; handle: string }; channels: Array<{ key: string }> } };
    expect(body.ok).toBe(true);
    expect(body.data.ref).toMatchObject({ nodeId: SERVICES, handle: 'ilumnia-services' });
    expect(body.data.channels.map((channel) => channel.key)).toContain('report');
    expect((await page.request.get(`/admin/fields-library/api/line/files/${FILE_KEY}`, { headers: { Accept: 'application/json' } })).status()).toBe(200);
  });
});
