// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import { mount, type VueWrapper } from '@vue/test-utils';
import { getActivePinia } from 'pinia';
import PanelPane from '../../src/panels/PanelPane.vue';
import GroupRow from '../../src/panels/GroupRow.vue';
import AdvancedBox from '../../src/panels/AdvancedBox.vue';
import { setOption, setStyle } from '../../src/commands';
import { AssetPicker, BoxModel, CornerRadius, StylePicker, VisibilityChips, widgetFor } from '../../src/widgets';
import { fakeServer, setupStores, undoSteps } from '../store/helpers';
import type { Bootstrap } from '../../src/types/api';
import type { ElementSelectorSettings } from '../../src/widgets/craftModal';
import { shipped, shippedPresets, withHidden, withPlainNode, type ShippedPreset } from '../core/support';
import { menuRows, menuValue, pickMenu } from '../helpers/selectMenu';

let wrapper: VueWrapper | null = null;
const UID = '11111111-1111-4111-8111-111111111111';

/**
 * @pre the panel is mounted.
 * @post Every section shown is expanded (their content mounts only while open).
 */
async function openAll(): Promise<void> {
  for (let guard = 0; guard < 50; guard++) {
    const closed = wrapper!.find('.fl-psec__head[aria-expanded="false"]');
    if (!closed.exists()) {
      return;
    }
    await closed.trigger('click');
  }
}

/**
 * @pre component/handle names a shipped preset.
 * @post Returns the stores (style presets known) and the mounted panel, with nodeId selected when given
 *       and the sections open expanded (the others stay collapsed, so their content never mounts).
 */
async function mountPanel(component: string, handle: string, nodeId: string | null = null, canEdit = true, open: ReadonlyArray<string> = []) {
  return mountPresetPanel(shipped(component, handle), nodeId, canEdit, open);
}

/**
 * @pre preset is a shipped preset, possibly changed; nodeId is null or a node of its variant.
 * @post The panel of preset is mounted with nodeId selected and the sections open expanded, over the boot
 *       data with overrides; returns the stores and the wrapper.
 */
async function mountPresetPanel(preset: ShippedPreset, nodeId: string | null = null, canEdit = true, open: ReadonlyArray<string> = [], overrides: Partial<Bootstrap> = {}, depth: 'essential' | 'advanced' = 'advanced') {
  const stores = setupStores(preset, fakeServer(), { canEdit, ...overrides });
  stores.view.setPanelDepth(depth);
  for (const name of ['button-style', 'link-style', 'testimonials-card']) {
    stores.boot.setPresets(name, shippedPresets.filter((preset) => preset.component === name));
  }
  stores.editor.select(nodeId);
  wrapper = mount(PanelPane, { global: { plugins: [getActivePinia()!] }, attachTo: document.body });
  await nextTick();
  for (const id of open) {
    await openSection(id);
  }
  return { ...stores, wrapper };
}

/**
 * @pre nodeId is a node of preset's variant.
 * @post Returns preset with style merged into the node's stored style.
 */
function withStyle(preset: ShippedPreset, nodeId: string, style: Record<string, string>): ShippedPreset {
  const nodes = preset.settings.nodes;
  return { ...preset, settings: { ...preset.settings, nodes: { ...nodes, [nodeId]: { ...nodes[nodeId], style: { ...(nodes[nodeId]?.style ?? {}), ...style } } } } };
}

/**
 * @pre the panel is mounted.
 * @post Returns the section element of id.
 */
function section(id: string) {
  return wrapper!.find(`[data-section="${id}"]`);
}

/**
 * @pre the panel is mounted.
 * @post Section id is expanded.
 */
async function openSection(id: string): Promise<void> {
  const head = section(id).find('button[aria-expanded]');
  if (head.attributes('aria-expanded') !== 'true') {
    await head.trigger('click');
  }
}

/**
 * @pre the panel is mounted.
 * @post Returns the GroupRow wrapper of group.
 */
function row(group: string) {
  const found = wrapper!.findAllComponents(GroupRow).find((item) => item.props('row').group === group);
  if (found === undefined) {
    throw new Error(`No row ${group}`);
  }
  return found;
}

/**
 * @pre the panel is mounted.
 * @post Returns the group names of the rendered rows.
 */
function rowGroups(): string[] {
  return wrapper!.findAllComponents(GroupRow).map((item) => item.props('row').group as string);
}

beforeEach(() => {
  localStorage.clear();
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] });
});

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  vi.useRealTimers();
});

describe('PanelPane: empty states and the settings of the selected element (E17, E24, E50, P8)', () => {
  it('asks for a selection and offers no element setting without one', async () => {
    await mountPanel('carousel', 'standard', null);
    expect(wrapper!.find('[data-fl-empty="selection"]').text()).toBe('Select an element from the tree.');
    expect(section('visibility').exists()).toBe(false);
    expect(section('carousel').exists()).toBe(false);
    expect(wrapper!.findAll('[role="switch"]')).toHaveLength(0);
  });

  it('offers a toggle on the element it belongs to only, with no Whole preset block', async () => {
    const { editor, view } = await mountPanel('carousel', 'standard', 'wrapper', true, ['carousel']);
    const toggles = section('carousel').findAll('[role="switch"]');
    expect(toggles.map((toggle) => toggle.attributes('data-toggle'))).toEqual(['wrapAround', 'autoPlay']);
    expect(wrapper!.text()).not.toContain('Whole preset');
    await toggles[0]!.trigger('click');
    expect(editor.settings?.toggles.wrapAround).toBe(!shipped('carousel', 'standard').settings.toggles.wrapAround);
    view.setState('hover');
    await nextTick();
    expect(wrapper!.find('[data-fl-node-settings]').exists()).toBe(false);
    view.setState('base');
    await nextTick();
    editor.select('heading.title');
    await nextTick();
    expect(section('carousel').exists()).toBe(false);
    await openAll();
    expect(wrapper!.findAll('[role="switch"]')).toHaveLength(0);
  });

  it('gives the chip of Columns its own Visible on and opacity, and none of the other elements settings', async () => {
    const { editor } = await mountPanel('columns', 'feature-row', 'heading.chip', true, ['visibility']);
    expect(section('visibility').findAll('[role="switch"]')).toHaveLength(0);
    const visibilityRows = wrapper!.findAllComponents(GroupRow).filter((item) => item.element.closest('[data-section="visibility"]') !== null);
    expect(visibilityRows.map((item) => item.props('row').group as string)).toEqual(['visibility', 'cssVisibility', 'opacity']);
    const chips = section('visibility').findComponent(VisibilityChips);
    expect(chips.findAll('[data-bp]').map((chip) => [chip.attributes('data-bp'), chip.attributes('aria-pressed')])).toEqual([
      ['base', 'true'],
      ['sm', 'true'],
      ['md', 'true'],
      ['lg', 'true'],
      ['xl', 'true'],
    ]);
    await chips.find('[data-bp="md"]').trigger('click');
    expect(editor.settings?.nodes['heading.chip']?.style?.visibility).toEqual({ md: 'hidden', lg: 'visible' });
    expect(chips.find('[data-bp="md"]').attributes('aria-pressed')).toBe('false');
    expect(chips.find('[data-bp="lg"]').attributes('aria-pressed')).toBe('true');
    await chips.find('[data-bp="base"]').trigger('click');
    expect(editor.settings?.nodes['heading.chip']?.style?.visibility).toEqual({ base: 'hidden', sm: 'visible', md: 'hidden', lg: 'visible' });
    expect(undoSteps(editor)).toBe(2);
  });

  it('says beside each override the text style gives what value at the previewed breakpoint, until it is set', async () => {
    const vars = { '--fl-text-h1': '40px', '--fl-text-h1--lg': '56px', '--fl-text-h1-weight': '700', '--fl-text-h1-leading': '1.25', '--fl-text-h1-tracking': '0em' };
    const { view } = await mountPresetPanel(shipped('hero', 'split'), 'heading.title', true, ['typography'], { brand: { vars, fonts: [] } });
    view.setBreakpoint('lg');
    await nextTick();
    expect(row('textSize').get('[data-from-style]').text()).toBe('Heading 1 · 56px');
    expect(row('lineHeight').get('[data-from-style]').text()).toBe('Heading 1 · 1.25');
    expect(row('fontWeight').find('[data-from-style]').exists(), 'the title sets its own weight').toBe(false);
  });

  it('starts with every section collapsed and remembers what is open across nodes (E18)', async () => {
    const { editor } = await mountPanel('hero', 'split', 'heading.title');
    const heads = wrapper!.findAll('.fl-psec__head');
    expect(heads.length).toBeGreaterThan(3);
    expect(heads.every((head) => head.attributes('aria-expanded') === 'false')).toBe(true);
    expect(wrapper!.findAllComponents(GroupRow)).toHaveLength(0);
    // Text style, weight, colour and line balance.
    expect(section('typography').find('.fl-psec__badge').text()).toContain('• 4');
    await openSection('typography');
    editor.select('heading.subtitle');
    await nextTick();
    expect(section('typography').find('button[aria-expanded]').attributes('aria-expanded')).toBe('true');
    expect(rowGroups()).toContain('textStyle');
  });
});

