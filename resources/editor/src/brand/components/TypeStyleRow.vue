<script setup lang="ts">
import { computed, type CSSProperties } from 'vue';
import ProvenanceBadge from './ProvenanceBadge.vue';
import SwitchField from './SwitchField.vue';
import Icon from '../../widgets/Icon.vue';
import { BREAKPOINTS, fontStack } from '../css';
import { LIBRARY_TEXT_STYLES, PRINCIPAL_FONT, SECONDARY_FONT, fontOf } from '../model';
import { useBrandStore } from '../store';
import type { BrandModel, Breakpoint, TextCase, TextStyle } from '../types';
import SelectMenu from '../../presets/ui/SelectMenu.vue';

/**
 * One text style of the type scale (BRAND-TOKENS.md phase 5), a disclosure: its row shows its name drawn in its own
 * type, its badge and its values at the breakpoint being edited; open, its fields: font, weight, case and italic, and
 * at that breakpoint its size, line height and letter spacing, an emptied value above Base inheriting the one below.
 * A line height's Figma unit is shown and kept.
 */
const props = defineProps<{ index: number; bp: Breakpoint; open: boolean }>();
const emit = defineEmits<{ toggle: []; renamed: [oldSlug: string, newSlug: string] }>();

/** The weights offered; a stored weight outside them is kept as an extra option (E105). */
const WEIGHTS = [300, 400, 500, 600, 700];

/**
 * A style's number fields: the model's map, its label and unit. They are text fields with a decimal keypad, not
 * number inputs: a Brand value is a CSS number, written with a point everywhere, which a number input would show in
 * the browser's region (1,5), and a typed comma is read as the point.
 */
const NUMBERS = {
  sizes: { label: 'Size', unit: 'px' },
  lineHeights: { label: 'Line height', unit: '' },
  letterSpacings: { label: 'Letter spacing', unit: 'em' },
} as const;

type NumberField = keyof typeof NUMBERS;

/** The cases a style may set (PHP FigmaFoundations::CASES). */
const CASES: ReadonlyArray<{ value: TextCase; label: string }> = [
  { value: 'uppercase', label: 'Uppercase' },
  { value: 'lowercase', label: 'Lowercase' },
  { value: 'capitalize', label: 'Capitalize' },
  { value: 'small-caps', label: 'Small caps' },
  { value: 'all-small-caps', label: 'All small caps' },
];

/** What a line height's Figma unit means for its value. */
const UNITS: Record<NonNullable<TextStyle['lineHeightUnit']>, string> = {
  percent: 'A percentage in Figma: drawn rounded to the pixel.',
  px: 'Pixels in Figma, kept as a ratio of the size.',
  auto: 'Auto in Figma: the font’s own line height.',
};

/** The tallest a style's name draws in its row, so a display size never swells the list. */
const SPECIMEN_MAX = 22;

const brand = useBrandStore();
const d = computed(() => brand.draft as BrandModel);
const style = computed(() => d.value.textStyles[props.index] as TextStyle);
const disabled = computed(() => !brand.editable);
const id = (field: string): string => `fl-brand-type-${style.value.slug}-${field}`;
const bpLabel = (bp: Breakpoint): string => (bp === 'base' ? 'Base' : bp.toUpperCase());

/** Whether the server refused a value of this style (its row opens and says so). */
const hasError = computed(() => brand.errors.some((e) => e.path?.startsWith(`brand.textStyles.${props.index}.`) === true));
const isCustom = computed(() => !LIBRARY_TEXT_STYLES.includes(style.value.slug));

/**
 * @pre event comes from a custom style's Name input.
 * @post Renames the style and emits renamed when its unsaved slug changed.
 */
function rename(event: Event): void {
  const prev = style.value.slug;
  const next = brand.renameTextStyle(prev, (event.target as HTMLInputElement).value);
  if (next !== prev) {
    emit('renamed', prev, next);
  }
}

/**
 * @pre field is a number field.
 * @post Returns the value it draws at the breakpoint being edited and the breakpoint that sets it: its own, else the
 *       nearest lower one's, as the CSS cascades it.
 */
function drawn(field: NumberField): { value: number | undefined; from: Breakpoint } {
  for (const step of BREAKPOINTS.slice(0, BREAKPOINTS.indexOf(props.bp) + 1).reverse()) {
    const value = style.value[field][step];
    if (value !== undefined) {
      return { value, from: step };
    }
  }
  return { value: undefined, from: 'base' };
}

