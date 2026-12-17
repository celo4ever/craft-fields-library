import { readFileSync, readdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Locator, type Page } from '../test';

// Motion (docs/specs/MOTION.md, resources/runtime/HOOKS.md §19) on the fixture site's /fixture-motions: a Features block
// below the fold on a fixture preset whose title fades in on load, whose items rise as they scroll into view, 100 ms
// apart, and whose item titles wiggle while their item is hovered; and no motion at all under reduced motion. Below it, a
// Features block whose items and their titles change colour on the item's hover with the transition «Only what changes»
// at the Brand's fast duration (B5a): each transitions only its colour. On /fixture-parallax a Content block's picture
// plays Parallax 10% With the scroll in a frame that clips: it moves with the scroll, both ways, across the screen under
// the sticky header, drawn 1.1 times as large so no edge shows; it stands still under reduced motion and in the page's
// first block. A preset's
// transitions (docs/specs/A11Y.md) run on the guide's live previews of the shipped presets, none runs under reduced
// motion, and none transitions every property. A focus ring shows at once, at its full size and in its colour.
// READ-ONLY.

const plugin = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');

/**
 * @pre none.
 * @post Returns every shipped preset as '<component>/<handle>', from src/components/<component>/presets/*.json.
 */
function shipped(): string[] {
  const components = resolve(plugin, 'src/components');
  return readdirSync(components)
    .filter((c) => !c.startsWith('_'))
    .flatMap((c) => {
      let files: string[];
      try {
        files = readdirSync(resolve(components, c, 'presets')).filter((f) => f.endsWith('.json')).sort();
      } catch {
        return [];
      }
      return files.map((f) => {
        const preset = JSON.parse(readFileSync(resolve(components, c, 'presets', f), 'utf8'));
        return `${preset.component as string}/${preset.handle as string}`;
      });
    });
}

/**
 * @pre page shows a page.
 * @post Returns how many of its elements and their ::before and ::after would transition a change (a transition
 *       duration or delay above 0), leaving out Formie's own fields, whose theme times its focus ring.
 */
async function transitioning(page: Page): Promise<number> {
  return page.evaluate(() => {
    const running = (values: string): boolean => values.split(',').some((value) => parseFloat(value) > 0);
    let count = 0;
    for (const el of document.querySelectorAll('body *')) {
      if ([...el.classList].some((name) => name.startsWith('formie-') || name.startsWith('fui-'))) {
        continue;
      }
      for (const pseudo of [null, '::before', '::after']) {
        const style = getComputedStyle(el, pseudo);
        if ((pseudo === null || style.content !== 'none') && (running(style.transitionDuration) || running(style.transitionDelay))) {
          count++;
        }
      }
    }
    return count;
  });
}

/**
 * @pre page shows a page.
 * @post Returns its elements, and their ::before and ::after, that would transition every property of a change (a
 *       transition duration above 0 with transition-property all, its initial value), each as '<tag>[<classes>]',
 *       leaving out Formie's own fields as transitioning() does.
 */
async function transitioningAll(page: Page): Promise<string[]> {
  return page.evaluate(() => {
    const running = (values: string): boolean => values.split(',').some((value) => parseFloat(value) > 0);
    const found: string[] = [];
    for (const el of document.querySelectorAll('body *')) {
      if ([...el.classList].some((name) => name.startsWith('formie-') || name.startsWith('fui-'))) {
        continue;
      }
      for (const pseudo of [null, '::before', '::after']) {
        const style = getComputedStyle(el, pseudo);
        const all = style.transitionProperty.split(',').some((property) => property.trim() === 'all');
        if ((pseudo === null || style.content !== 'none') && all && running(style.transitionDuration)) {
          found.push(`${el.tagName.toLowerCase()}${pseudo ?? ''}[${el.getAttribute('class') ?? ''}]`);
        }
      }
    }
    return found;
  });
}

/**
 * @pre page shows a page.
 * @post Returns the CSS transitions running on it, each as '<property> <duration in ms>'.
 */
async function transitions(page: Page): Promise<string[]> {
  return page.evaluate(() =>
    document.getAnimations().filter((animation) => animation instanceof CSSTransition)
      .map((animation) => `${(animation as CSSTransition).transitionProperty} ${String(animation.effect?.getComputedTiming().duration)}`),
  );
}

/**
 * @pre page shows a page that loads the Brand CSS.
 * @post Returns the Brand's duration variable on the root, in ms: the built stylesheet may write it in seconds, as its
 *       minifier turns 200ms into .2s.
 */
