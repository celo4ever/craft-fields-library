import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type ConsoleMessage, type Page } from '@playwright/test';
import { expectTiming } from '../timing';

// Verifier P4 (P4-CONTRACTS §10, P8), READ-ONLY: for one preset of every variant of every component, the
// editor opens with its frame, offers every manifest toggle and option on a node it belongs to and on no
// other, patches a style change in the frame at once and keeps it after the server render (reconcile check
// on), re-renders a toggle through the server, hides the edited node with its Visible on chips (gone after
// the server render), undoes and redoes the changes, and drives the preview width from the breakpoint tabs.
// Every change stays in the page's store and is undone before the test ends: nothing is saved.

const API = '/admin/fields-library/api';

// Every variant of every component, from the manifests' export (schemas/manifests.json), so a new one is opened too.
const MANIFESTS: Record<string, { variants: Record<string, unknown> }> = JSON.parse(readFileSync(resolve(dirname(fileURLToPath(import.meta.url)), '../../../schemas/manifests.json'), 'utf8')).components;
const VARIANTS: ReadonlyArray<readonly [component: string, variant: string]> = Object.entries(MANIFESTS)
  .flatMap(([component, manifest]) => Object.keys(manifest.variants).map((variant) => [component, variant] as const));

const BREAKPOINT_WIDTHS: ReadonlyArray<readonly [string, number]> = [
  ['sm', 640],
  ['md', 768],
  ['lg', 1024],
  ['xl', 1440],
  ['base', 390],
];

/** A style edit the panel can make: a button of a group row, and the class tokens it compiles to. */
interface Edit {
  nodeId: string;
  group: string;
  value: string;
  section: string;
  tokens: string[];
}

/**
 * @pre page is logged in.
 * @post Returns the uid of a non-default preset of component's variant (the default one when it is the
 *       only one), first by sortOrder.
 */
