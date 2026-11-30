import { describe, expect, it } from 'vitest';
import { FALLBACKS, SKELETONS, skeletonFor } from '../../src/presets/skeletons';
import { manifests } from '../core/support';

describe('component skeletons', () => {
  it('draws every shipped component by the icon its manifest declares', () => {
    for (const manifest of Object.values(manifests)) {
      expect(SKELETONS[manifest.icon], `${manifest.handle}: no skeleton for its icon «${manifest.icon}»`).toBeDefined();
    }
  });

  it('has a skeleton for every category, for a component whose icon names none', () => {
    expect(Object.keys(FALLBACKS).sort()).toEqual(['globals', 'modules', 'sections', 'styles']);
  });

  it('starts every shape inside its 160 × 100 box', () => {
    for (const [name, skeleton] of Object.entries({ ...SKELETONS, ...FALLBACKS })) {
      for (const [kind, x, y] of skeleton.shapes) {
        expect(x >= 0 && x < 160 && y >= 0 && y < 100, `${name}: ${kind} at ${x}, ${y}`).toBe(true);
      }
    }
  });

  it('picks the icon\'s skeleton, else its category\'s, else the modules one', () => {
    expect(skeletonFor('hero', 'modules')).toEqual({ key: 'hero', skeleton: SKELETONS.hero });
    expect(skeletonFor('key-figures', 'modules')).toEqual({ key: 'modules', skeleton: FALLBACKS.modules });
    expect(skeletonFor('home-nav', 'globals')).toEqual({ key: 'globals', skeleton: FALLBACKS.globals });
    expect(skeletonFor('own', 'widgets')).toEqual({ key: 'modules', skeleton: FALLBACKS.modules });
  });
});
