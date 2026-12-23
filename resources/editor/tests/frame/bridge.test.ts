// @vitest-environment happy-dom
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { compile } from 'tailwindcss';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { FORCE_ATTRS, FORCE_CSS, MEDIA_MARK, RENDER_EVENT, STAGE_LEAD, type Bridge } from '../../src/frame/bridge';
import { patchedClass } from '../../src/frame/classes';
import { labelSpot, spacingBands } from '../../src/frame/overlay';
import { OVERLAY_ATTR, isTopLevel, nodeElements, scopeOf, topLevelRoots } from '../../src/frame/hooks';
import { stampParent } from '../../src/protocol/messages';
import { findNode } from '../../src/core/manifest';
import { manifest, shippedPresets } from '../core/support';
import { CP_ORIGIN, classTokens, dispatchFromParent, fakeParent, loadBody, render, sendFromParent, setRect, startBridge } from './support';
import { init } from '../../../runtime/index.js';

let current: Bridge | null = null;

/**
 * @pre key names a captured render.
 * @post The body holds that render and a bridge runs on it; returns the bridge, its parent and runtime log.
 */
function boot(key: string, html: string = render(key).html) {
  loadBody(html);
  const started = startBridge();
  current = started.bridge;
  return started;
}

/**
 * @pre none.
 * @post Returns hero-split's render with a static token on its section: no library template writes one since P15,
 *       but an import's or a site template's element may, and a patch keeps it.
 */
function withStatic(): string {
  return render('hero-split').html.replace('data-fl-node="section" data-fl-static=""', 'data-fl-node="section" data-fl-static="relative"');
}

/**
 * @pre a bridge ran.
 * @post Returns the overlay's shadow root.
 */
function overlayRoot(): ShadowRoot {
  const host = document.querySelector(`[${OVERLAY_ATTR}]`);
  if (host === null || host.shadowRoot === null) {
    throw new Error('No overlay');
  }
  return host.shadowRoot;
}

afterEach(() => {
  current?.dispose();
  current = null;
  document.body.innerHTML = '';
  document.head.querySelectorAll('style[data-fl-force-style]').forEach((el) => el.remove());
  vi.restoreAllMocks();
});

describe('hooks', () => {
  it('scopes nested renders: testimonials-card nodes are not top-level', () => {
    loadBody(render('testimonials-grid').html);
    const roots = topLevelRoots(document);
    expect(roots).toHaveLength(1);
    expect(roots[0]?.getAttribute('data-fl-component')).toBe('testimonials');
    const card = document.querySelector('[data-fl-node="card"]');
    const role = document.querySelector('[data-fl-node="role"]');
    const container = document.querySelector('[data-fl-node="container"]');
    expect(card !== null && isTopLevel(card)).toBe(false);
    expect(role !== null && isTopLevel(role)).toBe(false);
    expect(container !== null && isTopLevel(container)).toBe(true);
    expect(nodeElements(document, 'card')).toHaveLength(0);
    expect(scopeOf(role as Element)).toEqual({ component: 'testimonials-card', presetUid: '0d764f8d-9c3c-415a-a96c-44a56b32d1ea' });
    expect(scopeOf(container as Element)).toEqual({ component: 'testimonials', presetUid: '78c60f1f-30ce-4af6-b904-a384ec55e2d7' });
  });
});

describe('bridge start and origin checks (Q34)', () => {
  it('posts ready with the content height to the parent, with the CP origin as target origin', () => {
    const { parent } = boot('hero-split');
    expect(parent.posted).toHaveLength(1);
    expect(parent.posted[0]?.targetOrigin).toBe(CP_ORIGIN);
    expect(parent.of('ready')).toEqual([{ v: 1, type: 'ready', height: expect.any(Number) }]);
  });

  it('adds its overlay host after the markup, outside the component', () => {
    boot('hero-split');
    const host = document.body.lastElementChild;
    expect(host?.hasAttribute(OVERLAY_ATTR)).toBe(true);
    expect(host?.closest('[data-fl-component]')).toBeNull();
    expect(host?.shadowRoot).not.toBeNull();
  });

  it('ignores messages from another source, another origin, or with a bad shape', () => {
    const { parent } = boot('hero-split');
    const before = document.querySelector('[data-fl-node="content"]')?.getAttribute('class');
    const patch = stampParent({ type: 'patch', nodes: { content: 'bg-red-500' } });
    dispatchFromParent(patch, fakeParent());
    dispatchFromParent(patch, parent, 'https://evil.test');
    dispatchFromParent({ type: 'patch', nodes: { content: 'bg-red-500' } }, parent);
    dispatchFromParent({ v: 1, type: 'patch', nodes: { content: 3 } }, parent);
    dispatchFromParent({ v: 2, type: 'patch', nodes: { content: 'bg-red-500' } }, parent);
    expect(document.querySelector('[data-fl-node="content"]')?.getAttribute('class')).toBe(before);
    dispatchFromParent(patch, parent);
    expect(document.querySelector('[data-fl-node="content"]')?.getAttribute('class')).toBe('bg-red-500');
  });
});

describe('layout (P11)', () => {
  it('reports the computed display of each node once, and again only when it changes', () => {
    const { bridge, parent } = boot('hero-split');
    bridge.refresh();
    const first = parent.of('layout');
    expect(first).toHaveLength(1);
    const content = document.querySelector('[data-fl-node="content"]') as HTMLElement;
    expect(first[0]?.displays.content).toBe(getComputedStyle(content).display);
    bridge.refresh();
    expect(parent.of('layout')).toHaveLength(1);
    content.style.display = 'grid';
    bridge.refresh();
    expect(parent.of('layout').at(-1)?.displays.content).toBe('grid');
  });
});

describe('layout of the top-level component only, when something may have changed it (P11)', () => {
  /**
   * @pre none.
   * @post Every pending animation frame of the bridge has run.
   */
  const nextFrame = (): Promise<void> => new Promise((resolve) => window.requestAnimationFrame(() => resolve()));

  it('reports the nodes of the top-level component, never those of a nested render', () => {
    const { bridge, parent } = boot('testimonials-grid');
    bridge.refresh();
    const displays = parent.of('layout').at(-1)?.displays ?? {};
    expect(Object.keys(displays)).toContain('container');
    expect(Object.keys(displays)).not.toContain('role');
    expect(Object.keys(displays).sort()).toEqual([...new Set([...document.querySelectorAll('[data-fl-node]')].filter(isTopLevel).map((el) => el.getAttribute('data-fl-node') ?? ''))].sort());
  });

  it('measures the layout after a patch, the preview states or a resize, not on a scroll', async () => {
    const { bridge, parent } = boot('hero-split');
    bridge.refresh();
    const reports = (): number => parent.of('layout').length;
    const content = document.querySelector('[data-fl-node="content"]') as HTMLElement;
    content.style.display = 'grid';
    window.dispatchEvent(new Event('scroll'));
    await nextFrame();
    expect(reports(), 'a scroll redraws the overlay and reads no display').toBe(1);
    sendFromParent(parent, { type: 'patch', nodes: { image: 'w-full' } });
    await nextFrame();
    expect(reports()).toBe(2);
    expect(parent.of('layout').at(-1)?.displays.content).toBe('grid');
    content.style.display = 'block';
    sendFromParent(parent, { type: 'states', states: [] });
    await nextFrame();
    expect(parent.of('layout').at(-1)?.displays.content).toBe('block');
    content.style.display = 'flex';
    window.dispatchEvent(new Event('resize'));
    await nextFrame();
    expect(parent.of('layout').at(-1)?.displays.content).toBe('flex');
  });
});

