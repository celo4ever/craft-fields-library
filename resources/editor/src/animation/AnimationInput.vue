<script setup lang="ts">
/**
 * The Animation field's input (docs/specs/ANIMATIONS.md): the paste box; once it holds a scene, the scene's preview as
 * the server's sanitizer reads it (POST api/animation/parse), a Brand colour for each of its colours, its description
 * and Remove. It posts under the names Craft gave the fallback's fields, so the server reads the paste again on save.
 */
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import { send } from '../api/http';
import SelectMenu from '../presets/ui/SelectMenu.vue';
import type { SelectMenuOption } from '../presets/ui/selectMenu';
import { carryChoices, issueSentences, previewCss, sceneHtml, tooLongNotice } from './scene';
import type { AnimationData, AnimationNames, ParsedPaste } from './types';

const props = defineProps<{
  data: AnimationData;
  names: AnimationNames;
  inputId: string;
  describedBy: string | null;
}>();

// The paste is read once typing pauses.
const READ_DELAY = 300;

const uid = useId();
const labels = props.data.labels;
const paste = ref(props.data.paste);
const parsed = ref<ParsedPaste | null>(props.data.value === null ? null : { ...props.data.value, removed: [] });
const choices = ref<Record<string, string | null>>(carryChoices(props.data.value?.colors ?? [], Object.fromEntries((props.data.value?.colors ?? []).map((color) => [color.var, color.brand ?? null]))));
const label = ref(props.data.value?.label ?? '');
const failed = ref(false);
const stage = ref<HTMLElement | null>(null);
const root = ref<HTMLElement | null>(null);

const shown = computed(() => parsed.value !== null && parsed.value.html !== '');
// Why the paste keeps no scene, when it keeps none.
const notice = computed(() => {
  if (parsed.value === null || paste.value.trim() === '') {
    return '';
  }
  if (parsed.value.tooLong) {
    return tooLongNotice(parsed.value.tooLong, labels);
  }
  return parsed.value.html === '' ? labels.empty : '';
});
// What the scene it keeps left out, in the report's sentences, and that the Brand cannot stand in for its colours.
const report = computed(() => {
  if (!shown.value || parsed.value === null) {
    return [];
  }
  return [...issueSentences(parsed.value.removed, labels.issues), ...(parsed.value.colors.length === 0 ? [labels.noColors] : [])];
});
const brandOptions = computed<SelectMenuOption[]>(() => props.data.brandColors.map((color) => ({ value: color.slug, label: color.label, detail: color.hex, group: color.group })));
const hexOf = (slug: string | null): string | null => props.data.brandColors.find((color) => color.slug === slug)?.hex ?? null;

let timer: ReturnType<typeof setTimeout> | null = null;
let latest = 0;

/**
 * @pre the paste holds more than spaces.
 * @post The paste is read by the server; the newest answer replaces the parsed scene and carries each colour's
 *       choice over; a failed read is flagged.
 */
async function read(): Promise<void> {
  const request = ++latest;
  const result = await send<ParsedPaste>({ method: 'POST', url: props.data.urls.parse, body: { paste: paste.value }, csrfToken: props.data.csrfToken, fetch: (input, init) => window.fetch(input, init) });
  if (request !== latest) {
    return;
  }
  failed.value = !result.ok;
  if (result.ok) {
    parsed.value = result.data;
    choices.value = carryChoices(result.data.colors, choices.value);
  }
}

// An empty paste holds no scene at once, and an answer still on its way is dropped.
watch(paste, (value) => {
  if (timer !== null) {
    clearTimeout(timer);
  }
  if (value.trim() === '') {
    latest++;
    parsed.value = null;
    failed.value = false;
    return;
  }
  timer = setTimeout(() => void read(), READ_DELAY);
});

/**
 * @pre the stage is mounted.
 * @post The stage's shadow root holds the preview's style sheet and the scene, sanitized by the server.
 */
function draw(): void {
  if (stage.value === null || parsed.value === null) {
    return;
  }
  const shadow = stage.value.shadowRoot ?? stage.value.attachShadow({ mode: 'open' });
  shadow.innerHTML = `<style>${previewCss(props.data.capsuleCss, parsed.value.css, props.data.sceneClass, choices.value, props.data.brandColors)}</style>${sceneHtml(parsed.value.html, props.data.sceneClass)}`;
}

watch([parsed, choices, stage], () => void nextTick(draw), { deep: true, immediate: true });

/**
 * @pre none.
 * @post The variable takes the Brand colour (null: its own), and Craft's form hears the change.
 */
