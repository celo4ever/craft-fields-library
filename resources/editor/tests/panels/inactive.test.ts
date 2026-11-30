import { describe, expect, it } from 'vitest';
import { inactiveReason, inactiveSummary } from '../../src/panels/inactive';
import { completeDisplay } from '../../src/store/boot';
import { CUSTOM_GRADIENT_LABEL } from '../../src/widgets';
import { registry } from '../core/support';

const display = completeDisplay(registry.display);

describe('the Inactive section texts (§0.2.2, E53)', () => {
  it('says why each value has no control', () => {
    expect(inactiveReason('style')).toBe('Replaced by the style preset.');
    expect(inactiveReason('unavailable')).toBe('Not available on this element.');
  });

  it('lists where each entry is set and its value as the panel names them, a custom gradient included', () => {
    const gradient = 'linear-gradient(90deg,var(--fl-primary-500)_0%,transparent_100%)';
    const item = { group: 'bgColor', label: 'Background', reason: 'style' as const, entries: [{ key: 'base', value: 'ink-surface' }, { key: 'md:hover', value: gradient }, { key: 'lg', value: 'white' }] };
    expect(inactiveSummary(item, registry, display)).toBe(`Base: Surface · Tablet Hover: ${CUSTOM_GRADIENT_LABEL} · Desktop: ${display.values.bgColor?.white?.label ?? 'white'}`);
  });
});
