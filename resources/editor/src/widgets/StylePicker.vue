<script setup lang="ts">
/**
 * The style picker (E52, §0.2.9): picks a preset uid among the presets of `components` (a node's
 * `styleRef` components for `ref`, or a manifest ref's component for `refs`). A fieldset of native radios,
 * named by its legend: "No style" first (named after the default style when one applies), then each preset
 * with a lazy thumbnail of
 * `GET preview/<uid>`, its name and an "Edit" link that opens it in its own editor in a new tab. It loads
 * the components' presets through the boot store when they are not known yet, and emits `change(uid|null)`.
 * - The presets are grouped as the CP grid groups them (originGroups()): the library's and the site's, then those an
 *   import made, «Imported · <file>»; with several components, each component's under its name («Button styles»).
 * - The list folds (the panel review, 2026-11-28) to the style picked, the one rendering while none is and each
 *   default, the others behind «Show all (n)», as the text style list does. Each radio is disabled while read-only, not
 *   the fieldset, so «Show all» still opens the list and its edit links.
 */
import { computed, onMounted, ref, useId, watch } from 'vue';
import { originGroups, previewUrl } from '../presets/listing';
import { useBootStore } from '../store/boot';
import type { Preset } from '../types/preset';
import Icon from './Icon.vue';
import PresetThumb from '../presets/ui/PresetThumb.vue';

const props = withDefaults(
  defineProps<{
    components: ReadonlyArray<string>;
    value: string | null;
    effective?: string | null;
    label?: string;
    disabled?: boolean;
    noneLabel?: string;
  }>(),
  { effective: null, label: 'Style', disabled: false, noneLabel: 'No style' },
);
const emit = defineEmits<{ (event: 'change', uid: string | null): void }>();

/** A row's thumbnail: the style's preview frame laid out at 320 × 120 px, shown at half size. */
const THUMB = Object.freeze({ frameWidth: 320, frameHeight: 120, width: 160 });

const boot = useBootStore();
const id = useId();
const loading = ref(false);
const failed = ref<string[]>([]);

const isDisabled = computed(() => props.disabled || !boot.canEdit);
const allOpen = ref(false);

/**
 * @pre component is a style component's handle.
 * @post Returns its presets' heading: the handle in words, plural (`button-style` → `Button styles`).
 */
function componentTitle(component: string): string {
  const words = component.replace(/-/g, ' ');
  return `${words.charAt(0).toUpperCase()}${words.slice(1)}s`;
}

/** The presets by group: per component (named when there are several), the library's, then each import's file. */
const groups = computed<Array<{ key: string; label: string; presets: Preset[] }>>(() => {
  const several = props.components.length > 1;
  return props.components.flatMap((component) =>
    originGroups([...boot.presetsOf(component)], boot.styleOrigins)
      .filter((group) => group.presets.length > 0)
      .map((group) => ({
        key: `${component}:${group.key}`,
        label: several ? [componentTitle(component), group.label].filter((part) => part !== '').join(' · ') : group.label,
        presets: group.presets,
      })),
  );
});
const presets = computed<Preset[]>(() => groups.value.flatMap((group) => group.presets));
/** Whether a preset stays listed while the list folds: the one picked, the one rendering, a default. */
const kept = (preset: Preset): boolean => preset.uid === props.value || preset.uid === props.effective || preset.isDefault;
const folds = computed(() => presets.value.some((preset) => !kept(preset)));
const shownGroups = computed(() =>
  !folds.value || allOpen.value ? groups.value : groups.value.map((group) => ({ ...group, presets: group.presets.filter(kept) })).filter((group) => group.presets.length > 0),
);
const unknown = computed(() => props.value !== null && !presets.value.some((preset) => preset.uid === props.value));
const defaultPreset = computed(() => (props.value === null && props.effective !== null ? (presets.value.find((preset) => preset.uid === props.effective) ?? null) : null));
const noneText = computed(() => (defaultPreset.value === null ? props.noneLabel : `${props.noneLabel} (default: ${defaultPreset.value.name})`));

/**
 * @pre none.
 * @post Returns the preview URL of the preset's thumbnail.
 */
function thumbUrl(preset: Preset): string {
  return previewUrl(boot.urls.preview, preset.uid, { thumb: 1 });
}

/**
 * @pre none.
 * @post Returns the editor URL of the preset (§7.1).
 */
function editUrl(preset: Preset): string {
  return boot.presetUrl(preset.component, preset.uid);
}

/**
 * @pre none.
 * @post Every component whose presets are not known is loaded once; failed lists those that could not be.
 */
async function load(): Promise<void> {
  const missing = props.components.filter((component) => boot.presetsOf(component).length === 0);
  if (missing.length === 0) {
    return;
  }
  loading.value = true;
  const results = await Promise.all(missing.map(async (component) => ({ component, result: await boot.loadPresets(component) })));
  failed.value = results.filter((item) => !item.result.ok).map((item) => item.component);
  loading.value = false;
}

/**
 * @pre none.
 * @post Emits change with uid unless the picker is disabled or uid is already the value.
 */
function choose(uid: string | null): void {
  if (!isDisabled.value && uid !== props.value) {
    emit('change', uid);
  }
}

onMounted(() => {
  void load();
});
watch(
  () => props.components.join('|'),
  () => {
    void load();
  },
);
</script>

