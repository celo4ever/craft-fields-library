<script setup lang="ts">
import { computed, toRaw } from 'vue';
import { type EditorPanes, resolvePanes } from './panes';
import EditorShell from '../../shell/EditorShell.vue';
import { useStructureStore } from '../../structure/store';

const props = defineProps<{ panes?: EditorPanes }>();
const panes: EditorPanes = props.panes !== undefined ? toRaw(props.panes) : resolvePanes();
const structure = useStructureStore();
const shown = computed(() => (structure.mode === 'structure' && panes.structure !== undefined ? panes.structure : panes));
</script>

<template>
  <EditorShell>
    <template #tree><component :is="shown.tree" /></template>
    <template #preview><component :is="panes.preview" /></template>
    <template #panel><component :is="shown.panel" /></template>
    <template #notice><component :is="panes.notice" /></template>
    <template #actions><component :is="shown.actions" /></template>
  </EditorShell>
</template>
