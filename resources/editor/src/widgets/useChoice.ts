import { type ComputedRef, computed, useId } from 'vue';
import { isCustomValue } from '../core/normalize';
import type { WidgetEmits, WidgetOption, WidgetProps } from './types';
import { type WidgetGroup, useWidgetGroup } from './useWidgetGroup';

/** The shared behaviour of the single-choice widgets: what is set, what is inherited, and picking. */
export interface Choice extends WidgetGroup {
  /** Id prefix for label and caption elements of this widget instance. */
  readonly id: string;
  /** The dimmed "inherited from <bp>" caption, when the scope shows an inherited value («from the Brand» for its fallback). */
  readonly caption: ComputedRef<string | null>;
  /**
   * The value showing through while the scope sets none: the one it inherits, else the group's display fallback (the
   * value the plugin draws while a preset sets none); null for neither.
   */
  readonly inheritedValue: ComputedRef<string | null>;
  /** The option of the scope's own value, or null. */
  readonly current: ComputedRef<WidgetOption | null>;
  /**
   * True when the scope's own value is neither a value of the group nor one of its custom values (it came from an
   * import or an older registry).
   */
  readonly unknown: ComputedRef<boolean>;
  /**
   * True when the scope's own value is a custom value of the group (I3b), which its CustomValueInput shows (a
   * gradient, its colour widget's swatch; a shadow, its pills widget's «Custom shadow»).
   */
  readonly custom: ComputedRef<boolean>;
  isActive(value: string): boolean;
  isInherited(value: string): boolean;
  pick(value: string): void;
  set(value: string | null): void;
  clear(): void;
}

/**
 * Single-choice widget behaviour: clicking the scope's own value clears it;
 * clicking any other value, an inherited one included, sets it at the scope.
 *
 * @pre called in a widget's setup with its props and emit; a Pinia instance with the boot store is active.
 * @post Returns the group data plus the choice helpers. pick toggles (the own value clears), set writes the
 *       value as given (null clears), clear removes the own value; none emits while the widget is
 *       disabled or when nothing would change.
 */
export function useChoice(props: WidgetProps, emit: WidgetEmits): Choice {
  const g = useWidgetGroup(
    () => props.group,
    () => props.disabled,
  );
  const id = useId();
  const fallback = computed(() => g.display.value?.fallback ?? null);
  const inheritedValue = computed(() => (props.value === null ? (props.inherited?.value ?? fallback.value) : null));
  const caption = computed(() => {
    if (props.value !== null) {
      return null;
    }
    return props.inherited !== null ? g.inheritedCaption(props.inherited) : fallback.value !== null ? 'from the Brand' : null;
  });
  const current = computed(() => g.option(props.value));
  const custom = computed(() => props.value !== null && g.def.value !== null && isCustomValue(g.def.value, props.value));
  return {
    ...g,
    id,
    caption,
    inheritedValue,
    current,
    unknown: computed(() => props.value !== null && current.value === null && !custom.value),
    custom,
    isActive: (value) => props.value === value,
    isInherited: (value) => inheritedValue.value === value,
    pick: (value) => {
      if (!g.isDisabled.value) {
        emit('change', props.value === value ? null : value);
      }
    },
    set: (value) => {
      if (!g.isDisabled.value && value !== props.value) {
        emit('change', value);
      }
    },
    clear: () => {
      if (!g.isDisabled.value && props.value !== null) {
        emit('change', null);
      }
    },
  };
}
