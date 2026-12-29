// @vitest-environment happy-dom
/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createCamera, type Camera } from '../../src/brand/motionCamera';
import { DEMO_HOVER } from '../../src/brand/motionMock';
import type { Zone } from '../../src/brand/motionTab';
import type { BrandModel, MotionSample } from '../../src/brand/types';

// The Motion tab's camera and demos (docs/specs/MOTION-SYSTEM.md §8), with the prototype's timings.
const fixtures = JSON.parse(readFileSync(resolve(__dirname, 'fixtures/brand-v2.json'), 'utf8')) as Record<string, { model: BrandModel }>;
const TEXTS: MotionSample = { name: 'Vela', host: 'vela.example', links: ['Projects', 'Studio', 'Approach', 'Contact'], headline: 'Move unhurried' };

let draft: BrandModel;
let parts: Array<Zone | null>;
let camera: Camera;

/** Sets the draft's choices and values. */
function choose(motionSystem: Record<string, string>, values: Record<string, number | string> = {}): void {
  draft = { ...draft, motionSystem: { ...draft.motionSystem, ...motionSystem }, motionValues: values };
}

const q = (selector: string): HTMLElement => document.querySelector(selector) as HTMLElement;
const hovered = (): string[] => Array.from(document.querySelectorAll(`[${DEMO_HOVER}]`)).map((el) => el.textContent ?? '');

beforeEach(() => {
  vi.useFakeTimers();
  draft = structuredClone(fixtures.default!.model);
  parts = [];
  document.documentElement.setAttribute('data-fl-motion-ready', '');
  camera = createCamera(document, window as Window & typeof globalThis, { model: () => draft, onPart: (zone) => parts.push(zone) });
  camera.render(TEXTS);
});

afterEach(() => {
  camera.destroy();
  document.body.innerHTML = '';
  delete document.body.dataset.focus;
  vi.useRealTimers();
});

describe('the mock', () => {
  it('writes the site\'s texts, and rewrites only what a choice changes', () => {
    expect(q('[data-mock-home]').textContent).toBe('Vela');
    expect(Array.from(document.querySelectorAll('[data-mock-link]')).map((l) => l.textContent)).toEqual(TEXTS.links);
    expect(q('[data-mock-headline]').textContent).toBe('Move unhurried');
    const story = q('[data-mock-story]');

    (document.querySelectorAll('[data-mock-link]')[2] as HTMLElement).click();
    choose({ navHover: 'roll', titleEntrance: 'words', scrollIndicator: 'percent' });
    camera.render(TEXTS);
    expect(document.querySelectorAll('[data-mock-link].fx-text-swap > [data-fl-fx-layer="in"][aria-hidden="true"]')).toHaveLength(4);
    expect(q('[data-mock-link][aria-current="page"]').textContent, 'the current link stays').toBe('ApproachApproach');
    expect(document.querySelectorAll('[data-mock-headline] .fl-sys-w')).toHaveLength(2);
    expect(q('[data-mock-headline] .fl-sys-sr').textContent).toBe('Move unhurried');
    expect(q('[data-fl-scroll-progress] .fl-sys-progress-text').textContent).toBe('00%');
    expect(q('[data-mock-story]'), 'the rest of the page stays').toBe(story);

    camera.render({ ...TEXTS, name: 'Lumen' });
    expect([q('[data-mock-home]').textContent, q('[data-mock-footer]').textContent, q('[data-mock-view]').textContent]).toEqual(['Lumen', 'Lumen', 'Lumen · New view']);
  });
});

