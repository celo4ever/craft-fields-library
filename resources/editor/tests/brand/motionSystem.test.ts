/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { motionColourUses, motionSystemCss } from '../../src/brand/motionSystem';
import { CHOICES, motionBase, motionChoices, motionValues, motionValueValid, RHYTHMS, FIXED, viewTransitionInForce } from '../../src/brand/motionValues';
import type { BrandModel } from '../../src/brand/types';

// The Motion tab writes the motion system's CSS as PHP brand\BrandMotionSystem::css() does, for every option
// (tests/Brand/MotionSystemTest.php writes the shared file).
interface Case { name: string; motionSystem: Record<string, string>; motionValues: Record<string, number | string>; css: string }
const shared = JSON.parse(readFileSync(resolve(__dirname, '../../../../tests/fixtures/brand/motion-system-css.json'), 'utf8')) as { cases: Case[] };
const fixtures = JSON.parse(readFileSync(resolve(__dirname, 'fixtures/brand-v2.json'), 'utf8')) as Record<string, { model: BrandModel }>;

/** The default Brand, with these choices and values. */
function model(motionSystem: Record<string, string> = {}, values: Record<string, number | string> = {}): BrandModel {
  const m = structuredClone(fixtures.default!.model);
  return { ...m, motionSystem: { ...m.motionSystem, ...motionSystem }, motionValues: values };
}

describe('motionSystemCss', () => {
  it('covers every option of every choice', () => {
    for (const [key, options] of Object.entries(CHOICES)) {
      for (const option of options) {
        expect(shared.cases.some((c) => c.name === `${key} ${option}`)).toBe(true);
      }
    }
  });

  it.each(shared.cases)('writes «$name» as the site does', ({ motionSystem, motionValues: values, css }) => {
    expect(motionSystemCss(model(motionSystem, values))).toBe(css);
  });
});

describe('the values', () => {
  it('reads the server\'s empty map, sent as [], as no value set', () => {
    const m = { ...model(), motionValues: [] as unknown as BrandModel['motionValues'] };
    expect(motionValues(m)).toEqual(motionBase(m));
  });

  it('gives each rhythm its row and auto the site\'s timing', () => {
    expect(motionValues(model({ rhythm: 'crisp' }))).toMatchObject({ ...RHYTHMS.crisp, ...FIXED });
    expect(motionValues(model())).toMatchObject({ navMs: 120, enterMs: 450, leaveMs: 225, frameMs: 900, charDelayMs: 24, wordDelayMs: 58, charOffset: 0.4 });
  });

  it('lays a valid set value over the rhythm\'s and ignores another', () => {
    expect(motionValues(model({ rhythm: 'quiet' }, { navMs: 500, enterMs: 600.5, dimOpacity: 2 }))).toMatchObject({ navMs: 500, enterMs: 420, dimOpacity: 0.42 });
  });

  it('checks a value\'s shape as the server does', () => {
    expect([motionValueValid('navMs', 0), motionValueValid('navMs', 1.5), motionValueValid('charOffset', 0.33), motionValueValid('charOffset', 0.333)]).toEqual([true, false, true, false]);
    expect([motionValueValid('blockPadding', '3px 6px'), motionValueValid('blockPadding', '3px'), motionValueValid('ink', 'ink-strong/40'), motionValueValid('ink', 'Ink')]).toEqual([true, false, true, false]);
  });

  it('reads an unknown option as auto, and auto\'s view transition from the page transition switch', () => {
    expect(motionChoices(model({ navHover: 'wobble' })).navHover).toBe('auto');
    expect([viewTransitionInForce(model()), viewTransitionInForce({ ...model(), pageTransition: true }), viewTransitionInForce(model({ viewTransition: 'curtain' }))]).toEqual(['instant', 'fade', 'curtain']);
  });
});

describe('motionColourUses', () => {
  it('names each colour a chosen option draws with, and the choices that do, from their rules', () => {
    expect(motionColourUses(model({}, {}))).toEqual({});
    expect(motionColourUses(model({ navHover: 'underline', listHover: 'dim' }, {}))).toEqual({});
    expect(motionColourUses(model({ navHover: 'invert', scrollIndicator: 'rail' }, {}))).toEqual({ ink: ['navHover', 'scrollIndicator'], paper: ['navHover'], rule: ['scrollIndicator'] });
    expect(motionColourUses(model({ navHover: 'dot', scrollIndicator: 'percent', listHover: 'tint' }, {}))).toEqual({
      ink: ['scrollIndicator'], paper: ['scrollIndicator'], surface: ['listHover'], tint: ['navHover'], rule: ['scrollIndicator'],
    });
  });
});
