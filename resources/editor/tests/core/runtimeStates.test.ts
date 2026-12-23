import { describe, expect, it } from 'vitest';
import { IN_SCROLLED, isRuntimeState, scrolledStatesOf, STICKY_STATES, stickyStatesOf, sticks } from '../../src/core/runtimeStates';

// The stuck states (docs/specs/STICKY.md): a node takes them by its settings, not its manifest, as
// SettingsValidator decides: stuck where its own position is sticky, inStuck inside such a node.

const PARENTS: Readonly<Record<string, string | null>> = { root: null, box: 'root', text: 'box' };
const parentOf = (id: string): string | null => PARENTS[id] ?? null;

describe('the stuck states', () => {
  it('are runtime states the tabs and the preview treat as the others', () => {
    expect(STICKY_STATES).toEqual(['stuck', 'inStuck']);
    expect(STICKY_STATES.every(isRuntimeState)).toBe(true);
  });

  it('read a position sticky at any breakpoint', () => {
    expect(sticks({ position: 'sticky' })).toBe(true);
    expect(sticks({ position: { base: 'relative', lg: 'sticky' } })).toBe(true);
    expect(sticks({ position: 'relative' })).toBe(false);
    expect(sticks(undefined)).toBe(false);
  });

  it('give stuck to a sticky node and inStuck to every node inside one', () => {
    const nodes = { box: { style: { position: { md: 'sticky' }, top: '0' } } };

    expect(stickyStatesOf(nodes, 'box', parentOf)).toEqual(['stuck']);
    expect(stickyStatesOf(nodes, 'text', parentOf)).toEqual(['inStuck']);
    expect(stickyStatesOf(nodes, 'root', parentOf)).toEqual([]);
    expect(stickyStatesOf({ box: { style: { position: 'sticky' } }, text: { style: { position: 'sticky' } } }, 'text', parentOf)).toEqual(['stuck', 'inStuck']);
  });
});

// The look inside a scrolled header: a node takes it inside one its manifest names for scrolled, as SettingsValidator
// decides, so an imported header has it as the library's nav.
describe('the look inside a scrolled header', () => {
  const nav = { states: { scrolled: ['root'] } };

  it('is a runtime state the tabs and the preview treat as the others', () => {
    expect(IN_SCROLLED).toBe('inScrolled');
    expect(isRuntimeState(IN_SCROLLED)).toBe(true);
  });

  it('is given to every node inside one the runtime marks scrolled, not to that node or outside it', () => {
    expect(scrolledStatesOf(nav, 'text', parentOf)).toEqual(['inScrolled']);
    expect(scrolledStatesOf(nav, 'box', parentOf)).toEqual(['inScrolled']);
    expect(scrolledStatesOf(nav, 'root', parentOf)).toEqual([]);
    expect(scrolledStatesOf({ states: [] }, 'text', parentOf)).toEqual([]);
  });
});
