import { expect, test, type ConsoleMessage, type Page } from '@playwright/test';
import { expectTiming } from '../timing';

// Verifier P4, the per-component editor write spec of P4-CONTRACTS §9. WRITES presets (Project Config and
// the DB): the orchestrator runs it around a DB snapshot (tests/e2e/scripts/db.sh snapshot | restore).
//
// For one preset of every variant of every component (35 variants in the manifests), serially:
//   open the editor → change one style (patched in the frame at once, kept by the server render) →
//   hide the edited node on tablet only from its Visible on chips (P8: the range class) → undo and redo
//   (keyboard and header buttons) → switch breakpoint tabs (the frame takes each breakpoint's width) →
//   save (button or Cmd/Ctrl+S, alternating) → reload (no "Leave site?" dialog, Q7) → check the change
//   persisted (API and frame) → restore the original name, handle, isDefault and settings through the API
//   with the preset's version, and check the stored settings equal the original ones.
// The restore also runs from afterEach when a step fails, so a failed run leaves every preset as it was.
// The last test covers read-only mode as far as the UI allows without changing config: the boot data's
// canEdit is rewritten to false in the browser, and no write request may leave the page.

test.describe.configure({ mode: 'serial' });

const API = '/admin/fields-library/api';

const VARIANTS: ReadonlyArray<readonly [component: string, variant: string]> = [
  ['brands', 'scroll'],
  ['brands', 'row'],
  ['brands', 'grid'],
  ['button-style', 'default'],
  ['carousel', 'default'],
  ['columns', 'default'],
  ['content', 'standard'],
  ['cta', 'default'],
  ['entries', 'cards'],
  ['entries', 'portfolio'],
  ['entries', 'featured'],
  ['faqs', 'columns'],
  ['faqs', 'two-columns'],
  ['feature', 'grid'],
  ['feature', 'list'],
  ['feature', 'split'],
  ['footer', 'default'],
  ['footer', 'form'],
  ['form', 'default'],
  ['hero', 'default'],
  ['hero-carousel', 'default'],
  ['link-style', 'default'],
  ['nav', 'start'],
  ['nav', 'center'],
  ['nav', 'end'],
  ['section', 'default'],
  ['tabs', 'default'],
  ['testimonials', 'grid'],
  ['testimonials', 'scroll'],
  ['testimonials', 'vertical'],
  ['testimonials-card', 'dark'],
  ['testimonials-card', 'light'],
  ['testimonials-card', 'gradient'],
];

interface StoredPreset {
  uid: string;
  component: string;
  variant: string;
  handle: string;
  name: string;
  isDefault: boolean;
  sortOrder: number;
  version: string | null;
  settings: { nodes: Record<string, { style?: Record<string, string | Record<string, string>> }>; toggles: Record<string, boolean> } & Record<string, unknown>;
}

interface Edit {
  nodeId: string;
  group: string;
  value: string;
  section: string;
  tokens: string[];
}

/**
 * @pre none.
 * @post Returns value as JSON with object keys sorted at every level (a canonical comparison form).
 */
function canonical(value: unknown): string {
  const sort = (v: unknown): unknown =>
    Array.isArray(v) ? v.map(sort) : v !== null && typeof v === 'object' ? Object.fromEntries(Object.keys(v as object).sort().map((k) => [k, sort((v as Record<string, unknown>)[k])])) : v;
  return JSON.stringify(sort(value));
}

/**
 * @pre page is logged in.
 * @post Returns the stored preset uid (with its version).
 */
async function getPreset(page: Page, uid: string): Promise<StoredPreset> {
  const response = await page.request.get(`${API}/presets?uid=${uid}`, { headers: { Accept: 'application/json' } });
  expect(response.status()).toBe(200);
  const body = (await response.json()) as { data: StoredPreset[] };
  expect(body.data.length).toBe(1);
  return body.data[0]!;
}

/**
 * @pre page is logged in.
 * @post Returns a non-default preset of component's variant (the default one when it is the only one).
 */
