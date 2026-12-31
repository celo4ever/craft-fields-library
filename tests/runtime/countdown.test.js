// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { $$, mount, reset } from './fixtures.js';

// A countdown (HOOKS.md §16, docs/specs/COUNTDOWN.md) counts down to its end every second and marks itself ended at zero;
// its pause control stops and resumes it.

const NOW = Date.parse('2026-11-26T10:00:00.250Z');

/**
 * @pre none.
 * @post Mounts a countdown ending at end, with its four units (seconds left out when seconds is false), its pause control
 *       hidden as the template renders it, and data-fl-ended when ended.
 * @param {string} end
 * @param {{ seconds?: boolean, ended?: boolean }} [options]
 * @returns {void}
 */
function mountCountdown(end, { seconds = true, ended = false } = {}) {
  const units = ['days', 'hours', 'minutes', ...(seconds ? ['seconds'] : [])]
    .map((unit) => `<div><span data-fl-countdown-unit="${unit}">?</span><span>${unit}</span></div>`)
    .join('');
  mount(`<div data-fl-countdown data-fl-countdown-end="${end}"${ended ? ' data-fl-ended' : ''}><div role="timer">${units}</div><button type="button" data-fl-countdown-control aria-pressed="false" hidden>Pause countdown</button></div>`);
}

/**
 * @pre a countdown is mounted.
 * @post Returns its units' numbers, by unit.
 * @returns {Record<string, string | null>}
 */
function shown() {
  return Object.fromEntries($$('[data-fl-countdown-unit]').map((unit) => [unit.getAttribute('data-fl-countdown-unit'), unit.textContent]));
}

/**
 * @pre a countdown is mounted.
 * @post Returns its pause control.
 * @returns {HTMLElement}
 */
function control() {
  return /** @type {HTMLElement} */ ($$('[data-fl-countdown-control]')[0]);
}

beforeEach(() => {
  vi.useFakeTimers();
  vi.setSystemTime(NOW);
});

afterEach(() => {
  reset();
  vi.useRealTimers();
});

describe('a countdown counts down to its end (HOOKS.md §16)', () => {
  it('writes the time left at once, the days as they are and the rest padded, and again each time it drops a whole second', () => {
    mountCountdown('2026-11-29T17:05:09Z');
    init();

    // 3 d 07:05:08.750 left: the seconds turn to 07 just past 750 ms, whatever the clock's own second.
    expect(shown()).toEqual({ days: '3', hours: '07', minutes: '05', seconds: '08' });
    vi.advanceTimersByTime(750);
    expect(shown().seconds).toBe('08');
    vi.advanceTimersByTime(1);
    expect(shown().seconds).toBe('07');
    vi.advanceTimersByTime(1000);
    expect(shown().seconds).toBe('06');
  });

  it('shows its pause control, which the template renders hidden for a page without the runtime', () => {
    mountCountdown('2026-11-29T17:05:09Z');
    init();

    expect(control().hidden).toBe(false);
  });

  it('marks itself ended at zero, hides its pause control and stops', () => {
    mountCountdown('2026-11-26T10:00:02Z');
    init();
    const block = /** @type {HTMLElement} */ ($$('[data-fl-countdown]')[0]);

    expect(block.hasAttribute('data-fl-ended')).toBe(false);
    vi.advanceTimersByTime(2000);
    expect(shown()).toEqual({ days: '0', hours: '00', minutes: '00', seconds: '00' });
    expect(block.hasAttribute('data-fl-ended')).toBe(true);
    expect(control().hidden).toBe(true);
    expect(vi.getTimerCount()).toBe(0);
  });

  it('stands still while its pause control is pressed, and catches up at once when it is released', () => {
    mountCountdown('2026-11-29T17:05:09Z');
    init();

    control().click();
    expect(control().getAttribute('aria-pressed')).toBe('true');
    expect(control().hasAttribute('data-fl-paused')).toBe(true);
    vi.advanceTimersByTime(5000);
    expect(shown().seconds).toBe('08');
    control().click();
    expect(control().getAttribute('aria-pressed')).toBe('false');
    expect(control().hasAttribute('data-fl-paused')).toBe(false);
    expect(shown().seconds).toBe('03');
  });

  it('updates the units that show when a preset hides the seconds, and runs once however often init runs', () => {
    mountCountdown('2026-11-29T17:05:09Z', { seconds: false });
    init();
    init();

    expect(shown()).toEqual({ days: '3', hours: '07', minutes: '05' });
    expect(vi.getTimerCount()).toBe(1);
  });

  it('leaves its control hidden on a block already ended when it rendered, and a block without a readable end alone', () => {
    mountCountdown('2020-01-01T00:00:00Z', { ended: true });
    init();
    expect(control().hidden).toBe(true);
    expect(shown().days).toBe('0');
    reset();

    mountCountdown('not a time');
    init();
    expect(shown().days).toBe('?');
    expect(vi.getTimerCount()).toBe(0);
  });
});

describe('a countdown taken off the page (launch bug R6)', () => {
  it('stops its timer at its next tick and is no longer tracked', () => {
    mountCountdown('2026-11-29T17:05:09Z');
    init();
    expect(vi.getTimerCount()).toBe(1);
    const block = /** @type {HTMLElement} */ ($$('[data-fl-countdown]')[0]);
    block.remove();

    vi.advanceTimersByTime(1000);

    expect(vi.getTimerCount()).toBe(0);
  });
});

describe('a countdown whose preset hides the days (launch decision 12)', () => {
  it('counts every hour left in its hours, at the widths the days unit does not render', () => {
    mountCountdown('2026-11-29T17:05:09Z');
    const days = /** @type {HTMLElement} */ ($$('[data-fl-countdown-unit="days"]')[0]);
    days.checkVisibility = () => false;
    init();

    // 3 d 07:05:08.750 left: 79 hours with no days to hold them.
    expect(shown()).toEqual({ days: '3', hours: '79', minutes: '05', seconds: '08' });
  });

  it('counts every hour left when the preset leaves the days unit out', () => {
    mount(`<div data-fl-countdown data-fl-countdown-end="2026-11-29T17:05:09Z"><div role="timer"><span data-fl-countdown-unit="hours">?</span><span data-fl-countdown-unit="minutes">?</span></div></div>`);
    init();

    expect(shown()).toEqual({ hours: '79', minutes: '05' });
  });
});