describe('PanelPane: breakpoint tabs and visibility (N10, Q8, §0.2.8)', () => {
  it('renders Base and the registry breakpoints, bound to the view store, with value marks', async () => {
    const { view } = await mountPanel('hero', 'split', 'content');
    const tabs = wrapper!.findAll('[data-bp]').filter((tab) => tab.element.closest('.fl-bps') !== null);
    expect(tabs.map((tab) => tab.text().replace(/\(has values\)/, '').trim())).toEqual(['Base', 'sm', 'md', 'lg', 'xl']);
    expect(tabs[0]!.attributes('aria-pressed')).toBe('true');
    expect(tabs[1]!.attributes('title')).toContain('Large mobile');
    expect(tabs.filter((tab) => tab.find('.fl-bps__mark').exists()).map((tab) => tab.attributes('data-bp'))).toEqual(['base', 'lg']);
    await tabs[3]!.trigger('click');
    expect(view.breakpoint).toBe('lg');
    expect(tabs[3]!.attributes('aria-pressed')).toBe('true');
  });

  it('evaluates visibleWhen at the active tab', async () => {
    const { view } = await mountPanel('hero', 'split', 'content', true, ['flex-grid']);
    expect(rowGroups()).toContain('gapY');
    expect(rowGroups()).not.toContain('gapX');
    view.setBreakpoint('lg');
    await nextTick();
    expect(rowGroups()).toContain('gapX');
    expect(rowGroups()).not.toContain('gapY');
  });
});

describe('PanelPane: writes through commands', () => {
  it('turns a widget change into setStyle at the row scope and a clear into clearStyle', async () => {
    const { editor, view } = await mountPanel('hero', 'split', 'heading.title', true, ['typography']);
    const textAlign = row('textAlign');
    expect(textAlign.props('row').scope).toEqual({ bp: 'base', state: null });
    textAlign.findComponent(widgetFor('alignButtons')).vm.$emit('change', 'center');
    expect(editor.settings?.nodes['heading.title']?.style?.textAlign).toBe('center');
    view.setBreakpoint('md');
    await nextTick();
    row('textAlign').findComponent(widgetFor('alignButtons')).vm.$emit('change', 'left');
    expect(editor.settings?.nodes['heading.title']?.style?.textAlign).toEqual({ base: 'center', md: 'left' });
    row('textAlign').findComponent(widgetFor('alignButtons')).vm.$emit('change', null);
    expect(editor.settings?.nodes['heading.title']?.style?.textAlign).toBe('center');
  });

  it('clears containerDisplay and its dependents at the active breakpoint only, as one change (Q12)', async () => {
    const { editor, view } = await mountPanel('hero', 'split', 'content', true, ['flex-grid']);
    editor.execute(setStyle('content', 'containerDisplay', { bp: 'md', state: null }, 'grid'));
    editor.execute(setStyle('content', 'gridCols', { bp: 'md', state: null }, '2'));
    view.setBreakpoint('md');
    await nextTick();
    row('containerDisplay').findComponent(widgetFor('segmented')).vm.$emit('change', null);
    const style = editor.settings?.nodes.content?.style;
    expect(style?.containerDisplay).toBe('flex');
    expect(style?.gridCols).toBeUndefined();
    expect(style?.flexDirection).toEqual({ base: 'column', lg: 'row' });
    expect(editor.undoLabel).toBe('Clear display (md)');
  });

  it('applies box-model edits through style commands (E35)', async () => {
    const { editor } = await mountPanel('hero', 'split', 'section');
    await openSection('spacing');
    const box = wrapper!.findAllComponents(BoxModel).find((item) => item.attributes('data-domain') === 'padding');
    expect(box).toBeDefined();
    box!.vm.$emit('change', [
      { group: 'paddingY', value: null },
      { group: 'paddingTop', value: 'lg' },
    ]);
    expect(editor.settings?.nodes.section?.style?.paddingY).toBeUndefined();
    expect(editor.settings?.nodes.section?.style?.paddingTop).toBe('lg');
    expect(undoSteps(editor)).toBe(1);
    editor.undo();
    expect(editor.settings?.nodes.section?.style?.paddingY).toBe('md');
    expect(editor.settings?.nodes.section?.style?.paddingTop).toBeUndefined();
  });

  it('shows why the store refused a change', async () => {
    const { editor } = await mountPanel('section', 'popup-centered');
    expect(editor.execute(setOption('opens', 'nope'))).toBe(false);
    await nextTick();
    expect(wrapper!.find('[role="alert"]').text()).toContain("Option 'opens' has no value 'nope'.");
  });
});