async function brandMs(page: Page, variable: string): Promise<number> {
  return page.evaluate((name) => {
    const value = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    return value.endsWith('ms') ? parseFloat(value) : parseFloat(value) * 1000;
  }, variable);
}

/**
 * @pre block is attached.
 * @post Returns the CSS transitions running on block and its descendants, each as '<property> <duration in ms>', sorted.
 */
async function transitionsIn(block: Locator): Promise<string[]> {
  return block.evaluate((root) =>
    document.getAnimations().filter((animation) => animation instanceof CSSTransition && animation.effect instanceof KeyframeEffect && animation.effect.target !== null && root.contains(animation.effect.target))
      .map((animation) => `${(animation as CSSTransition).transitionProperty} ${String(animation.effect?.getComputedTiming().duration)}`)
      .sort(),
  );
}

/**
 * @pre el is attached.
 * @post Returns the computed animation properties of el that a motion sets, and its opacity.
 */
async function motionOf(el: Locator): Promise<{ name: string; state: string; delay: string; opacity: string }> {
  return el.evaluate((node) => {
    const style = getComputedStyle(node);
    return { name: style.animationName, state: style.animationPlayState, delay: style.animationDelay, opacity: style.opacity };
  });
}

test('an element whose motion plays on load plays the Brand motion its preset names', async ({ page }) => {
  await page.goto('/fixture-motions');
  const title = page.getByRole('heading', { name: 'Three steps' });

  expect((await motionOf(title)).name).toBe('fl-motion-fade-in');
  await expect(title).not.toHaveAttribute('data-fl-motion');
});

test('items that play When in view wait at their first keyframe below the fold, then play as they scroll in, 100 ms apart', async ({ page }) => {
  await page.goto('/fixture-motions');
  await expect(page.locator('html')).toHaveAttribute('data-fl-motion-ready', '');
  const items = page.locator('[data-fl-motion]');
  await expect(items).toHaveCount(3);

  for (const item of await items.all()) {
    await expect(item).not.toHaveAttribute('data-fl-in-view');
    expect(await motionOf(item)).toMatchObject({ name: 'fl-motion-rise', state: 'paused', opacity: '0' });
  }

  await items.first().scrollIntoViewIfNeeded();
  for (const item of await items.all()) {
    await expect(item).toHaveAttribute('data-fl-in-view', '');
  }
  expect(await Promise.all((await items.all()).map(async (item) => (await motionOf(item)).delay))).toEqual(['0s', '0.1s', '0.2s']);
  await expect.poll(async () => (await motionOf(items.last())).opacity, { timeout: 3000 }).toBe('1');
});

test('items below the fold still wait at their first keyframe when the script arrives after the stylesheet, and play as they scroll in (R12)', async ({ page }) => {
  // The site's scripts held back past the motion's 600 ms and its stagger, as a slow network may deliver a deferred
  // module after the stylesheet has started every motion.
  await page.route(/\/dist\/assets\/[^/]+\.js$/, async (route) => {
    await new Promise((resolve) => setTimeout(resolve, 1500));
    await route.continue();
  });
  await page.goto('/fixture-motions');
  await expect(page.locator('html')).toHaveAttribute('data-fl-motion-ready', '', { timeout: 10_000 });
  const items = page.locator('[data-fl-motion]');
  await expect(items).toHaveCount(3);

  for (const item of await items.all()) {
    await expect(item).not.toHaveAttribute('data-fl-in-view');
    await expect.poll(async () => motionOf(item)).toMatchObject({ name: 'fl-motion-rise', state: 'paused', opacity: '0' });
  }

  await items.first().scrollIntoViewIfNeeded();
  await expect(items.last()).toHaveAttribute('data-fl-in-view', '');
  await expect.poll(async () => (await motionOf(items.last())).opacity, { timeout: 3000 }).toBe('1');
});

test('an item title wiggles while its item is hovered, without the item\'s stagger delay', async ({ page }) => {
  await page.goto('/fixture-motions');
  const item = page.locator('[data-fl-motion]').nth(2);
  await item.scrollIntoViewIfNeeded();
  await expect(item).toHaveAttribute('data-fl-in-view', '');
  const title = item.getByRole('heading', { name: 'Launch' });

  expect((await motionOf(title)).name).toBe('none');
  await item.hover();
  await expect.poll(async () => (await motionOf(title)).name).toBe('fl-motion-wiggle');
  expect((await motionOf(title)).delay).toBe('0s');
});

