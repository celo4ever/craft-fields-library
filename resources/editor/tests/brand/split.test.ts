// @vitest-environment happy-dom
/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { splitHeadline, type SplitMode } from '../../src/brand/split';

// The Motion tab's mock splits a headline as PHP render\HeadlineSplit::split() does for the site
// (tests/Render/MotionRolesTest.php writes the shared file).
interface Case { html: string; mode: SplitMode; split: string }
const shared = JSON.parse(readFileSync(resolve(__dirname, '../../../../tests/fixtures/brand/headline-split.json'), 'utf8')) as { cases: Case[] };

describe('splitHeadline', () => {
  it('writes every shared case as the server does', () => {
    expect(shared.cases.length).toBeGreaterThan(0);
    for (const c of shared.cases) {
      expect(splitHeadline(c.html, c.mode), `${c.mode} ${c.html}`).toBe(c.split);
    }
  });
});
