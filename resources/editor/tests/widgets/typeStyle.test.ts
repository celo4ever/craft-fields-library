import { describe, expect, it } from 'vitest';
import { styleHint, styleValue } from '../../src/widgets/typeStyle';

const BREAKPOINTS = ['base', 'sm', 'md', 'lg', 'xl'];

// A Brand text style as BrandCss::vars() writes it: its base values on :root and its values at the breakpoints it sets
// one at as constants (brand\TextStyles::constants()).
const VARS: Readonly<Record<string, string>> = {
  '--fl-text-h1': '40px',
  '--fl-text-h1--base': '40px',
  '--fl-text-h1--lg': '56px',
  '--fl-text-h1-weight': '700',
  '--fl-text-h1-leading': 'round(1.2em, 1px)',
  '--fl-leading-h1--base': 'round(1.2em, 1px)',
  '--fl-leading-h1--lg': '1.1',
  '--fl-text-h1-tracking': '-0.02em',
};

describe('styleValue', () => {
  it('reads a text style\'s size at a breakpoint, else at the nearest narrower one it sets one at, else its base', () => {
    expect(styleValue('h1', 'size', 'lg', VARS, BREAKPOINTS)).toBe('56px');
    expect(styleValue('h1', 'size', 'xl', VARS, BREAKPOINTS)).toBe('56px');
    expect(styleValue('h1', 'size', 'md', VARS, BREAKPOINTS)).toBe('40px');
    expect(styleValue('h1', 'size', 'base', VARS, BREAKPOINTS)).toBe('40px');
  });

  it('reads its weight, its line height (one rounded to the pixel as its ratio) and its letter spacing', () => {
    expect(styleValue('h1', 'weight', 'lg', VARS, BREAKPOINTS)).toBe('700');
    expect(styleValue('h1', 'leading', 'base', VARS, BREAKPOINTS)).toBe('1.2');
    expect(styleValue('h1', 'leading', 'xl', VARS, BREAKPOINTS)).toBe('1.1');
    expect(styleValue('h1', 'tracking', 'md', VARS, BREAKPOINTS)).toBe('-0.02em');
  });

  it('gives nothing for a style the Brand does not define', () => {
    expect(styleValue('quote', 'size', 'base', VARS, BREAKPOINTS)).toBeNull();
  });
});

describe('styleHint', () => {
  it('names the text style and the value it gives the group at the breakpoint', () => {
    expect(styleHint('textSize', 'h1', 'Heading 1', 'lg', VARS, BREAKPOINTS)).toBe('Heading 1 · 56px');
    expect(styleHint('fontWeight', 'h1', 'Heading 1', 'lg', VARS, BREAKPOINTS)).toBe('Heading 1 · 700');
    expect(styleHint('lineHeight', 'h1', 'Heading 1', 'md', VARS, BREAKPOINTS)).toBe('Heading 1 · 1.2');
    expect(styleHint('letterSpacing', 'h1', 'Heading 1', 'base', VARS, BREAKPOINTS)).toBe('Heading 1 · -0.02em');
  });

  it('gives nothing for a group a text style does not set, or a value the Brand lacks', () => {
    expect(styleHint('textColor', 'h1', 'Heading 1', 'base', VARS, BREAKPOINTS)).toBeNull();
    expect(styleHint('textSize', 'quote', 'Quote', 'base', VARS, BREAKPOINTS)).toBeNull();
  });
});
