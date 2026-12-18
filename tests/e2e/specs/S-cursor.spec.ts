import { expect, retryNetworkChanges, serveRemoteCopies, test, type Locator, type Page } from '../test';

// The cursor label (#369 4A, docs/specs/MOTION.md, resources/runtime/HOOKS.md §23, docs/specs/A11Y.md) on the fixture
// site's /fixture-cursor: a Carousel and a Hero carousel whose viewport has Cursor label › Drag, and the page's own
// Section on the shipped Cursor label preset. A mouse over a slide's picture shows «Drag» by the pointer: it opens where
// the pointer is, then follows over the Brand's fast duration and ease-out, the label fading in. It stays away from the
// arrows and the dots, from a text or a control inside a slide and from everything outside the viewport (over the Hero
// carousel, its heading and button: known #451 for now), closes when a scroll carries the carousel from under a still
// pointer, and writes the pointer's place at most once a frame. It never shows under reduced motion or for a touch,
// never changes the system cursor, and is hidden from assistive technology while the carousels' own controls keep the
// keyboard. Every value a check expects is read from the page: the label's text and margin, the Brand's duration and
// ease. READ-ONLY.

const PAGE = '/fixture-cursor';
const SIZE = { width: 1280, height: 800 };
const CAROUSEL = 'Drag the gallery';
const HERO = 'A hero that can be dragged';
const AFTER = 'After the carousels';
// WCAG 1.4.3 for the label's text: text-sm, semibold, so not large text.
const CONTRAST = 4.5;
// A known fault, its own work: the shipped Hero carousels' overlay (absolute, inset 0, above the slides) takes the
// pointer, so no slide is uppermost and the label cannot open there (nor can a mouse drag the slides). While it is
// recorded, the Hero's test checks that fault alone and says so in a `known` annotation; once the overlay lets the
// pointer through, it fails until this is null, and then checks the label there.
const HERO_OVERLAY: string | null = 'roadmap #451: the Hero carousel\'s overlay takes the pointer over its slides';

// A carousel's arrows and a dot, by the hooks the live page carries (carousel-controls.twig).
const CONTROLS: Array<[string, string]> = [
  ['prev', '[data-fl-carousel-control="prev"]'],
  ['next', '[data-fl-carousel-control="next"]'],
  ['dots', '[data-fl-carousel-control="dots"] > button'],
];
// The kinds of control a carousel may draw, and those each block's preset draws: Standard its arrows and dots, Full
// screen its rotation and dots. A control gone from either preset fails here before the keyboard is walked.
const CONTROL_KINDS = ['prev', 'next', 'dots', 'rotation'];
const DRAWN: Record<string, string[]> = { [CAROUSEL]: ['prev', 'next', 'dots'], [HERO]: ['dots', 'rotation'] };

test.use({ viewport: SIZE });

type State = { open: boolean; text: string; x: number; y: number; opacity: number; layerMoves: Timing[]; labelFades: Timing[] };
type Timing = { duration: number; easing: string };

/**
 * @pre page shows /fixture-cursor.
 * @post Returns whether the layer and its label carry data-fl-open, the label's text, its box's top left in the
 *       viewport, its opacity, and the transitions running on the layer's translate and on the label's opacity.
 */
async function state(page: Page): Promise<State> {
  return page.evaluate(() => {
    const layer = document.querySelector('[data-fl-cursor-layer]')!;
    const label = layer.querySelector('[data-fl-cursor-label]')!;
    const box = label.getBoundingClientRect();
    // An engine may put a transition's timing function on its effect or on its keyframes: the one that is not linear.
    const running = (el: Element, property: string) =>
      el
        .getAnimations()
        .filter((a) => (a as CSSTransition).transitionProperty === property)
        .map((a) => {
          const effect = a.effect as KeyframeEffect;
          const easings = [String(effect.getTiming().easing), ...effect.getKeyframes().map((k) => String(k.easing))];
          return { duration: Number(effect.getTiming().duration), easing: easings.find((e) => e !== 'linear') ?? 'linear' };
        });
    return {
      open: layer.hasAttribute('data-fl-open') && label.hasAttribute('data-fl-open'),
      text: label.textContent ?? '',
      x: box.left,
      y: box.top,
      opacity: Number(getComputedStyle(label).opacity),
      layerMoves: running(layer, 'translate'),
      labelFades: running(label, 'opacity'),
    };
  });
}

