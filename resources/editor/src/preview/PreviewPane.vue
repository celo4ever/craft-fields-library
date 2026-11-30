<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import PreviewSource from './PreviewSource.vue';
import PreviewToolbar from './PreviewToolbar.vue';
import { type Point, clampPan, homePan, wheelPan, zoomPan } from './camera';
import { openPreviewWindow, previewFormFields } from './newWindow';
import { usePreviewSync } from './usePreviewSync';
import { CANVAS_PADDING, fitScale, frameHeight, percentOf, scaleOf, stageSize, steppedZoom, wheelZoomDelta, zoomAccumulator } from './viewport';
import { isTextInput } from '../commands';
import { FrameChannel } from '../protocol/FrameChannel';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { useViewStore } from '../store/view';
import type { PreviewNote } from '../types/api';

/**
 * The preview pane (P4-CONTRACTS §4, §6.3): the toolbar, the canvas with the frame at the active
 * breakpoint's width scaled to fit (Q15, Q17), and the source view. The frame loads the saved preset once
 * (E61) and is then updated without reloading by usePreviewSync (instant class patches plus a debounced
 * server render, §4.4). Zoom, pan and viewport are view state only (Q15b). Problems show here, never in
 * the frame (Q29). A style preset (category 'styles') is a specimen (P7): the frame page is transparent
 * and centres the element, and the canvas shows through it as a dotted surface, light or dark, so nothing
 * around the element reads as part of it.
 *
 * The canvas moves like Figma's (P7, camera.ts): the stage sits at a pan offset on a free surface.
 * - Drag: the background, or anywhere (the frame too) while Space is held, with the hand tool, or with the
 *   middle button.
 * - Wheel or two-finger scroll: moves it (Shift: sideways); with Ctrl or Cmd, or a pinch, zooms towards the
 *   pointer.
 * - Home: the stage centred at the top. A double click on the background, Ctrl/Cmd+0, Shift+1 and a
 *   breakpoint change go back to it; until the canvas is moved, it follows size changes.
 * - Keys (Space, H, V, the zoom keys) act over the canvas only while the focus is on no control: the page,
 *   the canvas or the frame. A focused control keeps its own keys.
 */
const boot = useBootStore();
const editor = useEditorStore();
const view = useViewStore();

const iframe = ref<HTMLIFrameElement | null>(null);
const canvas = ref<HTMLElement | null>(null);
const frameKey = ref(0);
const channel = new FrameChannel({
  host: window,
  target: () => iframe.value?.contentWindow ?? null,
  origin: window.location.origin,
});
const sync = usePreviewSync({ channel });

const canvasSize = reactive({ width: 0, height: 0 });
const viewportSize = reactive({ width: 0, height: 0 });
const pan = reactive<{ x: number; y: number }>({ x: CANVAS_PADDING, y: CANVAS_PADDING });
let followHome = true;
let zoomAnchor: Point | null = null;
const fit = computed(() => fitScale(view.previewWidth, canvasSize.width));
const scale = computed(() => scaleOf(view.zoom, fit.value));
const percent = computed(() => percentOf(scale.value));
const fitPercent = computed(() => percentOf(fit.value));
const height = computed(() => frameHeight(sync.contentHeight.value, canvasSize.height, scale.value));
const stage = computed(() => stageSize(view.previewWidth, height.value, scale.value));
const frameTitle = computed(() => `Preview of ${editor.meta?.name ?? boot.manifest.name}`);
const specimen = computed(() => boot.manifest.category === 'styles');

const foreignLink = computed<{ label: string; href: string } | null>(() => {
  const foreign = sync.foreign.value;
  if (foreign === null || foreign.presetUid === '') {
    return null;
  }
  const ref = Object.values(boot.manifest.refs).find((candidate) => candidate.component === foreign.component);
  return {
    label: ref?.label ?? foreign.component,
    href: boot.presetUrl(foreign.component, foreign.presetUid),
  };
});

