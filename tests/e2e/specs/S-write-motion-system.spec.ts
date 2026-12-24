import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { expect, test, type Locator, type Page } from '../test';
import { siteRoot } from '../site';
import { watchConsole } from '../console-errors';

// The Brand's motion system (docs/specs/MOTION-SYSTEM.md §5–§7, resources/runtime/HOOKS.md §19, §25–§27) on the fixture
// site's /fixture-motion-system: a Hero first, then the Sections features, pricing and faq, which the header's menu links
// to (as does its link to /fixture-contact, the page a link to the page being viewed is checked on). With every choice
// on Auto nothing of the system is drawn; then six pick sets, which together hold every option of
// the eight choices (read from tests/fixtures/brand/motion-system-css.json, which MotionSystemTest writes from the code),
// each render and play: what moves is a transition or an animation the system started, at the rhythm's duration, and
// ends in place. One set also follows the current menu link, the wheel's glide and its limits, and reduced motion.
// WRITES: it saves the Brand to a file, then for each set loads the saved Brand with that set's choices and builds the
// CSS, and at the end loads the saved Brand back and builds again, which rewrites Project Config and _fl-brand.css as
// they were. Run it between `db.sh snapshot` and `restore`. Not serial, so one failing check leaves the others to run:
// a failure ends the worker, whose afterAll loads the saved Brand back, and the next one saves it and loads its set
// again.
test.describe.configure({ timeout: 180_000 });

const PAGE = '/fixture-motion-system';
const WORK = 'storage/fields-library/motion-system';
const BRAND_CSS = 'src/css/_fl-brand.css';
const PHRASE = 'Motion that follows the Brand';
const WORD = 'periwinkle';
const CHOICES = ['rhythm', 'navHover', 'titleEntrance', 'scrollIndicator', 'scrollPace', 'listHover', 'scrollReveal', 'viewTransition'] as const;
type Choice = (typeof CHOICES)[number];
type Picks = Record<Choice, string>;

// Every option of every choice, and each rhythm's values, as the code writes them.
const CASES: { name: string; motionSystem: Record<string, string>; css: string }[] = JSON.parse(
  readFileSync(new URL('../../fixtures/brand/motion-system-css.json', import.meta.url), 'utf8'),
).cases;
const OPTIONS = new Map<Choice, string[]>(CHOICES.map((choice) => [choice, CASES.filter((c) => Object.keys(c.motionSystem).length === 1 && choice in c.motionSystem).map((c) => c.motionSystem[choice])]));
/**
 * @pre css is a case's CSS, whose :root rule writes every value's variable.
 * @post Returns the value written for --fl-sys-<name>.
 */
function variable(css: string, name: string): string {
  const found = new RegExp(`--fl-sys-${name}: ([^;]+);`).exec(css);
  if (!found) throw new Error(`no --fl-sys-${name} in the fixture's CSS`);
  return found[1];
}
const rhythm = (name: string): string => CASES.find((c) => c.name === `rhythm ${name}`)!.css;
/** @post Returns a CSS time (600ms, 0.6s) in ms. */
const toMs = (time: string): number => Number.parseFloat(time) * (time.trim().endsWith('ms') ? 1 : 1000);
const ms = (css: string, name: string): number => toMs(variable(css, name));
const seconds = (value: number): string => `${value / 1000}s`;
/** @post Whether a computed transform leaves its element in place: none, or the identity a finished animation keeps. */
const inPlace = (transform: string): boolean => transform === 'none' || transform === 'matrix(1, 0, 0, 1, 0, 0)';
/** @post Whether a computed clip-path clips nothing: none, or the inset(0) a finished clip animation keeps. */
const unclipped = (clip: string): boolean => clip === 'none' || /^inset\(0(px|%)?\)$/.test(clip);
/** @post Whether one of entries ran with duration among its (comma-listed) durations. */
const ran = (entries: Played[], duration: string): boolean => entries.some((p) => p.duration.split(', ').includes(duration));

const SETS: Picks[] = [
  { rhythm: 'soft', navHover: 'underline', titleEntrance: 'chars', scrollIndicator: 'hairline', scrollPace: 'inertia', listHover: 'dim', scrollReveal: 'zoom', viewTransition: 'fade' },
  { rhythm: 'quiet', navHover: 'centerline', titleEntrance: 'words', scrollIndicator: 'bar', scrollPace: 'smooth', listHover: 'tint', scrollReveal: 'rise', viewTransition: 'slide' },
  { rhythm: 'lively', navHover: 'dot', titleEntrance: 'rise', scrollIndicator: 'rail', scrollPace: 'instant', listHover: 'slide', scrollReveal: 'fade', viewTransition: 'curtain' },
  { rhythm: 'crisp', navHover: 'invert', titleEntrance: 'clip', scrollIndicator: 'percent', scrollPace: 'inertia', listHover: 'none', scrollReveal: 'scrub', viewTransition: 'instant' },
  { rhythm: 'soft', navHover: 'opacity', titleEntrance: 'fade', scrollIndicator: 'none', scrollPace: 'smooth', listHover: 'dim', scrollReveal: 'none', viewTransition: 'fade' },
  { rhythm: 'quiet', navHover: 'roll', titleEntrance: 'chars', scrollIndicator: 'bar', scrollPace: 'instant', listHover: 'tint', scrollReveal: 'zoom', viewTransition: 'slide' },
];
// The menu links whose Brand rule draws the current one (§7.4).
const DRAWS_CURRENT = ['underline', 'centerline', 'dot', 'invert'];

/**
 * @pre DDEV runs the site.
 * @post Runs `ddev <args>` in the site, with input on its standard input, and returns what it printed; throws when it
 *       fails.
 */
function ddev(args: string[], input?: string): string {
  return execFileSync('ddev', args, { cwd: siteRoot, encoding: 'utf8', stdio: 'pipe', input, maxBuffer: 64 * 1024 * 1024 });
}