/**
 * @pre page is open.
 * @post Resolves after n animation frames: the runtime writes once a frame.
 */
async function frames(page: Page, n = 3): Promise<void> {
  await page.evaluate((k) => new Promise<void>((done) => {
    let i = 0;
    const step = () => (++i >= k ? done() : requestAnimationFrame(step));
    requestAnimationFrame(step);
  }), n);
}

/**
 * @pre page shows /fixture-cursor; heading is the title of a block on it.
 * @post Returns the viewport (data-fl-cursor) of the carousel whose Section holds that heading.
 */
function viewport(page: Page, heading: string): Locator {
  return stage(page, heading).locator('[data-fl-cursor]');
}

/**
 * @pre page shows /fixture-cursor; heading is the title of a block on it.
 * @post Returns the carousel (data-fl-carousel: its controls and its viewport) whose Section holds that heading.
 */
function stage(page: Page, heading: string): Locator {
  return page.locator('section', { has: page.getByRole('heading', { name: heading, exact: true }) }).last().locator('[data-fl-carousel]');
}

/**
 * @pre page shows /fixture-cursor; heading is the title of a carousel's block on it.
 * @post Returns the kinds of control that carousel draws (prev, next, dots, rotation), in CONTROL_KINDS' order.
 */
async function drawn(page: Page, heading: string): Promise<string[]> {
  const kinds = await stage(page, heading).locator('[data-fl-carousel-control]').evaluateAll((els) => els.map((el) => el.getAttribute('data-fl-carousel-control') ?? ''));
  return CONTROL_KINDS.filter((kind) => kinds.includes(kind));
}

/**
 * @pre view is a carousel's viewport, scrolled into the screen.
 * @post Returns a point on the screen inside view where a slide's picture lies uppermost (nothing over it), the one
 *       nearest the top left after skip px, scanning in 40 px steps; fails when there is none. A picture is whatever
 *       element draws it (an img, a picture, a video, or an inline svg, as the fixture's images render).
 */
async function aim(view: Locator, skip = 0): Promise<[number, number]> {
  const point = await view.evaluate((el, from) => {
    const r = el.getBoundingClientRect();
    for (let y = Math.max(r.top, 0) + 20; y < Math.min(r.bottom, innerHeight) - 20; y += 40) {
      for (let x = Math.max(r.left, 0) + 20 + from; x < Math.min(r.right, innerWidth) - 20; x += 40) {
        const top = document.elementFromPoint(x, y);
        const picture = top?.closest('img, picture, video, svg') ?? null;
        if (picture !== null && el.contains(picture)) return [Math.round(x), Math.round(y)];
      }
    }
    return null;
  }, skip);
  expect(point, 'a slide picture uppermost inside the viewport').not.toBeNull();
  return point as [number, number];
}

/**
 * @pre target is an element on the screen.
 * @post Returns its box's centre.
 */
async function centre(target: Locator): Promise<[number, number]> {
  const box = (await target.boundingBox())!;
  return [Math.round(box.x + box.width / 2), Math.round(box.y + box.height / 2)];
}

/**
 * @pre page shows /fixture-cursor.
 * @post Returns the label's text for drag, its margin, and the Brand's fast duration (ms) and ease-out as an engine
 *       computes them.
 */
async function expected(page: Page): Promise<{ text: string; margin: [number, number]; duration: number; easing: string }> {
  return page.evaluate(() => {
    const label = document.querySelector('[data-fl-cursor-label]')!;
    const style = getComputedStyle(label);
    const probe = document.createElement('div');
    probe.style.transitionDuration = 'var(--fl-duration-fast)';
    probe.style.transitionTimingFunction = 'var(--fl-ease-out)';
    document.body.append(probe);
    const computed = getComputedStyle(probe);
    const duration = parseFloat(computed.transitionDuration) * (computed.transitionDuration.endsWith('ms') ? 1 : 1000);
    const easing = computed.transitionTimingFunction;
    probe.remove();
    return { text: label.getAttribute('data-fl-cursor-text-drag') ?? '', margin: [parseFloat(style.marginLeft), parseFloat(style.marginTop)], duration, easing };
  });
}

/**
 * @pre easing is a CSS timing function.
 * @post Returns its numbers, so two engines' spellings of one function compare equal.
 */
function curve(easing: string): number[] {
  return (easing.match(/-?[\d.]+/g) ?? []).map(Number);
}

