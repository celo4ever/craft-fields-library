<script setup lang="ts">
/**
 * The panel's sticky toolbar (N10, P7, P9, P10): the breakpoint tabs, marked where the selected node holds
 * values, then for a selected node the state tabs (Base | Hover, Active in a tabs component, and Focus, Error and
 * Disabled on an element that takes them, docs/integrations/FORMS-PRESET-LOOK.md), each
 * enabled when the node can edit one of its states, the "Activates on" choice of a tab holding several
 * (This element | The item | The component) and a note saying where the tab's values apply. Picking
 * another choice moves the node's values of the current one there in one undo step (moveState), and the
 * view remembers it for the node; read-only shows the choice disabled. Every state comes from the view
 * store, which resolves it once for the panel and the preview.
 */
import { computed, ref, watch } from 'vue';
import BreakpointTabs from './BreakpointTabs.vue';
import StateChoice from './StateChoice.vue';
import { filterStateTabsByDepth } from './depth';
import { breakpointsWithValues } from './model';
import { moveState } from '../commands';
import { BASE_TAB, holdsState, tabOf, triggerLabel } from '../store/editState';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { useViewStore } from '../store/view';

const boot = useBootStore();
const editor = useEditorStore();
const view = useViewStore();

const disabled = computed(() => !boot.canEdit);
const node = computed(() => (editor.selection === null ? null : boot.node(editor.selection)));
const nodeSettings = computed(() => {
  const current = editor.settings;
  const id = node.value?.id;
  return current !== null && id !== undefined && Object.hasOwn(current.nodes, id) ? current.nodes[id] : undefined;
});
/** The edit state, null for Base. */
const state = computed<string | null>(() => (view.state === BASE_TAB ? null : view.state));
const marked = computed(() => (editor.settings === null ? new Set<string>() : breakpointsWithValues(editor.settings, node.value?.id ?? null, boot.registry)));
const stateTabs = computed(() =>
  view.stateTabs.map((tab) => ({
    key: tab.key,
    label: tab.label,
    available: tab.key === BASE_TAB || tab.states.some((choice) => view.availableStates.includes(choice.state)),
  })),
);
const activeTab = computed(() => (state.value === null ? BASE_TAB : tabOf(state.value, boot.registry, boot.display)));
const depthTabs = computed(() => filterStateTabsByDepth(stateTabs.value, view.panelDepth, activeTab.value));
const stateLabel = computed(() => view.states.find((st) => st.key === view.state)?.label ?? view.state);
const tabLabel = computed(() => view.stateTabs.find((tab) => tab.key === activeTab.value)?.label ?? stateLabel.value);
const activeTrigger = computed(() => (state.value === null ? null : triggerLabel(view.state, boot.display, boot.nodes[0]?.label ?? null)));
const pointerTarget = computed(() => activeTrigger.value?.toLowerCase() ?? 'the element');
/** Shown briefly when selecting another node silently changes the active trigger on the same state tab (e.g. Hover). */
const switchedNotice = ref<string | null>(null);

watch(
  () => [editor.selection, activeTab.value, view.state, activeTrigger.value] as const,
  ([selection, tab, nextState, nextTrigger], [prevSelection, prevTab, prevState, prevTrigger]) => {
    if (tab === BASE_TAB || tab !== prevTab) {
      switchedNotice.value = null;
      return;
    }
    if (selection !== prevSelection && nextState !== prevState && nextTrigger !== null && prevTrigger !== null && nextTrigger !== prevTrigger) {
      switchedNotice.value = `${tabLabel.value} switched to “${nextTrigger}” for this element.`;
    }
  },
);
/** When the tab's values apply, worded for the states it holds: a tab's open look, a form's focus, error or disabled look, else the pointer over the target. */
const appliesWhile = computed(() => {
  switch (activeTab.value) {
    case 'active':
      return boot.manifest.editor.tabs === true ? `while ${pointerTarget.value} is open` : `while ${pointerTarget.value} is pressed`;
    case 'focus':
      if (view.state === 'itemFocus') {
        return 'while the item around it, or anything inside it, has the keyboard focus';
      }
      return view.state === 'focusInside' ? 'while something inside it has the keyboard focus' : `while ${pointerTarget.value} has the keyboard focus`;
    case 'invalid':
      return `while ${pointerTarget.value} shows an error`;
    case 'disabled':
      return `while ${pointerTarget.value} is disabled`;
    case 'pressed':
      return `while ${pointerTarget.value} is pressed`;
    case 'first':
      return 'while it is the first item of its list';
    case 'last':
      return 'while it is the last item of its list';
    case 'oddLast':
      return 'while it is the last item of its list and the count is odd';
    case 'notFirst':
      return 'while it comes after the first item of its list';
    case 'currentSlide':
      return 'while its slide is the one in view';
    case 'expanded':
      return view.state === 'inExpanded' ? 'while the toggle it sits in is open' : 'while what it opens is open';
    case 'closed':
      return 'while it is closed';
    case 'starting':
      return 'as it appears, so its transition brings it in';
    case 'paused':
      return view.state === 'inPaused' ? 'while the control it sits in is paused' : 'while the visitor has paused its motion';
    case 'siblingHover':
      return 'while the pointer is over another item of its list';
    case 'scrolled':
      return view.state === 'inScrolled' ? 'while the header around it is scrolled' : 'while the page is scrolled';
    case 'scrollHidden':
      return 'while it hides as the page scrolls down';
    case 'stuck':
      return view.state === 'inStuck' ? 'while the sticky element around it is stuck' : 'while it is stuck';
    case 'ended':
      return view.state === 'inEnded' ? 'once the countdown around it has ended' : 'once it has ended';
    case 'current':
      return 'while it points at the section in view';
    case 'even':
      return view.state === 'inEven' ? 'while the item around it is an even one of its list' : 'while it is an even item of its list';
    default:
      return `while the pointer is over ${pointerTarget.value}`;
  }
});