// In a page drawn around the preset (docs/specs/PAGE-TEMPLATES.md §4.4): what the page is, the way back to the preset alone,
// and the other block last clicked, opened in the same page at its own slot.
const contextBar = computed<{ label: string; alone: string } | null>(() => {
  const context = boot.context;
  const uid = editor.preset?.uid ?? null;
  return context === null || uid === null ? null : { label: `${context.kind === 'template' ? 'Template' : 'Page'}: ${context.label}`, alone: boot.presetUrl(boot.component, uid) };
});
const elsewhereLink = computed<string | null>(() => {
  const block = sync.elsewhere.value;
  const context = boot.context;
  return block === null || context === null || block.presetUid === '' ? null : boot.contextUrl(block.component, block.presetUid, context.value, block.slot);
});

/**
 * @pre none.
 * @post Returns a render note as text.
 */
function noteText(note: PreviewNote): string {
  return typeof note === 'string' ? note : note.message;
}

let resizeObserver: ResizeObserver | null = null;

/**
 * @pre the canvas is mounted.
 * @post canvasSize holds the canvas inner size, padding excluded, and viewportSize its whole size.
 */
function measureCanvas(): void {
  const el = canvas.value;
  if (el !== null) {
    canvasSize.width = Math.max(0, el.clientWidth - 2 * CANVAS_PADDING);
    canvasSize.height = Math.max(0, el.clientHeight - 2 * CANVAS_PADDING);
    viewportSize.width = el.clientWidth;
    viewportSize.height = el.clientHeight;
  }
}

/**
 * @pre none.
 * @post The stage is at offset next, clamped so part of it always stays in view.
 */
function setPan(next: Point): void {
  const clamped = clampPan(next, stage.value, viewportSize);
  pan.x = clamped.x;
  pan.y = clamped.y;
}

/**
 * @pre none.
 * @post The stage is at the home view, which it follows until the canvas is moved.
 */
function goHome(): void {
  followHome = true;
  const home = homePan(stage.value, viewportSize, CANVAS_PADDING);
  pan.x = home.x;
  pan.y = home.y;
}

/**
 * @pre none.
 * @post The stage moved by delta; it no longer follows the home view.
 */
function moveBy(delta: Point): void {
  followHome = false;
  setPan({ x: pan.x + delta.x, y: pan.y + delta.y });
}

/**
 * @pre event comes from the parent document.
 * @post Returns the canvas point of the pointer.
 */
function canvasPoint(event: MouseEvent): Point {
  const rect = canvas.value?.getBoundingClientRect();
  return { x: event.clientX - (rect?.left ?? 0), y: event.clientY - (rect?.top ?? 0) };
}

/**
 * @pre event comes from the frame document.
 * @post Returns the canvas point of the pointer: the frame's rendered position in the canvas plus the
 *       frame point at the current scale.
 */
function framePoint(event: MouseEvent): Point {
  const frame = iframe.value?.getBoundingClientRect();
  const rect = canvas.value?.getBoundingClientRect();
  const left = (frame?.left ?? 0) - (rect?.left ?? 0);
  const top = (frame?.top ?? 0) - (rect?.top ?? 0);
  return { x: left + event.clientX * scale.value, y: top + event.clientY * scale.value };
}

const accumulate = zoomAccumulator();
let gestureStart = 100;

/**
 * @pre event is a wheel event at canvas point at.
 * @post Page scroll and page zoom are prevented. With Ctrl or Cmd held (a pinch on a trackpad also sets
 *       ctrlKey) the view zoom moves by the wheel delta towards at (E65); otherwise the stage moves with the
 *       wheel (wheelPan).
 */
function wheelAt(event: WheelEvent, at: Point): void {
  event.preventDefault();
  if (event.ctrlKey || event.metaKey) {
    const delta = accumulate(wheelZoomDelta(event.deltaY, event.deltaMode));
    if (delta !== 0) {
      zoomAnchor = Number.isFinite(at.x) && Number.isFinite(at.y) ? at : null;
      view.zoomBy(delta, fitPercent.value);
    }
    return;
  }
  moveBy(wheelPan(event.deltaX, event.deltaY, event.deltaMode, event.shiftKey, viewportSize));
}

/**
 * @pre event is a wheel event on the canvas.
 * @post As wheelAt() at the pointer.
 */
function onWheel(event: WheelEvent): void {
  wheelAt(event, canvasPoint(event));
}

/**
 * @pre event is a wheel event inside the frame.
 * @post As wheelAt() at the pointer.
 */
function onFrameWheel(event: WheelEvent): void {
  wheelAt(event, framePoint(event));
}

