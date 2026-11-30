import { existsSync, readFileSync, readdirSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

// Rules of the editor's code as a whole. The pure modules (models, rules, compilers) never pull a Vue
// component in: they run in node tests and in every page bundle, and a barrel that re-exports SFCs would
// drag them along.

const SRC = resolve(dirname(fileURLToPath(import.meta.url)), '../src');

const PURE = ['panels/model.ts', 'panels/commands.ts', 'store/editState.ts', 'tree/model.ts', 'core/compile.ts', 'core/styleRefs.ts', 'commands/factories.ts', 'line/board.ts', 'line/review.ts', 'line/clipboard.ts'];

/**
 * @pre file is a TypeScript module under src.
 * @post Returns the files its static relative imports resolve to (`.ts`, or a folder's `index.ts`), types included.
 */
function importsOf(file: string): string[] {
  const text = readFileSync(file, 'utf8');
  const found: string[] = [];
  for (const match of text.matchAll(/(?:import|export)\s[^'"]*?from\s+'(\.[^']+)'/g)) {
    const target = resolve(dirname(file), match[1]!);
    const candidates = target.endsWith('.vue') ? [target] : [`${target}.ts`, resolve(target, 'index.ts')];
    found.push(candidates.find((candidate) => existsSync(candidate)) ?? target);
  }
  return found;
}

/**
 * @pre file is a module under src.
 * @post Returns every file it reaches through static relative imports, itself included.
 */
function reach(file: string): Set<string> {
  const seen = new Set<string>();
  const queue = [file];
  while (queue.length > 0) {
    const next = queue.pop()!;
    if (seen.has(next)) {
      continue;
    }
    seen.add(next);
    if (next.endsWith('.ts')) {
      queue.push(...importsOf(next));
    }
  }
  return seen;
}

describe('pure modules', () => {
  it.each(PURE)('%s imports no Vue component, directly or through a barrel', (path) => {
    const vue = [...reach(resolve(SRC, path))].filter((file) => file.endsWith('.vue')).map((file) => file.slice(SRC.length + 1));
    expect(vue).toEqual([]);
  });
});

/**
 * @pre dir is a folder under src.
 * @post Returns every file under dir whose name ends with one of extensions, recursively.
 */
function filesIn(dir: string, extensions: ReadonlyArray<string>): string[] {
  return readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const path = join(dir, entry.name);
    return entry.isDirectory() ? filesIn(path, extensions) : extensions.some((ext) => entry.name.endsWith(ext)) ? [path] : [];
  });
}

describe('editor styles', () => {
  // Colours live in the editor tokens (shell/theme.css), so every page and component shares one palette.
  const COLOUR = /#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?)\(/i;

  it('use the --fl-ed-* tokens instead of colour literals outside the theme', () => {
    const offenders = filesIn(SRC, ['.vue', '.css'])
      .filter((file) => !file.endsWith('shell/theme.css'))
      .flatMap((file) => {
        const text = readFileSync(file, 'utf8');
        const styles = file.endsWith('.css') ? [text] : [...text.matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)].map((match) => match[1] ?? '');
        return styles.flatMap((css) => css.split('\n').filter((line) => COLOUR.test(line)).map((line) => `${file.slice(SRC.length + 1)}: ${line.trim()}`));
      });
    expect(offenders).toEqual([]);
  });
});
