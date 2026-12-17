// @vitest-environment happy-dom
import { afterAll, afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { getActivePinia } from 'pinia';
import { setGroupValue, setSample, setStyle } from '../../src/commands/factories';
import PreviewPane from '../../src/preview/PreviewPane.vue';
import { EDITOR_HOOK_ATTRIBUTES } from '../../src/preview/source';
import { RENDER_DEBOUNCE_MS } from '../../src/preview/usePreviewSync';
import { stampFrame } from '../../src/protocol/messages';
import type { Bootstrap } from '../../src/types/api';
import type { Preset } from '../../src/types/preset';
import type { FrameMessageBody, ParentMessage } from '../../src/types/protocol';
import { parseParentMessage } from '../../src/protocol/messages';
import { shipped, shippedPresets } from '../core/support';
import { fakeServer, setupStores, type FakeServer, type ServerRequest } from '../store/helpers';
import { render } from '../frame/support';
import { menuRows, pickMenu } from '../helpers/selectMenu';

const ORIGIN = 'https://cp.test';
const split = shipped('hero', 'split');
const CANVAS = { width: 688, height: 548 };
let wrapper: VueWrapper | null = null;
let restoreSize: (() => void) | null = null;

type HappyWindow = Window & {
  happyDOM: {
    setURL(url: string): void;
    settings: { fetch: { interceptor: unknown } };
  };
};

/**
 * @pre none.
 * @post Returns the fake server's answer: shipped presets for lists, html for previews (or failure).
 */
function answers(html: () => string = () => render('hero-split').html, fail = false): (req: ServerRequest) => [number, unknown] {
  return (req) => {
    if (req.url.includes('format=json')) {
      return fail ? [500, { ok: false, errors: [{ path: '', code: 'server_error', message: 'Boom.' }] }] : [200, { ok: true, data: { html: html(), notes: ['heading.title: test note'] } }];
    }
    const component = new URL(req.url).searchParams.get('component');
    return [200, { ok: true, data: component === null ? [] : shippedPresets.filter((preset) => preset.component === component) }];
  };
}

/**
 * @pre none.
 * @post Every element carrying data-fl-canvas reports CANVAS as its client size (happy-dom has no layout).
 */
function fakeCanvasSize(): () => void {
  const width = Object.getOwnPropertyDescriptor(HTMLElement.prototype, 'clientWidth');
  const height = Object.getOwnPropertyDescriptor(HTMLElement.prototype, 'clientHeight');
  Object.defineProperty(HTMLElement.prototype, 'clientWidth', {
    configurable: true,
    get(this: HTMLElement) {
      return this.hasAttribute('data-fl-canvas') ? CANVAS.width : 0;
    },
  });
  Object.defineProperty(HTMLElement.prototype, 'clientHeight', {
    configurable: true,
    get(this: HTMLElement) {
      return this.hasAttribute('data-fl-canvas') ? CANVAS.height : 0;
    },
  });
  return () => {
    if (width !== undefined) Object.defineProperty(HTMLElement.prototype, 'clientWidth', width);
    if (height !== undefined) Object.defineProperty(HTMLElement.prototype, 'clientHeight', height);
  };
}

/**
 * @pre preset is a shipped preset; cp is the plugin's CP URL.
 * @post Returns the stores, the mounted pane (attached), its iframe, the messages posted to the frame, and
 *       emit() to send a frame message as the iframe's window.
 */
function mountPane(preset: Preset = split, server: FakeServer = fakeServer(answers()), cp = `${ORIGIN}/admin/fields-library`, overrides: Partial<Bootstrap> = {}) {
  const stores = setupStores(preset, server, { urls: { api: `${ORIGIN}/admin/fields-library/api`, preview: `${ORIGIN}/admin/fields-library/preview`, cp, assetsModal: '' }, ...overrides });
  wrapper = mount(PreviewPane, { global: { plugins: [getActivePinia()!] }, attachTo: document.body });
  const frame = wrapper.find('iframe').element as HTMLIFrameElement;
  const frameWindow = frame.contentWindow as Window;
  const posted: ParentMessage[] = [];
  vi.spyOn(frameWindow, 'postMessage').mockImplementation(((message: unknown) => {
    const parsed = parseParentMessage(message);
    if (parsed !== null) {
      posted.push(parsed);
    }
  }) as typeof frameWindow.postMessage);
  const emit = (body: FrameMessageBody): void => {
    const event = new Event('message');
    Object.defineProperties(event, { data: { value: stampFrame(body) }, origin: { value: ORIGIN }, source: { value: frameWindow } });
    window.dispatchEvent(event);
  };
  return { ...stores, wrapper, frame, posted, emit, server };
}

/**
 * @pre none.
 * @post Returns a cancelable wheel event with ctrlKey as given (happy-dom's WheelEvent has no modifier keys).
 */
function wheel(deltaY: number, ctrlKey: boolean): WheelEvent {
  const event = new WheelEvent('wheel', { deltaY, cancelable: true });
  Object.defineProperty(event, 'ctrlKey', { value: ctrlKey });
  return event;
}

/**
 * @pre none.
 * @post Returns the preview requests the server saw.
 */
function previews(server: FakeServer): ServerRequest[] {
  return server.requests.filter((req) => req.url.includes('format=json'));
}

beforeAll(() => {
  const win = window as unknown as HappyWindow;
  win.happyDOM.setURL(`${ORIGIN}/admin/fields-library/presets/hero/x`);
  win.happyDOM.settings.fetch.interceptor = {
    beforeAsyncRequest: async () => new (window as unknown as { Response: typeof Response }).Response('<!doctype html><html><body></body></html>', { status: 200, headers: { 'Content-Type': 'text/html' } }),
  };
});

afterAll(() => {
  (window as unknown as HappyWindow).happyDOM.settings.fetch.interceptor = null;
});

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  restoreSize?.();
  restoreSize = null;
  vi.restoreAllMocks();
  vi.useRealTimers();
});