async function pickPreset(page: Page, component: string, variant: string): Promise<StoredPreset> {
  const response = await page.request.get(`${API}/presets?component=${component}`, { headers: { Accept: 'application/json' } });
  const list = ((await response.json()) as { data: StoredPreset[] }).data
    .filter((preset) => preset.variant === variant)
    .sort((a, b) => Number(a.isDefault) - Number(b.isDefault) || a.sortOrder - b.sortOrder);
  expect(list.length, `${component}/${variant} has a preset`).toBeGreaterThan(0);
  return list[0]!;
}

/**
 * @pre page shows a CP page (window.Craft is defined).
 * @post original's name, handle, isDefault and settings are stored again for its uid (POST api/presets/<uid>
 *       with the current version) and the stored settings equal original's.
 */
async function restore(page: Page, original: StoredPreset): Promise<void> {
  if (!page.url().includes('/admin/')) {
    await page.goto('/admin/fields-library/presets');
  }
  const current = await getPreset(page, original.uid);
  if (canonical(current.settings) === canonical(original.settings) && current.name === original.name && current.handle === original.handle && current.isDefault === original.isDefault) {
    return;
  }
  const result = await page.evaluate(
    async ({ url, body }) => {
      const token = (window as unknown as { Craft: { csrfTokenValue: string } }).Craft.csrfTokenValue;
      const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': token }, body: JSON.stringify(body) });
      return { status: r.status, text: await r.text() };
    },
    {
      url: `${API}/presets/${original.uid}`,
      body: { name: original.name, handle: original.handle, isDefault: original.isDefault, settings: original.settings, expectedVersion: current.version },
    },
  );
  expect(result.status, result.text).toBe(200);
  const after = await getPreset(page, original.uid);
  expect(canonical(after.settings)).toBe(canonical(original.settings));
  expect([after.name, after.handle, after.isDefault]).toEqual([original.name, original.handle, original.isDefault]);
}

/**
 * @pre none.
 * @post Returns the console errors, page errors and reconcile warnings of the page and its frames.
 */
function watch(page: Page): string[] {
  const problems: string[] = [];
  page.on('console', (message: ConsoleMessage) => {
    if ((message.type() === 'error' && !/Failed to load resource/.test(message.text())) || message.text().includes('Preview reconcile')) {
      problems.push(`${message.type()}: ${message.text()}`);
    }
  });
  page.on('pageerror', (error) => problems.push(`pageerror: ${error.message}`));
  return problems;
}

/**
 * @pre the editor page is open and its frame ready.
 * @post Returns the class-token lists of the top-level elements of nodeId in the frame.
 */
async function nodeClasses(page: Page, nodeId: string): Promise<string[][]> {
  return page.evaluate((id) => {
    const doc = (document.querySelector('iframe[data-fl-frame]') as HTMLIFrameElement).contentDocument!;
    const top = (el: Element): boolean => {
      const root = el.closest('[data-fl-component]');
      return root === null || root.parentElement?.closest('[data-fl-component]') == null;
    };
    return [...doc.querySelectorAll(`[data-fl-node="${id}"]`)].filter(top).map((el) => (el.getAttribute('class') ?? '').split(/\s+/).filter(Boolean));
  }, nodeId);
}

/**
 * @pre the editor page is open and its frame ready.
 * @post Returns the style edits the panel offers on rendered, non-server nodes (button values not set at
 *       base whose tokens the element does not all hold yet), in node order.
 */
