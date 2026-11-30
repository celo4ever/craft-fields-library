/**
 * A preview frame a CP page measures in without showing it: the import line's «Check automatically»
 * (line/measure.ts) and the Brand page's contrast check (brand/contrast.ts).
 */

/** How long a preview frame may take to load, in ms. */
const LOAD_TIMEOUT = 30_000;

/**
 * @pre host is the page's document; src is the first URL to load.
 * @post Returns a frame loading src, appended to host's body, 900 px high, that takes no room, no pointer and no
 *       focus and is hidden from assistive technology. It stays on screen but invisible: a frame moved off screen may
 *       have its rendering throttled.
 */
export function measuringFrame(host: Document, src: string): HTMLIFrameElement {
  const frame = host.createElement('iframe');
  frame.setAttribute('aria-hidden', 'true');
  frame.tabIndex = -1;
  frame.style.cssText = 'position:fixed;left:0;top:0;height:900px;border:0;opacity:0;pointer-events:none;z-index:-1';
  frame.src = src;
  host.body.append(frame);
  return frame;
}

/**
 * @pre frame is attached to its document and its src was set in this task.
 * @post Resolves once it has loaded; rejects after LOAD_TIMEOUT.
 */
export function frameLoaded(frame: HTMLIFrameElement): Promise<void> {
  return new Promise((resolve, reject) => {
    const timer = setTimeout(() => reject(new Error('The preview did not load: reload the page and check again.')), LOAD_TIMEOUT);
    frame.addEventListener('load', () => {
      clearTimeout(timer);
      resolve();
    }, { once: true });
  });
}
