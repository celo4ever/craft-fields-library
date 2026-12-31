import { destroyCarousels } from '../../../runtime/carousel.js';
import { patchedClass } from './classes';
import {
  CARD_LINK_ATTR,
  MIRROR_ATTR,
  NODE_ATTR,
  SERVER_ATTR,
  STATIC_ATTR,
  blockOf,
  elementOf,
  hookedAncestor,
  isOverlay,
  nodeElements,
  pickedAt,
  scopeOf,
  stageOf,
  tokensOf,
  topLevelHookedAncestor,
  topLevelNodeElements,
} from './hooks';
import { contentHeight } from './measure';
import { replayMotion } from './motion';
import { Overlay } from './overlay';
import { applyPreviewStates } from './states';
import { restoreTabs, revealNode, shownTabs } from './tabs';
import { parseParentMessage, stampFrame } from '../protocol/messages';
import type { ForceKind, FrameMessageBody, MirrorMarkup, ParentMessage, RuntimeForceKind } from '../types/protocol';

/** The part of the site runtime the bridge calls (resources/runtime/index.js `init`): its carousels run on the
 *  library the site's build gave the runtime, which it keeps for the document. */
export type RuntimeInit = (root: Element) => void;

/** How a bridge is built. */
export interface BridgeOptions {
  /** The frame's window (its document holds the component markup). */
  readonly window: Window;
  /** The editor window: the only accepted message source, and the target of every frame message. */
  readonly parent: { postMessage(message: unknown, targetOrigin: string): void };
  /** The CP origin: the only accepted message origin, and the target origin of every frame message. */
  readonly origin: string;
  /** The runtime's init, re-run on every root a `replace` inserts (HOOKS.md §8). */
  readonly runtime?: RuntimeInit;
  /** Optional teardown run on every removed element before a `replace` inserts new markup (defaults to destroyCarousels). */
  readonly destroyRuntime?: (root: Element) => void;
}

/** The running bridge. */
export interface Bridge {
  /** Handles one parent message (already checked), as the message listener does. */
  handle(message: ParentMessage): void;
  /** Recomputes the content height and the layout report and redraws the overlay now (normally done on the next frame). */
  refresh(): void;
  /** Removes every listener, observer and the overlay. */
  dispose(): void;
}

/** Growth steps allowed in a row when each only follows a resize of the frame (see refresh()). */
const MAX_RESIZE_GROWTH = 3;

/** How long after a frame resize a height change counts as caused by it, in ms. */
const RESIZE_WINDOW_MS = 1000;

/** The room kept above the stage when the page scrolls to it (frame px), so the edge it shares with the block above,
 *  where a gap shows, stays in view. */
export const STAGE_LEAD = 64;

/** The event each new root of a server render receives (resources/runtime/HOOKS.md §11): the site's own script
 *  loaded once with the frame starts on it as it started on the page, since the swap replaced what it had set up. */
export const RENDER_EVENT = 'fl:render';

/** `force` (PV8, P9, docs/integrations/FORMS-PRESET-LOOK.md): the frame's Tailwind runtime compiles each forced
 *  variant for the real interaction and for an attribute, which the bridge sets on the forced node's elements.
 *  Tailwind's `group-*` variants compose these, so `group-hover/fl:` follows the forced hover too: `:is(:where(
 *  .group\/fl):is(:hover, [data-fl-force-hover]) *)`, and forcing the root that carries `group/fl` shows the
 *  component hover, as forcing a form field shows `group-focus-within/field:`. Focus inside's `has-focus-visible:`
 *  looks for a focus inside the box, so it is redefined on the box's own mark, which the bridge sets on the box. The
 *  plugin's own variants (resources/css/variants.css), which the site's CSS declares and this build never reads, are
 *  declared here with the same selector and the mark: Item focus's `group-fl-focus-visible-within/item:` follows the
 *  item the bridge forces, and Another item hovered's `fl-sibling-hover:` the items it marks, every copy of the item but
 *  the second, which stands for the one pointed at. */