describe('frame and viewport', () => {
  it('loads the saved preset in a frame that stays hidden until the bridge is ready (E61, Q29)', async () => {
    const { frame, wrapper, emit, posted } = mountPane();
    expect(frame.getAttribute('src')).toBe(`${ORIGIN}/admin/fields-library/preview/${split.uid}?editor=1`);
    expect(frame.getAttribute('title')).toBe('Preview of Split');
    expect(frame.classList.contains('is-ready')).toBe(false);
    expect(wrapper.find('.fl-pv__loading').exists()).toBe(true);
    emit({ type: 'ready', height: 300 });
    await nextTick();
    expect(frame.classList.contains('is-ready')).toBe(true);
    expect(wrapper.find('.fl-pv__loading').exists()).toBe(false);
    expect(posted.map((m) => m.type)).toEqual(['annotations', 'outline', 'outline', 'spacing', 'states', 'force']);
  });

  it('reloads its frame when the page comes back from the back-forward cache', async () => {
    const { wrapper, frame, emit } = mountPane();
    emit({ type: 'ready', height: 300 });
    await nextTick();
    const pageshow = (persisted: boolean): Event => Object.defineProperty(new Event('pageshow'), 'persisted', { value: persisted });
    window.dispatchEvent(pageshow(false));
    await nextTick();
    expect(wrapper.find('iframe').element, 'a first load keeps its frame').toBe(frame);
    window.dispatchEvent(pageshow(true));
    await nextTick();
    expect(wrapper.find('iframe').element).not.toBe(frame);
    expect(wrapper.find('.fl-pv__loading').exists()).toBe(true);
  });

  it('shows the active breakpoint at its real width, scaled to fit the canvas (Q15)', async () => {
    restoreSize = fakeCanvasSize();
    const { frame, view, wrapper } = mountPane();
    expect(frame.style.width).toBe('390px');
    expect(frame.style.transform).toBe('scale(1)');
    view.setBreakpoint('lg');
    await nextTick();
    expect(frame.style.width).toBe('1024px');
    expect(frame.style.transform).toBe('scale(0.625)');
    expect((wrapper.find('.fl-pv__stage').element as HTMLElement).style.width).toBe('640px');
    expect(wrapper.find('[data-fl-viewport]').text()).toContain('1024 px');
    expect((await menuRows(wrapper.find('[data-control="zoom"]'))).find((row) => row.value === 'fit')?.text).toBe('Fit (63%)');
  });

  it('sizes the frame to its content, at least the visible canvas (E67, Q17)', async () => {
    restoreSize = fakeCanvasSize();
    const { frame, emit, view } = mountPane();
    emit({ type: 'ready', height: 300 });
    await nextTick();
    expect(frame.style.height).toBe('500px');
    emit({ type: 'height', height: 2400 });
    await nextTick();
    expect(frame.style.height).toBe('2400px');
    view.setZoom(200);
    await nextTick();
    expect(frame.style.transform).toBe('scale(2)');
  });
});

