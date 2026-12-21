import { readFileSync } from 'node:fs';
import { expect, test, type Page } from '../test';
import { audit, report } from '../a11y';

// The site's pages under the active Brand, and its user guide (/docs, styled apart from the Brand), as a visitor meets
// them (docs/specs/A11Y.md): each page and width on load,
// then in every state its runtime opens (the phone menu, a FAQ answer, another tab, the carousel's next slide) and with
// its forms' errors shown. Read-only. Runs against the E2E fixture site (tests/e2e/README.md): its kit page carries
// the menu/carousel/tabs/forms content this spec needs, /fixture-motion the moving blocks with their pause controls,
// and /fixture-post a post whose body holds every element the
// rich text styles (tests/e2e/scripts/seed-fixture-content.php); no FAQ (its answer text falls just short of 4.5:1
// under Area's own imported Brand, out of scope here), so that check never opens here.
// The guide's pages, as docs/guide/guide.json declares them: the first of each section, since every guide page is the
// same template over its own text (the release gate in about 40 minutes, the owner's ruling of 2026-12-21); each
// fixture page is a kind of its own.
const GUIDE: { sections: { id: string; pages: { slug: string }[] }[] } = JSON.parse(readFileSync(new URL('../../../docs/guide/guide.json', import.meta.url), 'utf8'));
const PAGES = ['/', '/fixture-kit', '/fixture-motion', '/fixture-post', '/fixture-toc', '/fixture-popup', '/fixture-motions', '/fixture-animation', ...GUIDE.sections.flatMap((section) => section.pages.slice(0, 1).map((page) => `/docs/${section.id}/${page.slug}`))];

const WIDTHS = [375, 1280];

test.use({ actionTimeout: 5_000 });

/**
 * @pre page is open.
 * @post Resolves once its fonts are loaded, its network is quiet and its «When in view» motions have played.
 */
async function settle(page: Page): Promise<void> {
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
  await motionsPlayed(page);
}

/**
 * @pre page is open.
 * @post Every «When in view» motion of the page has played: each [data-fl-motion] element that renders and was not
 *       yet in view was scrolled to the middle of the viewport until the runtime marked it data-fl-in-view
 *       (motion.js), then the page went back to its top; and none still runs a finite animation. axe then measures each text at rest, as a visitor reads
 *       it once it has come in: a text still fading in, or held at its first keyframe below the fold, would read at
 *       a fraction of its colour.
 */
async function motionsPlayed(page: Page): Promise<void> {
  await page.waitForFunction(() => document.querySelector('[data-fl-motion]') === null || document.documentElement.hasAttribute('data-fl-motion-ready'));
  await page.evaluate(async () => {
    const unseen = (): Element[] => [...document.querySelectorAll('[data-fl-motion]:not([data-fl-in-view])')].filter((el) => el.getClientRects().length > 0);
    if (unseen().length === 0) return;
    for (let guard = 0; guard < 100 && unseen().length > 0; guard++) {
      unseen()[0].scrollIntoView({ block: 'center', behavior: 'instant' });
      await new Promise((done) => setTimeout(done, 100));
    }
    window.scrollTo({ top: 0, behavior: 'instant' });
  });
  await page.waitForFunction(() => [...document.querySelectorAll('[data-fl-motion]')].every((el) => {
    const shown = el.getClientRects().length > 0;
    const playing = el.getAnimations({ subtree: true }).some((a) => a.playState === 'running' && Number.isFinite(a.effect?.getComputedTiming().endTime ?? Infinity));
    return (!shown || el.hasAttribute('data-fl-in-view')) && !playing;
  }), undefined, { polling: 100, timeout: 10_000 });
}

// Each state a runtime opens: its name, the widths it exists at (all when omitted), and how a visitor reaches it;
// open() answers false when the page has no such state.
const STATES: ReadonlyArray<{ name: string; widths?: number[]; open: (page: Page) => Promise<boolean> }> = [
  {
    name: 'menu',
    widths: [375],
    open: async (page) => {
      const toggle = page.locator('button[data-fl-toggle][aria-controls$="-menu"]').first();
      if (!(await toggle.isVisible())) return false;
      await toggle.click();
      await expect(toggle).toHaveAttribute('aria-expanded', 'true');
      return true;
    },
  },
  {
    name: 'faq',
    open: async (page) => {
      const toggle = page.locator('[data-fl-faq-toggle]').first();
      if ((await toggle.count()) === 0) return false;
      await toggle.scrollIntoViewIfNeeded();
      await toggle.click();
      await expect(toggle).toHaveAttribute('aria-expanded', 'true');
      return true;
    },
  },
  {
    name: 'tab',
    open: async (page) => {
      let opened = false;
      for (const group of await page.locator('[data-fl-tabs]').all()) {
        const trigger = group.locator('[data-fl-tab="2"]:visible, [data-fl-tab-header="2"]:visible').first();
        if ((await trigger.count()) === 0) continue;
        await trigger.scrollIntoViewIfNeeded();
        await trigger.hover();
        await trigger.click();
        opened = true;
      }
      return opened;
    },
  },
  {
    name: 'carousel',
    open: async (page) => {
      const next = page.locator('[data-fl-carousel] [data-fl-carousel-control="next"]').first();
      if ((await next.count()) === 0 || !(await next.isVisible())) return false;
      await next.scrollIntoViewIfNeeded();
      await next.click();
      return true;
    },
  },
  {
    // The first popup a link on the page opens (docs/specs/POPUPS.md), open as a modal over the page.
    name: 'popup',
    open: async (page) => {
      const id = await page.evaluate(() => [...document.querySelectorAll('a[href^="#"]')].map((a) => (a.getAttribute('href') ?? '').slice(1)).find((id) => document.getElementById(id)?.matches('dialog[data-fl-popup]')) ?? null);
      if (id === null) return false;
      await page.locator(`a[href="#${id}"]`).first().click();
      await expect(page.locator(`dialog[id="${id}"]`)).toHaveAttribute('data-fl-open', '');
      return true;
    },
  },
  {
    // Every form submitted empty: its errors and message on whatever background its section gives it. The browser's
    // validation stops each one, so nothing is sent.
    name: 'forms',
    open: async (page) => {
      const forms = page.locator('form[data-formie-form]');
      const count = await forms.count();
      for (let n = 0; n < count; n++) {
        await forms.nth(n).locator('button[type=submit]').click();
        await expect(forms.nth(n).locator('[aria-invalid="true"]').first()).toBeAttached();
      }
      return count > 0;
    },
  },
];

for (const path of PAGES) {
  for (const width of WIDTHS) {
    const name = path === '/' ? 'home' : path.slice(1);
    test(`${path} at ${width} px meets WCAG 2.2 AA under the active Brand, on load and in every state its runtime opens`, async ({ page }) => {
      // Each audit, on load and in each state, loads the page again and measures it whole, so each gets the default time.
      test.setTimeout(30_000 * (STATES.length + 1));
      await page.setViewportSize({ width, height: 900 });
      // A missing page would be audited as its error page, and pass.
      expect((await page.goto(path))?.status()).toBe(200);
      await settle(page);
      const remaining = [...(await audit(page, `site/${name}/${width}/load`))];
      for (const state of STATES) {
        if (state.widths !== undefined && !state.widths.includes(width)) continue;
        await page.goto(path);
        await settle(page);
        if (!(await state.open(page))) continue;
        await page.waitForTimeout(400);
        await motionsPlayed(page);
        remaining.push(...(await audit(page, `site/${name}/${width}/${state.name}`)));
      }
      expect(remaining, report(remaining)).toEqual([]);
    });
  }
}
