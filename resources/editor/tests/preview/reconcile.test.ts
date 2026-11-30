// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest';
import { variantNodes } from '../../src/core/manifest';
import { clientNodeClasses, compareRenderedClasses, serverNodesIn } from '../../src/preview/reconcile';
import { manifest, registry, shippedPresets } from '../core/support';
import { render } from '../frame/support';

/**
 * @pre key names a captured render of a shipped preset.
 * @post Returns the TS-compiled classes of every node of that preset's variant, with the shipped presets
 *       as the known style presets.
 */
function clientClasses(key: string): Record<string, string> {
  const captured = render(key);
  const preset = shippedPresets.find((candidate) => candidate.uid === captured.preset);
  if (preset === undefined) {
    throw new Error(`No shipped preset ${captured.preset}`);
  }
  return clientNodeClasses(variantNodes(manifest(preset.component), preset.variant), preset.settings, {
    registry,
    presets: shippedPresets,
    firstNodeId: (component, variant) => variantNodes(manifest(component), variant)[0]?.id ?? null,
  });
}

describe('reconcile check (§4.4, FI risk 1)', () => {
  it('finds no mismatch between TS-compiled classes and real server renders', () => {
    for (const key of ['hero-split', 'nav-links-left', 'testimonials-grid', 'faqs-accordion', 'footer-spacious', 'carousel-standard', 'entries-blog']) {
      expect({ key, mismatches: compareRenderedClasses(render(key).html, clientClasses(key)) }).toEqual({ key, mismatches: [] });
    }
  });

  it('reports the element, the missing and the extra tokens of a drift', () => {
    const expected = { ...clientClasses('hero-split'), content: 'px-4 flex' };
    const mismatches = compareRenderedClasses(render('hero-split').html, expected);
    expect(mismatches).toHaveLength(1);
    expect(mismatches[0]).toMatchObject({ nodeId: 'content', index: 0, missing: ['px-4'] });
    expect(mismatches[0]?.extra).toContain('lg:text-left');
    expect(mismatches[0]?.extra).not.toContain('flex');
  });

  it('names the element index of a repeated node', () => {
    const template = document.createElement('template');
    template.innerHTML = render('hero-split').html;
    template.content.querySelectorAll('[data-fl-node="button"]')[1]?.classList.add('extra-token');
    const mismatches = compareRenderedClasses(template.innerHTML, clientClasses('hero-split'));
    expect(mismatches).toEqual([{ nodeId: 'button', index: 1, missing: [], extra: ['extra-token'] }]);
  });

  it('skips data-fl-server nodes, nested renders and nodes it was not given', () => {
    expect(compareRenderedClasses(render('entries-blog').html, { button: 'nothing-like-it' })).toEqual([]);
    expect(compareRenderedClasses(render('testimonials-grid').html, { card: 'nothing-like-it', role: 'x' })).toEqual([]);
    expect(compareRenderedClasses(render('hero-split').html, {})).toEqual([]);
  });

  it('lists the server nodes of a render (PV5)', () => {
    expect([...serverNodesIn(render('entries-blog').html)]).toEqual(['button']);
    // P15: the phone menu opens by its Closed look, which the client compiles, so it takes no server render.
    expect([...serverNodesIn(render('nav-links-left-open').html)]).toEqual([]);
    expect([...serverNodesIn(render('hero-split').html)]).toEqual([]);
  });
});
