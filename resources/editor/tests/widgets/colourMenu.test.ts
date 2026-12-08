import { describe, expect, it } from 'vitest';
import { colourOptions } from '../../src/widgets/colourMenu';
import type { WidgetOption } from '../../src/widgets/types';

/**
 * The colour list (2026-11-27): a colour group's options as the SelectMenu lists them, in four groups, the colours
 * that follow the background first, each Brand scale as one strip, the single colours, then the fixed ones; a colour
 * whose Brand variable the Brand does not write is left out unless it is the value shown.
 */

/**
 * @pre none.
 * @post Returns an option of value painted with swatch and named label, the rest empty.
 */
function option(value: string, swatch: string | null, label = value): WidgetOption {
  return { value, class: '', label, icon: null, swatch, px: null, provenance: null, preview: null, var: null, group: null, breakpoint: null };
}

// A colour group in registry order, as fields-library-web's Brand gives it: the secondary accent is off, so it writes no
// variable.
const OPTIONS: WidgetOption[] = [
  option('white', '#ffffff'),
  option('primary-50', 'var(--fl-primary-50)', 'primary / 50'),
  option('primary-600', 'var(--fl-primary-600)', 'primary / 600'),
  option('secondary-500', 'var(--fl-secondary-500)'),
  option('neutral-900', 'var(--fl-neutral-900)', 'neutral / 900'),
  option('success-500', 'var(--fl-success-500)'),
  option('ink-strong', 'var(--fl-ground-page-ink-strong)', 'Text strong'),
  option('ink-accent', 'var(--fl-ground-page-ink-accent)', 'Accent'),
  option('navy-bg', 'var(--fl-c-navy-bg)', 'navy / bg'),
  option('black', '#000000'),
  option('white/70', 'color-mix(in oklab, #ffffff 70%, transparent)'),
  option('neutral-500/80', 'color-mix(in oklab, var(--fl-neutral-500) 80%, transparent)'),
];

const VARS: Record<string, string> = {
  '--fl-primary-50': '#eef1fe',
  '--fl-primary-600': '#2847d1',
  '--fl-neutral-500': '#6d706b',
  '--fl-neutral-900': '#20211f',
  '--fl-success-500': '#16a34a',
  '--fl-ground-page-ink-strong': 'var(--fl-neutral-900)',
  '--fl-ground-page-ink-accent': 'var(--fl-primary-500)',
  '--fl-c-navy-bg': '#10162b',
};

describe('colourOptions', () => {
  it('lists the colours that follow the background, each scale, the single colours, then the fixed ones', () => {
    const menu = colourOptions(OPTIONS, VARS, null);
    expect(menu.map((item) => [item.group, item.value])).toEqual([
      ['Follows the background', 'ink-strong'],
      ['Follows the background', 'ink-accent'],
      ['Primary', 'primary-50'],
      ['Primary', 'primary-600'],
      ['Neutral', 'neutral-900'],
      ['Success', 'success-500'],
      ['Single colours', 'navy-bg'],
      ['Fixed colours', 'white'],
      ['Fixed colours', 'black'],
      ['Fixed colours', 'white/70'],
      ['Fixed colours', 'neutral-500/80'],
    ]);
  });

  it('leaves out a colour whose Brand variable the Brand does not write', () => {
    expect(colourOptions(OPTIONS, VARS, null).some((item) => item.value === 'secondary-500')).toBe(false);
    expect(colourOptions(OPTIONS, { ...VARS, '--fl-c-navy-bg': undefined } as unknown as Record<string, string>, null).some((item) => item.value === 'navy-bg')).toBe(false);
  });

  it('keeps such a colour while it is the value shown, among the fixed ones and said to be off', () => {
    const off = colourOptions(OPTIONS, VARS, 'secondary-500').find((item) => item.value === 'secondary-500');
    expect(off).toMatchObject({ group: 'Fixed colours', detail: 'Off in the Brand', swatch: 'var(--fl-secondary-500)' });
    expect(off?.strip).toBeFalsy();
  });

  it('makes each scale stop a strip cell, and only those', () => {
    const strips = colourOptions(OPTIONS, VARS, null).filter((item) => item.strip === true).map((item) => item.value);
    expect(strips).toEqual(['primary-50', 'primary-600', 'neutral-900', 'success-500']);
  });

  it('details a colour that follows the background with what it takes on the page, and the others with their hex', () => {
    const menu = colourOptions(OPTIONS, VARS, null);
    const detail = (value: string): string | null | undefined => menu.find((item) => item.value === value)?.detail;
    expect(detail('ink-strong')).toBe('neutral / 900');
    expect(detail('ink-accent')).toBe('primary-500');
    expect(detail('primary-600')).toBe('#2847d1');
    expect(detail('navy-bg')).toBe('#10162b');
    expect(detail('white')).toBeNull();
  });

  it('keeps each option\'s label and swatch', () => {
    const menu = colourOptions(OPTIONS, VARS, null);
    expect(menu.find((item) => item.value === 'navy-bg')).toMatchObject({ label: 'navy / bg', swatch: 'var(--fl-c-navy-bg)' });
    expect(menu.find((item) => item.value === 'white/70')).toMatchObject({ label: 'white/70', swatch: 'color-mix(in oklab, #ffffff 70%, transparent)' });
  });

  it('lists a colour with no swatch, such as a custom gradient or a stored value the group does not offer, among the fixed ones', () => {
    const gradient = option('linear-gradient(90deg,var(--fl-primary-600)_0%,transparent_100%)', 'linear-gradient(90deg, var(--fl-primary-600) 0%, transparent 100%)', 'Custom gradient');
    const menu = colourOptions([...OPTIONS, gradient, option('text-rose-500', null)], VARS, null);
    expect(menu.slice(-2).map((item) => [item.group, item.label])).toEqual([
      ['Fixed colours', 'Custom gradient'],
      ['Fixed colours', 'text-rose-500'],
    ]);
  });
});
