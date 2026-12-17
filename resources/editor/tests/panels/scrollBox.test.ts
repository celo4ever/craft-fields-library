import { describe, expect, it } from 'vitest';
import { scrollBoxAround } from '../../src/panels/scrollBox';
import { variantNodes } from '../../src/core/manifest';
import { manifest, registry, shipped } from '../core/support';
import type { NodeSettings, Settings } from '../../src/types/settings';

// Content › Card: section > grid > imageCol > aspect > image, its grid at Overflow Hidden.
const card = shipped('content', 'card');
const nodes = variantNodes(manifest('content'), card.variant);

/**
 * @pre changes are node settings by id.
 * @post Returns Card's settings with each changed node's style merged over its own and its extra replaced when given.
 */
function cardWith(changes: Readonly<Record<string, NodeSettings>>): Settings {
  const merged = { ...card.settings.nodes };
  for (const [id, change] of Object.entries(changes)) {
    const own = merged[id] ?? {};
    merged[id] = { ...own, ...change, style: { ...own.style, ...change.style } };
  }
  return { ...card.settings, nodes: merged };
}

const parallax = { style: { motion: 'parallax-10', motionTrigger: 'scroll' } };

describe('scrollBoxAround (#369)', () => {
  it('names the nearest box around a motion With the scroll whose Overflow makes it a scroll container', () => {
    expect(scrollBoxAround('image', nodes, cardWith({ image: parallax }), registry)).toBe('grid');
    expect(scrollBoxAround('image', nodes, cardWith({ image: parallax, aspect: { style: { overflowY: 'auto' } } }), registry)).toBe('aspect');
  });

  it('names none once every box around it clips with Clip', () => {
    expect(scrollBoxAround('image', nodes, cardWith({ image: parallax, grid: { style: { overflow: 'clip' } }, aspect: { style: { overflow: 'clip' } } }), registry)).toBeNull();
  });

  it('names none for a motion on load or in view, for no motion, and for None', () => {
    expect(scrollBoxAround('image', nodes, cardWith({ image: { style: { motion: 'parallax-10', motionTrigger: 'view' } } }), registry)).toBeNull();
    expect(scrollBoxAround('image', nodes, cardWith({ image: { style: { motion: 'parallax-10' } } }), registry)).toBeNull();
    expect(scrollBoxAround('image', nodes, cardWith({}), registry)).toBeNull();
    expect(scrollBoxAround('image', nodes, cardWith({ image: { style: { motion: 'none', motionTrigger: 'scroll' } } }), registry)).toBeNull();
  });

  it('reads each width: the box counts where it scrolls while the motion plays With the scroll', () => {
    const clipped = { grid: { style: { overflow: 'clip' } }, aspect: { style: { overflow: 'clip' } } };
    // Hidden from lg, where the motion plays With the scroll from base.
    expect(scrollBoxAround('image', nodes, cardWith({ ...clipped, image: parallax, aspect: { style: { overflow: { base: 'clip', lg: 'hidden' } } } }), registry)).toBe('aspect');
    // Hidden on phones only, where the element has its motion from lg alone (Plays has no widths; Motion has).
    const fromLg = { style: { motion: { base: 'none', lg: 'parallax-10' }, motionTrigger: 'scroll' } };
    expect(scrollBoxAround('image', nodes, cardWith({ ...clipped, image: fromLg, aspect: { style: { overflow: { base: 'hidden', lg: 'clip' } } } }), registry)).toBeNull();
    expect(scrollBoxAround('image', nodes, cardWith({ ...clipped, image: fromLg, aspect: { style: { overflow: { base: 'hidden' } } } }), registry)).toBe('aspect');
  });

  it('reads a box\'s own classes, at any width', () => {
    const clipped = { grid: { style: { overflow: 'clip' } }, aspect: { style: { overflow: 'clip' } } };
    expect(scrollBoxAround('image', nodes, cardWith({ ...clipped, image: parallax, imageCol: { extra: 'rounded md:overflow-x-hidden' } }), registry)).toBe('imageCol');
    expect(scrollBoxAround('image', nodes, cardWith({ ...clipped, image: parallax, imageCol: { extra: 'overflow-clip' } }), registry)).toBeNull();
  });
});
