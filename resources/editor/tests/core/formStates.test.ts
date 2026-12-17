import { describe, expect, it } from 'vitest';
import { CONTROL_STATES, CONTROL_TAGS, FIELD_STATES, fieldLookup, focusHolders, takesControlState, usesFieldState } from '../../src/core/formStates';
import { variantNodes } from '../../src/core/manifest';
import { FOCUS_INSIDE } from '../../src/core/states';
import { compileNodeClasses } from '../../src/core/styleRefs';
import { forceTarget } from '../../src/preview/usePreviewSync';
import { offersState, type ChoiceContext } from '../../src/store/editState';
import { completeDisplay } from '../../src/store/boot';
import type { Settings } from '../../src/types/settings';
import { manifest, registry } from './support';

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
    expect(registry.states.slice(at, at + 10)).toEqual([
      { key: 'focus', prefix: 'focus-visible:', label: 'Focus' },
      { key: 'itemFocus', prefix: 'group-fl-focus-visible-within/item:', label: 'Item focus' },
      { key: 'styleFocus', prefix: 'group-focus-visible/style:', label: 'Style focus' },
      { key: 'focusInside', prefix: 'has-focus-visible:', label: 'Focus inside' },
      { key: 'fieldFocus', prefix: 'group-focus-within/field:', label: 'Field focus' },
      { key: 'optionFocus', prefix: '[[data-fl-choice]:focus-visible+&,&_:focus-visible]:', label: 'Option focus' },
      { key: 'mediaFocus', prefix: '[[data-fl-media][data-fl-media]_&]:focus-visible:', label: 'Focus over an image' },
      { key: 'invalid', prefix: 'aria-[invalid=true]:', label: 'Error' },
      { key: 'fieldInvalid', prefix: 'group-has-[[aria-invalid=true]]/field:', label: 'Field error' },
      { key: 'disabled', prefix: 'disabled:', label: 'Disabled' },
    ]);
    expect(registry.system.fieldGroup).toBe('group/field');
    expect(Object.keys(CONTROL_STATES)).toEqual(['focus', 'optionFocus', 'mediaFocus', 'invalid', 'disabled', 'pressed', 'currentSlide']);
    expect(CONTROL_STATES.mediaFocus).toEqual(CONTROL_STATES.focus);
    expect(CONTROL_STATES.optionFocus).toEqual(['form:option']);
    expect(CONTROL_STATES.pressed).toEqual(['button', 'link', 'tag:a', 'tag:button', 'carousel:viewport']);
    expect(CONTROL_STATES.currentSlide).toEqual(['carousel:dot']);
    expect(CONTROL_TAGS).toEqual({ focus: ['a', 'button', 'dialog'], mediaFocus: ['a', 'button', 'dialog'], pressed: ['a', 'button'] });
    expect(FIELD_STATES).toEqual(['fieldFocus', 'fieldInvalid']);
  });

  it('finds the boxes Focus inside fits: each holds an element a visitor can focus and takes no focus itself', () => {
    expect(FOCUS_INSIDE).toBe('focusInside');
    expect(focusHolders(variantNodes(manifest('faqs'), 'columns'))).toEqual(new Set(['section', 'list', 'item', 'questionHeading']));
    expect(focusHolders(variantNodes(manifest('button-style'), 'default'))).toEqual(new Set());
    // A scroll area the keyboard reaches takes the focus itself; the box around it holds it.
    expect(focusHolders(variantNodes(manifest('pricing'), 'table')).has('scroller')).toBe(false);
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
    // A form option takes its control's focus (Option focus), and no other part does.
    expect(['optionFocus', 'focus'].map((state) => offersState(state, ctx('form:option', true)))).toEqual([true, false]);
    expect(['form:text', 'form:control'].map((profile) => offersState('optionFocus', ctx(profile, true)))).toEqual([false, false]);
  });

  it('lets a button or a link take its focus and pressed looks by its element, whatever its profile (Registry::takesControlState)', () => {
    const display = completeDisplay(undefined);
    const ctx = (profile: string, tag: string): ChoiceContext => ({ registry, display, category: 'modules', rootId: 'tabs', node: { id: 'tab', profile, tag }, settings: undefined });
    expect(['focus', 'pressed', 'disabled'].map((state) => takesControlState(state, 'tag:span', 'button'))).toEqual([true, true, false]);
    expect(['focus', 'pressed'].map((state) => takesControlState(state, 'tag:span', 'a'))).toEqual([true, true]);
    expect(['focus', 'pressed'].map((state) => takesControlState(state, 'tag:span', 'span'))).toEqual([false, false]);
    // A node its manifest declares focusable (a tab panel, a scroll area): the focus look, never the press.
    expect(['focus', 'mediaFocus', 'pressed'].map((state) => takesControlState(state, 'tag:div', 'div', true))).toEqual([true, true, false]);
    expect(['focus', 'pressed', 'disabled'].map((state) => offersState(state, ctx('tag:span', 'button')))).toEqual([true, true, false]);
    expect(['focus', 'pressed'].map((state) => offersState(state, ctx('tag:div', 'div')))).toEqual([false, false]);
    expect(['focus', 'pressed'].map((state) => offersState(state, { ...ctx('tag:div', 'div'), node: { id: 'panel', profile: 'tag:div', tag: 'div', focusable: true } }))).toEqual([true, false]);
  });

  it('forces a control\'s focus or disabled look on the selection, its field\'s focus on the field, and no error look', () => {
    expect(forceTarget('focus', 'form.input', 'form', undefined, fieldOf)).toEqual({ nodeId: 'form.input', kind: 'focus' });
    expect(forceTarget('disabled', 'form.input', 'form', undefined, fieldOf)).toEqual({ nodeId: 'form.input', kind: 'disabled' });
    expect(forceTarget('fieldFocus', 'form.label', 'form', undefined, fieldOf)).toEqual({ nodeId: 'form.field', kind: 'focusWithin' });
    expect(forceTarget('invalid', 'form.input', 'form', undefined, fieldOf)).toEqual({ nodeId: null, kind: 'hover' });
    expect(forceTarget('fieldInvalid', 'form.label', 'form', undefined, fieldOf)).toEqual({ nodeId: null, kind: 'hover' });
    // An option's look follows its control's real keyboard focus, which the preview cannot force.
    expect(forceTarget('optionFocus', 'form.option', 'form', undefined, fieldOf)).toEqual({ nodeId: null, kind: 'hover' });
    expect(forceTarget('hover', 'form.input', 'form')).toEqual({ nodeId: 'form.input', kind: 'hover' });
    // Focus over an image: the selection's focus, under the mark of an element that draws a picture around it.
    expect(forceTarget('mediaFocus', 'button', 'button')).toEqual({ nodeId: 'button', kind: 'mediaFocus' });
  });
});