/**
 * @pre event is a Safari gesture event.
 * @post A pinch starts (gesturestart) or scales (gesturechange) the zoom from the percentage at its start.
 */
function onGesture(event: Event): void {
  event.preventDefault();
  const gestureScale = (event as Event & { scale?: number }).scale ?? 1;
  if (event.type === 'gesturestart') {
    gestureStart = percent.value;
  } else {
    view.setZoom(Math.round(gestureStart * gestureScale));
  }
}

/**
 * @pre the caller checked that the canvas takes the key (canvasHasFocus() for the editor document; the
 *      frame's own document always does).
 * @post Ctrl/Cmd with +, - or 0 zooms in, out or back to fit (and home) instead of the browser; Shift+1 goes
 *       back to fit and home; H and V turn the hand tool on and off, as in Figma. Nothing happens in a text
 *       field.
 */
function onCanvasKey(event: KeyboardEvent): void {
  if (isTextInput(event.target)) {
    return;
  }
  if (event.ctrlKey || event.metaKey) {
    if (event.key === '+' || event.key === '=') {
      view.setZoom(steppedZoom(percent.value, 1));
    } else if (event.key === '-') {
      view.setZoom(steppedZoom(percent.value, -1));
    } else if (event.key === '0') {
      view.setZoom('fit');
      goHome();
    } else {
      return;
    }
  } else if (event.shiftKey && event.code === 'Digit1') {
    view.setZoom('fit');
    goHome();
  } else if (!event.shiftKey && !event.altKey && (event.key === 'h' || event.key === 'H')) {
    view.setHand(true);
  } else if (!event.shiftKey && !event.altKey && (event.key === 'v' || event.key === 'V')) {
    view.setHand(false);
  } else {
    return;
  }
  event.preventDefault();
}

const spaceHeld = ref(false);
let pointerOverCanvas = false;

/**
 * @pre none.
 * @post Returns true when the editor document's focus is on no control: on the body, or on the canvas or
 *       inside it (the frame). Only then does the canvas take its keys, so a focused button, select, link or
 *       tab keeps Space, H, V and the zoom keys.
 */
function canvasHasFocus(): boolean {
  const active = document.activeElement;
  return active === null || active === document.body || active === document.documentElement || (canvas.value?.contains(active) ?? false);
}

/**
 * @pre event is a keydown or keyup of the editor or the frame document; fromFrame tells which.
 * @post Space held inside the frame, or in the editor document while the canvas has the focus (canvasHasFocus)
 *       and the pointer is over it or the key comes from it, outside a text field, turns the hand on until it is
 *       released; the key's own action (a page scroll) is prevented meanwhile.
 */
function onSpace(event: KeyboardEvent, fromFrame: boolean): void {
  if (event.code !== 'Space' || isTextInput(event.target)) {
    return;
  }
  if (event.type === 'keyup') {
    if (spaceHeld.value) {
      spaceHeld.value = false;
      event.preventDefault();
    }
    return;
  }
  if (fromFrame || spaceHeld.value || (canvasHasFocus() && (pointerOverCanvas || inCanvas(event.target)))) {
    spaceHeld.value = true;
    event.preventDefault();
  }
}

/**
 * @pre none.
 * @post Returns true when target is the canvas or inside it.
 */
function inCanvas(target: EventTarget | null): boolean {
  return canvas.value !== null && target instanceof Node && canvas.value.contains(target);
}

/**
 * @pre event is a keydown or keyup of the editor document (capture phase).
 * @post As onSpace(); a keydown while the canvas has the focus (canvasHasFocus) and the pointer is over it, or
 *       the key comes from it, also takes the canvas keys (onCanvasKey), as in Figma.
 */
function onDocumentKey(event: KeyboardEvent): void {
  onSpace(event, false);
  if (event.type === 'keydown' && !event.defaultPrevented && canvasHasFocus() && (pointerOverCanvas || inCanvas(event.target))) {
    onCanvasKey(event);
  }
}

/**
 * @pre event is a pointerover of the editor document.
 * @post pointerOverCanvas says whether the pointer is over the canvas.
 */
function onDocumentPointerOver(event: PointerEvent): void {
  pointerOverCanvas = canvas.value !== null && event.target instanceof Node && canvas.value.contains(event.target);
}

/**
 * @pre none.
 * @post The hand is off when the editor window loses focus with Space held.
 */
