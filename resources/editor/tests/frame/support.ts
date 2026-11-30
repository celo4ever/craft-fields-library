/// <reference types="vite/client" />
/**
 * Real preview renders for the frame and preview tests: RenderEngine::renderWithNotes() output (preview
 * mode, editor hooks) of shipped presets on the DDEV site, captured in fixtures/renders.json.
 */
import { createBridge, type Bridge, type RuntimeInit } from '../../src/frame/bridge';
import { parseFrameMessage, stampParent } from '../../src/protocol/messages';
import type { FrameMessage, ParentMessageBody } from '../../src/types/protocol';

const rendersGlob = import.meta.glob('./fixtures/renders.json', { eager: true, import: 'default' });

/** One captured render. */
export interface Render {
  readonly component: string;
  readonly preset: string;
  readonly states: ReadonlyArray<string>;
  readonly html: string;
  readonly notes: ReadonlyArray<string>;
}

const renders = (Object.values(rendersGlob)[0] as { renders: Record<string, Render> }).renders;

/**
 * @pre key names a captured render.
 * @post Returns it; throws otherwise.
 */
export function render(key: string): Render {
  const found = renders[key];
  if (found === undefined) {
    throw new Error(`No render '${key}'.`);
  }
  return found;
}

export const CP_ORIGIN = 'https://cp.test';

/** The editor window as the bridge sees it: it records what the frame posts. */
export interface FakeParent {
  readonly posted: Array<{ readonly data: unknown; readonly targetOrigin: string }>;
  postMessage(data: unknown, targetOrigin: string): void;
  /** The valid frame messages posted, in order. */
  messages(): FrameMessage[];
  /** The valid frame messages of one type, in order. */
  of<T extends FrameMessage['type']>(type: T): Array<Extract<FrameMessage, { type: T }>>;
}

/**
 * @pre none.
 * @post Returns an empty fake parent window.
 */
export function fakeParent(): FakeParent {
  const posted: Array<{ data: unknown; targetOrigin: string }> = [];
  const messages = (): FrameMessage[] => posted.map((entry) => parseFrameMessage(entry.data)).filter((m): m is FrameMessage => m !== null);
  return {
    posted,
    postMessage: (data, targetOrigin) => {
      posted.push({ data, targetOrigin });
    },
    messages,
    of: <T extends FrameMessage['type']>(type: T) => messages().filter((m): m is Extract<FrameMessage, { type: T }> => m.type === type),
  };
}

/**
 * @pre html is component markup.
 * @post The document body holds exactly html (parsed as the frame's body).
 */
export function loadBody(html: string): void {
  document.body.innerHTML = html;
}

/**
 * @pre none.
 * @post Dispatches a `message` event on window as if posted by source from origin.
 */
export function dispatchFromParent(data: unknown, source: unknown, origin: string = CP_ORIGIN): void {
  const event = new Event('message');
  Object.defineProperties(event, {
    data: { value: data },
    origin: { value: origin },
    source: { value: source },
  });
  window.dispatchEvent(event);
}

/**
 * @pre none.
 * @post Sends body, stamped, from parent through the window's message event.
 */
export function sendFromParent(parent: FakeParent, body: ParentMessageBody): void {
  dispatchFromParent(stampParent(body), parent);
}

/**
 * @pre the body holds the frame markup.
 * @post Returns a bridge on the test window with a fake parent and a recording runtime.
 */
export function startBridge(runtime?: RuntimeInit): { bridge: Bridge; parent: FakeParent; inits: Element[] } {
  const parent = fakeParent();
  const inits: Element[] = [];
  const bridge = createBridge({
    window,
    parent,
    origin: CP_ORIGIN,
    runtime: runtime ?? ((root) => {
      inits.push(root);
    }),
  });
  return { bridge, parent, inits };
}

/**
 * @pre none.
 * @post el reports rect (viewport px) from getBoundingClientRect.
 */
export function setRect(el: Element, rect: { x: number; y: number; width: number; height: number }): void {
  const value = {
    x: rect.x,
    y: rect.y,
    left: rect.x,
    top: rect.y,
    width: rect.width,
    height: rect.height,
    right: rect.x + rect.width,
    bottom: rect.y + rect.height,
    toJSON: () => ({}),
  };
  Object.defineProperty(el, 'getBoundingClientRect', { configurable: true, value: () => value });
}

/**
 * @pre none.
 * @post Returns the class tokens of el as a sorted list.
 */
export function classTokens(el: Element | null): string[] {
  return (el?.getAttribute('class') ?? '').split(/\s+/).filter((t) => t !== '').sort();
}
