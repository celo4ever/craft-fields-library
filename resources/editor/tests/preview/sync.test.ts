// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope, nextTick, type EffectScope } from 'vue';
import { flushPromises } from '@vue/test-utils';
import { setSample, setStyle } from '../../src/commands/factories';
import { variantNodes } from '../../src/core/manifest';
import { compileNodeClasses } from '../../src/core/styleRefs';
import { RENDER_DEBOUNCE_MS, READY_TIMEOUT_MS, forceTarget, usePreviewSync, type PreviewSync } from '../../src/preview/usePreviewSync';
import { FrameChannel, createFakeFrame, type FakeFrame } from '../../src/protocol';
import type { Bootstrap } from '../../src/types/api';
import type { Preset } from '../../src/types/preset';
import type { ParentMessage } from '../../src/types/protocol';
import { manifest, registry, shipped, shippedPresets, withPlainNode } from '../core/support';
import { fakeServer, setupStores, type FakeServer, type ServerRequest } from '../store/helpers';
import { render } from '../frame/support';
import { useStructureStore } from '../../src/structure/store';
import { structureBoot } from '../structure/support';

const ORIGIN = 'https://cp.test';
const BASE = { bp: 'base', state: null } as const;
const split = shipped('hero', 'split');
// Two asset uids for the hero 'visual' sample: a sample change is a render-only change (P4 §4.4).
const SAMPLE_A = '11111111-1111-4111-8111-111111111111';
const SAMPLE_B = '22222222-2222-4222-8222-222222222222';

let scope: EffectScope | null = null;
let channel: FrameChannel | null = null;

/**
 * @pre none.
 * @post Returns the fake server's answer: shipped presets for preset lists, html for previews.
 */
function answers(html: () => string = () => render('hero-split').html): (req: ServerRequest) => [number, unknown] {
  return (req) => {
    if (req.url.includes('format=json')) {
      return [200, { ok: true, data: { html: html(), notes: [] } }];
    }
    const component = new URL(req.url).searchParams.get('component');
    if (component !== null) {
      return [200, { ok: true, data: shippedPresets.filter((preset) => preset.component === component) }];
    }
    return [200, { ok: true, data: [] }];
  };
}

/**
 * @pre preset is a shipped preset.
 * @post Returns the stores, a fake frame on a real FrameChannel, and the sync running in an effect scope.
 */
function setup(preset: Preset = split, server: FakeServer = fakeServer(answers()), overrides: Partial<Bootstrap> = {}) {
  const stores = setupStores(preset, server, overrides);
  const fake = createFakeFrame(window, ORIGIN);
  channel = new FrameChannel({ host: window, target: () => fake.window, origin: ORIGIN });
  scope = effectScope();
  const warn = vi.fn();
  const activeChannel = channel;
  const sync = scope.run(() => usePreviewSync({ channel: activeChannel, warn, reconcileCheck: true })) as PreviewSync;
  return { ...stores, fake, sync, warn, server };
}

/**
 * @pre none.
 * @post Returns the preview requests the server saw.
 */
function previews(server: FakeServer): ServerRequest[] {
  return server.requests.filter((req) => req.url.includes('format=json'));
}

/**
 * @pre none.
 * @post Returns the parent messages of one type the fake frame received.
 */
function sent<T extends ParentMessage['type']>(fake: FakeFrame, type: T): Array<Extract<ParentMessage, { type: T }>> {
  return fake.received().filter((m): m is Extract<ParentMessage, { type: T }> => m.type === type);
}

/**
 * @pre none.
 * @post Timers advanced by ms and pending promises settled.
 */
async function advance(ms: number): Promise<void> {
  await vi.advanceTimersByTimeAsync(ms);
  await flushPromises();
}

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
});

afterEach(() => {
  scope?.stop();
  scope = null;
  channel?.dispose();
  channel = null;
  vi.useRealTimers();
});

