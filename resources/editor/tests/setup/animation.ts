import { Animation } from 'happy-dom';

// happy-dom's Animation.cancel() rejects the animation's finished promise as nobody's, where the Web Animations spec
// marks the promise it rejects as handled (https://www.w3.org/TR/web-animations-1/#canceling-an-animation-section): a
// browser cancels an animation nothing awaits in silence, as the Brand page's motion specimen does each time it plays
// again, where a test would report every such cancel as an unhandled rejection. Every test takes the spec's behaviour;
// the prototype is wrapped once per worker.
const WRAPPED: unique symbol = Symbol.for('fields-library.animationCancelHandled');
const prototype = Animation.prototype as Animation & { [WRAPPED]?: true };
if (!prototype[WRAPPED]) {
  const cancel = prototype.cancel;
  prototype.cancel = function (this: Animation): void {
    this.finished.catch(() => {});
    cancel.call(this);
  };
  prototype[WRAPPED] = true;
}