test('under reduced motion nothing moves and nothing waits hidden', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto('/fixture-motions');

  expect((await motionOf(page.getByRole('heading', { name: 'Three steps' }))).name).toBe('none');
  for (const item of await page.locator('[data-fl-motion]').all()) {
    expect(await motionOf(item)).toMatchObject({ name: 'none', opacity: '1' });
  }
});

test('a long list played on load without the runtime starts its last item within the Brand\'s stagger span', async ({ page }) => {
  // Without the runtime's script the stylesheet's place in the list (:nth-child) staggers the items, as on a page whose
  // script hasn't arrived; the motion's delay stops at the span, so the twelfth item of a 60 ms list waits 400 ms, not 660.
  await page.route(/\.js(\?|$)/, (route) => route.abort());
  await page.goto('/fixture-motions');
  const delays = await page.evaluate(() => {
    const list = document.createElement('ul');
    list.innerHTML = Array.from({ length: 12 }, (_, i) => `<li class="fl-motion-rise fl-motion-stagger-60">${i}</li>`).join('');
    document.body.append(list);
    return [...list.children].map((item) => parseFloat(getComputedStyle(item).animationDelay) * 1000);
  });
  const span = await brandMs(page, '--fl-stagger-span');

  expect(span).toBeGreaterThan(0);
  expect(delays.slice(0, 3).map(Math.round)).toEqual([0, 60, 120]);
  expect(Math.round(delays[11])).toBe(Math.min(660, span));
  expect(Math.max(...delays)).toBeLessThanOrEqual(span);
});

test('under reduced motion no shipped preset transitions a change, and without it they do', async ({ page }) => {
  test.setTimeout(300_000);
  const moving: string[] = [];
  let withMotion = 0;
  for (const preset of shipped()) {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto(`/docs/preview/${preset}`);
    const count = await transitioning(page);
    if (count > 0) {
      moving.push(`${preset}: ${count}`);
    }
    if (preset.startsWith('button-style/') || preset.startsWith('faqs/') || preset.startsWith('nav/')) {
      await page.emulateMedia({ reducedMotion: 'no-preference' });
      withMotion += await transitioning(page);
    }
  }

  expect(moving).toEqual([]);
  expect(withMotion).toBeGreaterThan(0);
});

test('no shipped preset transitions every property: a duration times only the properties its element\'s states change', async ({ page }) => {
  test.setTimeout(300_000);
  const timingAll: string[] = [];
  for (const preset of shipped()) {
    await page.goto(`/docs/preview/${preset}`);
    for (const element of await transitioningAll(page)) {
      timingAll.push(`${preset}: ${element}`);
    }
  }

  expect(timingAll).toEqual([]);
});

test('a focus ring shows at once, at its full size and in its colour, on a button, a link and a field', async ({ page, browserName }) => {
  const key = browserName === 'webkit' ? 'Alt+Tab' : 'Tab';
  const ring = (): Promise<{ look: string; fading: string[] }> => page.evaluate(() => {
    const el = document.activeElement as Element;
    const style = getComputedStyle(el);
    return {
      look: `${style.outlineStyle} ${style.outlineWidth} ${style.outlineOffset} ${style.outlineColor}`,
      fading: document.getAnimations().filter((animation) => animation instanceof CSSTransition && animation.effect instanceof KeyframeEffect && animation.effect.target === el)
        .map((animation) => (animation as CSSTransition).transitionProperty).filter((property) => property.startsWith('outline')),
    };
  });
  for (const [preset, path, selector] of [
    ['button-style/primary', '/docs/preview/button-style/primary', 'body a[href]'],
    ['link-style/primary', '/docs/preview/link-style/primary', 'body a[href]'],
    // Formie's script adds a spam trap, a text field no visitor reaches, before the form's own fields.
    ['a Formie field', '/fixture-contact', 'form[data-formie-form] input.formie-input[type="text"]'],
  ] as const) {
    await page.goto(path);
    const target = page.locator(selector).first();
    await expect(target, preset).toBeAttached();
    for (let i = 0; i < 30 && !(await target.evaluate((el) => el === document.activeElement)); i++) {
      await page.keyboard.press(key);
    }
    await expect(target).toBeFocused();

    const first = await ring();
    await page.waitForTimeout(500);
    const settled = await ring();

    expect(first.fading, preset).toEqual([]);
    expect(first.look, preset).toBe(settled.look);
    expect(settled.look, preset).toMatch(/^solid 2px 2px /);
  }
});

