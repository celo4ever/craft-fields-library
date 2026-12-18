import { expect, test, type APIRequestContext, type Page } from '../test';

// Every image the E2E fixture site delivers through a srcset, as a visitor's screen draws it (docs/specs/PERFORMANCE.md
// §4), in each engine: on a phone at 3x, two laptops at 2x and a desktop at 1x, each image's slot (the width the browser
// takes from its `sizes`) covers the width it is drawn at, its box times its own scale (a parallax picture is drawn
// larger than its frame), and the file it loads has the pixels that width needs at the screen's density up to 2x, unless
// the original is narrower. A picture covering a box taller than its `sizes` reckon has them raised by the runtime
// (resources/runtime/HOOKS.md §24): /fixture-hand-off's band over the sample photo, below the first block, requests one
// file of its ladder on each screen, so the raise lands before its request. Read-only: it reads the fixture site's
// pages, logged out, and writes nothing. Videos and their posters are S-video-loop's.

/** The screens, each at a usual height for its width. */
const SCREENS = [
  { name: '390 px at 3x', width: 390, height: 844, dpr: 3 },
  { name: '1280 px at 2x', width: 1280, height: 800, dpr: 2 },
  { name: '1440 px at 2x', width: 1440, height: 900, dpr: 2 },
  { name: '1920 px at 1x', width: 1920, height: 1080, dpr: 1 },
] as const;

type Screen = (typeof SCREENS)[number];

/**
 * The pages the seed makes (tests/e2e/scripts/seed-fixture-site.sh, seed-fixture-content.php) and the site's Home. The
 * pages to check are found from these, the sitemaps and the links they lead to: a page counts when its HTML holds an
 * <img> with a srcset. /fixture-animation always does: a Features card shows the seed's 1600 px JPEG; /fixture-parallax
 * shows it in a Content block whose picture plays Parallax 10% With the scroll.
 */
const SEEDED = ['/', '/area', '/fixture-kit', '/fixture-motion', '/fixture-motions', '/fixture-animation', '/fixture-contact', '/fixture-toc', '/fixture-popup', '/fixture-post', '/fixture-linked', '/fixture-parallax'];

/** The pages a crawl reads at most, and the sitemaps. */
const MAX_PAGES = 150;
const MAX_SITEMAPS = 20;

/**
 * Paths the crawl skips: the CP and its resources, a file, and the guide, which renders the plugin's Markdown, whose
 * images are files and never a Craft asset's srcset.
 */
const SKIPPED = /^\/(admin|cpresources|actions|docs)(\/|$)|\.[a-z0-9]+$/i;

/** How long a shown image has to load. */
const LOAD_MS = 10_000;

let discovered: Promise<string[]> | undefined;

/**
 * @pre href is a link on a page of origin's.
 * @post Returns its path, without query, fragment or a trailing slash; null for another site's link or a SKIPPED path.
 */
function pathOf(href: string, origin: string): string | null {
  let url: URL;
  try {
    url = new URL(href.replaceAll('&amp;', '&'), origin);
  } catch {
    return null;
  }
  const path = url.pathname.length > 1 ? url.pathname.replace(/\/+$/, '') : url.pathname;
  return url.origin === origin && !SKIPPED.test(path) ? path : null;
}

/**
 * @pre request reaches the fixture site at origin.
 * @post Resolves to the paths of its pages whose HTML holds an <img> with a srcset, in the order found: SEEDED, then
 *       the sitemaps' pages (robots.txt's Sitemap lines and /sitemap.xml), then the pages any of them links to, up to
 *       MAX_PAGES pages read.
 */
