<script setup lang="ts">
/**
 * One box-model row (E35, P7): the corner widget for the radius domain, the box widget for a padding,
 * margin or border width domain, over the node's style at the row's scope. Its edits run as one command
 * (one undo entry). Every prop comes from the row model, so a panel render that changes nothing here
 * re-renders nothing.
 */
import { editsCommand } from './commands';
import type { BoxModelRowModel } from './model';
import type { StyleValue } from '../core/types';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { BoxModel, type BoxModelEdit, CornerRadius } from '../widgets';

const props = defineProps<{ nodeId: string; row: BoxModelRowModel; nodeStyle: Readonly<Record<string, StyleValue>> | null; disabled: boolean }>();

const boot = useBootStore();
const editor = useEditorStore();

/**
 * @pre none.
 * @post edits apply at the row's scope as one command; nothing for none.
 */
function onEdits(edits: ReadonlyArray<BoxModelEdit>): void {
  if (edits.length > 0) {
    editor.execute(editsCommand(props.nodeId, props.row.scope, edits, boot.display));
  }
}
</script>

<template>
  <CornerRadius v-if="row.corners !== null" :groups="row.corners" :node-style="nodeStyle" :scope="row.scope" :disabled="disabled" :data-domain="row.domain" @change="onEdits" />
  <BoxModel v-else-if="row.box !== null" :domain="row.box" :node-style="nodeStyle" :scope="row.scope" :disabled="disabled" :show-label="true" :data-domain="row.domain" @change="onEdits" />
</template>