describe('zoom (E65, Q15b)', () => {
  it('zooms from the select, the buttons, Ctrl+wheel and Ctrl+keys, never touching the preset', async () => {
    const { view, editor, wrapper } = mountPane();
    await pickMenu(wrapper.find('[data-control="zoom"]'), '150');
    expect(view.zoom).toBe(150);
    // The pick leaves focus on the select, which keeps the zoom keys; the canvas takes them again once it is left.
    (document.activeElement as HTMLElement).blur();
    await wrapper.find('[data-action="zoom-in"]').trigger('click');
    expect(view.zoom).toBe(175);
    await wrapper.find('[data-action="zoom-out"]').trigger('click');
    await wrapper.find('[data-action="zoom-out"]').trigger('click');
    expect(view.zoom).toBe(125);
    const canvas = wrapper.find('[data-fl-canvas]').element;
    canvas.dispatchEvent(wheel(100, true));
    expect(view.zoom).toBe(115);
    const plain = wheel(100, false);
    canvas.dispatchEvent(plain);
    expect(view.zoom).toBe(115);
    expect(plain.defaultPrevented, 'a plain wheel moves the canvas instead of scrolling the page (P7)').toBe(true);
    canvas.dispatchEvent(new KeyboardEvent('keydown', { key: '0', ctrlKey: true, cancelable: true }));
    expect(view.zoom).toBe('fit');
    await pickMenu(wrapper.find('[data-control="zoom"]'), '25');
    expect((wrapper.find('[data-action="zoom-out"]').element as HTMLButtonElement).disabled).toBe(true);
    expect(editor.dirty).toBe(false);
  });

  it('zooms with Ctrl+wheel inside the frame too', async () => {
    const { view, emit, frame } = mountPane();
    emit({ type: 'ready', height: 300 });
    await nextTick();
    view.setZoom(100);
    frame.contentWindow?.dispatchEvent(wheel(-100, true));
    expect(view.zoom).toBe(110);
  });
});

