// @vitest-environment happy-dom
/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { DEMO_HOVER, FALLBACK_LINKS, PAGE_TRANSITION, demoCss, headlineHtml, indicatorHtml, linksHtml, mockBody, mockDocument, pageCss, paletteCss, sampleTexts, systemCss } from '../../src/brand/motionMock';
import { motionSystemCss } from '../../src/brand/motionSystem';
import { CHOICES, COLOURS, RHYTHMS } from '../../src/brand/motionValues';
import { CHOICE_GROUPS, RHYTHM_VALUES, VALUE_GROUPS, VALUE_LABELS, ZONE_NAMES, formula, pickOptions, pickSwatch, readout, rhythmEdited, valueLabel } from '../../src/brand/motionTab';
import { splitHeadline } from '../../src/brand/split';
import type { BrandModel } from '../../src/brand/types';

// The Motion tab's labels, readouts and mock (docs/specs/MOTION-SYSTEM.md §8, §11).
const fixtures = JSON.parse(readFileSync(resolve(__dirname, 'fixtures/brand-v2.json'), 'utf8')) as Record<string, { model: BrandModel }>;
const PHP = readFileSync(resolve(__dirname, '../../../../src/brand/BrandCss.php'), 'utf8');

/** The default Brand, with these choices and values. */
function model(motionSystem: Record<string, string> = {}, values: Record<string, number | string> = {}, pageTransition = false): BrandModel {
  const m = structuredClone(fixtures.default!.model);
  return { ...m, motionSystem: { ...m.motionSystem, ...motionSystem }, motionValues: values, pageTransition };
}

describe('the groups', () => {
  it('lists the eight choices in the prototype\'s order, each option of each with its label', () => {
    expect(CHOICE_GROUPS.map((g) => g.key)).toEqual(Object.keys(CHOICES));
    for (const group of CHOICE_GROUPS) {
      expect(Object.keys(group.options)).toEqual([...CHOICES[group.key]]);
    }
    expect(CHOICE_GROUPS.map((g) => g.label)).toEqual([
      'Rhythm and base curve', 'Navigation hover', 'Headline entrance', 'Scroll indicator', 'Scroll speed', 'List interaction', 'Reveal on scroll', 'Transition between views',
    ]);
    expect(CHOICE_GROUPS.map((g) => ZONE_NAMES[g.zone])).toEqual(['Overview', ...CHOICE_GROUPS.slice(1).map((g) => g.label)]);
  });

  it('reads Auto as the site\'s timing or as today, an option by its label, and a value set over the rhythm as Custom', () => {
    const rhythm = CHOICE_GROUPS[0]!;
    const nav = CHOICE_GROUPS[1]!;
    expect([readout(model(), rhythm), readout(model(), nav)]).toEqual(['Auto: Your timing', 'Auto: As today']);
    expect([readout(model({ rhythm: 'quiet' }), rhythm), readout(model({ navHover: 'roll' }), nav)]).toEqual(['Quiet and minimal', 'Counter (roll)']);
    expect(readout(model({ rhythm: 'quiet' }, { navMs: 200 }), rhythm)).toBe('Custom');
    expect(rhythmEdited(model({}, { lineThickness: 3 })), 'a value no rhythm sets').toBe(false);
    expect(readout(model({ rhythm: 'quiet' }, { lineThickness: 3 }), rhythm)).toBe('Quiet and minimal');
  });

  it('groups every value once, as §2.1, each with a label and its unit', () => {
    const keys = VALUE_GROUPS.flatMap((g) => g.keys);
    expect(new Set(keys).size).toBe(keys.length);
    expect(new Set(keys)).toEqual(new Set(Object.keys(VALUE_LABELS)));
    expect(RHYTHM_VALUES).toEqual(Object.keys(RHYTHMS.soft));
    expect([valueLabel('enterMs'), valueLabel('charOffset'), valueLabel('scrubFrom'), valueLabel('dimOpacity'), valueLabel('ease')]).toEqual(['Entrance (ms)', 'Letter rise (em)', 'Starts at (vh)', 'Dimming', 'Curve']);
  });

  it('sums the choices in force in the bottom strip, the view transition\'s Auto as the page transition gives it', () => {
    expect(formula(model())).toBe(`Rhythm: Your timing · Nav: As today · Headline: As today · Indicator: As today · Scroll: As today · Lists: As today · Reveal: As today · Views: Instant · Entrance ${model().timing.slow}ms`);
    expect(formula(model({ rhythm: 'soft', navHover: 'dot' }, { enterMs: 700 }, true))).toBe('Rhythm: Custom · Nav: Active dot · Headline: As today · Indicator: As today · Scroll: As today · Lists: As today · Reveal: As today · Views: Crossfade · Entrance 700ms');
  });
});