/** The family the style draws with: its font's, else its slug. */
const family = computed(() => fontOf(d.value, style.value.font)?.family || style.value.font);

/** The row's specimen: the style's own family, weight, italic and case, at its size up to SPECIMEN_MAX px. */
const specimen = computed<CSSProperties>(() => {
  const size = drawn('sizes').value ?? 16;
  const smallCaps = style.value.case?.endsWith('small-caps') === true;
  return {
    fontFamily: fontStack(family.value),
    fontWeight: String(style.value.weight),
    fontStyle: style.value.italic ? 'italic' : 'normal',
    fontSize: `${Math.min(size, SPECIMEN_MAX)}px`,
    textTransform: (style.value.case !== null && !smallCaps ? style.value.case : 'none') as CSSProperties['textTransform'],
    fontVariantCaps: (smallCaps ? style.value.case : 'normal') as CSSProperties['fontVariantCaps'],
  };
});

/** The row's values at the breakpoint being edited, each marked when it is inherited from a lower one. */
const summary = computed(() =>
  (['sizes', 'lineHeights', 'letterSpacings'] as const).map((field) => {
    const { value, from } = drawn(field);
    const shown = value === undefined ? '—' : `${value < 0 ? '−' : ''}${Math.abs(value)}${NUMBERS[field].unit}`;
    return { field, text: shown, inherited: from !== props.bp, from };
  }),
);

/**
 * @pre none.
 * @post Returns WEIGHTS plus the style's weight when it is not one of them, ascending.
 */
function weightOptions(): number[] {
  const weight = style.value.weight;
  return WEIGHTS.includes(weight) ? WEIGHTS : [...WEIGHTS, weight].sort((a, b) => a - b);
}

/**
 * @pre slug is a font slug.
 * @post Returns how the font select names it: Principal or Secondary with its family, else its family, or the slug
 *       of a font the Brand lacks.
 */
function fontLabel(slug: string): string {
  const font = fontOf(d.value, slug);
  if (font === undefined) {
    return `${slug} (missing)`;
  }
  const role = slug === PRINCIPAL_FONT ? 'Principal' : slug === SECONDARY_FONT ? 'Secondary' : '';
  return role === '' ? font.family || slug : `${role} · ${font.family}`;
}

/**
 * @pre event comes from one of the style's number inputs.
 * @post The style's value of field at the breakpoint being edited is the input's number; above Base an emptied input
 *       removes it, so the value below holds; an empty Base or a partial number leaves it (and the input's own text)
 *       as it is (Q14).
 */
function setNumber(field: NumberField, event: Event): void {
  const raw = (event.target as HTMLInputElement).value.replace(',', '.');
  const at = props.bp;
  if (raw.trim() === '' && at !== 'base') {
    brand.edit((m) => {
      const target = m.textStyles[props.index];
      if (target !== undefined) {
        delete target[field][at];
      }
    });
    return;
  }
  if (raw.trim() === '' || !Number.isFinite(Number(raw))) {
    return;
  }
  brand.edit((m) => {
    const target = m.textStyles[props.index];
    if (target !== undefined) {
      target[field][at] = Number(raw);
    }
  });
}

/**
 * @pre field is a field of the style.
 * @post The style takes the value: its weight as a number, its font slug, italic or not, or its case (none for '').
 */
function set(field: 'weight' | 'font' | 'italic' | 'case', value: string | boolean): void {
  brand.edit((m) => {
    const target = m.textStyles[props.index];
    if (target === undefined) {
      return;
    }
    if (field === 'weight') {
      target.weight = Number(value);
    } else if (field === 'font') {
      target.font = String(value);
    } else if (field === 'italic') {
      target.italic = value === true;
    } else {
      target.case = value === '' ? null : (value as TextCase);
    }
  });
}

/**
 * @pre none.
 * @post Returns the server error of one of the style's fields (a number field's at the breakpoint being edited).
 */
function err(field: NumberField | 'weight' | 'font' | 'italic' | 'case'): string | null {
  return brand.errorFor(field in NUMBERS ? `textStyles.${props.index}.${field}.${props.bp}` : `textStyles.${props.index}.${field}`);
}
</script>