describe('pan (E66, P7)', () => {
  /**
   * @pre the pane is mounted.
   * @post Returns the stage offset from its transform.
   */
  function offset(pane: VueWrapper): { x: number; y: number } {
    const match = /translate\((-?\d+(?:\.\d+)?)px, (-?\d+(?:\.\d+)?)px\)/.exec((pane.find('[data-fl-stage]').element as HTMLElement).style.transform);
    return { x: Number(match?.[1]), y: Number(match?.[2]) };
  }

  it('starts at home: the stage centred at the top of the canvas', async () => {
    restoreSize = fakeCanvasSize();
    const { wrapper } = mountPane();
    await nextTick();
    expect(offset(wrapper)).toEqual({ x: Math.round((CANVAS.width - 390) / 2), y: 24 });
  });

  it('drags the stage from the background, shields the frame meanwhile, and goes home on double click', async () => {
    restoreSize = fakeCanvasSize();
    const { wrapper } = mountPane();
    await nextTick();
    const canvas = wrapper.find('[data-fl-canvas]');
    const home = offset(wrapper);
    await canvas.trigger('pointerdown', { button: 0, clientX: 200, clientY: 200, pointerId: 1 });
    expect(wrapper.find('[data-fl-shield]').exists()).toBe(true);
    expect(canvas.classes()).toContain('is-panning');
    await canvas.trigger('pointermove', { clientX: 170, clientY: 180, pointerId: 1 });
    expect(offset(wrapper)).toEqual({ x: home.x - 30, y: home.y - 20 });
    await canvas.trigger('pointerup', { pointerId: 1 });
    expect(wrapper.find('[data-fl-shield]').exists()).toBe(false);
    await canvas.trigger('pointermove', { clientX: 0, clientY: 0, pointerId: 1 });
    expect(offset(wrapper)).toEqual({ x: home.x - 30, y: home.y - 20 });
    await canvas.trigger('dblclick');
    expect(offset(wrapper)).toEqual(home);
  });

  it('never loses the stage: a long drag keeps part of it in view', async () => {
    restoreSize = fakeCanvasSize();
    const { wrapper } = mountPane();
    const canvas = wrapper.find('[data-fl-canvas]');
    await canvas.trigger('pointerdown', { button: 0, clientX: 300, clientY: 300, pointerId: 1 });
    await canvas.trigger('pointermove', { clientX: 5000, clientY: 5000, pointerId: 1 });
    expect(offset(wrapper)).toEqual({ x: CANVAS.width - 80, y: CANVAS.height - 80 });
    await canvas.trigger('pointerup', { pointerId: 1 });
  });

  it('drags from anywhere, over the frame too, while Space is held or with the hand tool, and with the middle button', async () => {
    restoreSize = fakeCanvasSize();
    const { wrapper, view } = mountPane();
    const canvas = wrapper.find('[data-fl-canvas]');
    document.dispatchEvent(new PointerEvent('pointerover', { bubbles: true }));
    canvas.element.dispatchEvent(new PointerEvent('pointerover', { bubbles: true }));
    canvas.element.dispatchEvent(new KeyboardEvent('keydown', { code: 'Space', key: ' ', bubbles: true, cancelable: true }));
    await nextTick();
    expect(canvas.classes()).toContain('is-hand');
    const shield = wrapper.find('[data-fl-shield]');
    expect(shield.exists(), 'the shield covers the frame so the press reaches the canvas').toBe(true);
    const home = offset(wrapper);
    await shield.trigger('pointerdown', { button: 0, clientX: 300, clientY: 300, pointerId: 2 });
    await canvas.trigger('pointermove', { clientX: 310, clientY: 330, pointerId: 2 });
    expect(offset(wrapper)).toEqual({ x: home.x + 10, y: home.y + 30 });
    await canvas.trigger('pointerup', { pointerId: 2 });
    canvas.element.dispatchEvent(new KeyboardEvent('keyup', { code: 'Space', key: ' ', bubbles: true, cancelable: true }));
    await nextTick();
    expect(wrapper.find('[data-fl-shield]').exists()).toBe(false);

    await wrapper.find('[data-action="hand"]').trigger('click');
    expect(view.hand).toBe(true);
    expect(wrapper.find('[data-fl-shield]').exists()).toBe(true);
    await wrapper.find('[data-action="hand"]').trigger('click');
    expect(view.hand).toBe(false);

    const before = offset(wrapper);
    await canvas.trigger('pointerdown', { button: 1, clientX: 100, clientY: 100, pointerId: 3 });
    await canvas.trigger('pointermove', { clientX: 90, clientY: 100, pointerId: 3 });
    expect(offset(wrapper)).toEqual({ x: before.x - 10, y: before.y });
    await canvas.trigger('pointerup', { pointerId: 3 });
  });

  it('turns the hand tool on and off with H and V inside the canvas, and leaves Space to a text field', async () => {
    restoreSize = fakeCanvasSize();
    const { wrapper, view } = mountPane();
    const canvas = wrapper.find('[data-fl-canvas]');
    await canvas.trigger('keydown', { key: 'h' });
    expect(view.hand).toBe(true);
    await canvas.trigger('keydown', { key: 'v' });
    expect(view.hand).toBe(false);
    const input = document.createElement('input');
    document.body.append(input);
    const space = new KeyboardEvent('keydown', { code: 'Space', key: ' ', bubbles: true, cancelable: true });
    input.dispatchEvent(space);
    expect(space.defaultPrevented).toBe(false);
    input.remove();
  });

  it('leaves Space, H, V and the zoom keys to a focused control, with the pointer over the canvas too', async () => {
    const { wrapper, view } = mountPane();
    const canvas = wrapper.find('[data-fl-canvas]');
    canvas.element.dispatchEvent(new PointerEvent('pointerover', { bubbles: true }));
    const key = (target: Element, init: KeyboardEventInit): KeyboardEvent => {
      const event = new KeyboardEvent('keydown', { bubbles: true, cancelable: true, ...init });
      target.dispatchEvent(event);
      return event;
    };
    for (const selector of ['[data-action="zoom-in"]', '#fl-pv-zoom']) {
      const control = wrapper.find(selector).element as HTMLElement;
      control.focus();
      expect(document.activeElement, selector).toBe(control);
      expect(key(control, { code: 'Space', key: ' ' }).defaultPrevented, `${selector}: Space presses the control`).toBe(false);
      await nextTick();
      expect(canvas.classes(), selector).not.toContain('is-hand');
      key(control, { key: 'h' });
      expect(view.hand, selector).toBe(false);
      view.setZoom(150);
      expect(key(control, { key: '0', ctrlKey: true }).defaultPrevented, `${selector}: the browser zooms`).toBe(false);
      expect(view.zoom, selector).toBe(150);
      control.blur();
    }

    expect(document.activeElement).toBe(document.body);
    key(document.body, { key: 'h' });
    expect(view.hand, 'the body has the focus: the canvas takes the key').toBe(true);
    (canvas.element as HTMLElement).focus();
    key(canvas.element, { key: 'v' });
    expect(view.hand, 'the canvas has the focus').toBe(false);
    expect(key(canvas.element, { code: 'Space', key: ' ' }).defaultPrevented).toBe(true);
    canvas.element.dispatchEvent(new KeyboardEvent('keyup', { code: 'Space', key: ' ', bubbles: true, cancelable: true }));
  });

  it('takes the focus to the canvas on a press, so its keys work after a control was used', async () => {
    const { wrapper, view } = mountPane();
    const canvas = wrapper.find('[data-fl-canvas]');
    canvas.element.dispatchEvent(new PointerEvent('pointerover', { bubbles: true }));
    const zoom = wrapper.find('#fl-pv-zoom').element as HTMLElement;
    zoom.focus();
    expect(document.activeElement).toBe(zoom);

    // A middle-button pan prevents the browser's own focus change; the canvas still takes the focus.
    canvas.element.dispatchEvent(new PointerEvent('pointerdown', { button: 1, bubbles: true, cancelable: true }));
    canvas.element.dispatchEvent(new PointerEvent('pointerup', { button: 1, bubbles: true, cancelable: true }));
    expect(document.activeElement).toBe(canvas.element);
    view.setZoom(200);
    canvas.element.dispatchEvent(new KeyboardEvent('keydown', { key: '!', code: 'Digit1', shiftKey: true, bubbles: true, cancelable: true }));
    expect(view.zoom).toBe('fit');
  });

  it('moves with the wheel (Shift: sideways) and zooms towards the pointer with Ctrl+wheel', async () => {
    restoreSize = fakeCanvasSize();
    const { wrapper, view } = mountPane();
    await nextTick();
    const canvas = wrapper.find('[data-fl-canvas]').element;
    const home = offset(wrapper);
    canvas.dispatchEvent(wheel(100, false));
    await nextTick();
    expect(offset(wrapper)).toEqual({ x: home.x, y: home.y - 100 });
    const sideways = new WheelEvent('wheel', { deltaY: 40, cancelable: true });
    Object.defineProperty(sideways, 'shiftKey', { value: true });
    canvas.dispatchEvent(sideways);
    await nextTick();
    expect(offset(wrapper)).toEqual({ x: home.x - 40, y: home.y - 100 });

    view.setZoom(100);
    await nextTick();
    const before = offset(wrapper);
    const zoom = new WheelEvent('wheel', { deltaY: -100, cancelable: true });
    Object.defineProperties(zoom, { ctrlKey: { value: true }, clientX: { value: before.x }, clientY: { value: before.y } });
    canvas.dispatchEvent(zoom);
    await nextTick();
    expect(view.zoom).toBe(110);
    expect(offset(wrapper), 'the stage corner under the pointer stays under it').toEqual(before);
  });

  it('goes home when the breakpoint changes and with Ctrl+0 or Shift+1', async () => {
    restoreSize = fakeCanvasSize();
    const { wrapper, view } = mountPane();
    const canvas = wrapper.find('[data-fl-canvas]');
    canvas.element.dispatchEvent(wheel(100, false));
    view.setBreakpoint('lg');
    await nextTick();
    expect(offset(wrapper)).toEqual({ x: 24, y: 24 });
    canvas.element.dispatchEvent(wheel(100, false));
    await nextTick();
    await canvas.trigger('keydown', { key: '0', ctrlKey: true });
    await nextTick();
    expect(offset(wrapper)).toEqual({ x: 24, y: 24 });
    canvas.element.dispatchEvent(wheel(100, false));
    await nextTick();
    await canvas.trigger('keydown', { key: '!', code: 'Digit1', shiftKey: true });
    await nextTick();
    expect(view.zoom).toBe('fit');
    expect(offset(wrapper)).toEqual({ x: 24, y: 24 });
  });

  it('does not start a pan from the frame or a control', async () => {
    const { wrapper } = mountPane();
    await wrapper.find('iframe').trigger('pointerdown', { button: 0, clientX: 10, clientY: 10 });
    expect(wrapper.find('[data-fl-shield]').exists()).toBe(false);
  });
});

