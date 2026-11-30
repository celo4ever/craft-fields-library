<script setup lang="ts">
import type { Shape, ShapeKind, Skeleton } from '../skeletons';

/**
 * A component's skeleton (presets/skeletons.ts) as an inline SVG in the editor's colours, filling its box; decorative,
 * so hidden from assistive technology, since the card names the component.
 */
defineProps<{ skeleton: Skeleton; name: string }>();

// Each kind's corner radius, at most half its height.
const RADII: Partial<Record<ShapeKind, number>> = { media: 2.5, shade: 2.5, card: 3, cardAccent: 3, dashed: 3, dashedFill: 2.5, soft: 2, accent: 2, outline: 2, dark: 0 };

/**
 * @pre shape is a rectangle kind's.
 * @post Returns its corner radius.
 */
function radius(shape: Shape): number {
  return Math.min(RADII[shape[0]] ?? 1.5, shape[4] / 2);
}

/**
 * @pre shape is a media shape.
 * @post Returns the image glyph (a sun and two hills) centred in it, as [sun cx, cy, r, hills path].
 */
function glyph([, x, y, w, h]: Shape): [number, number, number, string] {
  const s = Math.min(w, h) * 0.28;
  const [cx, cy] = [x + w / 2, y + h / 2];
  const hills = `M${cx - s} ${cy + s * 0.55}L${cx - s * 0.25} ${cy - s * 0.25}L${cx + s * 0.2} ${cy + s * 0.2}L${cx + s * 0.5} ${cy - s * 0.05}L${cx + s} ${cy + s * 0.55}Z`;
  return [cx + s * 0.55, cy - s * 0.45, s * 0.18, hills];
}

const DOTS: ReadonlyArray<ShapeKind> = ['dot', 'dotAccent', 'dotSoft', 'dotQuiet'];
</script>

<template>
  <svg class="fl-sk" viewBox="0 0 160 100" focusable="false" aria-hidden="true" :data-fl-skeleton="name">
    <template v-for="(shape, i) in skeleton.shapes" :key="i">
      <circle v-if="DOTS.includes(shape[0])" :class="`fl-sk__${shape[0]}`" :cx="shape[1]" :cy="shape[2]" :r="shape[3]" />
      <g v-else-if="shape[0] === 'plus'" class="fl-sk__title">
        <rect :x="shape[1] - shape[3]" :y="shape[2] - 0.7" :width="shape[3] * 2" height="1.4" rx="0.7" />
        <rect :x="shape[1] - 0.7" :y="shape[2] - shape[3]" width="1.4" :height="shape[3] * 2" rx="0.7" />
      </g>
      <template v-else>
        <rect :class="`fl-sk__${shape[0]}`" :x="shape[1]" :y="shape[2]" :width="shape[3]" :height="shape[4]" :rx="radius(shape)" />
        <g v-if="shape[0] === 'media'" class="fl-sk__glyph">
          <circle :cx="glyph(shape)[0]" :cy="glyph(shape)[1]" :r="glyph(shape)[2]" />
          <path :d="glyph(shape)[3]" />
        </g>
      </template>
    </template>
  </svg>
</template>

<style scoped>
.fl-sk {
  /* The skeleton's greys, from the editor's text colour, its accents from the editor's accent, its dark band the
     specimen's dark, and the texts on dark or on an accent the page's white, let through. */
  --fl-sk-title: color-mix(in srgb, var(--fl-ed-fg) 34%, var(--fl-ed-bg));
  --fl-sk-line: color-mix(in srgb, var(--fl-ed-fg) 16%, var(--fl-ed-bg));
  --fl-sk-faint: color-mix(in srgb, var(--fl-ed-fg) 8%, var(--fl-ed-bg));
  --fl-sk-media: color-mix(in srgb, var(--fl-ed-fg) 12%, var(--fl-ed-bg));
  --fl-sk-glyph: color-mix(in srgb, var(--fl-ed-fg) 24%, var(--fl-ed-bg));
  --fl-sk-shade: color-mix(in srgb, var(--fl-ed-fg) 42%, var(--fl-ed-bg));
  --fl-sk-dark: var(--fl-ed-specimen-dark);
  --fl-sk-accent: color-mix(in srgb, var(--fl-ed-accent) 88%, var(--fl-ed-bg));
  --fl-sk-soft: color-mix(in srgb, var(--fl-ed-accent) 13%, var(--fl-ed-bg));

  display: block;
  width: 100%;
  height: 100%;
}

.fl-sk__title,
.fl-sk__logo,
.fl-sk__dotQuiet {
  fill: var(--fl-sk-title);
}

.fl-sk__line {
  fill: var(--fl-sk-line);
}

.fl-sk__faint {
  fill: var(--fl-sk-faint);
}

.fl-sk__media {
  fill: var(--fl-sk-media);
}

.fl-sk__glyph {
  fill: var(--fl-sk-glyph);
}

.fl-sk__shade {
  fill: var(--fl-sk-shade);
}

.fl-sk__soft,
.fl-sk__dotSoft {
  fill: var(--fl-sk-soft);
}

.fl-sk__accent,
.fl-sk__dotAccent {
  fill: var(--fl-sk-accent);
}

.fl-sk__accentText {
  fill: var(--fl-ed-accent);
}

.fl-sk__outline {
  fill: var(--fl-ed-bg);
  stroke: var(--fl-ed-border-strong);
  stroke-width: 0.8;
}

.fl-sk__card {
  fill: var(--fl-ed-bg);
  stroke: var(--fl-sk-line);
  stroke-width: 0.8;
}

.fl-sk__cardAccent {
  fill: var(--fl-ed-bg);
  stroke: var(--fl-sk-accent);
  stroke-width: 1.1;
}

.fl-sk__divider {
  fill: var(--fl-sk-line);
}

.fl-sk__dot {
  fill: var(--fl-ed-border-strong);
}

.fl-sk__dark {
  fill: var(--fl-sk-dark);
}

.fl-sk__onDark {
  fill: color-mix(in srgb, var(--fl-ed-bg) 22%, transparent);
}

.fl-sk__onDarkStrong {
  fill: color-mix(in srgb, var(--fl-ed-bg) 62%, transparent);
}

.fl-sk__onDarkRule {
  fill: color-mix(in srgb, var(--fl-ed-bg) 14%, transparent);
}

.fl-sk__onAccent {
  fill: color-mix(in srgb, var(--fl-ed-bg) 92%, transparent);
}

.fl-sk__dashed {
  fill: none;
  stroke: var(--fl-sk-title);
  stroke-width: 0.8;
  stroke-dasharray: 2.5 2;
}

.fl-sk__dashedFill {
  fill: var(--fl-ed-bg-subtle);
  stroke: var(--fl-sk-glyph);
  stroke-width: 0.8;
  stroke-dasharray: 2.5 2;
}
</style>
