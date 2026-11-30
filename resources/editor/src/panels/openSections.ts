/**
 * Which panel sections are expanded (E18): one set for the whole panel, kept across selections, which the
 * panel provides and each of its section components reads.
 */
import { type InjectionKey, inject, provide, ref } from 'vue';

/** The expanded sections of the panel. */
export interface OpenSections {
  /** Whether section id is expanded. */
  isOpen(id: string): boolean;
  /** Expands section id when force is true, collapses it when false, flips it when omitted. */
  toggle(id: string, force?: boolean): void;
}

const OPEN_SECTIONS: InjectionKey<OpenSections> = Symbol('fl-open-sections');

/**
 * Composable: the panel's expanded sections, every one collapsed at first.
 *
 * @pre called in the panel's setup.
 * @post Returns the open sections and provides them to the panel's descendants (useOpenSections).
 */
export function provideOpenSections(): OpenSections {
  const open = ref<ReadonlySet<string>>(new Set());
  const sections: OpenSections = {
    isOpen: (id) => open.value.has(id),
    toggle: (id, force) => {
      const next = new Set(open.value);
      if (force ?? !next.has(id)) {
        next.add(id);
      } else {
        next.delete(id);
      }
      open.value = next;
    },
  };
  provide(OPEN_SECTIONS, sections);
  return sections;
}

/**
 * Composable: the panel's expanded sections, as provideOpenSections() gave them.
 *
 * @pre called in the setup of a descendant of the panel.
 * @post Returns the panel's open sections; throws outside a panel.
 */
export function useOpenSections(): OpenSections {
  const sections = inject(OPEN_SECTIONS, null);
  if (sections === null) {
    throw new Error('A panel section is used outside the settings panel.');
  }
  return sections;
}
