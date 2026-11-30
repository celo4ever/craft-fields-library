import { describe, expect, it } from 'vitest';
import {
  clearGroup,
  clearStyle,
  clearStyleKeys,
  clearWithDependentsAt,
  moveState,
  scopeKey,
  setBg,
  setExtra,
  setGroupValue,
  setMeta,
  setOption,
  setRef,
  setRefs,
  setSample,
  setStyle,
  setStyles,
  setToggle,
} from '../../src/commands/factories';
import { cloneJson } from '../../src/commands/snapshot';
import type { Command } from '../../src/commands/types';
import { canonicalize } from '../../src/core/canonicalize';
import { changeProblem } from '../../src/commands/validate';
import type { PresetMetaDraft } from '../../src/types/preset';
import type { Settings, SettingsDraft } from '../../src/types/settings';
import { ctxFor, registry, shipped } from '../core/support';
import { expectCanonicalOrder, withGroup } from '../helpers/fixture';
import { setupStores } from '../store/helpers';

const ctx = ctxFor('hero', 'default');
const split = shipped('hero', 'split');

/**
 * @pre command applies to hero/default.
 * @post Returns settings after command, canonicalized.
 */
function run(command: Command, settings: Settings = split.settings): Settings {
  const draft = cloneJson(settings) as SettingsDraft;
  command.apply(draft, ctx);
  return canonicalize(draft, ctx);
}

describe('scopeKey', () => {
  it('builds style-map keys', () => {
    expect(scopeKey({ bp: 'base', state: null })).toBe('base');
    expect(scopeKey({ bp: 'base', state: 'base' })).toBe('base');
    expect(scopeKey({ bp: 'base', state: 'hover' })).toBe('hover');
    expect(scopeKey({ bp: 'md', state: null })).toBe('md');
    expect(scopeKey({ bp: 'md', state: 'hover' })).toBe('md:hover');
  });
});

