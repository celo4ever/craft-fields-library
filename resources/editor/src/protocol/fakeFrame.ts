import { parseParentMessage, stampFrame } from './messages';
import type { MessageHost, MessageTarget } from './FrameChannel';
import type { FrameMessageBody, ParentMessage } from '../types/protocol';

/** A message the parent posted to the fake frame, with the target origin it used. */
export interface PostedMessage {
  readonly data: unknown;
  readonly targetOrigin: string;
  /** The parsed message, or null when it is not a valid parent → frame message. */
  readonly message: ParentMessage | null;
}

/** A stand-in for the preview iframe's window, for tests of FrameChannel users. */
export interface FakeFrame {
  /** Pass as the channel's target. */
  readonly window: MessageTarget;
  /** Everything posted to the frame, in order. */
  readonly posted: PostedMessage[];
  /** The valid parent messages posted to the frame, in order. */
  readonly received: () => ParentMessage[];
  /** Dispatches a frame → parent message on the host, from this frame and the given origin. */
  emit(body: FrameMessageBody, overrides?: { readonly origin?: string; readonly source?: unknown }): void;
  /** Dispatches raw data (any shape) on the host, from this frame and the given origin. */
  emitRaw(data: unknown, overrides?: { readonly origin?: string; readonly source?: unknown }): void;
}

/** A host the fake can dispatch on: a real window, or any EventTarget. */
export type FakeHost = MessageHost & EventTarget;

/**
 * Test helper: a fake preview frame.
 *
 * @pre host is the EventTarget the channel listens on; origin is the CP origin the channel expects.
 * @post Returns a fake whose window records posts, and whose emit() dispatches a `message` event on host
 *       with `source` = the fake window and `origin` = origin, unless overridden.
 */
export function createFakeFrame(host: FakeHost, origin: string): FakeFrame {
  const posted: PostedMessage[] = [];
  const window: MessageTarget = {
    postMessage(data: unknown, targetOrigin: string): void {
      posted.push({ data, targetOrigin, message: parseParentMessage(data) });
    },
  };
  const emitRaw = (data: unknown, overrides: { readonly origin?: string; readonly source?: unknown } = {}): void => {
    const event = new Event('message');
    Object.defineProperties(event, {
      data: { value: data },
      origin: { value: overrides.origin ?? origin },
      source: { value: 'source' in overrides ? overrides.source : window },
    });
    host.dispatchEvent(event);
  };
  return {
    window,
    posted,
    received: () => posted.map((entry) => entry.message).filter((message): message is ParentMessage => message !== null),
    emit: (body, overrides) => emitRaw(stampFrame(body), overrides),
    emitRaw,
  };
}