describe('first load (E61)', () => {
  it('loads the saved preset with the editor bridge, and the repeat and states of the view', () => {
    const { sync } = setup();
    expect(sync.initialSrc).toBe(`https://cp.test/admin/fields-library/preview/${split.uid}?editor=1`);
    const columns = setup(shipped('columns', 'feature-grid'));
    expect(columns.sync.initialSrc).toBe(`https://cp.test/admin/fields-library/preview/${shipped('columns', 'feature-grid').uid}?editor=1&repeat=4`);
  });

  it('sends nothing before ready, then the whole view state; no render while the frame is current (E48)', async () => {
    const { fake, sync, server, editor, view } = setup();
    editor.select('content');
    view.setHover('image');
    await nextTick();
    expect(fake.received()).toEqual([]);
    fake.emit({ type: 'ready', height: 640 });
    expect(sync.ready.value).toBe(true);
    expect(sync.contentHeight.value).toBe(640);
    expect(fake.received().map((m) => m.type)).toEqual(['annotations', 'outline', 'outline', 'spacing', 'states', 'force']);
    expect(sent(fake, 'outline')).toEqual([
      { v: 1, type: 'outline', nodeId: 'content', mode: 'select' },
      { v: 1, type: 'outline', nodeId: 'image', mode: 'hover' },
    ]);
    await advance(RENDER_DEBOUNCE_MS * 2);
    expect(previews(server)).toHaveLength(0);
  });

  it('renders at once on ready when the working settings differ from the saved ones', async () => {
    const { fake, editor, server } = setup();
    editor.execute(setSample('visual', SAMPLE_A));
    fake.emit({ type: 'ready', height: 640 });
    await flushPromises();
    expect(previews(server)).toHaveLength(1);
    expect(sent(fake, 'replace')).toHaveLength(1);
  });

  it('reports a frame that never says ready (Q29)', async () => {
    const { sync } = setup();
    sync.frameLoaded();
    await advance(READY_TIMEOUT_MS - 1);
    expect(sync.problems.value).toEqual([]);
    await advance(1);
    expect(sync.problems.value.map((p) => p.source)).toEqual(['frame']);
  });
});

