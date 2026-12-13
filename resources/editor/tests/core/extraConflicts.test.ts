import { describe, expect, it } from 'vitest';
import { extraConflicts, splitVariants } from '../../src/core/extraConflicts';
import { registry, shippedPresets } from './support';

describe('splitVariants', () => {
  it('splits on top-level colons only', () => {
    expect(splitVariants('md:hover:[font-size:1px]')).toEqual({ variants: ['md', 'hover'], utility: '[font-size:1px]' });
    expect(splitVariants('text-[color:var(--x)]')).toEqual({ variants: [], utility: 'text-[color:var(--x)]' });
    expect(splitVariants('[&>div]:shrink-0')).toEqual({ variants: ['[&>div]'], utility: 'shrink-0' });
  });
});

describe('extraConflicts (TS5)', () => {
  it('finds no class in any shipped preset\'s Advanced box: each is a control\'s value since P15', () => {
    const extras = shippedPresets.flatMap((preset) => Object.entries(preset.settings.nodes).filter(([, node]) => node.extra !== undefined).map(([id]) => `${preset.component}/${preset.handle} ${id}`));
    expect(extras).toEqual([]);
  });

  it('flags tokens a set group matches at the same key', () => {
    const node = { style: { textSize: 'h2--base', paddingX: { base: 'md', lg: 'xl' }, textColor: { base: 'white', hover: 'primary-500' } } };
    const tokens = 'text-lg md:text-xl lg:px-4 px-2 sm:px-3 hover:text-[#fff] text-[var(--brand)] font-bold max-lg:px-1 text-lg';
    expect(extraConflicts(tokens, node, registry)).toEqual([
      { token: 'text-lg', group: 'textSize', key: 'base' },
      { token: 'lg:px-4', group: 'paddingX', key: 'lg' },
      { token: 'px-2', group: 'paddingX', key: 'base' },
      { token: 'hover:text-[#fff]', group: 'textColor', key: 'hover' },
      { token: 'text-[var(--brand)]', group: 'textColor', key: 'base' },
    ]);
  });

  it('flags exact duplicates of a bundle group (no match pattern), at the compiled key', () => {
    const node = { style: { hoverEffect: 'icon-slide' } };
    expect(registry.groups.hoverEffect?.match).toBeNull();
    expect(extraConflicts(['motion-safe:[&_svg]:transition-transform', 'hover:[&_svg]:translate-x-[var(--fl-fx-distance,calc(var(--spacing)*1))]', 'bg-black', 'md:[&_svg]:transition-transform'], node, registry)).toEqual([
      { token: 'motion-safe:[&_svg]:transition-transform', group: 'hoverEffect', key: 'base' },
      { token: 'hover:[&_svg]:translate-x-[var(--fl-fx-distance,calc(var(--spacing)*1))]', group: 'hoverEffect', key: 'base' },
    ]);
  });

  it('accepts the important modifier and returns nothing for an unset node', () => {
    expect(extraConflicts('!text-lg text-lg!', { style: { textSize: 'h2--base' } }, registry).map((c) => c.token)).toEqual(['!text-lg', 'text-lg!']);
    expect(extraConflicts('text-lg', {}, registry)).toEqual([]);
  });

  it('reads a transition class with or without motion-safe: as its group\'s, which compiles it under motion-safe: (reduced motion)', () => {
    const node = { style: { transition: 'all', transitionDuration: '200' } };
    expect(extraConflicts('transition-colors duration-300 motion-safe:duration-200 delay-150', node, registry)).toEqual([
      { token: 'transition-colors', group: 'transition', key: 'base' },
      { token: 'duration-300', group: 'transitionDuration', key: 'base' },
      { token: 'motion-safe:duration-200', group: 'transitionDuration', key: 'base' },
    ]);
  });

  it('reads a component hover token at its state key through the registry prefix (P9)', () => {
    const node = { style: { textColor: { base: 'black', groupHover: 'white' }, scale: { 'md:groupHover': '105' } } };
    expect(extraConflicts('group-hover/fl:text-[#fff] md:group-hover/fl:scale-105 hover:text-[#fff] group-hover:text-[#fff]', node, registry)).toEqual([
      { token: 'group-hover/fl:text-[#fff]', group: 'textColor', key: 'groupHover' },
      { token: 'md:group-hover/fl:scale-105', group: 'scale', key: 'md:groupHover' },
    ]);
  });
});
