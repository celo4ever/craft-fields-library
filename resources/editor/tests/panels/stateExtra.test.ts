import { describe, expect, it } from 'vitest';
import { baseTokens, extraTokensAt, hasState, replaceTabTokens, tabTokenCount, withState } from '../../src/panels/stateExtra';
import { registry } from '../core/support';

// The Advanced box of each tab (P7, P9): one extra class list shown in parts, Base and each edit state, each
// state read through its registry prefix.

const extra = 'underline-offset-4 hover:shadow-xl md:hover:scale-110 md:px-4 group-hover:opacity-50';

describe('stateExtra', () => {
  it('tells the tokens that carry a registry state', () => {
    expect(['hover:x', 'md:hover:x', 'x', 'md:x', 'group-hover:x'].map((token) => hasState(token, registry))).toEqual([true, true, false, false, false]);
  });

  it('shows the Base part and each state part, the state variant left out', () => {
    expect(baseTokens(extra, registry)).toEqual(['underline-offset-4', 'md:px-4', 'group-hover:opacity-50']);
    expect(extraTokensAt(extra, 'hover', registry)).toEqual(['shadow-xl', 'md:scale-110']);
  });

  it('counts the classes each tab\'s Advanced box shows', () => {
    expect(tabTokenCount(extra, null, registry)).toBe(3);
    expect(tabTokenCount(extra, 'hover', registry)).toBe(2);
    expect(tabTokenCount(extra, 'groupHover', registry)).toBe(0);
    expect(tabTokenCount('', null, registry)).toBe(0);
  });

  it('adds the state after the breakpoint variant', () => {
    expect(withState('shadow-xl', 'hover', registry)).toBe('hover:shadow-xl');
    expect(withState('md:scale-110', 'hover', registry)).toBe('md:hover:scale-110');
    expect(withState('hover:opacity-80', 'hover', registry)).toBe('hover:opacity-80');
  });

  it('replaces one tab part and keeps the others', () => {
    expect(replaceTabTokens(extra, 'hover', ['opacity-80'], registry)).toEqual(['underline-offset-4', 'md:px-4', 'group-hover:opacity-50', 'hover:opacity-80']);
    expect(replaceTabTokens(extra, null, ['tracking-wide'], registry)).toEqual(['tracking-wide', 'hover:shadow-xl', 'md:hover:scale-110']);
    expect(replaceTabTokens('', 'hover', [], registry)).toEqual([]);
  });

  it('shows and edits the component hover through its prefix, group-hover/fl: (P9)', () => {
    const mixed = 'shadow-sm hover:shadow-xl group-hover/fl:text-white md:group-hover/fl:scale-110 group-hover:opacity-50';
    expect(['group-hover/fl:x', 'md:group-hover/fl:x', 'group-hover:x'].map((token) => hasState(token, registry))).toEqual([true, true, false]);
    expect(baseTokens(mixed, registry)).toEqual(['shadow-sm', 'group-hover:opacity-50']);
    expect(extraTokensAt(mixed, 'hover', registry)).toEqual(['shadow-xl']);
    expect(extraTokensAt(mixed, 'groupHover', registry)).toEqual(['text-white', 'md:scale-110']);
    expect(withState('md:scale-105', 'groupHover', registry)).toBe('md:group-hover/fl:scale-105');
    expect(withState('group-hover/fl:x', 'groupHover', registry)).toBe('group-hover/fl:x');
    expect(replaceTabTokens(mixed, 'groupHover', ['opacity-80', 'lg:text-black'], registry)).toEqual([
      'shadow-sm',
      'hover:shadow-xl',
      'group-hover:opacity-50',
      'group-hover/fl:opacity-80',
      'lg:group-hover/fl:text-black',
    ]);
    expect(replaceTabTokens(mixed, null, [], registry)).toEqual(['hover:shadow-xl', 'group-hover/fl:text-white', 'md:group-hover/fl:scale-110']);
  });

  it('shows nothing for a state the registry lacks', () => {
    expect(extraTokensAt(extra, 'nope', registry)).toEqual([]);
    expect(withState('x', 'nope', registry)).toBe('x');
  });
});
