<script setup lang="ts">
/**
 * The settings panel (P4 §6.1, E17–E24, E42, E44–E47, E50–E57, N9, N10, N15, N16, P7–P12): the toolbar
 * (PanelToolbar: the breakpoint and state tabs, "Activates on"), then the sections of the selected node at
 * its edit state, which the view store resolves once for the panel and the preview. Base holds a text's
 * HTML tag (TagSection, P12), the node's style preset (StyleSections), the registry sections (each label
 * showing where its value comes from; Visibility with the Visible on chips), the toggles and options that
 * belong to the node, the Advanced box, the manifest refs it owns (RefSections), its inactive values
 * (InactiveSection), an imported component's form place (FormPlacementSection) and the preview samples
 * (PreviewContentSection). A state tab holds the groups that take
 * the state and the sections the state owns: This element the property values, the hover animation, the
 * transition and the hover background image; The item and The component (P9, P10) the property values, the
 * transition and, for a styled node, the style preset it takes while hovered. Each tab has its Advanced box
 * for its classes. A node hidden at the previewed breakpoint, by itself or by an ancestor, gets a notice
 * (PanelNotices). Which sections are open is shared by every node (openSections.ts). Every change is a
 * command; read-only disables every control. A search box under the element's name narrows the registry sections to
 * the properties, toggles, options and background slots its words find (search.ts, roadmap #245): each section holding
 * one shows open with only those, its developer properties unfolded, and the panel's own sections step aside until
 * the search is cleared (Escape); the query stays as another element, breakpoint or state is chosen. An imported preset's panel has two tabs (docs/figma/ASSEMBLY-LINE.md
 * §9.27): Design, all of the above, and Review (ReviewTab), the import's problems on the line, with the
 * breakpoint tabs marked where the selected element has some to fix.
 */
import { computed, nextTick, ref, useId, watch } from 'vue';
import AdvancedBox from './AdvancedBox.vue';
import BreakpointTabs from './BreakpointTabs.vue';
import BoxRow from './BoxRow.vue';
import GroupRow from './GroupRow.vue';
import FormPlacementSection from './FormPlacementSection.vue';
import InactiveSection from './InactiveSection.vue';
import OptionField from './OptionField.vue';
import PanelNotices from './PanelNotices.vue';
import PanelSection from './PanelSection.vue';
import PanelToolbar from './PanelToolbar.vue';
import PreviewContentSection from './PreviewContentSection.vue';
import RefSections from './RefSections.vue';
import ReviewTab from './ReviewTab.vue';
import StyleSections from './StyleSections.vue';
import TagSection from './TagSection.vue';
import ToggleField from './ToggleField.vue';
import { filterSectionsByDepth } from './depth';
import { buildPanel, type SectionModel } from './model';
import { provideOpenSections } from './openSections';
import { scrollBoxAround } from './scrollBox';
import { replacedMatches, searchPanel } from './search';
import { tabTokenCount } from './stateExtra';
import { effectiveTag } from './tags';
import { setBg, setOption, setToggle } from '../commands';
import { BASE_TAB } from '../store/editState';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { useLineReviewStore } from '../store/lineReview';
import { type PanelMode, useViewStore } from '../store/view';
import { isUnresolved } from '../line/board';
import type { BgSlot } from '../types/settings';
import { AssetPicker } from '../widgets';

const boot = useBootStore();
const editor = useEditorStore();
const view = useViewStore();
const line = useLineReviewStore();
const sections = provideOpenSections();
const modesId = `fl-panel-modes-${useId()}`;
const modes = ref<HTMLElement | null>(null);
/** Whether the panel shows the element's design: always for a library preset, else the Design tab. */
const designing = computed(() => !line.available || view.panelMode === 'design');
/** The breakpoints where the selected element has problems to fix, marked on the Review tab's breakpoint tabs. */
const reviewMarked = computed(() => {
  const at = new Set<string>();
  for (const problem of line.problemsOf(editor.selection)) {
    if (isUnresolved(problem) && problem.breakpoint !== null) {
      at.add(problem.breakpoint);
    }
  }
  return at;
});

/**
 * @pre none.
 * @post The panel shows mode; with focus, the focus moves to mode's tab (the arrow keys of the tab list).
 */