describe('style commands', () => {
  it('setStyle writes at the scope and collapses base-only maps', () => {
    const base = run(setStyle('section', 'textColor', { bp: 'base', state: null }, 'white'));
    expect(base.nodes.section?.style?.textColor).toBe('white');
    const hover = run(setStyle('section', 'textColor', { bp: 'base', state: 'hover' }, 'primary-500'), base);
    expect(hover.nodes.section?.style?.textColor).toEqual({ base: 'white', hover: 'primary-500' });
    const xl = run(setStyle('content', 'flexDirection', { bp: 'xl', state: null }, 'column'));
    expect(xl.nodes.content?.style?.flexDirection).toEqual({ base: 'column', lg: 'row', xl: 'column' });
    expect(run(setStyle('heading.title', 'textStyle', { bp: 'sm', state: null }, 'h3')).nodes['heading.title']?.style?.textStyle).toEqual({
      base: 'h2',
      sm: 'h3',
      md: 'h1',
      lg: 'h1',
    });
  });

  it('setStyle creates a node that had no settings', () => {
    const empty = canonicalize({}, ctx);
    expect(run(setStyle('image', 'borderRadius', { bp: 'base', state: null }, 'md'), empty).nodes).toEqual({ image: { style: { borderRadius: 'md' } } });
  });

  it('clearStyle removes one key, the group when emptied, the node when nothing is left', () => {
    const cleared = run(clearStyle('content', 'flexDirection', { bp: 'lg', state: null }));
    expect(cleared.nodes.content?.style?.flexDirection).toBe('column');
    const again = run(clearStyle('content', 'flexDirection', { bp: 'base', state: null }), cleared);
    expect(again.nodes.content?.style).not.toHaveProperty('flexDirection');
    const node = canonicalize({ nodes: { image: { style: { borderRadius: 'md' } } } }, ctx);
    expect(run(clearStyle('image', 'borderRadius', { bp: 'base', state: null }), node).nodes).toEqual({});
  });

  it('clearWithDependentsAt clears a group and its dependents at one breakpoint only (Q12)', () => {
    const settings = canonicalize(
      {
        nodes: {
          content: {
            style: {
              containerDisplay: { base: 'flex', lg: 'grid' },
              flexDirection: { base: 'column', lg: 'row' },
              gap: { base: 'lg', lg: 'xl' },
              gridCols: { lg: '3' },
              alignItems: 'center',
              paddingX: { base: 'md', lg: 'lg' },
            },
          },
        },
      },
      ctx,
    );
    const lg = run(clearWithDependentsAt('content', 'containerDisplay', 'lg'), settings).nodes.content?.style;
    expect(lg).toEqual({ paddingX: { base: 'md', lg: 'lg' }, containerDisplay: 'flex', flexDirection: 'column', alignItems: 'center', gap: 'lg' });
    const base = run(clearWithDependentsAt('content', 'containerDisplay', 'base'), settings).nodes.content?.style;
    expect(base).toEqual({ paddingX: { base: 'md', lg: 'lg' }, containerDisplay: { lg: 'grid' }, flexDirection: { lg: 'row' }, gap: { lg: 'xl' }, gridCols: { lg: '3' } });
    expect(run(clearWithDependentsAt('section', 'containerDisplay', 'md'), settings)).toEqual(settings);
    expect(clearWithDependentsAt('content', 'containerDisplay', 'md').label).toBe('Clear containerDisplay (md)');
    expect(clearWithDependentsAt('content', 'containerDisplay', 'md', 'display').label).toBe('Clear display (md)');
  });

  it('setExtra normalizes whitespace and removes an empty extra', () => {
    expect(run(setExtra('section', '  min-w-0\t\nisolate ')).nodes.section?.extra).toBe('min-w-0 isolate');
    expect(run(setExtra('section', ['a b', 'c'])).nodes.section?.extra).toBe('a b c');
    expect(run(setExtra('content', '')).nodes.content).not.toHaveProperty('extra');
  });

  it('declares the preview path of each command (§4.4)', () => {
    expect(setStyle('a', 'g', { bp: 'base', state: null }, 'v').effect).toEqual({ kind: 'style', nodeIds: ['a'] });
    expect(clearStyle('a', 'g', { bp: 'base', state: null }).effect.kind).toBe('style');
    expect(clearWithDependentsAt('a', 'containerDisplay', 'md').effect.kind).toBe('style');
    expect(setExtra('a', 'x').effect.kind).toBe('style');
    expect(setGroupValue('a', 'visibility', 'hidden').effect).toEqual({ kind: 'style', nodeIds: ['a'] });
    for (const command of [setRef('a', null), setBg('a', 'image', null), setToggle('t', true), setOption('o', 'v'), setSample('s', null), setRefs('r', null)]) {
      expect(command.effect.kind).toBe('render');
    }
    expect(setMeta('name', 'x').effect.kind).toBe('meta');
  });

  it('coalesces by node, group and scope', () => {
    expect(setStyle('a', 'g', { bp: 'md', state: null }, 'x').key).toBe(setStyle('a', 'g', { bp: 'md', state: null }, 'y').key);
    expect(setStyle('a', 'g', { bp: 'md', state: null }, 'x').key).not.toBe(setStyle('a', 'g', { bp: 'lg', state: null }, 'x').key);
    expect(setExtra('a', 'x').key).toBe(setExtra('a', 'xy').key);
  });
});

describe('node and named commands', () => {
  it('setRef and setBg set and clear', () => {
    const uid = '11111111-1111-4111-8111-111111111111';
    expect(run(setRef('button', null)).nodes.button).not.toHaveProperty('ref');
    expect(run(setRef('button', uid)).nodes.button?.ref).toBe(uid);
    const bg = run(setBg('section', 'hover', uid));
    expect(bg.nodes.section?.bg).toEqual({ image: null, hover: uid });
    expect(run(setBg('section', 'hover', null), bg).nodes.section).not.toHaveProperty('bg');
  });

  it('setGroupValue replaces or removes a whole group value, other groups kept (P8)', () => {
    const hidden = run(setGroupValue('imageCol', 'visibility', { base: 'hidden', md: 'visible' }));
    expect(hidden.nodes.imageCol?.style).toEqual({ ...(split.settings.nodes.imageCol?.style ?? {}), visibility: { base: 'hidden', md: 'visible' } });
    expect(run(setGroupValue('imageCol', 'visibility', 'hidden'), hidden).nodes.imageCol?.style?.visibility).toBe('hidden');
    expect(run(setGroupValue('imageCol', 'visibility', null), hidden).nodes.imageCol?.style).not.toHaveProperty('visibility');
    expect(setGroupValue('a', 'visibility', 'hidden').key).toBe(setGroupValue('a', 'visibility', 'hidden').key);
    expect(setGroupValue('a', 'visibility', 'hidden').key).not.toBe(setGroupValue('a', 'visibility', null).key);
  });

  it('setToggle, setOption, setSample and setRefs edit their sections', () => {
    expect(run(setToggle('image', false)).toggles).toEqual({ image: false });
    expect([setToggle('sticky', true).label, setToggle('sticky', false).label], 'a toggle is a behaviour, not a node\'s visibility (P8)').toEqual(['Turn sticky on', 'Turn sticky off']);
    expect(run(setSample('visual', null)).samples).toEqual({});
    expect(run(setSample('background', 'abc')).samples).toEqual({ background: 'abc', visual: split.settings.samples.visual });
    const draft = cloneJson(split.settings) as SettingsDraft;
    setOption('openMode', 'click').apply(draft, ctx);
    setRefs('card', 'u').apply(draft, ctx);
    expect(draft.options).toEqual({ openMode: 'click' });
    expect(draft.refs).toEqual({ card: 'u' });
    setRefs('card', '').apply(draft, ctx);
    expect(draft.refs).toEqual({});
  });

  it('setMeta edits only the meta', () => {
    const command = setMeta('handle', 'new-handle');
    const meta: PresetMetaDraft = { name: 'n', handle: 'h', isDefault: false };
    command.applyMeta?.(meta);
    expect(meta).toEqual({ name: 'n', handle: 'new-handle', isDefault: false });
    expect(run(command)).toEqual(canonicalize(split.settings, ctx));
  });
});