describe('patch', () => {
  it('sets class = compiled + data-fl-static on every element of the node', () => {
    const { parent } = boot('hero-split', withStatic());
    sendFromParent(parent, { type: 'patch', nodes: { button: 'text-lg font-bold', section: 'p-4' } });
    const buttons = document.querySelectorAll('[data-fl-node="button"]');
    expect(buttons).toHaveLength(2);
    for (const button of buttons) {
      expect(button.getAttribute('class')).toBe('text-lg font-bold');
    }
    expect(document.querySelector('[data-fl-node="section"]')?.getAttribute('class')).toBe('p-4 relative');
  });

  it('removes the class attribute when compiled and static are both empty', () => {
    const { parent } = boot('hero-split');
    sendFromParent(parent, { type: 'patch', nodes: { image: '' } });
    expect(document.querySelector('[data-fl-node="image"]')?.hasAttribute('class')).toBe(false);
  });

  it('patches the top-level component only, never a nested render with the same node id', () => {
    const { parent } = boot('testimonials-grid');
    const cardBefore = document.querySelector('[data-fl-node="card"]')?.getAttribute('class');
    sendFromParent(parent, { type: 'patch', nodes: { card: 'bg-red-500', container: 'grid gap-2' } });
    expect(document.querySelector('[data-fl-node="card"]')?.getAttribute('class')).toBe(cardBefore);
    expect(document.querySelector('[data-fl-node="container"]')?.getAttribute('class')).toBe('grid gap-2');
  });

  it('skips data-fl-server elements (PV5)', () => {
    const { parent } = boot('entries-blog');
    const before = [...document.querySelectorAll('[data-fl-node="button"]')].map((el) => el.getAttribute('class'));
    sendFromParent(parent, { type: 'patch', nodes: { button: 'w-full' } });
    expect([...document.querySelectorAll('[data-fl-node="button"]')].map((el) => el.getAttribute('class'))).toEqual(before);
  });

  it('keeps what a script changed since the render: a class it added stays, a static class it took away stays away', () => {
    const { parent } = boot('hero-split');
    const section = document.querySelector('[data-fl-node="section"]') as HTMLElement;
    section.classList.remove('relative');
    section.classList.add('is-open');
    sendFromParent(parent, { type: 'patch', nodes: { section: 'transition-all duration-500' } });
    expect(section.getAttribute('class')).toBe('transition-all duration-500 is-open');
    sendFromParent(parent, { type: 'patch', nodes: { section: 'transition-all duration-300' } });
    expect(section.getAttribute('class')).toBe('transition-all duration-300 is-open');
  });

  it('computes the carried-over class with patchedClass', () => {
    const known = new Set(['a', 'b', 'static', 'closed']);
    const next = patchedClass('a c', 'static closed', ['a', 'b', 'static', 'open'], known);
    expect(next.tokens).toEqual(['a', 'c', 'static', 'open']);
    expect([...next.known]).toEqual(['a', 'c', 'static', 'closed']);
  });
});

describe('replace', () => {
  it('swaps the component markup, keeps the overlay and the scroll, and starts the runtime on each root', () => {
    const scrollTo = vi.spyOn(window, 'scrollTo').mockImplementation(() => undefined);
    Object.defineProperty(window, 'scrollY', { configurable: true, value: 120 });
    const { parent, inits } = boot('hero-split');
    const host = document.querySelector(`[${OVERLAY_ATTR}]`);
    sendFromParent(parent, { type: 'replace', html: render('testimonials-grid').html });
    expect(document.querySelectorAll('[data-fl-component="hero"]')).toHaveLength(0);
    expect(document.querySelectorAll('[data-fl-component="testimonials"]')).toHaveLength(1);
    expect(document.querySelector(`[${OVERLAY_ATTR}]`)).toBe(host);
    expect(document.body.lastElementChild).toBe(host);
    expect(inits.map((el) => el.getAttribute('data-fl-component'))).toEqual(['testimonials']);
    expect(scrollTo).toHaveBeenCalledWith(expect.any(Number), 120);
    expect(parent.of('height').length).toBeGreaterThan(0);
    Object.defineProperty(window, 'scrollY', { configurable: true, value: 0 });
  });

  it('gives the new markup a fresh patch baseline', () => {
    const { parent } = boot('hero-split', withStatic());
    (document.querySelector('[data-fl-node="section"]') as HTMLElement).classList.remove('relative');
    sendFromParent(parent, { type: 'replace', html: withStatic() });
    sendFromParent(parent, { type: 'patch', nodes: { section: 'duration-100' } });
    expect(document.querySelector('[data-fl-node="section"]')?.getAttribute('class')).toBe('duration-100 relative');
  });

  it('tells a site\'s own script of each new root (fl:render, bubbling to the document) after the runtime started on it, and of nothing else', () => {
    loadBody(render('hero-split').html);
    const seen: { component: string | null; started: boolean }[] = [];
    let inits: Element[] = [];
    const listener = (event: Event) => {
      const root = event.target as Element;
      seen.push({ component: root.getAttribute('data-fl-component'), started: inits.includes(root) });
    };
    document.addEventListener(RENDER_EVENT, listener);
    const started = startBridge();
    current = started.bridge;
    inits = started.inits;
    sendFromParent(started.parent, { type: 'patch', nodes: { 'heading.title': 'text-center' } });
    expect(seen).toEqual([]);
    sendFromParent(started.parent, { type: 'replace', html: render('testimonials-grid').html + render('faqs-accordion').html });
    document.removeEventListener(RENDER_EVENT, listener);
    expect(seen).toEqual([{ component: 'testimonials', started: true }, { component: 'faqs', started: true }]);
  });

  it('finishes the swap when a site\'s listener throws', () => {
    const scrollTo = vi.spyOn(window, 'scrollTo').mockImplementation(() => undefined);
    const { parent } = boot('hero-split');
    const failing = () => {
      throw new Error('a site script failed');
    };
    document.addEventListener(RENDER_EVENT, failing);
    const heights = parent.of('height').length;
    try {
      expect(() => sendFromParent(parent, { type: 'replace', html: render('faqs-accordion').html })).not.toThrow();
    } finally {
      document.removeEventListener(RENDER_EVENT, failing);
    }
    expect(document.querySelectorAll('[data-fl-component="faqs"]')).toHaveLength(1);
    expect(scrollTo).toHaveBeenCalled();
    expect(parent.of('height').length).toBeGreaterThan(heights);
  });

  it('restarts the script HOOKS.md §11 documents, on a new root that carries its attribute and on what it holds', () => {
    const doc = Object.values(import.meta.glob('../../../runtime/HOOKS.md', { eager: true, query: '?raw', import: 'default' }))[0] as string;
    const script = doc.slice(doc.indexOf('## 11.')).match(/```js\n([\s\S]*?)```/)?.[1] ?? '';
    const started: Element[] = [];
    const { parent } = boot('hero-split');
    const run = new Function('document', 'startCounter', script) as (doc: Document, startCounter: (el: Element) => void) => void;
    run(document, (el) => started.push(el));
    started.length = 0;
    sendFromParent(parent, { type: 'replace', html: '<div data-fl-component="figures" data-counter=""><span data-counter=""></span></div>' });
    expect(started.map((el) => el.tagName)).toEqual(['DIV', 'SPAN']);
  });

  it('runs no script of the inserted markup and keeps state pins', () => {
    const { parent } = boot('nav-links-left');
    sendFromParent(parent, { type: 'states', states: ['mobileMenuOpen'] });
    sendFromParent(parent, { type: 'replace', html: `${render('nav-links-left').html}<script>window.__flInjected = true</script>` });
    expect((window as unknown as { __flInjected?: boolean }).__flInjected).toBeUndefined();
    const menu = document.getElementById('fl-nav-p1-menu');
    expect(menu?.hasAttribute('data-fl-pinned')).toBe(true);
    expect(menu?.hasAttribute('data-fl-open')).toBe(true);
  });
});