async function showMode(mode: PanelMode, focus = false): Promise<void> {
  view.setPanelMode(mode);
  if (focus) {
    await nextTick();
    modes.value?.querySelector<HTMLElement>(`[data-mode="${mode}"]`)?.focus();
  }
}

/**
 * @pre event is a keydown on the tab list.
 * @post Left, right, Home and End move to the other tab, as a tab list does.
 */
function onModeKey(event: KeyboardEvent): void {
  if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) {
    event.preventDefault();
    const next: PanelMode = event.key === 'Home' ? 'design' : event.key === 'End' ? 'review' : view.panelMode === 'design' ? 'review' : 'design';
    void showMode(next, true);
  }
}

const disabled = computed(() => !boot.canEdit);
const node = computed(() => (editor.selection === null ? null : boot.node(editor.selection)));
const nodeSettings = computed(() => {
  const current = editor.settings;
  const id = node.value?.id;
  return current !== null && id !== undefined && Object.hasOwn(current.nodes, id) ? current.nodes[id] : undefined;
});
const nodeStyle = computed(() => nodeSettings.value?.style ?? null);
/**
 * @pre section is a panel section of the model.
 * @post Returns whether it holds more than one row and every one is a group with no per-breakpoint values, so the
 *       section says «All sizes» once instead of on each row.
 */
function sectionWide(section: { readonly rows: ReadonlyArray<{ readonly kind: string; readonly responsive?: boolean }> }): boolean {
  return section.rows.length > 1 && section.rows.every((row) => row.kind === 'group' && row.responsive === false);
}

/** «More» opened or closed by hand, per node and section; otherwise it is open while a row in it holds a value. */
const moreToggled = ref(new Map<string, boolean>());

/**
 * @pre section is a panel section of the model.
 * @post Returns whether its developer properties show: as toggled for this node, else while one of them holds a value.
 */
function moreShown(section: SectionModel): boolean {
  const toggled = moreToggled.value.get(`${node.value?.id}:${section.id}`);
  return toggled ?? section.rows.some((row) => row.advanced === true && (row.kind === 'group' ? row.stored !== null : row.isSet));
}

/**
 * @pre section is a panel section of the model.
 * @post Its developer properties are shown if they were hidden, and hidden if they were shown, for this node.
 */
function toggleMore(section: SectionModel): void {
  moreToggled.value = new Map(moreToggled.value).set(`${node.value?.id}:${section.id}`, !moreShown(section));
}

/** Whether the node plays a motion somewhere (any breakpoint or state), so «Play the motion» has one to replay. */
const playsMotion = computed(() => {
  const motion = nodeStyle.value?.motion;
  return motion !== undefined && motion !== null && (typeof motion === 'string' ? [motion] : Object.values(motion)).some((value) => value !== 'none');
});
/** The box around the node that a motion it plays With the scroll would follow instead of the page, or null. */
const scrollBox = computed(() => (node.value === null ? null : scrollBoxAround(node.value.id, boot.nodes, editor.settings, boot.registry)));
/** The tag the selected node renders with in this preset: its own, else the manifest's. */
const tag = computed(() => effectiveTag(node.value, nodeSettings.value?.tag));
const effective = computed<string | null>(() => (node.value === null ? null : editor.styleRefOf(node.value.id)));

/** The panel of the selected node at the edit state the view store resolves, so the panel and the preview edit the same state. */
const model = computed(() => {
  const context = view.editContext;
  return context === null ? null : buildPanel({ ...context, state: view.state === BASE_TAB ? null : view.state });
});
/** The search box's text, kept across elements, breakpoints and states. */
const query = ref('');
/** The search box shows on an element that has style controls. */
const searchable = computed(() => node.value !== null && model.value !== null && !model.value.noGroups);
/** A search is on: the box shows and its text holds a word. */
const searching = computed(() => searchable.value && query.value.trim() !== '');
const labels = computed(() => ({ registry: boot.registry, display: boot.display }));
const found = computed(() => (model.value === null ? null : searchPanel(model.value.sections, searching.value ? query.value : '', labels.value)));
/** The panel's registry sections: every one, or a search's matches. */
const shownSections = computed(() => found.value?.sections ?? []);
/** The properties the node's style preset sets that the search's words find, which no row offers. */
const presetMatches = computed(() => (searching.value && model.value !== null ? replacedMatches(model.value.replacedByStyle, query.value, labels.value) : []));
/** The sections collapsed by hand during the current search; a new query opens every match again. */
const searchClosed = ref<ReadonlySet<string>>(new Set());
watch(query, () => {
  searchClosed.value = new Set();
});