describe('the colour picks', () => {
  it('offers the ink tokens, white and black, the stops of the groups that are on and the named colours', () => {
    const m = model();
    const values = pickOptions(m).map((o) => o.value);
    expect(values.slice(0, 11)).toEqual(['ink-strong', 'ink', 'ink-body', 'ink-soft', 'ink-muted', 'ink-accent', 'ink-accent-strong', 'ink-surface', 'ink-surface-accent', 'white', 'black']);
    for (const pick of Object.values(COLOURS)) {
      expect(values, pick).toContain(pick.split('/')[0]);
    }
    const off = m.colors.find((c) => c.group !== null && !m.colorGroups.find((g) => g.slug === c.group)?.enabled);
    if (off !== undefined) {
      expect(values).not.toContain(off.slug);
    }
  });

  it('draws a pick\'s swatch at its alpha, an ink token as the page draws it', () => {
    const m = model();
    expect(pickSwatch(m, 'white')).toBe('#ffffff');
    expect(pickSwatch(m, 'white/25')).toBe('color-mix(in srgb, #ffffff 25%, transparent)');
    expect(pickSwatch(m, 'ink-strong')).toBe(pickSwatch(m, m.grounds.page['ink-strong']));
    expect(pickSwatch(m, 'gone-500')).toBeNull();
  });
});

