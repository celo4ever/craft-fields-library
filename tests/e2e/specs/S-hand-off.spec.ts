import { expect, test, type Locator, type Page } from '../test';

// Color from the Section before (#369 3A, docs/specs/MOTION.md, resources/runtime/HOOKS.md §22) on the fixture site's
// /fixture-hand-off: a Section on the page tone whose preset hands off, after a Section on the dark tone whose
// background changes at lg. While its top is below the middle of the screen it shows the colours of the Section before,
// at that width; once its top is above the middle, its own. Its background changes over the Brand's page duration,
// linear, and its inks switch at once at the point the renderer derives, both ways; under reduced motion the change is
// instant. The page's first Section drops the hand-off, and a picture before a Section hands nothing. Every colour a
// check expects is read from a Section on the page that shows it: the dark one for the colours before, the first one
// (on the same preset, which shows its own) for its own. READ-ONLY.

const PAGE = '/fixture-hand-off';
const FIRST = 'A page that opens on a hand-off Section';
const BEFORE = 'A dark band before';
const PAIR = 'Colours handed on from the band before';
const PICTURE = 'A band over a picture';
const AFTER_PICTURE = 'Nothing handed on after a picture';
// A phone and a laptop: the dark band's background is neutral-900 at the first and its lg colour at the second.
const WIDTHS = [{ width: 390, height: 844 }, { width: 1280, height: 800 }];
// The nine registered ink tokens a Section's tone sets and the hand-off times (resources/css/grounds.css).
const INKS = ['--fl-ink-strong', '--fl-ink', '--fl-ink-body', '--fl-ink-soft', '--fl-ink-muted', '--fl-ink-accent', '--fl-ink-accent-strong', '--fl-ink-surface', '--fl-ink-surface-accent'];
// How far past the middle of the screen a Section's top is put to read either side of the line, in px.
const PAST = 40;

type Look = { background: string; title: string; inks: string[] };

/**
 * @pre colour is a computed colour: rgb() or rgba(), color(srgb …) or oklab(…), with or without an alpha.
 * @post Returns it as rgba() with 8-bit sRGB channels and the alpha to 3 places, so one colour an engine writes in two
 *       spaces compares equal: Chromium and WebKit write a registered colour a transition holds in Oklab (the space it
 *       mixes in), the same colour at rest in sRGB. The Brand's colours are 8-bit, so rounding cannot part two writings
 *       of one of them. Throws on another syntax.
 */