/**
 * @pre id is a section of the panel.
 * @post Returns whether it is expanded: during a search unless collapsed by hand in it, else as the panel keeps it.
 */
function sectionOpen(id: string): boolean {
  return searching.value ? !searchClosed.value.has(id) : sections.isOpen(id);
}

/**
 * @pre id is a section of the panel.
 * @post It is collapsed if it was expanded and expanded if it was collapsed: during a search for that search only,
 *       leaving the sections the panel keeps open as they were.
 */
function toggleSection(id: string): void {
  if (!searching.value) {
    sections.toggle(id);
    return;
  }
  const next = new Set(searchClosed.value);
  if (next.has(id)) {
    next.delete(id);
  } else {
    next.add(id);
  }
  searchClosed.value = next;
}

/**
 * @pre event is a keydown on the search box.
 * @post Escape clears a search and goes no further; else nothing.
 */
function onSearchKey(event: KeyboardEvent): void {
  if (event.key === 'Escape' && query.value !== '') {
    event.preventDefault();
    event.stopPropagation();
    query.value = '';
  }
}

const stateLabel = computed(() => (view.states.find((st) => st.key === view.state)?.label ?? view.state).toLowerCase());
const advancedId = computed(() => (model.value?.tab == null ? 'advanced' : `advanced-${model.value.tab}`));
const advancedCount = computed(() => tabTokenCount(nodeSettings.value?.extra ?? '', model.value?.state ?? null, boot.registry));
const depthView = computed(() => filterSectionsByDepth(shownSections.value, view.panelDepth, searching.value, advancedCount.value, model.value?.inactive.length ?? 0));

const dismissed = ref<object | null>(null);
const rejection = computed(() => (editor.rejection !== null && editor.rejection !== dismissed.value ? editor.rejection : null));

/**
 * @pre nodeId is the node the background picker was opened for.
 * @post That node's background slot holds uid (null clears it), whichever node is selected now.
 */
function onBg(nodeId: string | null, slot: BgSlot, uid: string | null): void {
  if (nodeId !== null) {
    editor.execute(setBg(nodeId, slot, uid));
  }
}

/**
 * @pre none.
 * @post Returns the stored background uid of slot on the selected node, or null.
 */
function bgValue(slot: BgSlot): string | null {
  return nodeSettings.value?.bg?.[slot] ?? null;
}

watch(
  () => editor.selection,
  () => {
    dismissed.value = null;
  },
);
</script>

