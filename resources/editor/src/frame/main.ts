import { createBridge } from './bridge';

/**
 * The `frame` build entry: the in-frame bridge, loaded by the preview frame only with `editor=1`
 * (P4-CONTRACTS §4.1). It starts only inside a frame; opened on its own the page stays a plain preview.
 * The CP origin is the frame's own origin, since the preview is a same-origin CP page.
 * The site runtime loads as a separate chunk via dynamic import so frame.js stays compact while still
 * running init() and destroy() around preview replacements.
 */
if (window.parent !== window) {
  let runtimeMod: typeof import('../../../runtime/index.js') | null = null;
  const runtimeReady = import('../../../runtime/index.js').then((mod) => {
    runtimeMod = mod;
    return mod;
  });
  createBridge({
    window,
    parent: window.parent,
    origin: window.location.origin,
    runtime: (root) => {
      if (runtimeMod !== null) {
        runtimeMod.init(root);
      } else {
        void runtimeReady.then((mod) => mod.init(root));
      }
    },
    destroyRuntime: (root) => {
      runtimeMod?.destroy(root);
    },
  });
}