describe('setStyles', () => {
  it('writes several groups of one node at one scope as one command, null clearing', () => {
    const scope = { bp: 'md', state: null };
    const both = run(setStyles('content', scope, [{ group: 'paddingX', value: 'xl' }, { group: 'paddingY', value: 'lg' }]));
    const stepwise = run(setStyle('content', 'paddingY', scope, 'lg'), run(setStyle('content', 'paddingX', scope, 'xl')));
    const cleared = run(setStyles('content', scope, [{ group: 'paddingX', value: null }]), both);

    expect(both).toEqual(stepwise);
    expect(cleared).toEqual(run(clearStyle('content', 'paddingX', scope), run(setStyle('content', 'paddingY', scope, 'lg'))));
  });

  it('has one key for the whole edit set', () => {
    expect(setStyles('content', { bp: 'base', state: null }, [{ group: 'paddingX', value: 'xl' }, { group: 'paddingY', value: 'lg' }]).key)
      .toBe(`styles:content:paddingX,paddingY:${scopeKey({ bp: 'base', state: null })}`);
  });
});

describe('clearGroup', () => {
  it('removes every scope of the group in one command', () => {
    const md = { bp: 'md', state: null };
    const set = run(setStyle('content', 'paddingX', md, 'xl'));
    const cleared = run(clearGroup('content', 'paddingX'), set);

    expect(set.nodes['content']?.style?.paddingX).toBeDefined();
    expect(cleared.nodes['content']?.style?.paddingX).toBeUndefined();
    expect(clearGroup('content', 'paddingX').key).toBe('clearGroup:content:paddingX');
  });
});

describe('clearStyleKeys', () => {
  it('removes the listed keys of one group in one command, the others kept, and the group once emptied', () => {
    const draft = cloneJson(split.settings) as SettingsDraft;
    draft.nodes.content = { style: { paddingX: { base: 'md', md: 'lg', 'old:key': 'xl' } } };
    clearStyleKeys('content', 'paddingX', ['md', 'old:key']).apply(draft, ctx);
    expect(draft.nodes.content?.style?.paddingX).toEqual({ base: 'md' });
    clearStyleKeys('content', 'paddingX', ['base']).apply(draft, ctx);
    expect(draft.nodes.content?.style).not.toHaveProperty('paddingX');
    expect(clearStyleKeys('content', 'paddingX', ['md', 'lg']).key).toBe('clearKeys:content:paddingX:md,lg');
    expect(clearStyleKeys('content', 'paddingX', ['md']).effect).toEqual({ kind: 'style', nodeIds: ['content'] });
  });
});

