<script setup lang="ts">
import { computed, ref } from 'vue';
import './line.css';
import '../presets/ui/controls.css';
import CopyFallback from './CopyFallback.vue';
import { copyText } from './clipboard';
import { useListing } from '../presets/state';

/**
 * The commands that import a component set the line holds (pull, plan, build, craft up), run from the site's
 * root, with a button that copies them; a refused copy shows them selected to copy by hand.
 */
const props = defineProps<{ commands: ReadonlyArray<string>; name: string }>();

const listing = useListing();
const text = computed(() => props.commands.join('\n'));
const fallback = ref(false);

/**
 * @pre none.
 * @post The commands are on the clipboard and the page says so, or the fallback shows them.
 */
async function copy(): Promise<void> {
  if (await copyText(text.value)) {
    fallback.value = false;
    listing.say({ kind: 'success', text: `Copied the commands that import “${props.name}”: run them from the site’s root.` });
  } else {
    fallback.value = true;
  }
}
</script>

<template>
  <div class="fl-ln-commands" data-fl-commands>
    <pre class="fl-ln-code"><code>{{ text }}</code></pre>
    <button type="button" class="fl-pl-btn fl-pl-btn--small" data-action="copy-commands" @click="copy">
      Copy commands<span class="fl-pl-visually-hidden"> that import {{ name }}</span>
    </button>
    <CopyFallback v-if="fallback" :text="text" :label="`The commands that import ${name}`" @close="fallback = false" />
  </div>
</template>

<style scoped>
.fl-ln-commands {
  display: grid;
  gap: 0.5rem;
}

.fl-ln-commands > .fl-pl-btn {
  justify-self: start;
}
</style>
