/**
 * Essential vs Advanced panel depth (Track 2C-2): hides rarely-used inspector sections, extra-class boxes, and
 * specialised state tabs behind a single persistent toggle while keeping every stored value intact (P15).
 */
import type { SectionModel } from './model';
import type { PanelDepth } from '../store/view';

/** Sections shown by default in Essential mode. */
export const ESSENTIAL_SECTIONS: ReadonlySet<string> = new Set([
  'layout',
  'flex-grid',
  'flex-child',
  'spacing',
  'typography',
  'background',
  'image',
  'border',
  'shape',
  'heading',
  'button',
  'icon',
  'hover-effect',
  'transition',
]);

/** State tabs shown by default in Essential mode. */
export const ESSENTIAL_STATE_TABS: ReadonlySet<string> = new Set(['base', 'hover', 'active']);

export interface FilteredSections {
  readonly visible: ReadonlyArray<SectionModel>;
  readonly hiddenSections: ReadonlyArray<SectionModel>;
  readonly hiddenValueCount: number;
}

export interface FilteredStateTabs<T> {
  readonly visibleTabs: ReadonlyArray<T>;
  readonly hiddenTabCount: number;
}

/**
 * @pre sections are the panel's sections after search filtering; extraCount is the node's extra class count;
 *      inactiveCount is the node's inactive value count.
 * @post In Advanced mode or while searching, returns every section unchanged. In Essential mode, returns core
 *       sections in `visible`, omitted sections in `hiddenSections`, and the total active values hidden behind
 *       Advanced (`hiddenSections` badges + `extraCount` + `inactiveCount`).
 */
export function filterSectionsByDepth(
  sections: ReadonlyArray<SectionModel>,
  depth: PanelDepth,
  searching: boolean,
  extraCount: number,
  inactiveCount: number,
): FilteredSections {
  if (depth === 'advanced' || searching) {
    return { visible: sections, hiddenSections: [], hiddenValueCount: 0 };
  }
  const visible: SectionModel[] = [];
  const hiddenSections: SectionModel[] = [];
  let hiddenValueCount = extraCount + inactiveCount;
  for (const section of sections) {
    if (ESSENTIAL_SECTIONS.has(section.id)) {
      visible.push(section);
    } else {
      hiddenSections.push(section);
      hiddenValueCount += section.badge;
    }
  }
  return { visible, hiddenSections, hiddenValueCount };
}

/**
 * @pre tabs are the resolved state tabs for the selected node; activeTab is the currently selected tab key.
 * @post In Advanced mode, returns every tab unchanged. In Essential mode, keeps Base, Hover, Active, and the
 *       activeTab (so an open tab never vanishes), counting omitted available tabs in `hiddenTabCount`.
 */
export function filterStateTabsByDepth<T extends { readonly key: string; readonly available: boolean }>(
  tabs: ReadonlyArray<T>,
  depth: PanelDepth,
  activeTab: string,
): FilteredStateTabs<T> {
  if (depth === 'advanced') {
    return { visibleTabs: tabs, hiddenTabCount: 0 };
  }
  const visibleTabs: T[] = [];
  let hiddenTabCount = 0;
  for (const tab of tabs) {
    if (ESSENTIAL_STATE_TABS.has(tab.key) || tab.key === activeTab) {
      visibleTabs.push(tab);
    } else if (tab.available) {
      hiddenTabCount++;
    }
  }
  return { visibleTabs, hiddenTabCount };
}