function onWindowBlur(): void {
  spaceHeld.value = false;
}

const handActive = computed(() => view.hand || spaceHeld.value);

let detachFrame: (() => void) | null = null;

/**
 * @pre the bridge reported ready (the frame is same-origin).
 * @post Inside the frame the wheel, a pinch, Space, the canvas keys and a middle-button drag act as on the
 *       canvas; when the frame document goes away (pagehide) the sync knows its bridge is gone.
 */
function attachFrame(): void {
  detachFrame?.();
  detachFrame = null;
  let win: Window | null = null;
  try {
    win = iframe.value?.contentWindow ?? null;
    if (win === null || win.document === null) {
      return;
    }
  } catch {
    return;
  }
  const frameWindow = win;
  const onPageHide = (): void => sync.frameReset();
  const onFrameKey = (event: KeyboardEvent): void => {
    onSpace(event, true);
    if (event.type === 'keydown' && !event.defaultPrevented) {
      onCanvasKey(event);
    }
  };
  const onFrameOver = (): void => {
    pointerOverCanvas = true;
  };
  const onFrameDown = (event: PointerEvent): void => {
    // A press in the frame leaves the editor's focus on the canvas that holds it, as onPointerDown does.
    if (canvas.value !== null && !canvas.value.contains(document.activeElement)) {
      canvas.value.focus({ preventScroll: true });
    }
    if (event.button === 1) {
      event.preventDefault();
      startPan(framePoint(event), event.pointerId, null);
    }
  };
  // A drag that starts in the frame keeps sending its moves there until the button is released.
  const onFrameMove = (event: PointerEvent): void => dragTo(framePoint(event));
  const onFrameUp = (): void => endDrag();
  frameWindow.addEventListener('wheel', onFrameWheel, { passive: false });
  frameWindow.addEventListener('gesturestart', onGesture);
  frameWindow.addEventListener('gesturechange', onGesture);
  frameWindow.addEventListener('pagehide', onPageHide);
  frameWindow.addEventListener('keydown', onFrameKey);
  frameWindow.addEventListener('keyup', onFrameKey);
  frameWindow.addEventListener('pointerover', onFrameOver);
  frameWindow.addEventListener('pointerdown', onFrameDown, true);
  frameWindow.addEventListener('pointermove', onFrameMove, true);
  frameWindow.addEventListener('pointerup', onFrameUp, true);
  detachFrame = () => {
    frameWindow.removeEventListener('wheel', onFrameWheel);
    frameWindow.removeEventListener('gesturestart', onGesture);
    frameWindow.removeEventListener('gesturechange', onGesture);
    frameWindow.removeEventListener('pagehide', onPageHide);
    frameWindow.removeEventListener('keydown', onFrameKey);
    frameWindow.removeEventListener('keyup', onFrameKey);
    frameWindow.removeEventListener('pointerover', onFrameOver);
    frameWindow.removeEventListener('pointerdown', onFrameDown, true);
    frameWindow.removeEventListener('pointermove', onFrameMove, true);
    frameWindow.removeEventListener('pointerup', onFrameUp, true);
  };
}

watch(
  () => sync.ready.value,
  (ready) => {
    if (ready) {
      attachFrame();
    }
  },
);

/**
 * @pre none.
 * @post The frame element is rebuilt and loads the preview again; its problems are cleared.
 */
function reloadFrame(): void {
  detachFrame?.();
  detachFrame = null;
  sync.frameReset();
  frameKey.value++;
}

/**
 * @pre event is a pageshow of the editor window.
 * @post A page restored from the back-forward cache reloads its frame: the frame's bridge said ready before the
 *       page was hidden, and says so only once.
 */
function onPageShow(event: PageTransitionEvent): void {
  if (event.persisted) {
    reloadFrame();
  }
}

/**
 * @pre none.
 * @post Frame problems reload the frame; a render problem renders again; every problem is cleared first.
 */
function retry(): void {
  const frameFailed = sync.problems.value.some((problem) => problem.source !== 'render');
  sync.dismissProblems();
  if (frameFailed) {
    reloadFrame();
  } else {
    void sync.renderNow();
  }
}

/**
 * @pre none.
 * @post The working preview opens in a new window at native scale (E74).
 */
