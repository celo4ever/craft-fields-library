import { expect, test, type Locator, type Page } from '../test';
import { audit, report, type Finding } from '../a11y';

// The site's forms as a visitor meets them (docs/specs/A11Y.md §6): the forms plugin's forms through the Form module and
// the footers' newsletter, under the active Brand, at a phone's and a desktop's width. Each form is labelled (WCAG
// 3.3.2) with its fields told from their background (1.4.11); the keyboard reaches every control in order, each with a
// focus indicator of 3:1 (2.1.1, 2.4.3, 2.4.7, 1.4.11); submitted empty, it names each error beside its field in a live
// region and moves the focus to the first (3.3.1), and a corrected field loses its error. axe measures each form idle
// and in error. Read-only: the browser's validation stops an empty form, so nothing is sent. Runs against the E2E
// fixture site (tests/e2e/README.md): the library footer's newsletter renders on its fixture pages, and Contact
// lives alone on /fixture-contact (tests/e2e/scripts/seed-fixture-content.php).
const PAGES = ['/fixture-kit', '/fixture-contact'];

const WIDTHS = [375, 1280];

const FORMS = 'form[data-formie-form]';

// A visitor's view: no session.
test.use({ storageState: { cookies: [], origins: [] }, actionTimeout: 5_000 });

/**
 * @pre runs in the page before its own scripts.
 * @post window.flForms holds the measures the checks share: the controls a visitor tabs to, any CSS colour as RGBA,
 *       WCAG's contrast ratio, the opaque colour behind an element and an element's focus indicator, each by its
 *       computed style (background images are not read).
 */
