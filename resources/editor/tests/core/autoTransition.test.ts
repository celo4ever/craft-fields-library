/**
 * Transition «Only what changes» (PHP tests/Controls/AutoTransitionTest.php): the TS compiler names the properties a
 * node's states change, token for token as PHP, and nothing for layout, a place, an error or a breakpoint.
 */
import { describe, expect, it } from 'vitest';
import { compileNode } from '../../src/core/compile';
import type { StyleNode } from '../../src/core/types';
import { registry } from './support';

/**
 * @pre style is a node's style without its transition.
 * @post Returns the transition tokens of the node with transition auto.
 */
function transitions(style: Record<string, unknown>, node: Partial<StyleNode> = {}, presets: Record<string, StyleNode> = {}): string[] {
  const classes = compileNode({ ...node, style: { transition: 'auto', ...style } } as StyleNode, registry, (uid) => presets[uid] ?? null);
  return classes.split(' ').filter((token) => token.startsWith('motion-safe:transition'));
}

/**
 * @pre classes is a class string.
 * @post Returns its transition and timing tokens: the property, the duration, the curve and the delay, at any key.
 */
function timed(classes: string): string[] {
  return classes.split(' ').filter((token) => /(^|:)(transition|duration|ease|delay)-/.test(token));
}

// The timing a node starts with in the shipped presets: the Brand's base duration and its curve, and a delay.
const TIMING = { transitionDuration: 'base', transitionEase: 'brand-out', transitionDelay: '75' };

describe('a node with transition auto', () => {
  it('transitions the properties its states change', () => {
    expect(transitions({ textColor: { base: 'ink', hover: 'ink-accent' } })).toEqual(['motion-safe:transition-[color]']);
    expect(transitions({ bgColor: { base: 'white', hover: 'ink-surface' }, scale: { base: '100', pressed: '97' } })).toEqual(['motion-safe:transition-[background-color,scale]']);
    expect(transitions({ opacity: { base: '100', starting: '0', closed: '0' } })).toEqual(['motion-safe:transition-[opacity]']);
  });

  it('transitions nothing for layout, a place, an error or a breakpoint', () => {
    expect(transitions({ paddingY: { base: '4', first: '0' }, textColor: { base: 'ink', md: 'ink-soft', invalid: 'ink-accent' } })).toEqual([]);
  });

  it('keeps a node hidden under a state shown until its fade has run, a dialog in the top layer', () => {
    expect(transitions({ opacity: { closed: '0' }, containerDisplay: { base: 'flex', closed: 'none' }, transitionBehavior: 'discrete' })).toEqual(['motion-safe:transition-[display,overlay,opacity]', 'motion-safe:transition-discrete']);
  });

  it('animates a disclosure\'s rows only as it opens and closes', () => {
    expect(transitions({ gridRows: { base: '1fr', closed: '0fr' } })).toEqual(['motion-safe:transition-[grid-template-rows]']);
    expect(transitions({ gridRows: { base: '1fr', scrolled: '0fr' } })).toEqual([]);
  });

  it('counts what a style preset picked for a state changes', () => {
    const presets: Record<string, StyleNode> = {
      'base-style': { style: { bgColor: 'white' } },
      'hover-style': { style: { bgColor: 'ink-surface', textColor: 'ink-accent', paddingY: '4' } },
    };
    expect(transitions({}, { ref: 'base-style', stateRefs: { itemHover: 'hover-style' } }, presets)).toEqual(['motion-safe:transition-[color,background-color]']);
  });

  it('times nothing while its states change nothing: a duration alone would transition every property', () => {
    const compiled = (style: Record<string, unknown>): string[] => timed(compileNode({ style: { transition: 'auto', ...style } } as StyleNode, registry, () => null));
    expect(compiled(TIMING)).toEqual([]);
    expect(compiled({ transitionDuration: { base: 'base', closed: 'fast' }, transitionEase: 'brand-out', containerDisplay: 'flex' })).toEqual([]);
    expect(compiled({ textColor: { base: 'ink', hover: 'ink-accent' }, ...TIMING })).toEqual([
      'motion-safe:transition-[color]', 'motion-safe:duration-[var(--fl-duration-base)]', 'ease-[var(--fl-ease-out)]', 'motion-safe:delay-75',
    ]);
  });

  it('draws a focus ring at once, at its size and in its colour, and fades an outline colour between two looks', () => {
    const ring = { outlineStyle: { focus: 'solid' }, outlineWidth: { focus: 'medium' }, outlineInset: { focus: 'out-medium' }, outlineColor: { focus: 'ink-accent' } };
    expect(transitions({ bgColor: { base: 'white', hover: 'ink-surface', focus: 'ink-surface' }, ...ring })).toEqual(['motion-safe:transition-[background-color]']);
    expect(transitions({ ...ring, outlineColor: { base: 'neutral-300', hover: 'ink-accent', focus: 'ink-accent' } })).toEqual(['motion-safe:transition-[outline-color]']);
  });

  it('times nothing through a style preset whose own states change nothing, its timing nor the node\'s', () => {
    const presets: Record<string, StyleNode> = {
      still: { style: { transition: 'auto', bgColor: 'white', ...TIMING } },
      hovered: { style: { transition: 'auto', bgColor: { base: 'white', hover: 'ink-surface' }, ...TIMING } },
    };
    const compiled = (node: Partial<StyleNode>): string[] => timed(compileNode(node as StyleNode, registry, (uid) => presets[uid] ?? null));
    expect(compiled({ ref: 'still' })).toEqual([]);
    expect(compiled({ ref: 'still', style: { transitionDuration: 'slow' } })).toEqual([]);
    expect(compiled({ ref: 'hovered', style: { transitionDuration: 'slow' } })).toEqual([
      'motion-safe:transition-[background-color]', 'motion-safe:duration-[var(--fl-duration-base)]', 'ease-[var(--fl-ease-out)]', 'motion-safe:delay-75',
      'motion-safe:duration-[var(--fl-duration-slow)]',
    ]);
  });
});