describe('the camera', () => {
  it('spotlights the part aimed at and frames it, and shows the whole page on the overview', () => {
    camera.aim('nav', false);
    expect(document.body.dataset.focus).toBe('nav');
    expect(q('[data-mock-focus]').hasAttribute('data-visible')).toBe(true);

    camera.aim('progress', false);
    expect(document.body.dataset.focus).toBe('progress');
    expect(q('[data-mock-focus]').hasAttribute('data-visible'), 'the indicator is not framed').toBe(false);

    camera.aim('overview', false);
    expect(document.body.dataset.focus).toBeUndefined();
    camera.aim('scroll', false);
    expect(document.body.dataset.focus, 'the scroll speed shows the whole page').toBeUndefined();
  });

  it('frames the showcase for the reveal while it scrubs, the hero\'s picture otherwise', () => {
    camera.aim('frame', false);
    expect(document.body.dataset.reveal).toBe('auto');
    choose({ scrollReveal: 'scrub' });
    camera.aim('frame', false);
    expect(document.body.dataset.reveal).toBe('scrub');
  });

  it('aims a click on a part while it shows the whole page, and moves the current link with the view', () => {
    q('[data-part="rows"]').click();
    q('[data-part="stats"]').click();
    q('[data-part="actions"]').click();
    q('[data-mock-headline]').click();
    expect(parts).toEqual(['rows', null, 'button', 'title']);

    (document.querySelectorAll('[data-mock-link]')[1] as HTMLElement).click();
    expect(q('[data-mock-link][aria-current="page"]').textContent).toBe('Studio');
    expect(document.querySelectorAll('[aria-current]')).toHaveLength(1);
    expect(q('[data-mock-view]').hidden).toBe(false);
  });
});