describe('the mock', () => {
  it('takes the sample\'s texts, and the host, the name and the menu\'s defaults where it gives none', () => {
    expect(sampleTexts({ name: ' Vela ', host: 'vela.example', links: ['Projects', ' ', 'Studio'], headline: 'Move' }, 'cp.example')).toEqual({ name: 'Vela', host: 'vela.example', links: ['Projects', 'Studio', 'Approach', 'Contact'], headline: 'Move' });
    expect(sampleTexts(null, 'cp.example')).toEqual({ name: 'cp.example', host: 'cp.example', links: [...FALLBACK_LINKS], headline: 'cp.example' });
    expect(sampleTexts({ brand: {}, version: 'v1' }, '')).toEqual({ name: 'localhost', host: 'localhost', links: [...FALLBACK_LINKS], headline: 'localhost' });
    expect(sampleTexts({ name: 3, links: 'Home', headline: ['x'] }, 'cp.example').name).toBe('cp.example');
  });

  it('writes the headline as the site does: split for letters and words, escaped text otherwise', () => {
    expect(headlineHtml('A & B', 'chars')).toBe(splitHeadline('A &amp; B', 'chars'));
    expect(headlineHtml('A & B', 'words')).toBe(splitHeadline('A &amp; B', 'words'));
    expect(headlineHtml('<b>A</b>', 'rise')).toBe('&lt;b&gt;A&lt;/b&gt;');
  });

  it('writes the menu\'s links with the nav role, the current one first, and the text-swap layers for roll', () => {
    expect(linksHtml(['Home', 'Work'], 0, false)).toBe('<a class="m-link fl-role-nav-link" href="#" data-mock-link aria-current="page">Home</a><a class="m-link fl-role-nav-link" href="#" data-mock-link>Work</a>');
    expect(linksHtml(['A<'], 0, true)).toBe('<a class="m-link fl-role-nav-link fx-text-swap" href="#" data-mock-link aria-current="page"><span data-fl-fx-layer="out">A&lt;</span><span data-fl-fx-layer="in" aria-hidden="true">A&lt;</span></a>');
  });

  it('writes the indicator as the site\'s header appends it, and none for none and Auto', () => {
    expect(indicatorHtml('bar')).toBe('<div class="fl-sys-progress" data-fl-scroll-progress aria-hidden="true"><span class="fl-sys-progress-fill"></span></div>');
    expect(indicatorHtml('percent')).toBe('<div class="fl-sys-progress" data-fl-scroll-progress aria-hidden="true"><span class="fl-sys-progress-text">0%</span></div>');
    expect([indicatorHtml('none'), indicatorHtml('auto')]).toEqual(['', '']);
  });

  it('marks its nodes with the roles and hooks the site\'s would: the first block\'s headline and picture without a hook', () => {
    const doc = new DOMParser().parseFromString(`<body>${mockBody({ name: 'Vela', host: 'v', links: ['A', 'B', 'C', 'D'], headline: 'Move' }, 'chars', false, 'rail')}</body>`, 'text/html');
    const headline = doc.querySelector('[data-mock-headline]');
    expect(headline?.classList.contains('fl-role-headline')).toBe(true);
    expect(headline?.hasAttribute('data-fl-motion')).toBe(false);
    expect(doc.querySelector('[data-mock-frame]')?.matches('.fl-role-media:not([data-fl-motion])')).toBe(true);
    expect(doc.querySelectorAll('.fl-role-media[data-fl-motion]')).toHaveLength(1);
    expect(doc.querySelectorAll('.fl-role-block[data-fl-motion]')).toHaveLength(5);
    expect(doc.querySelectorAll('[data-part="stats"] > .fl-role-block[data-fl-motion]')).toHaveLength(3);
    expect(doc.querySelectorAll('.fl-role-item')).toHaveLength(6);
    expect(doc.querySelectorAll('[data-fl-nav] .fl-role-nav-link')).toHaveLength(4);
    expect(doc.querySelector('[data-fl-nav] [aria-current="page"]')?.textContent).toBe('A');
    expect(doc.querySelector('[data-part="progress"] .fl-sys-progress-fill')).not.toBeNull();
    expect(doc.querySelectorAll('[data-mock-focus] i')).toHaveLength(4);
    expect(doc.querySelector('[data-mock-view]')?.textContent).toBe('Vela · New view');
    expect(mockDocument()).toContain('<html lang="en" data-fl-motion-ready>');
  });

  it('plays the draft\'s system CSS, a hover also matching a demo\'s, and nothing more', () => {
    const m = model({ navHover: 'opacity', listHover: 'dim' });
    const css = motionSystemCss(m);
    expect(systemCss(m)).toBe(demoCss(css));
    expect(demoCss(css)).not.toMatch(/:hover(?!, \[)/);
    expect(css, 'the site keeps them for a device that hovers').toContain('@media (hover: hover) {');
    expect(demoCss(css), 'the stage plays them on any').not.toContain('(hover: hover)');
    expect(demoCss(css).replaceAll(`:is(:hover, [${DEMO_HOVER}])`, ':hover').replaceAll('@media all', '@media (hover: hover)')).toBe(css);
    expect(systemCss(model())).toBe('');
  });

  it('draws with the five colours the system draws with, and crossfades views as the site does on Auto', () => {
    const m = model({}, { tint: 'white/50' });
    expect(paletteCss(m)).toBe(':root {\n  --m-ink: var(--fl-ink-strong);\n  --m-paper: var(--fl-white);\n  --m-surface: var(--fl-ink-surface);\n  --m-tint: color-mix(in srgb, var(--fl-white) 50%, transparent);\n  --m-rule: color-mix(in srgb, var(--fl-ink-muted) 25%, transparent);\n}');
    expect([pageCss(model({}, {}, true)), pageCss(model()), pageCss(model({ viewTransition: 'slide' }, {}, true))]).toEqual([PAGE_TRANSITION, '', '']);
    const heredoc = /PAGE_TRANSITION = <<<'CSS'\n([\s\S]*?)\n {8}CSS;/.exec(PHP)?.[1] ?? '';
    expect(heredoc.split('\n').map((l) => l.replace(/^ {8}/, '')).join('\n'), 'PHP BrandCss::PAGE_TRANSITION').toBe(PAGE_TRANSITION);
  });
});