describe('PanelPane: hover state (N9, E42)', () => {
  it('switches to the Hover tab: the hover values, the animation and the transition; a first hover value starts the transition in one undo step', async () => {
    const { editor, view } = await mountPanel('hero', 'split', 'heading.title');
    const states = wrapper!.findAll('.fl-panel__state');
    expect(states.map((button) => button.text())).toEqual(['Base', 'Hover']);
    expect(states[1]!.attributes('disabled')).toBeUndefined();
    expect(wrapper!.find('[data-fl-state-note]').exists()).toBe(false);
    expect(section('hover-effect').exists(), 'the hover animation is not in Base').toBe(false);
    await states[1]!.trigger('click');
    await openAll();
    expect(view.state).toBe('hover');
    expect(wrapper!.find('[data-fl-state-note]').exists()).toBe(true);
    expect(rowGroups()).toEqual(expect.arrayContaining(['textColor', 'bgColor', 'borderColor', 'boxShadow', 'opacity', 'scale', 'translateY', 'hoverEffect', 'transition']));
    expect(rowGroups()).not.toContain('textStyle');
    expect(wrapper!.find('[data-fl-node-settings]').exists()).toBe(false);
    expect(rowGroups()).not.toContain('visibility');
    expect(wrapper!.find('[data-chips]').exists()).toBe(false);
    row('textColor').findComponent(widgetFor('colorDots')).vm.$emit('change', 'primary-500');
    const style = editor.settings?.nodes['heading.title']?.style;
    expect(style?.textColor).toEqual({ base: 'ink', hover: 'primary-500' });
    expect([style?.transition, style?.transitionDuration, style?.transitionEase]).toEqual(['auto', 'fast', 'brand-out']);
    editor.undo();
    const undone = editor.settings?.nodes['heading.title']?.style;
    expect(undone?.textColor).toBe('ink');
    expect(undone?.transition).toBeUndefined();
  });

  it('edits Base on an element with nothing to set on hover, selected after one edited in the Hover tab', async () => {
    const { editor, view } = await mountPresetPanel(shipped('hero', 'split'), 'heading.title', true, [], { manifest: withPlainNode('hero', 'default', 'content') });
    await wrapper!.find('.fl-panel__state[data-state="hover"]').trigger('click');
    expect(wrapper!.find('[data-fl-state-note]').exists()).toBe(true);
    editor.select('content');
    await nextTick();
    expect(view.state).toBe('base');
    expect(wrapper!.find('.fl-panel__state[data-state="hover"]').attributes('disabled')).toBeDefined();
    expect(wrapper!.find('.fl-panel__state[data-state="base"]').attributes('aria-pressed')).toBe('true');
    expect(wrapper!.find('[data-fl-state-note]').exists()).toBe(false);
    expect(wrapper!.find('[data-section="advanced"]').exists()).toBe(true);
  });

  it('gives the Hover tab its own Advanced box for the hover classes', async () => {
    const { editor, view } = await mountPanel('hero', 'split', 'heading.title');
    view.setState('hover');
    await nextTick();
    await openSection('advanced-hover');
    const box = section('advanced-hover').find('textarea');
    await box.setValue('shadow-xl md:scale-110');
    expect(editor.settings?.nodes['heading.title']?.extra).toBe('hover:shadow-xl md:hover:scale-110');
  });
});

describe('PanelPane: Activates on, This element | The component (P9 §2.4)', () => {
  /**
   * @pre the panel is mounted.
   * @post Returns the choice buttons of the Activates on control (empty when it is not shown).
   */
  function choiceButtons() {
    return wrapper!.findAll('[data-fl-state-choice] [data-choice]');
  }

  /**
   * @pre the panel is mounted.
   * @post Returns the choice whose button is pressed, or null.
   */
  function pressed(): string | null {
    return choiceButtons().find((button) => button.attributes('aria-pressed') === 'true')?.attributes('data-choice') ?? null;
  }

  /**
   * @pre component/handle names a shipped preset of a component with that node.
   * @post Returns the preset with the node's style replaced by style.
   */
  function withStyle(component: string, handle: string, nodeId: string, style: Record<string, unknown>): ShippedPreset {
    const preset = shipped(component, handle);
    return { ...preset, settings: { ...preset.settings, nodes: { ...preset.settings.nodes, [nodeId]: { ...preset.settings.nodes[nodeId], style: style as never } } } };
  }

  it('shows the choice on the Hover tab of a module element, This element first, and keeps Base | Hover', async () => {
    const { view } = await mountPanel('hero', 'split', 'heading.title');
    expect(wrapper!.findAll('.fl-panel__state').map((button) => button.text())).toEqual(['Base', 'Hover']);
    expect(wrapper!.find('[data-fl-state-choice]').exists()).toBe(false);
    await wrapper!.find('.fl-panel__state[data-state="hover"]').trigger('click');
    expect(view.state).toBe('hover');
    expect(wrapper!.find('[data-fl-state-choice]').text()).toContain('Activates on');
    expect(choiceButtons().map((button) => button.text())).toEqual(['This element', 'The component']);
    expect(pressed()).toBe('hover');
    expect(wrapper!.find('[data-fl-state-note]').text()).toContain('over this element');
  });

  it('remembers The component with no value yet, without touching the preset, across tabs', async () => {
    const { editor, view } = await mountPanel('hero', 'split', 'heading.title');
    view.setTab('hover');
    await nextTick();
    await choiceButtons()[1]!.trigger('click');
    expect(view.state).toBe('groupHover');
    expect(pressed()).toBe('groupHover');
    expect(editor.dirty).toBe(false);
    expect(editor.canUndo).toBe(false);
    expect(wrapper!.find('.fl-panel__state[data-state="hover"]').attributes('aria-pressed')).toBe('true');
    expect(wrapper!.find('[data-fl-state-note]').text()).toBe('Hover values apply while the pointer is over the component; the preview shows them.');
    await wrapper!.find('.fl-panel__state[data-state="base"]').trigger('click');
    expect(wrapper!.find('[data-fl-state-choice]').exists()).toBe(false);
    await wrapper!.find('.fl-panel__state[data-state="hover"]').trigger('click');
    expect(pressed()).toBe('groupHover');
  });

  it('edits the component hover: a first value starts the transition in one undo step, and has no hover animation', async () => {
    const { editor, view } = await mountPanel('hero', 'split', 'heading.title');
    view.setTab('hover');
    await nextTick();
    await choiceButtons()[1]!.trigger('click');
    for (const id of ['typography', 'transform', 'visibility', 'transition']) {
      await openSection(id);
    }
    expect(rowGroups()).toEqual(expect.arrayContaining(['textColor', 'scale', 'opacity', 'transition']));
    expect(rowGroups()).not.toContain('hoverEffect');
    row('textColor').findComponent(widgetFor('colorDots')).vm.$emit('change', 'primary-500');
    const style = editor.settings?.nodes['heading.title']?.style;
    expect(style?.textColor).toEqual({ base: 'ink', groupHover: 'primary-500' });
    expect([style?.transition, style?.transitionDuration, style?.transitionEase]).toEqual(['auto', 'fast', 'brand-out']);
    editor.undo();
    expect(editor.settings?.nodes['heading.title']?.style?.transition).toBeUndefined();
  });

  it('moves the element’s values with a switch, as one undo step, and follows an undo', async () => {
    const { editor, view } = await mountPresetPanel(withStyle('hero', 'split', 'heading.title', { textColor: { base: 'neutral-800', hover: 'primary-500' }, scale: { hover: '105' } }), 'heading.title');
    view.setTab('hover');
    await nextTick();
    expect(pressed()).toBe('hover');
    await choiceButtons()[1]!.trigger('click');
    expect(editor.settings?.nodes['heading.title']?.style).toEqual({ textColor: { base: 'neutral-800', groupHover: 'primary-500' }, scale: { groupHover: '105' } });
    expect(view.state).toBe('groupHover');
    expect(pressed()).toBe('groupHover');
    expect(editor.undoLabel).toBe('Move hover values to groupHover');
    await choiceButtons()[0]!.trigger('click');
    expect(editor.settings?.nodes['heading.title']?.style).toEqual({ textColor: { base: 'neutral-800', hover: 'primary-500' }, scale: { hover: '105' } });
    expect(pressed()).toBe('hover');
    editor.undo();
    await nextTick();
    expect(pressed()).toBe('groupHover');
    editor.undo();
    await nextTick();
    expect(pressed()).toBe('hover');
    expect(editor.dirty).toBe(false);
  });

  it('shows The component for an element whose values use it', async () => {
    const { view } = await mountPresetPanel(withStyle('hero', 'split', 'heading.title', { textColor: { base: 'neutral-800', groupHover: 'white' } }), 'heading.title');
    view.setTab('hover');
    await nextTick();
    expect(view.state).toBe('groupHover');
    expect(pressed()).toBe('groupHover');
  });

  it('offers no choice on the root, in a section or in a style preset', async () => {
    for (const [component, handle, nodeId] of [
      ['hero', 'split', 'section'],
      ['section', 'vertical-none', 'heading.title'],
      ['button-style', 'primary', 'button'],
    ] as const) {
      const { view } = await mountPanel(component, handle, nodeId);
      view.setTab('hover');
      await nextTick();
      expect(view.state, `${component}/${nodeId}`).toBe('hover');
      expect(wrapper!.find('[data-fl-state-choice]').exists(), `${component}/${nodeId}`).toBe(false);
      wrapper!.unmount();
      wrapper = null;
    }
  });

  it('edits the component hover classes in the Advanced box without group-hover/fl:', async () => {
    const { editor, view } = await mountPanel('hero', 'split', 'heading.title');
    view.setTab('hover');
    await nextTick();
    await choiceButtons()[1]!.trigger('click');
    await openSection('advanced-hover');
    expect(section('advanced-hover').find('.fl-psec__label').text()).toBe('Advanced (component hover)');
    expect(section('advanced-hover').find('[data-fl-state-help]').text()).toContain('group-hover/fl:');
    await section('advanced-hover').find('textarea').setValue('text-white md:scale-110');
    expect(editor.settings?.nodes['heading.title']?.extra).toBe('group-hover/fl:text-white md:group-hover/fl:scale-110');
  });

  it('is disabled in read-only mode and still shows the state the values use', async () => {
    const { view } = await mountPresetPanel(withStyle('hero', 'split', 'heading.title', { opacity: { groupHover: '80' } }), 'heading.title', false);
    view.setTab('hover');
    await nextTick();
    expect(pressed()).toBe('groupHover');
    expect(choiceButtons().every((button) => button.attributes('disabled') !== undefined)).toBe(true);
  });
});

