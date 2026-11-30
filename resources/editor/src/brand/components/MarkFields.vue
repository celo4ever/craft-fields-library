<script setup lang="ts">
import { computed } from 'vue';
import SwitchField from './SwitchField.vue';
import TextField from './TextField.vue';
import { MARK_GRADIENT, gradientActive, markSpecimen } from '../css';
import { PRINCIPAL_FONT, SECONDARY_FONT, activeGroups, groupColors, groupOf } from '../model';
import { useBrandStore } from '../store';
import type { BrandFont, BrandMark, BrandModel, MarkDecoration, TextCase } from '../types';
import SelectMenu from '../../presets/ui/SelectMenu.vue';

/**
 * One text mark (docs/figma/TEXT-MARKS.md), the Brand's own or one its Figma source declares: its name, its colour (a
 * colour of a group that is on, a named colour, white or black, or the Brand's gradient while it is on), weight,
 * font, italic, decoration and case, each left as the text has it when unset (a declared mark's italic off is upright,
 * as its file says, not unset), its badge and a live specimen. A
 * declared mark is not removed here (its file's next load owns it). What it sets and the page does not edit (a fill,
 * a letter spacing, a size) is kept. Editors give it to words from a heading's or a rich text's «Styles» menu.
 */
const props = defineProps<{ index: number }>();

/** The weights offered, as the type scale's; a stored weight outside them is kept as an extra option. */
const WEIGHTS = [300, 400, 500, 600, 700];


const DECORATIONS: ReadonlyArray<{ value: MarkDecoration; label: string }> = [
  { value: 'underline', label: 'Underline' },
  { value: 'line-through', label: 'Line-through' },
];

const CASES: ReadonlyArray<{ value: TextCase; label: string }> = [
  { value: 'uppercase', label: 'Uppercase' },
  { value: 'lowercase', label: 'Lowercase' },
  { value: 'capitalize', label: 'Capitalize' },
  { value: 'small-caps', label: 'Small caps' },
  { value: 'all-small-caps', label: 'All small caps' },
];

const FIELDS = ['color', 'weight', 'font', 'decoration', 'case'] as const;

const brand = useBrandStore();
const d = computed(() => brand.draft as BrandModel);
const mark = computed(() => d.value.marks[props.index] as BrandMark);
const disabled = computed(() => !brand.editable);
const id = (name: string): string => `fl-brand-mark-${props.index}-${name}`;

/** The colours offered, by group: every group that is on, with its colours' stops. */
const groups = computed(() =>
  activeGroups(d.value).map((slug) => ({
    slug,
    name: groupOf(d.value, slug)?.name ?? slug,
    colors: groupColors(d.value, slug).map((c) => ({ slug: c.slug, stop: c.slug.slice(slug.length + 1) })),
  })),
);
const gradient = computed(() => gradientActive(d.value));
/** The colours of no group, and the keywords, a mark may also take. */
const named = computed(() => d.value.colors.filter((c) => c.group === null).map((c) => ({ slug: c.slug, label: c.name || c.slug })));
const KEYWORDS = [
  { slug: 'white', label: 'White' },
  { slug: 'black', label: 'Black' },
];
const own = computed(() => brand.ownMark(mark.value));
const weights = computed(() => (mark.value.weight === null || WEIGHTS.includes(mark.value.weight) ? WEIGHTS : [...WEIGHTS, mark.value.weight].sort((a, b) => a - b)));
const specimen = computed(() => markSpecimen(mark.value, d.value));

/** A stored colour the page does not offer (a removed colour, a group or the gradient turned off), kept visible to change it. */
const lostColor = computed(() => {
  const color = mark.value.color;
  const offered =
    color === MARK_GRADIENT
      ? gradient.value
      : groups.value.some((group) => group.colors.some((c) => c.slug === color)) || named.value.some((c) => c.slug === color) || KEYWORDS.some((k) => k.slug === color);
  if (color === null || offered) {
    return null;
  }
  return { value: color, label: color === MARK_GRADIENT || d.value.colors.some((c) => c.slug === color) ? `${color} (off)` : `${color} (not in the Brand)` };
});