describe('toolbar', () => {
  it('offers the repeat count only when the variant repeats, and commits valid values (E68, N13)', async () => {
    const hero = mountPane();
    expect(hero.wrapper.find('#fl-pv-repeat').exists()).toBe(false);
    hero.wrapper.unmount();
    wrapper = null;
    const { wrapper: columns, view } = mountPane(shipped('columns', 'feature-grid'));
    const input = columns.find('#fl-pv-repeat');
    expect((input.element as HTMLInputElement).value).toBe('4');
    expect(input.attributes('min')).toBe('1');
    expect(input.attributes('max')).toBe('8');
    await input.setValue('6');
    expect(view.effectiveRepeat).toBe(6);
    (input.element as HTMLInputElement).value = '40';
    await input.trigger('input');
    expect(view.effectiveRepeat).toBe(6);
    await input.trigger('blur');
    expect(view.effectiveRepeat).toBe(8);
    expect((input.element as HTMLInputElement).value).toBe('8');
  });

  it('uses the per-variant repeat (MAN1): feature list repeats 6', () => {
    const { wrapper } = mountPane(shipped('feature', 'numbered-list'));
    expect((wrapper.find('#fl-pv-repeat').element as HTMLInputElement).value).toBe('6');
  });

  it('has no preview state buttons: selecting a node inside the mobile menu opens it (P7)', async () => {
    const { wrapper, view, editor, emit, posted } = mountPane(shipped('nav', 'links-left'), fakeServer(answers(() => render('nav-links-left').html)));
    emit({ type: 'ready', height: 70 });
    expect(wrapper.findAll('[data-preview-state]')).toHaveLength(0);
    editor.select('mobileLink');
    await nextTick();
    expect(view.previewStates).toEqual(['mobileMenuOpen']);
    expect(posted.filter((m) => m.type === 'states').at(-1)).toEqual({ v: 1, type: 'states', states: ['mobileMenuOpen'] });
  });

  it('shows a style preset as a specimen on a dotted canvas, with a light or dark tone (P7)', async () => {
    const { wrapper, view } = mountPane(shipped('button-style', 'primary'));
    const canvas = wrapper.find('[data-fl-canvas]');
    expect(canvas.classes()).toContain('is-specimen');
    expect(canvas.attributes('data-fl-specimen')).toBe('light');
    expect(wrapper.find('.fl-pv__stage').classes()).toContain('is-specimen');
    await wrapper.find('[data-canvas-tone="dark"]').trigger('click');
    expect(view.canvasTone).toBe('dark');
    expect(canvas.classes()).toContain('is-dark');
    wrapper.unmount();
    const page = mountPane();
    expect(page.wrapper.find('[data-fl-canvas]').classes()).not.toContain('is-specimen');
    expect(page.wrapper.find('[data-canvas-tone]').exists()).toBe(false);
  });

  it('toggles annotations and spacing with aria-pressed (E69, E70)', async () => {
    const { wrapper, view } = mountPane();
    const annotations = wrapper.find('[data-action="annotations"]');
    expect(annotations.attributes('aria-pressed')).toBe('false');
    await annotations.trigger('click');
    expect(view.annotations).toBe(true);
    expect(annotations.attributes('aria-pressed')).toBe('true');
    const spacing = wrapper.find('[data-action="spacing"]');
    await spacing.trigger('click');
    expect(view.spacing).toBe(true);
    expect(spacing.attributes('aria-pressed')).toBe('true');
  });

  it('opens the working preview in a new window with a form post (E74)', async () => {
    const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(function (this: HTMLFormElement) {
      submitted.push(this);
    });
    const submitted: HTMLFormElement[] = [];
    const { wrapper, editor } = mountPane();
    editor.execute(setGroupValue('imageCol', 'visibility', 'hidden'));
    await wrapper.find('[data-action="open-window"]').trigger('click');
    expect(submit).toHaveBeenCalledTimes(1);
    const form = submitted[0] as HTMLFormElement;
    expect(form.getAttribute('action')).toBe(`${ORIGIN}/admin/fields-library/preview`);
    expect(form.target).toBe('_blank');
    const fields = Object.fromEntries([...form.querySelectorAll('input')].map((input) => [input.name, input.value]));
    expect(fields).toMatchObject({ component: 'hero', variant: 'default', presetUid: split.uid, CRAFT_CSRF_TOKEN: 'token-123' });
    expect(JSON.parse(fields.settings ?? '{}').nodes.imageCol.style.visibility).toBe('hidden');
    expect(form.isConnected).toBe(false);
  });
});