describe('preview states (HOOKS.md §1.5)', () => {
  it('keeps a menu the server pinned under another state name open while that state is on, and closes it after', () => {
    const MENU = '<div data-fl-component="area-nav" data-fl-preset="p" data-fl-node="header">'
      + '<button type="button" data-fl-node="menuIcon" data-fl-toggle="m1" aria-controls="m1" aria-expanded="true">Menu</button>'
      + '<div data-fl-node="menuPanel" id="m1" class="absolute flex not-data-fl-open:hidden" data-fl-open data-fl-pinned="menuOpen">Links</div></div>';
    loadBody(MENU);
    const { parent, bridge } = startBridge();
    current = bridge;
    sendFromParent(parent, { type: 'states', states: ['menuOpen'] });
    sendFromParent(parent, { type: 'replace', html: MENU });
    const menu = document.getElementById('m1');
    expect(menu?.hasAttribute('data-fl-open')).toBe(true);
    expect(menu?.getAttribute('data-fl-pinned')).toBe('menuOpen');
    sendFromParent(parent, { type: 'states', states: [] });
    expect(menu?.hasAttribute('data-fl-open')).toBe(false);
    expect(menu?.hasAttribute('data-fl-pinned')).toBe(false);
    expect(menu?.className).toBe('absolute flex not-data-fl-open:hidden');
  });

  it('pins the nav open as the server renders it, and unpins it again', () => {
    const open = new DOMParser().parseFromString(render('nav-links-left-open').html, 'text/html');
    const { parent } = boot('nav-links-left');
    sendFromParent(parent, { type: 'states', states: ['dropdownOpen', 'mobileMenuOpen', 'mobileDropdownOpen'] });

    // The server's open render and the frame's pin agree: the open marks, the classes untouched (the looks are the presets').
    const panel = document.querySelector('[data-fl-dropdown-panel]');
    expect(panel?.hasAttribute('data-fl-open')).toBe(true);
    expect(open.querySelector('[data-fl-dropdown-panel]')?.hasAttribute('data-fl-open')).toBe(true);
    expect(classTokens(panel)).toEqual(classTokens(open.querySelector('[data-fl-dropdown-panel]')));
    expect(document.querySelector('[data-fl-dropdown]')?.hasAttribute('data-fl-pinned')).toBe(true);
    expect(document.querySelector('[data-fl-dropdown-toggle]')?.getAttribute('aria-expanded')).toBe('true');
    const menu = document.getElementById('fl-nav-p1-menu');
    expect(menu?.hasAttribute('data-fl-open')).toBe(true);
    expect(classTokens(menu)).toEqual(classTokens(open.getElementById('fl-nav-p1-menu')));
    expect(menu?.hasAttribute('data-fl-pinned')).toBe(true);
    const sub = document.getElementById('fl-nav-p1-sub-3');
    expect(sub?.hasAttribute('data-fl-open')).toBe(true);
    expect(document.querySelector('[data-fl-toggle="fl-nav-p1-menu"]')?.getAttribute('aria-expanded')).toBe('true');
    expect((document.querySelector('[data-fl-bar="1"]') as HTMLElement).getAttribute('style')).toBeNull();

    sendFromParent(parent, { type: 'states', states: [] });
    expect(panel?.hasAttribute('data-fl-open')).toBe(false);
    expect(document.querySelector('[data-fl-dropdown]')?.hasAttribute('data-fl-pinned')).toBe(false);
    expect(menu?.hasAttribute('data-fl-open')).toBe(false);
    expect(menu?.hasAttribute('data-fl-pinned')).toBe(false);
    expect(sub?.hasAttribute('data-fl-open')).toBe(false);
    expect(document.querySelector('[data-fl-toggle="fl-nav-p1-menu"]')?.getAttribute('aria-expanded')).toBe('false');
  });

  it('unpins a server-pinned state and leaves unpinned elements to the runtime', () => {
    const { parent } = boot('nav-links-left-open');
    sendFromParent(parent, { type: 'states', states: ['dropdownOpen'] });
    const menu = document.getElementById('fl-nav-p1-menu');
    expect(menu?.hasAttribute('data-fl-open')).toBe(false);
    expect(document.querySelector('[data-fl-dropdown]')?.hasAttribute('data-fl-pinned')).toBe(true);
  });
});