function canonical(colour: string): string {
  const n = (colour.match(/-?[\d.]+(?:e-?\d+)?/g) ?? []).map(Number);
  let rgb: number[];
  if (/^rgba?\(/.test(colour)) {
    rgb = n.slice(0, 3).map((c) => c / 255);
  } else if (colour.startsWith('color(srgb ')) {
    rgb = n.slice(0, 3);
  } else if (colour.startsWith('oklab(')) {
    const [L, a, b] = n;
    const [l, m, s] = [L + 0.3963377774 * a + 0.2158037573 * b, L - 0.1055613458 * a - 0.0638541728 * b, L - 0.0894841775 * a - 1.291485548 * b].map((c) => c ** 3);
    const linear = [4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s, -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s, -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s];
    rgb = linear.map((c) => (c <= 0.0031308 ? 12.92 * c : 1.055 * c ** (1 / 2.4) - 0.055));
  } else {
    throw new Error(`a colour in a syntax this spec does not read: ${colour}`);
  }
  const level = rgb.map((c) => Math.round(Math.min(1, Math.max(0, c)) * 255));
  return `rgba(${level.join(', ')}, ${Number((n[3] ?? 1).toFixed(3))})`;
}

/**
 * @pre look holds computed colours.
 * @post Returns it with each colour canonical().
 */
function canonicalLook(look: Look): Look {
  return { background: canonical(look.background), title: canonical(look.title), inks: look.inks.map(canonical) };
}

/**
 * @pre page shows /fixture-hand-off; heading is one of its Sections' titles.
 * @post Returns that Section's root: the innermost section holding the heading.
 */
function band(page: Page, heading: string): Locator {
  return page.locator('section', { has: page.getByRole('heading', { name: heading, exact: true }) }).last();
}

/**
 * @pre section is a Section's root and heading its title.
 * @post Returns its computed background colour, its title's colour and its nine ink tokens.
 */
async function look(section: Locator, heading: string): Promise<Look> {
  const read = await section.evaluate((el, [inks, name]) => {
    const title = [...el.querySelectorAll('h1, h2, h3, h4, h5, h6')].find((h) => h.textContent?.trim() === name)!;
    const style = getComputedStyle(el);
    return { background: style.backgroundColor, title: getComputedStyle(title).color, inks: inks.map((ink) => style.getPropertyValue(ink).trim()) };
  }, [INKS, heading] as const);
  return canonicalLook(read);
}

/**
 * @pre section is a Section's root.
 * @post Scrolls the page so the Section's top is offset px below the middle of the screen (above it when negative),
 *       and returns where its top then is, in px from the viewport's top, and the viewport's height.
 */
async function topAt(section: Locator, offset: number): Promise<{ top: number; height: number }> {
  return section.evaluate(async (el, by) => {
    scrollTo(0, scrollY + el.getBoundingClientRect().top - (innerHeight / 2 + by));
    await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    return { top: el.getBoundingClientRect().top, height: innerHeight };
  }, offset);
}

type Crossing = {
  hand: string | null;
  page: number;
  at: number;
  timings: Record<string, { duration: number; delay: number; easing: string[] }>;
  reads: Record<string, Look>;
};

/**
 * @pre section is the pair's Section at rest, its top on one side of the middle; offset puts its top on the other side
 *      (topAt()); way is 'down' when that crosses into its own colours, 'up' into the colours before; seeks says
 *      whether to seek the change.
 * @post Scrolls across the middle and, in the task that flips its data-fl-hand, pauses the transitions the flip starts
 *       on the Section's background and inks before a frame runs. Returns the mark it took, the Brand's page duration in
 *       ms, the switch point at this width (--fl-hand-at), each transition's duration, delay and easing (its effect's
 *       and its keyframes'), and with seeks the Section's look at 0 ms, 1 ms either side of the inks' switch (page ×
 *       switch down, × (1 − switch) up) and at the end; without, its look on that same task; each colour canonical().
 *       Every transition is then finished.
 */
async function cross(section: Locator, heading: string, offset: number, way: 'down' | 'up', seeks: boolean): Promise<Crossing> {
  const crossing = await section.evaluate(async (el, [by, direction, seek, inks, name]) => {
    const was = el.getAttribute('data-fl-hand');
    const flipped = new Promise<void>((resolve, reject) => {
      const watch = new MutationObserver(() => {
        if (el.getAttribute('data-fl-hand') !== was) {
          watch.disconnect();
          resolve();
        }
      });
      watch.observe(el, { attributes: true, attributeFilter: ['data-fl-hand'] });
      setTimeout(() => reject(new Error(`data-fl-hand stayed ${was} for 5 s after the scroll`)), 5000);
    });
    scrollTo(0, scrollY + el.getBoundingClientRect().top - (innerHeight / 2 + by));
    await flipped;
    const title = [...el.querySelectorAll('h1, h2, h3, h4, h5, h6')].find((h) => h.textContent?.trim() === name)!;
    const read = () => {
      const style = getComputedStyle(el);
      return { background: style.backgroundColor, title: getComputedStyle(title).color, inks: inks.map((ink) => style.getPropertyValue(ink).trim()) };
    };
    // The style this task computes starts the transitions; they are paused before the page draws a frame of them.
    const now = read();
    const changes = el.getAnimations().filter((a): a is CSSTransition => a instanceof CSSTransition && (a.transitionProperty === 'background-color' || inks.includes(a.transitionProperty)));
    changes.forEach((t) => t.pause());
    const style = getComputedStyle(el);
    const duration = style.getPropertyValue('--fl-duration-page').trim();
    const page = duration.endsWith('ms') ? parseFloat(duration) : parseFloat(duration) * 1000;
    const at = parseFloat(style.getPropertyValue('--fl-hand-at'));
    const timings = Object.fromEntries(changes.map((t) => {
      const timing = (t.effect as KeyframeEffect).getTiming();
      const easing = [String(timing.easing), ...(t.effect as KeyframeEffect).getKeyframes().map((k) => String(k.easing))];
      return [t.transitionProperty, { duration: Number(timing.duration), delay: Number(timing.delay), easing }];
    }));
    const reads: Record<string, ReturnType<typeof read>> = {};
    if (seek) {
      const turn = page * (direction === 'down' ? at : 1 - at);
      for (const [label, ms] of [['start', 0], ['before the switch', turn - 1], ['after the switch', turn + 1], ['end', page]] as const) {
        changes.forEach((t) => (t.currentTime = ms));
        reads[label] = read();
      }
    } else {
      reads.flip = now;
    }
    changes.forEach((t) => t.finish());
    return { hand: el.getAttribute('data-fl-hand'), page, at, timings, reads };
  }, [offset, way, seeks, INKS, heading] as const);
  return { ...crossing, reads: Object.fromEntries(Object.entries(crossing.reads).map(([label, read]) => [label, canonicalLook(read)])) };
}

/**
 * @pre section is a Section's root.
 * @post Resolves once every animation on it has finished: the change its first mark started, off the screen.
 */
async function settled(section: Locator): Promise<void> {
  await section.evaluate((el) => Promise.all(el.getAnimations().map((a) => a.finished)).then(() => undefined));
}

test('the page\'s first Section takes no hand-off, and a Section after a picture is handed nothing', async ({ page }) => {
  await page.goto(PAGE);
  const first = band(page, FIRST);
  expect(await first.evaluate((el) => [el.classList.contains('fl-hand-off'), el.getAttribute('data-fl-before')])).toEqual([false, null]);

  const picture = band(page, PICTURE);
  expect(await picture.evaluate((el) => el.querySelector('img, video') !== null || getComputedStyle(el).backgroundImage !== 'none'), 'the band before it paints a picture').toBe(true);
  const after = band(page, AFTER_PICTURE);
  await expect(after).toHaveClass(/(^|\s)fl-hand-off(\s|$)/);
  await expect(after).toHaveAttribute('data-fl-before', 'none');
  expect(await after.evaluate((el) => [el.style.getPropertyValue('--fl-before-bg'), el.style.getPropertyValue('--fl-hand-switch')])).toEqual(['', '']);
  // Past the middle and back: the pair's Section above it is marked as the observer reports, and this one never is.
  const pair = band(page, PAIR);
  for (const offset of [-PAST, PAST]) {
    await topAt(after, offset);
    await expect(pair).toHaveAttribute('data-fl-hand', 'own');
    expect(await after.getAttribute('data-fl-hand')).toBeNull();
  }
  expect(await look(after, AFTER_PICTURE)).toEqual(await look(first, FIRST));
});

test('at rest, below the middle a Section shows the colours of the Section before at that width, and above it its own', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  const backgrounds: string[] = [];
  for (const size of WIDTHS) {
    await page.setViewportSize(size);
    await page.goto(PAGE);
    const pair = band(page, PAIR);
    const before = await look(band(page, BEFORE), BEFORE);
    const own = await look(band(page, FIRST), FIRST);
    backgrounds.push(before.background);
    const where = `at ${size.width} px`;
    expect(before.background, `the two tones differ ${where}`).not.toBe(own.background);
    expect(before.title, `the two tones' titles differ ${where}`).not.toBe(own.title);
    await expect(pair).toHaveAttribute('data-fl-before', 'dark');

    const atLoad = await pair.evaluate((el) => el.getBoundingClientRect().top - innerHeight);
    expect(atLoad, `the pair starts below the screen ${where}`).toBeGreaterThan(0);
    await expect(pair).toHaveAttribute('data-fl-hand', 'before');
    expect(await look(pair, PAIR), `below the screen ${where}`).toEqual(before);

    for (const [offset, mark, colours] of [[-PAST, 'own', own], [PAST, 'before', before], [-PAST, 'own', own]] as const) {
      await topAt(pair, offset);
      await expect(pair).toHaveAttribute('data-fl-hand', mark);
      expect(await look(pair, PAIR), `its top ${Math.abs(offset)} px ${offset < 0 ? 'above' : 'below'} the middle ${where}`).toEqual(colours);
    }
  }
  expect(backgrounds[0], 'the band before changes at lg').not.toBe(backgrounds[1]);
});