describe('the demos', () => {
  it('hovers the second link, then the third, then the hero\'s link, a step of the hover\'s time plus 260ms each', () => {
    choose({ rhythm: 'crisp' });
    camera.play('nav');
    expect(hovered()).toEqual(['Studio']);
    vi.advanceTimersByTime(439);
    expect(hovered()).toEqual(['Studio']);
    vi.advanceTimersByTime(1);
    expect(hovered()).toEqual(['Approach']);
    vi.advanceTimersByTime(440);
    expect(hovered()).toEqual(['See the work']);
    vi.advanceTimersByTime(440 + 120 - 1);
    expect(hovered()).toEqual(['See the work']);
    vi.advanceTimersByTime(1);
    expect(hovered()).toEqual([]);

    choose({ rhythm: 'soft' });
    camera.play('nav');
    vi.advanceTimersByTime(719);
    expect(hovered(), 'at most 720ms a step').toEqual(['Studio']);
  });

  it('hovers the hero\'s button for a step, and frames it', () => {
    choose({ rhythm: 'crisp' });
    camera.aim('button', false);
    expect(document.body.dataset.focus).toBe('button');
    expect(q('[data-mock-focus]').hasAttribute('data-visible')).toBe(true);
    camera.play('button');
    expect(document.querySelectorAll(`[${DEMO_HOVER}]`)).toEqual(document.querySelectorAll('[data-mock-button]'));
    vi.advanceTimersByTime(440 + 120);
    expect(hovered()).toEqual([]);
  });

  it('builds the hero\'s button and link rolling with their hovers, apart', () => {
    choose({ buttonHover: 'roll' });
    camera.render(TEXTS);
    expect(q('[data-mock-button]').classList.contains('fx-text-swap')).toBe(true);
    expect(q('[data-mock-button] [data-fl-fx-layer="in"]').getAttribute('aria-hidden')).toBe('true');
    expect(q('[data-mock-cta]').classList.contains('fx-text-swap')).toBe(false);
    choose({ buttonHover: 'lift', navHover: 'roll' });
    camera.render(TEXTS);
    expect(q('[data-mock-button]').classList.contains('fx-text-swap')).toBe(false);
    expect(q('[data-mock-cta]').querySelectorAll('[data-fl-fx-layer]')).toHaveLength(2);
  });

  it('rolls a padded button its whole height, as the site does: measured before a demo hovers it, and on a focus', () => {
    choose({ buttonHover: 'roll' });
    camera.render(TEXTS);
    const button = q('[data-mock-button]');
    let height = 31;
    Object.defineProperty(button, 'offsetHeight', { configurable: true, get: () => height });
    expect(button.style.getPropertyValue('--fl-fx-travel')).toBe('');
    camera.play('button');
    expect(button.hasAttribute(DEMO_HOVER)).toBe(true);
    expect(button.style.getPropertyValue('--fl-fx-travel')).toBe('31px');
    height = 35;
    button.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
    expect(button.style.getPropertyValue('--fl-fx-travel')).toBe('35px');
  });

  it('measures rolling nodes using win.Element rather than parent global Element across iframe realms', () => {
    const iframeDoc = document.implementation.createHTMLDocument('iframe');
    class ForeignElement {
      offsetHeight = 42;
      style = { setProperty: vi.fn() };
      closest(selector: string): this | null {
        return selector === '.fx-text-swap' ? this : null;
      }
    }
    const fakeWin = new Proxy(window, {
      get(target, prop) {
        if (prop === 'Element') {
          return ForeignElement;
        }
        const value = Reflect.get(target, prop, target);
        return typeof value === 'function' ? value.bind(target) : value;
      },
    }) as Window & typeof globalThis;
    const foreignCam = createCamera(iframeDoc, fakeWin, { model: () => draft, onPart: () => {} });
    foreignCam.render(TEXTS);
    const target = new ForeignElement();
    expect(target instanceof Element).toBe(false);
    const ev = new FocusEvent('focusin', { bubbles: true });
    Object.defineProperty(ev, 'target', { value: target });
    iframeDoc.dispatchEvent(ev);
    expect(target.style.setProperty).toHaveBeenCalledWith('--fl-fx-travel', '42px');
    foreignCam.destroy();
  });

  it('hovers the rows in turn, a step of the menu\'s time plus 280ms each, and clears them a step and 120ms on', () => {
    choose({ rhythm: 'crisp' });
    camera.play('rows');
    const step = 460;
    expect(hovered()).toHaveLength(1);
    vi.advanceTimersByTime(step);
    expect(hovered()).toHaveLength(1);
    expect(q(`.m-row[${DEMO_HOVER}]`)).toBe(document.querySelectorAll('.m-row')[1]);
    vi.advanceTimersByTime(step);
    expect(q(`.m-row[${DEMO_HOVER}]`)).toBe(document.querySelectorAll('.m-row')[2]);
    vi.advanceTimersByTime(step + 120);
    expect(hovered()).toEqual([]);
  });

  it('enters the headline again: held with its hook, released 30ms later', () => {
    choose({ titleEntrance: 'chars' });
    camera.render(TEXTS);
    camera.play('title');
    const headline = q('[data-mock-headline]');
    expect([headline.classList.contains('fl-role-headline'), headline.hasAttribute('data-fl-motion'), headline.hasAttribute('data-fl-in-view')]).toEqual([true, true, false]);
    vi.advanceTimersByTime(30);
    expect(headline.hasAttribute('data-fl-in-view')).toBe(true);

    camera.play('overview');
    expect(headline.hasAttribute('data-fl-in-view'), 'the overview replays the headline').toBe(false);
  });

  it('holds the hero\'s picture out of view and releases it 60ms later; nothing with no reveal', () => {
    choose({ scrollReveal: 'zoom' });
    camera.play('frame');
    const picture = q('[data-mock-frame]');
    expect([picture.hasAttribute('data-fl-motion'), picture.hasAttribute('data-fl-in-view')]).toEqual([true, false]);
    vi.advanceTimersByTime(60);
    expect(picture.hasAttribute('data-fl-in-view')).toBe(true);

    choose({ scrollReveal: 'none' });
    picture.removeAttribute('data-fl-motion');
    camera.play('frame');
    expect(picture.hasAttribute('data-fl-motion')).toBe(false);
  });

  it('releases the three figures with the hero\'s picture, one after another by their index', () => {
    choose({ scrollReveal: 'rise' });
    camera.play('frame');
    const figures = Array.from(document.querySelectorAll<HTMLElement>('[data-mock-frame], [data-part="stats"] > .fl-role-block'));
    expect(figures.map((el) => [el.style.getPropertyValue('--fl-motion-index'), el.hasAttribute('data-fl-in-view')])).toEqual([['0', false], ['1', false], ['2', false], ['3', false]]);
    vi.advanceTimersByTime(60);
    expect(figures.every((el) => el.hasAttribute('data-fl-in-view'))).toBe(true);
  });

  it('sweeps the indicator\'s progress, not the fill\'s transform, so the rail\'s corners follow its scale', () => {
    const animate = vi.fn(() => ({ cancel: vi.fn() }));
    Object.assign(HTMLElement.prototype, { animate });
    try {
      choose({ scrollIndicator: 'rail' });
      camera.render(TEXTS);
      camera.play('progress');
      expect(animate).toHaveBeenCalledTimes(1);
      expect(animate.mock.contexts[0]).toBe(q('.fl-sys-progress'));
      expect((animate.mock.calls[0] as unknown[])[0]).toEqual([
        { '--fl-scroll-progress': '0.04', offset: 0 },
        { '--fl-scroll-progress': '1', offset: 0.75 },
        { '--fl-scroll-progress': '0.68', offset: 1 },
      ]);
    } finally {
      delete (HTMLElement.prototype as { animate?: unknown }).animate;
    }
  });

  it('counts the percentage up and back down, 175ms a step, then follows the scroll again', () => {
    choose({ scrollIndicator: 'percent' });
    camera.render(TEXTS);
    camera.play('progress');
    const text = q('.fl-sys-progress-text');
    const seen: string[] = [];
    for (let i = 0; i < 7; i++) {
      vi.advanceTimersByTime(i === 0 ? 0 : 175);
      seen.push(text.textContent ?? '');
    }
    expect(seen).toEqual(['08%', '24%', '48%', '76%', '94%', '100%', '62%']);
    window.dispatchEvent(new Event('scroll'));
    expect(text.textContent, 'held while it sweeps').toBe('62%');
    vi.advanceTimersByTime(1250 - 6 * 175);
    expect(text.textContent).toBe('00%');
  });

  it('changes to the new view in a view transition and back once the entrance and 260ms have passed', () => {
    const start = vi.fn((update: () => void) => update());
    Object.assign(document, { startViewTransition: start });
    choose({ viewTransition: 'slide' }, { enterMs: 500 });
    camera.play('viewport');
    const view = q('[data-mock-view]');
    expect([view.hidden, start.mock.calls.length]).toEqual([false, 1]);
    vi.advanceTimersByTime(759);
    expect(view.hidden).toBe(false);
    vi.advanceTimersByTime(1);
    expect([view.hidden, start.mock.calls.length]).toEqual([true, 2]);

    choose({ viewTransition: 'instant' });
    camera.play('viewport');
    expect([view.hidden, start.mock.calls.length], 'the instant one changes at once').toEqual([false, 2]);
    delete (document as { startViewTransition?: unknown }).startViewTransition;
  });

  it('changes the view once the CSS transitions running in the mock have ended, and not at all if another demo starts', async () => {
    class Transition { playState = 'running'; finished: Promise<void>; constructor(done: Promise<void>) { this.finished = done; } }
    let end = (): void => {};
    let fading = new Transition(new Promise<void>((resolve) => { end = resolve; }));
    const start = vi.fn((update: () => void) => update());
    Object.assign(window, { CSSTransition: Transition });
    Object.assign(document, { startViewTransition: start, getAnimations: () => [fading, { playState: 'running', finished: new Promise(() => {}) }] });
    choose({ viewTransition: 'curtain' });

    camera.play('viewport');
    expect([start.mock.calls.length, q('[data-mock-view]').hidden]).toEqual([0, true]);
    end();
    await vi.waitFor(() => expect(start).toHaveBeenCalledTimes(1));
    expect(q('[data-mock-view]').hidden).toBe(false);

    fading = new Transition(new Promise<void>((resolve) => { end = resolve; }));
    camera.play('viewport');
    camera.play('rows');
    end();
    for (let tick = 0; tick < 10; tick += 1) {
      await Promise.resolve();
    }
    expect(start, 'a demo started meanwhile drops the pending view').toHaveBeenCalledTimes(1);
    delete (window as { CSSTransition?: unknown }).CSSTransition;
    delete (document as { startViewTransition?: unknown }).startViewTransition;
    delete (document as { getAnimations?: unknown }).getAnimations;
  });

  it('leaves the mock as a visitor finds it when another demo starts', () => {
    camera.play('nav');
    camera.play('title');
    expect(hovered()).toEqual([]);
    camera.play('viewport');
    camera.play('rows');
    expect(q('[data-mock-view]').hidden).toBe(true);
    camera.play('title');
    camera.play('nav');
    expect(q('[data-mock-headline]').hasAttribute('data-fl-in-view'), 'the headline is released').toBe(true);
  });
});