describe('selection and hover', () => {
  it('reports a click on a hooked element with its scope, and blocks link navigation', () => {
    const { parent } = boot('hero-split');
    const link = document.querySelector('[data-fl-node="button"]') as HTMLElement;
    const event = new MouseEvent('click', { bubbles: true, cancelable: true });
    link.dispatchEvent(event);
    expect(event.defaultPrevented).toBe(true);
    expect(parent.of('select')).toEqual([{ v: 1, type: 'select', nodeId: 'button', component: 'hero', presetUid: 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7' }]);
  });

  it('reports a click inside a nested render with the nested scope', () => {
    const { parent } = boot('testimonials-grid');
    (document.querySelector('[data-fl-node="text"]') as HTMLElement).click();
    expect(parent.of('select').at(-1)).toMatchObject({ nodeId: 'text', component: 'testimonials-card', presetUid: '0d764f8d-9c3c-415a-a96c-44a56b32d1ea' });
  });

  it('looks through a card\'s link as a whole: a click or a move over it picks the node beneath, and the link with nothing beneath', async () => {
    const { parent } = boot('entries-blog', render('entries-blog').html.replace('</article>', '<a data-fl-node="link" data-fl-card-link href="#"></a></article>'));
    const nextFrame = (): Promise<void> => new Promise((resolve) => window.requestAnimationFrame(() => resolve()));
    const cover = document.querySelector('[data-fl-card-link]') as HTMLElement;
    const title = cover.closest('article')?.querySelector('[data-fl-node="title"]') as HTMLElement;
    const image = cover.closest('article')?.querySelector('[data-fl-node="image"]') as HTMLElement;
    const beneath = vi.fn((): Element[] => [cover, title, cover.closest('article') as Element]);
    Object.defineProperty(document, 'elementsFromPoint', { configurable: true, value: beneath });
    try {
      const click = new MouseEvent('click', { bubbles: true, cancelable: true, clientX: 5, clientY: 5 });
      cover.dispatchEvent(click);
      expect(click.defaultPrevented).toBe(true);
      expect(beneath).toHaveBeenCalledWith(5, 5);
      expect(parent.of('select').at(-1)).toMatchObject({ nodeId: 'title', component: 'entries' });

      cover.dispatchEvent(new MouseEvent('mouseover', { bubbles: true, clientX: 5, clientY: 5 }));
      cover.dispatchEvent(new MouseEvent('mousemove', { bubbles: true, clientX: 6, clientY: 6 }));
      cover.dispatchEvent(new MouseEvent('mousemove', { bubbles: true, clientX: 7, clientY: 7 }));
      await nextFrame();
      expect(parent.of('hover').map((m) => m.nodeId)).toEqual(['title']);
      expect(beneath).toHaveBeenCalledTimes(3);

      beneath.mockReturnValue([cover, image]);
      cover.dispatchEvent(new MouseEvent('mousemove', { bubbles: true, clientX: 5, clientY: 40 }));
      cover.dispatchEvent(new MouseEvent('mousemove', { bubbles: true, clientX: 5, clientY: 50 }));
      expect(parent.of('hover').map((m) => m.nodeId)).toEqual(['title']);
      await nextFrame();
      expect(parent.of('hover').map((m) => m.nodeId)).toEqual(['title', 'image']);
      expect(beneath).toHaveBeenLastCalledWith(5, 50);
      expect(beneath).toHaveBeenCalledTimes(4);

      beneath.mockReturnValue([cover]);
      cover.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
      expect(parent.of('select').at(-1)).toMatchObject({ nodeId: 'link', component: 'entries' });
    } finally {
      delete (document as unknown as { elementsFromPoint?: unknown }).elementsFromPoint;
    }
  });

  it('reports hover on the top-level node under the pointer, and null when it leaves', () => {
    const { parent } = boot('testimonials-grid');
    const text = document.querySelector('[data-fl-node="text"]') as HTMLElement;
    text.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
    text.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
    document.querySelector('[data-fl-node="heading.title"]')?.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
    document.body.dispatchEvent(new MouseEvent('mouseout', { bubbles: true, relatedTarget: null }));
    expect(parent.of('hover').map((m) => m.nodeId)).toEqual(['container', 'heading.title', null]);
  });

  it('blocks form submission inside the frame', () => {
    boot('footer-spacious');
    const form = document.createElement('form');
    document.body.prepend(form);
    const event = new Event('submit', { bubbles: true, cancelable: true });
    form.dispatchEvent(event);
    expect(event.defaultPrevented).toBe(true);
  });
});

describe('overlay', () => {
  it('outlines every element of the selected node and labels the first; absent nodes draw nothing (PV7)', () => {
    const { parent } = boot('hero-split');
    const buttons = [...document.querySelectorAll('[data-fl-node="button"]')];
    buttons.forEach((el, i) => setRect(el, { x: 10 + i * 100, y: 40, width: 80, height: 30 }));
    sendFromParent(parent, { type: 'outline', nodeId: 'button', mode: 'select' });
    const root = overlayRoot();
    const boxes = [...root.querySelectorAll('.select')] as HTMLElement[];
    expect(boxes).toHaveLength(2);
    expect(boxes[1]?.style.left).toBe('110px');
    expect(root.querySelector('.label')?.textContent).toBe('button');
    sendFromParent(parent, { type: 'outline', nodeId: 'ghost', mode: 'select' });
    expect(root.querySelectorAll('.select')).toHaveLength(0);
  });

  it('follows a scroll inside an element of the page (a tall popup\'s layer) as it follows the page\'s', async () => {
    const { parent } = boot('hero-split');
    const content = document.querySelector('[data-fl-node="content"]') as Element;
    setRect(content, { x: 0, y: 100, width: 300, height: 200 });
    sendFromParent(parent, { type: 'outline', nodeId: 'content', mode: 'select' });
    setRect(content, { x: 0, y: 40, width: 300, height: 200 });

    content.dispatchEvent(new Event('scroll'));
    await new Promise<void>((resolve) => window.requestAnimationFrame(() => resolve()));

    expect((overlayRoot().querySelector('.select') as HTMLElement).style.top).toBe('40px');
  });

  it('plays a node\'s motion again: every animation on its elements restarts', () => {
    const { parent } = boot('hero-split');
    const content = document.querySelector('[data-fl-node="content"]') as Element & { getAnimations?: () => Animation[] };
    const animation = { cancel: vi.fn(), play: vi.fn() };
    content.getAnimations = () => [animation as unknown as Animation];

    sendFromParent(parent, { type: 'replay', nodeId: 'content' });

    expect(animation.cancel).toHaveBeenCalledOnce();
    expect(animation.play).toHaveBeenCalledOnce();
  });

  it('draws the hover outline apart from the selection', () => {
    const { parent } = boot('hero-split');
    setRect(document.querySelector('[data-fl-node="content"]') as Element, { x: 0, y: 0, width: 300, height: 200 });
    setRect(document.querySelector('[data-fl-node="image"]') as Element, { x: 0, y: 210, width: 300, height: 100 });
    sendFromParent(parent, { type: 'outline', nodeId: 'content', mode: 'hover' });
    sendFromParent(parent, { type: 'outline', nodeId: 'image', mode: 'select' });
    const root = overlayRoot();
    expect(root.querySelectorAll('.hover')).toHaveLength(1);
    expect(root.querySelectorAll('.select')).toHaveLength(1);
    sendFromParent(parent, { type: 'outline', nodeId: null, mode: 'hover' });
    expect(root.querySelectorAll('.hover')).toHaveLength(0);
  });

  it('annotates every rendered top-level node with one label per node (E69)', () => {
    const { parent } = boot('testimonials-grid');
    let y = 0;
    for (const el of document.querySelectorAll('[data-fl-node]')) {
      setRect(el, { x: 0, y: (y += 20), width: 100, height: 10 });
    }
    sendFromParent(parent, { type: 'annotations', on: true });
    const root = overlayRoot();
    expect(root.querySelectorAll('.ann')).toHaveLength(8);
    expect([...root.querySelectorAll('.ann-label')].map((el) => el.textContent)).toEqual([
      'section',
      'heading',
      'heading.chip',
      'heading.chipIcon',
      'heading.title',
      'heading.subtitle',
      'heading.description',
      'container',
    ]);
    sendFromParent(parent, { type: 'annotations', on: false });
    expect(root.querySelectorAll('.ann')).toHaveLength(0);
  });

  it('draws margin and padding bands with px labels for the spacing node (E70)', () => {
    loadBody('<div data-fl-component="x" data-fl-preset="u" data-fl-node="box" data-fl-static="" style="margin: 12px 4px 0 0; padding: 8px 2px 8px 2px; border: 0 solid;"></div>');
    const { parent, bridge } = startBridge();
    current = bridge;
    setRect(document.querySelector('[data-fl-node="box"]') as Element, { x: 20, y: 30, width: 200, height: 100 });
    sendFromParent(parent, { type: 'spacing', nodeId: 'box' });
    const parts = [...overlayRoot().querySelectorAll('[data-side]')] as HTMLElement[];
    const bySide = Object.fromEntries(parts.map((part) => [part.getAttribute('data-side'), part]));
    expect(Object.keys(bySide).sort()).toEqual(['margin-right', 'margin-top', 'padding-bottom', 'padding-left', 'padding-right', 'padding-top']);
    expect(bySide['margin-top']?.textContent).toBe('12');
    expect(bySide['margin-top']?.style.top).toBe('18px');
    expect(bySide['margin-right']?.textContent).toBe('');
    expect(bySide['padding-top']?.textContent).toBe('8');
    sendFromParent(parent, { type: 'spacing', nodeId: null });
    expect(overlayRoot().querySelectorAll('[data-side]')).toHaveLength(0);
  });

  it('never adds a class or style to the component markup', () => {
    const { parent } = boot('hero-split');
    const before = document.querySelector('[data-fl-component]')?.outerHTML;
    for (const el of document.querySelectorAll('[data-fl-node]')) {
      setRect(el, { x: 0, y: 0, width: 50, height: 50 });
    }
    sendFromParent(parent, { type: 'annotations', on: true });
    sendFromParent(parent, { type: 'outline', nodeId: 'content', mode: 'select' });
    sendFromParent(parent, { type: 'spacing', nodeId: 'content' });
    expect(document.querySelector('[data-fl-component]')?.outerHTML).toBe(before);
  });
});

describe('auto height (E67)', () => {
  it('reports height changes and stops growth that only follows its own resizes', () => {
    loadBody('<div data-fl-component="x" data-fl-preset="u" data-fl-node="s" data-fl-static=""></div>');
    let height = 500;
    Object.defineProperty(document.querySelector('[data-fl-node="s"]') as Element, 'getBoundingClientRect', {
      configurable: true,
      value: () => ({ x: 0, y: 0, left: 0, top: 0, width: 100, height, right: 100, bottom: height, toJSON: () => ({}) }),
    });
    const { bridge, parent } = startBridge();
    current = bridge;
    expect(parent.of('ready')[0]?.height).toBe(500);
    for (let step = 0; step < 6; step++) {
      height += 100;
      window.dispatchEvent(new Event('resize'));
      bridge.refresh();
    }
    expect(parent.of('height').map((m) => m.height)).toEqual([600, 700, 800]);
    sendFromParent(parent, { type: 'patch', nodes: { s: 'p-4' } });
    bridge.refresh();
    expect(parent.of('height').at(-1)?.height).toBe(1100);
    height = 300;
    bridge.refresh();
    expect(parent.of('height').at(-1)?.height).toBe(300);
  });
});

describe('overlay maths', () => {
  it('moves annotation labels of boxes that share a corner apart', () => {
    const first = labelSpot({ x: 10, y: 100, width: 300, height: 200 }, 'section', []);
    expect(first).toMatchObject({ x: 10, y: 85 });
    const second = labelSpot({ x: 10, y: 100, width: 280, height: 100 }, 'content', [first]);
    expect(second.x).toBe(first.x + first.width + 2);
    expect(second.y).toBe(85);
    expect(labelSpot({ x: 0, y: 4, width: 50, height: 50 }, 'nav', []).y).toBe(4);
  });

  it('computes margin and padding bands around and inside the border box', () => {
    const bands = spacingBands({ x: 100, y: 100, width: 200, height: 100 }, { top: 10, right: 0, bottom: 5, left: 20 }, { top: 1, right: 1, bottom: 1, left: 1 }, { top: 8, right: 4, bottom: 8, left: 4 });
    const by = Object.fromEntries(bands.map((band) => [`${band.kind}-${band.side}`, band]));
    expect(by['margin-top']).toMatchObject({ x: 80, y: 90, width: 220, height: 10 });
    expect(by['margin-bottom']).toMatchObject({ y: 200, height: 5 });
    expect(by['margin-left']).toMatchObject({ x: 80, y: 100, width: 20, height: 100 });
    expect(by['margin-right']).toBeUndefined();
    expect(by['padding-top']).toMatchObject({ x: 101, y: 101, width: 198, height: 8 });
    expect(by['padding-left']).toMatchObject({ x: 101, y: 109, width: 4, height: 82 });
    expect(by['padding-right']).toMatchObject({ x: 295, width: 4 });
  });
});

describe('force (PV8)', () => {
  it('marks the forced node and adds the hover variant rule once', () => {
    const { parent } = boot('hero-split');
    sendFromParent(parent, { type: 'force', nodeId: 'button', kind: 'hover' });
    expect(document.querySelectorAll('[data-fl-force-hover]')).toHaveLength(2);
    expect(document.head.querySelectorAll('style[data-fl-force-style]')).toHaveLength(1);
    sendFromParent(parent, { type: 'force', nodeId: 'image', kind: 'hover' });
    expect([...document.querySelectorAll('[data-fl-force-hover]')].map((el) => el.getAttribute('data-fl-node'))).toEqual(['image']);
    expect(document.head.querySelectorAll('style[data-fl-force-style]')).toHaveLength(1);
    sendFromParent(parent, { type: 'force', nodeId: null, kind: 'hover' });
    expect(document.querySelectorAll('[data-fl-force-hover]')).toHaveLength(0);
  });

  // The rules the frame's Tailwind browser runtime (PreviewController::TAILWIND_BROWSER, at package.json's
  // @tailwindcss/browser) builds under FORCE_CSS, as tailwindcss compile() prints them: `group-*` composes the custom `hover`
  // variant, so the component hover follows the force attribute on the group's element.
  //   .group-hover\/fl\:text-white { &:is(:where(.group\/fl):is(:hover, [data-fl-force-hover]) *) { … } }
  //   .hover\:text-black { &:is(:hover, [data-fl-force-hover]) { … } }
  // `E:is(A *)` matches what `A E` matches; happy-dom evaluates no combinator inside :is(), so the first
  // rule is checked in that form.
  const GROUP_HOVER_RULE = ':where(.group\\/fl):is(:hover, [data-fl-force-hover]) .group-hover\\/fl\\:text-white';
  const HOVER_RULE = '.hover\\:text-black:is(:hover, [data-fl-force-hover])';

  it('shows the component hover on the descendants of a forced root that carries the component group (P9)', () => {
    expect(FORCE_CSS).toContain(`@custom-variant hover (&:is(:hover, [${FORCE_ATTRS.hover}]));`);
    loadBody(
      '<section data-fl-node="section" data-fl-component="cta" data-fl-preset="" class="group/fl p-4">' +
        '<h2 data-fl-node="heading.title" class="hover:text-black group-hover/fl:text-white">Title</h2>' +
        '<p data-fl-node="heading.description" class="group-hover/fl:text-white">Text</p>' +
        '</section>',
    );
    const started = startBridge();
    current = started.bridge;
    const title = document.querySelector('[data-fl-node="heading.title"]')!;
    const text = document.querySelector('[data-fl-node="heading.description"]')!;
    const root = document.querySelector('[data-fl-node="section"]')!;
    expect([title.matches(GROUP_HOVER_RULE), text.matches(GROUP_HOVER_RULE)]).toEqual([false, false]);
    sendFromParent(started.parent, { type: 'force', nodeId: 'section', kind: 'hover' });
    expect(root.hasAttribute(FORCE_ATTRS.hover)).toBe(true);
    expect([title.matches(GROUP_HOVER_RULE), text.matches(GROUP_HOVER_RULE), title.matches(HOVER_RULE)]).toEqual([true, true, false]);
    expect(document.head.querySelector('style[data-fl-force-style]')?.textContent).toBe(FORCE_CSS);
    sendFromParent(started.parent, { type: 'force', nodeId: 'heading.title', kind: 'hover' });
    expect([title.matches(GROUP_HOVER_RULE), title.matches(HOVER_RULE)]).toEqual([false, true]);
    root.classList.remove('group/fl');
    sendFromParent(started.parent, { type: 'force', nodeId: 'section', kind: 'hover' });
    expect(title.matches(GROUP_HOVER_RULE)).toBe(false);
  });
});

describe('force a form state (docs/integrations/FORMS-PRESET-LOOK.md)', () => {
  it('marks the forced node with its kind\'s attribute only, and declares every forced variant once', () => {
    const { parent } = boot('hero-split');
    sendFromParent(parent, { type: 'force', nodeId: 'button', kind: 'focus' });
    expect(document.querySelectorAll('[data-fl-force-focus]')).toHaveLength(2);
    expect(document.querySelectorAll('[data-fl-force-hover]')).toHaveLength(0);
    sendFromParent(parent, { type: 'force', nodeId: 'button', kind: 'disabled' });
    expect([document.querySelectorAll('[data-fl-force-focus]').length, document.querySelectorAll('[data-fl-force-disabled]').length]).toEqual([0, 2]);
    expect(document.head.querySelectorAll('style[data-fl-force-style]')).toHaveLength(1);
    expect(FORCE_CSS.split('\n')).toEqual([
      `@custom-variant hover (&:is(:hover, [${FORCE_ATTRS.hover}]));`,
      `@custom-variant focus-visible (&:is(:focus-visible, [${FORCE_ATTRS.focus}]));`,
      `@custom-variant focus-within (&:is(:focus-within, [${FORCE_ATTRS.focusWithin}]));`,
      `@custom-variant has-focus-visible (&:is(:has(:focus-visible), [${FORCE_ATTRS.focusWithin}]));`,
      `@custom-variant fl-focus-visible-within (&:is(:focus-visible, :has(:focus-visible), [${FORCE_ATTRS.focusWithin}]));`,
      `@custom-variant fl-sibling-hover (&:is(:has(> &:hover) > :not(:hover), [${FORCE_ATTRS.siblingHover}]));`,
      `@custom-variant disabled (&:is(:disabled, [${FORCE_ATTRS.disabled}]));`,
      `@custom-variant active (&:is(:active, [${FORCE_ATTRS.pressed}]));`,
      `@custom-variant starting { @starting-style { @slot; } &[${FORCE_ATTRS.starting}] { @slot; } }`,
    ]);
  });
});

describe('force Focus over an image', () => {
  // Focus over an image answers the mark of an element around the control that draws a picture under it: a style
  // previewed alone has none, so the bridge sets it on the forced node's parent while it forces the focus.
  it('compiles the state to the mark around the forced focus, which the bridge sets on the parent and gives back', async () => {
    const css = (await compile(`@tailwind utilities;\n${FORCE_CSS}`)).build(['[[data-fl-media][data-fl-media]_&]:focus-visible:outline-[red]']);
    const rule = css.split('\n').find((line) => line.includes('outline-\\[red\\]'))?.replace(/ \{$/, '');
    expect(MEDIA_MARK).toBe('data-fl-media');
    expect(rule).toBe(`[data-fl-media][data-fl-media] .\\[\\[data-fl-media\\]\\[data-fl-media\\]_\\&\\]\\:focus-visible\\:outline-\\[red\\]:is(:focus-visible, [${FORCE_ATTRS.focus}])`);
    loadBody(
      '<section data-fl-node="section" data-fl-component="hero" data-fl-preset="">' +
        '<div data-fl-node="buttons"><a data-fl-node="button" href="#" class="[[data-fl-media][data-fl-media]_&amp;]:focus-visible:outline-[red]">Go</a></div>' +
        '<div data-fl-node="row" data-fl-media=""><a data-fl-node="link" href="#">More</a></div>' +
        '</section>',
    );
    const started = startBridge();
    current = started.bridge;
    const button = document.querySelector('[data-fl-node="button"]')!;
    const buttons = document.querySelector('[data-fl-node="buttons"]')!;
    const row = document.querySelector('[data-fl-node="row"]')!;
    expect(button.matches(rule!)).toBe(false);
    sendFromParent(started.parent, { type: 'force', nodeId: 'button', kind: 'mediaFocus' });
    expect([button.matches(rule!), button.hasAttribute(FORCE_ATTRS.focus), buttons.getAttribute(MEDIA_MARK)]).toEqual([true, true, '']);
    sendFromParent(started.parent, { type: 'force', nodeId: 'link', kind: 'mediaFocus' });
    expect([button.matches(rule!), buttons.hasAttribute(MEDIA_MARK), row.getAttribute(MEDIA_MARK)]).toEqual([false, false, '']);
    sendFromParent(started.parent, { type: 'force', nodeId: null, kind: 'mediaFocus' });
    expect([row.getAttribute(MEDIA_MARK), document.querySelectorAll(`[${FORCE_ATTRS.focus}]`).length]).toEqual(['', 0]);
  });
});

describe('force Focus inside', () => {
  // package.json's tailwindcss is the preview's Tailwind browser build (tests/Editor/PreviewTailwindTest.php). Its own
  // has-focus-visible: looks for a forced focus inside the box, while the bridge marks the box itself.
  it('compiles has-focus-visible: to the box\'s own mark under FORCE_CSS, which the bridge sets on the forced box', async () => {
    const css = (await compile(`@tailwind utilities;\n${FORCE_CSS}`)).build(['has-focus-visible:bg-[red]']);
    const rule = css.split('\n').find((line) => line.startsWith('.has-focus-visible'))?.replace(/ \{$/, '');
    expect(rule).toBe(`.has-focus-visible\\:bg-\\[red\\]:is(:has(:focus-visible), [${FORCE_ATTRS.focusWithin}])`);
    loadBody(
      '<section data-fl-node="section" data-fl-component="faqs" data-fl-preset="">' +
        '<div data-fl-node="item" class="has-focus-visible:bg-[red]"><button data-fl-node="question">Q</button></div>' +
        '</section>',
    );
    const started = startBridge();
    current = started.bridge;
    const item = document.querySelector('[data-fl-node="item"]')!;
    expect(item.matches(rule!)).toBe(false);
    sendFromParent(started.parent, { type: 'force', nodeId: 'item', kind: 'focusWithin' });
    expect(item.matches(rule!)).toBe(true);
    sendFromParent(started.parent, { type: 'force', nodeId: null, kind: 'focusWithin' });
    expect(item.matches(rule!)).toBe(false);
  });
});

describe('Item focus', () => {
  const ITEM = 'group-fl-focus-visible-within/item:bg-[red]';
  // Read from disk: Vitest serves a stylesheet import as an empty string.
  const siteVariants = readFileSync(resolve(__dirname, '../../../css/variants.css'), 'utf8');
  /** @pre css is Tailwind's output. @post Returns the selector of the rule that styles ITEM, or undefined. */
  const ruleOf = (css: string): string | undefined => css.split('\n').find((line) => line.includes('.group-fl-focus-visible-within'))?.trim().replace(/ \{$/, '');

  // The site's CSS gets the variant from the plugin (resources/css/variants.css, which _fl-sources.css imports): without
  // it Tailwind writes no rule for the class, so css/verify lists it.
  it('compiles on the site only with the plugin\'s variant: the item itself or something inside it with the keyboard focus', async () => {
    expect(ruleOf((await compile('@tailwind utilities;')).build([ITEM]))).toBeUndefined();
    expect(ruleOf((await compile(`@tailwind utilities;\n${siteVariants}`)).build([ITEM]))).toBe(
      ':is(:where(.group\\/item):is(:focus-visible, :has(:focus-visible)) .group-fl-focus-visible-within\\/item\\:bg-\\[red\\])',
    );
  });

  it('compiles under FORCE_CSS to the item\'s forced mark too, which the bridge sets on the item', async () => {
    const rule = ruleOf((await compile(`@tailwind utilities;\n${FORCE_CSS}`)).build([ITEM]));
    expect(rule).toBe(`:is(:where(.group\\/item):is(:focus-visible, :has(:focus-visible), [${FORCE_ATTRS.focusWithin}]) .group-fl-focus-visible-within\\/item\\:bg-\\[red\\])`);
    // `:is(A E)` matches what `A E` matches; happy-dom evaluates no combinator inside :is(), so it is checked in that form.
    const descendant = rule!.replace(/^:is\((.*)\)$/, '$1');
    loadBody(
      '<section data-fl-node="grid" data-fl-component="entries" data-fl-preset="">' +
        `<article data-fl-node="item" class="group/item"><h3 data-fl-node="title" class="${ITEM}"><a href="#">T</a></h3></article>` +
        '</section>',
    );
    const started = startBridge();
    current = started.bridge;
    const title = document.querySelector('[data-fl-node="title"]')!;
    const item = document.querySelector('[data-fl-node="item"]')!;
    expect(title.matches(descendant)).toBe(false);
    sendFromParent(started.parent, { type: 'force', nodeId: 'item', kind: 'focusWithin' });
    expect([item.hasAttribute(FORCE_ATTRS.focusWithin), title.hasAttribute(FORCE_ATTRS.focusWithin)]).toEqual([true, false]);
    expect(title.matches(descendant)).toBe(true);
    sendFromParent(started.parent, { type: 'force', nodeId: null, kind: 'focusWithin' });
    expect(title.matches(descendant)).toBe(false);
  });
});

describe('Another item hovered', () => {
  const DIM = 'fl-sibling-hover:opacity-60';
  // Read from disk: Vitest serves a stylesheet import as an empty string.
  const siteVariants = readFileSync(resolve(__dirname, '../../../css/variants.css'), 'utf8');
  /** @pre css is Tailwind's output. @post Returns the selector of the rule that styles DIM, or undefined. */
  const ruleOf = (css: string): string | undefined => css.split('\n').find((line) => line.includes('.fl-sibling-hover'))?.trim().replace(/ \{$/, '');

  // The site's CSS gets the variant from the plugin (resources/css/variants.css, which _fl-sources.css imports).
  it('compiles on the site only with the plugin\'s variant: an item whose sibling with the same class is pointed at, on a device that hovers', async () => {
    expect(ruleOf((await compile('@tailwind utilities;')).build([DIM]))).toBeUndefined();
    const css = (await compile(`@tailwind utilities;\n${siteVariants}`)).build([DIM]);
    expect(ruleOf(css)).toBe('.fl-sibling-hover\\:opacity-60:is(:has( > .fl-sibling-hover\\:opacity-60:hover) > :not(:hover))');
    expect(css).toContain('@media (hover: hover)');
  });

  it('compiles under FORCE_CSS to the forced mark too, which the bridge sets on every item but the one it points at', async () => {
    const css = (await compile(`@tailwind utilities;\n${FORCE_CSS}`)).build([DIM]);
    expect(ruleOf(css)).toBe(`.fl-sibling-hover\\:opacity-60:is(:has( > .fl-sibling-hover\\:opacity-60:hover) > :not(:hover), [${FORCE_ATTRS.siblingHover}])`);

    const { parent } = boot('entries-blog');
    const uid = document.querySelector('[data-fl-component="entries"]')?.getAttribute('data-fl-preset');
    const preset = shippedPresets.find((shippedPreset) => shippedPreset.uid === uid);
    expect(preset && findNode(manifest('entries'), preset.variant, 'item')?.item).toBe(true);
    const items = [...document.querySelectorAll('[data-fl-component="entries"] [data-fl-node="item"]')];
    expect(items.length).toBeGreaterThan(2);
    sendFromParent(parent, { type: 'force', nodeId: 'item', kind: 'siblingHover' });
    expect(items.map((item) => item.hasAttribute(FORCE_ATTRS.siblingHover))).toEqual(items.map((_item, index) => index !== 1));
    sendFromParent(parent, { type: 'force', nodeId: null, kind: 'hover' });
    expect(items.some((item) => item.hasAttribute(FORCE_ATTRS.siblingHover))).toBe(false);
  });
});

describe('force a runtime state (P15)', () => {
  it('sets the runtime\'s own mark on the node, or on the toggle around it, and puts every mark back after', () => {
    const { parent } = boot('nav-links-left-open');
    const menu = document.getElementById('fl-nav-p1-menu') as HTMLElement;
    const toggle = document.querySelector('[data-fl-toggle="fl-nav-p1-menu"]') as HTMLElement;
    expect(menu.hasAttribute('data-fl-open')).toBe(true);

    sendFromParent(parent, { type: 'force', nodeId: 'mobileMenu', kind: 'closed' });
    expect(menu.hasAttribute('data-fl-open')).toBe(false);
    sendFromParent(parent, { type: 'force', nodeId: null, kind: 'hover' });
    expect(menu.hasAttribute('data-fl-open')).toBe(true);

    toggle.setAttribute('aria-expanded', 'false');
    sendFromParent(parent, { type: 'force', nodeId: 'barTop', kind: 'inExpanded' });
    expect(toggle.getAttribute('aria-expanded')).toBe('true');
    sendFromParent(parent, { type: 'force', nodeId: 'nav', kind: 'scrolled' });
    expect(toggle.getAttribute('aria-expanded')).toBe('false');
    expect(document.querySelector('[data-fl-node="nav"]')?.hasAttribute('data-fl-scrolled')).toBe(true);
    sendFromParent(parent, { type: 'force', nodeId: null, kind: 'hover' });
    expect(document.querySelector('[data-fl-node="nav"]')?.hasAttribute('data-fl-scrolled')).toBe(false);
    // The look inside a scrolled header marks the nav around the node.
    sendFromParent(parent, { type: 'force', nodeId: 'barTop', kind: 'inScrolled' });
    expect(document.querySelector('[data-fl-node="nav"]')?.hasAttribute('data-fl-scrolled')).toBe(true);
    sendFromParent(parent, { type: 'force', nodeId: null, kind: 'hover' });
    expect(document.querySelector('[data-fl-node="nav"]')?.hasAttribute('data-fl-scrolled')).toBe(false);

    // A sticky element's stuck look, and the look inside it, which marks the sticky element around the node.
    const nav = document.querySelector('[data-fl-node="nav"]') as HTMLElement;
    nav.setAttribute('data-fl-sticky', '');
    sendFromParent(parent, { type: 'force', nodeId: 'nav', kind: 'stuck' });
    expect(nav.hasAttribute('data-fl-stuck')).toBe(true);
    sendFromParent(parent, { type: 'force', nodeId: 'barTop', kind: 'inStuck' });
    expect(nav.hasAttribute('data-fl-stuck')).toBe(true);
    sendFromParent(parent, { type: 'force', nodeId: null, kind: 'hover' });
    expect(nav.hasAttribute('data-fl-stuck')).toBe(false);
  });
});

describe('errors', () => {
  it('reports a failing handler to the parent instead of throwing', () => {
    const { parent } = startBridgeWithFailingRuntime();
    sendFromParent(parent, { type: 'replace', html: render('hero-split').html });
    expect(parent.of('error')).toEqual([{ v: 1, type: 'error', message: 'runtime broke' }]);
  });
});

/**
 * @pre none.
 * @post Returns a bridge on the hero render whose runtime init throws.
 */
function startBridgeWithFailingRuntime() {
  loadBody(render('hero-split').html);
  const started = startBridge(() => {
    throw new Error('runtime broke');
  });
  current = started.bridge;
  return started;
}

describe('tabs (docs/specs/TABS.md)', () => {
  /** A tabs render with preview hooks: list panels share the title node, each panel has a node of its own. */
  const TABS = '<div data-fl-component="tabs" data-fl-preset="p" data-fl-node="section"><div data-fl-node="tabs" data-fl-tabs>'
    + '<div data-fl-node="tabList"><button type="button" data-fl-node="tab" data-fl-tab="1" data-active>One</button>'
    + '<button type="button" data-fl-node="tab" data-fl-tab="2">Two</button><button type="button" data-fl-node="tab" data-fl-tab="3">Three</button></div>'
    + '<div data-fl-node="panel" data-fl-tab-panel="1" data-active><h3 data-fl-node="title">One</h3><p data-fl-node="onlyOne">A</p></div>'
    + '<div data-fl-node="panel" data-fl-tab-panel="2" hidden><h3 data-fl-node="title">Two</h3><p data-fl-node="onlyTwo">B</p></div>'
    + '<div data-fl-node="panel" data-fl-tab-panel="3" hidden><h3 data-fl-node="title">Three</h3><p data-fl-node="onlyThree">C</p></div></div></div>';

  /**
   * @pre a bridge runs on TABS.
   * @post Returns the key of the panel that shows.
   */
  function shown(): string | null {
    return document.querySelector('[data-fl-tab-panel]:not([hidden])')?.getAttribute('data-fl-tab-panel') ?? null;
  }

  /**
   * @pre none.
   * @post TABS is in the body with a bridge that runs the real runtime, started as the frame starts it.
   */
  function bootTabs() {
    loadBody(TABS);
    const started = startBridge((root) => init(root));
    current = started.bridge;
    init(document);
    return started;
  }

  it('keeps the tab a person opened across a server render', () => {
    const { parent } = bootTabs();
    (document.querySelector('[data-fl-tab="2"]') as HTMLElement).click();
    expect(shown()).toBe('2');
    sendFromParent(parent, { type: 'replace', html: TABS });
    expect(shown()).toBe('2');
    expect(document.querySelector('[data-fl-tab="2"]')?.getAttribute('aria-selected')).toBe('true');
  });

  it('opens the panel of a selected element no open panel holds, and keeps the tab for one it holds', () => {
    const { parent } = bootTabs();
    sendFromParent(parent, { type: 'outline', nodeId: 'onlyThree', mode: 'select' });
    expect(shown()).toBe('3');
    sendFromParent(parent, { type: 'outline', nodeId: 'title', mode: 'select' });
    expect(shown()).toBe('3');
    sendFromParent(parent, { type: 'outline', nodeId: 'onlyTwo', mode: 'hover' });
    expect(shown()).toBe('3');
    sendFromParent(parent, { type: 'outline', nodeId: 'onlyTwo', mode: 'select' });
    expect(shown()).toBe('2');
  });
});

describe('carousels (resources/runtime/HOOKS.md §3)', () => {
  afterEach(() => {
    // The library the site's build gave the runtime stays on the document; the next tests start without it.
    (document as unknown as Record<symbol, Map<string, unknown> | undefined>)[Symbol.for('fields-library.runtime.state')]?.delete('carousels');
  });

  it('stops the carousel a server render replaces and starts the new one on the library the site gave the runtime', () => {
    const built: { viewport: HTMLElement; destroyed: boolean }[] = [];
    const EmblaCarousel = (viewport: HTMLElement) => {
      const carousel = { viewport, destroyed: false };
      built.push(carousel);
      return {
        destroy: () => {
          carousel.destroyed = true;
        },
        scrollPrev: () => undefined,
        scrollNext: () => undefined,
        scrollTo: () => undefined,
        selectedScrollSnap: () => 0,
        scrollSnapList: () => [0, 0.5],
        canScrollPrev: () => true,
        canScrollNext: () => true,
        on: () => undefined,
        plugins: () => ({}),
      };
    };
    loadBody(render('carousel-standard').html);
    const started = startBridge((root) => init(root));
    current = started.bridge;
    init(document, { EmblaCarousel });
    expect(built).toHaveLength(1);
    sendFromParent(started.parent, { type: 'replace', html: render('carousel-standard').html });
    expect(built.map((c) => c.destroyed)).toEqual([true, false]);
    expect(built[1]?.viewport.isConnected).toBe(true);
    expect(document.querySelectorAll('[data-fl-carousel-control]:not([hidden])').length).toBeGreaterThan(0);
  });
});

/**
 * @pre none.
 * @post Returns html without the editor's hooks, as a block outside the stage is drawn (docs/specs/PAGE-TEMPLATES.md §4.4).
 */
function unhooked(html: string): string {
  return html.replace(/\sdata-fl-(?:node|static|component|preset|server)(?:="[^"]*")?/g, '');
}

/**
 * @pre none.
 * @post Returns a page drawn around a Hero on Split in slot 11: the site's header, a Section (slot 10) holding the stage
 *       and a CTA (slot 12), then a second Hero on Split, its mirror (slot 22).
 */
function contextPage(stageHtml: string = render('hero-split').html): string {
  return [
    `<header id="site-header">${unhooked(render('nav-links-left').html)}</header>`,
    '<div data-fl-block="10" data-fl-block-component="section" data-fl-block-preset="section-uid" data-fl-block-label="Section · Space above" style="display: contents"><section id="section-10">',
    `<div data-fl-stage data-fl-slot="11" style="display: contents">${stageHtml}</div>`,
    '<div data-fl-block="12" data-fl-block-component="cta" data-fl-block-preset="cta-uid" data-fl-block-label="CTA · Banner" style="display: contents"><a href="/go"><p id="cta-text">Go</p></a></div>',
    '</section></div>',
    `<div data-fl-mirror="22" style="display: contents">${unhooked(render('hero-split').html)}</div>`,
  ].join('');
}

describe('a page drawn around the edited block (PAGE-TEMPLATES.md §4.4)', () => {
  it('posts ready with no height, and scrolls the stage into view below the site\'s header, the edge above it showing', () => {
    const scrollTo = vi.spyOn(window, 'scrollTo').mockImplementation(() => undefined);
    loadBody(contextPage());
    document.documentElement.style.setProperty('--fl-header-offset', '64px');
    setRect(document.querySelector('[data-fl-stage] > *')!, { x: 0, y: 900, width: 1280, height: 600 });
    const started = startBridge();
    current = started.bridge;
    expect(started.parent.of('ready')).toEqual([{ v: 1, type: 'ready', height: 0 }]);
    expect(scrollTo).toHaveBeenCalledWith(0, 900 - 64 - STAGE_LEAD);
    document.documentElement.style.removeProperty('--fl-header-offset');
  });

  it('brings the stage back into view on a resize until the person moves the page', () => {
    const scrollTo = vi.spyOn(window, 'scrollTo').mockImplementation(() => undefined);
    loadBody(contextPage());
    const started = startBridge();
    current = started.bridge;
    const calls = (): number => scrollTo.mock.calls.length;
    const before = calls();
    window.dispatchEvent(new Event('resize'));
    expect(calls()).toBe(before + 1);
    document.dispatchEvent(new Event('wheel'));
    window.dispatchEvent(new Event('resize'));
    expect(calls()).toBe(before + 1);
  });

  it('selects inside the stage, names any other block a click lands on, and draws no hover outside the stage', () => {
    loadBody(contextPage());
    const started = startBridge();
    current = started.bridge;
    const { parent } = started;
    (document.querySelector('[data-fl-stage] [data-fl-node="button"]') as HTMLElement).click();
    (document.getElementById('cta-text') as HTMLElement).click();
    (document.getElementById('section-10') as HTMLElement).click();
    expect(parent.of('select')).toEqual([{ v: 1, type: 'select', nodeId: 'button', component: 'hero', presetUid: 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7' }]);
    expect(parent.of('contextSelect')).toEqual([
      { v: 1, type: 'contextSelect', component: 'cta', presetUid: 'cta-uid', slot: '12', label: 'CTA · Banner' },
      { v: 1, type: 'contextSelect', component: 'section', presetUid: 'section-uid', slot: '10', label: 'Section · Space above' },
    ]);
    document.getElementById('cta-text')!.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
    expect(parent.of('hover').filter((m) => m.nodeId !== null)).toEqual([]);
  });

  it('swaps the stage\'s markup and each mirror\'s, leaves the rest of the page, starts the runtime on both and posts no height', () => {
    loadBody(contextPage());
    const header = document.getElementById('site-header');
    const cta = document.getElementById('cta-text');
    const started = startBridge();
    current = started.bridge;
    const { parent, inits } = started;
    const next = render('hero-split').html.replace('data-fl-node="section"', 'data-fl-node="section" data-test="draft"');
    sendFromParent(parent, { type: 'replace', html: next, mirrors: [{ slot: '22', html: '<section data-test="mirror-draft"></section>' }, { slot: '99', html: '<p></p>' }] });
    expect(document.querySelector('[data-fl-stage] > [data-test="draft"]')).not.toBeNull();
    expect(document.querySelector('[data-fl-mirror="22"] > [data-test="mirror-draft"]')).not.toBeNull();
    expect(document.querySelectorAll('[data-fl-mirror="22"] > *')).toHaveLength(1);
    expect(document.getElementById('site-header')).toBe(header);
    expect(document.getElementById('cta-text')).toBe(cta);
    expect(inits.map((el) => el.getAttribute('data-test'))).toEqual(['draft', 'mirror-draft']);
    expect(document.body.lastElementChild?.hasAttribute(OVERLAY_ATTR)).toBe(true);
    expect(parent.of('height')).toEqual([]);
  });

  it('applies the preview states inside the stage only', () => {
    loadBody(contextPage(render('nav-links-left').html));
    const started = startBridge();
    current = started.bridge;
    sendFromParent(started.parent, { type: 'states', states: ['dropdownOpen'] });
    expect(document.querySelector('[data-fl-stage] [data-fl-dropdown]')?.hasAttribute('data-fl-pinned')).toBe(true);
    expect(document.querySelector('#site-header [data-fl-dropdown]')?.hasAttribute('data-fl-pinned')).toBe(false);
  });
});