describe('path choice (§4.4)', () => {
  it('patches a style change at once with the TS-compiled classes, then reconciles with a server render', async () => {
    const { fake, editor, boot, server } = setup();
    fake.emit({ type: 'ready', height: 640 });
    editor.execute(setStyle('content', 'bgColor', BASE, 'white'));
    await flushPromises();
    const patches = sent(fake, 'patch');
    expect(patches).toHaveLength(1);
    const node = boot.node('content');
    const expected = compileNodeClasses(node!, editor.settings!, { registry: boot.registry, presets: boot.allPresets, firstNodeId: boot.firstNodeId });
    expect(patches[0]?.nodes).toEqual({ content: expected.ok ? expected.classes : '' });
    expect(patches[0]?.nodes.content).toContain('bg-white');
    expect(previews(server)).toHaveLength(0);
    await advance(RENDER_DEBOUNCE_MS);
    expect(previews(server)).toHaveLength(1);
    expect(previews(server)[0]?.body).toMatchObject({ component: 'hero', variant: 'default', presetUid: split.uid, repeat: null, states: [] });
    expect(sent(fake, 'replace')).toHaveLength(1);
  });

  it('resolves style refs before patching (the link-style preset of the hero button)', async () => {
    const { fake, editor } = setup();
    fake.emit({ type: 'ready', height: 640 });
    editor.execute(setStyle('button', 'buttonWidth', BASE, 'full'));
    await flushPromises();
    const classes = sent(fake, 'patch')[0]?.nodes.button ?? '';
    const node = variantNodes(manifest('hero'), 'default').find((n) => n.id === 'button');
    const expected = compileNodeClasses(node!, editor.settings!, {
      registry,
      presets: shippedPresets,
      firstNodeId: (c, v) => variantNodes(manifest(c), v)[0]?.id ?? null,
    });
    expect(expected.ok && classes).toBe(expected.ok ? expected.classes : false);
    expect(classes).toContain('w-full');
    expect(classes).toContain('underline');
  });

  it('takes the server path only for render effects: a sample never patches', async () => {
    const { fake, editor, server } = setup();
    fake.emit({ type: 'ready', height: 640 });
    editor.execute(setSample('visual', SAMPLE_A));
    await flushPromises();
    expect(sent(fake, 'patch')).toHaveLength(0);
    await advance(RENDER_DEBOUNCE_MS);
    expect(previews(server)).toHaveLength(1);
    expect((previews(server)[0]?.body?.settings as { samples: Record<string, string> }).samples.visual).toBe(SAMPLE_A);
  });

  it('never patches a server node (manifest editor.serverNodes, PV5)', async () => {
    const blog = shipped('entries', 'blog-cards');
    const { fake, editor, server } = setup(blog, fakeServer(answers(() => render('entries-blog').html)));
    fake.emit({ type: 'ready', height: 640 });
    editor.execute(setStyle('button', 'buttonWidth', BASE, 'full'));
    editor.execute(setStyle('title', 'textAlign', BASE, 'center'));
    await flushPromises();
    expect(sent(fake, 'patch').flatMap((m) => Object.keys(m.nodes))).toEqual(['title']);
    await advance(RENDER_DEBOUNCE_MS);
    expect(previews(server)).toHaveLength(1);
  });

  it('debounces the server render to one request after the last change', async () => {
    const { fake, editor, server } = setup();
    fake.emit({ type: 'ready', height: 640 });
    for (const value of ['white', 'primary-50', 'neutral-50']) {
      editor.execute(setStyle('content', 'bgColor', BASE, value));
      await advance(RENDER_DEBOUNCE_MS - 50);
    }
    expect(previews(server)).toHaveLength(0);
    expect(sent(fake, 'patch')).toHaveLength(3);
    await advance(50);
    expect(previews(server)).toHaveLength(1);
    expect((previews(server)[0]?.body?.settings as { nodes: Record<string, { style: Record<string, unknown> }> }).nodes.content?.style.bgColor).toBe('neutral-50');
  });

  it('drops a response when a change was scheduled after its request', async () => {
    let answer = 0;
    const server = fakeServer(answers(() => `<div data-fl-node="section" data-fl-component="hero" data-fl-preset="${split.uid}">answer ${++answer}</div>`));
    const { fake, editor, sync } = setup(split, server);
    fake.emit({ type: 'ready', height: 640 });
    editor.execute(setSample('visual', SAMPLE_A));
    const held = server.hold();
    await advance(RENDER_DEBOUNCE_MS);
    expect(previews(server)).toHaveLength(1);
    editor.execute(setSample('visual', SAMPLE_B));
    held.release();
    await flushPromises();
    expect(sent(fake, 'replace')).toHaveLength(0);
    expect(sync.html.value).toBeNull();
    await advance(RENDER_DEBOUNCE_MS);
    expect(previews(server)).toHaveLength(2);
    expect(sent(fake, 'replace').map((m) => m.html)).toEqual([expect.stringContaining('answer 2')]);
  });

  it('drops a response that arrives after a later one was applied', async () => {
    let answer = 0;
    const server = fakeServer(answers(() => `<div data-fl-node="section" data-fl-component="hero" data-fl-preset="${split.uid}">answer ${++answer}</div>`));
    const { fake, editor } = setup(split, server);
    fake.emit({ type: 'ready', height: 640 });
    editor.execute(setSample('visual', SAMPLE_A));
    const held = server.hold();
    await advance(RENDER_DEBOUNCE_MS);
    editor.execute(setSample('visual', SAMPLE_B));
    editor.execute(setSample('visual', SAMPLE_A));
    await advance(RENDER_DEBOUNCE_MS);
    expect(previews(server)).toHaveLength(2);
    expect(sent(fake, 'replace').map((m) => m.html)).toEqual([expect.stringContaining('answer 1')]);
    held.release();
    await flushPromises();
    expect(sent(fake, 'replace')).toHaveLength(1);
  });

  it('renders again for repeat and preview-state changes, and pins states at once', async () => {
    const nav = shipped('nav', 'links-left');
    const { fake, view, editor, server } = setup(nav, fakeServer(answers(() => render('nav-links-left').html)));
    fake.emit({ type: 'ready', height: 70 });
    editor.select('dropdownLink');
    await nextTick();
    expect(sent(fake, 'states').at(-1)).toEqual({ v: 1, type: 'states', states: ['dropdownOpen'] });
    await advance(RENDER_DEBOUNCE_MS);
    expect(previews(server)[0]?.body).toMatchObject({ states: ['dropdownOpen'] });

    const columns = shipped('columns', 'feature-grid');
    scope?.stop();
    channel?.dispose();
    const second = setup(columns, fakeServer(answers()));
    second.fake.emit({ type: 'ready', height: 70 });
    second.view.setRepeat(3);
    await advance(RENDER_DEBOUNCE_MS);
    expect(previews(second.server)[0]?.body).toMatchObject({ repeat: 3 });
  });

  it('never makes the preset dirty: zoom, viewport, repeat and states are view state (Q15b)', async () => {
    const { fake, view, editor } = setup(shipped('columns', 'feature-grid'));
    fake.emit({ type: 'ready', height: 70 });
    view.setZoom(150);
    view.setBreakpoint('lg');
    view.setRepeat(2);
    view.setAnnotations(false);
    await advance(RENDER_DEBOUNCE_MS);
    expect(editor.dirty).toBe(false);
  });
});