<template>
  <div class="fl-panel" data-fl-panel>
    <div v-if="line.available" ref="modes" class="fl-panel-modes" role="tablist" aria-label="Panel" data-fl-panel-modes @keydown="onModeKey">
      <button
        :id="`${modesId}-design`"
        type="button"
        role="tab"
        class="fl-panel-modes__tab"
        :aria-selected="view.panelMode === 'design'"
        :aria-controls="`${modesId}-design-panel`"
        :tabindex="view.panelMode === 'design' ? 0 : -1"
        data-mode="design"
        @click="showMode('design')"
      >
        Design
      </button>
      <button
        :id="`${modesId}-review`"
        type="button"
        role="tab"
        class="fl-panel-modes__tab"
        :aria-selected="view.panelMode === 'review'"
        :aria-controls="`${modesId}-review-panel`"
        :tabindex="view.panelMode === 'review' ? 0 : -1"
        data-mode="review"
        @click="showMode('review')"
      >
        Review
        <span v-if="line.toFix.length > 0" class="fl-panel-modes__count" data-fl-review-count>{{ line.toFix.length }}<span class="fl-ed-visually-hidden"> to fix</span></span>
      </button>
    </div>
    <div
      v-if="!designing"
      :id="`${modesId}-review-panel`"
      class="fl-panel__body"
      role="tabpanel"
      :aria-labelledby="`${modesId}-review`"
      data-fl-panel-review
    >
      <div class="fl-panel-bar fl-panel-bar--review"><BreakpointTabs :marked="reviewMarked" /></div>
      <ReviewTab />
    </div>
    <div
      v-else
      :id="line.available ? `${modesId}-design-panel` : undefined"
      class="fl-panel__body"
      :role="line.available ? 'tabpanel' : undefined"
      :aria-labelledby="line.available ? `${modesId}-design` : undefined"
    >
      <PanelToolbar />

      <div v-if="rejection !== null" class="fl-panel__alert" role="alert">
        <span>Not applied: {{ rejection.reason }}</span>
        <button type="button" class="fl-panel__link" @click="dismissed = editor.rejection">Dismiss</button>
      </div>

      <p v-if="model === null" class="fl-panel__empty">No preset is loaded.</p>
      <template v-else>
        <template v-if="node !== null">
          <header class="fl-panel__node">
            <h2 class="fl-panel__title">
              {{ node.label }}
              <code class="fl-panel__tag" data-fl-node-tag>{{ tag }}</code>
            </h2>
          </header>
          <PanelNotices :node="node" :disabled="disabled" />
          <p v-if="model.noGroups" class="fl-panel__empty" data-fl-empty="groups">No style controls for &lt;{{ node.tag }}&gt;.</p>
          <div v-if="searchable" class="fl-panel__search" data-fl-panel-search>
            <input
              v-model="query"
              class="fl-panel__search-input"
              type="search"
              placeholder="Search properties"
              aria-label="Search properties"
              autocomplete="off"
              spellcheck="false"
              data-field="search"
              @keydown="onSearchKey"
            />
            <p class="fl-ed-visually-hidden" role="status">{{ searching ? `${found?.count ?? 0} ${found?.count === 1 ? 'property' : 'properties'}` : '' }}</p>
          </div>
          <template v-if="!searching">
            <TagSection v-if="model.state === null" :node="node" :node-settings="nodeSettings" :disabled="disabled" />
            <StyleSections :node="node" :node-settings="nodeSettings" :effective="effective" :replaced-by-style="model.replacedByStyle" :state="model.state" :disabled="disabled" />
          </template>
          <template v-else>
            <p v-if="found?.count === 0" class="fl-panel__empty" data-fl-empty="search">No property matches “{{ query.trim() }}”.</p>
            <p v-if="presetMatches.length > 0" class="fl-panel__preset-note" data-fl-search-preset>Set by its style preset: {{ presetMatches.join(', ') }}.</p>
          </template>
        </template>
        <p v-else class="fl-panel__empty" data-fl-empty="selection">Select an element from the tree.</p>

        <PanelSection
          v-for="section in depthView.visible"
          :id="section.id"
          :key="section.id"
          :label="section.label"
          :icon="section.icon"
          :badge="section.badge"
          :open="sectionOpen(section.id)"
          @toggle="toggleSection(section.id)"
        >
          <button v-if="section.id === 'motion' && playsMotion" type="button" class="fl-panel__play" data-fl-play-motion @click="view.replayMotion(node!.id)">Play the motion</button>
          <div v-if="section.id === 'motion' && scrollBox !== null" class="fl-panel__scroll-box" data-fl-scroll-box>
            <p>“{{ boot.node(scrollBox)?.label ?? scrollBox }}” around this element has Overflow Hidden, Auto or Scroll, so this motion follows that box instead of the page, and stands still. Set its Overflow to Clip, which clips it the same way.</p>
            <button type="button" class="fl-panel__link" @click="editor.select(scrollBox)">Select it</button>
          </div>
          <p v-if="sectionWide(section) && view.breakpoint !== 'base'" class="fl-panel__wide" data-section-all-sizes>All sizes: these settings apply at every breakpoint.</p>
          <template v-for="(row, index) in section.rows" :key="row.kind === 'group' ? row.group : `box-${row.domain}`">
            <button
              v-if="row.advanced && !searching && !section.rows[index - 1]?.advanced"
              type="button"
              class="fl-panel__more"
              :aria-expanded="moreShown(section) ? 'true' : 'false'"
              data-section-more
              @click="toggleMore(section)"
            >
              More ({{ section.rows.length - index }})
            </button>
            <template v-if="!row.advanced || searching || moreShown(section)">
              <h4 v-if="row.heading && row.heading !== section.rows[index - 1]?.heading" class="fl-panel__run" :data-run="row.heading">{{ row.heading }}</h4>
              <GroupRow v-if="row.kind === 'group'" :node-id="node!.id" :row="row" :disabled="disabled" :section-wide="sectionWide(section)" />
              <BoxRow v-else :node-id="node!.id" :row="row" :node-style="nodeStyle" :disabled="disabled" />
            </template>
          </template>

          <AssetPicker
            v-for="slot in section.bg"
            :key="`bg-${slot}`"
            :value="bgValue(slot)"
            :label="slot === 'image' || model.state !== null ? 'Background image' : 'Background image (hover)'"
            :disabled="disabled"
            :target="node!.id"
            :data-bg="slot"
            @change="(uid: string | null, target: string | null) => onBg(target, slot, uid)"
          />

          <div v-if="section.toggles.length + section.options.length > 0" class="fl-panel__settings" data-fl-node-settings>
            <ToggleField
              v-for="toggle in section.toggles"
              :key="toggle.name"
              :name="toggle.name"
              :label="toggle.label"
              :on="toggle.on"
              :disabled="disabled"
              @change="(on: boolean) => editor.execute(setToggle(toggle.name, on))"
            />
            <OptionField
              v-for="option in section.options"
              :key="option.name"
              :name="option.name"
              :label="option.label"
              :value="option.value"
              :values="option.values"
              :custom="option.custom"
              :disabled="disabled"
              @change="(value: string) => editor.execute(setOption(option.name, value))"
            />
          </div>
        </PanelSection>

        <PanelSection
          v-if="node !== null && !searching && view.panelDepth === 'advanced'"
          :id="advancedId"
          :label="model.state === null ? 'Advanced' : `Advanced (${stateLabel})`"
          :badge="advancedCount"
          :badge-title="model.state === null ? 'extra classes' : `extra ${stateLabel} classes`"
          :open="sections.isOpen(advancedId)"
          @toggle="sections.toggle(advancedId)"
        >
          <AdvancedBox :node-id="node.id" :state="model.state" :disabled="disabled" />
        </PanelSection>

        <template v-if="model.state === null && !searching">
          <template v-if="node !== null && view.panelDepth === 'advanced'">
            <RefSections :node-id="node.id" :disabled="disabled" />
            <InactiveSection :node-id="node.id" :items="model.inactive" :disabled="disabled" />
          </template>
          <FormPlacementSection v-if="node !== null" :node="node" :disabled="disabled" />
          <PreviewContentSection :node="node" :disabled="disabled" />
        </template>

        <button
          v-if="view.panelDepth === 'essential' && !searching && node !== null && (depthView.hiddenValueCount > 0 || depthView.hiddenSections.length > 0)"
          type="button"
          class="fl-panel__advanced-badge"
          data-fl-advanced-badge
          @click="view.setPanelDepth('advanced')"
        >
          <template v-if="depthView.hiddenValueCount > 0">
            {{ depthView.hiddenValueCount }} {{ depthView.hiddenValueCount === 1 ? 'advanced setting' : 'advanced settings' }} — Open Advanced
          </template>
          <template v-else>
            Show {{ depthView.hiddenSections.length }} advanced {{ depthView.hiddenSections.length === 1 ? 'section' : 'sections' }}
          </template>
        </button>
      </template>
    </div>
  </div>