<template>
  <div class="fl-brand-ts" :class="{ 'fl-brand-ts--open': open }" :data-style="style.slug">
    <div class="fl-brand-ts__row">
      <button
        :id="id('toggle')"
        type="button"
        class="fl-brand-ts__toggle"
        :aria-expanded="open ? 'true' : 'false'"
        :aria-controls="id('editor')"
        data-action="toggle-style"
        @click="emit('toggle')"
      >
        <Icon class="fl-brand-ts__chevron" :name="open ? 'chevron-down' : 'chevron-right'" :size="14" />
        <span class="fl-brand-type__label" :style="specimen">{{ style.name || style.slug }}</span>
        <span v-if="hasError" class="fl-brand-ts__error-dot" aria-hidden="true" />
        <span v-if="hasError" class="fl-ed-visually-hidden">, has errors</span>
      </button>
      <ProvenanceBadge :of="`textStyle:${style.slug}`" />
      <span class="fl-brand-ts__summary" aria-hidden="true">
        <span class="fl-brand-ts__family">{{ family }} · {{ style.weight }}{{ style.italic ? ' italic' : '' }}</span>
        <span v-for="part in summary" :key="part.field" class="fl-brand-ts__value" :class="{ 'fl-brand-ts__value--inherited': part.inherited }" :title="part.inherited ? `From ${bpLabel(part.from)}` : undefined">{{ part.text }}</span>
      </span>
    </div>

    <div v-if="open" :id="id('editor')" class="fl-brand-ts__editor" role="group" :aria-labelledby="id('toggle')">
      <template v-if="isCustom">
        <div class="fl-brand-ts__field fl-brand-ts__field--wide">
          <label :for="id('name')">Name</label>
          <input :id="id('name')" type="text" :value="style.name" :disabled="disabled" data-field="name" @input="rename" />
          <p class="fl-brand-ts__hint">Class: <code>fl-text-{{ style.slug }}</code></p>
        </div>
        <div v-if="!disabled" class="fl-brand-ts__field fl-brand-ts__field--remove">
          <button type="button" class="btn small" data-action="remove-text-style" @click="brand.removeTextStyle(style.slug)">Remove</button>
        </div>
      </template>
      <div class="fl-brand-ts__field fl-brand-ts__field--wide">
        <label :id="id('font-label')" :for="id('font')">Font</label>
        <SelectMenu
          :id="id('font')"
          :model-value="style.font"
          :options="[...(fontOf(d, style.font) === undefined ? [style.font] : []), ...d.fonts.map((font) => font.slug)].map((slug) => ({ value: slug, label: fontLabel(slug) }))"
          :labelledby="id('font-label')"
          :disabled="disabled"
          :invalid="err('font') !== null"
          data-field="font"
          @update:model-value="set('font', $event ?? style.font)"
        />
        <p v-if="err('font')" class="fl-brand-ts__error">{{ err('font') }}</p>
      </div>
      <div class="fl-brand-ts__field">
        <label :id="id('weight-label')" :for="id('weight')">Weight</label>
        <SelectMenu
          :id="id('weight')"
          :model-value="String(style.weight)"
          :options="weightOptions().map((w) => ({ value: String(w), label: String(w) }))"
          :labelledby="id('weight-label')"
          :disabled="disabled"
          :invalid="err('weight') !== null"
          data-field="weight"
          @update:model-value="set('weight', $event ?? String(style.weight))"
        />
        <p v-if="err('weight')" class="fl-brand-ts__error">{{ err('weight') }}</p>
      </div>
      <div class="fl-brand-ts__field">
        <label :id="id('case-label')" :for="id('case')">Case</label>
        <SelectMenu
          :id="id('case')"
          :model-value="style.case"
          :options="CASES"
          empty-label="As typed"
          :labelledby="id('case-label')"
          :disabled="disabled"
          data-field="case"
          @update:model-value="set('case', $event ?? '')"
        />
      </div>

      <div v-for="(spec, field) in NUMBERS" :key="field" class="fl-brand-ts__field">
        <label :for="id(field)">{{ spec.label }}<template v-if="spec.unit"> ({{ spec.unit }})</template></label>
        <input
          :id="id(field)"
          type="text"
          inputmode="decimal"
          autocomplete="off"
          :value="style[field][bp] ?? ''"
          :placeholder="bp === 'base' ? undefined : String(drawn(field).value ?? '')"
          :disabled="disabled"
          :aria-invalid="err(field) ? 'true' : undefined"
          :aria-describedby="`${id(field)}-hint`"
          :data-field="field"
          @input="setNumber(field, $event)"
        />
        <p :id="`${id(field)}-hint`" class="fl-brand-ts__hint" :class="{ 'fl-brand-ts__error': err(field) }">
          <template v-if="err(field)">{{ err(field) }}</template>
          <template v-else-if="bp !== 'base' && style[field][bp] === undefined && drawn(field).value !== undefined">Inherits {{ drawn(field).value }} from {{ bpLabel(drawn(field).from) }}</template>
          <template v-else-if="field === 'lineHeights' && style.lineHeightUnit !== null"><span :data-unit="style.lineHeightUnit">{{ UNITS[style.lineHeightUnit] }}</span></template>
        </p>
      </div>
      <div class="fl-brand-ts__field fl-brand-ts__field--switch">
        <SwitchField :id="id('italic')" label="Italic" :model-value="style.italic" :disabled="disabled" data-field="italic" @update:model-value="(v) => set('italic', v)" />
      </div>
    </div>
  </div>
