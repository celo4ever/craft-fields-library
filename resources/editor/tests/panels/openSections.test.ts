// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest';
import { defineComponent, h } from 'vue';
import { mount } from '@vue/test-utils';
import { type OpenSections, provideOpenSections, useOpenSections } from '../../src/panels/openSections';

describe('the panel\'s open sections (E18)', () => {
  it('starts collapsed, expands, collapses and flips a section, and shares the set with the panel\'s descendants', () => {
    let panel: OpenSections | null = null;
    let child: OpenSections | null = null;
    const Child = defineComponent({ setup: () => { child = useOpenSections(); return () => h('div'); } });
    mount(defineComponent({ setup: () => { panel = provideOpenSections(); return () => h(Child); } }));
    expect(child).toBe(panel);
    expect(panel!.isOpen('spacing')).toBe(false);
    panel!.toggle('spacing');
    expect(child!.isOpen('spacing')).toBe(true);
    panel!.toggle('spacing', true);
    expect(panel!.isOpen('spacing')).toBe(true);
    child!.toggle('spacing', false);
    expect(panel!.isOpen('spacing')).toBe(false);
  });

  it('refuses a section outside a panel', () => {
    expect(() => mount(defineComponent({ setup: () => { useOpenSections(); return () => h('div'); } }))).toThrow(/outside the settings panel/);
  });
});
