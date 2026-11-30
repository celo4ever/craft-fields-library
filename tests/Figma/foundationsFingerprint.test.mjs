// The fingerprint the figma-prepare skill's exportFoundations puts on an export, in Figma (its snippets.js), and the
// one figma/foundations recomputes in PHP (src/brand/FoundationsFingerprint.php): both give a frozen export the value
// tests/Brand/FoundationsFingerprintTest.php pins (FL_FP_EDITOR), so a file Claude Code wrote by hand is checked
// against what Figma gave.
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const snippets = readFileSync(join(here, '../../docs/figma/claude-skills/figma-prepare/references/snippets.js'), 'utf8');
const source = snippets.match(/const foundationsFingerprint = [\s\S]*?\n};\n/);
const foundationsFingerprint = new Function(`${source[0]}\nreturn foundationsFingerprint;`)();
const exported = JSON.parse(readFileSync(join(here, '../fixtures/figma/foundations-editor-style-guide.json'), 'utf8'));

describe('the foundations fingerprint in Figma (snippets.js)', () => {
  it('gives the frozen export the value PHP gives it', () => {
    expect(foundationsFingerprint(exported)).toBe('d452a850');
  });

  it('reads only the content, and treats an empty object as an empty list, as PHP decodes both', () => {
    const { collections, variables, textStyles, paintStyles } = exported;
    expect(foundationsFingerprint({ paintStyles, textStyles, variables, collections, schema: 'x', fingerprint: 'y' })).toBe('d452a850');
    expect(foundationsFingerprint({ collections: {} })).toBe(foundationsFingerprint({ collections: [] }));
  });
});