</template>

<style scoped>
.fl-brand-ts {
  border-bottom: 1px solid var(--fl-ed-border);
}

.fl-brand-ts:last-child {
  border-bottom: 0;
}

.fl-brand-ts__row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 5.75rem minmax(0, auto);
  align-items: center;
  gap: 0.75rem;
  min-height: 2.75rem;
}

.fl-brand-ts__toggle {
  display: flex;
  align-items: center;
  gap: 0.375rem;
  min-width: 0;
  min-height: 2.75rem;
  padding: 0;
  border: 0;
  background: none;
  color: var(--fl-ed-fg);
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.fl-brand-ts__chevron {
  flex: none;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-type__label {
  overflow: hidden;
  line-height: 1.25;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.fl-brand-ts__error-dot {
  flex: none;
  width: 0.4375rem;
  height: 0.4375rem;
  border-radius: 50%;
  background: var(--fl-ed-error);
}

.fl-brand-ts__summary {
  display: flex;
  gap: 0.625rem;
  min-width: 0;
  justify-content: flex-end;
  color: var(--fl-ed-fg-muted);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.6875rem;
  white-space: nowrap;
}

.fl-brand-ts__family {
  overflow: hidden;
  text-overflow: ellipsis;
}

.fl-brand-ts__value {
  min-width: 3.25rem;
  text-align: right;
  color: var(--fl-ed-fg);
}

.fl-brand-ts__value--inherited {
  color: var(--fl-ed-fg-muted);
  font-style: italic;
}

.fl-brand-ts__editor {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 0.75rem 1rem;
  margin: 0 0 0.75rem 1.25rem;
  padding: 0.875rem;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg-subtle);
}

.fl-brand-ts__field {
  display: grid;
  align-content: start;
  gap: 0.25rem;
  min-width: 0;
}

.fl-brand-ts__field--wide {
  grid-column: span 2;
}

.fl-brand-ts__field--switch {
  align-content: start;
  padding-top: 1.5rem;
}

.fl-brand-ts__field--remove {
  grid-column: span 2;
  align-content: start;
  justify-items: end;
  padding-top: 1.375rem;
}

.fl-brand-ts__field label {
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
  font-weight: 600;
}

.fl-brand-ts__field .fl-sm {
  font-size: 0.8125rem;
}

.fl-brand-ts__field input {
  width: 100%;
  min-width: 0;
  height: var(--fl-ed-control-height);
  padding: 0 0.5rem;
  box-sizing: border-box;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 0.8125rem;
}

.fl-brand-ts__field input {
  font-family: var(--fl-ed-font-mono);
}

.fl-brand-ts__field input::placeholder {
  color: var(--fl-ed-fg-muted);
  font-style: italic;
}

.fl-brand-ts__field [aria-invalid='true'] {
  border-color: var(--fl-ed-error);
}

.fl-brand-ts__hint {
  min-height: 1rem;
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
}

.fl-brand-ts__error {
  margin: 0;
  color: var(--fl-ed-error);
  font-size: 0.6875rem;
}

/* A medium column: the family (usually one for every style) leaves the summary, the fields go two by two. */
@container type-scale (width < 40rem) {
  .fl-brand-ts__family {
    display: none;
  }

  .fl-brand-ts__editor {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

/* A narrow column: the summary on a second, tight line under the name. */
@container type-scale (width < 28rem) {
  .fl-brand-ts__row {
    grid-template-columns: minmax(0, 1fr) auto;
    row-gap: 0;
    padding-bottom: 0.5rem;
  }

  .fl-brand-ts__toggle {
    min-height: 2.25rem;
  }

  .fl-brand-ts__summary {
    grid-column: 1 / -1;
    justify-content: flex-start;
    padding-left: 1.25rem;
  }

  .fl-brand-ts__editor {
    margin-left: 0;
  }
}
</style>
