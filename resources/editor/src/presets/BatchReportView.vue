<script setup lang="ts">
import { computed } from 'vue';
import type { BatchReport } from '../types/api';

/**
 * An import batch report (P2 §8.5, N5): the counts per action and one row per item with its component,
 * handle, action and its errors and warnings.
 */
const props = defineProps<{ report: BatchReport }>();

const counts = computed(() => Object.entries(props.report.counts).filter(([, n]) => n > 0));
</script>

<template>
  <div class="fl-pl-report" data-fl-report>
    <p class="fl-pl-report__summary">
      <span class="fl-pl-badge" :class="report.ok ? 'fl-pl-badge--resolved' : 'fl-pl-badge--open'">{{ report.ok ? 'Valid' : 'Has errors' }}</span>
      <span v-if="report.dryRun">Dry run: nothing was written.</span>
      <span v-for="[action, n] in counts" :key="action" class="fl-pl-report__count">{{ action }}: {{ n }}</span>
    </p>
    <table v-if="report.items.length > 0" class="fl-pl-report__table">
      <thead>
        <tr>
          <th scope="col">Preset</th>
          <th scope="col">Action</th>
          <th scope="col">Messages</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(item, i) in report.items" :key="i" :data-action="item.action">
          <td>
            <span>{{ item.component ?? '—' }}</span>
            <span v-if="item.handle" class="fl-pl-code"> / {{ item.handle }}</span>
          </td>
          <td>{{ item.action }}</td>
          <td>
            <ul class="fl-pl-report__messages">
              <li v-for="(error, j) in item.errors ?? []" :key="`e${j}`" class="fl-pl-error">{{ error.path ? `${error.path}: ` : '' }}{{ error.message }}</li>
              <li v-for="(warning, j) in item.warnings ?? []" :key="`w${j}`" class="fl-pl-report__warning">{{ warning.path ? `${warning.path}: ` : '' }}{{ warning.message }}</li>
              <li v-if="item.reason">{{ item.reason }}</li>
            </ul>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.fl-pl-report__summary {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem 0.875rem;
  margin: 0 0 0.75rem;
  font-size: 0.8125rem;
}

.fl-pl-report__count {
  color: var(--fl-ed-fg-muted);
}

.fl-pl-report__table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.8125rem;
}

.fl-pl-report__table th,
.fl-pl-report__table td {
  padding: 0.375rem 0.5rem;
  border-bottom: 1px solid var(--fl-ed-border);
  text-align: left;
  vertical-align: top;
}

.fl-pl-report__messages {
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-pl-report__warning {
  color: var(--fl-ed-warning);
}
</style>
