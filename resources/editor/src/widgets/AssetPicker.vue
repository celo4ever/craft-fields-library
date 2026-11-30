<script setup lang="ts">
/**
 * The asset picker (E57): a node background (`bg.image` / `bg.hover`) or a manifest sample. It shows the
 * stored asset uid's thumbnail and title (`GET api/assets/<uid>`), and offers Choose / Replace, which open
 * Craft's asset selector modal, and Clear. The modal returns an element id; the picker resolves it to the
 * asset's uid through the same endpoint before it emits `change(uid, target)`, with the `target` it had when the
 * modal opened, so a pick lands on what it was opened for. `change(null, target)` clears.
 */
import { computed, ref, useId, watch } from 'vue';
import { useBootStore } from '../store/boot';
import type { AssetInfo } from '../types/api';
import Icon from './Icon.vue';
import { openAssetModal } from './craftModal';

const props = withDefaults(
  defineProps<{
    value: string | null;
    label: string;
    disabled?: boolean;
    kinds?: ReadonlyArray<string>;
    placeholder?: string;
    /** What the asset is for (an element id), emitted back with the change; null when the parent needs none. */
    target?: string | null;
  }>(),
  { disabled: false, kinds: () => ['image'], placeholder: 'No image', target: null },
);
const emit = defineEmits<{ (event: 'change', uid: string | null, target: string | null): void }>();

const boot = useBootStore();
const id = useId();
const info = ref<AssetInfo | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const busy = ref(false);
let request = 0;

const isDisabled = computed(() => props.disabled || !boot.canEdit);
const thumb = computed(() => info.value?.thumbUrl ?? info.value?.url ?? null);

/**
 * @pre none.
 * @post info holds the asset of uid (null for none); error says when it could not be read. A response that
 *       arrives after a newer request is dropped.
 */
async function fetchInfo(uid: string | null): Promise<void> {
  const seq = ++request;
  error.value = null;
  if (uid === null) {
    info.value = null;
    loading.value = false;
    return;
  }
  if (info.value?.uid === uid) {
    return;
  }
  loading.value = true;
  const result = await boot.api().asset(uid);
  if (seq !== request) {
    return;
  }
  loading.value = false;
  if (result.ok) {
    info.value = result.data;
  } else {
    info.value = null;
    error.value = result.status === 404 ? 'The stored asset no longer exists.' : 'Could not load the asset.';
  }
}

/**
 * @pre the picker is enabled.
 * @post Opens Craft's asset modal; a chosen asset is resolved to its uid and emitted with change and the target
 *       the picker had when the modal opened, and becomes the shown asset while the picker keeps that target. A
 *       cancelled modal changes nothing; a failure sets error.
 */
async function choose(): Promise<void> {
  if (isDisabled.value || busy.value) {
    return;
  }
  const target = props.target;
  busy.value = true;
  error.value = null;
  try {
    const picked = await openAssetModal({ kinds: props.kinds, title: props.label });
    if (picked === null) {
      return;
    }
    const result = await boot.api().asset(String(picked.id));
    if (!result.ok) {
      error.value = 'Could not read the chosen asset.';
      return;
    }
    if (target !== props.target) {
      emit('change', result.data.uid, target);
      return;
    }
    request++;
    loading.value = false;
    info.value = result.data;
    if (result.data.uid !== props.value) {
      emit('change', result.data.uid, target);
    }
  } catch (caught) {
    error.value = caught instanceof Error ? caught.message : 'Could not open the asset selector.';
  } finally {
    busy.value = false;
  }
}

/**
 * @pre none.
 * @post Emits change(null, target) when an asset is set and the picker is enabled.
 */
function clear(): void {
  if (!isDisabled.value && props.value !== null) {
    emit('change', null, props.target);
  }
}

watch(
  () => props.value,
  (uid) => {
    void fetchInfo(uid);
  },
  { immediate: true },
);
</script>

<template>
  <div class="fl-ap" :class="{ 'is-empty': value === null, 'is-disabled': isDisabled }" data-widget="assetPicker" role="group" :aria-labelledby="`${id}-label`">
    <span :id="`${id}-label`" class="fl-ap__label">{{ label }}</span>
    <div class="fl-ap__body">
      <span class="fl-ap__thumb" :aria-busy="loading ? 'true' : undefined">
        <img v-if="thumb" :src="thumb" :alt="info?.title ?? ''" />
        <Icon v-else name="image" :size="20" />
      </span>
      <span class="fl-ap__meta">
        <span class="fl-ap__title" data-asset-title>{{ value === null ? placeholder : (info?.title ?? (loading ? 'Loading…' : value)) }}</span>
        <span v-if="info && info.width && info.height" class="fl-ap__size">{{ info.width }} × {{ info.height }}</span>
      </span>
      <span class="fl-ap__actions">
        <button type="button" class="fl-ap__btn" :disabled="isDisabled || busy" data-action="choose" @click="choose">
          <Icon :name="value === null ? 'image' : 'replace'" :size="14" />
          {{ value === null ? 'Choose' : 'Replace' }}
        </button>
        <button v-if="value !== null" type="button" class="fl-ap__btn" :disabled="isDisabled" :aria-label="`Clear ${label}`" data-action="clear" @click="clear">
          <Icon name="clear" :size="14" />
        </button>
      </span>
    </div>
    <p v-if="error" class="fl-ap__error" role="alert">{{ error }}</p>
  </div>
</template>

<style scoped>
.fl-ap {
  display: grid;
  gap: 4px;
  min-width: 0;
}

.fl-ap__label {
  font-size: 12px;
  font-weight: 600;
}

.fl-ap__body {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  padding: 4px;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
}

.fl-ap.is-empty .fl-ap__body {
  border-style: dashed;
}

.fl-ap__thumb {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: none;
  width: 48px;
  height: 48px;
  overflow: hidden;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg-subtle);
  color: var(--fl-ed-fg-muted);
}

.fl-ap__thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.fl-ap__meta {
  display: grid;
  flex: 1;
  min-width: 0;
}

.fl-ap__title {
  overflow: hidden;
  font-size: 12px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.fl-ap__size {
  font-size: 11px;
  color: var(--fl-ed-fg-muted);
}

.fl-ap__actions {
  display: inline-flex;
  flex: none;
  gap: 4px;
}

.fl-ap__btn {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  min-height: 28px;
  padding: 0 8px;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 12px;
  cursor: pointer;
}

.fl-ap__btn:hover:not(:disabled) {
  background: var(--fl-ed-bg-subtle);
}

.fl-ap__btn:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-ap__btn:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.fl-ap__error {
  margin: 0;
  font-size: 11px;
  color: var(--fl-ed-error);
}
</style>