describe('PanelPane: the Active tab of a tabs component (docs/specs/TABS.md)', () => {
  it('offers Active on a tab and on what its tab holds, worded for the open tab and how to open another', async () => {
    const { view } = await mountPanel('tabs', 'underline', 'tab');
    // A tab is a <button>: it takes Focus and Pressed by its element, whatever its profile.
    expect(wrapper!.findAll('.fl-panel__state').map((button) => button.text())).toEqual(['Base', 'Hover', 'Active', 'Focus', 'Pressed']);
    await wrapper!.find('.fl-panel__state[data-state="active"]').trigger('click');
    expect(view.state).toBe('active');
    expect(wrapper!.find('[data-fl-state-note]').text()).toBe('Active values apply while this element is open; the preview shows them. Click a tab in the preview to open it.');
    expect(wrapper!.findAll('[data-fl-state-choice] [data-choice]').map((button) => button.text())).toEqual(['This element', 'Its tab']);
  });
});

describe('PanelPane: rows keep their props across a render that changes nothing', () => {
  it('passes the row models\' own values, not fresh ones, to the rows and the box and corner widgets', async () => {
    await mountPanel('hero', 'split', 'image');
    await openSection('border');
    await openSection('layout');
    const props = () => ({
      corners: wrapper!.findComponent(CornerRadius).props('groups'),
      group: wrapper!.findAllComponents(GroupRow).map((item) => item.props()),
    });
    const before = props();
    expect(before.group.length).toBeGreaterThan(0);
    await openSection('visibility');
    const after = props();
    expect(after.corners).toBe(before.corners);
    after.group.slice(0, before.group.length).forEach((rowProps, index) => {
      expect(rowProps.row).toBe(before.group[index]!.row);
      expect((rowProps.row as { custom: unknown }).custom).toBe((before.group[index]!.row as { custom: unknown }).custom);
    });
  });

  it('gives a padding row its box domain from the row model', async () => {
    await mountPanel('hero', 'split', 'section');
    await openSection('spacing');
    const box = wrapper!.findAllComponents(BoxModel).find((item) => item.attributes('data-domain') === 'padding')!;
    const before = box.props('domain');
    await openSection('visibility');
    expect(wrapper!.findAllComponents(BoxModel).find((item) => item.attributes('data-domain') === 'padding')!.props('domain')).toBe(before);
  });
});

describe('PanelPane: corner radius (P7)', () => {
  it('renders the radius groups as one corner widget and applies its edits as one change', async () => {
    const { editor } = await mountPanel('hero', 'split', 'image', true, ['border']);
    const corners = section('border').findComponent(CornerRadius);
    expect(corners.exists()).toBe(true);
    expect(rowGroups()).not.toContain('borderRadius');
    corners.vm.$emit('change', [
      { group: 'borderRadiusTopLeft', value: 'lg' },
      { group: 'borderRadiusBottomRight', value: 'lg' },
    ]);
    const style = editor.settings?.nodes.image?.style;
    expect([style?.borderRadiusTopLeft, style?.borderRadiusBottomRight]).toEqual(['lg', 'lg']);
    editor.undo();
    expect(editor.settings?.nodes.image?.style?.borderRadiusTopLeft).toBeUndefined();
  });
});

describe('PanelPane: exact values (I3b, docs/figma/I3B-EXACT-VALUES.md)', () => {
  /**
   * @pre the panel is mounted and group has a row with an exact-value input.
   * @post text is typed in that input and committed with Enter.
   */
  async function typeExact(group: string, text: string): Promise<void> {
    const input = row(group).get('input[data-control="custom-value"]');
    await input.trigger('focus');
    await input.setValue(text);
    await input.trigger('keydown', { key: 'Enter' });
    await nextTick();
  }

  it('applies an exact value as one command with undo, at the row scope, and labels it with its text', async () => {
    const { editor, view } = await mountPanel('hero', 'split', 'image', true, ['layout']);
    const before = editor.settings?.nodes.image?.style?.imageWidth;
    await typeExact('imageWidth', '547.50');
    expect(editor.settings?.nodes.image?.style?.imageWidth).toBe('547.5px');
    expect(editor.undoLabel).not.toBeNull();
    expect(row('imageWidth').find('[data-status="set"]').exists()).toBe(true);
    await row('imageWidth').get('[data-action="values"]').trigger('click');
    expect(row('imageWidth').get('.fl-prop__menu .fl-prop__item-value').text()).toBe('547.5px');
    expect(row('imageWidth').get('.fl-prop__class').text()).toBe('w-[547.5px]');
    editor.undo();
    expect(editor.settings?.nodes.image?.style?.imageWidth).toEqual(before);

    view.setBreakpoint('md');
    await nextTick();
    await typeExact('imageWidth', '320');
    expect(editor.settings?.nodes.image?.style?.imageWidth).toEqual(before === undefined ? { md: '320px' } : { base: before, md: '320px' });
  });

  it('sets a ratio line height and an em letter spacing on a heading', async () => {
    const { editor } = await mountPanel('hero', 'split', 'heading.title', true, ['typography']);
    await typeExact('lineHeight', '1.10');
    await typeExact('letterSpacing', '-0.020');
    expect(editor.settings?.nodes['heading.title']?.style?.lineHeight).toBe('1.1');
    expect(editor.settings?.nodes['heading.title']?.style?.letterSpacing).toBe('-0.02em');
  });

  it('sets an exact radius through the corner widget', async () => {
    const { editor } = await mountPanel('hero', 'split', 'image', true, ['border']);
    const input = section('border').findComponent(CornerRadius).get('input[data-control="custom-value"]');
    await input.trigger('focus');
    await input.setValue('12');
    await input.trigger('keydown', { key: 'Enter' });
    expect(editor.settings?.nodes.image?.style?.borderRadius).toBe('12px');
  });

  it('offers no exact value in read-only mode', async () => {
    await mountPanel('hero', 'split', 'image', false, ['layout']);
    expect(row('imageWidth').get('input[data-control="custom-value"]').attributes('disabled')).toBeDefined();
  });
});

