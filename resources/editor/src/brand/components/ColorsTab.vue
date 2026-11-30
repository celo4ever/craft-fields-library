<script setup lang="ts">
import { computed } from 'vue';
import AuditList from './AuditList.vue';
import BrandCard from './BrandCard.vue';
import BrandFold from './BrandFold.vue';
import ColorField from './ColorField.vue';
import ContrastCard from './ContrastCard.vue';
import GroundsCard from './GroundsCard.vue';
import OtherColours from './OtherColours.vue';
import ProvenanceSummary from './ProvenanceSummary.vue';
import StopEditor from './StopEditor.vue';
import SwitchField from './SwitchField.vue';
import TextField from './TextField.vue';
import { auditColors } from '../audits';
import { useGroupFields } from '../groupFields';
import { BASE_STOP, LIBRARY_GROUPS, activeColors, groupOf, groupStops } from '../model';
import { useBrandStore } from '../store';
import type { BrandModel, ColorGroup, PreviewPreset } from '../types';
import SelectMenu from '../../presets/ui/SelectMenu.vue';

/**
 * The Colours tab (E97–E103) in three levels: what every Brand sets, the primary accent with its role and the neutral
 * scale; More colours, folded: the secondary accent, the Other colours (the Brand's own scales and its single colours)
 * and the gradient between the colours that are on; and Advanced, folded: the Background tones. The colour audit and
 * the presets' contrast follow. A group is edited by one colour, its 500 stop, from which its ten stops are generated,
 * or stop by stop (a Figma file's designed stops, decision 3 of BRAND-TOKENS.md §12).
 */
defineProps<{ presets: ReadonlyArray<PreviewPreset>; previewUrl: string; cpUrl: string }>();

const GRADIENT_ENDS = ['from', 'to'] as const;
// The groups every Brand sets, outside More colours.
const ALWAYS = ['primary', 'neutral'];

const brand = useBrandStore();
const d = computed(() => brand.draft as BrandModel);
const disabled = computed(() => !brand.editable);
const findings = computed(() => auditColors(d.value));
const secondary = computed(() => groupOf(d.value, 'secondary'));
const { base, groupError, stopKeys } = useGroupFields();

/** More colours' line: the secondary accent, how many scales and single colours, the gradient. */
const moreSummary = computed(() => {
  const scales = d.value.colorGroups.filter((g) => !LIBRARY_GROUPS.includes(g.slug)).length;
  const singles = d.value.colors.filter((c) => c.group === null).length;
  return [
    `Secondary accent ${secondary.value?.enabled ? 'on' : 'off'}`,
    `${scales} ${scales === 1 ? 'scale' : 'scales'}, ${singles} single ${singles === 1 ? 'colour' : 'colours'}`,
    `Gradient ${d.value.gradient.enabled ? 'on' : 'off'}`,
  ].join(' · ');
});

/** How many of the save's errors fall in More colours: a group or a colour beyond primary and neutral, the gradient. */
const moreErrors = computed(
  () =>
    brand.errors.filter((e) => {
      const [root, at, index] = e.path.split('.');
      if (root !== 'brand') return false;
      if (at === 'gradient') return true;
      if (at === 'colorGroups') return !ALWAYS.includes(d.value.colorGroups[Number(index)]?.slug ?? '');
      if (at === 'colors') return !ALWAYS.includes(d.value.colors[Number(index)]?.group ?? '');
      return false;
    }).length,
);

/** How many of the save's errors fall in Advanced: a Background tone's ink. */
const advancedErrors = computed(() => brand.errors.filter((e) => e.path.startsWith('brand.grounds.')).length);

/** The gradient end options: the 500 stop of each group that is on, plus a stored end none of them is. */
const gradientOptions = computed(() => {
  const options = d.value.colorGroups
    .filter((g) => g.enabled)
    .map((g: ColorGroup) => ({ value: `${g.slug}-${BASE_STOP}`, label: `${g.role || g.name} (${base(g.slug)})` }));
  for (const end of [d.value.gradient.from, d.value.gradient.to]) {
    if (end !== null && !options.some((o) => o.value === end)) {
      const exists = d.value.colors.some((c) => c.slug === end);
      options.push({ value: end, label: `${end} (${exists ? 'off' : 'not in the Brand'})` });
    }
  }
  return options;
});

/** The gradient result bar's background, or null for the empty pattern. */
const gradientBar = computed(() => {
  const colors = activeColors(d.value);
  const from = colors[d.value.gradient.from ?? ''];
  const to = colors[d.value.gradient.to ?? ''];
  return from !== undefined && to !== undefined ? `linear-gradient(90deg, ${from}, ${to})` : null;
});

/**
 * @pre event comes from a gradient select.
 * @post The gradient's from or to end is the chosen colour.
 */
function setEnd(which: 'from' | 'to', value: string | null): void {
  brand.edit((m) => {
    m.gradient[which] = value;
  });
}
</script>

