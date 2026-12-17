/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { motionsCss, motionTiming, parseKeyframes, validEasing } from '../../src/brand/motions';
import type { BrandModel, BrandTiming } from '../../src/brand/types';

// The editor's keyframe parser answers the cases PHP brand\BrandMotions::parse() answers
// (tests/Brand/BrandMotionsTest.php reads the same file).
const shared = JSON.parse(readFileSync(resolve(__dirname, '../../../../tests/fixtures/brand/motion-keyframes.json'), 'utf8')) as { cases: Array<{ css: string; valid: boolean }> };

describe('parseKeyframes', () => {
  it.each(shared.cases)('takes «$css»: $valid', ({ css, valid }) => {
    expect(parseKeyframes(css) !== null).toBe(valid);
  });

  it('refuses keyframes longer than the server keeps', () => {
    expect(parseKeyframes(`from { opacity: 0 } ${'50% { opacity: .5 } '.repeat(500)}to { opacity: 1 }`)).toBeNull();
  });
});

describe('a motion that follows the Brand\'s timing', () => {
  const rise = { slug: 'rise', name: 'Rise', keyframes: [{ at: ['from'], declarations: [['opacity', '0']] as Array<[string, string]> }], duration: 'slow' as const, easing: 'brand-out', iterations: '1' };
  const timing: BrandTiming = { fast: 120, base: 200, slow: 450, page: 300, easeOut: 'cubic-bezier(0.2, 0, 0, 1)', easeInOut: 'ease-in-out', stagger: 60, staggerSpan: 400 };

  it('writes the token\'s variable, as PHP BrandMotions::css() does (BrandMotionsTest)', () => {
    expect(motionsCss({ motions: [rise] } as unknown as BrandModel)).toContain('animation: fl-motion-rise var(--fl-motion-duration, var(--fl-duration-slow)) var(--fl-motion-ease, var(--fl-ease-out)) calc(var(--fl-motion-delay, 0ms) + min(var(--fl-motion-index, 0) * var(--fl-motion-step, 0ms), var(--fl-stagger-span, 400ms)))');
  });

  it('plays at the Brand\'s value, a number and a curve of its own as they are', () => {
    expect(motionTiming(rise, timing)).toEqual({ duration: 450, easing: 'cubic-bezier(0.2, 0, 0, 1)' });
    expect(motionTiming({ ...rise, duration: 900, easing: 'brand-in-out' }, timing)).toEqual({ duration: 900, easing: 'ease-in-out' });
    expect(motionTiming({ ...rise, duration: 'fast', easing: 'linear' }, timing)).toEqual({ duration: 120, easing: 'linear' });
  });

  it('takes the Brand\'s curve names as an easing, and no other name', () => {
    expect([validEasing('brand-out'), validEasing('brand-in-out'), validEasing('brand-up')]).toEqual([true, true, false]);
  });
});
