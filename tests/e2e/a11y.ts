import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

// The accessibility audit (docs/specs/A11Y.md): axe-core over the WCAG 2.2 A and AA rules. A finding passes only when
// a11y-known.json accepts it with its cause, as a bench fixture's `known` does.
export const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

interface Known {
  readonly rule: string;
  readonly target: string;
  readonly label?: string;
  readonly cause: string;
}

export interface Finding {
  readonly label: string;
  readonly rule: string;
  readonly impact: string | null;
  readonly target: string;
  readonly html: string;
  readonly summary: string;
  readonly help: string;
  readonly helpUrl: string;
}

const here = dirname(fileURLToPath(import.meta.url));
const KNOWN: ReadonlyArray<Known> = JSON.parse(readFileSync(resolve(here, 'a11y-known.json'), 'utf8')).known;

/**
 * @pre finding is one element of an audit.
 * @post Returns true when a11y-known.json accepts it: the same rule and target, and the same label or a label it starts.
 */
function accepted(finding: Finding): boolean {
  return KNOWN.some((k) => k.rule === finding.rule && k.target === finding.target && (k.label === undefined || finding.label.startsWith(k.label)));
}

/** The part of a page an audit measures: selectors of the elements to include and to leave out. */
export interface Scope {
  readonly include?: ReadonlyArray<string>;
  readonly exclude?: ReadonlyArray<string>;
}

/**
 * @pre page shows what to audit, settled; label names it uniquely ('site/area/375/menu', 'preset/hero/split').
 * @post Returns the findings of TAGS on the page, or on the part scope names (default: all of it), one per element,
 *       that a11y-known.json does not accept; every finding, the accepted ones included, is written to
 *       a11y/<label>.json in the run's output folder.
 */
export async function audit(page: Page, label: string, scope: Scope = {}): Promise<Finding[]> {
  let builder = new AxeBuilder({ page }).withTags(TAGS);
  for (const selector of scope.include ?? []) {
    builder = builder.include(selector);
  }
  for (const selector of scope.exclude ?? []) {
    builder = builder.exclude(selector);
  }
  const results = await builder.analyze();
  const findings: Finding[] = results.violations.flatMap((v) => v.nodes.map((n) => ({
    label,
    rule: v.id,
    impact: n.impact ?? null,
    target: n.target.map(String).join(' '),
    html: n.html,
    summary: n.failureSummary ?? '',
    help: v.help,
    helpUrl: v.helpUrl,
  })));
  const file = resolve(test.info().project.outputDir, 'a11y', `${label.replaceAll('/', '__')}.json`);
  mkdirSync(dirname(file), { recursive: true });
  writeFileSync(file, JSON.stringify(findings, null, 2) + '\n');

  return findings.filter((f) => !accepted(f));
}

/**
 * @pre findings come from audit().
 * @post Returns them as the lines a failing test prints: rule, impact, element and axe's help, one per line.
 */
export function report(findings: ReadonlyArray<Finding>): string {
  return findings.map((f) => `${f.label} · ${f.rule} (${f.impact ?? 'n/a'}) at ${f.target}: ${f.help} ${f.helpUrl}\n    ${f.html}\n    ${f.summary.replaceAll('\n', ' ')}`).join('\n');
}

/**
 * The Brand page's contrast check takes at most this long a preset: twice the 512 ms each of 122 presets took on the
 * fixture site just rebuilt, its transforms not yet made (Chromium, 2026-12-11; 438 ms once made).
 */
const CONTRAST_PER_PRESET_MS = 1_000;

/**
 * @pre page shows the Brand page with its contrast card, its check not running.
 * @post The check has run over every preset it checks and stopped without an error, waited for in proportion to their
 *       number (never under 90 s), and the test's timeout has grown by that wait; a check that stopped early fails
 *       with the card's own reason (the preview did not load or could not be read, axe-core did not load).
 */
export async function checkContrast(page: Page): Promise<void> {
  const button = page.locator('[data-action="check-contrast"]');
  await button.click();
  await expect(button).toContainText('Checking');
  const total = Number(/of (\d+)/.exec((await button.textContent()) ?? '')?.[1] ?? 0);
  const wait = Math.max(90_000, total * CONTRAST_PER_PRESET_MS);
  test.info().setTimeout(test.info().timeout + wait);
  await expect(button).not.toContainText('Checking', { timeout: wait });
  expect(await page.locator('.fl-brand-cc__error').allTextContents()).toEqual([]);
}