<template>
  <div class="fl-brand-tab">
    <BrandCard title="Primary accent" heading-id="fl-brand-primary-title">
      <template #aside><ProvenanceSummary :keys="stopKeys('primary')" /></template>
      <div class="fl-brand-tab__group">
        <ColorField
          id="fl-brand-primary"
          label="Colour"
          :model-value="base('primary')"
          :stops="groupStops(d, 'primary')"
          :chips="false"
          :disabled="disabled"
          :error="groupError('primary', 'hex')"
          provenance="group:primary"
          @update:model-value="(v) => brand.setGroupColor('primary', v)"
        />
        <TextField
          id="fl-brand-primary-role"
          label="Role"
          help="What this colour communicates, e.g. “Primary action”."
          :model-value="groupOf(d, 'primary')?.role ?? ''"
          :disabled="disabled"
          :error="groupError('primary', 'role')"
          @update:model-value="(v) => brand.setGroup('primary', { role: v })"
        />
      </div>
      <StopEditor group="primary" label="Primary" :disabled="disabled" />
    </BrandCard>

    <BrandCard title="Neutral scale" heading-id="fl-brand-neutral-title">
      <template #aside><ProvenanceSummary :keys="stopKeys('neutral')" /></template>
      <ColorField
        id="fl-brand-neutral"
        label="Colour"
        :model-value="base('neutral')"
        :stops="groupStops(d, 'neutral')"
        :chips="false"
        :disabled="disabled"
        :error="groupError('neutral', 'hex')"
        provenance="group:neutral"
        @update:model-value="(v) => brand.setGroupColor('neutral', v)"
      />
      <StopEditor group="neutral" label="Neutral" :disabled="disabled" />
    </BrandCard>

    <BrandFold name="more" title="More colours" :summary="moreSummary" :errors="moreErrors">
      <BrandCard>
        <SwitchField
          id="fl-brand-secondary-on"
          label="Use secondary accent"
          :model-value="secondary?.enabled ?? false"
          :disabled="disabled"
          @update:model-value="(v) => brand.setGroup('secondary', { enabled: v })"
        />
        <template v-if="secondary?.enabled">
          <div class="fl-brand-tab__group">
            <ColorField
              id="fl-brand-secondary"
              label="Colour"
              :model-value="base('secondary')"
              :stops="groupStops(d, 'secondary')"
              :chips="false"
              :disabled="disabled"
              :error="groupError('secondary', 'hex')"
              provenance="group:secondary"
              @update:model-value="(v) => brand.setGroupColor('secondary', v)"
            />
            <TextField
              id="fl-brand-secondary-role"
              label="Role"
              help="What this colour communicates, e.g. “Secondary action”."
              :model-value="secondary?.role ?? ''"
              :disabled="disabled"
              :error="groupError('secondary', 'role')"
              @update:model-value="(v) => brand.setGroup('secondary', { role: v })"
            />
          </div>
          <StopEditor group="secondary" label="Secondary" :disabled="disabled" />
        </template>
      </BrandCard>

      <OtherColours :disabled="disabled" />

      <BrandCard>
        <SwitchField
          id="fl-brand-gradient-on"
          label="Enable gradient"
          :model-value="d.gradient.enabled"
          :disabled="disabled"
          @update:model-value="(v) => brand.edit((m) => (m.gradient.enabled = v))"
        />
        <template v-if="d.gradient.enabled">
          <div class="fl-brand-tab__pair">
            <div v-for="which in GRADIENT_ENDS" :key="which" class="fl-brand-tab__select">
              <label :id="`fl-brand-gradient-${which}-label`" :for="`fl-brand-gradient-${which}`">{{ which === 'from' ? 'From' : 'To' }}</label>
              <SelectMenu
                :id="`fl-brand-gradient-${which}`"
                :model-value="d.gradient[which]"
                :options="gradientOptions"
                placeholder="Choose…"
                :labelledby="`fl-brand-gradient-${which}-label`"
                :disabled="disabled"
                :invalid="brand.errorFor(`gradient.${which}`) !== null"
                :title="brand.errorFor(`gradient.${which}`) ?? undefined"
                @update:model-value="setEnd(which, $event)"
              />
            </div>
          </div>
          <div class="fl-brand-tab__result-label">Result</div>
          <div class="fl-brand-gradient" data-gradient-bar :style="gradientBar ? { background: gradientBar } : undefined"></div>
        </template>
      </BrandCard>
    </BrandFold>

    <BrandFold name="advanced" title="Advanced" summary="Background tones: what each text and accent takes on each background" :errors="advancedErrors">
      <GroundsCard :disabled="disabled" />
    </BrandFold>

    <AuditList label="Colour audit" :findings="findings" />
    <ContrastCard :presets="presets" :preview-url="previewUrl" :cp-url="cpUrl" />
  </div>
</template>

<style scoped>
.fl-brand-tab {
  display: grid;
  gap: 0.875rem;
}

.fl-brand-tab__group {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  align-items: start;
  gap: 0.75rem 1.25rem;
}

.fl-brand-tab__pair {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.5rem;
}

.fl-brand-tab__select {
  display: grid;
  gap: 0.25rem;
}

.fl-brand-tab__select label,
.fl-brand-tab__result-label {
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-tab__select .fl-sm {
  font-size: 0.8125rem;
}

.fl-brand-gradient {
  height: 3rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius);
  background: repeating-conic-gradient(var(--fl-ed-bg-muted) 0 25%, var(--fl-ed-bg) 0 50%) 0 0 / 12px 12px;
}
</style>
