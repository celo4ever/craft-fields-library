import { describe, expect, it } from 'vitest';
import { clearInactiveCommand, editsCommand, rowCommand, styleCommand } from '../../src/panels/commands';
import { combine, setStyle } from '../../src/commands';
import type { SettingsDraft } from '../../src/types/settings';
import { completeDisplay } from '../../src/store/boot';
import type { Display } from '../../src/types/registry';
import { registry } from '../core/support';
import { AT_ONCE_STATES, STATE_TIMING } from '../../src/core/states';

// How a panel clear becomes a command: the display data, not a group name in the code, says which groups
// take their dependents with them (display.groups.<g>.clearsDependents, Q12).

const display = completeDisplay(registry.display);
const md = { bp: 'md', state: null } as const;

describe('styleCommand', () => {
  it('clears a clearsDependents group with its dependents at the breakpoint, named by its display label', () => {
    const command = styleCommand('content', md, { group: 'containerDisplay', value: null }, display);
    expect(command.key).toBe('dependents:content:containerDisplay:md');
    expect(command.label).toBe('Clear display (md)');
  });

  it('clears any other group at the scope only', () => {
    expect(styleCommand('content', md, { group: 'flexDirection', value: null }, display).key).toBe('style:content:flexDirection:md');
  });

  it('follows the display data: without the flag, containerDisplay clears at the scope only', () => {
    const groups = { ...display.groups, containerDisplay: { widget: 'segmented', label: 'Display' } } as Display['groups'];
    expect(styleCommand('content', md, { group: 'containerDisplay', value: null }, { ...display, groups }).key).toBe('style:content:containerDisplay:md');
  });

  it('sets a value, and batches several edits as one setStyles', () => {
    expect(styleCommand('content', md, { group: 'containerDisplay', value: 'grid' }, display).label).toBe('Set containerDisplay (md)');
    expect(editsCommand('content', md, [{ group: 'paddingTop', value: '4' }, { group: 'paddingBottom', value: '4' }], display).key).toBe('styles:content:paddingTop,paddingBottom:md');
  });
});

describe('rowCommand (P7)', () => {
  const hover = { bp: 'base', state: 'hover' } as const;

  /**
   * @pre none.
   * @post Returns the draft a command leaves on empty settings.
   */
  function applied(command: ReturnType<typeof rowCommand>): SettingsDraft {
    const draft: SettingsDraft = { nodes: {}, toggles: {}, options: {}, refs: {}, samples: {} };
    command.apply(draft, { registry, manifest: {} as never, variant: 'default' });
    return draft;
  }

  it('also sets the default transition at base when the row starts it, keeping the style command key', () => {
    const command = rowCommand('title', hover, { group: 'scale', value: '105' }, display, 'hover');
    expect(command.key).toBe('style:title:scale:hover');
    expect(applied(command).nodes.title?.style).toEqual({ scale: { hover: '105' }, transition: { base: 'auto' }, transitionDuration: { base: 'fast' }, transitionEase: { base: 'brand-out' } });
  });

  it('times the default transition by the role of the state the first value goes into (the motion standard)', () => {
    const style = (state: string): unknown => applied(rowCommand('title', { bp: 'base', state }, { group: 'opacity', value: '0' }, display, state)).nodes.title?.style;
    expect(style('pressed')).toMatchObject({ transition: { base: 'auto' }, transitionDuration: { base: 'fast' }, transitionEase: { base: 'brand-out' } });
    expect(style('expanded')).toMatchObject({ transition: { base: 'auto' }, transitionDuration: { base: 'base' }, transitionEase: { base: 'brand-in-out' } });
    expect(style('starting')).toMatchObject({ transition: { base: 'auto' }, transitionDuration: { base: 'slow' }, transitionEase: { base: 'brand-out' } });
    expect(style('first'), 'a place in a list applies at once').toEqual({ opacity: { first: '0' } });
    expect(style('invalid'), 'an error applies at once').toEqual({ opacity: { invalid: '0' } });
    expect(Object.keys(STATE_TIMING).sort()).toEqual(registry.states.map((s) => s.key).filter((key) => !AT_ONCE_STATES.includes(key)).sort());
  });

  it('is the plain style command when the row starts nothing, and for a clear', () => {
    expect(applied(rowCommand('title', hover, { group: 'scale', value: '105' }, display, null)).nodes.title?.style).toEqual({ scale: { hover: '105' } });
    expect(rowCommand('title', hover, { group: 'scale', value: null }, display, 'hover').key).toBe('style:title:scale:hover');
    expect(applied(rowCommand('title', hover, { group: 'scale', value: null }, display, 'hover')).nodes.title?.style ?? {}).toEqual({});
  });

  it('combines commands into one, covering every effect', () => {
    const command = combine('k', 'Both', [setStyle('a', 'opacity', hover, '80'), setStyle('b', 'opacity', hover, '90')]);
    expect(command.effect).toEqual({ kind: 'style', nodeIds: ['a', 'b'] });
    expect(Object.keys(applied(command).nodes)).toEqual(['a', 'b']);
  });
});

describe('clearInactiveCommand', () => {
  it('clears every entry the inactive item lists as one command, by its style-map key', () => {
    const item = { group: 'gridCols', label: 'Columns', reason: 'unavailable' as const, entries: [{ key: 'base', value: '2' }, { key: 'md', value: '3' }] };
    const command = clearInactiveCommand('image', item);
    const draft: SettingsDraft = { nodes: { image: { style: { gridCols: { base: '2', md: '3' }, textAlign: 'left' } } }, toggles: {}, options: {}, refs: {}, samples: {} };
    command.apply(draft, { registry } as never);
    expect(draft.nodes.image?.style).toEqual({ textAlign: 'left' });
    expect(command.key).toBe('clearKeys:image:gridCols:base,md');
  });
});