describe('source view (E73, Q18)', () => {
  it('shows the production markup of the last render, hooks stripped, and follows edits', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => undefined);
    const { wrapper, emit, view, server, editor } = mountPane();
    emit({ type: 'ready', height: 300 });
    await wrapper.find('[data-action="source"]').trigger('click');
    expect(view.sourceView).toBe(true);
    await flushPromises();
    expect(previews(server)).toHaveLength(1);
    const code = wrapper.find('.fl-pv-src__code');
    expect(code.text()).toContain('class="py-[var(--fl-spacing-md)] data-[fl-media=video]:pb-15 w-full relative isolate bg-cover bg-center bg-no-repeat"');
    // No editor hook is left as an attribute; a class name may still name [data-fl-media], a mark the site renders.
    for (const hook of EDITOR_HOOK_ATTRIBUTES) expect(code.text()).not.toMatch(new RegExp(`\\s${hook}(?=[\\s=/>])`));
    expect(wrapper.find('[data-fl-canvas]').isVisible()).toBe(false);
    editor.execute(setStyle('content', 'bgColor', { bp: 'base', state: null }, 'white'));
    await vi.advanceTimersByTimeAsync(RENDER_DEBOUNCE_MS);
    await flushPromises();
    expect(previews(server)).toHaveLength(2);
    expect(warn).toHaveBeenCalledWith(expect.stringContaining('Preview reconcile'), [expect.objectContaining({ nodeId: 'content', missing: ['bg-white'] })]);
  });
});