describe('PanelPane: inactive, gates and style references (§0.2.2, E13, E52, E53)', () => {
  it('lists a value the element does not take under Inactive and clears it', async () => {
    const { editor } = await mountPresetPanel(withStyle(shipped('hero', 'split'), 'image', { gridCols: '2' }), 'image');
    expect(rowGroups()).not.toContain('gridCols');
    await openSection('inactive');
    expect(section('inactive').find('[data-inactive="gridCols"]').text()).toContain('Base: ');
    await section('inactive').find('[data-action="clear-inactive"]').trigger('click');
    expect(editor.settings?.nodes.image?.style?.gridCols).toBeUndefined();
    expect(section('inactive').exists()).toBe(false);
  });

  it('clears every entry of an inactive value in one undo step', async () => {
    const preset = shipped('hero', 'split');
    const nodes = preset.settings.nodes;
    const gridCols = { base: '2', md: '3', lg: '4' };
    const { editor } = await mountPresetPanel({ ...preset, settings: { ...preset.settings, nodes: { ...nodes, image: { ...nodes.image, style: { ...nodes.image?.style, gridCols } } } } }, 'image');
    await openSection('inactive');
    await section('inactive').find('[data-action="clear-inactive"]').trigger('click');
    expect(editor.settings?.nodes.image?.style?.gridCols).toBeUndefined();
    expect(editor.undoLabel).toBe('Clear gridCols');
    expect(editor.undo()).toBe(true);
    expect(editor.settings?.nodes.image?.style?.gridCols).toEqual(gridCols);
    expect(editor.canUndo).toBe(false);
  });

  it('says why an element is hidden at the breakpoint, selects the hidden ancestor and shows it there (E13, P8)', async () => {
    const { editor } = await mountPresetPanel(withHidden(shipped('hero', 'split'), ['imageCol']), 'image');
    const inside = wrapper!.find('[data-fl-hidden]');
    expect(inside.text()).toContain('inside “Image column”');
    await inside.find('[data-action="select-hidden"]').trigger('click');
    expect(editor.selection).toBe('imageCol');
    await nextTick();
    const own = wrapper!.find('[data-fl-hidden]');
    expect(own.text()).toContain('hidden on mobile');
    await own.find('[data-action="show-here"]').trigger('click');
    expect(editor.settings?.nodes.imageCol?.style?.visibility).toEqual({ sm: 'hidden' });
    expect(wrapper!.find('[data-fl-hidden]').exists()).toBe(false);
  });

  it('picks the node style and hides the appearance groups it replaces (E52, E53)', async () => {
    const { editor } = await mountPanel('hero', 'split', 'button', true, ['style', 'button']);
    expect(wrapper!.find('[data-fl-style-note]').exists()).toBe(true);
    expect(rowGroups()).not.toContain('buttonVariant');
    expect(rowGroups()).not.toContain('borderColor');
    expect(rowGroups()).toContain('buttonWidth');
    const picker = wrapper!.findAllComponents(StylePicker).find((item) => item.element.closest('[data-section="style"]') !== null)!;
    expect(picker.props('components')).toEqual(['button-style', 'link-style']);
    expect(picker.props('value')).toBe(editor.settings?.nodes.button?.ref);
    picker.vm.$emit('change', null);
    expect(editor.settings?.nodes.button?.ref).toBeUndefined();
    await nextTick();
    expect(wrapper!.find('[data-fl-style-note]').text()).toContain('default style');
    expect(rowGroups()).not.toContain('borderColor');
  });

  it('shows the hover style a breakpoint inherits, where «Keep its own style» stores an override (P10)', async () => {
    const split = shipped('hero', 'split');
    const own = split.settings.nodes.button?.ref as string;
    const hovered = shippedPresets.find((preset) => preset.component === 'button-style' && preset.uid !== own)!.uid;
    const preset = { ...split, settings: { ...split.settings, nodes: { ...split.settings.nodes, button: { ...split.settings.nodes.button, stateRefs: { groupHover: hovered } } } } };
    const { editor, view } = await mountPresetPanel(preset, 'button');
    view.setTab('hover');
    view.setState('groupHover');
    view.setBreakpoint('md');
    await nextTick();
    await openSection('style');
    const picker = () => wrapper!.findAllComponents(StylePicker).find((item) => item.attributes('data-fl-state-ref') !== undefined)!;
    expect(picker().props('value'), 'the base hover style applies at md').toBe(hovered);
    picker().vm.$emit('change', null);
    expect(editor.settings?.nodes.button?.stateRefs).toEqual({ groupHover: hovered, 'md:groupHover': own });
    await nextTick();
    expect(picker().props('value'), 'its own style shows as kept').toBeNull();
    view.setBreakpoint('lg');
    await nextTick();
    expect(picker().props('value'), 'lg inherits the kept style').toBeNull();
    picker().vm.$emit('change', null);
    expect(editor.settings?.nodes.button?.stateRefs, 'nothing to override at lg').toEqual({ groupHover: hovered, 'md:groupHover': own });
    view.setBreakpoint('base');
    await nextTick();
    picker().vm.$emit('change', null);
    expect(editor.settings?.nodes.button?.stateRefs).toEqual({ 'md:groupHover': own });
  });

  it('shows the appearance groups when no style applies', async () => {
    const { boot } = await mountPanel('hero', 'split', 'button', true, ['button']);
    boot.setPresets('button-style', []);
    boot.setPresets('link-style', []);
    await nextTick();
    expect(rowGroups()).toContain('borderColor');
    expect(wrapper!.find('[data-fl-style-note]').exists()).toBe(false);
  });
});