function openWindow(): void {
  const request = sync.request();
  if (request === null) {
    return;
  }
  openPreviewWindow(document, boot.urls.preview, previewFormFields(request, { name: boot.data?.csrfTokenName ?? '', value: boot.data?.csrfToken ?? '' }));
}

let drag: { from: Point; start: Point; pointer: number } | null = null;
const panning = ref(false);

/**
 * @pre none.
 * @post Returns true when target is the canvas background (not the frame or a control).
 */
function onBackground(target: EventTarget | null): boolean {
  return target instanceof HTMLElement && target === canvas.value;
}

/**
 * @pre at is the canvas point of the press; capture is the element to capture the pointer on, or null.
 * @post A drag pan starts from at: the shield covers the frame until it ends.
 */
function startPan(at: Point, pointer: number, capture: Element | null): void {
  drag = { from: at, start: { x: pan.x, y: pan.y }, pointer };
  panning.value = true;
  try {
    capture?.setPointerCapture?.(pointer);
  } catch {
    // A pointer that is no longer active cannot be captured; the drag still follows the moves.
  }
}

/**
 * @pre none.
 * @post Any press takes the focus to the canvas, as a click on a design tool's canvas does, so its keys work
 *       after a control was used (canvasHasFocus); a press starts a drag pan (E66, P7): the primary button
 *       on the background, or anywhere while the hand is active (Space held or the hand tool), and the
 *       middle button anywhere.
 */
function onPointerDown(event: PointerEvent): void {
  const el = canvas.value;
  if (el === null) {
    return;
  }
  if (!el.contains(document.activeElement)) {
    el.focus({ preventScroll: true });
  }
  const primary = event.button === 0 && (handActive.value || onBackground(event.target));
  if (!primary && event.button !== 1) {
    return;
  }
  startPan(canvasPoint(event), event.pointerId, el);
  event.preventDefault();
}

/**
 * @pre at is the canvas point of the pointer.
 * @post While dragging, the stage follows the pointer: it moves by the pointer's travel since the press.
 *       The travel is measured from the pan at the press, so a frame that moves under the pointer does not
 *       feed back into it.
 */
function dragTo(at: Point): void {
  if (drag === null) {
    return;
  }
  followHome = false;
  setPan({ x: drag.start.x + at.x - drag.from.x, y: drag.start.y + at.y - drag.from.y });
}

/**
 * @pre none.
 * @post As dragTo() at the pointer.
 */
function onPointerMove(event: PointerEvent): void {
  dragTo(canvasPoint(event));
}

/**
 * @pre none.
 * @post The drag ends.
 */
function endDrag(): void {
  if (drag !== null) {
    try {
      canvas.value?.releasePointerCapture?.(drag.pointer);
    } catch {
      // The capture may already be gone with the pointer.
    }
  }
  drag = null;
  panning.value = false;
}

/**
 * @pre none.
 * @post As endDrag().
 */
function onPointerUp(): void {
  endDrag();
}

/**
 * @pre none.
 * @post A double click on the background goes back to the home view.
 */
function onDoubleClick(event: MouseEvent): void {
  if (onBackground(event.target)) {
    goHome();
  }
}

watch(
  () => view.previewWidth,
  () => goHome(),
);

watch(
  () => view.zoom,
  (zoom) => {
    if (zoom === 'fit' && zoomAnchor === null) {
      followHome = true;
    }
  },
);

watch(scale, (to, from) => {
  if (followHome) {
    goHome();
  } else if (from > 0) {
    setPan(zoomPan(pan, zoomAnchor ?? { x: viewportSize.width / 2, y: viewportSize.height / 2 }, from, to));
  }
  zoomAnchor = null;
});

watch(
  () => [stage.value.width, stage.value.height, viewportSize.width, viewportSize.height],
  () => {
    if (followHome) {
      goHome();
    } else {
      setPan(pan);
    }
  },
);

onMounted(() => {
  const el = canvas.value;
  if (el === null) {
    return;
  }
  measureCanvas();
  if (typeof ResizeObserver === 'function') {
    resizeObserver = new ResizeObserver(() => measureCanvas());
    resizeObserver.observe(el);
  }
  el.addEventListener('wheel', onWheel, { passive: false });
  el.addEventListener('gesturestart', onGesture);
  el.addEventListener('gesturechange', onGesture);
  document.addEventListener('keydown', onDocumentKey, true);
  document.addEventListener('keyup', onDocumentKey, true);
  document.addEventListener('pointerover', onDocumentPointerOver, true);
  window.addEventListener('blur', onWindowBlur);
  window.addEventListener('pageshow', onPageShow);
  goHome();
});