describe('problems and selection', () => {
  it('shows a failed render in the pane with a retry, not in the frame (Q29)', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    const server = fakeServer(answers(undefined, true));
    const { wrapper, emit, editor } = mountPane(split, server);
    emit({ type: 'ready', height: 300 });
    editor.execute(setSample('visual', '11111111-1111-4111-8111-111111111111'));
    await vi.advanceTimersByTimeAsync(RENDER_DEBOUNCE_MS);
    await flushPromises();
    const alert = wrapper.find('[role="alert"]');
    expect(alert.exists()).toBe(true);
    expect(alert.text()).toContain('Boom.');
    await wrapper.find('[data-action="retry"]').trigger('click');
    await flushPromises();
    expect(previews(server)).toHaveLength(2);
  });

  it('lists render notes', async () => {
    const { wrapper, emit, view } = mountPane();
    emit({ type: 'ready', height: 300 });
    view.setSourceView(true);
    await flushPromises();
    expect(wrapper.find('.fl-pv__notes').text()).toContain('heading.title: test note');
  });

  it('selects from the frame and reveals the side panes (E71, Q37)', async () => {
    const { emit, editor, view } = mountPane();
    view.toggleExpand();
    emit({ type: 'select', nodeId: 'image', component: 'hero', presetUid: split.uid });
    expect(editor.selection).toBe('image');
    expect(view.panes.tree.collapsed).toBe(false);
    expect(view.panes.panel.collapsed).toBe(false);
  });

  it('points a click on a nested render to its own preset editor (§0.2.9)', async () => {
    const { emit, wrapper } = mountPane(shipped('testimonials', 'grid'), fakeServer(answers(() => render('testimonials-grid').html)));
    emit({ type: 'select', nodeId: 'text', component: 'testimonials-card', presetUid: '0d764f8d-9c3c-415a-a96c-44a56b32d1ea' });
    await nextTick();
    const notice = wrapper.find('[data-fl-foreign]');
    expect(notice.text()).toContain('Card');
    expect(notice.find('a').attributes('href')).toBe(`${ORIGIN}/admin/fields-library/presets/testimonials-card/0d764f8d-9c3c-415a-a96c-44a56b32d1ea`);
  });

  it('says which page it draws around the preset, leads back to the preset alone, and opens another block clicked in the same page (PAGE-TEMPLATES.md §4.4)', async () => {
    const context = { value: 'template:77777777-7777-4777-8777-777777777777', kind: 'template' as const, id: '77777777-7777-4777-8777-777777777777', slot: 'slot-1', label: 'Home' };
    const { emit, wrapper } = mountPane(split, fakeServer(answers()), `${ORIGIN}/admin/fields-library`, { context });
    expect(wrapper.find('[data-fl-context]').text()).toContain('Template: Home');
    expect(wrapper.find('[data-action="exit-context"]').attributes('href')).toBe(`${ORIGIN}/admin/fields-library/presets/hero/${split.uid}`);
    expect(wrapper.find('[data-fl-elsewhere]').exists()).toBe(false);
    emit({ type: 'contextSelect', component: 'cta', presetUid: 'cta-uid', slot: 'slot-2', label: 'CTA · Banner' });
    await nextTick();
    expect(wrapper.find('[data-fl-elsewhere]').text()).toContain('CTA · Banner is another preset.');
    expect(wrapper.find('[data-action="edit-elsewhere"]').attributes('href')).toBe(`${ORIGIN}/admin/fields-library/presets/cta/cta-uid?context=template%3A77777777-7777-4777-8777-777777777777&slot=slot-2`);
    await wrapper.find('[data-fl-elsewhere] button').trigger('click');
    expect(wrapper.find('[data-fl-elsewhere]').exists()).toBe(false);
  });

  it('shows no context bar for the preset alone', () => {
    const { wrapper } = mountPane();
    expect(wrapper.find('[data-fl-context]').exists()).toBe(false);
  });

  it('builds that link in Craft\'s ?p= form too', async () => {
    const { emit, wrapper } = mountPane(shipped('testimonials', 'grid'), fakeServer(answers(() => render('testimonials-grid').html)), `${ORIGIN}/index.php?p=admin/fields-library`);
    emit({ type: 'select', nodeId: 'text', component: 'testimonials-card', presetUid: '0d764f8d-9c3c-415a-a96c-44a56b32d1ea' });
    await nextTick();
    expect(wrapper.find('[data-fl-foreign] a').attributes('href')).toBe(`${ORIGIN}/index.php?p=admin%2Ffields-library%2Fpresets%2Ftestimonials-card%2F0d764f8d-9c3c-415a-a96c-44a56b32d1ea`);
  });

  it('keeps the preview tools usable when the preset is read-only', async () => {
    const stores = setupStores(split, fakeServer(answers()), { canEdit: false });
    wrapper = mount(PreviewPane, { global: { plugins: [getActivePinia()!] }, attachTo: document.body });
    await pickMenu(wrapper.find('[data-control="zoom"]'), '150');
    expect(stores.view.zoom).toBe(150);
    expect(wrapper.findAll('button:disabled')).toHaveLength(0);
  });
});