describe('reconcile check', () => {
  it('stays quiet when the server render matches the patched classes', async () => {
    const { fake, editor, warn } = setup();
    fake.emit({ type: 'ready', height: 640 });
    editor.execute(setSample('visual', SAMPLE_A));
    editor.execute(setSample('visual', split.settings.samples.visual ?? null));
    await advance(RENDER_DEBOUNCE_MS);
    await flushPromises();
    expect(warn).not.toHaveBeenCalled();
  });

  it('warns when the server render differs from the client classes', async () => {
    const { fake, editor, warn } = setup();
    fake.emit({ type: 'ready', height: 640 });
    editor.execute(setStyle('content', 'bgColor', BASE, 'white'));
    await advance(RENDER_DEBOUNCE_MS);
    await flushPromises();
    expect(warn).toHaveBeenCalledTimes(1);
    expect(warn.mock.calls[0]?.[1]).toEqual([expect.objectContaining({ nodeId: 'content', missing: ['bg-white'] })]);
  });
});

describe('errors (Q29)', () => {
  it('keeps the frame and reports a failed render in the pane', async () => {
    const server = fakeServer((req) => (req.url.includes('format=json') ? [500, { ok: false, errors: [{ path: '', code: 'server_error', message: 'Boom.' }] }] : [200, { ok: true, data: [] }]));
    const { fake, editor, sync } = setup(split, server);
    fake.emit({ type: 'ready', height: 640 });
    editor.execute(setSample('visual', SAMPLE_A));
    await advance(RENDER_DEBOUNCE_MS);
    expect(sent(fake, 'replace')).toHaveLength(0);
    expect(sync.problems.value).toEqual([{ source: 'render', message: 'Boom.' }]);
    sync.dismissProblems();
    expect(sync.problems.value).toEqual([]);
  });

  it('reports a bridge error', () => {
    const { fake, sync } = setup();
    fake.emit({ type: 'error', message: 'runtime broke' });
    expect(sync.problems.value).toEqual([{ source: 'bridge', message: 'runtime broke' }]);
  });
});

describe('frame → editor', () => {
  it('selects the clicked node and reveals collapsed panes (E71, Q37)', () => {
    const { fake, editor, view } = setup();
    view.togglePane('tree', true);
    view.togglePane('panel', true);
    fake.emit({ type: 'select', nodeId: 'image', component: 'hero', presetUid: split.uid });
    expect(editor.selection).toBe('image');
    expect(view.panes.tree.collapsed).toBe(false);
    expect(view.panes.panel.collapsed).toBe(false);
  });

  it('keeps a click on a nested render apart, with its preset, and selects nothing', () => {
    const { fake, editor, sync } = setup();
    fake.emit({ type: 'select', nodeId: 'text', component: 'testimonials-card', presetUid: 'card-uid' });
    expect(editor.selection).toBeNull();
    expect(sync.foreign.value).toEqual({ component: 'testimonials-card', presetUid: 'card-uid', nodeId: 'text' });
  });

  it('mirrors hover both ways', async () => {
    const { fake, view } = setup();
    fake.emit({ type: 'ready', height: 640 });
    fake.emit({ type: 'hover', nodeId: 'content' });
    expect(view.hoverNodeId).toBe('content');
    await nextTick();
    expect(sent(fake, 'outline').at(-1)).toEqual({ v: 1, type: 'outline', nodeId: 'content', mode: 'hover' });
  });

  it('follows the frame height (E67)', () => {
    const { fake, sync } = setup();
    fake.emit({ type: 'height', height: 1234 });
    expect(sync.contentHeight.value).toBe(1234);
  });

  it('accepts frame messages only from the frame and the CP origin (Q34)', () => {
    const { fake, editor } = setup();
    fake.emit({ type: 'select', nodeId: 'image', component: 'hero', presetUid: split.uid }, { origin: 'https://evil.test' });
    fake.emit({ type: 'select', nodeId: 'image', component: 'hero', presetUid: split.uid }, { source: {} });
    expect(editor.selection).toBeNull();
  });
});

