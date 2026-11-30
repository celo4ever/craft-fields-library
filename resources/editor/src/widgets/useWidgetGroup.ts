import { type ComputedRef, computed, toValue, type MaybeRefOrGetter } from 'vue';
import { useBootStore } from '../store/boot';
import type { DisplayGroup, GroupDef } from '../types/registry';
import { inheritedText, scopeLabel } from './cascade';
import { cssLengthPx } from './units';
import { groupLabel, optionLabel } from './labels';
import { variableValue } from './typeStyle';
import type { InheritedValue, WidgetDisplayValue, WidgetOption } from './types';

/** `display.groups.<g>` (the registry's DisplayGroup, with the focal `grid`). */
export type WidgetDisplayGroup = DisplayGroup;

/** What a widget reads about its group: registry definition, display data, options and the derived state. */
export interface WidgetGroup {
  readonly def: ComputedRef<GroupDef | null>;
  readonly display: ComputedRef<WidgetDisplayGroup | null>;
  readonly label: ComputedRef<string>;
  readonly help: ComputedRef<string | null>;
  readonly options: ComputedRef<ReadonlyArray<WidgetOption>>;
  readonly isDisabled: ComputedRef<boolean>;
  /** The group takes exact values besides its options (I3b): the widget adds a CustomValueInput. */
  readonly takesCustom: ComputedRef<boolean>;
  readonly brandStyle: ComputedRef<Record<string, string>>;
  option(value: string | null | undefined): WidgetOption | null;
  /** The dimmed caption of an inherited value (`inherited from Tablet`), or null. */
  inheritedCaption(inherited: InheritedValue | null): string | null;
}

/**
 * @pre vars are the Brand's CSS variables, when known.
 * @post Returns the group's options in registry order, each merged with its `display.values` entry; a Brand token with
 *       no size of its own takes its variable's length from vars (`lg · 32px`), so an import's spacing reads as clearly
 *       as Tailwind's.
 */
export function groupOptions(def: GroupDef | null, values: Readonly<Record<string, WidgetDisplayValue>> | undefined, vars: Readonly<Record<string, string>> = {}): WidgetOption[] {
  if (def === null) {
    return [];
  }
  return def.values.map((entry) => {
    const meta = values?.[entry.value];
    return {
      value: entry.value,
      class: entry.class,
      label: optionLabel(entry.value, entry.label, meta),
      icon: meta?.icon ?? null,
      swatch: meta?.swatch ?? null,
      px: typeof meta?.px === 'number' ? meta.px : typeof meta?.var === 'string' ? cssLengthPx(vars[meta.var]) : null,
      cssValue: typeof meta?.px !== 'number' && typeof meta?.var === 'string' && cssLengthPx(vars[meta.var]) === null ? plainValue(variableValue(meta.var, vars)) : null,
      provenance: meta?.provenance ?? null,
      preview: meta?.preview ?? null,
      var: meta?.var ?? null,
      group: meta?.group ?? null,
      breakpoint: meta?.breakpoint ?? null,
    };
  });
}

/**
 * @pre none.
 * @post Returns value when it is a plain CSS value a person reads at a glance (`1.25`, `-0.02em`), null for none or for a
 *       function such as clamp().
 */
function plainValue(value: string | null): string | null {
  return value === null || value.includes('(') ? null : value;
}

/**
 * @pre none.
 * @post Returns the brand variables as a style object of CSS custom properties, so `var(--fl-…)` swatches
 *       and previews resolve natively under the element that carries it.
 */
export function brandStyleOf(vars: Readonly<Record<string, string>> | undefined): Record<string, string> {
  const style: Record<string, string> = {};
  for (const [name, value] of Object.entries(vars ?? {})) {
    if (name.startsWith('--') && typeof value === 'string') {
      style[name] = value;
    }
  }
  return style;
}

/**
 * The read side of a widget: everything it shows comes from the registry and `display`, nothing is
 * hard-coded. A widget is disabled when the panel disables it or the editor is read-only.
 *
 * @pre a Pinia instance is active and the boot store is initialised.
 * @post Returns reactive group data for the group the getter names.
 */
export function useWidgetGroup(group: MaybeRefOrGetter<string>, disabled: MaybeRefOrGetter<boolean>): WidgetGroup {
  const boot = useBootStore();
  const def = computed<GroupDef | null>(() => boot.registry.groups[toValue(group)] ?? null);
  const display = computed<WidgetDisplayGroup | null>(() => boot.display.groups[toValue(group)] ?? null);
  const options = computed<ReadonlyArray<WidgetOption>>(() =>
    groupOptions(def.value, boot.display.values[toValue(group)], boot.brand.vars),
  );
  const optionMap = computed(() => new Map(options.value.map((item) => [item.value, item])));
  return {
    def,
    display,
    label: computed(() => groupLabel(toValue(group), boot.registry, boot.display)),
    help: computed(() => display.value?.help ?? null),
    options,
    isDisabled: computed(() => toValue(disabled) || !boot.canEdit),
    takesCustom: computed(() => (def.value?.custom ?? null) !== null),
    brandStyle: computed(() => brandStyleOf(boot.brand.vars)),
    option: (value) => (value === null || value === undefined ? null : (optionMap.value.get(value) ?? null)),
    inheritedCaption: (inherited) => (inherited === null ? null : inheritedText(scopeLabel(inherited.from, boot.registry))),
  };
}
