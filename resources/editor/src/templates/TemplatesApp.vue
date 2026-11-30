<script setup lang="ts">
import '../presets/ui/controls.css';
import '../shell/theme.css';
import TemplateEditor from './TemplateEditor.vue';
import TemplatesList from './TemplatesList.vue';
import { useTemplatesStore } from './store';

/**
 * The Templates pages' root (docs/specs/PAGE-TEMPLATES.md §4.3): the list, or a template's page, as the boot data says.
 */
const store = useTemplatesStore();
</script>

<template>
  <div class="fl-ed fl-pl" data-fl-templates>
    <TemplatesList v-if="store.boot?.page === 'list'" />
    <TemplateEditor v-else />
  </div>
</template>
