import { describe, expect, it } from 'vitest';
import { registryPattern } from '../../src/core/pattern';
import { styleEntries, styleMap } from '../../src/core/styleValue';

describe('styleMap and styleEntries', () => {
  it('read a scalar as its base value, nothing as no entry and a map as itself', () => {
    expect(styleMap('white')).toEqual({ base: 'white' });
    expect(styleMap(undefined)).toEqual({});
    expect(styleMap(null)).toEqual({});
    const map = { base: 'white', 'md:hover': 'black' };
    expect(styleMap(map)).toBe(map);
    expect(styleEntries(map)).toEqual([['base', 'white'], ['md:hover', 'black']]);
    expect(styleEntries('white')).toEqual([['base', 'white']]);
  });
});

describe('registryPattern', () => {
  it('compiles a registry match once and gives null for one that does not compile', () => {
    const pattern = registryPattern('^w-\\[');
    expect(pattern?.test('w-[12px]')).toBe(true);
    expect(registryPattern('^w-\\[')).toBe(pattern);
    expect(registryPattern('(')).toBeNull();
  });
});
