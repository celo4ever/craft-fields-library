<script setup lang="ts">
/**
 * The help of "Activates on" (P9, P10): one looping scene per choice the strip offers (helpScenes()), showing
 * when the selected element's hover values apply. Each scene is a section holding two cards, a pointer, and
 * the element being edited (each card's title, outlined): This element lights the title the pointer is on,
 * The item the title of the card the pointer is in, The component every title as soon as the pointer is in the
 * section. The choice in force is marked. With reduced motion the scenes hold their end state. Pure display.
 */
import type { HelpScene } from './stateHelp';

defineProps<{ id: string; scenes: ReadonlyArray<HelpScene> }>();
</script>

<template>
  <div :id="id" class="fl-help" data-fl-state-help>
    <p class="fl-help__lead">When the outlined element takes its hover values:</p>
    <figure v-for="scene in scenes" :key="scene.state" class="fl-help__item" :class="{ 'is-current': scene.current }" :data-scene="scene.state">
      <div class="fl-help__scene" aria-hidden="true">
        <div v-for="card in [1, 2]" :key="card" class="fl-help__card">
          <span class="fl-help__title" :class="{ 'is-lit': (scene.lit as ReadonlyArray<number>).includes(card) }" />
          <span class="fl-help__line" />
          <span class="fl-help__line fl-help__line--short" />
        </div>
        <span class="fl-help__pointer" :class="`fl-help__pointer--${scene.pointer}`" />
      </div>
      <figcaption class="fl-help__caption">
        <strong>{{ scene.label }}</strong>
        <span v-if="scene.current" class="fl-help__badge">in use</span>
        <span>{{ scene.text }}</span>
      </figcaption>
    </figure>
  </div>
</template>

<style scoped>
.fl-help {
  flex: 1 1 100%;
  display: grid;
  gap: 0.5rem;
  padding: 0.5rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg-subtle);
}

.fl-help__lead {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
}

.fl-help__item {
  display: grid;
  grid-template-columns: 6.5rem 1fr;
  align-items: center;
  gap: 0.5rem;
  margin: 0;
  padding: 0.25rem;
  border-radius: var(--fl-ed-radius-sm);
}

.fl-help__item.is-current {
  background: color-mix(in srgb, var(--fl-ed-accent) 8%, var(--fl-ed-bg));
}

/* A section of two cards, 104 × 56 px. */
.fl-help__scene {
  position: relative;
  width: 6.5rem;
  height: 3.5rem;
  display: flex;
  gap: 0.25rem;
  padding: 0.3125rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  box-sizing: border-box;
  overflow: hidden;
}

.fl-help__card {
  flex: 1 1 0;
  display: flex;
  flex-direction: column;
  gap: 0.1875rem;
  padding: 0.25rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: 2px;
  background: var(--fl-ed-bg-muted);
}

.fl-help__title,
.fl-help__line {
  display: block;
  height: 0.3125rem;
  border-radius: 1px;
  background: color-mix(in srgb, var(--fl-ed-fg-muted) 35%, transparent);
}

/* The element being edited, in every card. */
.fl-help__title {
  width: 80%;
  outline: 1px dashed var(--fl-ed-accent);
  outline-offset: 1px;
}

.fl-help__line--short {
  width: 55%;
}

.fl-help__title.is-lit {
  animation: fl-help-lit 3.2s ease-in-out infinite;
}

.fl-help__pointer {
  position: absolute;
  top: 0;
  left: 0;
  width: 0.5rem;
  height: 0.5rem;
  border: 1.5px solid var(--fl-ed-bg);
  border-radius: 50%;
  background: var(--fl-ed-fg);
  box-shadow: 0 0 0 1px var(--fl-ed-fg);
  --from-x: 6.5rem;
  --from-y: 3.5rem;
  animation: fl-help-pointer 3.2s ease-in-out infinite;
}

/* Where the pointer rests: on the first card's title, on the first card below its title, on the section
   between the cards. */
.fl-help__pointer--title {
  --to-x: 1.25rem;
  --to-y: 0.375rem;
}

.fl-help__pointer--card {
  --to-x: 1.5rem;
  --to-y: 2.125rem;
}

.fl-help__pointer--section {
  --to-x: 2.9rem;
  --to-y: 2.75rem;
}

@keyframes fl-help-pointer {
  0% {
    transform: translate(var(--from-x), var(--from-y));
  }
  35%,
  80% {
    transform: translate(var(--to-x), var(--to-y));
  }
  100% {
    transform: translate(var(--from-x), var(--from-y));
  }
}

@keyframes fl-help-lit {
  0%,
  34% {
    background: color-mix(in srgb, var(--fl-ed-fg-muted) 35%, transparent);
  }
  40%,
  80% {
    background: var(--fl-ed-accent);
  }
  86%,
  100% {
    background: color-mix(in srgb, var(--fl-ed-fg-muted) 35%, transparent);
  }
}

.fl-help__caption {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0.125rem 0.375rem;
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
  line-height: 1.35;
}

.fl-help__caption strong {
  color: var(--fl-ed-fg);
  font-weight: 600;
}

.fl-help__badge {
  padding: 0 0.25rem;
  border-radius: var(--fl-ed-radius-sm);
  background: color-mix(in srgb, var(--fl-ed-accent) 14%, var(--fl-ed-bg));
  color: var(--fl-ed-accent-fg);
  font-size: 0.625rem;
  font-weight: 600;
}

.fl-help__caption > span:last-child {
  flex: 1 1 100%;
}

@media (prefers-reduced-motion: reduce) {
  .fl-help__pointer {
    animation: none;
    transform: translate(var(--to-x), var(--to-y));
  }

  .fl-help__title.is-lit {
    animation: none;
    background: var(--fl-ed-accent);
  }
}
</style>
