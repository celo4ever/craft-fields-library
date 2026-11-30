import { parseFrameMessage, stampParent } from './messages';
import type { FrameMessage, FrameMessageOf, FrameMessageType, ParentMessageBody } from '../types/protocol';

/** Something messages can be posted to: the iframe's window, or a fake. */
export interface MessageTarget {
  postMessage(message: unknown, targetOrigin: string): void;
}

/** The window the parent listens on (normally `window`). */
export interface MessageHost {
  addEventListener(type: 'message', listener: (event: MessageEvent) => void): void;
  removeEventListener(type: 'message', listener: (event: MessageEvent) => void): void;
}

/** How a FrameChannel is built. */
export interface FrameChannelOptions {
  /** The parent window, which receives the frame's messages. */
  readonly host: MessageHost;
  /** The frame's window, read on every send and receive (null while there is no frame). */
  readonly target: () => MessageTarget | null;
  /** The CP origin: the only origin accepted from, and posted to. */
  readonly origin: string;
}

type AnyHandler = (message: FrameMessage) => void;

/**
 * The parent side of the preview protocol (P4 §4.3): typed `send` to the frame, and typed `on` for the
 * frame's messages, accepted only when `event.source` is the frame and `event.origin` the CP origin.
 */
export class FrameChannel {
  private readonly handlers = new Map<FrameMessageType, Set<AnyHandler>>();
  private readonly listener: (event: MessageEvent) => void;
  private disposed = false;

  /**
   * @pre options.origin is the CP origin (`location.origin` of the editor page).
   * @post The channel listens for message events on options.host.
   */
  constructor(private readonly options: FrameChannelOptions) {
    this.listener = (event: MessageEvent) => this.receive(event);
    options.host.addEventListener('message', this.listener);
  }

  /**
   * @pre none.
   * @post Posts body, stamped `v: 1`, to the frame with the CP origin as target origin; returns false when
   *       there is no frame or the channel is disposed.
   */
  send(body: ParentMessageBody): boolean {
    const target = this.options.target();
    if (this.disposed || target === null) {
      return false;
    }
    target.postMessage(stampParent(body), this.options.origin);
    return true;
  }

  /**
   * @pre none.
   * @post handler runs for every accepted frame message of type; returns the function that removes it.
   */
  on<T extends FrameMessageType>(type: T, handler: (message: FrameMessageOf<T>) => void): () => void {
    let set = this.handlers.get(type);
    if (set === undefined) {
      set = new Set();
      this.handlers.set(type, set);
    }
    const stored = handler as AnyHandler;
    set.add(stored);
    return () => {
      this.handlers.get(type)?.delete(stored);
    };
  }

  /**
   * @pre none.
   * @post The channel no longer listens or sends; handlers are dropped.
   */
  dispose(): void {
    if (!this.disposed) {
      this.disposed = true;
      this.options.host.removeEventListener('message', this.listener);
      this.handlers.clear();
    }
  }

  /**
   * @pre none.
   * @post Dispatches event's data to the handlers of its type when it comes from the frame window, from
   *       the CP origin, and is a valid version-1 frame message; ignores it otherwise.
   */
  private receive(event: MessageEvent): void {
    const target = this.options.target();
    if (this.disposed || target === null || event.source !== (target as unknown) || event.origin !== this.options.origin) {
      return;
    }
    const message = parseFrameMessage(event.data);
    if (message === null) {
      return;
    }
    for (const handler of [...(this.handlers.get(message.type) ?? [])]) {
      handler(message);
    }
  }
}
