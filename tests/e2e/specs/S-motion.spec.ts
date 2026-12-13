import { readFileSync, readdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Locator, type Page } from '../test';

// Motion (docs/specs/MOTION.md, resources/runtime/HOOKS.md §19) on the fixture site's /fixture-motions: a Features block
// below the fold on a fixture preset whose title fades in on load, whose items rise as they scroll into view, 100 ms
// apart, and whose item titles wiggle while their item is hovered; and no motion at all under reduced motion. A preset's
// transitions (docs/specs/A11Y.md) run on the guide's live previews of the shipped presets, and none runs under reduced
// motion.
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
 * @post Returns the CSS transitions running on it, each as '<property> <duration in ms>'.
 */
async function transitions(page: Page): Promise<string[]> {
  return page.evaluate(() =>
    document.getAnimations().filter((animation) => animation instanceof CSSTransition)
      .map((animation) => `${(animation as CSSTransition).transitionProperty} ${String(animation.effect?.getComputedTiming().duration)}`),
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

test('a FAQ answer opens with its preset\'s transition, and at once under reduced motion', async ({ page }) => {
  for (const reducedMotion of ['no-preference', 'reduce'] as const) {
    await page.emulateMedia({ reducedMotion });
    await page.goto('/docs/preview/faqs/accordion');
    await page.locator('[aria-expanded="false"]').first().click();

    const running = await transitions(page);
    if (reducedMotion === 'reduce') {
      expect(running).toEqual([]);
    } else {
      expect(running).toContain('grid-template-rows 300');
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
      expect(running).toContain('background-color 200');
    }
  }
});