async function candidateEdits(page: Page): Promise<Edit[]> {
  return page.evaluate(() => {
    type Node = { id: string; profile: string; styleRef: string[] | null; allowedGroups: string[]; children: Node[] };
    const boot = JSON.parse(document.querySelector('#fl-editor')!.getAttribute('data-boot')!);
    const reg = boot.registry;
    const display = reg.display ?? boot.display ?? { groups: {}, sectionOverrides: [] };
    const manifest = boot.manifest;
    const settings = boot.preset.settings;
    const flat: Node[] = [];
    const walk = (nodes: Node[]): void => nodes.forEach((n) => (flat.push(n), walk(n.children ?? [])));
    walk(manifest.variants[boot.preset.variant].nodes);
    const serverNodes: string[] = manifest.editor?.serverNodes ?? [];
    const doc = (document.querySelector('iframe[data-fl-frame]') as HTMLIFrameElement).contentDocument!;
    const top = (el: Element): boolean => {
      const root = el.closest('[data-fl-component]');
      return root === null || root.parentElement?.closest('[data-fl-component]') == null;
    };
    const widgets = ['segmented', 'pills', 'alignButtons', 'textSizeList', 'focalGrid'];
    const out: Array<{ nodeId: string; group: string; value: string; section: string; tokens: string[] }> = [];
    for (const node of flat) {
      if (serverNodes.includes(node.id) || document.querySelector(`#fl-ed-tree [data-node-id="${node.id}"]`) === null) {
        continue;
      }
      const els = [...doc.querySelectorAll(`[data-fl-node="${node.id}"]`)].filter(top);
      if (els.length === 0 || els.some((el) => el.hasAttribute('data-fl-server'))) {
        continue;
      }
      const have = new Set((els[0]!.getAttribute('class') ?? '').split(/\s+/));
      const style = settings.nodes?.[node.id]?.style ?? {};
      for (const group of node.allowedGroups) {
        const def = reg.groups[group];
        const widget = display.groups?.[group]?.widget ?? def?.widget;
        if (def === undefined || def.visibleWhen !== null || group === 'containerDisplay' || !widgets.includes(widget)) {
          continue;
        }
        if (def.appearance && node.styleRef !== null) {
          continue;
        }
        const stored = style[group];
        const base = typeof stored === 'string' ? stored : (stored?.base ?? null);
        const section = display.sectionOverrides?.find((o: { profile: string; group: string }) => o.profile === node.profile && o.group === group)?.section ?? def.section;
        for (const entry of def.values as Array<{ value: string; class: string }>) {
          const tokens = entry.class.split(/\s+/).filter(Boolean);
          if (entry.value === base || tokens.some((t) => ['hidden', 'sr-only', 'invisible'].includes(t)) || tokens.every((t) => have.has(t))) {
            continue;
          }
          out.push({ nodeId: node.id, group, value: entry.value, section, tokens });
        }
      }
    }
    return out;
  });
}

/**
 * @pre the editor page is open.
 * @post Panel section id is expanded (when it exists).
 */
async function expand(page: Page, id: string): Promise<void> {
  const head = page.locator(`#fl-ed-panel button[aria-controls="fl-panel-section-${id}"]`);
  if ((await head.count()) > 0 && (await head.getAttribute('aria-expanded')) !== 'true') {
    await head.click();
  }
}

/**
 * @pre none.
 * @post Resolves once the preview has no render scheduled or in flight.
 */
async function settled(page: Page): Promise<void> {
  await expect(page.locator('.fl-pv-bar__pending')).toHaveCount(0, { timeout: 10_000 });
}

/**
 * @pre the editor page is open.
 * @post The editor and its frame are ready.
 */
async function editorReady(page: Page): Promise<void> {
  await expect(page.locator('[data-fl-editor]')).toBeVisible();
  await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
}

/**
 * @pre the frame is ready.
 * @post button was clicked; returns the ms between the click and every top-level element of the edit's
 *       node holding every token (the instant patch, before any server render).
 */
async function clickAndTimePatch(page: Page, edit: Edit, button: ReturnType<Page['locator']>): Promise<number> {
  await page.evaluate(({ id, tokens }) => {
    const w = window as unknown as { __flPatchedAt?: number | null; __flClickAt?: number | null };
    w.__flPatchedAt = null;
    w.__flClickAt = null;
    document.addEventListener('pointerdown', () => (w.__flClickAt ??= Date.now()), { capture: true, once: true });
    const doc = (document.querySelector('iframe[data-fl-frame]') as HTMLIFrameElement).contentDocument!;
    const check = (): void => {
      const els = [...doc.querySelectorAll(`[data-fl-node="${id}"]`)];
      if (w.__flPatchedAt == null && els.length > 0 && els.every((el) => tokens.every((t: string) => el.classList.contains(t)))) {
        w.__flPatchedAt = Date.now();
      }
    };
    new MutationObserver(check).observe(doc.body, { subtree: true, attributes: true, attributeFilter: ['class'], childList: true });
  }, { id: edit.nodeId, tokens: edit.tokens });
  await button.click();
  await expect.poll(() => page.evaluate(() => (window as unknown as { __flPatchedAt?: number | null }).__flPatchedAt ?? null), { timeout: 5_000 }).not.toBeNull();
  return page.evaluate(() => {
    const w = window as unknown as { __flPatchedAt: number; __flClickAt: number };
    return w.__flPatchedAt - w.__flClickAt;
  });
}

