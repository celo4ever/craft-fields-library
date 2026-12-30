import { describe, expect, it } from 'vitest';
import { ESSENTIAL_SECTIONS, ESSENTIAL_STATE_TABS, filterSectionsByDepth, filterStateTabsByDepth } from '../../src/panels/depth';
import type { SectionModel } from '../../src/panels/model';

function sec(id: string, badge = 0): SectionModel {
  return { id, label: id, icon: '', rows: [], toggles: [], options: [], bg: [], badge };
}

describe('filterSectionsByDepth', () => {
  const all = [sec('layout', 1), sec('typography', 2), sec('visibility', 1), sec('effects', 3), sec('motion', 0)];

  it('hides non-essential sections in essential mode and sums hidden badges, extra classes and inactive values', () => {
    const result = filterSectionsByDepth(all, 'essential', false, 2, 1);

    expect(result.visible.map((s) => s.id)).toEqual(['layout', 'typography']);
    expect(result.hiddenSections.map((s) => s.id)).toEqual(['visibility', 'effects', 'motion']);
    expect(result.hiddenValueCount).toBe(7); // 1 (visibility) + 3 (effects) + 0 (motion) + 2 (extra) + 1 (inactive)
  });

  it('shows every section in advanced mode or while searching', () => {
    expect(filterSectionsByDepth(all, 'advanced', false, 2, 1).visible).toHaveLength(all.length);
    expect(filterSectionsByDepth(all, 'essential', true, 2, 1).visible).toHaveLength(all.length);
    expect(filterSectionsByDepth(all, 'essential', true, 2, 1).hiddenValueCount).toBe(0);
  });

  it('includes core styling sections in ESSENTIAL_SECTIONS', () => {
    for (const id of ['layout', 'spacing', 'typography', 'background', 'border', 'hover-effect', 'transition']) {
      expect(ESSENTIAL_SECTIONS.has(id)).toBe(true);
    }
    expect(ESSENTIAL_SECTIONS.has('visibility')).toBe(false);
    expect(ESSENTIAL_SECTIONS.has('effects')).toBe(false);
  });
});

describe('filterStateTabsByDepth', () => {
  const tabs = [
    { key: 'base', label: 'Base', available: true },
    { key: 'hover', label: 'Hover', available: true },
    { key: 'active', label: 'Active', available: false },
    { key: 'focus', label: 'Focus', available: true },
    { key: 'stuck', label: 'Stuck', available: true },
    { key: 'disabled', label: 'Disabled', available: false },
  ];

  it('keeps Base, Hover, Active and counts omitted available tabs in essential mode', () => {
    const result = filterStateTabsByDepth(tabs, 'essential', 'base');

    expect(result.visibleTabs.map((t) => t.key)).toEqual(['base', 'hover', 'active']);
    expect(result.hiddenTabCount).toBe(2); // focus + stuck
    expect(ESSENTIAL_STATE_TABS.has('hover')).toBe(true);
  });

  it('keeps the currently active tab visible even when it is an advanced state', () => {
    const result = filterStateTabsByDepth(tabs, 'essential', 'stuck');

    expect(result.visibleTabs.map((t) => t.key)).toEqual(['base', 'hover', 'active', 'stuck']);
    expect(result.hiddenTabCount).toBe(1); // focus
  });

  it('shows every tab in advanced mode', () => {
    const result = filterStateTabsByDepth(tabs, 'advanced', 'base');

    expect(result.visibleTabs).toHaveLength(tabs.length);
    expect(result.hiddenTabCount).toBe(0);
  });
});