test.beforeEach(async ({ page }) => {
  await page.goto(PAGE);
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
  await viewport(page, CAROUSEL).scrollIntoViewIfNeeded();
});

test('a mouse over a slide opens the label where the pointer is, fading in, then it follows over the Brand\'s fast duration and ease-out', async ({ page }) => {
  const want = await expected(page);
  expect(want.text).not.toBe('');
  const [x, y] = await aim(viewport(page, CAROUSEL));
  await page.mouse.move(x, y);
  await frames(page);
  const opened = await state(page);
  expect(opened).toMatchObject({ open: true, text: want.text, layerMoves: [] });
  expect(Math.abs(opened.x - (x + want.margin[0])), 'the label at the pointer plus its margin, x').toBeLessThanOrEqual(1);
  expect(Math.abs(opened.y - (y + want.margin[1])), 'the label at the pointer plus its margin, y').toBeLessThanOrEqual(1);
  expect(opened.labelFades.map((t) => [t.duration, curve(t.easing)]), 'the label fades in').toEqual([[want.duration, curve(want.easing)]]);

  await page.waitForTimeout(want.duration * 2);
  const [x2, y2] = await aim(viewport(page, CAROUSEL), 160);
  await page.mouse.move(x2, y2);
  await frames(page, 2);
  const moving = await state(page);
  expect(moving.open).toBe(true);
  expect(moving.layerMoves.map((t) => [t.duration, curve(t.easing)]), 'the layer follows').toEqual([[want.duration, curve(want.easing)]]);
  await page.waitForTimeout(want.duration * 2);
  const settled = await state(page);
  expect(Math.abs(settled.x - (x2 + want.margin[0]))).toBeLessThanOrEqual(1);
  expect(Math.abs(settled.y - (y2 + want.margin[1]))).toBeLessThanOrEqual(1);
  expect(settled.opacity).toBe(1);
});

/**
 * @pre page shows /fixture-cursor; each place names something on the screen near the carousel view.
 * @post Fails unless, for each place, the label is open over a slide's picture of view and closed over the place, the
 *       place being uppermost at its centre on the screen: a place clipped off the screen or covered would check
 *       nothing.
 */
async function quiet(page: Page, places: Array<{ name: string; view: Locator; target: Locator }>): Promise<void> {
  for (const place of places) {
    // The carousel in the middle of the screen, then the place on it too.
    await place.view.evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await place.target.scrollIntoViewIfNeeded();
    const [x, y] = await aim(place.view);
    await page.mouse.move(x, y);
    await frames(page);
    expect((await state(page)).open, `open over the picture, before ${place.name}`).toBe(true);
    const [cx, cy] = await centre(place.target);
    const over = await place.target.evaluate((el, [px, py]) => {
      const top = px >= 0 && py >= 0 && px < innerWidth && py < innerHeight ? document.elementFromPoint(px, py) : null;
      return top !== null && el.contains(top);
    }, [cx, cy]);
    expect(over, `${place.name} uppermost at its centre, on the screen`).toBe(true);
    await page.mouse.move(cx, cy);
    await frames(page);
    expect((await state(page)).open, `closed over ${place.name}`).toBe(false);
  }
}

test('the label stays away from the arrows and the dots over the slides, and from the carousel\'s heading outside its viewport', async ({ page }) => {
  const carousel = viewport(page, CAROUSEL);
  const places: Array<{ name: string; view: Locator; target: Locator }> = [];
  for (const [name, control] of CONTROLS) {
    const target = stage(page, CAROUSEL).locator(control).first();
    if (await target.isVisible()) places.push({ name, view: carousel, target });
  }
  // The Standard carousel draws its arrows and its dots: a fixture whose preset lost them would check nothing here.
  expect(places.map((p) => p.name)).toEqual(CONTROLS.map(([name]) => name));
  places.push({ name: 'the carousel\'s heading', view: carousel, target: page.getByRole('heading', { name: CAROUSEL, exact: true }) });
  await quiet(page, places);
});