/**
 * @pre saved is the Brand file brand/save wrote; picks names an option of each choice.
 * @post The site's Brand is saved's with picks as its motion system and no set values, and its CSS is built.
 */
function load(saved: { brand: Record<string, unknown> }, picks: Partial<Picks>, name: string): void {
  const file = structuredClone(saved);
  file.brand.motionSystem = picks;
  delete file.brand.motionValues;
  ddev(['exec', 'bash', '-c', `cat > ${WORK}/${name}.json`], JSON.stringify(file));
  ddev(['craft', 'fields-library/brand/load', `${WORK}/${name}.json`]);
  ddev(['npm', 'run', 'build']);
}

// Each animation the system starts and each transition it runs, as the page records them from its first script on, and
// the transition the next page reveals itself with.
interface Played { kind: string; name: string; pseudo: string; classes: string; layer: string; label: string; duration: string }
/** @post The page records into window.__flPlayed, and the view transition it reveals itself with into window.__flReveal. */
function record(): void {
  const played: Played[] = [];
  Object.assign(window, { __flPlayed: played, __flReveal: 'unknown' });
  for (const kind of ['animationstart', 'transitionrun'] as const) {
    document.addEventListener(kind, (event) => {
      const target = event.target as Element;
      const pseudo = (event as AnimationEvent | TransitionEvent).pseudoElement;
      const style = getComputedStyle(target, pseudo || null);
      const name = event instanceof AnimationEvent ? event.animationName : (event as TransitionEvent).propertyName;
      // The role element an event belongs to (roll's layers move inside their link), named by its visible text.
      const label = (node: Element): string => {
        const host = node.closest('[class*="fl-role-"]') ?? node;
        return (host.getAttribute('aria-label') ?? (host.querySelector('[data-fl-fx-layer="out"]') ?? host).textContent ?? '').trim().slice(0, 40);
      };
      // A transition's own duration: the one listed at its property's place in transition-property (or at all's).
      const own = (): string => {
        const properties = style.transitionProperty.split(', ');
        const durations = style.transitionDuration.split(', ');
        const at = properties.lastIndexOf(name) >= 0 ? properties.lastIndexOf(name) : properties.lastIndexOf('all');
        return at >= 0 ? durations[at % durations.length] : style.transitionDuration;
      };
      played.push({
        kind,
        name,
        pseudo,
        classes: target.getAttribute('class') ?? '',
        layer: target.getAttribute('data-fl-fx-layer') ?? '',
        label: label(target),
        duration: kind === 'animationstart' ? style.animationDuration : own(),
      });
    }, true);
  }
  // Whether the leaving page opted in and started a view transition (its pageswap), read again on
  // the next page from sessionStorage.
  const optedIn = (): boolean => {
    const rules = (list: CSSRuleList): CSSRule[] => [...list].flatMap((rule) => [rule, ...('cssRules' in rule ? rules((rule as CSSGroupingRule).cssRules) : [])]);
    return [...document.styleSheets].some((sheet) => { try { return rules(sheet.cssRules).some((rule) => rule.cssText.startsWith('@view-transition')); } catch { return false; } });
  };
  addEventListener('pageswap', (event) => {
    const transition = (event as Event & { viewTransition?: unknown }).viewTransition;
    sessionStorage.setItem('fl-e2e-swap', JSON.stringify({ transition: Boolean(transition), optedIn: optedIn() }));
  });
  addEventListener('pagereveal', (event) => {
    Object.assign(window, { __flSwap: JSON.parse(sessionStorage.getItem('fl-e2e-swap') ?? '{}') });
    const transition = (event as Event & { viewTransition?: { ready: Promise<void> } | null }).viewTransition;
    Object.assign(window, { __flReveal: transition ? 'transition' : 'none' });
    transition?.ready.then(() => {
      const names = document.getAnimations().filter((a) => (a.effect as KeyframeEffect | null)?.pseudoElement?.startsWith('::view-transition')).map((a) => (a as CSSAnimation).animationName);
      Object.assign(window, { __flReveal: names.join(' ') || 'transition' });
    }, () => {});
  });
}

/**
 * @pre page records (record()).
 * @post Returns what the system played on the page so far, its animations' and transitions' names starting fl-sys- or
 *       on a role class.
 */
async function played(page: Page): Promise<Played[]> {
  return page.evaluate(() => (window as unknown as { __flPlayed: Played[] }).__flPlayed);
}

/**
 * @pre The fixture site is seeded.
 * @post page shows /fixture-motion-system from its top, its runtime run.
 */
async function open(page: Page, width = 1600): Promise<void> {
  await page.setViewportSize({ width, height: 1000 });
  await page.goto(PAGE);
  await page.waitForFunction(() => document.documentElement.hasAttribute('data-fl-motion-ready'));
}

/** @post Returns the header's desktop menu link labelled label. */
function navLink(page: Page, label: string): Locator {
  // By its accessible name, which roll's hidden copy of the text (fx.js's in layer) leaves out.
  return page.locator('[data-fl-nav]').getByRole('link', { name: label, exact: true }).and(page.locator('.fl-role-nav-link'));
}

/**
 * @pre element is attached.
 * @post Returns the first two numbers of its (or its pseudo's) computed transform matrix: its x and y scale, 1 for none.
 */
async function scale(element: Locator, pseudo: string | null = null): Promise<[number, number]> {
  return element.evaluate((node, which) => {
    const transform = getComputedStyle(node, which).transform;
    if (transform === 'none') return [1, 1];
    const m = transform.match(/matrix\(([^)]+)\)/)![1].split(',').map(Number);
    return [m[0], m[3]];
  }, pseudo);
}

/**
 * @pre element is attached.
 * @post Returns its computed transform's translation, [0, 0] for none.
 */