</template>

<style scoped>
.fl-panel {
  display: flex;
  flex-direction: column;
  min-height: 100%;
  font-size: 0.8125rem;
}

.fl-panel__body {
  display: flex;
  flex: 1;
  flex-direction: column;
}

.fl-panel__advanced-badge {
  margin: 0.625rem 0.875rem;
  padding: 0.4375rem 0.625rem;
  border: 1px dashed var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg-subtle);
  color: var(--fl-ed-accent-fg);
  font: inherit;
  font-size: 0.75rem;
  font-weight: 600;
  text-align: center;
  cursor: pointer;
}

.fl-panel__advanced-badge:hover {
  border-color: var(--fl-ed-accent);
  background: color-mix(in srgb, var(--fl-ed-accent) 8%, var(--fl-ed-bg));
}

.fl-panel-modes {
  display: flex;
  gap: 0.25rem;
  padding: 0.5rem 0.875rem 0;
  border-bottom: 1px solid var(--fl-ed-border);
}

.fl-panel-modes__tab {
  display: inline-flex;
  align-items: center;
  gap: 0.375rem;
  margin-bottom: -1px;
  padding: 0.375rem 0.625rem;
  border: 0;
  border-bottom: 2px solid transparent;
  background: none;
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-weight: 600;
  cursor: pointer;
}