test('a FAQ answer opens with its preset\'s transition, and at once under reduced motion', async ({ page }) => {
  for (const reducedMotion of ['no-preference', 'reduce'] as const) {
    await page.emulateMedia({ reducedMotion });
    await page.goto('/docs/preview/faqs/accordion');
    await page.locator('[aria-expanded="false"]').first().click();

    const running = await transitions(page);
    if (reducedMotion === 'reduce') {
      expect(running).toEqual([]);
    } else {
      // An answer opens at the Brand's base duration (the standard's disclosure row).
      expect(running).toContain(`grid-template-rows ${await brandMs(page, '--fl-duration-base')}`);
    }
  }
});

test('a button\'s hover colour fades in, and changes at once under reduced motion', async ({ page }) => {
  for (const reducedMotion of ['no-preference', 'reduce'] as const) {
    await page.emulateMedia({ reducedMotion });
    await page.goto('/docs/preview/button-style/primary');
    await page.mouse.move(0, 0);
    await page.locator('[data-fl-component="button-style"]').first().hover();

    const running = await transitions(page);
    if (reducedMotion === 'reduce') {
      expect(running).toEqual([]);
    } else {
      // A hover at the Brand's fast duration (the standard's hover row).
      expect(running).toContain(`background-color ${await brandMs(page, '--fl-duration-fast')}`);
    }
  }
});

test('an «Only what changes» transition runs only on what the hover changes, at the Brand\'s fast duration, and at once under reduced motion', async ({ page }) => {
  for (const reducedMotion of ['no-preference', 'reduce'] as const) {
    await page.emulateMedia({ reducedMotion });
    await page.goto('/fixture-motions');
    // The site's markup carries no editor hooks: the block is the Section around its heading.
    const block = page.locator('section', { has: page.getByRole('heading', { name: 'Three hovers', exact: true }) }).last();
    const item = block.getByText('Plan', { exact: true }).locator('xpath=ancestor::*[contains(@class, "group/item")][1]');
    await item.scrollIntoViewIfNeeded();
    await page.mouse.move(0, 0);
    // The Brand's fast duration, which the preset names.
    const fast = await brandMs(page, '--fl-duration-fast');
    await item.hover();

    const running = await transitionsIn(block);
    if (reducedMotion === 'reduce') {
      expect(running).toEqual([]);
    } else {
      expect(fast).toBeGreaterThan(0);
      expect(running).toEqual([`background-color ${fast}`, `color ${fast}`]);
      expect(await item.evaluate((el) => getComputedStyle(el).transitionProperty)).toBe('background-color');
    }
  }
});

/**
 * @pre page shows /fixture-parallax.
 * @post Returns the picture of the Content block under heading. The site's markup carries no editor hooks: the block is
 *       the Section around its heading, and the picture's frame, which clips it, is its parent.
 */
function parallaxPicture(page: Page, heading: string): Locator {
  return page.locator('section', { has: page.getByRole('heading', { name: heading, exact: true }) }).last().locator('img');
}

type ParallaxRead = {
  transform: string;
  scale: number;
  y: number;
  height: number;
  scrolled: number;
  wanted: number;
  padding: { top: number; bottom: number };
  drawn: { top: number; right: number; bottom: number; left: number };
  frame: { top: number; right: number; bottom: number; left: number };
  scrollers: string[];
};

/**
 * @pre image is a picture whose parent is its frame; at is how far its frame has crossed the screen, as the view
 *      timeline's cover range counts it over the scrollport: 0 with its top at the scrollport's bottom, 1 with its bottom
 *      at the scrollport's top.
 * @post Scrolls the page there, lets two frames pass so the scroll's timeline has run, and returns the picture's computed
 *       transform, its scale and translateY (1 and 0 with none), its height without the transform, the scroll reached and
 *       the one asked for, the root's scroll-padding it counted, the picture's box as the screen draws it and its
 *       frame's, and the boxes around the picture up to the page that are scroll containers (Hidden, Auto or Scroll),
 *       which a view timeline would follow instead of the page.
 */