export const FORCE_ATTRS: Readonly<Record<Exclude<ForceKind, RuntimeForceKind | 'mediaFocus'> | 'starting', string>> = Object.freeze({
  hover: 'data-fl-force-hover',
  focus: 'data-fl-force-focus',
  focusWithin: 'data-fl-force-focus-within',
  disabled: 'data-fl-force-disabled',
  pressed: 'data-fl-force-pressed',
  siblingHover: 'data-fl-force-sibling-hover',
  starting: 'data-fl-force-starting',
});
export const FORCE_CSS = [
  `@custom-variant hover (&:is(:hover, [${FORCE_ATTRS.hover}]));`,
  `@custom-variant focus-visible (&:is(:focus-visible, [${FORCE_ATTRS.focus}]));`,
  `@custom-variant focus-within (&:is(:focus-within, [${FORCE_ATTRS.focusWithin}]));`,
  `@custom-variant has-focus-visible (&:is(:has(:focus-visible), [${FORCE_ATTRS.focusWithin}]));`,
  `@custom-variant fl-focus-visible-within (&:is(:focus-visible, :has(:focus-visible), [${FORCE_ATTRS.focusWithin}]));`,
  `@custom-variant fl-sibling-hover (&:is(:has(> &:hover) > :not(:hover), [${FORCE_ATTRS.siblingHover}]));`,
  `@custom-variant disabled (&:is(:disabled, [${FORCE_ATTRS.disabled}]));`,
  `@custom-variant active (&:is(:active, [${FORCE_ATTRS.pressed}]));`,
  `@custom-variant starting { @starting-style { @slot; } &[${FORCE_ATTRS.starting}] { @slot; } }`,
].join('\n');

/** The mark of an element that draws a picture or a video under what it holds (FlHelper::attrs()), which Focus over an
 *  image answers: forcing it, the bridge forces the node's focus and sets the mark on its parent, a style previewed
 *  alone having none around it. */
export const MEDIA_MARK = 'data-fl-media';

/**
 * The marks the runtime sets for a runtime state (resources/runtime/HOOKS.md), which the frame sets to force it: the
 * attribute and its value (null removes it), on the node itself or on the nearest element around it that carries the
 * mark (`around`). The appearing look has no mark: FORCE_CSS shows it.
 */
export const RUNTIME_MARKS: Readonly<Record<Exclude<RuntimeForceKind, 'starting'>, { readonly attr: string; readonly value: string | null; readonly around?: string }>> = Object.freeze({
  expanded: { attr: 'aria-expanded', value: 'true' },
  inExpanded: { attr: 'aria-expanded', value: 'true', around: '[aria-expanded]' },
  closed: { attr: 'data-fl-open', value: null },
  paused: { attr: 'data-fl-paused', value: '' },
  inPaused: { attr: 'data-fl-paused', value: '', around: 'button' },
  scrolled: { attr: 'data-fl-scrolled', value: '' },
  scrollHidden: { attr: 'data-fl-scroll-hidden', value: '' },
  inScrolled: { attr: 'data-fl-scrolled', value: '', around: '[data-fl-nav]' },
  stuck: { attr: 'data-fl-stuck', value: '' },
  inStuck: { attr: 'data-fl-stuck', value: '', around: '[data-fl-sticky]' },
  ended: { attr: 'data-fl-ended', value: '' },
  inEnded: { attr: 'data-fl-ended', value: '', around: '[data-fl-countdown]' },
  current: { attr: 'aria-current', value: 'true' },
  loop: { attr: 'data-fl-video', value: 'loop' },
  backgroundVideo: { attr: 'data-fl-media', value: 'video' },
});

/**
 * The in-frame bridge (P4-CONTRACTS §4.1–§4.3): it speaks the preview protocol with the editor, reports
 * selection, hover and height, applies class patches and component swaps, and draws the editor overlay.
 * Messages are accepted only from the parent window and the CP origin, and posted only there (Q34).
 *
 * In a page drawn around the edited block (docs/specs/PAGE-TEMPLATES.md §4.4) it works on the stage alone: only the stage
 * carries the hooks, a swap replaces the stage's markup and its mirrors', the preview states and tabs apply inside it,
 * a click on another block posts `contextSelect`, and the page scrolls inside the frame, so no height is posted.
 *
 * @pre options.window's document is parsed and holds the component markup with preview hooks.
 * @post The bridge listens for parent messages and frame events, keeps a baseline of every hooked element's
 *       classes for patches, and has posted `ready` with the content height (0 in a page around a stage, which it
 *       has scrolled to the top of the view, below the site's header).
 */