describe('moveState (P9: Activates on This element ⇄ The component)', () => {
  const title = (node: Settings['nodes'][string]): Settings => ({ ...split.settings, nodes: { ...split.settings.nodes, 'heading.title': node } });
  // No hover group is responsive today; a responsive text colour checks the per-breakpoint keys.
  const responsive = { ...ctx, registry: withGroup(registry, 'textColor', { responsive: true }) };
  const runIn = (command: Command, settings: Settings): Settings => {
    const draft = cloneJson(settings) as SettingsDraft;
    command.apply(draft, responsive);
    return canonicalize(draft, responsive);
  };
  const moved = {
    style: {
      textColor: { base: 'neutral-800', hover: 'primary-500', 'md:hover': 'white' },
      scale: { hover: '105' },
      hoverEffect: 'text-swap',
      transition: 'all',
      transitionDuration: '200',
    },
    extra: 'shadow-sm hover:shadow-xl md:hover:scale-110 group-hover:opacity-50',
  };

  it('moves every value of the state, per breakpoint, and the extra tokens of its prefix, in canonical order', () => {
    const result = runIn(moveState('heading.title', 'hover', 'groupHover'), title(moved)).nodes['heading.title'];
    expect(result?.style).toEqual({
      textColor: { base: 'neutral-800', groupHover: 'primary-500', 'md:groupHover': 'white' },
      scale: { groupHover: '105' },
      hoverEffect: 'text-swap',
      transition: 'all',
      transitionDuration: '200',
    });
    expect(Object.keys(result?.style?.textColor as object)).toEqual(['base', 'groupHover', 'md:groupHover']);
    expectCanonicalOrder(result?.style as Record<string, string>, responsive.registry);
    expect(result?.extra).toBe('shadow-sm group-hover/fl:shadow-xl md:group-hover/fl:scale-110 group-hover:opacity-50');
    const back = runIn(moveState('heading.title', 'groupHover', 'hover'), { ...split.settings, nodes: { ...split.settings.nodes, 'heading.title': result! } });
    expect(back.nodes['heading.title']).toEqual(canonicalize(title(moved), responsive).nodes['heading.title']);
  });

  it('replaces a value already at the target key and drops a token equal to an earlier one', () => {
    const result = runIn(
      moveState('heading.title', 'hover', 'groupHover'),
      title({ style: { textColor: { hover: 'white', groupHover: 'black', 'lg:groupHover': 'neutral-800' } }, extra: 'group-hover/fl:underline hover:underline' }),
    ).nodes['heading.title'];
    expect(result?.style?.textColor).toEqual({ groupHover: 'white', 'lg:groupHover': 'neutral-800' });
    expect(result?.extra).toBe('group-hover/fl:underline');
  });

  it('keeps the value of a group that does not take the target state, and leaves base values, images and other nodes alone', () => {
    const narrow = { ...ctx, registry: withGroup(responsive.registry, 'scale', { states: ['hover'] }) };
    const draft = cloneJson(title({ ...moved, bg: { image: null, hover: '11111111-1111-4111-8111-111111111111' } })) as SettingsDraft;
    moveState('heading.title', 'hover', 'groupHover').apply(draft, narrow);
    const node = canonicalize(draft, narrow).nodes['heading.title'];
    expect(node?.style?.scale).toEqual({ hover: '105' });
    expect(node?.style?.textColor).toEqual({ base: 'neutral-800', groupHover: 'primary-500', 'md:groupHover': 'white' });
    expect(node?.bg).toEqual({ image: null, hover: '11111111-1111-4111-8111-111111111111' });
    expect(canonicalize(draft, ctx).nodes.section).toEqual(canonicalize(split.settings, ctx).nodes.section);
  });

  it('changes nothing on a node without values of the state, or without settings', () => {
    expect(run(moveState('heading.title', 'hover', 'groupHover'))).toEqual(canonicalize(split.settings, ctx));
    expect(run(moveState('nope', 'hover', 'groupHover'))).toEqual(canonicalize(split.settings, ctx));
    const command = moveState('heading.title', 'hover', 'groupHover');
    expect(command.key).toBe('moveState:heading.title:hover:groupHover');
    expect(command.effect).toEqual({ kind: 'style', nodeIds: ['heading.title'] });
  });

  it('is one undo step in the store, with redo', () => {
    const { editor } = setupStores(split);
    expect(editor.execute(setStyle('heading.title', 'textColor', { bp: 'base', state: 'hover' }, 'white'))).toBe(true);
    expect(editor.execute(setExtra('heading.title', 'md:hover:shadow-xl'))).toBe(true);
    const before = editor.settings!.nodes['heading.title'];
    expect(editor.execute(moveState('heading.title', 'hover', 'groupHover'))).toBe(true);
    expect(editor.settings!.nodes['heading.title']?.style?.textColor).toEqual({ base: 'ink', groupHover: 'white' });
    expect(editor.settings!.nodes['heading.title']?.extra).toBe('md:group-hover/fl:shadow-xl');
    expect(editor.undoLabel).toBe('Move hover values to groupHover');
    expect(editor.undo()).toBe(true);
    expect(editor.settings!.nodes['heading.title']).toEqual(before);
    expect(editor.redo()).toBe(true);
    expect(editor.settings!.nodes['heading.title']?.style?.textColor).toEqual({ base: 'ink', groupHover: 'white' });
    expect(editor.undo()).toBe(true);
    expect(editor.undo()).toBe(true);
    expect(editor.settings!.nodes['heading.title']?.extra).toBeUndefined();
  });

  it('is refused where the component hover is not allowed, as SettingsValidator state_not_allowed', () => {
    const section = setupStores(shipped('section', 'vertical-none'));
    section.editor.execute(setStyle('heading.title', 'textColor', { bp: 'base', state: 'hover' }, 'white'));
    expect(section.editor.execute(moveState('heading.title', 'hover', 'groupHover'))).toBe(false);
    expect(section.editor.rejection?.reason).toBe('nodes.heading.title.style.textColor.groupHover: The component hover is for modules and globals: a sections component cannot use it.');
    const sectionCtx = ctxFor('section', 'default');
    const empty = canonicalize({}, sectionCtx);
    const grouped = canonicalize({ nodes: { 'heading.title': { style: { textColor: { groupHover: 'white' } } } } }, sectionCtx);
    expect(changeProblem(empty, grouped, sectionCtx)).toContain('cannot use it');
    const styleCtx = ctxFor('button-style', 'default');
    expect(changeProblem(canonicalize({}, styleCtx), canonicalize({ nodes: { button: { style: { scale: { groupHover: '105' } } } } }, styleCtx), styleCtx)).toContain('a styles component');
    expect(changeProblem(canonicalize(split.settings, ctx), canonicalize(title({ style: { textColor: { groupHover: 'white' } } }), ctx), ctx)).toBeNull();
  });
});