onBeforeUnmount(() => {
  resizeObserver?.disconnect();
  detachFrame?.();
  const el = canvas.value;
  el?.removeEventListener('wheel', onWheel);
  el?.removeEventListener('gesturestart', onGesture);
  el?.removeEventListener('gesturechange', onGesture);
  document.removeEventListener('keydown', onDocumentKey, true);
  document.removeEventListener('keyup', onDocumentKey, true);
  document.removeEventListener('pointerover', onDocumentPointerOver, true);
  window.removeEventListener('blur', onWindowBlur);
  window.removeEventListener('pageshow', onPageShow);
  channel.dispose();
});
</script>

<template>
  <div class="fl-pv" data-fl-preview>
    <PreviewToolbar :fit-percent="fitPercent" :percent="percent" :pending="sync.pending.value" :specimen="specimen" @open-window="openWindow" />

    <div v-if="sync.problems.value.length > 0" class="fl-pv__problems" role="alert">
      <p v-for="problem in sync.problems.value" :key="problem.source" class="fl-pv__problem" :data-problem="problem.source">
        <strong>{{ problem.source === 'render' ? 'The preview could not be updated.' : 'The preview stopped.' }}</strong>
        {{ problem.message }}
      </p>
      <div class="fl-pv__problem-actions">
        <button type="button" class="fl-pv__link-btn" data-action="retry" @click="retry">Retry</button>
        <button type="button" class="fl-pv__link-btn" data-action="dismiss" @click="sync.dismissProblems()">Dismiss</button>
      </div>
    </div>

    <div v-if="contextBar !== null" class="fl-pv__context" data-fl-context>
      <span><strong>In context</strong> · {{ contextBar.label }}</span>
      <a :href="contextBar.alone" data-action="exit-context">Show the preset alone</a>
    </div>

    <div v-if="sync.elsewhere.value !== null" class="fl-pv__notice" role="status" data-fl-elsewhere>
      <span>{{ sync.elsewhere.value.label }} is another preset.</span>
      <a v-if="elsewhereLink !== null" :href="elsewhereLink" data-action="edit-elsewhere">Edit it here</a>
      <button type="button" class="fl-pv__link-btn" aria-label="Dismiss" @click="sync.elsewhere.value = null">×</button>
    </div>

    <div v-if="sync.foreign.value !== null" class="fl-pv__notice" role="status" data-fl-foreign>
      <span>This element belongs to the {{ foreignLink?.label ?? sync.foreign.value.component }} preset.</span>
      <a v-if="foreignLink !== null" :href="foreignLink.href" target="_blank" rel="noopener">Edit it in its own editor</a>
      <button type="button" class="fl-pv__link-btn" aria-label="Dismiss" @click="sync.foreign.value = null">×</button>
    </div>

    <details v-if="sync.notes.value.length > 0" class="fl-pv__notes">
      <summary>Render notes ({{ sync.notes.value.length }})</summary>
      <ul>
        <li v-for="(note, index) in sync.notes.value" :key="index">{{ noteText(note) }}</li>
      </ul>
    </details>

    <div
      v-show="!view.sourceView"
      ref="canvas"
      class="fl-pv__canvas"
      :class="{ 'is-panning': panning, 'is-hand': handActive, 'is-specimen': specimen, 'is-dark': specimen && view.canvasTone === 'dark' }"
      :data-fl-specimen="specimen ? view.canvasTone : undefined"
      tabindex="0"
      aria-label="Preview canvas"
      data-fl-canvas
      @pointerdown="onPointerDown"
      @pointermove="onPointerMove"
      @pointerup="onPointerUp"
      @pointercancel="onPointerUp"
      @dblclick="onDoubleClick"
    >
      <div
        class="fl-pv__stage"
        :class="{ 'is-specimen': specimen }"
        :style="{ width: `${stage.width}px`, height: `${stage.height}px`, transform: `translate(${pan.x}px, ${pan.y}px)` }"
        data-fl-stage
      >
        <iframe
          v-if="sync.initialSrc !== null"
          :key="frameKey"
          ref="iframe"
          class="fl-pv__frame"
          :class="{ 'is-ready': sync.ready.value }"
          :src="sync.initialSrc"
          :title="frameTitle"
          :style="{ width: `${view.previewWidth}px`, height: `${height}px`, transform: `scale(${scale})` }"
          data-fl-frame
          @load="sync.frameLoaded()"
        />
        <p v-if="!sync.ready.value && sync.problems.value.length === 0" class="fl-pv__loading">Loading preview…</p>
        <div v-if="panning || handActive" class="fl-pv__shield" data-fl-shield />
      </div>
    </div>

    <PreviewSource v-if="view.sourceView" :html="sync.html.value" :pending="sync.pending.value" />
  </div>