export function createBridge(options: BridgeOptions): Bridge {
  const win = options.window;
  const doc = win.document;
  const stage = stageOf(doc);
  const scope: ParentNode = stage ?? doc;
  const overlay = new Overlay(doc);
  const baseline = new WeakMap<Element, Set<string>>();
  let states: ReadonlyArray<string> = [];
  let lastLayout = '';
  // The layout report reads every node's computed style, so it is taken only after something that may change
  // a display: the first refresh, a replace, a patch, the preview states or a resize.
  let layoutStale = true;
  let forced: { nodeId: string | null; kind: ForceKind } = { nodeId: null, kind: 'hover' };
  /** The marks a runtime state's force changed, each with the value it had (null: absent), restored before the next force. */
  let marked: Array<{ readonly el: Element; readonly attr: string; readonly was: string | null }> = [];
  let hoverId: string | null = null;
  let lastHeight = -1;
  let resizedAt = Number.NEGATIVE_INFINITY;
  let growthStreak = 0;
  let scheduled = false;
  let disposed = false;
  /** Whether the person moved the page around the stage; until then a resize brings the stage back into view. */
  let moved = false;

  /**
   * @pre none.
   * @post body, stamped `v: 1`, is posted to the parent with the CP origin as target origin.
   */
  function post(body: FrameMessageBody): void {
    if (!disposed) {
      options.parent.postMessage(stampFrame(body), options.origin);
    }
  }

  /**
   * @pre none.
   * @post An `error` message carries error's text.
   */
  function report(error: unknown): void {
    post({ type: 'error', message: error instanceof Error ? error.message : String(error) });
  }

  /**
   * @pre none.
   * @post Every hooked element under root has its current class tokens as its baseline (the markup the
   *       server rendered, before the runtime touches it).
   */
  function snapshot(root: ParentNode): void {
    for (const el of root.querySelectorAll(`[${NODE_ATTR}]`)) {
      baseline.set(el, new Set(tokensOf(el.getAttribute('class'))));
    }
  }

  /**
   * @pre none.
   * @post The height is measured and posted when it changed (or when force); the layout is reported when it
   *       is stale (reportLayout); the overlay is redrawn. Growth that only follows the frame's own resizes
   *       (content sized in viewport units, which grows with the frame the editor sizes to it) stops after
   *       MAX_RESIZE_GROWTH steps, until the content changes, so auto height cannot run away.
   */
  function refresh(force = false): void {
    scheduled = false;
    if (disposed) {
      return;
    }
    if (stage === null) {
      const height = contentHeight(doc);
      const resizeDriven = Date.now() - resizedAt < RESIZE_WINDOW_MS;
      if (height > lastHeight && resizeDriven && !force) {
        growthStreak++;
      } else if (height !== lastHeight || force) {
        growthStreak = 0;
      }
      const runaway = growthStreak > MAX_RESIZE_GROWTH && height > lastHeight;
      if (!runaway && (force || height !== lastHeight)) {
        lastHeight = height;
        post({ type: 'height', height });
      }
    }
    if (layoutStale) {
      layoutStale = false;
      reportLayout();
    }
    overlay.redraw();
  }

  /**
   * @pre none.
   * @post When the computed display of a node of the top-level component (its first element; a nested
   *       render's nodes are another preset's) changed since the last report, the whole map is posted as
   *       `layout` (P11: the editor offers a node's flex child controls while its parent renders as flex or
   *       grid, however the template sets it).
   */
  function reportLayout(): void {
    const displays: Record<string, string> = {};
    for (const el of topLevelNodeElements(scope)) {
      const id = el.getAttribute(NODE_ATTR);
      if (id !== null && !Object.hasOwn(displays, id)) {
        displays[id] = win.getComputedStyle(el).display;
      }
    }
    const signature = JSON.stringify(displays);
    if (signature !== lastLayout) {
      lastLayout = signature;
      post({ type: 'layout', displays });
    }
  }

  /**
   * @pre none.
   * @post refresh() runs once on the next animation frame (or task, without rAF).
   */
  function schedule(): void {
    if (scheduled || disposed) {
      return;
    }
    scheduled = true;
    const run = (): void => refresh();
    if (typeof win.requestAnimationFrame === 'function') {
      win.requestAnimationFrame(run);
    } else {
      win.setTimeout(run, 16);
    }
  }

  /**
   * @pre none.
   * @post Every element of each patched node in the top-level component, except data-fl-server ones, has
   *       class = compiled + data-fl-static, keeping the runtime's own changes (classes.ts).
   */
  function patch(nodes: Readonly<Record<string, string>>): void {
    layoutStale = true;
    for (const [nodeId, compiled] of Object.entries(nodes)) {
      for (const el of nodeElements(scope, nodeId)) {
        if (el.hasAttribute(SERVER_ATTR)) {
          continue;
        }
        const current = tokensOf(el.getAttribute('class'));
        const known = baseline.get(el) ?? new Set(current);
        const next = patchedClass(compiled, el.getAttribute(STATIC_ATTR) ?? '', current, known);
        baseline.set(el, next.known);
        const value = next.tokens.join(' ');
        if (value === '') {
          el.removeAttribute('class');
        } else if (el.getAttribute('class') !== value) {
          el.setAttribute('class', value);
        }
      }
    }
    schedule();
  }

  /**
   * @pre none.
   * @post target's children but the overlay are html's instead; carousels of the old markup are destroyed. Returns the
   *       inserted roots.
   */
  function swap(target: Element, html: string): Element[] {
    for (const child of [...target.childNodes]) {
      if (isOverlay(child)) {
        continue;
      }
      if (child.nodeType === 1) {
        (options.destroyRuntime ?? destroyCarousels)(child as Element);
      }
      child.remove();
    }
    const template = doc.createElement('template');
    template.innerHTML = html;
    const inserted = [...template.content.children];
    snapshot(template.content);
    target.insertBefore(template.content, overlay.host.parentNode === target ? overlay.host : null);
    return inserted;
  }

  /**
   * @pre none.
   * @post The body (the stage, in a page around one) holds html instead of the previous component markup (the overlay
   *       stays), and each mirror named in mirrors its html; scroll is kept; the new markup has its baseline, the pinned
   *       states and forced hover reapplied, and the runtime started on each new root (carousels included; a runtime
   *       failure is reported as `error` and the swap still completes), every tab group showing the tab its predecessor
   *       showed, then each new root dispatched RENDER_EVENT, bubbling, for the site's own script (a browser sends a
   *       listener's error to the frame's console; where the environment rethrows it, it is reported the same way);
   *       carousels of the old markup are destroyed.
   */
  function replace(html: string, mirrors: ReadonlyArray<MirrorMarkup> = []): void {
    const x = win.scrollX;
    const y = win.scrollY;
    const tabs = shownTabs(scope);
    const inserted = swap(stage ?? doc.body, html);
    for (const mirror of stage === null ? [] : mirrors) {
      const target = doc.querySelector(`[${MIRROR_ATTR}="${CSS.escape(mirror.slot)}"]`);
      if (target !== null) {
        inserted.push(...swap(target, mirror.html));
      }
    }
    applyPreviewStates(doc, states, scope);
    applyForce();
    for (const root of inserted) {
      try {
        options.runtime?.(root);
      } catch (error) {
        report(error);
      }
    }
    restoreTabs(scope, tabs);
    for (const root of inserted) {
      try {
        root.dispatchEvent(new CustomEvent(RENDER_EVENT, { bubbles: true }));
      } catch (error) {
        report(error);
      }
    }
    win.scrollTo(x, y);
    observeRoots();
    layoutStale = true;
    refresh(true);
  }

  /**
   * @pre none.
   * @post Exactly the elements of the forced node (top-level) carry the attribute of the forced kind (Focus over an
   *       image: the focus's, their parents MEDIA_MARK), no element carries another kind's, a mark set for an earlier
   *       force is given back, and the variant rules are in the document head once a node is forced.
   */
  function applyForce(): void {
    for (const attr of Object.values(FORCE_ATTRS)) {
      for (const el of doc.querySelectorAll(`[${attr}]`)) {
        el.removeAttribute(attr);
      }
    }
    for (const { el, attr, was } of marked.reverse()) {
      if (was === null) {
        el.removeAttribute(attr);
      } else {
        el.setAttribute(attr, was);
      }
    }
    marked = [];
    if (forced.nodeId === null) {
      return;
    }
    if (doc.querySelector('style[data-fl-force-style]') === null) {
      const style = doc.createElement('style');
      style.setAttribute('type', 'text/tailwindcss');
      style.setAttribute('data-fl-force-style', '');
      style.textContent = FORCE_CSS;
      doc.head.append(style);
    }
    const kind = forced.kind;
    const mark = kind in RUNTIME_MARKS ? RUNTIME_MARKS[kind as Exclude<RuntimeForceKind, 'starting'>] : null;
    // The second copy of an item stands for the one pointed at, so the first, which the selection outlines, shows the look.
    const pointed = kind === 'siblingHover' ? (nodeElements(scope, forced.nodeId)[1] ?? null) : null;
    for (const el of nodeElements(scope, forced.nodeId)) {
      if (el === pointed) {
        continue;
      }
      if (kind === 'mediaFocus') {
        el.setAttribute(FORCE_ATTRS.focus, '');
        const around = el.parentElement;
        if (around !== null) {
          marked.push({ el: around, attr: MEDIA_MARK, was: around.getAttribute(MEDIA_MARK) });
          around.setAttribute(MEDIA_MARK, '');
        }
        continue;
      }
      if (mark === null) {
        el.setAttribute(FORCE_ATTRS[kind as keyof typeof FORCE_ATTRS], '');
        continue;
      }
      const target = mark.around === undefined ? el : el.parentElement?.closest(mark.around) ?? null;
      if (target !== null) {
        marked.push({ el: target, attr: mark.attr, was: target.getAttribute(mark.attr) });
        if (mark.value === null) {
          target.removeAttribute(mark.attr);
        } else {
          target.setAttribute(mark.attr, mark.value);
        }
      }
    }
  }

  /**
   * @pre message passed parseParentMessage.
   * @post The message's effect is applied (P4-CONTRACTS §4.3); a failure is reported as `error`.
   */
  function handle(message: ParentMessage): void {
    try {
      switch (message.type) {
        case 'replace':
          replace(message.html, message.mirrors);
          break;
        case 'patch':
          growthStreak = 0;
          patch(message.nodes);
          break;
        case 'outline':
          if (message.mode === 'select' && message.nodeId !== null) {
            revealNode(scope, message.nodeId);
          }
          overlay.setOutline(message.mode, message.nodeId);
          break;
        case 'annotations':
          overlay.setAnnotations(message.on);
          break;
        case 'spacing':
          overlay.setSpacing(message.nodeId);
          break;
        case 'replay':
          replayMotion(doc, message.nodeId);
          break;
        case 'states':
          growthStreak = 0;
          states = [...message.states];
          applyPreviewStates(doc, states, scope);
          layoutStale = true;
          schedule();
          break;
        case 'force':
          forced = { nodeId: message.nodeId, kind: message.kind };
          applyForce();
          break;
      }
    } catch (error) {
      report(error);
    }
  }

  const onMessage = (event: MessageEvent): void => {
    if (event.source !== (options.parent as unknown) || event.origin !== options.origin) {
      return;
    }
    const message = parseParentMessage(event.data);
    if (message !== null) {
      handle(message);
    }
  };

  const onClick = (event: MouseEvent): void => {
    const el = hookedAncestor(pickedAt(event.target, event.clientX, event.clientY, doc));
    const link = elementOf(event.target)?.closest('a[href]') ?? null;
    if (link !== null) {
      event.preventDefault();
    }
    const block = stage === null ? null : blockOf(event.target);
    if (block !== null) {
      post({ type: 'contextSelect', ...block });
      return;
    }
    if (el === null) {
      return;
    }
    const scope = scopeOf(el);
    post({ type: 'select', nodeId: el.getAttribute(NODE_ATTR) ?? '', component: scope.component, presetUid: scope.presetUid });
  };

  const onSubmit = (event: Event): void => {
    event.preventDefault();
  };

  const onOver = (event: MouseEvent): void => {
    const el = topLevelHookedAncestor(pickedAt(event.target, event.clientX, event.clientY, doc));
    const id = el === null ? null : el.getAttribute(NODE_ATTR);
    if (id !== hoverId) {
      hoverId = id;
      post({ type: 'hover', nodeId: id });
    }
  };

  // Over a card's link as a whole the pointer stays on one element as it moves from the card's picture to its title, so
  // no mouseover fires: a move there picks again, at most once a frame, from the frame's last move; onOver() posts only
  // when the picked node changes.
  let cardMove: MouseEvent | null = null;
  const pickCardMove = (): void => {
    const event = cardMove;
    cardMove = null;
    if (event !== null && !disposed) {
      onOver(event);
    }
  };
  const onCardMove = (event: MouseEvent): void => {
    if ((elementOf(event.target)?.closest(`[${CARD_LINK_ATTR}]`) ?? null) === null) {
      return;
    }
    const pending = cardMove !== null;
    cardMove = event;
    if (pending) {
      return;
    }
    if (typeof win.requestAnimationFrame === 'function') {
      win.requestAnimationFrame(pickCardMove);
    } else {
      win.setTimeout(pickCardMove, 16);
    }
  };

  const onLeave = (event: MouseEvent): void => {
    if (event.relatedTarget === null && hoverId !== null) {
      hoverId = null;
      post({ type: 'hover', nodeId: null });
    }
  };

  const onChange = (): void => schedule();

  const onResize = (): void => {
    resizedAt = Date.now();
    layoutStale = true;
    if (stage !== null && !moved) {
      scrollToStage(win, stage);
    }
    schedule();
  };

  const onMove = (): void => {
    moved = true;
  };

  const globals = win as Window & typeof globalThis;
  const resizeObserver = typeof globals.ResizeObserver === 'function' ? new globals.ResizeObserver(onChange) : null;
  const mutationObserver = typeof globals.MutationObserver === 'function' ? new globals.MutationObserver(onChange) : null;

  /**
   * @pre none.
   * @post The resize observer watches every component element directly under the body (the stage).
   */
  function observeRoots(): void {
    if (resizeObserver === null) {
      return;
    }
    resizeObserver.disconnect();
    for (const child of (stage ?? doc.body).children) {
      if (!isOverlay(child)) {
        resizeObserver.observe(child);
      }
    }
  }

  win.addEventListener('message', onMessage);
  doc.addEventListener('click', onClick, true);
  doc.addEventListener('submit', onSubmit, true);
  doc.addEventListener('mouseover', onOver);
  doc.addEventListener('mousemove', onCardMove, { passive: true });
  doc.addEventListener('mouseout', onLeave);
  doc.addEventListener('load', onChange, true);
  doc.addEventListener('transitionend', onChange, true);
  win.addEventListener('resize', onResize);
  if (stage !== null) {
    for (const type of ['wheel', 'touchstart', 'keydown', 'pointerdown']) {
      doc.addEventListener(type, onMove, { capture: true, passive: true });
    }
  }
  // At capture on the document: the page's scroll and any element's (a tall popup's layer, docs/specs/POPUPS.md), which does
  // not bubble.
  doc.addEventListener('scroll', onChange, { capture: true, passive: true });
  mutationObserver?.observe(stage ?? doc.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'hidden'] });
  observeRoots();
  void doc.fonts?.ready.then(onChange, () => undefined);

  snapshot(doc);
  overlay.attach();
  lastHeight = stage === null ? contentHeight(doc) : 0;
  if (stage !== null) {
    scrollToStage(win, stage);
  }
  post({ type: 'ready', height: lastHeight });

  return {
    handle,
    refresh: () => {
      layoutStale = true;
      refresh();
    },
    dispose: () => {
      win.removeEventListener('message', onMessage);
      doc.removeEventListener('click', onClick, true);
      doc.removeEventListener('submit', onSubmit, true);
      doc.removeEventListener('mouseover', onOver);
      doc.removeEventListener('mousemove', onCardMove);
      doc.removeEventListener('mouseout', onLeave);
      doc.removeEventListener('load', onChange, true);
      doc.removeEventListener('transitionend', onChange, true);
      win.removeEventListener('resize', onResize);
      for (const type of ['wheel', 'touchstart', 'keydown', 'pointerdown']) {
        doc.removeEventListener(type, onMove, { capture: true });
      }
      doc.removeEventListener('scroll', onChange, { capture: true });
      resizeObserver?.disconnect();
      mutationObserver?.disconnect();
      overlay.dispose();
      disposed = true;
    },
  };
}

/**
 * @pre stage is in win's document.
 * @post The page is scrolled so the stage's first element sits STAGE_LEAD below the site's header (the nav runtime's
 *       --fl-header-offset, or the page's scroll padding, as a followed anchor lands), or as near as the page allows.
 */
function scrollToStage(win: Window, stage: Element): void {
  const first = stage.firstElementChild;
  if (first === null) {
    return;
  }
  const root = win.getComputedStyle(win.document.documentElement);
  const header = Math.max(Number.parseFloat(root.getPropertyValue('scroll-padding-top')) || 0, Number.parseFloat(root.getPropertyValue('--fl-header-offset')) || 0);
  win.scrollTo(0, Math.max(0, first.getBoundingClientRect().top + win.scrollY - header - STAGE_LEAD));
}