/**
 * @pre font is one of the Brand's fonts.
 * @post Returns how the font select names it: Principal font, Secondary font, else its family.
 */
function fontLabel(font: BrandFont): string {
  return font.slug === PRINCIPAL_FONT ? 'Principal font' : font.slug === SECONDARY_FONT ? 'Secondary font' : font.family || font.slug;
}

/** The server's errors on this mark: the mark's own (it sets nothing), then each property's. */
const errors = computed(() => [brand.errorFor(`marks.${props.index}`), ...FIELDS.map((field) => brand.errorFor(`marks.${props.index}.${field}`))].filter((e): e is string => e !== null));

/**
 * @pre field is a property of the mark.
 * @post The draft mark's field is value.
 */
function set<K extends keyof BrandMark>(field: K, value: BrandMark[K]): void {
  brand.edit((m) => {
    const target = m.marks[props.index];
    if (target !== undefined) {
      target[field] = value;
    }
  });
}

/** The colours a mark may take: a stored one the page does not offer, the gradient, each group's stops, the named colours and the keywords. */
const colorChoices = computed(() => [
  ...(lostColor.value === null ? [] : [lostColor.value]),
  ...(gradient.value ? [{ value: MARK_GRADIENT, label: 'Brand gradient' }] : []),
  ...groups.value.flatMap((group) => group.colors.map((color) => ({ value: color.slug, label: `${group.name} ${color.stop}`, group: group.name }))),
  ...named.value.map((color) => ({ value: color.slug, label: color.label, group: 'Named colours' })),
  ...KEYWORDS.map((keyword) => ({ value: keyword.slug, label: keyword.label, group: 'Keywords' })),
]);

/**
 * @pre raw comes from the select of field (null: the text's own).
 * @post The draft mark's field is the chosen value, or null for the text's own; a weight as a number. A colour chosen
 *       replaces the mark's fill, since a mark takes one or the other.
 */
function choose(field: (typeof FIELDS)[number], raw: string | null): void {
  if (field === 'weight') {
    set('weight', raw === null ? null : Number(raw));
    return;
  }
  if (field === 'color' && raw !== null) {
    set('fill', null);
  }
  set(field, raw as BrandMark[typeof field]);
}
</script>

