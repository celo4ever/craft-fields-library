import { createBridge } from './bridge';
import { init } from '../../../runtime/index.js';

/**
 * The `frame` build entry: the in-frame bridge, loaded by the preview frame only with `editor=1`
 * (P4-CONTRACTS §4.1). It starts only inside a frame; opened on its own the page stays a plain preview.
 * The CP origin is the frame's own origin, since the preview is a same-origin CP page.
 */
if (window.parent !== window) {
  createBridge({
    window,
    parent: window.parent,
    origin: window.location.origin,
    runtime: (root) => init(root),
  });
}
