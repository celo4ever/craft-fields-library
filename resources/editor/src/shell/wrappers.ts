/**
 * How a field's editor build enhances its server-rendered input (the preset picker, the animation input): a Vue app
 * mounted for each wrapper under a root, now and as Craft adds more (Matrix blocks, slideouts, element editor
 * re-renders), and unmounted once its wrapper leaves the document.
 */
import type { App } from 'vue';

/** The enhancer: what it mounted, and how to stop. */
export interface WrapperWatch {
  readonly apps: ReadonlyMap<Element, App>;
  /**
   * @pre none.
   * @post Every wrapper under the root not yet enhanced is; returns how many were.
   */
  scan(): number;
  /**
   * @pre none.
   * @post The observer stops, every app is unmounted and each wrapper is restored.
   */
  stop(): void;
}

/**
 * @pre root is attached to a document; enhance marks a wrapper it enhances with the `enhanced` attribute; restore
 *      undoes what enhance did to the wrapper's own markup.
 * @post Returns the watch; every `[attribute]` wrapper under root is enhanced now and as it appears.
 */
export function watchWrappers(
  root: ParentNode & Node,
  attribute: string,
  enhanced: string,
  enhance: (wrapper: HTMLElement) => App | null,
  restore: (wrapper: HTMLElement) => void,
): WrapperWatch {
  const apps = new Map<Element, App>();

  const scan = (): number => {
    let count = 0;
    for (const wrapper of root.querySelectorAll<HTMLElement>(`[${attribute}]:not([${enhanced}])`)) {
      const app = enhance(wrapper);
      if (app !== null) {
        apps.set(wrapper, app);
        count++;
      }
    }
    for (const [wrapper, app] of apps) {
      if (!wrapper.isConnected) {
        app.unmount();
        apps.delete(wrapper);
      }
    }
    return count;
  };

  let queued = false;
  const observer =
    typeof MutationObserver === 'undefined'
      ? null
      : new MutationObserver(() => {
          if (!queued) {
            queued = true;
            queueMicrotask(() => {
              queued = false;
              scan();
            });
          }
        });
  observer?.observe(root, { childList: true, subtree: true });
  scan();

  return {
    apps,
    scan,
    stop: () => {
      observer?.disconnect();
      for (const [wrapper, app] of apps) {
        app.unmount();
        wrapper.removeAttribute(enhanced);
        restore(wrapper as HTMLElement);
      }
      apps.clear();
    },
  };
}