describe('editor → frame', () => {
  it('sends selection, annotations, spacing and forced hover as they change', async () => {
    const { fake, editor, view } = setup();
    fake.emit({ type: 'ready', height: 640 });
    const start = fake.received().length;
    editor.select('content');
    await nextTick();
    view.setAnnotations(true);
    await nextTick();
    view.setSpacing(true);
    await nextTick();
    view.setHover('image');
    await nextTick();
    view.setState('hover');
    await nextTick();
    expect(fake.received().slice(start)).toEqual([
      { v: 1, type: 'outline', nodeId: 'content', mode: 'select' },
      { v: 1, type: 'annotations', on: true },
      { v: 1, type: 'spacing', nodeId: 'content' },
      { v: 1, type: 'outline', nodeId: 'image', mode: 'hover' },
      { v: 1, type: 'spacing', nodeId: 'image' },
      { v: 1, type: 'force', nodeId: 'content', kind: 'hover' },
    ]);
  });

  it('stops when its scope is disposed', async () => {
    const { fake, editor, server } = setup();
    fake.emit({ type: 'ready', height: 640 });
    editor.execute(setSample('visual', SAMPLE_A));
    scope?.stop();
    await advance(RENDER_DEBOUNCE_MS * 2);
    expect(previews(server)).toHaveLength(0);
  });
});

describe('source view (E73, Q18)', () => {
  it('renders the markup the source view needs when it opens, and keeps it in sync', async () => {
    const { fake, view, sync, editor, server } = setup();
    fake.emit({ type: 'ready', height: 640 });
    expect(sync.html.value).toBeNull();
    view.setSourceView(true);
    await flushPromises();
    expect(previews(server)).toHaveLength(1);
    expect(sync.html.value).toBe(render('hero-split').html);
    editor.execute(setSample('visual', SAMPLE_A));
    await advance(RENDER_DEBOUNCE_MS);
    expect(previews(server)).toHaveLength(2);
    expect(sent(fake, 'replace')).toHaveLength(2);
  });
});

describe('the edit state the frame shows (P7, P9)', () => {
  it('forces no hover on a node with nothing to set in the Hover tab, selected after one edited there', async () => {
    const { fake, editor, view } = setup(split, fakeServer(answers()), { manifest: withPlainNode('hero', 'default', 'content') });
    fake.emit({ type: 'ready', height: 640 });
    editor.select('heading.title');
    view.setTab('hover');
    await nextTick();
    expect(view.state).toBe('hover');
    editor.select('content');
    await nextTick();
    expect(sent(fake, 'force').map((message) => message.nodeId)).toEqual([null, 'heading.title', null]);
    expect(view.state).toBe('base');
    expect(view.availableStates).toEqual([]);
    editor.select('heading.title');
    await nextTick();
    expect(view.state, 'the requested tab stays').toBe('hover');
    expect(sent(fake, 'force').at(-1)?.nodeId).toBe('heading.title');
  });
});