test('inside a slide, the label stays away from a text, a link and a button, as a site\'s wrap of the slide may add', async ({ page }) => {
  // The Carousel's slides hold an image alone, and no shipped preset or content puts anything else in them; a site's
  // wrap of its item block (components/wrap) may. The spec puts a caption, a link and a button at the foot of a slide
  // wholly in view, over its picture: the hit-testing a visitor's mouse meets there.
  const carousel = viewport(page, CAROUSEL);
  await carousel.evaluate((el) => el.scrollIntoView({ block: 'center' }));
  await carousel.evaluate((el) => {
    const view = el.getBoundingClientRect();
    const cell = [...el.querySelectorAll<HTMLElement>('[role="group"]')].find((c) => {
      const r = c.getBoundingClientRect();
      return r.left >= view.left && r.right <= view.right;
    })!;
    cell.style.position = 'relative';
    const foot = document.createElement('div');
    foot.style.cssText = 'position: absolute; inset: auto 0 0 0; display: flex; gap: 16px; align-items: center; padding: 16px; background: white';
    foot.innerHTML = '<p>A caption in the slide</p><a href="#slide">A link in the slide</a><button type="button">A button in the slide</button>';
    cell.append(foot);
  });
  await quiet(page, [
    { name: 'a text in the slide', view: carousel, target: carousel.getByText('A caption in the slide', { exact: true }) },
    { name: 'a link in the slide', view: carousel, target: carousel.getByRole('link', { name: 'A link in the slide' }) },
    { name: 'a button in the slide', view: carousel, target: carousel.getByRole('button', { name: 'A button in the slide' }) },
  ]);
});

test('over a Hero carousel the label opens over its slides and stays away from its heading and button', async ({ page }) => {
  const hero = viewport(page, HERO);
  await hero.evaluate((el) => el.scrollIntoView({ block: 'center' }));
  if (HERO_OVERLAY !== null) {
    // What lies uppermost over the viewport, in 40 px steps: the overlay (the empty layer after the slides, which hold
    // the stage: hero-carousel's template) or the content over it, never a slide.
    const uppermost = await hero.evaluate((el) => {
      const overlay = el.parentElement?.parentElement?.nextElementSibling ?? null;
      const r = el.getBoundingClientRect();
      const found = new Set<string>();
      for (let y = Math.max(r.top, 0) + 20; y < Math.min(r.bottom, innerHeight) - 20; y += 40) {
        for (let x = Math.max(r.left, 0) + 20; x < Math.min(r.right, innerWidth) - 20; x += 40) {
          const top = document.elementFromPoint(x, y);
          found.add(top === null ? 'nothing' : el.contains(top) ? 'a slide' : top === overlay && overlay.childElementCount === 0 ? 'the overlay' : 'another layer');
        }
      }
      return [...found];
    });
    expect(uppermost, `${HERO_OVERLAY}: the known fault is gone or has changed, a slide is uppermost now: take it out (HERO_OVERLAY null)`).not.toContain('a slide');
    expect(uppermost, 'the overlay is what takes the pointer').toContain('the overlay');
    test.info().annotations.push({ type: 'known', description: HERO_OVERLAY });
    return;
  }
  const section = page.locator('section', { has: page.getByRole('heading', { name: HERO, exact: true }) }).last();
  await quiet(page, [
    { name: 'the Hero\'s heading', view: hero, target: section.getByRole('heading', { name: HERO, exact: true }) },
    { name: 'the Hero\'s button', view: hero, target: section.getByRole('link', { name: 'Get in touch' }) },
  ]);
});

test('the system cursor is the carousel\'s own, the label is hidden from assistive technology, and the carousels\' controls keep the keyboard', async ({ page, browserName }) => {
  const cursors = await page.evaluate(() => ({
    viewports: [...document.querySelectorAll('[data-fl-cursor]')].map((el) => getComputedStyle(el).cursor),
    none: [...document.querySelectorAll('*')].filter((el) => getComputedStyle(el).cursor === 'none').length,
  }));
  expect(cursors).toEqual({ viewports: ['grab', 'grab'], none: 0 });
  const layer = await page.evaluate(() => {
    const el = document.querySelector('[data-fl-cursor-layer]')!;
    return {
      hidden: el.closest('[aria-hidden="true"]') !== null && el.querySelector('[data-fl-cursor-label]')!.closest('[aria-hidden="true"]') !== null,
      focusable: el.querySelectorAll('a[href], button, input, select, textarea, [tabindex], [contenteditable]').length,
    };
  });
  expect(layer).toEqual({ hidden: true, focusable: 0 });
  for (const heading of [CAROUSEL, HERO]) {
    expect(await drawn(page, heading), `${heading}: the controls its preset draws`).toEqual(DRAWN[heading]);
  }
  // The keyboard reaches each control each carousel draws, from the top of the page.
  const key = browserName === 'webkit' ? 'Alt+Tab' : 'Tab';
  const reached = new Set<string>();
  await page.evaluate(() => window.scrollTo(0, 0));
  for (let i = 0; i < 80; i++) {
    await page.keyboard.press(key);
    // The carousel control with the keyboard (prev, next, or a dot of dots), named by the heading of the innermost
    // Section holding it.
    const node = await page.evaluate(() => {
      const el = document.activeElement;
      const control = el?.getAttribute('data-fl-carousel-control') ?? el?.parentElement?.getAttribute('data-fl-carousel-control') ?? null;
      const section = el?.closest('section');
      if (!control || !section) return null;
      return `${section.querySelector('h1, h2, h3, h4, h5, h6')?.textContent?.trim()} ${control}`;
    });
    if (node !== null) reached.add(node);
  }
  for (const heading of [CAROUSEL, HERO]) {
    for (const name of DRAWN[heading]) {
      expect([...reached], `${heading} › ${name} by the keyboard`).toContain(`${heading} ${name}`);
    }
  }
});

