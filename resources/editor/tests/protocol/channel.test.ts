// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { FrameChannel } from '../../src/protocol/FrameChannel';
import { createFakeFrame } from '../../src/protocol/fakeFrame';
import { parseFrameMessage, parseParentMessage } from '../../src/protocol/messages';
import { PROTOCOL_VERSION } from '../../src/types/protocol';

const ORIGIN = 'https://cp.test';
const channels: FrameChannel[] = [];

/**
 * @pre none.
 * @post Returns a channel on window and a fake frame it talks to.
 */
function setup() {
  const frame = createFakeFrame(window, ORIGIN);
  let target: typeof frame.window | null = frame.window;
  const channel = new FrameChannel({ host: window, target: () => target, origin: ORIGIN });
  channels.push(channel);
  return { frame, channel, detach: () => (target = null) };
}

afterEach(() => {
  channels.splice(0).forEach((channel) => channel.dispose());
});

describe('message checks (§4.3)', () => {
  it('accepts every frame → parent type with a valid payload', () => {
    expect(parseFrameMessage({ v: 1, type: 'ready', height: 300 })).not.toBeNull();
    expect(parseFrameMessage({ v: 1, type: 'select', nodeId: 'a', component: 'hero', presetUid: 'u' })).not.toBeNull();
    expect(parseFrameMessage({ v: 1, type: 'hover', nodeId: null })).not.toBeNull();
    expect(parseFrameMessage({ v: 1, type: 'height', height: 12.5 })).not.toBeNull();
    expect(parseFrameMessage({ v: 1, type: 'layout', displays: { content: 'flex', image: 'block' } })).not.toBeNull();
    expect(parseFrameMessage({ v: 1, type: 'error', message: 'x' })).not.toBeNull();
  });

  it('rejects other versions, unknown types and bad payloads', () => {
    expect(parseFrameMessage({ v: 2, type: 'ready', height: 1 })).toBeNull();
    expect(parseFrameMessage({ type: 'ready', height: 1 })).toBeNull();
    expect(parseFrameMessage({ v: 1, type: 'replace', html: '' })).toBeNull();
    expect(parseFrameMessage({ v: 1, type: 'ready', height: Number.NaN })).toBeNull();
    expect(parseFrameMessage({ v: 1, type: 'select', nodeId: 'a' })).toBeNull();
    expect(parseFrameMessage({ v: 1, type: 'layout', displays: ['flex'] })).toBeNull();
    expect(parseFrameMessage({ v: 1, type: 'layout', displays: { content: 1 } })).toBeNull();
    expect(parseFrameMessage('ready')).toBeNull();
    expect(parseFrameMessage({ v: 1, type: 'toString' })).toBeNull();
  });

  it('checks parent → frame messages for the bridge', () => {
    expect(parseParentMessage({ v: 1, type: 'replace', html: '<p></p>', mirrors: [{ slot: '22', html: '<p></p>' }] })).not.toBeNull();
    expect(parseParentMessage({ v: 1, type: 'replace', html: '<p></p>', mirrors: [{ slot: 22, html: '<p></p>' }] })).toBeNull();
    expect(parseParentMessage({ v: 1, type: 'replace', html: '<p></p>', mirrors: 'x' })).toBeNull();
    expect(parseFrameMessage({ v: 1, type: 'contextSelect', component: 'cta', presetUid: 'u', slot: '12', label: 'CTA · Banner' })).not.toBeNull();
    expect(parseFrameMessage({ v: 1, type: 'contextSelect', component: 'cta', presetUid: 'u' })).toBeNull();
    expect(parseParentMessage({ v: 1, type: 'patch', nodes: { a: 'p-4 flex' } })).not.toBeNull();
    expect(parseParentMessage({ v: 1, type: 'patch', nodes: { a: 4 } })).toBeNull();
    expect(parseParentMessage({ v: 1, type: 'outline', nodeId: null, mode: 'hover' })).not.toBeNull();
    expect(parseParentMessage({ v: 1, type: 'outline', nodeId: 'a', mode: 'focus' })).toBeNull();
    expect(parseParentMessage({ v: 1, type: 'states', states: ['dropdownOpen'] })).not.toBeNull();
    expect(parseParentMessage({ v: 1, type: 'annotations', on: 'yes' })).toBeNull();
    expect(parseParentMessage({ v: 1, type: 'replay', nodeId: 'heading.title' })).not.toBeNull();
    expect(parseParentMessage({ v: 1, type: 'replay', nodeId: null })).toBeNull();
    expect(parseParentMessage({ v: 1, type: 'spacing', nodeId: 'a' })).not.toBeNull();
    expect(parseParentMessage({ v: 1, type: 'force', nodeId: null, kind: 'hover' })).not.toBeNull();
    expect(parseParentMessage({ v: 1, type: 'replace', html: '<div></div>' })).not.toBeNull();
  });
});

describe('FrameChannel', () => {
  it('sends versioned messages to the frame with the CP origin as target', () => {
    const { frame, channel } = setup();
    expect(channel.send({ type: 'patch', nodes: { section: 'p-4' } })).toBe(true);
    expect(channel.send({ type: 'outline', nodeId: 'section', mode: 'select' })).toBe(true);
    expect(frame.posted.map((p) => p.targetOrigin)).toEqual([ORIGIN, ORIGIN]);
    expect(frame.received()).toEqual([
      { v: PROTOCOL_VERSION, type: 'patch', nodes: { section: 'p-4' } },
      { v: PROTOCOL_VERSION, type: 'outline', nodeId: 'section', mode: 'select' },
    ]);
  });

  it('dispatches typed frame messages to their handlers', () => {
    const { frame, channel } = setup();
    const select = vi.fn();
    const ready = vi.fn();
    channel.on('select', select);
    channel.on('ready', ready);
    frame.emit({ type: 'select', nodeId: 'heading.title', component: 'hero', presetUid: 'u' });
    frame.emit({ type: 'ready', height: 420 });
    expect(select).toHaveBeenCalledWith({ v: 1, type: 'select', nodeId: 'heading.title', component: 'hero', presetUid: 'u' });
    expect(ready).toHaveBeenCalledWith({ v: 1, type: 'ready', height: 420 });
  });

  it('ignores messages from another origin, another source, or with a bad shape (Q34)', () => {
    const { frame, channel } = setup();
    const hover = vi.fn();
    channel.on('hover', hover);
    frame.emit({ type: 'hover', nodeId: 'a' }, { origin: 'https://evil.test' });
    frame.emit({ type: 'hover', nodeId: 'a' }, { source: window });
    frame.emit({ type: 'hover', nodeId: 'a' }, { source: null });
    frame.emitRaw({ v: 1, type: 'hover', nodeId: 3 });
    frame.emitRaw({ type: 'hover', nodeId: 'a' });
    expect(hover).not.toHaveBeenCalled();
    frame.emit({ type: 'hover', nodeId: null });
    expect(hover).toHaveBeenCalledOnce();
  });

  it('unsubscribes, detaches and disposes', () => {
    const { frame, channel, detach } = setup();
    const height = vi.fn();
    const off = channel.on('height', height);
    off();
    frame.emit({ type: 'height', height: 10 });
    expect(height).not.toHaveBeenCalled();
    channel.on('height', height);
    detach();
    expect(channel.send({ type: 'annotations', on: true })).toBe(false);
    frame.emit({ type: 'height', height: 10 });
    expect(height).not.toHaveBeenCalled();
    channel.dispose();
    expect(channel.send({ type: 'annotations', on: true })).toBe(false);
  });
});