describe('component hover (P9)', () => {
  const GROUP_HOVER = { bp: 'base', state: 'groupHover' } as const;
  const tokens = (classes: string | undefined): string[] => (classes ?? '').split(/\s+/).filter((token) => token !== '');

  it('forces hover on the variant root for the component hover, on the selection for any other state', () => {
    expect(forceTarget('base', 'title', 'root').nodeId).toBeNull();
    // The even item looks force nothing: the preview's second item is even (docs/specs/TIMELINE.md).
    expect(forceTarget('even', 'item', 'root').nodeId).toBeNull();
    expect(forceTarget('inEven', 'marker', 'root').nodeId).toBeNull();
    expect(forceTarget('hover', 'title', 'root').nodeId).toBe('title');
    expect(forceTarget('hover', null, 'root').nodeId).toBeNull();
    expect(forceTarget('groupHover', 'title', 'root').nodeId).toBe('root');
    expect(forceTarget('groupHover', 'title', null).nodeId).toBeNull();
  });

  it('forces nothing for a tab\'s open look, which the tab the preview shows carries', () => {
    expect(forceTarget('active', 'tab', 'root').nodeId).toBeNull();
    expect(forceTarget('activeTab', 'tabLabel', 'root').nodeId).toBeNull();
  });

  it('sends the root as the forced node while The component is the edit state', async () => {
    const { fake, editor, view } = setup();
    fake.emit({ type: 'ready', height: 640 });
    editor.select('heading.title');
    view.setTab('hover');
    await nextTick();
    view.setState('groupHover');
    await nextTick();
    editor.select('content');
    await nextTick();
    editor.select('heading.title');
    await nextTick();
    view.setState('hover');
    await nextTick();
    view.setTab('base');
    await nextTick();
    expect(sent(fake, 'force').map((message) => message.nodeId)).toEqual([null, 'heading.title', 'section', 'content', 'section', 'heading.title', null]);
  });

  it('patches the root with the component group with the first component hover value, and without it after the last', async () => {
    const { fake, editor } = setup();
    fake.emit({ type: 'ready', height: 640 });
    editor.execute(setStyle('heading.title', 'textColor', GROUP_HOVER, 'white'));
    await flushPromises();
    const first = sent(fake, 'patch');
    expect(first.flatMap((message) => Object.keys(message.nodes)).sort()).toEqual(['heading.title', 'section']);
    expect(tokens(first.find((message) => 'section' in message.nodes)?.nodes.section)).toContain('group/fl');
    expect(tokens(first.find((message) => 'heading.title' in message.nodes)?.nodes['heading.title'])).toContain('group-hover/fl:text-white');
    editor.execute(setStyle('heading.title', 'scale', GROUP_HOVER, '105'));
    await flushPromises();
    expect(sent(fake, 'patch').slice(first.length).flatMap((message) => Object.keys(message.nodes))).toEqual(['heading.title']);
    editor.undo();
    editor.undo();
    await flushPromises();
    const roots = sent(fake, 'patch').filter((message) => 'section' in message.nodes);
    expect(roots).toHaveLength(2);
    expect(tokens(roots[1]?.nodes.section)).not.toContain('group/fl');
  });
});

describe('the style and field groups (P13, forms)', () => {
  const tokens = (classes: string | undefined): string[] => (classes ?? '').split(/\s+/).filter((token) => token !== '');

  it('patches a button style\'s root with the style group with its first style hover value, and without it after the last', async () => {
    const { fake, editor } = setup(shipped('button-style', 'primary'));
    fake.emit({ type: 'ready', height: 70 });
    editor.execute(setStyle('icon', 'translateX', { bp: 'base', state: 'styleHover' }, '1'));
    await flushPromises();
    const roots = () => sent(fake, 'patch').filter((message) => 'button' in message.nodes);
    expect(roots()).toHaveLength(1);
    expect(tokens(roots()[0]?.nodes.button)).toContain('group/style');
    editor.undo();
    await flushPromises();
    expect(roots()).toHaveLength(2);
    expect(tokens(roots()[1]?.nodes.button)).not.toContain('group/style');
  });

  it('patches a form field with the field group with the first field state of a part inside it', async () => {
    // The library's form fields are server nodes; a field the client may patch takes its group the same way.
    const form = manifest('form');
    const { fake, editor } = setup(shipped('form', 'stacked'), fakeServer(answers()), { manifest: { ...form, editor: { ...form.editor, serverNodes: [] } } });
    fake.emit({ type: 'ready', height: 300 });
    editor.execute(setStyle('form.label', 'textColor', { bp: 'base', state: 'fieldInvalid' }, 'neutral-900'));
    await flushPromises();
    const fields = sent(fake, 'patch').filter((message) => 'form.field' in message.nodes);
    expect(fields).toHaveLength(1);
    expect(tokens(fields[0]?.nodes['form.field'])).toContain('group/field');
  });
});

