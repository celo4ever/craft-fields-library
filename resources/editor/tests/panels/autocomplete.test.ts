import { describe, expect, it } from 'vitest';
import { completeDisplay } from '../../src/store/boot';
import { SUGGEST_LIMIT, acceptSuggestion, classVocabulary, detectTrigger, filterClasses, filterTokens, triggerAtCursor } from '../../src/panels/autocomplete';
import { registry } from '../core/support';

const display = completeDisplay(registry.display);
const vocabulary = classVocabulary(registry, display);
const vars = { '--fl-primary-500': '#4000ff', '--fl-primary-50': '#f5f0ff', '--fl-spacing-md': '1rem', '--other': 'x' };

describe('classVocabulary (E46)', () => {
  it('lists every registry class token once, bundles split, with its first group label', () => {
    const classes = vocabulary.map((entry) => entry.cls);
    expect(new Set(classes).size).toBe(classes.length);
    expect(classes).toContain('text-center');
    expect(classes).toContain('flex');
    expect(vocabulary.find((entry) => entry.cls === 'text-center')?.label).toBe(display.groups.textAlign?.label);
    expect(classes.every((cls) => !/\s/.test(cls))).toBe(true);
    expect(classVocabulary(registry, display)).toBe(vocabulary);
  });
});

describe('triggers', () => {
  it('detects a class being typed, with its variant prefix', () => {
    expect(detectTrigger('flex text-ce', 12)).toEqual({ kind: 'class', start: 5, end: 12, query: 'text-ce', prefix: '' });
    expect(detectTrigger('md:hover:bg-', 12)).toEqual({ kind: 'class', start: 0, end: 12, query: 'bg-', prefix: 'md:hover:' });
    expect(detectTrigger('flex ', 5)).toBeNull();
  });

  it('detects an open var( and nothing after it is closed', () => {
    expect(detectTrigger('bg-[var(--fl-pri', 16)).toEqual({ kind: 'token', start: 8, end: 16, query: '--fl-pri', prefix: '' });
    expect(detectTrigger('bg-[var(--fl-x)]', 16)?.kind).toBe('class');
  });

  it('finds the whole token under a moved cursor (E47)', () => {
    expect(triggerAtCursor('flex md:gap-4 grid', 9)).toEqual({ kind: 'class', start: 5, end: 13, query: 'gap-4', prefix: 'md:' });
    expect(triggerAtCursor('flex  grid', 5)).toBeNull();
  });
});

describe('filters', () => {
  it('ranks prefix matches first, then alphabetically, and caps the list', () => {
    const items = filterClasses(vocabulary, 'center');
    expect(items.length).toBeGreaterThan(0);
    expect(items.length).toBeLessThanOrEqual(SUGGEST_LIMIT);
    const first = filterClasses(vocabulary, 'text-c');
    expect(first[0]?.insert.startsWith('text-c')).toBe(true);
    expect(filterClasses(vocabulary, '')).toEqual([]);
  });

  it('keeps the typed variant prefix on every suggestion', () => {
    const items = filterClasses(vocabulary, 'text-cen', 'md:');
    expect(items.map((item) => item.insert)).toContain('md:text-center');
    expect(items.every((item) => item.insert.startsWith('md:'))).toBe(true);
  });

  it('suggests brand tokens by bare name, accepting a typed --fl- prefix', () => {
    expect(filterTokens(vars, 'pri').map((item) => item.label)).toEqual(['primary-50', 'primary-500']);
    expect(filterTokens(vars, '--fl-pri').map((item) => item.insert)).toEqual(['--fl-primary-50', '--fl-primary-500']);
    expect(filterTokens(vars, '').map((item) => item.insert)).toEqual(['--fl-primary-50', '--fl-primary-500', '--fl-spacing-md']);
    expect(filterTokens(vars, 'spac')[0]).toEqual({ insert: '--fl-spacing-md', label: 'spacing-md', detail: '1rem' });
  });
});

describe('acceptSuggestion', () => {
  it('replaces the whole class token', () => {
    const trigger = triggerAtCursor('flex md:gap-4 grid', 9)!;
    expect(acceptSuggestion('flex md:gap-4 grid', trigger, { insert: 'md:gap-6', label: '', detail: '' })).toEqual({ text: 'flex md:gap-6 grid', caret: 13 });
  });

  it('closes a brand token unless a parenthesis follows', () => {
    const open = detectTrigger('bg-[var(--fl-pri', 16)!;
    expect(acceptSuggestion('bg-[var(--fl-pri', open, { insert: '--fl-primary-500', label: '', detail: '' })).toEqual({
      text: 'bg-[var(--fl-primary-500)',
      caret: 25,
    });
    const closed = { ...open, end: 16 };
    expect(acceptSuggestion('bg-[var(--fl-pri)]', closed, { insert: '--fl-primary-500', label: '', detail: '' })).toEqual({
      text: 'bg-[var(--fl-primary-500)]',
      caret: 25,
    });
  });
});
