/**
 * Structure mode's panes, loaded together as one chunk the first time the editor switches to Structure mode, so the
 * editor's entry stays within its budget (tests/perf/budgets.json).
 */
export { default as StructureActions } from './StructureActions.vue';
export { default as StructurePanel } from './StructurePanel.vue';
export { default as StructureTree } from './StructureTree.vue';
