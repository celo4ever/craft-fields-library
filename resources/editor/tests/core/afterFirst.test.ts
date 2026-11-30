import { describe, expect, it } from 'vitest';
import { canonicalize } from '../../src/core/canonicalize';
import { compileNode } from '../../src/core/compile';
import { CONTAINER_STATES, NOT_FIRST, REF_STATES } from '../../src/core/states';
import type { StyleNode } from '../../src/core/types';
import { completeDisplay } from '../../src/store/boot';
import { offersState, type ChoiceContext } from '../../src/store/editState';
import { manifest, registry } from './support';

// A style for every item after the first (docs/specs/P10-ITEM-HOVER.md § After the first), mirroring PHP
// Registry::REF_STATES, Compiler::stateRefTokens() and SettingsValidator (tests/Render/AfterFirstTest.php).
describe('after the first (notFirst)', () => {
  it('names the registry state, a state a style preset applies under beside the container hovers', () => {
    expect(registry.states.find((st) => st.key === NOT_FIRST)).toEqual({ key: 'notFirst', prefix: 'not-first:', label: 'After the first' });
    expect(REF_STATES).toEqual([...CONTAINER_STATES, 'notFirst']);
  });

  it('writes the second preset\'s look under not-first:, its own hover too, as PHP does', () => {
    const presets: Record<string, StyleNode> = {
      primary: { style: { bgColor: { base: 'black', hover: 'neutral-800' }, textColor: 'white', paddingX: '6' } },
      secondary: { style: { bgColor: 'white', textColor: 'black' } },
    };
    const resolve = (uid: string): StyleNode | null => presets[uid] ?? null;
    expect(compileNode({ ref: 'primary', stateRefs: { notFirst: 'secondary' } }, registry, resolve).split(' ')).toEqual([
      'text-white', 'bg-black', 'hover:bg-[var(--fl-neutral-800)]', 'px-6',
      'not-first:text-black', 'not-first:bg-white', 'not-first:hover:bg-white',
    ]);
    expect(() => compileNode({ ref: 'primary', stateRefs: { last: 'secondary' } }, registry, resolve)).toThrow();
  });

  it('canonicalizes its keys in registry order, as PHP does', () => {
    const settings = canonicalize({ nodes: { button: { stateRefs: { 'md:notFirst': 'uid-b', notFirst: 'uid-a' } } } }, { registry, manifest: manifest('cta'), variant: 'default' });
    expect(Object.keys(settings.nodes.button?.stateRefs ?? {})).toEqual(['notFirst', 'md:notFirst']);
  });

  it('is offered on a list item only, or on a node that holds it', () => {
    const display = completeDisplay(undefined);
    const ctx = (isItem: boolean, settings?: ChoiceContext['settings']): ChoiceContext => ({
      registry,
      display,
      category: 'modules',
      rootId: 'root',
      node: { id: 'button' },
      settings,
      isItem,
    });
    expect(offersState(NOT_FIRST, ctx(true))).toBe(true);
    expect(offersState(NOT_FIRST, ctx(false))).toBe(false);
    expect(offersState(NOT_FIRST, ctx(false, { stateRefs: { notFirst: 'uid' } }))).toBe(true);
  });
});
