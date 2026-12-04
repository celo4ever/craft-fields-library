import { expect, test } from '@playwright/test';

// A time a spec holds the editor to. Daily it is an assertion; in the release suite (FL_E2E_TIMINGS=report, set by
// scripts/release-suite.sh) it is recorded and reported, never failed: a time on a machine the other DDEV projects
// load says nothing about the release, as with the performance budgets.

/**
 * @pre ms is a time the spec measured; limit is the time it is held under; what names the measurement.
 * @post Daily: fails the test when ms is not under limit. With FL_E2E_TIMINGS=report: adds a `timing` annotation,
 *       `{"what", "ms", "limit"}` as JSON, to the running test and never fails it.
 */
export function expectTiming(ms: number, limit: number, what: string): void {
  if (process.env.FL_E2E_TIMINGS === 'report') {
    test.info().annotations.push({ type: 'timing', description: JSON.stringify({ what, ms, limit }) });
    return;
  }
  expect(ms, what).toBeLessThan(limit);
}
