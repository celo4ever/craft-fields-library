<script setup lang="ts">
import { computed, ref, useId } from 'vue';
import ColorField from './ColorField.vue';
import ProvenanceBadge from './ProvenanceBadge.vue';
import TextField from './TextField.vue';
import ModalDialog from '../../presets/ui/ModalDialog.vue';
import { useBrandStore } from '../store';
import type { BrandModel } from '../types';

/**
 * The Brand's single colours, those of no group (a Figma file's «navy/bg», or the Brand's own), as one table: each its
 * colour, its name, its token (a stored colour's slug never changes, since presets reference it) and its badge; added
 * and removed here, a removal asked first, since presets that use it stop validating (the save warns). It is the second
 * part of the Other colours card (OtherColours), whose header sums up its Figma badges.
 */
const props = defineProps<{ disabled: boolean }>();

const brand = useBrandStore();
const id = `fl-brand-named-${useId()}`;
const removing = ref<string | null>(null);
const named = computed(() => (brand.draft as BrandModel).colors.filter((c) => c.group === null));
const stored = (slug: string): boolean => (brand.saved?.colors ?? []).some((c) => c.slug === slug);
/** The server's error on a colour's name or token, at its row: a token is its slug, path colors.<index>.slug. */
const errorOf = (slug: string): string | null => {
  const index = (brand.draft as BrandModel).colors.findIndex((c) => c.slug === slug && c.group === null);
  return brand.errorFor(`colors.${index}.slug`) ?? brand.errorFor(`colors.${index}.name`);
};

/**
 * @pre removing names a colour.
 * @post It is removed and the question closes.
 */
function confirmRemove(): void {
  if (removing.value !== null) {
    brand.removeNamedColor(removing.value);
  }
  removing.value = null;
}
</script>

<template>
  <div class="fl-brand-named-part">
    <p v-if="named.length === 0" class="fl-brand-named__empty">No single colours yet. A Figma file’s colours outside a scale («navy/bg») come here when its foundations load.</p>
    <div v-else class="fl-brand-named">
      <div class="fl-brand-named__row fl-brand-named__row--head" aria-hidden="true">
        <span>Colour</span>
        <span>Name</span>
        <span>Token</span>
        <span />
        <span />
      </div>
      <div v-for="(color, i) in named" :key="stored(color.slug) ? `stored:${color.slug}` : `new:${i}`" class="fl-brand-named__row" data-named-color :data-color="color.slug">
        <ColorField
          :id="`${id}-${i}`"
          class="fl-brand-named__color"
          :label="`Colour of ${color.name || color.slug}`"
          hide-label
          :model-value="color.hex"
          :chips="false"
          :disabled="props.disabled"
          @update:model-value="(v) => brand.setNamedColor(color.slug, v)"
        />
        <TextField
          :id="`${id}-${i}-name`"
          class="fl-brand-named__name"
          :label="`Name of ${color.slug}`"
          hide-label
          :model-value="color.name"
          :disabled="props.disabled"
          :error="errorOf(color.slug)"
          @update:model-value="(v) => brand.renameNamedColor(color.slug, v)"
        />
        <code class="fl-brand-named__token" :title="stored(color.slug) ? `${color.slug}: the token presets use` : `${color.slug}: its token once saved, which follows the name until then`">{{ color.slug }}<span v-if="!stored(color.slug)" class="fl-brand-named__new"> · new</span></code>
        <span class="fl-brand-named__badge"><ProvenanceBadge :of="`color:${color.slug}`" /></span>
        <button v-if="!props.disabled" type="button" class="fl-brand-named__remove" :aria-label="`Remove colour ${color.name}`" data-action="remove-named" @click="removing = color.slug">✕</button>
        <span v-else />
      </div>
    </div>
    <button v-if="!props.disabled" type="button" class="fl-brand-named__add" data-action="add-named" @click="brand.addNamedColor()">+ Add single colour</button>

    <ModalDialog :open="removing !== null" :title="`Remove the colour ${removing ?? ''}?`" :described-by="`${id}-remove`" @close="removing = null">
      <p :id="`${id}-remove`">Presets that use this colour stop validating until it is back; saving lists them.</p>
      <template #footer>
        <button type="button" class="btn" data-action="cancel-remove-named" @click="removing = null">Cancel</button>
        <button type="button" class="btn submit" data-action="confirm-remove-named" @click="confirmRemove">Remove</button>
      </template>
    </ModalDialog>
  </div>
</template>

<style scoped>
.fl-brand-named-part {
  display: grid;
  gap: 0.75rem;
}

.fl-brand-named {
  container-type: inline-size;
  display: grid;
}

.fl-brand-named__row {
  display: grid;
  grid-template-columns: 9.75rem minmax(0, 1fr) minmax(0, 1fr) 5.75rem 1.75rem;
  grid-template-areas: 'color name token badge remove';
  align-items: center;
  gap: 0.5rem;
  padding: 0.375rem 0;
  border-bottom: 1px solid var(--fl-ed-border);
}

.fl-brand-named__row:last-child {
  border-bottom: 0;
}

.fl-brand-named__row--head {
  padding-top: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
  font-weight: 600;
}

.fl-brand-named__color {
  grid-area: color;
}

.fl-brand-named__name {
  grid-area: name;
}

.fl-brand-named__token {
  grid-area: token;
  overflow: hidden;
  color: var(--fl-ed-fg-muted);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.6875rem;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.fl-brand-named__new {
  color: var(--fl-ed-station-ready-fg);
}

.fl-brand-named__badge {
  grid-area: badge;
  display: flex;
}

.fl-brand-named__remove {
  grid-area: remove;
  width: 1.75rem;
  height: 1.75rem;
  padding: 0;
  border: 0;
  border-radius: var(--fl-ed-radius-sm);
  background: none;
  color: var(--fl-ed-fg-muted);
  cursor: pointer;
}

.fl-brand-named__remove:hover {
  background: var(--fl-ed-error-bg);
  color: var(--fl-ed-error);
}

.fl-brand-named__empty {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
}

.fl-brand-named__add {
  width: 100%;
  padding: 0.5rem;
  border: 1px dashed var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: none;
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.75rem;
  cursor: pointer;
}

.fl-brand-named__add:hover {
  border-color: var(--fl-ed-fg-muted);
  color: var(--fl-ed-fg);
}

/* A narrow column: each colour on two lines, its token and badge under its name. */
@container (width < 32rem) {
  .fl-brand-named__row--head {
    display: none;
  }

  .fl-brand-named__row {
    grid-template-columns: 9.75rem minmax(0, 1fr) 1.75rem;
    grid-template-areas:
      'color name remove'
      'token token badge';
    row-gap: 0.25rem;
  }

  .fl-brand-named__badge {
    justify-content: flex-end;
  }
}
</style>
