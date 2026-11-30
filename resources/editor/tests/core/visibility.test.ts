import { describe, expect, it } from 'vitest';
import { normalizeStyle } from '../../src/core/normalize';
import { HIDDEN, VISIBILITY_GROUP, hiddenAt, hiddenEverywhere, hiddenFlags, toggleAt, valueFromFlags } from '../../src/core/visibility';
import { registry } from './support';

const breakpoints = ['base', 'sm', 'md', 'lg', 'xl'];

describe('visibility (P8)', () => {
  it('reads which breakpoints a value hides, each taking the value set at it or below it', () => {
    expect(hiddenFlags(null, breakpoints)).toEqual([false, false, false, false, false]);
    expect(hiddenFlags(HIDDEN, breakpoints)).toEqual([true, true, true, true, true]);
    expect(hiddenFlags({ md: 'hidden' }, breakpoints)).toEqual([false, false, true, true, true]);
    expect(hiddenFlags({ base: 'hidden', md: 'visible' }, breakpoints)).toEqual([true, true, false, false, false]);
    expect(hiddenFlags({ sm: 'hidden', lg: 'visible', xl: 'hidden' }, breakpoints)).toEqual([false, true, true, false, true]);
  });

  it('writes the canonical value of every set of hidden breakpoints, the one the normalizer keeps', () => {
    for (let mask = 0; mask < 2 ** breakpoints.length; mask++) {
      const flags = breakpoints.map((_, index) => ((mask >> index) & 1) === 1);
      const value = valueFromFlags(flags, breakpoints);
      expect(hiddenFlags(value, breakpoints), `mask ${mask}`).toEqual(flags);
      const explicit = Object.fromEntries(breakpoints.map((bp, index) => [bp, flags[index] ? 'hidden' : 'visible']));
      expect(value, `mask ${mask}`).toEqual(normalizeStyle({ [VISIBILITY_GROUP]: explicit }, registry)[VISIBILITY_GROUP] ?? null);
    }
    expect(valueFromFlags([true, true, true, true, true], breakpoints)).toBe(HIDDEN);
    expect(valueFromFlags([false, false, false, false, false], breakpoints)).toBeNull();
  });

  it('flips one breakpoint alone', () => {
    expect(toggleAt(null, 'md', breakpoints)).toEqual({ md: 'hidden', lg: 'visible' });
    expect(toggleAt({ md: 'hidden', lg: 'visible' }, 'md', breakpoints)).toBeNull();
    expect(toggleAt(HIDDEN, 'base', breakpoints)).toEqual({ sm: 'hidden' });
    expect(toggleAt({ md: 'hidden' }, 'xl', breakpoints)).toEqual({ md: 'hidden', xl: 'visible' });
    expect(toggleAt(null, 'nope', breakpoints)).toBeNull();
  });

  it('answers hidden at a breakpoint and hidden everywhere', () => {
    expect(hiddenAt({ md: 'hidden' }, 'lg', breakpoints)).toBe(true);
    expect(hiddenAt({ md: 'hidden' }, 'sm', breakpoints)).toBe(false);
    expect(hiddenAt(HIDDEN, 'nope', breakpoints)).toBe(false);
    expect(hiddenEverywhere(HIDDEN, breakpoints)).toBe(true);
    expect(hiddenEverywhere({ base: 'hidden', xl: 'visible' }, breakpoints)).toBe(false);
    expect(hiddenEverywhere(null, [])).toBe(false);
  });

  it('matches the registry breakpoints', () => {
    expect(registry.breakpoints.map((bp) => bp.key)).toEqual(breakpoints);
  });
});