/**
 * @pre a node is selected and the panel edits a state.
 * @post The edit state is next ("Activates on", P9): when the node holds values of the current state, they
 *       move to next first in one undo step (moveState), and nothing changes if the store refuses it; the
 *       view remembers the choice for the node. Read-only: nothing.
 */
function choose(next: string): void {
  const target = node.value;
  const current = state.value;
  if (target === null || disabled.value || current === null || current === next) {
    return;
  }
  if (holdsState(nodeSettings.value, current, boot.registry) && !editor.execute(moveState(target.id, current, next))) {
    return;
  }
  switchedNotice.value = null;
  view.setState(next);
}
</script>

<template>
  <div class="fl-panel-bar">
    <div class="fl-panel-bar__top">
      <BreakpointTabs :marked="marked" />
      <div class="fl-panel-depth" role="group" aria-label="Panel detail" data-fl-panel-depth>
        <button
          type="button"
          class="fl-panel-depth__btn"
          :aria-pressed="view.panelDepth === 'essential'"
          data-depth="essential"
          @click="view.setPanelDepth('essential')"
        >
          Essential
        </button>
        <button
          type="button"
          class="fl-panel-depth__btn"
          :aria-pressed="view.panelDepth === 'advanced'"
          data-depth="advanced"
          @click="view.setPanelDepth('advanced')"
        >
          Advanced
        </button>
      </div>
    </div>
    <template v-if="view.editContext !== null && node !== null">
      <div class="fl-panel-bar__states" role="group" aria-label="State" data-fl-state-tabs>
        <button
          v-for="st in depthTabs.visibleTabs"
          :key="st.key"
          type="button"
          class="fl-panel__state"
          :aria-pressed="activeTab === st.key"
          :disabled="!st.available"
          :title="st.available ? `Edit the ${st.label.toLowerCase()} look` : `This element has no ${st.label.toLowerCase()} settings`"
          :data-state="st.key"
          @click="view.setTab(st.key)"
        >
          {{ st.label }}<span v-if="activeTab === st.key && view.stateChoices.length > 1 && activeTrigger" class="fl-panel__trigger" data-fl-hover-trigger> · {{ activeTrigger }}</span>
        </button>
        <button
          v-if="depthTabs.hiddenTabCount > 0"
          type="button"
          class="fl-panel__state fl-panel__state--more"
          title="Show all states in Advanced mode"
          data-fl-more-states
          @click="view.setPanelDepth('advanced')"
        >
          +{{ depthTabs.hiddenTabCount }}
        </button>
      </div>
      <StateChoice v-if="state !== null && view.stateChoices.length > 1" :choices="view.stateChoices" :value="state" :disabled="disabled" @choose="choose" />
      <p v-if="switchedNotice" class="fl-panel-bar__switched" role="status" data-fl-trigger-switched>{{ switchedNotice }}</p>
      <p v-if="state !== null" class="fl-panel-bar__note" data-fl-state-note>
        {{ tabLabel }} values apply {{ appliesWhile }}; the preview shows them.<template v-if="activeTab === 'active'">{{ boot.manifest.editor.tabs === true ? ' Click a tab in the preview to open it.' : ' Click it in the preview to press it.' }}</template>
      </p>
    </template>
  </div>
</template>

<style scoped>
.fl-panel-bar {
  position: sticky;
  top: 0;
  z-index: 5;
  display: grid;
  gap: 0.5rem;
  padding: 0.625rem 0.875rem;
  border-bottom: 1px solid var(--fl-ed-border);
  background: var(--fl-ed-bg);
}

.fl-panel-bar__top {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.375rem 0.5rem;
}

.fl-panel-depth {
  display: inline-flex;
  padding: 0.125rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg-muted);
}

.fl-panel-depth__btn {
  padding: 0.125rem 0.4375rem;
  border: 0;
  border-radius: calc(var(--fl-ed-radius-sm) - 1px);
  background: none;
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.6875rem;
  font-weight: 600;
  cursor: pointer;
}

.fl-panel-depth__btn:hover:not([aria-pressed='true']) {
  color: var(--fl-ed-fg);
}

.fl-panel-depth__btn[aria-pressed='true'] {
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  box-shadow: var(--fl-ed-shadow-sm);
}

.fl-panel__trigger {
  font-weight: 400;
  color: var(--fl-ed-fg-muted);
}

.fl-panel__state--more {
  flex: 0 0 auto;
  color: var(--fl-ed-accent-fg);
}

.fl-panel-bar__switched {
  margin: 0;
  padding: 0.25rem 0.5rem;
  border-radius: var(--fl-ed-radius-sm);
  background: color-mix(in srgb, var(--fl-ed-accent) 10%, var(--fl-ed-bg));
  color: var(--fl-ed-accent-fg);
  font-size: 0.6875rem;
}

.fl-panel-bar__states {
  display: flex;
  padding: 0.125rem;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg-muted);
}

.fl-panel__state {
  flex: 1 1 0;
  min-height: 1.75rem;
  padding: 0 0.625rem;
  border: 0;
  border-radius: var(--fl-ed-radius-sm);
  background: none;
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.75rem;
  font-weight: 600;
  cursor: pointer;
}

.fl-panel__state:hover:not(:disabled) {
  color: var(--fl-ed-fg);
}

.fl-panel__state[aria-pressed='true'] {
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  box-shadow: var(--fl-ed-shadow-sm);
}

.fl-panel__state:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.fl-panel-bar__note {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
}
</style>