async function parallaxAt(image: Locator, at: number): Promise<ParallaxRead> {
  return image.evaluate(async (img: HTMLImageElement, share) => {
    const frame = img.parentElement!;
    const box = frame.getBoundingClientRect();
    // view()'s inset is auto, so the scrollport is the viewport less the root's scroll-padding, which the nav runtime
    // sets to a sticky header's height (resources/runtime/HOOKS.md §1.1); auto pads nothing.
    const root = getComputedStyle(document.documentElement);
    const padding = { top: parseFloat(root.scrollPaddingTop) || 0, bottom: parseFloat(root.scrollPaddingBottom) || 0 };
    const wanted = box.top + scrollY - (innerHeight - padding.bottom) + share * (innerHeight - padding.top - padding.bottom + box.height);
    scrollTo(0, wanted);
    await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    const style = getComputedStyle(img);
    const m = new DOMMatrixReadOnly(style.transform === 'none' ? undefined : style.transform);
    const edges = (r: DOMRect) => ({ top: r.top, right: r.right, bottom: r.bottom, left: r.left });
    const scrollers: string[] = [];
    for (let el = img.parentElement; el !== null && el !== document.body; el = el.parentElement) {
      const s = getComputedStyle(el);
      if ([s.overflowX, s.overflowY].some((value) => ['hidden', 'auto', 'scroll'].includes(value))) {
        scrollers.push(`${el.tagName.toLowerCase()}.${[...el.classList].join('.')}`);
      }
    }
    return {
      transform: style.transform, scale: Math.hypot(m.a, m.b), y: m.f, height: img.offsetHeight, scrolled: scrollY, wanted, padding,
      drawn: edges(img.getBoundingClientRect()), frame: edges(frame.getBoundingClientRect()), scrollers,
    };
  }, at);
}

test('a picture that plays Parallax 10% With the scroll moves 10 % of its height inside its frame as it crosses the screen, and back, drawn 1.1 times as large with no edge showing', async ({ page }) => {
  await page.goto('/fixture-parallax');
  // Each engine the suite runs plays scroll-driven animations (Chromium 115, Safari 26, Firefox 159): without them the
  // picture would stand still on purpose (resources/css/motion.css), which no check below could tell from a fault.
  expect(await page.evaluate(() => CSS.supports('animation-timeline', 'view()'))).toBe(true);
  const image = parallaxPicture(page, 'A picture that moves with the scroll');
  await expect(image).toHaveClass(/(^|\s)fl-motion-parallax-10(\s|$)/);
  await expect(image).toHaveClass(/(^|\s)fl-scroll-linked(\s|$)/);

  const reads: Array<[number, ParallaxRead]> = [];
  // Down the page, then back up it: the scroll drives the motion both ways.
  for (const at of [0, 0.5, 1, 0.5, 0]) {
    const read = await parallaxAt(image, at);
    reads.push([at, read]);
    const where = `at ${at} of the screen (${read.transform}; scroll-padding ${read.padding.top}/${read.padding.bottom} px; scroll containers around it: ${read.scrollers.join(', ') || 'none'})`;
    expect(Math.abs(read.scrolled - read.wanted), `the page scrolls ${where}`).toBeLessThanOrEqual(1);
    expect(read.scale, `scale ${where}`).toBeCloseTo(1.1, 3);
    // Half a pixel: the timeline reads within a hundredth of one, and one that left out the header's padding would read
    // about a pixel off at the middle.
    expect(Math.abs(read.y - (at - 0.5) * 0.1 * read.height), `translateY ${read.y} px of a ${read.height} px picture ${where}`).toBeLessThanOrEqual(0.5);
    // The scale is the smallest that hides the travel, so at either end the far edge meets the frame's exactly (and is
    // off the screen then): half a pixel is the drawing's rounding.
    for (const side of ['top', 'left'] as const) {
      expect(read.drawn[side], `the picture's ${side} edge ${where}`).toBeLessThanOrEqual(read.frame[side] + 0.5);
    }
    for (const side of ['bottom', 'right'] as const) {
      expect(read.drawn[side], `the picture's ${side} edge ${where}`).toBeGreaterThanOrEqual(read.frame[side] - 0.5);
    }
  }
  // A value at each place could still be one value held still: the two ends are 10 % of the picture apart.
  expect(Math.abs(reads[2][1].y - reads[0][1].y)).toBeGreaterThan(1);
});

test('under reduced motion a parallax picture stands still', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto('/fixture-parallax');
  const image = parallaxPicture(page, 'A picture that moves with the scroll');
  for (const at of [0, 0.5, 1]) {
    expect((await parallaxAt(image, at)).transform, `at ${at} of the screen`).toBe('none');
  }
});

test('the page\'s first block plays no parallax: its picture carries no motion and stands still', async ({ page }) => {
  await page.goto('/fixture-parallax');
  const image = parallaxPicture(page, 'A picture held still at the top');
  expect(await image.evaluate((img) => [...img.classList].filter((name) => name.startsWith('fl-motion-') || name === 'fl-scroll-linked'))).toEqual([]);
  expect(await image.evaluate((img) => getComputedStyle(img).transform)).toBe('none');
});