let original: StoredPreset | null = null;

test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => window.localStorage.setItem('fields-library:reconcile', '1'));
});

test.afterEach(async ({ page }) => {
  if (original !== null) {
    const toRestore = original;
    original = null;
    await restore(page, toRestore);
  }
});

VARIANTS.forEach(([component, variant], index) => {
  test(`edit, save, reload and restore · ${component} · ${variant}`, async ({ page }) => {
    test.setTimeout(120_000);
    const problems = watch(page);
    const dialogs: string[] = [];
    page.on('dialog', (dialog) => {
      dialogs.push(`${dialog.type()}: ${dialog.message()}`);
      void dialog.dismiss();
    });

    const picked = await pickPreset(page, component, variant);
    original = await getPreset(page, picked.uid);
    const uid = original.uid;
    await page.goto(`/admin/fields-library/presets/${component}/${uid}`);
    await editorReady(page);
    const boot = JSON.parse((await page.locator('#fl-editor').getAttribute('data-boot'))!);
    expect(boot.canEdit).toBe(true);
    await expect(page.locator('.fl-bps__tab[data-bp="base"]')).toHaveAttribute('aria-pressed', 'true');

    // 1. A style change: patched at once, kept by the server render.
    let edit: Edit | null = null;
    let button = page.locator('nothing');
    for (const candidate of await candidateEdits(page)) {
      await page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${candidate.nodeId}"]`).click();
      await expand(page, candidate.section);
      const found = page.locator(`#fl-panel-section-${candidate.section} .fl-grow[data-group="${candidate.group}"] [data-widget] button[data-value="${candidate.value}"]`);
      if ((await found.count()) === 1 && (await found.isEnabled())) {
        edit = candidate;
        button = found;
        break;
      }
    }
    expect(edit, 'a style button was found in the panel').not.toBeNull();
    const e = edit!;
    const render = page.waitForResponse((r) => r.url().includes('/fields-library/preview') && r.url().includes('format=json') && r.request().method() === 'POST', { timeout: 15_000 });
    const patchMs = await clickAndTimePatch(page, e, button);
    expectTiming(patchMs, 250, 'patched before the 250 ms server debounce');
    expect((await render).status()).toBe(200);
    await settled(page);
    for (const classes of await nodeClasses(page, e.nodeId)) {
      expect(classes).toEqual(expect.arrayContaining(e.tokens));
    }

    // 2. A visibility change (P8): the edited node hidden on tablet only, from its md chip at the Base tab;
    //    the frame takes the range class at once and the server render keeps it.
    await page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${e.nodeId}"]`).click();
    await expand(page, 'visibility');
    const mdChip = page.locator('#fl-panel-section-visibility .fl-vis__chip[data-bp="md"]');
    await expect(mdChip).toHaveAttribute('aria-pressed', 'true');
    const hidden = page.waitForResponse((r) => r.url().includes('format=json') && r.request().method() === 'POST', { timeout: 15_000 });
    await mdChip.click();
    await expect(mdChip).toHaveAttribute('aria-pressed', 'false');
    expect((await hidden).status()).toBe(200);
    await settled(page);
    for (const classes of await nodeClasses(page, e.nodeId)) {
      expect(classes).toEqual(expect.arrayContaining([...e.tokens, 'md:max-lg:hidden!']));
    }

    // 3. Undo and redo: keyboard and header buttons.
    await page.locator('[data-action="undo"]').focus();
    await page.keyboard.press('ControlOrMeta+z');
    await page.locator('[data-action="undo"]').click();
    await expect(page.locator('.fl-ed-header__dirty')).not.toContainText('Unsaved');
    await expect.poll(async () => (await nodeClasses(page, e.nodeId)).every((c) => e.tokens.every((t) => c.includes(t)))).toBe(false);
    await page.locator('[data-action="redo"]').click();
    await page.locator('[data-action="redo"]').focus();
    await page.keyboard.press('ControlOrMeta+Shift+z');
    await expect(page.locator('[data-action="redo"]')).toBeDisabled();
    await expect(page.locator('.fl-ed-header__dirty')).toContainText('Unsaved changes');
    await expect.poll(async () => (await nodeClasses(page, e.nodeId)).every((c) => [...e.tokens, 'md:max-lg:hidden!'].every((t) => c.includes(t)))).toBe(true);

    // 4. The breakpoint tab drives the preview width.
    for (const [bp, width] of [['md', 768], ['lg', 1024], ['base', 390]] as const) {
      await page.locator(`.fl-bps__tab[data-bp="${bp}"]`).click();
      await expect(page.locator('iframe[data-fl-frame]')).toHaveCSS('width', `${width}px`);
    }
    await expect(page.locator('.fl-ed-header__dirty'), 'the view never makes the preset dirty').toContainText('Unsaved changes');

    // 5. Save (button or Cmd/Ctrl+S), then reload: no "Leave site?" dialog.
    await settled(page);
    const saved = page.waitForResponse((r) => r.url().includes(`/fields-library/api/presets/${uid}`) && r.request().method() === 'POST', { timeout: 15_000 });
    if (index % 2 === 0) {
      await page.locator('[data-action="save"]').click();
    } else {
      await page.locator('[data-fl-canvas]').focus();
      await page.keyboard.press('ControlOrMeta+s');
    }
    const response = await saved;
    expect(response.status(), await response.text()).toBe(200);
    expect((await response.request().postDataJSON()).expectedVersion).toBe(original.version);
    await expect(page.locator('[data-fl-toast]')).toBeVisible();
    await expect(page.locator('.fl-ed-header__dirty')).not.toContainText('Unsaved');
    await expect(page.locator('.fl-ed-messages__block--error')).toHaveCount(0);
    await page.reload();
    await editorReady(page);
    expect(dialogs, 'no beforeunload dialog after a successful save (Q7)').toEqual([]);

    // 6. Persisted: in the API, in the reloaded frame and in the panel.
    const stored = await getPreset(page, uid);
    const value = stored.settings.nodes[e.nodeId]?.style?.[e.group];
    expect(typeof value === 'string' ? value : value?.base, `${e.nodeId}.${e.group} persisted`).toBe(e.value);
    expect(stored.settings.nodes[e.nodeId]?.style?.visibility, `${e.nodeId} visibility persisted`).toEqual({ md: 'hidden', lg: 'visible' });
    expect(stored.version).not.toBe(original.version);
    for (const classes of await nodeClasses(page, e.nodeId)) {
      expect(classes).toEqual(expect.arrayContaining([...e.tokens, 'md:max-lg:hidden!']));
    }
    await page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${e.nodeId}"]`).click();
    await expand(page, 'visibility');
    await expect(page.locator('#fl-panel-section-visibility .fl-vis__chip[data-bp="md"]')).toHaveAttribute('aria-pressed', 'false');
    await expand(page, e.section);
    await expect(page.locator(`#fl-panel-section-${e.section} .fl-grow[data-group="${e.group}"] [data-widget] button[data-value="${e.value}"]`)).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('.fl-ed-header__dirty')).not.toContainText('Unsaved');
    expect(problems).toEqual([]);

    // 7. Restore (afterEach also does this when a step above failed).
    const toRestore = original;
    original = null;
    await restore(page, toRestore);
    console.log(`[V-write] ${component}/${variant} ${uid}: ${e.nodeId}.${e.group}=${e.value}, hidden on tablet; saved, reloaded, restored`);
  });
});