describe('PanelPane: toggles, options, refs and assets (E50, E51, E54, E57, Q20, Q21)', () => {
  it('renders the scroll distances on the nav root, whose scroll looks are its values, and the dropdown\'s open trigger on the dropdown', async () => {
    const { editor } = await mountPanel('nav', 'links-center', 'nav');
    await openSection('interactions');
    expect(section('interactions').findAll('[data-toggle]')).toHaveLength(0);
    expect(section('interactions').findAll('[data-option]').map((item) => item.attributes('data-option'))).toEqual(['scrolledAfter', 'hideAfter']);
    editor.select('dropdown');
    await nextTick();
    await openSection('interactions');
    const interactions = section('interactions');
    expect(interactions.findAll('[data-toggle]')).toHaveLength(0);
    expect(interactions.findAll('[data-option]').map((item) => item.attributes('data-option'))).toEqual(['openMode']);
    await interactions.find('[data-option="openMode"] [data-value="click"]').trigger('click');
    expect(editor.settings?.options.openMode).toBe('click');
    expect(interactions.find('[data-option="openMode"] [data-value="click"]').attributes('aria-pressed')).toBe('true');
  });

  it('picks the testimonials card preset on the section and the card holders, with an edit link (E54, §0.2.9, P8)', async () => {
    const { editor } = await mountPanel('testimonials', 'grid', 'heading');
    expect(section('ref-card').exists()).toBe(false);
    editor.select('section');
    await nextTick();
    await openSection('ref-card');
    const picker = wrapper!.findAllComponents(StylePicker).find((item) => item.element.closest('[data-section="ref-card"]') !== null)!;
    expect(picker.props('components')).toEqual(['testimonials-card']);
    expect(picker.props('value')).toBe(editor.settings?.refs.card);
    picker.vm.$emit('change', null);
    expect(editor.settings?.refs.card).toBeUndefined();
  });

  it('offers the preview samples, clearly preview-only, and hints at a missing one', async () => {
    const { editor } = await mountPanel('hero', 'centered', 'image');
    expect(wrapper!.find('[data-fl-sample-hint]').text()).toContain('Visual');
    await wrapper!.find('[data-fl-sample-hint] button').trigger('click');
    expect(section('preview-content').find('button[aria-expanded]').attributes('aria-expanded')).toBe('true');
    expect(section('preview-content').text()).toContain('Preview only');
    const pickers = wrapper!.findAllComponents(AssetPicker).filter((picker) => picker.element.closest('[data-section="preview-content"]') !== null);
    expect(pickers.map((picker) => picker.attributes('data-sample'))).toEqual(['background', 'visual']);
    expect(pickers[1]!.props('label')).toBe('Visual (this element)');
    pickers[1]!.vm.$emit('change', UID);
    expect(editor.settings?.samples.visual).toBe(UID);
  });

  it('offers a form sample as the forms plugin\'s forms, «First form» by default, and hints at nothing missing', async () => {
    const forms = [
      { handle: 'contact', name: 'Contact' },
      { handle: 'newsletter', name: 'Newsletter' },
    ];
    const { editor } = await mountPresetPanel(shipped('form', 'stacked'), 'form', true, ['preview-content'], { forms });
    const select = () => section('preview-content').find('[data-sample="form"]');
    expect(wrapper!.find('[data-fl-sample-hint]').exists()).toBe(false);
    expect(section('preview-content').find('[data-sample="form"] label').text()).toBe('Form (this element)');
    expect((await menuRows(select())).map((row) => row.text)).toEqual(['First form', 'Contact', 'Newsletter']);
    expect(menuValue(select())).toBeNull();
    await pickMenu(select(), 'newsletter');
    expect(editor.settings?.samples.form).toBe('newsletter');
    await pickMenu(select(), null);
    expect(editor.settings?.samples.form).toBeUndefined();
  });

  it('names a stored form sample the forms plugin has no form for, as the Form field does', async () => {
    const preset = shipped('form', 'stacked');
    await mountPresetPanel({ ...preset, settings: { ...preset.settings, samples: { form: 'gone' } } }, 'form.input', true, ['preview-content'], {
      forms: [{ handle: 'contact', name: 'Contact' }],
    });
    const select = section('preview-content').find('[data-sample="form"]');
    expect(section('preview-content').find('[data-sample="form"] label').text()).toBe('Form');
    expect(menuValue(select)).toBe('gone');
    expect((await menuRows(select)).map((row) => row.text)).toEqual(['First form', 'Form not found (gone)', 'Contact']);
  });

  it('offers the background image in Base and the hover image in the Hover tab, both in Background (E57, N16, P7)', async () => {
    const { editor, view } = await mountPanel('section', 'vertical-none', 'content', true, ['background']);
    const pickers = () => wrapper!.findAllComponents(AssetPicker);
    const image = pickers().find((picker) => picker.attributes('data-bg') === 'image');
    expect(pickers().some((picker) => picker.attributes('data-bg') === 'hover')).toBe(false);
    expect(image?.element.closest('[data-section="background"]')).not.toBeNull();
    expect(image?.props('value')).toBeNull();
    image!.vm.$emit('change', UID, 'content');
    expect(editor.settings?.nodes.content?.bg).toEqual({ image: UID, hover: editor.settings?.nodes.content?.bg?.hover });
    view.setState('hover');
    await nextTick();
    await openSection('background');
    const hover = pickers().find((picker) => picker.attributes('data-bg') === 'hover');
    expect(hover?.element.closest('[data-section="background"]')).not.toBeNull();
    expect(hover?.props('value')).toBe(editor.settings?.nodes.content?.bg?.hover);
    expect(pickers().some((picker) => picker.attributes('data-bg') === 'image')).toBe(false);
  });

  it('sets a picked background on the element it was opened for, while another one got selected (E57)', async () => {
    const { editor, boot } = await mountPanel('faqs', 'accordion', 'section', true, ['background']);
    let pick: () => void = () => undefined;
    (globalThis as { Craft?: unknown }).Craft = { createElementSelectorModal: (_type: string, settings: ElementSelectorSettings) => (pick = () => settings.onSelect([{ id: 42 }])) };
    vi.spyOn(boot.api(), 'asset').mockResolvedValue({ ok: true, data: { uid: UID, url: '/a.jpg', thumbUrl: null, title: 'Picked', kind: 'image', width: null, height: null }, warnings: [] });
    const image = () => wrapper!.findAllComponents(AssetPicker).find((picker) => picker.attributes('data-bg') === 'image');
    try {
      await image()!.find('[data-action="choose"]').trigger('click');
      editor.select('heading');
      await nextTick();
      await openSection('background');
      expect(image(), 'the newly selected element has a background picker too').toBeDefined();
      pick();
      for (let tick = 0; tick < 5; tick++) {
        await nextTick();
      }
      expect(editor.settings?.nodes.section?.bg?.image).toBe(UID);
      expect(editor.settings?.nodes.heading?.bg?.image).toBeUndefined();
    } finally {
      delete (globalThis as { Craft?: unknown }).Craft;
    }
  });
});

describe('PanelPane: read-only (N6)', () => {
  it('disables every control and hides the clear actions', async () => {
    await mountPresetPanel(withStyle(shipped('hero', 'split'), 'image', { gridCols: '2' }), 'image', false, ['layout', 'border', 'visibility', 'advanced']);
    expect(wrapper!.findAllComponents(GroupRow).every((item) => item.props('disabled') === true)).toBe(true);
    await openSection('inactive');
    expect(wrapper!.find('[data-action="clear-inactive"]').exists()).toBe(false);
    expect(wrapper!.findAll('[role="switch"]').every((toggle) => toggle.attributes('disabled') !== undefined)).toBe(true);
    expect(wrapper!.findAll('.fl-vis__chip').length).toBe(5);
    expect(wrapper!.findAll('.fl-vis__chip').every((chip) => chip.attributes('disabled') !== undefined)).toBe(true);
    expect(wrapper!.findComponent(AdvancedBox).props('disabled')).toBe(true);
    expect(wrapper!.find('textarea').attributes('readonly')).toBeDefined();
  });
});

