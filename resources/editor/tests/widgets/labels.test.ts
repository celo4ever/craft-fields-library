import { describe, expect, it } from 'vitest';
import { completeDisplay } from '../../src/store/boot';
import { CUSTOM_GRADIENT_LABEL, groupLabel, valueLabel } from '../../src/widgets';
import { registry } from '../core/support';

const display = completeDisplay(registry.display);

describe('groupLabel', () => {
  it('names a group by its display label, else its registry label, else the fallback', () => {
    expect(groupLabel('textAlign', registry, display)).toBe('Alignment');
    expect(groupLabel('textAlign', registry, { groups: {} })).toBe(registry.groups.textAlign?.label);
    expect(groupLabel('nope', registry, display)).toBe('nope');
    expect(groupLabel('nope', registry, display, 'Radius')).toBe('Radius');
  });
});

describe('valueLabel', () => {
  it('names a stored value by its option, a custom gradient by its kind, and an exact value as written', () => {
    expect(valueLabel('textAlign', 'center', registry, display)).toBe('Center');
    expect(valueLabel('bgColor', 'ink-surface', registry, display)).toBe('Surface');
    expect(valueLabel('bgColor', 'white', registry, { values: {} })).toBe('white');
    expect(valueLabel('bgColor', 'linear-gradient(90deg,var(--fl-primary-500)_0%,transparent_100%)', registry, display)).toBe(CUSTOM_GRADIENT_LABEL);
    expect(valueLabel('imageWidth', '547.5px', registry, display)).toBe('547.5px');
    expect(valueLabel('nope', 'x', registry, display)).toBe('x');
  });
});
