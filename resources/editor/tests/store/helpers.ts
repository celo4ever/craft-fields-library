import { createPinia, setActivePinia } from 'pinia';
import type { FetchLike } from '../../src/api/http';
import { useBootStore } from '../../src/store/boot';
import { type EditorStore, useEditorStore } from '../../src/store/editor';
import { useViewStore } from '../../src/store/view';
import type { Bootstrap } from '../../src/types/api';
import type { Preset } from '../../src/types/preset';
import { bootFor } from '../core/support';

/** A request the fake server saw. */
export interface ServerRequest {
  readonly method: string;
  readonly url: string;
  readonly body: Record<string, unknown> | undefined;
}

/** A scripted fake server: answers each request with the next queued reply, or the fallback. */
export interface FakeServer {
  readonly fetch: FetchLike;
  readonly requests: ServerRequest[];
  /** Queues replies [status, envelope]; each is used once, in order. */
  queue(...replies: Array<[number, unknown]>): void;
  /** Holds the next reply until release() is called. */
  hold(): { release: () => void };
}

/**
 * @pre fallback answers requests when nothing is queued.
 * @post Returns a fake server for the API client.
 */
export function fakeServer(fallback: (req: ServerRequest) => [number, unknown] = () => [200, { ok: true, data: [] }]): FakeServer {
  const requests: ServerRequest[] = [];
  const replies: Array<[number, unknown]> = [];
  let gate: Promise<void> | null = null;
  const server: FakeServer = {
    requests,
    queue: (...items) => {
      replies.push(...items);
    },
    hold: () => {
      let release = (): void => undefined;
      gate = new Promise<void>((resolve) => {
        release = resolve;
      });
      return { release: () => release() };
    },
    fetch: async (input, init) => {
      const req: ServerRequest = {
        method: init?.method ?? 'GET',
        url: input,
        body: typeof init?.body === 'string' ? (JSON.parse(init.body) as Record<string, unknown>) : undefined,
      };
      requests.push(req);
      if (gate !== null) {
        const waiting = gate;
        gate = null;
        await waiting;
      }
      const [status, body] = replies.shift() ?? fallback(req);
      return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
    },
  };
  return server;
}

/**
 * @pre preset is a shipped preset.
 * @post A fresh Pinia is active; the boot store holds bootFor(preset, overrides) with server's fetch, and
 *       the editor store has the boot preset loaded. Returns the three stores.
 */
export function setupStores(preset: Preset, server: FakeServer = fakeServer(), overrides: Partial<Bootstrap> = {}) {
  setActivePinia(createPinia());
  const boot = useBootStore();
  const data = bootFor(preset, overrides);
  boot.init(data, { fetch: server.fetch });
  const editor = useEditorStore();
  if (data.preset !== undefined) {
    editor.load(data.preset);
  }
  const view = useViewStore();
  return { boot, editor, view, server, data };
}

/**
 * @pre editor can edit.
 * @post Returns how many undo steps the history holds, through the store's own undo and redo; the working
 *       state and the history are as before.
 */
export function undoSteps(editor: EditorStore): number {
  let steps = 0;
  while (editor.undo()) {
    steps++;
  }
  for (let i = 0; i < steps; i++) {
    editor.redo();
  }
  return steps;
}