describe('the HTML tag (P12)', () => {
  it('offers a text the heading levels and the paragraph, the manifest\'s as the default, and stores a choice', async () => {
    const { editor } = await mountPanel('hero', 'split', 'heading.title', true, ['tag']);
    const section = wrapper!.find('[data-section="tag"]');
    const select = () => section.find('[data-fl-tag-choice]');

    expect(section.exists()).toBe(true);
    expect(menuValue(select())).toBe('h1');
    expect((await menuRows(select())).map((row) => row.text)).toEqual([
      'Heading 1 (H1) · default', 'Heading 2 (H2)', 'Heading 3 (H3)', 'Heading 4 (H4)', 'Heading 5 (H5)', 'Heading 6 (H6)', 'Paragraph (P)',
    ]);
    expect(section.text()).toContain('Title tag');
    await pickMenu(select(), 'h2');
    expect(editor.settings?.nodes['heading.title']?.tag).toBe('h2');
    expect(wrapper!.find('[data-fl-node-tag]').text()).toBe('h2');
    await pickMenu(select(), 'h1');
    expect(editor.settings?.nodes['heading.title']?.tag).toBeUndefined();
  });

  it('offers no tag to a rich text, and no block note on a text that is not the main heading', async () => {
    await mountPanel('hero', 'split', 'heading.description');
    expect(wrapper!.find('[data-section="tag"]').exists()).toBe(false);
    wrapper!.unmount();
    wrapper = null;
    await mountPanel('hero', 'split', 'heading.subtitle', true, ['tag']);
    expect(wrapper!.find('[data-section="tag"]').exists()).toBe(true);
    expect(wrapper!.find('[data-section="tag"]').text()).not.toContain('Title tag');
  });
});

describe('PanelPane: Motion (docs/specs/MOTION.md)', () => {
  it('offers the Brand\'s motions in the Motion section and plays the element\'s motion again in the preview', async () => {
    const preset = shipped('hero', 'split');
    const title = preset.settings.nodes['heading.title'] ?? {};
    const { view } = await mountPresetPanel({ ...preset, settings: { ...preset.settings, nodes: { ...preset.settings.nodes, 'heading.title': { ...title, style: { ...title.style, motion: 'fade-in' } } } } }, 'heading.title', true, ['motion']);
    const motion = section('motion');

    expect(motion.exists()).toBe(true);
    expect(motion.find('[data-fl-play-motion]').text()).toBe('Play the motion');
    await motion.find('[data-fl-play-motion]').trigger('click');
    expect(view.replay).toEqual({ nodeId: 'heading.title', n: 1 });
    await motion.find('[data-fl-play-motion]').trigger('click');
    expect(view.replay?.n).toBe(2);
  });

  it('says «All sizes» once for a section whose every row applies at every size, not on each row (2026-11-28)', async () => {
    const { view } = await mountPanel('form', 'stacked', 'form', true, ['form-theme']);
    view.setBreakpoint('lg');
    await nextTick();
    const theme = section('form-theme');

    expect(theme.findAll('[data-section-all-sizes]')).toHaveLength(1);
    expect(theme.findAll('.fl-prop__note').filter((note) => note.text() === 'All sizes')).toHaveLength(0);
  });

  it('heads each run of a long section, and folds a developer\'s properties under «More», open while one holds a value (2026-11-28)', async () => {
    await mountPanel('hero', 'split', 'content', true, ['typography', 'layout']);
    const typography = section('typography');
    expect(typography.findAll('[data-run]').map((run) => run.text())).toEqual(expect.arrayContaining(['Text flow']));
    expect(typography.get('[data-run="Text flow"]').element.tagName).toBe('H4');

    const layout = section('layout');
    const more = layout.get('[data-section-more]');
    expect(more.attributes('aria-expanded')).toBe('false');
    expect(layout.find('[data-group="contain"]').exists()).toBe(false);
    await more.trigger('click');
    expect(layout.get('[data-section-more]').attributes('aria-expanded')).toBe('true');
    expect(layout.find('[data-group="contain"]').exists()).toBe(true);
  });

  it('opens «More» on an element that already sets a developer\'s property', async () => {
    const preset = shipped('hero', 'split');
    const content = preset.settings.nodes.content ?? {};
    await mountPresetPanel({ ...preset, settings: { ...preset.settings, nodes: { ...preset.settings.nodes, content: { ...content, style: { ...content.style, contain: 'layout' } } } } }, 'content', true, ['layout']);
    expect(section('layout').get('[data-section-more]').attributes('aria-expanded')).toBe('true');
    expect(section('layout').find('[data-group="contain"]').exists()).toBe(true);
  });

  it('shows the motion\'s timing and «Play the motion» only while the element plays a motion (2026-11-28)', async () => {
    await mountPanel('hero', 'split', 'heading.title', true, ['motion']);
    const motion = section('motion');

    expect(motion.find('[data-fl-play-motion]').exists()).toBe(false);
    expect(motion.find('[data-group="motion"]').exists()).toBe(true);
    for (const group of ['motionTrigger', 'motionDuration', 'motionDelay', 'motionEase', 'motionIterations', 'motionStagger']) {
      expect(motion.find(`[data-group="${group}"]`).exists(), group).toBe(false);
    }
  });

  it('hides the motion\'s timing while it plays With the scroll, which the scroll drives (#369)', async () => {
    const preset = shipped('hero', 'split');
    const title = preset.settings.nodes['heading.title'] ?? {};
    const playing = (plays: string): typeof preset => ({ ...preset, settings: { ...preset.settings, nodes: { ...preset.settings.nodes, 'heading.title': { ...title, style: { ...title.style, motion: 'parallax-10', motionTrigger: plays } } } } });

    await mountPresetPanel(playing('scroll'), 'heading.title', true, ['motion']);
    expect(section('motion').find('[data-group="motionTrigger"]').exists()).toBe(true);
    for (const group of ['motionDuration', 'motionDelay', 'motionEase', 'motionIterations', 'motionStagger']) {
      expect(section('motion').find(`[data-group="${group}"]`).exists(), group).toBe(false);
    }

    wrapper!.unmount();
    await mountPresetPanel(playing('view'), 'heading.title', true, ['motion']);
    for (const group of ['motionDuration', 'motionDelay', 'motionEase', 'motionIterations', 'motionStagger']) {
      expect(section('motion').find(`[data-group="${group}"]`).exists(), group).toBe(true);
    }
  });

  it('warns in Motion when a box around a motion With the scroll takes the scroll it follows, and selects that box (#369)', async () => {
    const card = shipped('content', 'card');
    const image = card.settings.nodes['image'] ?? {};
    const parallax = { ...card, settings: { ...card.settings, nodes: { ...card.settings.nodes, image: { ...image, style: { ...image.style, motion: 'parallax-10', motionTrigger: 'scroll' } } } } };

    const { editor, boot } = await mountPresetPanel(parallax, 'image', true, ['motion']);
    const notice = section('motion').find('[data-fl-scroll-box]');
    expect(notice.exists()).toBe(true);
    expect(notice.text()).toContain(`“${boot.node('grid')?.label}”`);
    expect(notice.text()).toContain('Set its Overflow to Clip');
    await notice.find('button').trigger('click');
    expect(editor.selection).toBe('grid');

    editor.select('image');
    editor.execute(setStyle('grid', 'overflow', { bp: 'base', state: null }, 'clip'));
    await nextTick();
    expect(section('motion').find('[data-fl-scroll-box]').exists()).toBe(false);
  });
});