<template>
  <div class="fl-brand-mark" data-mark-row>
    <div class="fl-brand-mark__head">
      <TextField
        :id="id('name')"
        label="Name"
        :model-value="mark.name"
        :disabled="disabled"
        :error="brand.errorFor(`marks.${index}.name`)"
        :help="mark.slug !== '' ? `Class: fl-mark-${mark.slug}` : 'Its class is set once saved, and kept when the mark is renamed.'"
        :provenance="mark.slug !== '' ? `mark:${mark.slug}` : undefined"
        @update:model-value="(v) => set('name', String(v))"
      />
      <p class="fl-brand-mark__specimen" data-mark-specimen>Some <span :style="specimen">marked words</span> in a title</p>
      <button v-if="!disabled && own" type="button" class="fl-brand-mark__remove" :aria-label="`Remove mark ${mark.name}`" data-action="remove-mark" @click="brand.removeMark(index)">✕</button>
    </div>
    <div class="fl-brand-mark__grid">
      <div class="fl-brand-mark__select">
        <label :id="id('color-label')" :for="id('color')">Colour</label>
        <SelectMenu
          :id="id('color')"
          :model-value="mark.color"
          :options="colorChoices"
          :empty-label="mark.fill !== null ? 'Its Figma fill (changed in Figma)' : 'The text’s'"
          :labelledby="id('color-label')"
          :disabled="disabled || mark.fill !== null"
          :invalid="brand.errorFor(`marks.${index}.color`) !== null"
          @update:model-value="choose('color', $event)"
        />
      </div>
      <div class="fl-brand-mark__select">
        <label :id="id('weight-label')" :for="id('weight')">Weight</label>
        <SelectMenu
          :id="id('weight')"
          :model-value="mark.weight === null ? null : String(mark.weight)"
          :options="weights.map((w) => ({ value: String(w), label: String(w) }))"
          empty-label="The text’s"
          :labelledby="id('weight-label')"
          :disabled="disabled"
          :invalid="brand.errorFor(`marks.${index}.weight`) !== null"
          @update:model-value="choose('weight', $event)"
        />
      </div>
      <div class="fl-brand-mark__select">
        <label :id="id('font-label')" :for="id('font')">Font</label>
        <SelectMenu
          :id="id('font')"
          :model-value="mark.font"
          :options="[
            ...(mark.font !== null && !d.fonts.some((f) => f.slug === mark.font) ? [{ value: mark.font, label: `${mark.font} (not in the Brand)` }] : []),
            ...d.fonts.map((font) => ({ value: font.slug, label: fontLabel(font) })),
          ]"
          empty-label="The text’s"
          :labelledby="id('font-label')"
          :disabled="disabled"
          :invalid="brand.errorFor(`marks.${index}.font`) !== null"
          @update:model-value="choose('font', $event)"
        />
      </div>
      <div class="fl-brand-mark__select">
        <label :id="id('decoration-label')" :for="id('decoration')">Decoration</label>
        <SelectMenu
          :id="id('decoration')"
          :model-value="mark.decoration"
          :options="DECORATIONS"
          empty-label="None"
          :labelledby="id('decoration-label')"
          :disabled="disabled"
          @update:model-value="choose('decoration', $event)"
        />
      </div>
      <div class="fl-brand-mark__select">
        <label :id="id('case-label')" :for="id('case')">Case</label>
        <SelectMenu
          :id="id('case')"
          :model-value="mark.case"
          :options="CASES"
          empty-label="The text’s"
          :labelledby="id('case-label')"
          :disabled="disabled"
          @update:model-value="choose('case', $event)"
        />
      </div>
      <div class="fl-brand-mark__switch">
        <SwitchField :id="id('italic')" label="Italic" :model-value="mark.italic === true" :disabled="disabled" @update:model-value="(v) => set('italic', v ? true : own ? null : false)" />
      </div>
    </div>
    <p v-for="error in errors" :key="error" class="fl-brand-mark__error">{{ error }}</p>
  </div>
</template>

<style scoped>
.fl-brand-mark {
  container-type: inline-size;
  display: grid;
  gap: 0.625rem;
  padding: 0.875rem 0;
  border-bottom: 1px solid var(--fl-ed-border);
}

.fl-brand-mark:first-of-type {
  padding-top: 0.25rem;
}

.fl-brand-mark__head {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) 1.75rem;
  align-items: start;
  gap: 0.75rem;
}

.fl-brand-mark__remove {
  width: 1.75rem;
  height: 1.75rem;
  margin-top: 1.4rem;
  padding: 0;
  border: 0;
  border-radius: var(--fl-ed-radius-sm);
  background: none;
  color: var(--fl-ed-fg-muted);
  cursor: pointer;
}

.fl-brand-mark__remove:hover {
  background: var(--fl-ed-error-bg);
  color: var(--fl-ed-error);
}

.fl-brand-mark__specimen {
  line-height: var(--fl-ed-control-height);
  text-overflow: ellipsis;
  margin: 1.3rem 0 0;
  padding: 0 0.75rem;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg-subtle);
  font-size: 1rem;
  white-space: nowrap;
  overflow: hidden;
}

.fl-brand-mark__grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 0.625rem 0.75rem;
}

.fl-brand-mark__switch {
  display: flex;
  align-items: end;
  min-height: 100%;
}

@container (width < 32rem) {
  .fl-brand-mark__head {
    grid-template-columns: minmax(0, 1fr) 1.75rem;
  }

  .fl-brand-mark__specimen {
    grid-column: 1 / -1;
    grid-row: 2;
    margin-top: 0;
  }

  .fl-brand-mark__grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

.fl-brand-mark__select {
  display: grid;
  gap: 0.25rem;
}

.fl-brand-mark__select label {
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-mark__select .fl-sm {
  font-size: 0.8125rem;
}

.fl-brand-mark__error {
  margin: 0;
  font-size: 0.6875rem;
  color: var(--fl-ed-error);
}
</style>
