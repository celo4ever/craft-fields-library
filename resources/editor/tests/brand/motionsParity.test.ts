/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { parseKeyframes } from '../../src/brand/motions';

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