async function shift(element: Locator): Promise<[number, number]> {
  return element.evaluate((node) => {
    const transform = getComputedStyle(node).transform;
    if (transform === 'none') return [0, 0];
    const m = transform.match(/matrix\(([^)]+)\)/)![1].split(',').map(Number);
    return [m[4], m[5]];
  });
}

/**
 * @pre element is attached; name is a custom property that holds a colour on it.
 * @post Returns that colour as the element's property (color or background-color) would compute it: a probe child set
 *       to var(name) reads it, then leaves.
 */
async function colour(element: Locator, name: string, property: 'color' | 'background-color'): Promise<string> {
  return element.evaluate((node, [variable, prop]) => {
    const probe = document.createElement('span');
    probe.style.setProperty(prop, `var(${variable})`);
    node.append(probe);
    const value = getComputedStyle(probe).getPropertyValue(prop);
    probe.remove();
    return value;
  }, [name, property] as const);
}

const style = (element: Locator, property: string, pseudo: string | null = null): Promise<string> =>
  element.evaluate((node, [name, which]) => getComputedStyle(node, which).getPropertyValue(name), [property, pseudo] as const);

/** @post Returns each element's visible name, as record() labels what it plays. */
const labels = (elements: Locator): Promise<string[]> =>
  elements.evaluateAll((all) => all.map((node) => (node.getAttribute('aria-label') ?? (node.querySelector('[data-fl-fx-layer="out"]') ?? node).textContent ?? '').trim().slice(0, 40)));
/** @post Whether entries hold, for each of names, a transition of property at duration. */
const each = (entries: Played[], names: string[], property: string, duration: string): string[] =>
  names.filter((name) => !entries.some((p) => p.kind === 'transitionrun' && p.label === name && p.name === property && p.duration === duration));

/** @post The pointer rests on the page's top left corner, over no link or item. */
async function rest(page: Page): Promise<void> {
  await page.mouse.move(2, 2);
}

/**
 * @pre page shows a page tall enough to scroll.
 * @post The page stands at y and every scroll has settled.
 */
async function scrollTo(page: Page, y: number): Promise<void> {
  await page.evaluate((top) => window.scrollTo({ top, behavior: 'instant' }), y);
  const target = await page.evaluate((top) => Math.min(top, document.documentElement.scrollHeight - innerHeight), y);
  // WebKit scrolls to whole pixels, so a fractional target is reached within one.
  await expect.poll(async () => Math.abs((await page.evaluate(() => window.scrollY)) - target)).toBeLessThan(1);
}

/**
 * @pre page records; the pointer stands over the page.
 * @post Turns the wheel by dy over the page and returns, for the next 2 s, the page's scroll each frame and whether the
 *       wheel was prevented (a listener on window, the last the wheel reaches).
 */