test('the label reads 4.5:1 or more on its own background, once faded in', async ({ page }) => {
  const want = await expected(page);
  const [x, y] = await aim(viewport(page, CAROUSEL));
  await page.mouse.move(x, y);
  await frames(page);
  await page.waitForTimeout(want.duration * 2);
  const ratio = await page.evaluate(() => {
    const label = document.querySelector('[data-fl-cursor-label]')!;
    const style = getComputedStyle(label);
    // A canvas paints a computed colour in whatever syntax the engine writes it and reads it back as 8-bit sRGB.
    const paint = document.createElement('canvas').getContext('2d', { willReadFrequently: true })!;
    const rgba = (colour: string) => {
      paint.clearRect(0, 0, 1, 1);
      paint.fillStyle = colour;
      paint.fillRect(0, 0, 1, 1);
      return [...paint.getImageData(0, 0, 1, 1).data];
    };
    const lum = (c: number[]) =>
      c.slice(0, 3).map((v) => v / 255).map((v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)).reduce((sum, v, i) => sum + v * [0.2126, 0.7152, 0.0722][i], 0);
    const [text, ground] = [rgba(style.color), rgba(style.backgroundColor)];
    const [a, b] = [lum(text), lum(ground)].sort((p, q) => q - p);
    return { ratio: (a + 0.05) / (b + 0.05), opaque: ground[3] === 255 };
  });
  expect(ratio.opaque, 'the label paints its own background').toBe(true);
  expect(ratio.ratio).toBeGreaterThanOrEqual(CONTRAST);
});

test('a scroll that carries the carousel from under a still pointer closes the label', async ({ page }) => {
  // The pointer on a slide's picture within the column of the text after the carousels, so the wheel brings that text
  // under it, not the margin beside it.
  const view = viewport(page, CAROUSEL);
  const text = page.locator('section', { has: page.getByRole('heading', { name: AFTER, exact: true }) }).last().locator('p').first();
  const column = (await text.boundingBox())!;
  const [x, y] = await aim(view, Math.max(0, Math.ceil(column.x - (await view.boundingBox())!.x)));
  expect(x, 'the pointer within the text\'s column').toBeLessThan(column.x + column.width);
  await page.mouse.move(x, y);
  await frames(page);
  expect((await state(page)).open).toBe(true);
  const box = (await text.boundingBox())!;
  await page.mouse.wheel(0, Math.round(box.y + box.height / 2 - y));
  await expect.poll(() => page.evaluate(([px, py]) => document.elementFromPoint(px, py)?.closest('p')?.textContent?.slice(0, 20) ?? null, [x, y]), { message: 'the text under the pointer after the wheel' }).not.toBeNull();
  await frames(page);
  expect((await state(page)).open).toBe(false);
});

test('the pointer\'s place is written once a frame, however many moves the frame saw', async ({ page }) => {
  const [x, y] = await aim(viewport(page, CAROUSEL));
  const writes = await page.evaluate(async ([px, py]) => {
    const target = document.elementFromPoint(px, py)!;
    const original = CSSStyleDeclaration.prototype.setProperty;
    let count = 0;
    CSSStyleDeclaration.prototype.setProperty = function (property: string, ...rest: [string | null, string?]) {
      if (property === '--fl-cursor-x') count++;
      return original.call(this, property, ...rest);
    };
    try {
      await new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done)));
      count = 0;
      for (let i = 0; i < 20; i++) {
        target.dispatchEvent(new PointerEvent('pointermove', { bubbles: true, pointerType: 'mouse', clientX: px + i, clientY: py }));
      }
      await new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done)));
      return count;
    } finally {
      CSSStyleDeclaration.prototype.setProperty = original;
    }
  }, [x, y]);
  expect(writes).toBe(1);
});