.fl-panel-modes__tab[aria-selected='true'] {
  border-bottom-color: var(--fl-ed-primary);
  color: var(--fl-ed-fg);
}

.fl-panel-modes__tab:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-panel-modes__count {
  min-width: 1.25rem;
  padding: 0 0.375rem;
  border-radius: 999px;
  background: var(--fl-ed-station-review-bg);
  color: var(--fl-ed-station-review-fg);
  font-size: 0.6875rem;
  font-variant-numeric: tabular-nums;
  text-align: center;
}

.fl-panel-bar--review {
  position: sticky;
  top: 0;
  z-index: 5;
  padding: 0.625rem 0.875rem;
  border-bottom: 1px solid var(--fl-ed-border);
  background: var(--fl-ed-bg);
}

.fl-panel__alert {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  margin: 0.625rem 0.875rem 0;
  padding: 0.5rem 0.625rem;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-error-bg);
  color: var(--fl-ed-error);
  font-size: 0.75rem;
}

.fl-panel__node {
  padding: 0.75rem 0.875rem 0.25rem;
}

.fl-panel__title {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  margin: 0;
  font-size: 0.9375rem;
  font-weight: 600;
}

.fl-panel__tag {
  padding: 0 0.3125rem;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg-muted);
  color: var(--fl-ed-fg-muted);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.6875rem;
  font-weight: 400;
}

.fl-panel__empty {
  margin: 0;
  padding: 1rem 0.875rem;
  color: var(--fl-ed-fg-muted);
}

.fl-panel__search {
  padding: 0.5rem 0.875rem 0.625rem;
  border-bottom: 1px solid var(--fl-ed-border);
}

.fl-panel__search-input {
  display: block;
  box-sizing: border-box;
  width: 100%;
  min-height: 2rem;
  padding: 0.3125rem 0.625rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
}

.fl-panel__search-input:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

/* What a search finds that the element's style preset sets, which no row of its own offers. */
.fl-panel__preset-note {
  margin: 0;
  padding: 0.75rem 0.875rem;
  border-bottom: 1px solid var(--fl-ed-border);
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
}

.fl-panel__link {
  justify-self: start;
  padding: 0;
  border: 0;
  background: none;
  color: var(--fl-ed-accent);
  font: inherit;
  font-size: 0.75rem;
  text-decoration: underline;
  cursor: pointer;
}

.fl-panel__settings {
  display: grid;
  gap: 0.5rem;
}

/* A section whose every row applies at every breakpoint says so once, at its head. */
.fl-panel__wide {
  margin: 0 0 8px;
  color: var(--fl-ed-fg-muted);
  font-size: 11px;
}

/* A run's heading inside a long section (display.sectionLayout). */
.fl-panel__run {
  margin: 0.75rem 0 0.375rem;
  padding-top: 0.5rem;
  border-top: 1px solid var(--fl-ed-border);
  color: var(--fl-ed-fg-muted);
  font-size: 11px;
  font-weight: 600;
}

/* The fold of a section's developer properties (display `advanced`), at its content's width as «Show all» is. */
.fl-panel__more {
  justify-self: start;
  margin: 0.5rem 0 0.375rem;
  padding: 0 6px;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: 999px;
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 11px;
  line-height: 20px;
  cursor: pointer;
}

.fl-panel__more:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

/* The Motion section's Play: plays the element's motion again in the preview. */
.fl-panel__play {
  margin: 0 0 0.75rem;
  padding: 0.25rem 0.625rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-text);
  font: inherit;
  font-size: 0.75rem;
  cursor: pointer;
}

/* The Motion section's notice that a box around the element takes the scroll a motion With the scroll follows. */
.fl-panel__scroll-box {
  display: grid;
  gap: 0.375rem;
  margin: 0 0 0.75rem;
  padding: 0.5rem 0.625rem;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-notice-bg);
  color: var(--fl-ed-fg);
  font-size: 0.75rem;
}

.fl-panel__scroll-box p {
  margin: 0;
}

.fl-panel__play:hover {
  border-color: var(--fl-ed-border-strong);
}

.fl-panel__play:focus-visible {
  box-shadow: var(--fl-ed-focus-ring);
  outline: none;
}
</style>
