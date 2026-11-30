import { describe, expect, it } from 'vitest';
import { CONTAINER_SIZE_GROUPS, CONTAINER_UNIT, usesContainerSize } from '../../src/core/containerSize';
import { variantNodes } from '../../src/core/manifest';
import { compileNodeClasses, type ComponentInfo } from '../../src/core/styleRefs';
import type { Settings } from '../../src/types/settings';
import { manifest, registry, shipped, shippedPresets } from './support';

describe('the size container on the variant root (J4b, PHP NodeClasses + ContainerSizeTest)', () => {
  const cta = shipped('cta', 'text-center');
  const root = variantNodes(manifest('cta'), cta.variant)[0]!;
  const component: ComponentInfo = { category: 'modules', rootId: root.id };
  const ctx = { registry, presets: shippedPresets, component };
  const tokens = (classes: string): string[] => classes.split(/\s+/).filter((token) => token !== '');

  /**
   * @pre none.
   * @post Returns CTA text-center's settings with the title's style and extra replaced.
   */
  function withTitle(style: Record<string, unknown>, extra?: string): Settings {
    return { ...cta.settings, nodes: { ...cta.settings.nodes, 'heading.title': { style: style as never, ...(extra === undefined ? {} : { extra }) } } };
  }

  it('names the registry\'s size container, groups and units as PHP does', () => {
    expect(registry.system.sizeContainer).toBe('@container');
    expect(CONTAINER_SIZE_GROUPS).toEqual(['textScale']);
    expect(registry.groups.textScale?.custom).toEqual({ kind: 'cqw', class: '[font-size:{v}]' });
    expect(['[font-size:22cqw]', 'md:w-[50cqi]', '[font-size:21px]', 'cqw-thing'].map((token) => CONTAINER_UNIT.test(token))).toEqual([true, true, false, false]);
  });

  it('says whether a component sizes by its width: a fluid size or an Advanced class in a container unit', () => {
    expect(usesContainerSize(cta.settings)).toBe(false);
    expect(usesContainerSize(withTitle({ textScale: { base: '22.08cqw' } }))).toBe(true);
    expect(usesContainerSize(withTitle({}, 'md:[font-size:12cqw]'))).toBe(true);
    expect(usesContainerSize(withTitle({}, '[font-size:21px]'))).toBe(false);
  });

  it('gives the root the size container after the component group, and no other node', () => {
    const settings = withTitle({ textColor: { groupHover: 'white' }, textScale: '20cqw' });
    expect(tokens(compileNodeClasses(root, settings, ctx).classes).slice(-2)).toEqual(['group/fl', '@container']);
    expect(tokens(compileNodeClasses(root, withTitle({ textScale: '20cqw' }), ctx).classes).at(-1)).toBe('@container');
    expect(tokens(compileNodeClasses(root, cta.settings, ctx).classes)).not.toContain('@container');
    const title = variantNodes(manifest('cta'), cta.variant).find((node) => node.id === 'heading.title')!;
    expect(tokens(compileNodeClasses(title, settings, ctx).classes)).toContain('[font-size:20cqw]');
    expect(tokens(compileNodeClasses(title, settings, ctx).classes)).not.toContain('@container');
  });
});