test('a Section on the screen as the page loads shows its own colours, and those before only once it has crossed the middle', async ({ page }) => {
  // The first report's rule is the runtime's, the same at every width: at 1280 px a screen tall enough puts the pair's
  // top a quarter of the screen above its bottom as the page loads, below the middle.
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.setViewportSize(WIDTHS[1]);
  await page.goto(PAGE);
  const offsetTop = await band(page, PAIR).evaluate((el) => el.getBoundingClientRect().top + scrollY);
  await page.setViewportSize({ width: WIDTHS[1].width, height: Math.ceil(offsetTop / 0.75) });
  await page.goto(PAGE);
  const pair = band(page, PAIR);
  const own = await look(band(page, FIRST), FIRST);
  const before = await look(band(page, BEFORE), BEFORE);
  const share = await pair.evaluate((el) => el.getBoundingClientRect().top / innerHeight);
  expect(share, 'the pair\'s top is between the middle and the bottom of the screen').toBeGreaterThan(0.5);
  expect(share).toBeLessThan(1);
  await expect(pair).toHaveAttribute('data-fl-hand', 'own');
  expect(await look(pair, PAIR)).toEqual(own);
  for (const [offset, mark, colours] of [[-PAST, 'own', own], [PAST, 'before', before]] as const) {
    await topAt(pair, offset);
    await expect(pair).toHaveAttribute('data-fl-hand', mark);
    expect(await look(pair, PAIR)).toEqual(colours);
  }
});

