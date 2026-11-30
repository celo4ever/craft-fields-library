/** The preview protocol (P4 §4.3): message checks, the parent-side channel and a fake frame for tests. */
export { FrameChannel, type FrameChannelOptions, type MessageHost, type MessageTarget } from './FrameChannel';
export { parseFrameMessage, parseParentMessage, stampFrame, stampParent } from './messages';
export { type FakeFrame, type FakeHost, type PostedMessage, createFakeFrame } from './fakeFrame';
export * from '../types/protocol';
