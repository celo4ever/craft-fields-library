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
});
