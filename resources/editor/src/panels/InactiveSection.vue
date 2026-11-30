<script setup lang="ts">
/**
 * «Inactive» (§0.2.2, E23, E53): the stored values of the node that have no control here, kept in the
 * preset until cleared: where each is set, its value and why it has no control. Clear removes every entry of
 * one as one undo step; read-only hides it.
 */
import PanelSection from './PanelSection.vue';
import { clearInactiveCommand } from './commands';
import { inactiveReason, inactiveSummary } from './inactive';
import type { InactiveModel } from './model';
import { useOpenSections } from './openSections';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';

const props = defineProps<{ nodeId: string; items: ReadonlyArray<InactiveModel>; disabled: boolean }>();

const boot = useBootStore();
const editor = useEditorStore();
const sections = useOpenSections();

/**
 * @pre item is one of items.
 * @post Every stored entry of item is cleared, as one undo entry.
 */
function clear(item: InactiveModel): void {
  editor.execute(clearInactiveCommand(props.nodeId, item));
}
</script>

<template>
  <PanelSection
    v-if="items.length > 0"
    id="inactive"
    label="Inactive"
    :badge="items.length"
    :badge-title="`${items.length} inactive`"
    :open="sections.isOpen('inactive')"
    @toggle="sections.toggle('inactive')"
  >
    <p class="fl-pinactive__caption">Stored values that have no control here. They stay in the preset until cleared.</p>
    <ul class="fl-pinactive">
      <li v-for="item in items" :key="item.group" class="fl-pinactive__row" :data-inactive="item.group">
        <div class="fl-pinactive__head">
          <span class="fl-pinactive__label">{{ item.label }}</span>
          <button v-if="!disabled" type="button" class="fl-pinactive__button" :aria-label="`Clear ${item.label}`" data-action="clear-inactive" @click="clear(item)">
            Clear
          </button>
        </div>
        <span class="fl-pinactive__values">{{ inactiveSummary(item, boot.registry, boot.display) }}</span>
        <span class="fl-pinactive__reason">{{ inactiveReason(item.reason) }}</span>
      </li>
    </ul>
  </PanelSection>
</template>

<style scoped>
.fl-pinactive__caption {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
  letter-spacing: 0.02em;
  text-transform: uppercase;
}

.fl-pinactive {
  display: grid;
  gap: 0.625rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-pinactive__row {
  display: grid;
  gap: 0.125rem;
}

.fl-pinactive__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
}

.fl-pinactive__label {
  font-weight: 600;
}

.fl-pinactive__button {
  min-height: 1.625rem;
  padding: 0 0.625rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 0.75rem;
  cursor: pointer;
}

.fl-pinactive__values {
  font-family: var(--fl-ed-font-mono);
  font-size: 0.75rem;
}

.fl-pinactive__reason {
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
}
</style>