describe('Structure mode (docs/specs/STRUCTURE-MODE.md §4.6)', () => {
  const DRAFT_HTML = '<div data-fl-node="root"><h2 data-fl-node="headline">Title</h2><p data-fl-node="text">Text</p></div>';

  /**
   * @pre none.
   * @post Returns a server that answers a draft's render with DRAFT_HTML, and everything else as answers() does.
   */
  function structureServer(): FakeServer {
    const others = answers();
    return fakeServer((req) => (req.url.endsWith('/structure/preview') ? [200, { ok: true, data: { html: DRAFT_HTML, notes: [] } }] : others(req)));
  }

  it('renders the draft through structure/preview while it differs from the applied document, then the preset again', async () => {
    const { fake, server, editor } = setup(split, structureServer(), { structure: structureBoot() });
    fake.emit({ type: 'ready', height: 640 });
    await advance(0);
    const structure = useStructureStore();
    structure.setMode('structure');
    structure.add('text');
    await advance(RENDER_DEBOUNCE_MS);

    const drafts = server.requests.filter((req) => req.url.endsWith('/structure/preview'));
    expect(drafts).toHaveLength(1);
    expect(drafts[0]!.body).toEqual({ component: 'hero', document: structure.draft, settings: editor.settings, states: [] });
    expect(sent(fake, 'replace').at(-1)?.html).toBe(DRAFT_HTML);

    const before = previews(server).length;
    structure.undo();
    await advance(RENDER_DEBOUNCE_MS);
    expect(previews(server)).toHaveLength(before + 1);
    expect(server.requests.filter((req) => req.url.endsWith('/structure/preview'))).toHaveLength(1);
  });

  it('outlines the structure\'s selection in Structure mode, and selects a draft element clicked in the frame', async () => {
    const { fake, editor } = setup(split, structureServer(), { structure: structureBoot() });
    fake.emit({ type: 'ready', height: 640 });
    await advance(0);
    const structure = useStructureStore();
    structure.setMode('structure');
    structure.select('plans');
    await nextTick();
    expect(sent(fake, 'outline').at(-1)).toMatchObject({ nodeId: 'plans', mode: 'select' });

    const selected = editor.selection;
    fake.emit({ type: 'select', component: 'hero', presetUid: split.uid, nodeId: 'headline' });
    await nextTick();
    expect(structure.selected).toBe('headline');
    expect(editor.selection).toBe(selected);
  });
});

describe('a page drawn around the preset (docs/specs/PAGE-TEMPLATES.md §4.4)', () => {
  const context = { value: 'entry:1', kind: 'entry' as const, id: '1', slot: '11', label: 'Home' };

  it('loads the page around the slot, renders the draft there, swaps the mirrors too, and keeps the other block clicked', async () => {
    const server = fakeServer((req) => (req.url.includes('format=json') ? [200, { ok: true, data: { html: render('hero-split').html, notes: [], mirrors: [{ slot: '22', html: '<section></section>' }] } }] : answers()(req)));
    const { sync, fake, editor } = setup(split, server, { context });
    expect(sync.initialSrc).toBe(`https://cp.test/admin/fields-library/preview/${split.uid}?editor=1&context=entry%3A1&slot=11`);
    expect(sync.request()).toMatchObject({ context: 'entry:1', slot: '11' });
    fake.emit({ type: 'ready', height: 0 });
    editor.execute(setSample('visual', SAMPLE_A));
    await advance(RENDER_DEBOUNCE_MS);
    expect(previews(server).at(-1)?.body).toMatchObject({ context: 'entry:1', slot: '11' });
    expect(sent(fake, 'replace').at(-1)?.mirrors).toEqual([{ slot: '22', html: '<section></section>' }]);
    fake.emit({ type: 'contextSelect', component: 'cta', presetUid: 'cta-uid', slot: '12', label: 'CTA · Banner' });
    expect(sync.elsewhere.value).toEqual({ component: 'cta', presetUid: 'cta-uid', slot: '12', label: 'CTA · Banner' });
    fake.emit({ type: 'select', nodeId: 'image', component: 'hero', presetUid: split.uid });
    expect(sync.elsewhere.value).toBeNull();
  });

  it('asks for the preset alone without a context, and sends no mirrors', async () => {
    const { sync, fake, editor, server } = setup();
    expect(sync.request()).not.toHaveProperty('context');
    fake.emit({ type: 'ready', height: 640 });
    editor.execute(setSample('visual', SAMPLE_A));
    await advance(RENDER_DEBOUNCE_MS);
    expect(previews(server).at(-1)?.body).not.toHaveProperty('context');
    expect(sent(fake, 'replace').at(-1)).not.toHaveProperty('mirrors');
  });
});