<template>
  <fieldset class="fl-sp" :class="{ 'is-disabled': isDisabled }" :aria-busy="loading ? 'true' : undefined" data-widget="stylePicker">
    <legend class="fl-sp__legend">{{ label }}</legend>
    <div class="fl-sp__list">
      <label class="fl-sp__row is-none" :class="{ 'is-checked': value === null }" data-uid="">
        <input type="radio" class="fl-sp__radio" :name="id" :checked="value === null" :disabled="isDisabled" @change="choose(null)" />
        <span class="fl-sp__none" aria-hidden="true"><Icon name="none" :size="14" /></span>
        <span class="fl-sp__name">{{ noneText }}</span>
      </label>
      <label v-if="unknown" class="fl-sp__row is-checked is-unknown" :data-uid="value">
        <input type="radio" class="fl-sp__radio" :name="id" checked :disabled="isDisabled" />
        <span class="fl-sp__name">Unknown style ({{ value }})</span>
      </label>
      <div
        v-for="group in shownGroups"
        :key="group.key"
        class="fl-sp__group"
        :role="group.label === '' ? undefined : 'group'"
        :aria-labelledby="group.label === '' ? undefined : `${id}-${group.key}`"
        :data-group="group.key"
      >
        <p v-if="group.label !== ''" :id="`${id}-${group.key}`" class="fl-sp__heading">{{ group.label }}</p>
        <div v-for="preset in group.presets" :key="preset.uid" class="fl-sp__item" :class="{ 'is-checked': value === preset.uid }" :data-uid="preset.uid">
          <label class="fl-sp__row">
            <input type="radio" class="fl-sp__radio" :name="id" :value="preset.uid" :checked="value === preset.uid" :disabled="isDisabled" @change="choose(preset.uid)" />
            <PresetThumb class="fl-sp__thumb" :src="thumbUrl(preset)" :label="`${preset.name} preview`" :frame-width="THUMB.frameWidth" :frame-height="THUMB.frameHeight" :width="THUMB.width" />
            <span class="fl-sp__name">
              {{ preset.name }}
              <span v-if="preset.isDefault" class="fl-sp__badge">Default</span>
            </span>
          </label>
          <a class="fl-sp__edit" :href="editUrl(preset)" target="_blank" rel="noopener" :aria-label="`Edit ${preset.name} in a new tab`" :title="`Edit ${preset.name}`">
            <Icon name="edit" :size="14" />
          </a>
        </div>
      </div>
      <button v-if="folds" type="button" class="fl-sp__more" :aria-expanded="allOpen ? 'true' : 'false'" data-sp-more @click="allOpen = !allOpen">
        {{ allOpen ? 'Show fewer' : `Show all (${presets.length})` }}
      </button>
      <p v-if="loading" class="fl-sp__note">Loading styles…</p>
      <p v-else-if="failed.length > 0" class="fl-sp__note is-error" role="alert">Could not load the styles of {{ failed.join(', ') }}.</p>
      <p v-else-if="presets.length === 0" class="fl-sp__note">No styles yet.</p>
    </div>
  </fieldset>
</template>

<style scoped>
.fl-sp {
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}

.fl-sp__legend {
  margin-bottom: 4px;
  padding: 0;
  font-size: 12px;
  font-weight: 600;
}

.fl-sp__list {
  display: grid;
  gap: 4px;
}

.fl-sp__group {
  display: grid;
  gap: 4px;
}

.fl-sp__heading {
  margin: 4px 0 0;
  font-size: 11px;
  font-weight: 600;
  color: var(--fl-ed-fg-muted);
}

.fl-sp__more {
  justify-self: start;
  margin-top: 2px;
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

.fl-sp__more:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-sp__item {
  display: flex;
  align-items: center;
  gap: 4px;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius);
}

.fl-sp__item.is-checked,
.fl-sp__row.is-none.is-checked,
.fl-sp__row.is-unknown {
  border-color: var(--fl-ed-accent);
  box-shadow: 0 0 0 1px var(--fl-ed-accent);
}

.fl-sp__row {
  display: flex;
  flex: 1;
  align-items: center;
  gap: 8px;
  min-width: 0;
  padding: 4px 6px;
  border-radius: var(--fl-ed-radius);
  cursor: pointer;
}

.fl-sp__row.is-none,
.fl-sp__row.is-unknown {
  border: 1px dashed var(--fl-ed-border-strong);
}

.fl-sp__row:focus-within {
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-sp__thumb {
  flex: none;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg-subtle);
}

.fl-sp__radio {
  flex: none;
  margin: 0;
  accent-color: var(--fl-ed-accent);
}

.fl-sp__none {
  display: inline-flex;
  color: var(--fl-ed-fg-muted);
}

.fl-sp__name {
  min-width: 0;
  overflow: hidden;
  font-size: 12px;
  text-overflow: ellipsis;
}

.fl-sp__badge {
  margin-left: 4px;
  padding: 0 4px;
  border-radius: 999px;
  background: var(--fl-ed-bg-muted);
  color: var(--fl-ed-fg-muted);
  font-size: 10px;
}

.fl-sp__edit {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: none;
  width: 28px;
  height: 28px;
  margin-right: 4px;
  border-radius: var(--fl-ed-radius-sm);
  color: var(--fl-ed-fg-muted);
}

.fl-sp__edit:hover {
  color: var(--fl-ed-accent);
  background: var(--fl-ed-bg-subtle);
}

.fl-sp__edit:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-sp__note {
  margin: 0;
  font-size: 11px;
  color: var(--fl-ed-fg-muted);
}

.fl-sp__note.is-error {
  color: var(--fl-ed-error);
}

.fl-sp.is-disabled .fl-sp__row {
  cursor: not-allowed;
  opacity: 0.6;
}
</style>