describe('PanelPane: the search box (roadmap #245)', () => {
  /**
   * @pre the panel is mounted with an element selected.
   * @post The search box holds text.
   */
  async function search(text: string): Promise<void> {
    await wrapper!.find('[data-fl-panel-search] input').setValue(text);
  }

  /**
   * @pre the panel is mounted.
   * @post Returns the ids of the sections shown, in order.
   */
  function sectionIds(): string[] {
    return wrapper!.findAll('[data-section]').map((item) => item.attributes('data-section')!);
  }

  /**
   * @pre the panel is mounted.
   * @post Returns the labels of the group rows shown.
   */
  function rowLabels(): string[] {
    return wrapper!.findAllComponents(GroupRow).map((item) => item.props('row').label as string);
  }

  it('narrows the sections to the properties its words find, open, and gives the panel back as it was once Escape clears it', async () => {
    await mountPanel('hero', 'split', 'heading.title', true, ['typography']);
    const before = sectionIds();
    expect(before).toEqual(expect.arrayContaining(['tag', 'typography', `advanced`]));
    await search('colour');
    expect(sectionIds().length).toBeGreaterThan(0);
    expect(sectionIds()).not.toEqual(expect.arrayContaining(['tag']));
    expect(sectionIds()).not.toContain('advanced');
    expect(wrapper!.findAll('.fl-psec__head').every((head) => head.attributes('aria-expanded') === 'true')).toBe(true);
    expect(rowLabels()).toContain('Text color');
    expect(rowLabels().every((label) => /colou?r/i.test(label))).toBe(true);
    expect(wrapper!.find('[data-fl-panel-search] [role="status"]').text()).toBe(`${rowLabels().length} properties`);

    await wrapper!.find('[data-fl-panel-search] input').trigger('keydown', { key: 'Escape' });
    expect((wrapper!.find('[data-fl-panel-search] input').element as HTMLInputElement).value).toBe('');
    expect(sectionIds()).toEqual(before);
    expect(section('typography').find('button[aria-expanded]').attributes('aria-expanded')).toBe('true');
    expect(sectionIds().filter((id) => id !== 'typography').every((id) => section(id).find('button[aria-expanded]').attributes('aria-expanded') === 'false')).toBe(true);
  });

  it('finds the padding of a container as its box row, keeps a section collapsed by hand for that search only, and keeps the words across elements', async () => {
    const { editor } = await mountPanel('hero', 'split', 'content');
    await search('padding');
    expect(sectionIds()).toEqual(['spacing']);
    expect(wrapper!.findAllComponents(BoxModel).map((box) => box.props('domain').domain)).toEqual(['padding']);
    expect(rowLabels().every((label) => /padding/i.test(label))).toBe(true);
    await section('spacing').find('button[aria-expanded]').trigger('click');
    expect(section('spacing').find('button[aria-expanded]').attributes('aria-expanded')).toBe('false');
    await search('paddin');
    expect(section('spacing').find('button[aria-expanded]').attributes('aria-expanded')).toBe('true');
    editor.select('heading.title');
    await nextTick();
    expect((wrapper!.find('[data-fl-panel-search] input').element as HTMLInputElement).value).toBe('paddin');
    await search('');
    expect(sectionIds().every((id) => section(id).find('button[aria-expanded]').attributes('aria-expanded') === 'false')).toBe(true);
  });

  it('unfolds a developer’s property it finds, with no More', async () => {
    await mountPanel('hero', 'split', 'content');
    await search('will change');
    expect(rowLabels()).toEqual(['Will change']);
    expect(wrapper!.find('[data-section-more]').exists()).toBe(false);
  });

  it('says when no property matches, and which ones the element’s style preset sets', async () => {
    await mountPanel('hero', 'split', 'heading.title');
    await search('zebra');
    expect(sectionIds()).toEqual([]);
    expect(wrapper!.find('[data-fl-empty="search"]').text()).toBe('No property matches “zebra”.');
    expect(wrapper!.find('[data-fl-panel-search] [role="status"]').text()).toBe('0 properties');

    wrapper!.unmount();
    await mountPanel('hero', 'split', 'button');
    await search('background color');
    expect(wrapper!.find('[data-fl-search-preset]').text()).toBe('Set by its style preset: Background color.');
    expect(rowLabels()).not.toContain('Background color');
  });

  it('searches in read-only mode too, where the controls it finds stay disabled', async () => {
    await mountPanel('hero', 'split', 'heading.title', false);
    expect(wrapper!.find('[data-fl-panel-search] input').attributes('disabled')).toBeUndefined();
    await search('text color');
    expect(rowLabels()).toEqual(['Text color']);
    expect(row('textColor').props('disabled')).toBe(true);
  });
});

describe('PanelPane: Essential vs Advanced mode and explicit Hover trigger (Track 2C-2)', () => {
  it('defaults to essential mode, hides advanced sections behind a clickable badge, and persists toggling to localStorage', async () => {
    const preset = withStyle(shipped('hero', 'split'), 'content', { opacity: '50' });
    const stores = setupStores(preset, fakeServer(), { canEdit: true });
    stores.editor.select('content');
    wrapper = mount(PanelPane, { global: { plugins: [getActivePinia()!] }, attachTo: document.body });
    await nextTick();

    expect(stores.view.panelDepth).toBe('essential');
    expect(section('layout').exists()).toBe(true);
    expect(section('effects').exists()).toBe(false);
    expect(section('visibility').exists()).toBe(false);
    expect(section('advanced').exists()).toBe(false);

    const badge = wrapper.find('[data-fl-advanced-badge]');
    expect(badge.exists()).toBe(true);
    expect(badge.text()).toContain('advanced setting');

    await badge.trigger('click');
    await nextTick();

    expect(stores.view.panelDepth).toBe('advanced');
    expect(localStorage.getItem('fl-editor-panel-depth')).toBe('advanced');
    expect(section('effects').exists()).toBe(true);
    expect(section('advanced').exists()).toBe(true);
    expect(wrapper.find('[data-fl-advanced-badge]').exists()).toBe(false);
  });

  it('still surfaces advanced properties when searching in essential mode', async () => {
    await mountPresetPanel(shipped('hero', 'split'), 'content', true, [], {}, 'essential');
    const input = wrapper!.find('[data-fl-panel-search] input');
    await input.setValue('will change');
    await nextTick();

    expect(wrapper!.findAllComponents(GroupRow).map((item) => item.props('row').label)).toEqual(['Will change']);
  });

  it('shows the active Hover trigger explicitly and notices automatic trigger switches between nodes', async () => {
    const preset = shipped('cta', 'text-center');
    const { editor, view } = await mountPresetPanel(preset, 'heading.title', true, [], {}, 'essential');
    await wrapper!.find('[data-fl-state-tabs] [data-state="hover"]').trigger('click');
    await nextTick();

    expect(wrapper!.find('[data-fl-hover-trigger]').text()).toContain('This element');
    expect(wrapper!.find('[data-fl-trigger-switched]').exists()).toBe(false);

    // Switch heading.title to groupHover, then select another node whose hover stays on 'hover'.
    view.setState('groupHover');
    await nextTick();
    expect(wrapper!.find('[data-fl-hover-trigger]').text()).toContain('The component');

    const altNode = 'heading.description';
    expect(preset.settings.nodes[altNode]).toBeDefined();
    editor.select(altNode);
    await nextTick();
    expect(view.state).toBe('hover');
    expect(wrapper!.find('[data-fl-trigger-switched]').exists()).toBe(true);
    expect(wrapper!.find('[data-fl-trigger-switched]').text()).toContain('This element');
  });
});