function install(): void {
  type Rgba = [number, number, number, number];
  let context: CanvasRenderingContext2D | null = null;
  const rgba = (css: string): Rgba => {
    context ??= document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    const ctx = context!;
    ctx.clearRect(0, 0, 1, 1);
    ctx.fillStyle = 'rgba(0, 0, 0, 0)';
    ctx.fillStyle = css;
    ctx.fillRect(0, 0, 1, 1);
    const [r, g, b, a] = ctx.getImageData(0, 0, 1, 1).data;
    return [r, g, b, a / 255];
  };
  const over = (top: Rgba, under: Rgba): Rgba => [0, 1, 2].map((i) => top[i] * top[3] + under[i] * (1 - top[3])).concat(1) as Rgba;
  const luminance = (c: Rgba): number => {
    const [r, g, b] = c.slice(0, 3).map((v) => {
      const s = v / 255;
      return s <= 0.04045 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
  };
  const ratio = (a: Rgba, b: Rgba): number => {
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
  };
  const behind = (el: Element | null): Rgba => {
    const layers: Rgba[] = [];
    for (let node = el; node !== null; node = node.parentElement) {
      const color = rgba(getComputedStyle(node).backgroundColor);
      if (color[3] > 0) layers.push(color);
      if (color[3] >= 1) break;
    }
    return layers.reverse().reduce((under, top) => over(top, under), [255, 255, 255, 1] as Rgba);
  };
  // The bands the focus indicator paints around the element: the outline when drawn, else each ring of the box shadow
  // (no offset, no blur, not inset) that shows beyond the rings painted over it.
  const indicator = (el: Element): Rgba[] => {
    const style = getComputedStyle(el);
    if (style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0) return [rgba(style.outlineColor)];
    const bands: Rgba[] = [];
    let reach = 0;
    for (const shadow of style.boxShadow.split(/,(?![^(]*\))/)) {
      const color = shadow.match(/^\s*((?:[a-z-]+\([^)]*\))|#[0-9a-f]+|[a-z]+)/i)?.[1] ?? '';
      const lengths = shadow.replace(color, '').trim().split(/\s+/).map(parseFloat);
      if (shadow.includes('inset') || lengths.length < 4 || lengths[0] !== 0 || lengths[1] !== 0 || lengths[2] !== 0 || lengths[3] <= reach) continue;
      reach = lengths[3];
      const band = rgba(color);
      if (band[3] > 0) bands.push(band);
    }
    return bands;
  };
  // A control the forms plugin hides and draws on its label (a checkbox's or a radio's clipped 1 px input) shows its
  // focus on that label.
  const drawnBy = (el: Element): Element => {
    const box = el.getBoundingClientRect();
    const label = (el as HTMLInputElement).labels?.[0];
    return label !== undefined && (box.width <= 1 || box.height <= 1) ? label : el;
  };
  const tabbable = (el: Element): boolean => {
    const control = el as HTMLInputElement;
    return control.tabIndex >= 0 && !control.disabled && control.type !== 'hidden' && el.getClientRects().length > 0
      && getComputedStyle(el).visibility !== 'hidden';
  };
  const tabbables = (root: ParentNode): Element[] => [...root.querySelectorAll('a[href], button, input, select, textarea, [tabindex]')].filter(tabbable);
  (window as unknown as { flForms: unknown }).flForms = { rgba, over, ratio, behind, indicator, drawnBy, tabbables };
}

interface Measures {
  rgba(css: string): [number, number, number, number];
  over(top: number[], under: number[]): [number, number, number, number];
  ratio(a: number[], b: number[]): number;
  behind(el: Element | null): [number, number, number, number];
  indicator(el: Element): Array<[number, number, number, number]>;
  drawnBy(el: Element): Element;
  tabbables(root: ParentNode): Element[];
}

test.beforeEach(async ({ page }) => {
  await page.addInitScript(install);
});

/**
 * @pre page is open.
 * @post Resolves once its fonts are loaded and its network is quiet.
 */
async function settle(page: Page): Promise<void> {
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
}

/**
 * @pre form is a rendered form.
 * @post Returns what it misses of 3.3.2, one line each: a field a visitor tabs to without a visible label naming it, a
 *       required marker without the required state or the other way round, an option outside a fieldset with a legend,
 *       a text visually hidden that shows.
 */
function labels(form: Locator): Promise<string[]> {
  return form.evaluate((root) => {
    const m = (window as unknown as { flForms: Measures }).flForms;
    const problems: string[] = [];
    for (const el of m.tabbables(root)) {
      if (!(el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement || el instanceof HTMLSelectElement)) continue;
      const name = el.name || el.id;
      const label = el.labels?.[0];
      const box = label?.getBoundingClientRect();
      const text = label?.textContent?.replace('*', '').trim() ?? '';
      if (label === undefined || text === '' || box === undefined || box.width <= 1 || box.height <= 1) {
        problems.push(`${name}: no visible label`);
      }
      const marked = label?.querySelector('[aria-hidden="true"]')?.textContent?.includes('*') === true;
      if (marked !== el.required) problems.push(`${name}: required ${el.required}, marked ${marked}`);
      if ((el.type === 'checkbox' || el.type === 'radio') && !el.closest('fieldset')?.querySelector('legend')?.textContent?.trim()) {
        problems.push(`${name}: no fieldset legend`);
      }
    }
    for (const hidden of root.querySelectorAll('[data-formie-sr-only]')) {
      const box = hidden.getBoundingClientRect();
      if (box.width > 1 || box.height > 1) problems.push(`visually hidden «${hidden.textContent?.trim()}» shows at ${box.width}×${box.height}`);
    }
    return problems;
  });
}

/**
 * @pre form is a rendered form.
 * @post Returns each text field a visitor tabs to whose edge and fill both have less than 3:1 on the colour around it
 *       (1.4.11: the field is told from its background), one line each.
 */
function edges(form: Locator): Promise<string[]> {
  return form.evaluate((root) => {
    const m = (window as unknown as { flForms: Measures }).flForms;
    const problems: string[] = [];
    for (const el of m.tabbables(root)) {
      if (!(el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement || el instanceof HTMLSelectElement) || el.type === 'checkbox' || el.type === 'radio') continue;
      const style = getComputedStyle(el);
      const outside = m.behind(el.parentElement);
      const edge = parseFloat(style.borderTopWidth) >= 1 ? m.ratio(m.over(m.rgba(style.borderTopColor), outside), outside) : 0;
      const fill = m.ratio(m.over(m.rgba(style.backgroundColor), outside), outside);
      if (Math.max(edge, fill) < 3) problems.push(`${el.name || el.id}: edge ${edge.toFixed(2)}:1 and fill ${fill.toFixed(2)}:1 on its background`);
    }
    return problems;
  });
}

/**
 * @pre page has the focus on a control.
 * @post Returns, once the control's transitions are done, its step (data-fl-step, -1 without one), its name and the
 *       best contrast a band of its focus indicator has on the colour around it, drawn on its label where the forms
 *       plugin hides the control.
 */
async function focused(page: Page): Promise<{ step: number; name: string; ratio: number }> {
  const wait = await page.evaluate(() => {
    const m = (window as unknown as { flForms: Measures }).flForms;
    const style = getComputedStyle(m.drawnBy(document.activeElement ?? document.body));
    const times = (list: string) => list.split(',').map((t) => parseFloat(t) * (t.trim().endsWith('ms') ? 1 : 1000));
    return Math.max(0, ...times(style.transitionDuration).map((d, k) => d + (times(style.transitionDelay)[k] ?? 0)));
  });
  await page.waitForTimeout(wait + 50);
  return page.evaluate(() => {
    const m = (window as unknown as { flForms: Measures }).flForms;
    const el = document.activeElement ?? document.body;
    const shown = m.drawnBy(el);
    const outside = m.behind(shown.parentElement);
    return {
      step: el.hasAttribute('data-fl-step') ? Number(el.getAttribute('data-fl-step')) : -1,
      name: (el as HTMLInputElement).name || el.getAttribute('aria-label') || el.textContent?.trim() || el.tagName,
      ratio: Math.max(0, ...m.indicator(shown).map((band) => m.ratio(m.over(band, outside), outside))),
    };
  });
}

/**
 * @pre form is a rendered form; page has no other focus trap.
 * @post Returns, for each press of Tab from the control before the form, the step the focus reached (the control's
 *       place among the form's tabbable controls, or -1 outside it), the controls' count, and each focused control
 *       whose focus indicator, with its transition done, has no band of 3:1 on the colour around it.
 */
async function tabThrough(page: Page, form: Locator): Promise<{ steps: number[]; count: number; faint: string[] }> {
  const count = await form.evaluate((root) => {
    const m = (window as unknown as { flForms: Measures }).flForms;
    const inForm = m.tabbables(root);
    inForm.forEach((el, i) => el.setAttribute('data-fl-step', String(i)));
    const all = m.tabbables(document);
    const before = all[all.indexOf(inForm[0]) - 1];
    (before as HTMLElement | undefined)?.focus();
    return inForm.length;
  });
  const steps: number[] = [];
  const faint: string[] = [];
  for (let i = 0; i < count; i++) {
    await page.keyboard.press('Tab');
    const focus = await focused(page);
    steps.push(focus.step);
    if (focus.step >= 0 && focus.ratio < 3) faint.push(`${focus.name}: focus indicator ${focus.ratio.toFixed(2)}:1`);
  }
  return { steps, count, faint };
}

/**
 * @pre form was submitted empty by keyboard.
 * @post Returns what it misses of 3.3.1, one line each: an invalid field whose error is not referenced, empty, outside
 *       a live region, or not naming the field (its label or its group's legend).
 */
function errorsNamed(form: Locator): Promise<string[]> {
  return form.evaluate((root) => {
    const problems: string[] = [];
    for (const el of root.querySelectorAll<HTMLInputElement>('[aria-invalid="true"]:not([type=hidden])')) {
      const ids = (el.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(Boolean);
      const errors = ids.map((id) => document.getElementById(id)).filter((e): e is HTMLElement => e !== null && (e.textContent ?? '').trim() !== '');
      const names = [el.labels?.[0]?.textContent, el.closest('fieldset')?.querySelector('legend')?.textContent]
        .map((t) => (t ?? '').replace('*', '').replace(/\s+/g, ' ').trim()).filter(Boolean);
      const error = errors.find((e) => e.closest('[aria-live]') !== null);
      if (error === undefined) {
        problems.push(`${el.name}: no error text in a live region among its descriptions (${ids.join(' ') || 'none'})`);
      } else if (!names.some((n) => error.textContent!.includes(n))) {
        problems.push(`${el.name}: «${error.textContent!.trim()}» names none of ${JSON.stringify(names)}`);
      }
    }
    return problems;
  });
}

for (const path of PAGES) {
  for (const width of WIDTHS) {
    const name = path === '/' ? 'home' : path.slice(1);
    test(`${path} at ${width} px: every form labelled, reached by keyboard and naming its errors, under the active Brand`, async ({ page, browserName }) => {
      await page.setViewportSize({ width, height: 900 });
      await page.goto(path);
      await settle(page);
      const count = await page.locator(FORMS).count();
      expect(count, `${path} has a form`).toBeGreaterThan(0);
      // Each form is measured whole (labels, edges, keyboard, errors, axe twice), so each gets the default time.
      test.setTimeout(30_000 * count);
      const findings: Finding[] = [];

      for (let n = 0; n < count; n++) {
        const label = `forms/${name}/${width}/${n}`;
        await test.step(`form ${n}: labels, required and fields`, async () => {
          await page.goto(path);
          await settle(page);
          const form = page.locator(FORMS).nth(n);
          await form.scrollIntoViewIfNeeded();
          expect.soft(await labels(form)).toEqual([]);
          expect.soft(await edges(form)).toEqual([]);
          findings.push(...(await audit(page, `${label}/idle`, { include: [`#${await form.getAttribute('id')}`] })));
        });

        // WebKit's Tab reaches text fields only, as Safari does with macOS «Keyboard navigation» off: the order and the
        // focus indicators are measured in Chromium and Firefox.
        await test.step(`form ${n}: keyboard order and focus`, async () => {
          if (browserName === 'webkit') return;
          const form = page.locator(FORMS).nth(n);
          const { steps, count: controls, faint } = await tabThrough(page, form);
          expect.soft(steps).toEqual([...Array(controls).keys()]);
          expect.soft(faint).toEqual([]);
          const agree = form.locator('input[type=checkbox][required]');
          if ((await agree.count()) > 0) {
            await agree.first().focus();
            await page.keyboard.press('Space');
            await expect(agree.first()).toBeChecked();
          }
        });

        await test.step(`form ${n}: errors by keyboard`, async () => {
          await page.goto(path);
          await settle(page);
          const form = page.locator(FORMS).nth(n);
          const submit = form.locator('button[type=submit]');
          await submit.focus();
          await page.keyboard.press('Enter');
          const invalid = form.locator('[aria-invalid="true"]:not([type=hidden])');
          await expect(invalid.first()).toBeFocused();
          const focus = await focused(page);
          expect.soft(focus.ratio, `${focus.name}: focus indicator in error`).toBeGreaterThanOrEqual(3);
          expect.soft(await errorsNamed(form)).toEqual([]);
          expect.soft(await edges(form)).toEqual([]);
          findings.push(...(await audit(page, `${label}/errors`, { include: [`#${await form.getAttribute('id')}`] })));

          const field = form.locator(`[id="${await invalid.first().getAttribute('id')}"]`);
          await field.focus();
          await page.keyboard.type((await field.getAttribute('type')) === 'email' ? 'visitor@example.com' : 'Ada');
          await expect(field).not.toHaveAttribute('aria-invalid', 'true');
        });
      }
      expect(findings, report(findings)).toEqual([]);
    });
  }
}