async function pagesWithSrcset(request: APIRequestContext, origin: string): Promise<string[]> {
  const queue: string[] = [...SEEDED];
  const robots = await request.get('/robots.txt');
  const sitemaps = robots.ok() ? [...(await robots.text()).matchAll(/^sitemap:\s*(\S+)/gim)].map((match) => match[1]) : [];
  sitemaps.push('/sitemap.xml');
  for (let i = 0; i < sitemaps.length && i < MAX_SITEMAPS; i++) {
    // A sitemap gives the site's own URL, which may name another host than the one the specs reach it at.
    const sitemap = new URL(sitemaps[i], origin);
    const response = await request.get(sitemap.pathname + sitemap.search);
    if (!response.ok()) {
      continue;
    }
    for (const [, loc] of (await response.text()).matchAll(/<loc>\s*([^<\s]+)\s*<\/loc>/g)) {
      const url = new URL(loc, origin);
      (url.pathname.endsWith('.xml') ? sitemaps : queue).push(url.pathname);
    }
  }
  const seen = new Set<string>();
  const found: string[] = [];
  while (queue.length > 0 && seen.size < MAX_PAGES) {
    const path = pathOf(queue.shift() as string, origin);
    if (path === null || seen.has(path)) {
      continue;
    }
    seen.add(path);
    const response = await request.get(path);
    if (!response.ok() || !(response.headers()['content-type'] ?? '').includes('text/html')) {
      continue;
    }
    const html = await response.text();
    if (/<img\b[^>]*\ssrcset=/i.test(html)) {
      found.push(path);
    }
    queue.push(...[...html.matchAll(/\shref="([^"]+)"/g)].map((match) => match[1]));
  }
  return found;
}

/**
 * @pre page is open.
 * @post Resolves once its fonts are loaded and its network is quiet.
 */
async function settle(page: Page): Promise<void> {
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
}

/**
 * @pre page has the screen's size and density.
 * @post Returns a line for each image of path's drawn on that screen that fails: not loaded once shown, a slot narrower
 *       than its drawing, or fewer pixels than its drawing needs.
 */
async function failuresOf(page: Page, path: string, screen: Screen): Promise<string[]> {
  await page.goto(path);
  await settle(page);
  // A rem in `sizes` is the initial font size, one in CSS the root's: the slot is measured in CSS, so they must agree.
  const root = await page.evaluate(() => getComputedStyle(document.documentElement).fontSize);
  if (root !== '16px') {
    return [`${path} at ${screen.name}: the root font size is ${root}, so its sizes cannot be measured in CSS`];
  }
  const failures: string[] = [];
  const images = page.locator('img[srcset]');
  for (let i = 0; i < (await images.count()); i++) {
    const image = images.nth(i);
    // Never drawn: hidden on this breakpoint, in a closed popup or a tab not shown.
    if (!(await image.isVisible())) {
      continue;
    }
    // A carousel's slide beside the one shown scrolls its strip, so it loads as a visitor's swipe would load it.
    await image.evaluate((img) => img.scrollIntoView({ block: 'center', inline: 'nearest' }));
    const loaded = await image.evaluate((img: HTMLImageElement, ms) => new Promise<boolean>((resolve) => {
      const done = (): void => resolve(img.complete && img.naturalWidth > 0);
      if (img.complete) {
        done();
        return;
      }
      img.addEventListener('load', done, { once: true });
      img.addEventListener('error', done, { once: true });
      setTimeout(done, ms);
    }), LOAD_MS);
    const where = `${path} at ${screen.name}, ${await image.evaluate((img: HTMLImageElement) => img.dataset.flNode ?? img.getAttribute('src'))}`;
    if (!loaded) {
      failures.push(`${where}: shown, but not loaded within ${LOAD_MS} ms`);
      continue;
    }
    const m = await image.evaluate(async (img: HTMLImageElement) => {
      const style = getComputedStyle(img);
      const px = (value: string): number => parseFloat(value) || 0;
      const frame = style.boxSizing === 'border-box';
      const width = px(style.width) - (frame ? px(style.paddingLeft) + px(style.paddingRight) + px(style.borderLeftWidth) + px(style.borderRightWidth) : 0);
      const height = px(style.height) - (frame ? px(style.paddingTop) + px(style.paddingBottom) + px(style.borderTopWidth) + px(style.borderBottomWidth) : 0);

      // The loaded candidate's file, decoded alone: the <img>'s own natural size is scaled to its slot, and WebKit rounds
      // it to whole pixels (288 × 191 for a 1024 × 682 file), which moves its ratio.
      const file = new Image();
      file.src = img.currentSrc;
      await file.decode().catch(() => undefined);
      const ratio = file.naturalHeight > 0 ? file.naturalWidth / file.naturalHeight : img.naturalWidth / img.naturalHeight;
      const cover = style.objectFit === 'cover';
      // Its own scale draws it that much wider than its box: a parallax motion's picture is drawn larger to hide its
      // travel (BrandMotions::PARALLAX), and a hover zoom at rest is 1.
      const matrix = new DOMMatrixReadOnly(style.transform === 'none' ? undefined : style.transform);
      const scale = Math.hypot(matrix.a, matrix.b);
      const drawn = (cover ? Math.max(width, height * ratio) : width) * scale;

      // The slot: the length of the first entry whose condition matches, 100vw with none (HTML's source size).
      const entries: string[] = [];
      let depth = 0;
      let start = 0;
      for (let i = 0; i < img.sizes.length; i++) {
        const c = img.sizes[i];
        depth += c === '(' ? 1 : c === ')' ? -1 : 0;
        if (c === ',' && depth === 0) {
          entries.push(img.sizes.slice(start, i).trim());
          start = i + 1;
        }
      }
      entries.push(img.sizes.slice(start).trim());
      let length = '100vw';
      for (const entry of entries.filter((e) => e !== '')) {
        // An entry's length is its last word, or, ending in a parenthesis, the function call it closes (calc(…)).
        let at = entry.lastIndexOf(' ') + 1;
        if (entry.endsWith(')')) {
          let open = entry.length - 1;
          for (let level = 0; open >= 0; open--) {
            level += entry[open] === ')' ? 1 : entry[open] === '(' ? -1 : 0;
            if (level === 0) {
              break;
            }
          }
          at = open - (/[a-z-]*$/i.exec(entry.slice(0, open))?.[0].length ?? 0);
        }
        const condition = entry.slice(0, at).trim();
        if (condition === '' || matchMedia(condition).matches) {
          length = entry.slice(at);
          break;
        }
      }
      const probe = document.createElement('div');
      probe.style.cssText = `position: absolute; left: 0; top: 0; visibility: hidden; width: ${length}`;
      document.body.append(probe);
      const slot = CSS.supports('width', length) ? probe.getBoundingClientRect().width : NaN;
      probe.remove();

      const candidates = img.srcset.split(/,\s+/).map((candidate) => candidate.trim().split(/\s+/));
      const widths = candidates.filter(([, descriptor]) => descriptor?.endsWith('w')).map(([url, descriptor]) => ({ url: new URL(url, location.href).href, w: parseInt(descriptor, 10) }));

      return {
        sizes: img.sizes, length, width, height, cover, scale, drawn, slot,
        pixels: file.naturalWidth,
        widest: Math.max(0, ...widths.map((candidate) => candidate.w)),
        chosen: widths.find((candidate) => candidate.url === img.currentSrc)?.w ?? null,
        dpr: devicePixelRatio,
      };
    });
    const r = (n: number): string => String(Math.round(n * 10) / 10);
    const box = `box ${r(m.width)} × ${r(m.height)} px${m.cover ? ', cover' : ''}${m.scale === 1 ? '' : `, scale ${Math.round(m.scale * 1000) / 1000}`}`;
    if (!(m.slot + 1 >= m.drawn)) {
      failures.push(`${where}: slot ${r(m.slot)} px (${m.length}, from sizes «${m.sizes}») < drawn ${r(m.drawn)} px (${box})`);
    }
    const density = Math.min(m.dpr, 2);
    const needed = Math.min(m.widest, Math.ceil(density * m.drawn));
    if (m.widest > 0 && m.pixels < needed) {
      failures.push(`${where}: loaded ${m.pixels} px (the ${m.chosen ?? '?'}w candidate) < needed ${needed} px = min(widest ${m.widest}w, ceil(${density} × drawn ${r(m.drawn)} px)); slot ${r(m.slot)} px, ${box}`);
    }
  }
  return failures;
}

for (const screen of SCREENS) {
  test.describe(screen.name, () => {
    test.use({ viewport: { width: screen.width, height: screen.height }, deviceScaleFactor: screen.dpr, storageState: { cookies: [], origins: [] } });

    test(`every srcset image's slot covers its drawing, and its file has the pixels its drawing needs up to 2x, at ${screen.name}`, async ({ page, request }) => {
      test.setTimeout(600_000);
      const origin = new URL(test.info().project.use.baseURL as string).origin;
      discovered ??= pagesWithSrcset(request, origin);
      const pages = await discovered;
      expect(pages, 'the seeded /fixture-animation renders the ladder of a 1600 px JPEG').toContain('/fixture-animation');
      // Soft, so the measure still runs on the rest: a parallax picture drawn larger than its box is read there.
      expect.soft(pages, 'the seeded /fixture-parallax renders a parallax picture').toContain('/fixture-parallax');

      const failures: string[] = [];
      for (const path of pages) {
        failures.push(...(await failuresOf(page, path, screen)));
      }
      expect(failures, `images that fail on ${pages.join(', ')}`).toEqual([]);
    });

    test(`/fixture-hand-off's band over a picture, which the runtime raises below the first block, requests one file of its ladder, at ${screen.name}`, async ({ page }) => {
      const requested: string[] = [];
      page.on('request', (request) => requested.push(request.url()));
      await page.goto('/fixture-hand-off');
      await settle(page);
      const band = page.locator('section').filter({ has: page.getByRole('heading', { name: 'A band over a picture' }) }).locator('img[data-fl-cover-ratio]');
      await expect(band, 'the band\'s picture carries its file\'s ratio (SlotWidths::of()\'s cover)').toHaveCount(1);
      await band.scrollIntoViewIfNeeded();
      await band.evaluate((img: HTMLImageElement, ms) => new Promise<void>((resolve) => {
        if (img.complete && img.naturalWidth > 0) {
          resolve();
          return;
        }
        img.addEventListener('load', () => resolve(), { once: true });
        img.addEventListener('error', () => resolve(), { once: true });
        setTimeout(resolve, ms);
      }), LOAD_MS);
      await settle(page);
      const ladder = await band.evaluate((img: HTMLImageElement) => img.srcset.split(/,\s+/).map((candidate) => new URL(candidate.trim().split(/\s+/)[0], location.href).href));

      expect(requested.filter((url) => ladder.includes(url)), `its requests among ${ladder.join(', ')}`).toHaveLength(1);
    });
  });
}