test.describe('read-only mode, simulated in the browser (no config change, nothing may be written)', () => {
  /**
   * @pre none.
   * @post Every CP page's data-boot JSON reaches the app with canEdit false; any write request the page
   *       makes is recorded in writes and aborted.
   */
  async function readOnly(page: Page): Promise<string[]> {
    const writes: string[] = [];
    await page.route(/\/admin\/fields-library\/(api\/(presets|brand)|presets\/[^/]+\/new)/, async (route) => {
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

  test('editor: notice, every control disabled, no save, undo or details edit; review and view tools still work', async ({ page }) => {
    const writes = await readOnly(page);
    const hero = await pickPreset(page, 'hero', 'default');
    await page.goto(`/admin/fields-library/presets/hero/${hero.uid}`);
    await editorReady(page);
    await expect(page.locator('[data-fl-readonly]')).toBeVisible();
    await expect(page.locator('[data-action="save"]')).toHaveCount(0);
    await expect(page.locator('[data-action="undo"]')).toHaveCount(0);
    await page.locator('#fl-ed-tree [role="treeitem"]').nth(1).click();
    await expect(page.locator('#fl-ed-tree [role="treeitem"][aria-selected="true"]')).toHaveCount(1);
    const heads = page.locator('#fl-ed-panel button.fl-psec__head[aria-expanded="false"]');
    for (let guard = 0; guard < 40 && (await heads.count()) > 0; guard++) {
      await heads.first().click();
    }
    const enabled = await page.locator('#fl-ed-panel').evaluate((panel) =>
      [...panel.querySelectorAll('[data-widget] button, [data-widget] input, [role="switch"], [data-option] button')]
        // The label's values popover only jumps between breakpoints and copies the class, and a widget's disclosure
        // (More colours) only shows more of its disabled values: view tools. A select's trigger is a control.
        .filter((el) => !(el as HTMLButtonElement).disabled && el.closest('.fl-prop') === null && (!el.hasAttribute('aria-expanded') || el.hasAttribute('data-select-trigger')))
        .map((el) => el.outerHTML.slice(0, 80)),
    );
    expect(enabled, 'no enabled control in the panel').toEqual([]);
    await expect(page.locator('#fl-ed-tree [data-action="visibility"]:enabled'), 'no enabled eye in the tree').toHaveCount(0);
    await expect(page.locator('#fl-ed-panel [data-action="reset"]'), 'no reset when read-only').toHaveCount(0);
    await expect(page.locator('#fl-ed-panel [data-fl-advanced] textarea')).toHaveAttribute('readonly', '');
    await page.keyboard.press('ControlOrMeta+s');
    await page.keyboard.press('ControlOrMeta+z');
    await page.locator('.fl-bps__tab[data-bp="lg"]').click();
    await expect(page.locator('iframe[data-fl-frame]')).toHaveCSS('width', '1024px');
    await expect(page.locator('[data-fl-review-button] > button')).toBeEnabled();
    expect(writes).toEqual([]);
  });

  test('presets index and grid: no create, import, rename, duplicate, default or delete; open says View', async ({ page }) => {
    const writes = await readOnly(page);
    await page.goto('/admin/fields-library/presets');
    await expect(page.locator('[data-fl-index]')).toBeVisible();
    await expect(page.locator('[data-action="import"]')).toHaveCount(0);
    await page.goto('/admin/fields-library/presets/hero');
    await expect(page.locator('[data-preset="split"]')).toBeVisible();
    await expect(page.locator('[data-action="new"]')).toHaveCount(0);
    await page.locator('[data-preset="split"] [data-action="menu"]').click();
    const items = await page.locator('[data-preset="split"] [role="menu"] [role="menuitem"]').allTextContents();
    expect(items.map((t) => t.trim())).toEqual(expect.arrayContaining(['View']));
    for (const forbidden of ['Rename…', 'Duplicate…', 'New preset from this…', 'Make default', 'Delete…']) {
      expect(items.map((t) => t.trim())).not.toContain(forbidden);
    }
    expect(writes).toEqual([]);
  });

  test('Brand: notice, inputs disabled, no save, Recalculate hidden', async ({ page }) => {
    const writes = await readOnly(page);
    await page.goto('/admin/fields-library/brand');
    await expect(page.locator('[data-fl-brand]')).toBeVisible();
    await expect(page.locator('.fl-brand__readonly')).toBeVisible();
    await expect(page.locator('[data-action="save"]')).toHaveCount(0);
    await expect(page.locator('#fl-brand-primary-hex')).toBeDisabled();
    await page.locator('#fl-brand-tab-spacing').click();
    await expect(page.locator('[data-action="recalculate"]')).toHaveCount(0);
    await page.keyboard.press('ControlOrMeta+s');
    expect(writes).toEqual([]);
  });
});