async function wheel(page: Page, dy: number): Promise<{ samples: number[]; prevented: boolean }> {
  await page.evaluate(() => {
    const state = { samples: [] as number[], prevented: false };
    Object.assign(window, { __flWheel: state });
    addEventListener('wheel', (event) => { state.prevented ||= event.defaultPrevented; }, { passive: true });
    const start = performance.now();
    const tick = (): void => {
      state.samples.push(scrollY);
      if (performance.now() - start < 2000) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  });
  await page.mouse.wheel(0, dy);
  await page.waitForTimeout(2100);
  return page.evaluate(() => (window as unknown as { __flWheel: { samples: number[]; prevented: boolean } }).__flWheel);
}

let saved: { brand: Record<string, unknown> };

test.beforeAll(() => {
  ddev(['exec', 'mkdir', '-p', WORK]);
  ddev(['craft', 'fields-library/brand/save', `${WORK}/saved.json`]);
  saved = JSON.parse(ddev(['exec', 'cat', `${WORK}/saved.json`]));
  expect(saved.brand.motionSystem ?? {}, "the fixture's Brand picks no motion system, so Auto is the saved Brand").toEqual({});
});

test.afterAll(() => {
  ddev(['craft', 'fields-library/brand/load', `${WORK}/saved.json`]);
  ddev(['npm', 'run', 'build']);
});

test('the pick sets hold every option of every choice', () => {
  for (const choice of CHOICES) {
    expect(OPTIONS.get(choice)!.length, `the fixture lists ${choice}'s options`).toBeGreaterThan(0);
    expect([...new Set(SETS.map((set) => set[choice]))].sort(), choice).toEqual([...OPTIONS.get(choice)!].sort());
  }
});

test.describe('every choice on Auto, the saved Brand', () => {
  test('draws nothing of the system: no indicator, no current link, no split headline, no rule on a role', async ({ page }) => {
    await open(page);
    await expect(navLink(page, 'Features'), 'the header links to its Sections: reset and seed the fixture site').toHaveAttribute('href', /\/fixture-motion-system#features$/);
    await expect(navLink(page, 'Pricing'), 'the header links to its Sections: reset and seed the fixture site').toHaveAttribute('href', /\/fixture-motion-system#pricing$/);
    expect(await page.evaluate(() => document.documentElement.scrollHeight / innerHeight), 'the page scrolls more than four viewports').toBeGreaterThan(4);
    await expect(page.locator('.fl-sys-progress')).toHaveCount(0);
    await expect(page.locator('[data-fl-current]')).toHaveCount(0);
    await expect(page.locator('.fl-sys-split')).toHaveCount(0);
    expect(ddev(['exec', 'cat', BRAND_CSS])).not.toContain('fl-role-');
  });
});

for (const [index, picks] of SETS.entries()) {
  const timing = rhythm(picks.rhythm);
  const navMs = ms(timing, 'nav');
  test.describe(`pick set ${index + 1}: ${CHOICES.map((choice) => picks[choice]).join(', ')}`, () => {
    let css = '';
    test.beforeAll(() => {
      load(saved, picks, `set-${index + 1}`);
      css = ddev(['exec', 'cat', BRAND_CSS]);
    });
    test.beforeEach(async ({ page }) => {
      await page.addInitScript(record);
    });

    test(`rhythm ${picks.rhythm}: the root carries its values`, async ({ page }) => {
      await open(page);
      const root = page.locator('html');
      for (const name of ['nav', 'enter', 'leave', 'frame']) expect(toMs(await style(root, `--fl-sys-${name}`)), name).toBe(ms(timing, name));
      for (const name of ['dim', 'shift']) expect(Number.parseFloat(await style(root, `--fl-sys-${name}`)), name).toBe(Number.parseFloat(variable(timing, name)));
    });

    test(`navHover ${picks.navHover}: a menu link answers the pointer as the choice draws it, and plays`, async ({ page }) => {
      await open(page);
      await rest(page);
      const link = navLink(page, 'Contact');
      const other = navLink(page, 'Home');
      const pricing = navLink(page, 'Pricing');
      // The menu link to the Section in view is current: the one to #pricing once the page stands there.
      const toPricing = async (): Promise<void> => {
        await page.locator('#pricing').evaluate((section) => window.scrollTo({ top: section.getBoundingClientRect().top + scrollY - 150, behavior: 'instant' }));
        await expect(pricing).toHaveAttribute('aria-current', 'true');
      };
      if (DRAWS_CURRENT.includes(picks.navHover)) await expect(page.locator('[data-fl-nav] .fl-role-nav-link[data-fl-current]').first()).toBeAttached();
      else await expect(page.locator('[data-fl-current]')).toHaveCount(0);
      switch (picks.navHover) {
        case 'underline':
        case 'centerline':
        case 'dot': {
          const flat = picks.navHover === 'dot' ? [0, 0] : [0, 1];
          expect(await scale(link, '::after')).toEqual(flat);
          await link.hover();
          await expect.poll(() => scale(link, '::after')).toEqual([1, 1]);
          const box = (await link.boundingBox())!;
          if (picks.navHover === 'dot') {
            expect(await style(link, 'width', '::after')).toBe('4px');
            expect(await style(link, 'border-radius', '::after')).toBe('50%');
          } else {
            expect(await style(link, 'height', '::after')).toBe(picks.navHover === 'underline' ? '2px' : '1.5px');
            const originX = Number.parseFloat((await style(link, 'transform-origin', '::after')).split(' ')[0]);
            expect(originX).toBeCloseTo(picks.navHover === 'underline' ? 0 : box.width / 2, 0);
          }
          expect(ran((await played(page)).filter((p) => p.pseudo === '::after' && p.name === 'transform' && p.classes.includes('fl-role-nav-link')), seconds(navMs)), 'the line transitioned at the rhythm').toBe(true);
          await rest(page);
          await toPricing();
          await expect.poll(() => scale(pricing, '::after'), { message: 'the current link is drawn as hovered' }).toEqual([1, 1]);
          break;
        }
        case 'invert': {
          // Every menu link, whatever its preset's own hover, turns to the ink block with paper text at the rhythm.
          const links = page.locator('[data-fl-nav] .fl-role-nav-link');
          const names = await labels(links);
          const invertMs = ms(timing, 'invert');
          for (const [i, name] of names.entries()) {
            const one = links.nth(i);
            expect(await style(one, 'padding'), name).toBe(variable(timing, 'block-padding'));
            const ink = await colour(one, '--fl-sys-ink', 'background-color');
            const paper = await colour(one, '--fl-sys-paper', 'color');
            await one.hover();
            await page.waitForTimeout(invertMs + 100);
            expect(await style(one, 'background-color'), `${name}: the ink block`).toBe(ink);
            expect(await style(one, 'color'), `${name}: its text the paper`).toBe(paper);
            await rest(page);
          }
          const runs = await played(page);
          expect(each(runs, names, 'background-color', seconds(invertMs)), 'links whose block did not ease in at the rhythm').toEqual([]);
          expect(each(runs, names, 'color', seconds(invertMs)), 'links whose text did not ease at the rhythm').toEqual([]);
          await page.waitForTimeout(invertMs + 100);
          await toPricing();
          await expect.poll(() => style(pricing, 'background-color'), { message: 'the current link is drawn as hovered' }).toBe(await colour(pricing, '--fl-sys-ink', 'background-color'));
          expect(await style(pricing, 'color')).toBe(await colour(pricing, '--fl-sys-paper', 'color'));
          break;
        }
        case 'opacity': {
          // Every other menu link dims to --fl-sys-dim at the rhythm; the hovered one's own colour keeps easing.
          const links = page.locator('[data-fl-nav] .fl-role-nav-link');
          const others = (await labels(links)).filter((name) => name !== 'Contact');
          await link.hover();
          await expect.poll(async () => Number.parseFloat(await style(other, 'opacity'))).toBeCloseTo(Number.parseFloat(variable(timing, 'dim')), 2);
          await page.waitForTimeout(navMs + 100);
          const opacities = await links.evaluateAll((all) => all.map((node) => Number.parseFloat(getComputedStyle(node).opacity)));
          const names = await labels(links);
          for (const [i, name] of names.entries()) {
            if (name === 'Contact') expect(opacities[i], name).toBe(1);
            else expect(opacities[i], `${name} dims`).toBeCloseTo(Number.parseFloat(variable(timing, 'dim')), 2);
          }
          expect(each(await played(page), others, 'opacity', seconds(navMs)), 'links that did not dim at the rhythm').toEqual([]);
          expect((await style(link, 'transition-property')).split(', '), 'its colour still eases').toEqual(expect.arrayContaining(['opacity', 'color']));
          break;
        }
        case 'roll': {
          await expect(link).toHaveClass(/\bfx-text-swap\b/);
          const out = link.locator(':scope > [data-fl-fx-layer="out"]');
          const into = link.locator(':scope > [data-fl-fx-layer="in"]');
          await expect(out).toHaveText('Contact');
          await expect(into).toHaveText('Contact');
          const height = (await link.boundingBox())!.height;
          expect((await shift(into))[1]).toBeCloseTo(height, 0);
          await link.hover();
          await expect.poll(async () => (await shift(into))[1]).toBeCloseTo(0, 1);
          await expect.poll(async () => (await shift(out))[1]).toBeCloseTo(-height, 0);
          expect(ran((await played(page)).filter((p) => p.name === 'transform' && p.layer !== ''), seconds(navMs)), 'both layers rolled at the rhythm').toBe(true);
          break;
        }
        default:
          throw new Error(`no check for navHover ${picks.navHover}`);
      }
    });

    test(`titleEntrance ${picks.titleEntrance}: the headline enters at first paint, named by its whole phrase, and ends in place`, async ({ page }) => {
      await open(page);
      const heading = page.getByRole('heading', { level: 1 });
      await expect(heading).toHaveAccessibleName(PHRASE);
      const headline = page.locator('.fl-role-headline').first();
      await expect(headline, 'the first block plays its headline at first paint, with no hook').not.toHaveAttribute('data-fl-motion');
      const split = picks.titleEntrance === 'chars' || picks.titleEntrance === 'words';
      await expect(headline.locator('.fl-sys-split')).toHaveCount(split ? 1 : 0);
      if (split) {
        await expect(headline.locator('.fl-sys-split')).toHaveAttribute('aria-hidden', 'true');
        await expect(headline.locator('.fl-sys-sr')).toHaveText(PHRASE);
        const pieces = headline.locator(picks.titleEntrance === 'chars' ? '.fl-sys-c' : '.fl-sys-w');
        const count = picks.titleEntrance === 'chars' ? PHRASE.replace(/\s/g, '').length : PHRASE.split(/\s+/).length;
        await expect(pieces).toHaveCount(count);
        expect(await pieces.evaluateAll((all) => all.map((piece) => (piece as HTMLElement).style.getPropertyValue('--fl-sys-i')))).toEqual([...Array(count).keys()].map(String));
        if (picks.titleEntrance === 'words') await expect(headline.locator('.fl-sys-c')).toHaveCount(0);
        await expect.poll(async () => (await played(page)).filter((p) => p.kind === 'animationstart' && p.name === 'fl-sys-up' && p.duration === seconds(ms(timing, 'enter'))).length).toBe(count);
        await expect.poll(() => pieces.evaluateAll((all) => all.map((piece) => `${getComputedStyle(piece).opacity} ${getComputedStyle(piece).transform}`)).then((ends) => ends.filter((end) => !/^1 (none|matrix\(1, 0, 0, 1, 0, 0\))$/.test(end))), { message: 'every piece ends shown and in place' }).toEqual([]);
      } else {
        const name = picks.titleEntrance === 'clip' ? 'fl-sys-clip' : 'fl-sys-up';
        await expect.poll(async () => (await played(page)).filter((p) => p.kind === 'animationstart' && p.name === name && p.classes.includes('fl-role-headline')).map((p) => p.duration)).toEqual([seconds(ms(timing, 'enter'))]);
        // The end state, polled whole: an animation's play state is no sure sign it has ended (WebKit lists none
        // mid-way), and clip holds its opacity at 1 while it moves and unclips.
        await expect.poll(async () => {
          const [opacity, transform, clip] = await Promise.all([style(headline, 'opacity'), style(headline, 'transform'), style(headline, 'clip-path')]);
          return [opacity === '1' ? '' : `opacity ${opacity}`, inPlace(transform) ? '' : `transform ${transform}`, unclipped(clip) ? '' : `clip-path ${clip}`].filter(Boolean);
        }, { message: 'the headline ends shown, in place and unclipped' }).toEqual([]);
      }
    });

    test(`scrollIndicator ${picks.scrollIndicator}: drawn after the header, hidden from assistive technology, it measures the page's scroll`, async ({ page }) => {
      await open(page);
      const indicator = page.locator('.fl-sys-progress');
      if (picks.scrollIndicator === 'none') {
        await expect(indicator).toHaveCount(0);
        return;
      }
      await expect(indicator).toHaveCount(1);
      await expect(indicator).toHaveAttribute('aria-hidden', 'true');
      await expect(indicator).toHaveAttribute('data-fl-scroll-progress', '');
      expect(await indicator.evaluate((node) => {
        const header = document.querySelector('[data-fl-nav]');
        return header !== null && (header.compareDocumentPosition(node) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0 && !header.contains(node);
      }), 'after the header').toBe(true);
      expect(await style(indicator, 'position')).toBe('fixed');
      const measure = (): Promise<string> => indicator.evaluate((node) => (node as HTMLElement).style.getPropertyValue('--fl-scroll-progress'));
      await expect.poll(measure).toBe('0.0000');
      const text = indicator.locator('[data-fl-scroll-percent]');
      if (picks.scrollIndicator === 'percent') await expect(text).toHaveText('00%');
      await scrollTo(page, 1e6);
      await expect.poll(measure).toBe('1.0000');
      const fill = indicator.locator('.fl-sys-progress-fill');
      switch (picks.scrollIndicator) {
        case 'hairline':
          expect(await style(indicator, 'height')).toBe('1px');
          await expect.poll(async () => (await scale(fill))[0]).toBeCloseTo(1, 3);
          break;
        case 'bar':
          expect(await style(indicator, 'height')).toBe(variable(timing, 'progress'));
          await expect.poll(async () => (await scale(fill))[0]).toBeCloseTo(1, 3);
          break;
        case 'rail':
          expect(await style(indicator, 'width')).toBe(variable(timing, 'rail-width'));
          expect(await style(indicator, 'height')).toBe(variable(timing, 'rail-height'));
          await expect.poll(async () => (await scale(fill))[1]).toBeCloseTo(1, 3);
          await page.setViewportSize({ width: 767, height: 1000 });
          await expect(indicator, 'the rail is hidden below md').toBeHidden();
          break;
        case 'percent':
          await expect(text).toHaveText('100%');
          break;
        default:
          throw new Error(`no check for scrollIndicator ${picks.scrollIndicator}`);
      }
    });

    test(`scrollPace ${picks.scrollPace}: the wheel ${picks.scrollPace === 'instant' ? 'is the browser\'s' : 'glides over several frames'}`, async ({ page }) => {
      await open(page);
      const pace = (await style(page.locator('html'), '--fl-sys-pace')).trim();
      if (picks.scrollPace === 'instant') expect(pace).toBe('');
      else expect(Number.parseFloat(pace), `--fl-sys-pace ${pace}`).toBe(Number.parseFloat(variable(timing, `pace-${picks.scrollPace}`)));
      await page.mouse.move(800, 600);
      const { samples, prevented } = await wheel(page, 600);
      expect(prevented, 'the wheel is prevented only by a glide').toBe(picks.scrollPace !== 'instant');
      expect(Math.abs(samples.at(-1)! - 600), `the page came to rest 600 px down: ${samples.at(-1)}`).toBeLessThan(1);
      if (picks.scrollPace !== 'instant') {
        const between = new Set(samples.filter((y) => y > 1 && y < 599));
        expect(between.size, `the page moved through several frames: ${samples.join(' ')}`).toBeGreaterThanOrEqual(4);
      }
    });

    test(`listHover ${picks.listHover}: an item of a list answers the pointer as the choice draws it`, async ({ page }) => {
      await open(page);
      const items = page.locator('#features .fl-role-item');
      await expect(items).toHaveCount(3);
      await items.first().scrollIntoViewIfNeeded();
      await rest(page);
      const before = { bg: await style(items.first(), 'background-color'), transform: await style(items.first(), 'transform') };
      await items.first().hover();
      const on = (p: Played): boolean => p.kind === 'transitionrun' && p.classes.includes('fl-role-item');
      switch (picks.listHover) {
        case 'dim': {
          const names = await labels(items);
          await expect.poll(async () => Number.parseFloat(await style(items.nth(1), 'opacity'))).toBeCloseTo(Number.parseFloat(variable(timing, 'dim')), 2);
          await page.waitForTimeout(navMs + 100);
          expect(await style(items.first(), 'opacity')).toBe('1');
          for (const i of [1, 2]) expect(Number.parseFloat(await style(items.nth(i), 'opacity')), `${names[i]} dims`).toBeCloseTo(Number.parseFloat(variable(timing, 'dim')), 2);
          expect(each(await played(page), names.slice(1), 'opacity', seconds(navMs)), 'items that did not dim at the rhythm').toEqual([]);
          break;
        }
        case 'tint': {
          // Every item, whatever its preset's own background, takes --fl-sys-surface at the rhythm.
          const names = await labels(items);
          for (const [i, name] of names.entries()) {
            const one = items.nth(i);
            await rest(page);
            const surface = await colour(one, '--fl-sys-surface', 'background-color');
            const plain = await style(one, 'background-color');
            await one.hover();
            test.info().annotations.push({ type: 'tint', description: JSON.stringify({ name, plain, surface, hovered: await one.evaluate((node) => node.matches(':hover')) }) });
            await expect.poll(() => style(one, 'background-color'), { message: `${name}: the surface` }).toBe(surface);
          }
          expect(each(await played(page), names, 'background-color', seconds(navMs)), 'items that did not tint at the rhythm').toEqual([]);
          break;
        }
        case 'slide':
          await expect.poll(async () => (await shift(items.first()))[0]).toBeCloseTo(Number.parseFloat(variable(timing, 'slide')), 1);
          expect(ran((await played(page)).filter((p) => on(p) && p.name === 'transform'), seconds(navMs)), 'slid at the rhythm').toBe(true);
          break;
        case 'none':
          expect(css).not.toContain('.fl-role-item:hover');
          expect(css).not.toContain('> .fl-role-item:not(:hover)');
          await page.waitForTimeout(navMs + 200);
          expect(await style(items.nth(1), 'opacity')).toBe('1');
          expect(await style(items.first(), 'transform')).toBe(before.transform);
          break;
        default:
          throw new Error(`no check for listHover ${picks.listHover}`);
      }
    });

    test(`scrollReveal ${picks.scrollReveal}: pictures and blocks below the fold ${picks.scrollReveal === 'none' ? 'show' : 'wait until seen'}, never the first Section's`, async ({ page }) => {
      await open(page);
      // The page's first block drops the media and block parts (MOTION-SYSTEM.md §4), so its picture is never held.
      const first = page.locator('section').filter({ has: page.locator('.fl-role-headline') }).first();
      const picture = first.locator('img, svg[role="img"]').first();
      await expect(picture).toBeAttached();
      await expect(first.locator('.fl-role-media, .fl-role-block, [data-fl-motion]'), 'the first block holds nothing back').toHaveCount(0);
      await expect.poll(() => style(picture, 'opacity')).toBe('1');
      const media = page.locator('#features .fl-role-media').first();
      const block = page.locator('#pricing .fl-role-block').first();
      await expect(media).toBeAttached();
      await expect(block).toBeAttached();
      switch (picks.scrollReveal) {
        case 'zoom':
        case 'rise':
        case 'fade': {
          const held = picks.scrollReveal === 'zoom' ? [media] : [media, block];
          for (const node of held) {
            await expect(node).toHaveAttribute('data-fl-motion', '');
            await expect(node).not.toHaveAttribute('data-fl-in-view');
            await expect.poll(() => style(node, 'opacity'), { message: 'held until seen' }).toBe('0');
          }
          // A hold the page fades into after its first paint would show the picture, then hide it: say so if it does.
          const early = (await played(page)).filter((p) => p.name === 'opacity' && /fl-role-(media|block)/.test(p.classes));
          if (early.length > 0) test.info().annotations.push({ type: 'hold faded in after load', description: JSON.stringify(early) });
          // The hold is a still opacity 0 that leaves the node's own transform and transitions alone; the reveal is the
          // choice's animation, filled backwards from its scale or offset.
          expect(inPlace(await style(media, 'transform')), 'held in place').toBe(true);
          for (const node of held) {
            await node.scrollIntoViewIfNeeded();
            await expect(node).toHaveAttribute('data-fl-in-view', '');
            await expect.poll(() => style(node, 'opacity'), { timeout: 10_000 }).toBe('1');
            await expect.poll(async () => inPlace(await style(node, 'transform'))).toBe(true);
          }
          const reveals = (await played(page)).filter((p) => p.kind === 'animationstart' && p.name === `fl-sys-${picks.scrollReveal}`);
          for (const role of picks.scrollReveal === 'zoom' ? ['media'] : ['media', 'block']) {
            expect(ran(reveals.filter((p) => p.classes.includes(`fl-role-${role}`)), seconds(ms(timing, 'frame'))), `the ${role} revealed by fl-sys-${picks.scrollReveal} at the rhythm: ${JSON.stringify(reveals)}`).toBe(true);
          }
          break;
        }
        case 'scrub': {
          await expect(media).not.toHaveAttribute('data-fl-motion');
          const timeline = await page.evaluate(() => CSS.supports('animation-timeline: view()'));
          if (!timeline) {
            expect(await style(media, 'opacity'), 'shown at rest without view timelines').toBe('1');
            expect(inPlace(await style(media, 'transform'))).toBe(true);
            break;
          }
          expect(await media.evaluate((node) => node.getAnimations().map((a) => (a as CSSAnimation).animationName))).toContain('fl-sys-scrub');
          const top = await media.evaluate((node) => node.getBoundingClientRect().top + scrollY);
          await scrollTo(page, top - 900);
          await expect.poll(async () => (await scale(media))[0]).toBeLessThan(0.9);
          const entering = (await scale(media))[0];
          await scrollTo(page, top - 300);
          await expect.poll(async () => (await scale(media))[0]).toBeGreaterThan(entering + 0.05);
          break;
        }
        case 'none':
          await expect(page.locator('[data-fl-motion].fl-role-media, [data-fl-motion].fl-role-block')).toHaveCount(0);
          expect(await style(media, 'opacity')).toBe('1');
          break;
        default:
          throw new Error(`no check for scrollReveal ${picks.scrollReveal}`);
      }
    });

    test(`viewTransition ${picks.viewTransition}: the next fixture page ${picks.viewTransition === 'instant' ? 'replaces this one at once' : 'comes in through a view transition, opted in ahead of every stylesheet'}, with no script error`, async ({ page }) => {
      const KEYFRAMES: Record<string, string> = { fade: 'fl-sys-in', slide: 'fl-sys-in-up', curtain: 'fl-sys-curtain' };
      if (picks.viewTransition === 'instant') expect(css).not.toContain('@view-transition');
      else {
        expect(css).toContain('@view-transition { navigation: auto; }');
        expect(css).toContain(`@keyframes ${KEYFRAMES[picks.viewTransition]} `);
      }
      const errors = watchConsole(page);
      await open(page);
      await navLink(page, 'Contact').click();
      await page.waitForURL(/\/fixture-contact$/);
      await page.waitForLoadState('load');
      // Chromium aborts the arriving page's half of a transition when the sheet holding the opt-in comes in after its
      // first style pass, so the page prints the opt-in inline, ahead of every stylesheet.
      const head = await page.evaluate(() => [...document.head.querySelectorAll('style, link[rel="stylesheet"]')].map((el) => ((el.textContent ?? '').includes('@view-transition') ? 'opt-in' : 'sheet')));
      if (picks.viewTransition === 'instant') expect(head).not.toContain('opt-in');
      else expect(head[0], 'the opt-in comes first in the head, ahead of every stylesheet').toBe('opt-in');
      if (await page.evaluate(() => 'onpagereveal' in window)) {
        await expect.poll(() => page.evaluate(() => (window as unknown as { __flReveal: string }).__flReveal)).not.toBe('unknown');
        const swap = await page.evaluate(() => (window as unknown as { __flSwap: { transition: boolean; optedIn: boolean } }).__flSwap);
        expect(swap, 'the leaving page opts in, and starts a view transition, exactly when the choice is not instant').toMatchObject({ optedIn: picks.viewTransition !== 'instant', transition: picks.viewTransition !== 'instant' });
        const expected = picks.viewTransition === 'instant' ? 'none' : KEYFRAMES[picks.viewTransition];
        await expect.poll(() => page.evaluate(() => (window as unknown as { __flReveal: string }).__flReveal)).toContain(expected);
      }
      expect(errors).toEqual([]);
    });

    if (index === 0) {
      test('the current link: the link to the page being viewed is current from the start, the one to the Section in view as the page scrolls', async ({ page }) => {
        await page.goto('/fixture-contact');
        await expect(navLink(page, 'Contact')).toHaveAttribute('aria-current', 'page');
        await expect(page.locator('[data-fl-nav] a.fl-role-nav-link[aria-current]')).toHaveCount(1);
        await expect.poll(() => scale(navLink(page, 'Contact'), '::after'), { message: 'the current page link is drawn as hovered' }).toEqual([1, 1]);
        await open(page);
        await expect(navLink(page, 'Contact')).not.toHaveAttribute('aria-current');
        const current = (): Promise<string[]> => page.locator('[data-fl-nav] a.fl-role-nav-link[aria-current="true"]').evaluateAll((links) => links.map((link) => link.textContent!.trim()));
        expect(await scale(navLink(page, 'Pricing'), '::after'), 'a link not current is not drawn').toEqual([0, 1]);
        await navLink(page, 'Pricing').click();
        await expect.poll(current).toEqual(['Pricing']);
        await page.locator('#features').evaluate((section) => window.scrollTo({ top: section.getBoundingClientRect().top + scrollY - 150, behavior: 'instant' }));
        await expect.poll(current).toEqual(['Features']);
      });

      test.describe('with inertia, what the wheel does not drive stays the browser\'s', () => {
        test('a menu link to a Section lands it below the bar', async ({ page }) => {
          await open(page);
          await navLink(page, 'Pricing').click();
          const section = page.locator('#pricing');
          let last = Number.NaN;
          await expect.poll(async () => {
            const top = (await section.boundingBox())!.y;
            const still = Math.abs(top - last) < 0.5;
            last = top;
            return still;
          }, { timeout: 8000, intervals: [150] }).toBe(true);
          const header = await page.locator('[data-fl-nav]').first().boundingBox();
          const bar = Math.max(0, header ? header.y + header.height : 0);
          const top = (await section.boundingBox())!.y;
          expect(top, 'not under the bar').toBeGreaterThanOrEqual(bar - 1);
          expect(top - bar, 'just below it').toBeLessThan(90);
        });

        test('a key ends a glide, and End and PageDown scroll as they do without one', async ({ page }) => {
          await open(page);
          await page.mouse.move(800, 600);
          await page.mouse.wheel(0, 800);
          await page.keyboard.press('End');
          const bottom = await page.evaluate(() => document.documentElement.scrollHeight - innerHeight);
          await expect.poll(() => page.evaluate(() => scrollY), { timeout: 8000 }).toBeCloseTo(bottom, 0);
          await page.waitForTimeout(600);
          expect(await page.evaluate(() => scrollY), 'the glide does not pull the page back').toBeCloseTo(bottom, 0);
          await scrollTo(page, 0);
          await page.keyboard.press('PageDown');
          await expect.poll(() => page.evaluate(() => scrollY), { timeout: 8000 }).toBeGreaterThan(400);
        });

        test('find in the page reaches the word deep down', async ({ page }) => {
          await open(page);
          expect(await page.evaluate((word) => (window as unknown as { find: (text: string) => boolean }).find(word), WORD)).toBe(true);
          await expect.poll(() => page.evaluate((word) => {
            const selection = getSelection();
            if (!selection || selection.rangeCount === 0 || selection.toString() !== word) return false;
            const box = selection.getRangeAt(0).getBoundingClientRect();
            return box.top >= 0 && box.bottom <= innerHeight;
          }, WORD), { timeout: 8000 }).toBe(true);
        });

        test('a wheel over a box that can scroll scrolls the box, not the page', async ({ page }) => {
          await open(page);
          // A box of the page's own that scrolls, written into its DOM only.
          await page.locator('#pricing').evaluate((section) => {
            const box = document.createElement('div');
            box.id = 'fl-e2e-box';
            box.style.cssText = 'height: 240px; overflow-y: auto';
            box.innerHTML = '<div style="height: 2000px"></div>';
            section.prepend(box);
          });
          const box = page.locator('#fl-e2e-box');
          await box.evaluate((node) => node.scrollIntoView({ block: 'center', behavior: 'instant' }));
          const y = await page.evaluate(() => scrollY);
          const area = (await box.boundingBox())!;
          await page.mouse.move(area.x + area.width / 2, area.y + area.height / 2);
          const { prevented } = await wheel(page, 300);
          expect(prevented, 'the box scrolls natively').toBe(false);
          expect(await box.evaluate((node) => node.scrollTop)).toBeGreaterThan(0);
          expect(await page.evaluate(() => scrollY)).toBe(y);
        });
      });

      test('reduced motion: every element in its final place, nothing of the system moving, and the wheel the browser\'s', async ({ page }) => {
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await open(page);
        expect((await style(page.locator('html'), '--fl-sys-pace')).trim()).toBe('');
        const headline = page.locator('.fl-role-headline').first();
        await expect(page.getByRole('heading', { level: 1 })).toHaveAccessibleName(PHRASE);
        expect(await headline.locator('.fl-sys-c').evaluateAll((all) => all.every((piece) => getComputedStyle(piece).opacity === '1' && getComputedStyle(piece).transform === 'none'))).toBe(true);
        for (const node of [page.locator('#features .fl-role-media').first(), page.locator('#pricing .fl-role-block').first()]) {
          expect(await style(node, 'opacity'), 'shown before it is seen').toBe('1');
          expect(await style(node, 'transform')).toBe('none');
        }
        const link = navLink(page, 'Contact');
        await link.hover();
        await expect.poll(() => scale(link, '::after')).toEqual([1, 1]);
        expect(await style(link, 'transition-duration', '::after')).toBe('0s');
        await page.mouse.move(800, 600);
        const { prevented } = await wheel(page, 600);
        expect(prevented).toBe(false);
        const system = (p: Played): boolean => p.name.startsWith('fl-sys') || (p.pseudo === '::after' && p.classes.includes('fl-role-nav-link')) || (/fl-role-(media|block|headline)|fl-sys-/.test(p.classes) && ['opacity', 'transform', 'clip-path'].includes(p.name));
        expect((await played(page)).filter(system), 'nothing of the system played').toEqual([]);
        expect(await page.evaluate(() => document.getAnimations().filter((a) => (a as CSSAnimation).animationName?.startsWith('fl-sys')).length)).toBe(0);
      });
    }
  });
}