test('under reduced motion the label never shows', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  const [x, y] = await aim(viewport(page, CAROUSEL));
  await page.mouse.move(x, y);
  await frames(page);
  expect(await page.evaluate(() => matchMedia('(prefers-reduced-motion: reduce)').matches)).toBe(true);
  expect((await state(page)).open).toBe(false);
});

test('a touch never shows the label', async ({ browser, browserName }) => {
  // Firefox's Playwright refuses isMobile; a touch screen alone gives its pointer events the touch type.
  const context = await browser.newContext({ viewport: SIZE, hasTouch: true, ...(browserName === 'firefox' ? {} : { isMobile: true }) });
  await serveRemoteCopies(context);
  retryNetworkChanges(context);
  const page = await context.newPage();
  try {
    await page.goto(PAGE);
    await viewport(page, CAROUSEL).scrollIntoViewIfNeeded();
    const [x, y] = await aim(viewport(page, CAROUSEL));
    await page.touchscreen.tap(x, y);
    await frames(page);
    expect((await state(page)).open).toBe(false);
  } finally {
    await context.close();
  }
});

test('Chromium: the label moves the layout nothing, and at 4× CPU writes at most once a frame', async ({ page, browserName }) => {
  test.skip(browserName !== 'chromium', 'layout shifts and CPU throttling are Chromium\'s');
  await page.evaluate(() => {
    (window as unknown as { shifts: number }).shifts = 0;
    new PerformanceObserver((list) => {
      for (const entry of list.getEntries()) (window as unknown as { shifts: number }).shifts += (entry as unknown as { value: number }).value;
    }).observe({ type: 'layout-shift' });
  });
  const cdp = await page.context().newCDPSession(page);
  await cdp.send('Emulation.setCPUThrottlingRate', { rate: 4 });
  try {
    await page.evaluate(() => {
      const w = window as unknown as { ticks: number[]; writes: number[] };
      w.ticks = [];
      w.writes = [];
      let count = 0;
      const original = CSSStyleDeclaration.prototype.setProperty;
      CSSStyleDeclaration.prototype.setProperty = function (property: string, ...rest: [string | null, string?]) {
        if (property === '--fl-cursor-x') count++;
        return original.call(this, property, ...rest);
      };
      const tick = (t: number) => {
        w.ticks.push(t);
        w.writes.push(count);
        count = 0;
        if (w.ticks.length < 300) requestAnimationFrame(tick);
        else CSSStyleDeclaration.prototype.setProperty = original;
      };
      requestAnimationFrame(tick);
    });
    const [x, y] = await aim(viewport(page, CAROUSEL));
    const [x2] = await aim(viewport(page, CAROUSEL), 600);
    await page.mouse.move(x, y);
    await page.mouse.move(x2, y, { steps: 120 });
    await page.waitForFunction(() => (window as unknown as { ticks: number[] }).ticks.length >= 300, undefined, { timeout: 30_000 });
    const read = await page.evaluate(() => {
      const w = window as unknown as { ticks: number[]; writes: number[]; shifts: number };
      return { ticks: w.ticks, writes: w.writes, shifts: w.shifts };
    });
    const gaps = read.ticks.slice(1).map((t, i) => t - read.ticks[i]);
    // The frame times measure the machine, not the code: a reading, not a check.
    test.info().annotations.push({ type: 'reading', description: `4× CPU: ${gaps.length} frames, the largest gap ${Math.max(...gaps).toFixed(1)} ms, ${gaps.filter((g) => g > 17.7).length} over 17.7 ms` });
    expect(read.writes.filter((w) => w > 0).length, 'the move wrote').toBeGreaterThan(0);
    expect(Math.max(...read.writes), 'writes in one frame').toBeLessThanOrEqual(1);
    expect(read.shifts, 'layout shift while the label moves').toBe(0);
  } finally {
    await cdp.send('Emulation.setCPUThrottlingRate', { rate: 1 });
  }
});