test('crossing the middle, the background changes over the Brand\'s page duration, linear, and the inks switch at once at the derived point, both ways', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  for (const size of WIDTHS) {
    await page.setViewportSize(size);
    await page.goto(PAGE);
    const pair = band(page, PAIR);
    const before = await look(band(page, BEFORE), BEFORE);
    const own = await look(band(page, FIRST), FIRST);
    await topAt(pair, PAST);
    await expect(pair).toHaveAttribute('data-fl-hand', 'before');
    await settled(pair);

    for (const [way, offset, from, to, mark] of [['down', -PAST, before, own, 'own'], ['up', PAST, own, before, 'before']] as const) {
      const crossing = await cross(pair, PAIR, offset, way, true);
      const where = `crossing ${way} at ${size.width} px`;
      expect(crossing.hand, where).toBe(mark);
      expect(crossing.page, `the Brand's page duration ${where}`).toBeGreaterThan(0);
      expect(crossing.at, `the switch point ${where}`).toBeGreaterThan(0);
      expect(crossing.at).toBeLessThan(1);
      const turn = crossing.page * (way === 'down' ? crossing.at : 1 - crossing.at);
      expect(Object.keys(crossing.timings).sort(), `the transitions ${where}`).toEqual(['background-color', ...INKS].sort());
      const background = crossing.timings['background-color'];
      expect(background.duration, `the background's duration ${where}`).toBeCloseTo(crossing.page, 1);
      expect(background.delay, `the background's delay ${where}`).toBe(0);
      expect(new Set(background.easing), `the background's easing ${where}`).toEqual(new Set(['linear']));
      for (const ink of INKS) {
        expect(crossing.timings[ink].duration, `${ink}'s duration ${where}`).toBe(0);
        expect(crossing.timings[ink].delay, `${ink}'s delay ${where}`).toBeCloseTo(turn, 1);
      }
      const { reads } = crossing;
      expect(reads.start.background, `the background at 0 ms ${where}`).toBe(from.background);
      expect(reads.end.background, `the background at the end ${where}`).toBe(to.background);
      for (const [label, colours] of [['start', from], ['before the switch', from], ['after the switch', to], ['end', to]] as const) {
        expect(reads[label].inks, `the inks ${label} ${where}`).toEqual(colours.inks);
        expect(reads[label].title, `the title ${label} ${where}`).toBe(colours.title);
      }
    }
  }
});

test('under reduced motion the colours change at once as the Section\'s top crosses the middle, both ways', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  for (const size of WIDTHS) {
    await page.setViewportSize(size);
    await page.goto(PAGE);
    const pair = band(page, PAIR);
    const before = await look(band(page, BEFORE), BEFORE);
    const own = await look(band(page, FIRST), FIRST);
    await topAt(pair, PAST);
    await expect(pair).toHaveAttribute('data-fl-hand', 'before');
    for (const [way, offset, to, mark] of [['down', -PAST, own, 'own'], ['up', PAST, before, 'before']] as const) {
      const crossing = await cross(pair, PAIR, offset, way, false);
      const where = `crossing ${way} at ${size.width} px`;
      expect(crossing.hand, where).toBe(mark);
      expect(Object.keys(crossing.timings), `the transitions ${where}`).toEqual([]);
      expect(crossing.reads.flip, `the colours on the task it flips ${where}`).toEqual(to);
    }
  }
});
