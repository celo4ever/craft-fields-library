import { describe, expect, it } from 'vitest';
import { CONTROL_STATES, FIELD_STATES, fieldLookup, usesFieldState } from '../../src/core/formStates';
import { compileNodeClasses } from '../../src/core/styleRefs';
import { forceTarget } from '../../src/preview/usePreviewSync';
import { offersState, type ChoiceContext } from '../../src/store/editState';
import { completeDisplay } from '../../src/store/boot';
import type { Settings } from '../../src/types/settings';
import { registry } from './support';

// A form's parts (docs/integrations/FORMS-PRESET-LOOK.md): form > rows > field (a form field) > label, input, error.
const nodes = [
  { id: 'form', parent: null },
  { id: 'form.rows', parent: 'form' },
  { id: 'form.field', parent: 'form.rows', field: true },
  { id: 'form.label', parent: 'form.field' },
  { id: 'form.input', parent: 'form.field' },
  { id: 'form.error', parent: 'form.field' },
];
const fieldOf = fieldLookup(nodes);
const settingsWith = (nodesSettings: Settings['nodes']): Settings => ({ nodes: nodesSettings, toggles: {}, options: {}, refs: {}, samples: {} }) as Settings;

describe('form states (PHP Registry::CONTROL_STATES, FIELD_STATES, ComponentDefinition::fieldOf, NodeClasses)', () => {
  it('names the states with the browser\'s own marks and the field group', () => {
    const at = registry.states.findIndex((state) => state.key === 'focus');
    expect(registry.states.slice(at, at + 5)).toEqual([
      { key: 'focus', prefix: 'focus-visible:', label: 'Focus' },
      { key: 'fieldFocus', prefix: 'group-focus-within/field:', label: 'Field focus' },
      { key: 'invalid', prefix: 'aria-[invalid=true]:', label: 'Error' },
      { key: 'fieldInvalid', prefix: 'group-has-[[aria-invalid=true]]/field:', label: 'Field error' },
      { key: 'disabled', prefix: 'disabled:', label: 'Disabled' },
    ]);
    expect(registry.system.fieldGroup).toBe('group/field');
    expect(Object.keys(CONTROL_STATES)).toEqual(['focus', 'invalid', 'disabled', 'pressed', 'currentSlide']);
    expect(CONTROL_STATES.pressed).toEqual(['button', 'link', 'tag:a', 'tag:button', 'carousel:viewport']);
    expect(CONTROL_STATES.currentSlide).toEqual(['carousel:dot']);
    expect(FIELD_STATES).toEqual(['fieldFocus', 'fieldInvalid']);
  });

  it('finds the form field a node is in: the closest field strictly above it', () => {
    expect(['form', 'form.field', 'form.label', 'form.error', 'unknown'].map(fieldOf)).toEqual([null, null, 'form.field', 'form.field', null]);
  });

  it('gives the field its group while a part inside it uses a field state, and no other node', () => {
    const settings = settingsWith({ 'form.label': { style: { textColor: { fieldInvalid: 'neutral-900' } } } });
    const ctx = { registry, presets: [], component: { category: 'modules', rootId: 'form', fieldOf } };
    const classes = (id: string, field = false): string => {
      const result = compileNodeClasses({ id, styleRef: null, defaultStyle: false, field }, settings, ctx);
      return result.ok ? result.classes : '';
    };
    expect(usesFieldState(settings, 'form.field', fieldOf, registry)).toBe(true);
    expect(usesFieldState(settingsWith({ 'form.label': { style: { textColor: { hover: 'neutral-900' } } } }), 'form.field', fieldOf, registry)).toBe(false);
    expect(classes('form.field', true)).toBe('group/field');
    expect(classes('form.label')).toBe('group-has-[[aria-invalid=true]]/field:text-[var(--fl-neutral-900)]');
  });

  it('offers a control\'s states by its profile and the field states inside a form field, or where values are held', () => {
    const display = completeDisplay(undefined);
    const ctx = (profile: string, inField: boolean, settings?: ChoiceContext['settings']): ChoiceContext => ({
      registry,
      display,
      category: 'modules',
      rootId: 'form',
      node: { id: 'form.x', profile },
      settings,
      inField,
    });
    expect(['focus', 'invalid', 'disabled'].map((state) => offersState(state, ctx('form:control', false)))).toEqual([true, true, true]);
    expect(['focus', 'invalid', 'disabled'].map((state) => offersState(state, ctx('button', false)))).toEqual([true, false, true]);
    expect(['focus', 'invalid', 'disabled'].map((state) => offersState(state, ctx('form:text', true)))).toEqual([false, false, false]);
    expect(offersState('focus', ctx('form:text', false, { style: { textColor: { focus: 'neutral-900' } } }))).toBe(true);
    expect(FIELD_STATES.map((state) => offersState(state, ctx('form:text', true)))).toEqual([true, true]);
    expect(FIELD_STATES.map((state) => offersState(state, ctx('form:text', false)))).toEqual([false, false]);
  });

  it('forces a control\'s focus or disabled look on the selection, its field\'s focus on the field, and no error look', () => {
    expect(forceTarget('focus', 'form.input', 'form', undefined, fieldOf)).toEqual({ nodeId: 'form.input', kind: 'focus' });
    expect(forceTarget('disabled', 'form.input', 'form', undefined, fieldOf)).toEqual({ nodeId: 'form.input', kind: 'disabled' });
    expect(forceTarget('fieldFocus', 'form.label', 'form', undefined, fieldOf)).toEqual({ nodeId: 'form.field', kind: 'focusWithin' });
    expect(forceTarget('invalid', 'form.input', 'form', undefined, fieldOf)).toEqual({ nodeId: null, kind: 'hover' });
    expect(forceTarget('fieldInvalid', 'form.label', 'form', undefined, fieldOf)).toEqual({ nodeId: null, kind: 'hover' });
    expect(forceTarget('hover', 'form.input', 'form')).toEqual({ nodeId: 'form.input', kind: 'hover' });
  });
});