async function presetUid(page: Page, component: string, variant: string): Promise<string> {
  const response = await page.request.get(`${API}/presets?component=${component}`, { headers: { Accept: 'application/json' } });
  const body = (await response.json()) as { data: Array<{ uid: string; variant: string; isDefault: boolean; sortOrder: number }> };
  const list = body.data.filter((preset) => preset.variant === variant).sort((a, b) => Number(a.isDefault) - Number(b.isDefault) || a.sortOrder - b.sortOrder);
  expect(list.length, `${component}/${variant} has a preset`).toBeGreaterThan(0);
  return list[0]!.uid;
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
 * @post Returns the number of top-level elements of nodeId in the frame.
 */
async function nodeCount(page: Page, nodeId: string): Promise<number> {
  return (await nodeClasses(page, nodeId)).length;
}

/**
 * @pre the editor page is open and its frame ready.
 * @post Returns the style edits the panel offers on nodes present in the frame (not server nodes), as
 *       button values not set at base whose tokens the element does not all hold yet, in node order.
 */
async function candidateEdits(page: Page): Promise<Edit[]> {
  return page.evaluate(() => {
    type Node = { id: string; profile: string; styleRef: string[] | null; allowedGroups: string[]; children: Node[] };
    const boot = JSON.parse(document.querySelector('#fl-editor')!.getAttribute('data-boot')!);
    const reg = boot.registry;
    const display = reg.display ?? boot.display ?? { groups: {}, sectionOverrides: [] };
    const manifest = boot.manifest;
    const variant: string = boot.preset.variant;
    const settings = boot.preset.settings;
    const flat: Node[] = [];
    const walk = (nodes: Node[]): void => nodes.forEach((n) => (flat.push(n), walk(n.children ?? [])));
    walk(manifest.variants[variant].nodes);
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
 * @pre the editor page is open.
 * @post Every panel section is expanded.
 */
async function expandAll(page: Page): Promise<void> {
  const heads = page.locator('#fl-ed-panel button.fl-psec__head[aria-expanded="false"]');
  for (let guard = 0; guard < 40 && (await heads.count()) > 0; guard++) {
    await heads.first().click();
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
 * @pre the frame is ready; the edit's button is visible.
 * @post Returns the ms between the click and the frame element holding every token (the instant patch).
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

test.describe('V · every variant in the editor (read-only, nothing saved)', () => {
  test.beforeEach(async ({ page }) => {
    await page.addInitScript(() => window.localStorage.setItem('fields-library:reconcile', '1'));
  });

  for (const [component, variant] of VARIANTS) {
    test(`${component} · ${variant}`, async ({ page }) => {
      test.setTimeout(90_000);
      const problems = watch(page);
      const uid = await presetUid(page, component, variant);
      await page.goto(`/admin/fields-library/presets/${component}/${uid}`);
      await expect(page.locator('[data-fl-editor]')).toBeVisible();
      await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
      const boot = JSON.parse((await page.locator('#fl-editor').getAttribute('data-boot'))!);
      expect(boot.preset.variant).toBe(variant);

      // Base first [owner §0.1.3]: the Base tab is active and the frame is 390 px wide.
      await expect(page.locator('.fl-bps__tab[data-bp="base"]')).toHaveAttribute('aria-pressed', 'true');
      await expect(page.locator('iframe[data-fl-frame]')).toHaveCSS('width', '390px');
      await expect(page.frameLocator('iframe[data-fl-frame]').locator(`[data-fl-component="${component}"][data-fl-preset="${uid}"]`).first()).toBeAttached();
      // Its sample content reads as text: no HTML tag of a rich or inline text shows as words (Craft turns a plain
      // Markup a template passes to a method into a string, which fl.richText() then escaped).
      const shown = await page.frameLocator('iframe[data-fl-frame]').locator('body').innerText();
      expect(shown, 'an HTML tag shows as text').not.toMatch(/<\/?(?:p|h[1-6]|ul|ol|li|a|blockquote|span|strong|em|br)\b[^>]*>/i);

      // Every manifest toggle and option is reachable from a node it belongs to (Q4, E50, P8), in manifest
      // order (Q20, Q21), and the panel of a node shows only its own.
      const toggleNames = Object.keys(boot.manifest.toggles);
      const optionNames = Object.keys(boot.manifest.options);
      const shownIds = (await page.locator('#fl-ed-tree [role="treeitem"]').evaluateAll((els) => els.map((el) => el.getAttribute('data-node-id') ?? ''))) as string[];
      // An option shown only with another option's values or a toggle's state (its visibleWhen, 2026-11-28) counts while
      // the preset meets it.
      const meets = (def: { visibleWhen?: { option?: Record<string, string[]>; toggle?: Record<string, boolean[]> } }): boolean =>
        Object.entries(def.visibleWhen?.option ?? {}).every(([name, values]) => values.includes(boot.preset.settings.options[name] ?? boot.manifest.options[name].default)) &&
        Object.entries(def.visibleWhen?.toggle ?? {}).every(([name, states]) => states.includes(boot.preset.settings.toggles[name] ?? boot.manifest.toggles[name].default));
      const owned = (names: string[], kind: 'toggles' | 'options', id: string): string[] =>
        names.filter((n) => (boot.manifest[kind][n].node as string[]).includes(id) && (kind === 'toggles' || meets(boot.manifest.options[n])));
      for (const id of shownIds) {
        if (owned(toggleNames, 'toggles', id).length + owned(optionNames, 'options', id).length === 0 && id !== shownIds[0]) {
          continue;
        }
        await page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${id}"]`).click();
        await expandAll(page);
        const toggles = (await page.locator('#fl-ed-panel [role="switch"][data-toggle]').evaluateAll((els) => els.map((el) => el.getAttribute('data-toggle') ?? ''))) as string[];
        const options = (await page.locator('#fl-ed-panel [data-option]').evaluateAll((els) => els.map((el) => el.getAttribute('data-option') ?? ''))) as string[];
        expect([...toggles].sort(), `toggles of ${id}`).toEqual(owned(toggleNames, 'toggles', id).sort());
        expect([...options].sort(), `options of ${id}`).toEqual(owned(optionNames, 'options', id).sort());
        for (const section of new Set(owned(toggleNames, 'toggles', id).map((n) => boot.manifest.toggles[n].section as string))) {
          const inPanel = (await page.locator(`#fl-panel-section-${section} [role="switch"][data-toggle]`).evaluateAll((els) => els.map((el) => el.getAttribute('data-toggle') ?? ''))) as string[];
          expect(inPanel, `toggles of ${id} in section ${section}, in manifest order (Q20)`).toEqual(owned(toggleNames, 'toggles', id).filter((n) => boot.manifest.toggles[n].section === section));
        }
        for (const section of new Set(owned(optionNames, 'options', id).map((n) => boot.manifest.options[n].section as string))) {
          const inPanel = (await page.locator(`#fl-panel-section-${section} [data-option]`).evaluateAll((els) => els.map((el) => el.getAttribute('data-option') ?? ''))) as string[];
          expect(inPanel, `options of ${id} in section ${section}, in manifest order (Q21)`).toEqual(owned(optionNames, 'options', id).filter((n) => boot.manifest.options[n].section === section));
        }
        await expect(page.locator('#fl-panel-section-visibility .fl-vis__chip'), `Visible on of ${id}`).toHaveCount(5);
      }

      // One style change: patched in the frame at once, kept after the server render.
      const edits = await candidateEdits(page);
      expect(edits.length, 'the panel offers a style edit on a rendered node').toBeGreaterThan(0);
      let edit: Edit | null = null;
      let button = page.locator('nothing');
      for (const candidate of edits) {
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
      // Every node has an Advanced box [owner §0.1.2].
      await expect(page.locator('#fl-ed-panel button[aria-controls="fl-panel-section-advanced"]')).toHaveCount(1);

      const before = await nodeClasses(page, e.nodeId);
      const render = page.waitForResponse((r) => r.url().includes('/fields-library/preview') && r.url().includes('format=json') && r.request().method() === 'POST', { timeout: 15_000 });
      const patchMs = await clickAndTimePatch(page, e, button);
      expectTiming(patchMs, 250, `${e.nodeId}.${e.group}=${e.value} patched before the 250 ms server debounce`);
      console.log(`[V] ${component}/${variant} ${uid}: ${e.nodeId}.${e.group}=${e.value} (${e.tokens.join(' ')}) patched in ${patchMs} ms`);
      expect((await render).status()).toBe(200);
      await settled(page);
      await page.waitForTimeout(300);
      for (const classes of await nodeClasses(page, e.nodeId)) {
        expect(classes, 'the server render keeps the patched classes').toEqual(expect.arrayContaining(e.tokens));
      }
      await expect(page.locator('.fl-ed-header__dirty')).toContainText('Unsaved changes');

      // One toggle, when a node shown in the tree has one: a server render, undone with the keyboard.
      const toggleOwner = shownIds.find((id) => owned(toggleNames, 'toggles', id).length > 0) ?? null;
      if (toggleOwner !== null) {
        const toggle = owned(toggleNames, 'toggles', toggleOwner)[0]!;
        await page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${toggleOwner}"]`).click();
        await expand(page, boot.manifest.toggles[toggle].section);
        const sw = page.locator(`#fl-ed-panel [role="switch"][data-toggle="${toggle}"]`);
        const was = await sw.getAttribute('aria-checked');
        const toggled = page.waitForResponse((r) => r.url().includes('format=json') && r.request().method() === 'POST', { timeout: 15_000 });
        await sw.click();
        await expect(sw).toHaveAttribute('aria-checked', was === 'true' ? 'false' : 'true');
        expect((await toggled).status()).toBe(200);
        await settled(page);
        console.log(`[V] ${component}/${variant}: toggle ${toggle} of ${toggleOwner} ${was} → ${was === 'true' ? 'false' : 'true'}`);
        await page.keyboard.press('ControlOrMeta+z');
        await expect(sw).toHaveAttribute('aria-checked', was!);
        await settled(page);
      }

      // Hide the edited node on every breakpoint from its Visible on chips (P8): the server render leaves it
      // out where the template can, and the frame keeps it hidden (hidden!) where it renders anyway; undo
      // brings it back.
      const shownBefore = await nodeCount(page, e.nodeId);
      await page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${e.nodeId}"]`).click();
      await expand(page, 'visibility');
      const chip = (bp: string) => page.locator(`#fl-panel-section-visibility .fl-vis__chip[data-bp="${bp}"]`);
      for (const bp of ['base', 'sm', 'md', 'lg', 'xl']) {
        await chip(bp).click();
        await expect(chip(bp)).toHaveAttribute('aria-pressed', 'false');
      }
      await settled(page);
      await expect.poll(async () => (await nodeClasses(page, e.nodeId)).every((c) => c.includes('hidden!'))).toBe(true);
      console.log(`[V] ${component}/${variant}: ${e.nodeId} hidden on every breakpoint (${shownBefore} → ${await nodeCount(page, e.nodeId)} left in the markup)`);
      await page.locator('[data-action="undo"]').focus();
      for (let step = 0; step < 5; step++) {
        await page.keyboard.press('ControlOrMeta+z');
      }
      await expect(chip('xl')).toHaveAttribute('aria-pressed', 'true');
      await expect(chip('base')).toHaveAttribute('aria-pressed', 'true');
      await settled(page);
      await expect.poll(() => nodeCount(page, e.nodeId)).toBe(shownBefore);
      expect((await nodeClasses(page, e.nodeId)).some((c) => c.some((t) => t.endsWith('hidden!')))).toBe(false);

      // Undo the style change with the header button: back to the saved classes, not dirty.
      await page.locator('[data-action="undo"]').click();
      await expect.poll(async () => (await nodeClasses(page, e.nodeId)).map((c) => e.tokens.every((t) => c.includes(t)))).toEqual(before.map((c) => e.tokens.every((t) => c.includes(t))));
      await expect(page.locator('.fl-ed-header__dirty')).not.toContainText('Unsaved');
      await expect(page.locator('[data-action="save"]')).toBeDisabled();

      // Redo the style change (button), then the first chip click (keyboard): hidden on mobile only.
      await page.locator('[data-action="redo"]').click();
      await expect.poll(async () => (await nodeClasses(page, e.nodeId)).every((c) => e.tokens.every((t) => c.includes(t)))).toBe(true);
      await page.locator('[data-action="redo"]').focus();
      await page.keyboard.press('ControlOrMeta+Shift+z');
      await page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${e.nodeId}"]`).click();
      await expand(page, 'visibility');
      await expect(chip('base')).toHaveAttribute('aria-pressed', 'false');
      await expect(chip('sm')).toHaveAttribute('aria-pressed', 'true');
      await settled(page);
      await expect.poll(async () => (await nodeClasses(page, e.nodeId)).every((c) => c.includes('max-sm:hidden!'))).toBe(true);
      await expect(page.locator('.fl-ed-header__dirty')).toContainText('Unsaved changes');

      // The breakpoint tab drives the preview width (real widths, scaled to fit) [owner §0.1.3].
      for (const [bp, width] of BREAKPOINT_WIDTHS) {
        await page.locator(`.fl-bps__tab[data-bp="${bp}"]`).click();
        await expect(page.locator('iframe[data-fl-frame]')).toHaveCSS('width', `${width}px`);
        await expect(page.locator('[data-fl-viewport]')).toContainText(`${width} px`);
        await expect.poll(() => page.frame({ url: /fields-library\/preview/ })!.evaluate(() => window.innerWidth)).toBe(width);
        const fits = await page.evaluate(() => {
          const canvas = document.querySelector('[data-fl-canvas]') as HTMLElement;
          const frame = document.querySelector('iframe[data-fl-frame]') as HTMLElement;
          return frame.getBoundingClientRect().width <= canvas.clientWidth + 1;
        });
        expect(fits, `${bp}: the frame is scaled to fit the pane`).toBe(true);
      }

      // Leave the store as loaded: undo everything; nothing is dirty and nothing was saved.
      for (let guard = 0; guard < 10 && (await page.locator('[data-action="undo"]').isEnabled()); guard++) {
        await page.locator('[data-action="undo"]').click();
      }
      await expect(page.locator('.fl-ed-header__dirty')).not.toContainText('Unsaved');
      await settled(page);
      await expect(page.locator('[data-fl-preview] [role="alert"]')).toHaveCount(0);
      expect(problems).toEqual([]);
    });
  }
});