describe('the active look (J6)', () => {
  const tabsCtx = { ...ctx, manifest: { ...ctx.manifest, editor: { ...ctx.manifest.editor, tabs: true } } };
  const before = canonicalize(split.settings, ctx);
  const withTitle = (node: Settings['nodes'][string]): Settings => canonicalize({ ...split.settings, nodes: { ...split.settings.nodes, 'heading.title': node } }, ctx);
  const withButton = (node: Settings['nodes'][string]): Settings => canonicalize({ ...split.settings, nodes: { ...split.settings.nodes, button: node } }, ctx);

  it('is refused outside a tabs component, at any breakpoint, as SettingsValidator state_not_allowed', () => {
    expect(changeProblem(before, withTitle({ style: { textColor: { base: 'neutral-800', active: 'white' } } }), ctx)).toBe(
      "nodes.heading.title.style.textColor.active: The active look is for an element the component marks active: node 'heading.title' is none.",
    );
    expect(changeProblem(before, withTitle({ style: { opacity: { 'md:activeTab': '60' } } }), ctx)).toBe(
      "nodes.heading.title.style.opacity.md:activeTab: The active tab's look is for tabs components: this component has no tabs.",
    );
  });

  it('is accepted in a tabs component', () => {
    expect(changeProblem(before, withTitle({ style: { textColor: { base: 'neutral-800', active: 'white', 'md:activeTab': 'black' } } }), tabsCtx)).toBeNull();
  });

  it('is accepted on a node the component marks active (editor.active, a pricing switch), never inside it or elsewhere', () => {
    const activeCtx = { ...ctx, manifest: { ...ctx.manifest, editor: { ...ctx.manifest.editor, active: ['heading.title'] } } };
    expect(changeProblem(before, withTitle({ style: { textColor: { base: 'neutral-800', active: 'white' } } }), activeCtx)).toBeNull();
    expect(changeProblem(before, withTitle({ style: { textColor: { 'md:activeTab': 'white' } } }), activeCtx)).toBe(
      "nodes.heading.title.style.textColor.md:activeTab: The active tab's look is for tabs components: this component has no tabs.",
    );
    expect(changeProblem(before, withButton({ style: { bgColor: { active: 'white' } } }), activeCtx)).toBe(
      "nodes.button.style.bgColor.active: The active look is for an element the component marks active: node 'button' is none.",
    );
  });

  it('is never a stateRefs key: only the container states and after the first are', () => {
    const ref = shipped('button-style', 'primary').uid;
    for (const key of ['active', 'md:activeTab']) {
      expect(changeProblem(before, withButton({ ref, stateRefs: { [key]: ref } }), tabsCtx)).toBe(`nodes.button.stateRefs.${key}: '${key}' is no state a style preset applies under; allowed: the item hover, the component hover and after the first, alone or with a breakpoint.`);
    }
  });
});

