// @vitest-environment happy-dom
/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { DEMO_HOVER, FALLBACK_LINKS, PAGE_TRANSITION, actionsHtml, demoCss, headlineHtml, indicatorHtml, linksHtml, mockBody, mockDocument, pageCss, paletteCss, sampleTexts, systemCss } from '../../src/brand/motionMock';
import { motionSystemCss } from '../../src/brand/motionSystem';
import { AUTO, CHOICES, COLOURS, RHYTHMS, VALUES } from '../../src/brand/motionValues';
import { CHOICE_GROUPS, CURVE_PRESETS, MOTION_PERSONALITIES, RHYTHM_VALUES, SHARED_VALUES, VALUE_LABELS, ZONE_NAMES, activePersonality, alsoUsedBy, blockValues, formula, homeValues, optionBlock, pickOptions, pickSwatch, readout, rhythmEdited, sameCurve, valueLabel } from '../../src/brand/motionTab';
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
  it('lists the nine choices, the prototype\'s eight in its order and the Button hover after the links\', each option of each with its label', () => {
    expect(CHOICE_GROUPS.map((g) => g.key)).toEqual(Object.keys(CHOICES));
    for (const group of CHOICE_GROUPS) {
      expect(Object.keys(group.options)).toEqual([...CHOICES[group.key]]);
    }
    expect(CHOICE_GROUPS.map((g) => g.label)).toEqual([
      'Rhythm and base curve', 'Navigation and link hover', 'Button hover', 'Headline entrance', 'Scroll indicator', 'Scroll speed', 'List interaction', 'Reveal on scroll', 'Transition between views',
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

  it('labels every value, each with its unit', () => {
    expect(new Set(Object.keys(VALUE_LABELS))).toEqual(new Set(Object.keys(VALUES)));
    expect(RHYTHM_VALUES).toEqual(Object.keys(RHYTHMS.soft));
    expect([valueLabel('enterMs'), valueLabel('charOffset'), valueLabel('scrubFrom'), valueLabel('dimOpacity'), valueLabel('ease')]).toEqual(['Entrance (ms)', 'Letter rise (em)', 'Starts at (vh)', 'Dimming', 'Curve']);
  });

  it('sums the choices in force in the bottom strip, the view transition\'s Auto as the page transition gives it', () => {
    expect(formula(model())).toBe(`Rhythm: Your timing · Links: As today · Buttons: As today · Headline: As today · Indicator: As today · Scroll: As today · Lists: As today · Reveal: As today · Views: Instant · Entrance ${model().timing.slow}ms`);
    expect(formula(model({ rhythm: 'soft', navHover: 'dot', buttonHover: 'fill' }, { enterMs: 700 }, true))).toBe('Rhythm: Custom · Links: Active dot · Buttons: Fill · Headline: As today · Indicator: As today · Scroll: As today · Lists: As today · Reveal: As today · Views: Crossfade · Entrance 700ms');
  });
});

describe('the values in each block', () => {
  it('shows under each option the values its rules draw with, the shared timing under the Rhythm alone', () => {
    expect(optionBlock('rhythm', AUTO)).toEqual(['ease', 'navMs', 'enterMs']);
    expect(optionBlock('navHover', AUTO), 'Auto draws nothing of its own').toEqual([]);
    expect(optionBlock('navHover', 'underline')).toEqual(['lineThickness', 'lineOffset']);
    expect(optionBlock('navHover', 'centerline')).toEqual(['centerLineThickness', 'lineOffset']);
    expect(optionBlock('navHover', 'opacity')).toEqual(['dimOpacity']);
    expect(optionBlock('navHover', 'dot')).toEqual(['dotSize', 'dotOffset', 'tint']);
    expect(optionBlock('navHover', 'invert')).toEqual(['blockPadding', 'invertMs', 'ink', 'paper']);
    expect(optionBlock('buttonHover', 'lift')).toEqual(['liftPx']);
    expect(optionBlock('buttonHover', 'fill')).toEqual(['ink', 'paper']);
    expect(optionBlock('buttonHover', 'invert')).toEqual(['invertMs', 'ink', 'paper']);
    expect(optionBlock('buttonHover', 'arrow')).toEqual(['arrowPx']);
    expect(optionBlock('scrollIndicator', 'rail')).toEqual(['railWidth', 'railHeight', 'railInset', 'railRadius', 'railScrollbar', 'indicatorLayer', 'ink', 'rule']);
    expect(optionBlock('scrollPace', AUTO), 'the link glide works on Auto too').toEqual(['linkGlide']);
    for (const key of Object.keys(CHOICES) as Array<keyof typeof CHOICES>) {
      for (const option of [AUTO, ...CHOICES[key]].filter(() => key !== 'rhythm')) {
        expect(optionBlock(key, option).filter((v) => SHARED_VALUES.includes(v)), `${key} ${option}`).toEqual([]);
      }
    }
  });

  it('reaches every value from some block, so none is left without a field', () => {
    const reached = new Set((Object.keys(CHOICES) as Array<keyof typeof CHOICES>).flatMap((key) => homeValues(key)));
    expect([...Object.keys(VALUES)].filter((v) => !reached.has(v as keyof typeof VALUES))).toEqual([]);
  });

  it('follows the choice in force, and names the other chosen groups a shared value changes too', () => {
    const m = model({ navHover: 'invert', buttonHover: 'fill' });
    expect(blockValues(m, 'navHover')).toEqual(['blockPadding', 'invertMs', 'ink', 'paper']);
    expect(alsoUsedBy(m, 'navHover', 'ink')).toEqual(['Button hover']);
    expect(alsoUsedBy(m, 'buttonHover', 'paper')).toEqual(['Navigation and link hover']);
    expect(alsoUsedBy(m, 'navHover', 'blockPadding')).toEqual([]);
    expect(alsoUsedBy(model({ navHover: 'invert' }), 'navHover', 'ink'), 'a group on Auto shares nothing').toEqual([]);
  });

  it('offers four named curves, one checked when the value is it whatever its spaces', () => {
    expect(CURVE_PRESETS.map((p) => p.label)).toEqual(['Ease out', 'Ease in-out', 'Expressive', 'Overshoot']);
    expect(sameCurve('cubic-bezier(0.22,1,0.36,1)', CURVE_PRESETS[0]!.curve)).toBe(true);
    expect(sameCurve('cubic-bezier(0.22, 1, 0.36, 0.9)', CURVE_PRESETS[0]!.curve)).toBe(false);
    expect(sameCurve(250, CURVE_PRESETS[0]!.curve)).toBe(false);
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
    const actions = new DOMParser().parseFromString(`<body>${actionsHtml(true, false)}</body>`, 'text/html');
    expect(actions.querySelector('.fl-role-link.fx-text-swap > [data-fl-fx-layer="in"][aria-hidden="true"]')?.textContent).toBe('See the work');
    expect(actions.querySelector('.fl-role-button')?.matches(':not(.fx-text-swap)')).toBe(true);
    expect(linksHtml(['A<'], 0, true)).toBe('<a class="m-link fl-role-nav-link fx-text-swap" href="#" data-mock-link aria-current="page"><span data-fl-fx-layer="out">A&lt;</span><span data-fl-fx-layer="in" aria-hidden="true">A&lt;</span></a>');
  });

  it('writes the indicator as the site\'s header appends it, and none for none and Auto', () => {
    expect(indicatorHtml('bar')).toBe('<div class="fl-sys-progress" data-fl-scroll-progress aria-hidden="true"><span class="fl-sys-progress-fill"></span></div>');
    expect(indicatorHtml('percent')).toBe('<div class="fl-sys-progress" data-fl-scroll-progress aria-hidden="true"><span class="fl-sys-progress-text">0%</span></div>');
    expect([indicatorHtml('none'), indicatorHtml('auto')]).toEqual(['', '']);
  });

  it('marks its nodes with the roles and hooks the site\'s would: the first block\'s headline and picture without a hook', () => {
    const doc = new DOMParser().parseFromString(`<body>${mockBody({ name: 'Vela', host: 'v', links: ['A', 'B', 'C', 'D'], headline: 'Move' }, 'chars', false, 'rail', false)}</body>`, 'text/html');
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
    expect(doc.querySelectorAll('[data-part="actions"] > .fl-role-button svg'), 'a button with its icon').toHaveLength(1);
    expect(doc.querySelectorAll('[data-part="actions"] > .fl-role-link:not(.fx-text-swap)')).toHaveLength(1);
    expect(doc.querySelector('[data-part="progress"] .fl-sys-progress-fill')).not.toBeNull();
    expect(doc.querySelectorAll('[data-mock-focus] i')).toHaveLength(4);
    expect(doc.querySelector('[data-mock-view]')?.textContent).toBe('Vela · New view');
    expect(doc.querySelector('[data-mock-dark].fl-ground-dark .fl-role-button')).not.toBeNull();
    expect(doc.querySelector('[data-mock-dark].fl-ground-dark .fl-role-link')).not.toBeNull();
    expect(mockDocument()).toContain('<html lang="en" data-fl-motion-ready>');
    expect(mockDocument()).toContain('.fl-ground-dark {');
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

  it('draws the side rail as the site does at a desktop\'s width, since the stage is narrower than 48rem', () => {
    const css = motionSystemCss(model({ scrollIndicator: 'rail', navHover: 'opacity' }, { railScrollbar: 1 }));
    expect(css, 'the site hides the rail on a phone').toContain('@media (width < 48rem) { .fl-sys-progress { display: none; } }');
    expect(css).toContain('@media (width >= 48rem) {');
    const demo = demoCss(css);
    expect(demo).toContain('@media not all { .fl-sys-progress { display: none; } }');
    expect(demo).not.toMatch(/48rem/);
    expect(demo.replaceAll('@media not all', '@media (width < 48rem)').replaceAll(`:is(:hover, [${DEMO_HOVER}])`, ':hover').replace('@media all {\n  :root:has(.fl-sys-progress)', '@media (width >= 48rem) {\n  :root:has(.fl-sys-progress)').replaceAll('@media all', '@media (hover: hover)'), 'nothing else changes').toBe(css);
  });

  it('defines five curated personalities using valid choices and never hiding the native scrollbar', () => {
    expect(MOTION_PERSONALITIES.map((p) => p.id)).toEqual(['auto', 'editorial', 'minimal', 'lively', 'crisp']);
    for (const p of MOTION_PERSONALITIES) {
      for (const [choice, option] of Object.entries(p.choices)) {
        expect([AUTO, ...CHOICES[choice as keyof typeof CHOICES]]).toContain(option);
      }
      const m = model(p.choices);
      expect(activePersonality(m)).toBe(p.id);
      expect(motionSystemCss(m)).not.toContain('scrollbar-width: none');
    }
    expect(activePersonality(model({ rhythm: 'quiet', navHover: 'dot' }))).toBe('custom');
    expect(activePersonality(model(MOTION_PERSONALITIES[1]!.choices, { navMs: 250 }))).toBe('custom');
  });

  it('draws with the five colours the system draws with, and crossfades views as the site does on Auto', () => {
    const m = model({}, { tint: 'white/50' });
    expect(paletteCss(m)).toBe(':root {\n  --m-ink: var(--fl-ink-strong);\n  --m-paper: var(--fl-white);\n  --m-surface: var(--fl-ink-surface);\n  --m-tint: color-mix(in srgb, var(--fl-white) 50%, transparent);\n  --m-rule: color-mix(in srgb, var(--fl-ink-muted) 25%, transparent);\n}');
    expect([pageCss(model({}, {}, true)), pageCss(model()), pageCss(model({ viewTransition: 'slide' }, {}, true))]).toEqual([PAGE_TRANSITION, '', '']);
    const heredoc = /PAGE_TRANSITION = <<<'CSS'\n([\s\S]*?)\n {8}CSS;/.exec(PHP)?.[1] ?? '';
    expect(heredoc.split('\n').map((l) => l.replace(/^ {8}/, '')).join('\n'), 'PHP BrandCss::PAGE_TRANSITION').toBe(PAGE_TRANSITION);
  });
});