</template>

<style scoped>
.fl-pv {
  display: flex;
  flex-direction: column;
  height: 100%;
  min-height: 0;
}

.fl-pv__problems,
.fl-pv__notice {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.25rem 0.75rem;
  padding: 0.5rem 0.75rem;
  border-bottom: 1px solid var(--fl-ed-border);
}

.fl-pv__problems {
  background: var(--fl-ed-error-bg);
  color: var(--fl-ed-error);
}

.fl-pv__problem {
  flex: 1 1 100%;
  margin: 0;
}

.fl-pv__problem-actions {
  display: flex;
  gap: 0.75rem;
}

.fl-pv__notice {
  background: var(--fl-ed-notice-bg);
  color: var(--fl-ed-notice);
}

.fl-pv__context {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.25rem 0.75rem;
  padding: 0.375rem 0.75rem;
  border-bottom: 1px solid var(--fl-ed-border);
  background: var(--fl-ed-bg-muted);
  color: var(--fl-ed-fg);
  font-size: 0.8125rem;
}

.fl-pv__context a {
  color: var(--fl-ed-accent-fg);
}

.fl-pv__notice a {
  color: inherit;
  font-weight: 600;
}

.fl-pv__link-btn {
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  font-weight: 600;
  text-decoration: underline;
  cursor: pointer;
}

.fl-pv__notes {
  padding: 0.375rem 0.75rem;
  border-bottom: 1px solid var(--fl-ed-border);
  background: var(--fl-ed-warning-bg);
  color: var(--fl-ed-warning);
  font-size: 0.75rem;
}

.fl-pv__notes ul {
  margin: 0.25rem 0 0;
  padding-left: 1.25rem;
}

.fl-pv__canvas {
  position: relative;
  flex: 1 1 auto;
  min-height: 0;
  overflow: hidden;
  background: var(--fl-ed-canvas);
  cursor: grab;
  outline-offset: -3px;
  touch-action: none;
}

.fl-pv__canvas.is-hand .fl-pv__shield {
  cursor: grab;
}

.fl-pv__canvas.is-panning,
.fl-pv__canvas.is-panning .fl-pv__shield {
  cursor: grabbing;
  user-select: none;
}

.fl-pv__canvas.is-specimen {
  background-color: var(--fl-ed-bg-subtle);
  background-image: radial-gradient(circle, var(--fl-ed-specimen-dot) 1px, transparent 1.2px);
  background-size: 16px 16px;
}

.fl-pv__canvas.is-specimen.is-dark {
  background-color: var(--fl-ed-specimen-dark);
  background-image: radial-gradient(circle, var(--fl-ed-specimen-dark-dot) 1px, transparent 1.2px);
}

.fl-pv__stage {
  position: absolute;
  top: 0;
  left: 0;
  overflow: hidden;
  background: var(--fl-ed-stage);
  box-shadow: var(--fl-ed-shadow);
  cursor: default;
}

.fl-pv__stage.is-specimen {
  background: transparent;
  box-shadow: none;
}

.fl-pv__stage.is-specimen .fl-pv__frame {
  background: transparent;
}

.fl-pv__frame {
  position: absolute;
  top: 0;
  left: 0;
  display: block;
  border: 0;
  background: var(--fl-ed-stage);
  color-scheme: light;
  transform-origin: 0 0;
  visibility: hidden;
}

.fl-pv__frame.is-ready {
  visibility: visible;
}

.fl-pv__frame:focus-visible {
  outline: 2px solid var(--fl-ed-accent);
  outline-offset: 2px;
}

.fl-pv__loading {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-pv__shield {
  position: absolute;
  inset: 0;
}
</style>