function choose(variable: string, slug: string | null): void {
  choices.value = { ...choices.value, [variable]: slug };
  void nextTick(() => root.value?.dispatchEvent(new Event('change', { bubbles: true })));
}

/**
 * @pre none.
 * @post The paste, its scene and its description are cleared.
 */
function remove(): void {
  paste.value = '';
  label.value = '';
}

onBeforeUnmount(() => {
  if (timer !== null) {
    clearTimeout(timer);
  }
});
</script>

<template>
  <div ref="root" class="fl-ed fl-an">
    <textarea
      :id="inputId"
      v-model="paste"
      class="text fullwidth code fl-an__paste"
      :name="names.paste"
      rows="6"
      :placeholder="labels.paste"
      :aria-describedby="[describedBy, `${uid}-help`].filter(Boolean).join(' ')"
      spellcheck="false"
    ></textarea>
    <p :id="`${uid}-help`" class="fl-an__help">{{ labels.pasteHelp }}</p>
    <p v-if="failed" class="fl-an__notice fl-an__notice--error" role="alert">{{ labels.failed }}</p>
    <p v-else-if="notice !== ''" class="fl-an__notice fl-an__notice--error" role="status">{{ notice }}</p>
    <ul v-if="report.length > 0" class="fl-an__notice fl-an__report" role="status">
      <li v-for="sentence in report" :key="sentence">{{ sentence }}</li>
    </ul>

    <template v-if="shown && parsed !== null">
      <p class="fl-an__heading">{{ labels.preview }}</p>
      <div ref="stage" class="fl-an__stage" aria-hidden="true"></div>

      <fieldset v-if="parsed.colors.length > 0" class="fl-an__colors">
        <legend class="fl-an__heading">{{ labels.colors }}</legend>
        <div v-for="color in parsed.colors" :key="color.var" class="fl-an__color">
          <span class="fl-an__swatch" :style="{ background: color.value }" aria-hidden="true"></span>
          <code :id="`${uid}-${color.var}`" class="fl-an__var">{{ color.var }}</code>
          <SelectMenu
            :model-value="choices[color.var] ?? null"
            :options="brandOptions"
            :empty-label="labels.keep"
            :labelledby="`${uid}-${color.var}`"
            :search-label="labels.search"
            compact
            @update:model-value="choose(color.var, $event)"
          />
          <span v-if="hexOf(choices[color.var] ?? null) !== null" class="fl-an__swatch" :style="{ background: hexOf(choices[color.var] ?? null) ?? undefined }" aria-hidden="true"></span>
          <input type="hidden" :name="`${names.colors}[${color.var}]`" :value="choices[color.var] ?? ''" />
        </div>
      </fieldset>

      <label class="fl-an__heading" :for="`${uid}-label`">{{ labels.description }}</label>
      <input :id="`${uid}-label`" v-model="label" class="text fullwidth" type="text" :name="names.label" :aria-describedby="`${uid}-label-help`" />
      <p :id="`${uid}-label-help`" class="fl-an__help">{{ labels.descriptionHelp }}</p>

      <button type="button" class="btn small fl-an__remove" @click="remove">{{ labels.remove }}</button>
    </template>
  </div>
</template>

<style scoped>
.fl-an {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  max-width: 40rem;
  font-size: 0.875rem;
  line-height: 1.35;
  color: var(--fl-ed-fg);
}

.fl-an__paste {
  font-family: var(--code-font, ui-monospace, Menlo, monospace);
  font-size: 0.8125rem;
}

.fl-an__help {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-an__heading {
  margin: 0.5rem 0 0;
  padding: 0;
  font-weight: 600;
}

.fl-an__notice {
  margin: 0;
  padding: 0.375rem 0.625rem;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-notice-bg);
  color: var(--fl-ed-fg);
}

.fl-an__notice--error {
  background: var(--fl-ed-error-bg);
}

.fl-an__report {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  padding-left: 1.75rem;
  list-style: disc;
}

.fl-an__stage {
  display: block;
  overflow: hidden;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
}

.fl-an__colors {
  display: flex;
  flex-direction: column;
  gap: 0.375rem;
  margin: 0;
  padding: 0;
  border: 0;
}

.fl-an__color {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.fl-an__swatch {
  flex: none;
  width: 1.25rem;
  height: 1.25rem;
  border-radius: var(--fl-ed-radius-sm);
  box-shadow: var(--fl-ed-swatch-ring);
}

.fl-an__var {
  min-width: 8rem;
  font-size: 0.8125rem;
}

.fl-an__remove {
  align-self: flex-start;
  margin-top: 0.25rem;
}
</style>
