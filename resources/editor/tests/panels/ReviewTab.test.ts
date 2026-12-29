// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { getActivePinia } from 'pinia';
import PanelPane from '../../src/panels/PanelPane.vue';
import ReviewButton from '../../src/presets/ReviewButton.vue';
import TreePane from '../../src/tree/TreePane.vue';
import { elementOf, useLineReviewStore } from '../../src/store/lineReview';
import type { LineProblem, LineView, LineWrite } from '../../src/line/types';
import type { Bootstrap, EditorLine } from '../../src/types/api';
import { type FakeServer, fakeServer, setupStores } from '../store/helpers';
import { shipped } from '../core/support';
import { ADDED, DISMISSED, ITEM, OK_REFUSED, OK_UNLINKED } from '../line/support';
import { menuValue, pickMenu } from '../helpers/selectMenu';

// The Review tab of an imported preset's panel (docs/figma/ASSEMBLY-LINE.md §9.27): the import's problems on the
// line beside its design, read when the editor mounts and written through the review page's own state. The item is
// the pinned home-entries view (tests/golden/api/line.item.txt), its elements renamed to the hero preset's this
// editor loads, so the tab, the tree and the selection meet on the same ids.

const LINE: EditorLine = { fileKey: ITEM.ref.fileKey, nodeId: ITEM.ref.nodeId, handle: 'home-entries', review: '/admin/fields-library/imports/8VW2gunA28l3ZGMtMl1Y9X/home-entries/review' };

/** The Entries elements the pinned problems name, as the hero's. */
const ON_HERO: Readonly<Record<string, string>> = { title: 'heading.title', heading: 'heading.subtitle', paragraph: 'heading.description', articles: 'content', article: 'buttonsRow', productDemo: 'image' };

/**
 * @pre view is a pinned item view.
 * @post Returns it with each problem's element the hero's (ON_HERO), its list index kept.
 */
function onHero(view: LineView): LineView {
  const rename = (key: string | null): string | null => {
    if (key === null) {
      return null;
    }
    const [id, index] = key.split('#');
    const hero = ON_HERO[id!] ?? id!;
    return index === undefined ? hero : `${hero}#${index}`;
  };
  return { ...view, problems: view.problems.map((problem) => ({ ...problem, cmsNode: rename(problem.cmsNode) })) };
}

/**
 * @pre write is a pinned write answer.
 * @post Returns its body with the view's elements the hero's.
 */
function heroWrite<R>(write: { status: number; body: { ok: boolean; data?: LineWrite<R> } }): [number, unknown] {
  return [write.status, { ...write.body, data: { ...write.body.data!, view: onHero(write.body.data!.view) } }];
}

const VIEW = onHero(ITEM);
const toFix = (problems: ReadonlyArray<LineProblem>): LineProblem[] => problems.filter((p) => p.status === 'open' || p.status === 'sent');
/** The same import with every problem to fix resolved, so Ok may be given. */
const CLEAN: LineView = {
  ...VIEW,
  counts: { ...VIEW.counts, open: 0, sent: 0, resolved: (VIEW.counts.resolved ?? 0) + toFix(VIEW.problems).length },
  problems: VIEW.problems.map((p) => (p.status === 'open' || p.status === 'sent' ? { ...p, status: 'resolved' as const } : p)),
};

let wrapper: VueWrapper | null = null;

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  document.body.innerHTML = '';
});

/**
 * @pre none.
 * @post The hero/split preset is loaded with selection selected, as an import on the line when line is given (its
 *       review, item, read from server) or a library preset; returns the stores and the line review store.
 */
async function stores(selection: string | null, line: EditorLine | null = LINE, server: FakeServer = fakeServer(), overrides: Partial<Bootstrap> = {}, item: LineView = VIEW) {
  if (line !== null) {
    server.queue([200, { ok: true, data: item }]);
  }
  const all = setupStores(shipped('hero', 'split'), server, { line, ...overrides });
  all.editor.select(selection);
  const review = useLineReviewStore();
  await review.load();
  return { ...all, review };
}

/**
 * @pre stores() ran.
 * @post The panel is mounted.
 */
async function mountPanel(): Promise<VueWrapper> {
  wrapper = mount(PanelPane, { global: { plugins: [getActivePinia()!] }, attachTo: document.body });
  await nextTick();
  return wrapper;
}

describe('the line review store', () => {
  it('reads the import\'s item once the editor has it, and counts the problems to fix by element', async () => {
    const { review, server } = await stores('heading.title');

    expect(server.requests[0]).toMatchObject({ method: 'GET' });
    expect(server.requests[0]!.url).toContain(`/line/items/${LINE.fileKey}/${LINE.nodeId.replace(':', '-')}`);
    expect(server.requests[0]!.url).toContain('component=home-entries');
    expect(review.status).toBe('ready');
    expect(review.toFix).toHaveLength(toFix(VIEW.problems).length);
    expect(review.toFixByElement.get('heading.title')).toBe(toFix(VIEW.problems).filter((p) => p.cmsNode === 'heading.title').length);
    expect([...review.toFixByElement.values()].reduce((sum, n) => sum + n, 0)).toBe(review.toFix.length);
    expect(review.problemsOf('heading.title').map((p) => p.id)).toEqual(VIEW.problems.filter((p) => p.cmsNode === 'heading.title').map((p) => p.id).sort((a, b) => a - b));
  });

  it('names a list item\'s problem by its list template\'s element, and none for the whole component', () => {
    expect([elementOf('card#3'), elementOf('card'), elementOf(null), elementOf('')]).toEqual(['card', 'card', null, null]);
  });

  it('reads nothing for a library preset', async () => {
    const { review, server } = await stores(null, null);

    expect([review.available, review.status, server.requests.length]).toEqual([false, 'none', 0]);
  });
});

describe('the panel\'s tabs', () => {
  it('are not there for a library preset, whose header keeps its Review', async () => {
    await stores('heading.title', null);
    const panel = await mountPanel();
    const header = mount(ReviewButton, { global: { plugins: [getActivePinia()!] } });

    expect(panel.find('[data-fl-panel-modes]').exists()).toBe(false);
    expect(panel.find('.fl-panel-bar').exists()).toBe(true);
    expect(header.find('[data-fl-review-button]').exists()).toBe(true);
    header.unmount();
  });

  it('are Design and Review for an import, Review with its count, and move with the arrow keys', async () => {
    const { view } = await stores('heading.title');
    const panel = await mountPanel();
    const tabs = panel.findAll('[role="tab"]');

    expect(panel.find('[role="tablist"]').attributes('aria-label')).toBe('Panel');
    expect(tabs.map((tab) => [tab.attributes('data-mode'), tab.attributes('aria-selected')])).toEqual([['design', 'true'], ['review', 'false']]);
    expect(panel.find('[data-fl-review-count]').text()).toBe(`${toFix(VIEW.problems).length} to fix`);
    expect(panel.find('[role="tabpanel"]').attributes('aria-labelledby')).toBe(tabs[0]!.attributes('id'));
    expect(panel.find('[data-fl-review-tab]').exists()).toBe(false);

    await tabs[1]!.trigger('click');
    expect(view.panelMode).toBe('review');
    expect(panel.find('[data-fl-review-tab]').exists()).toBe(true);
    expect(panel.find('[data-fl-state-tabs]').exists()).toBe(false);
    expect(panel.find('[data-fl-panel-review] .fl-bps__tabs').exists()).toBe(true);

    await panel.find('[role="tablist"]').trigger('keydown', { key: 'ArrowLeft' });
    await flushPromises();
    expect(view.panelMode).toBe('design');
    expect(document.activeElement?.getAttribute('data-mode')).toBe('design');
  });

  it('mark the breakpoints where the selected element has problems to fix', async () => {
    const { view } = await stores('heading.title');
    view.setPanelMode('review');
    const panel = await mountPanel();
    const marked = toFix(VIEW.problems).filter((p) => p.cmsNode === 'heading.title' && p.breakpoint !== null).map((p) => p.breakpoint);

    expect(marked.length).toBeGreaterThan(0);
    for (const bp of marked) {
      expect(panel.find(`[data-fl-panel-review] [data-bp="${bp}"] .fl-bps__mark`).exists()).toBe(true);
    }
  });

  it('take the header\'s Review away from an import, unless a preset review of it is open', async () => {
    await stores('heading.title');
    const closed = mount(ReviewButton, { global: { plugins: [getActivePinia()!] } });
    expect(closed.find('[data-fl-review-button]').exists()).toBe(false);
    closed.unmount();

    await stores('heading.title', LINE, fakeServer(), { review: { presetUid: 'x', status: 'open', note: 'Check it', userId: null, dateCreated: null, dateUpdated: null } });
    const open = mount(ReviewButton, { global: { plugins: [getActivePinia()!] } });
    expect(open.find('[data-fl-review-button]').exists()).toBe(true);
    open.unmount();
  });
});

describe('the Review tab', () => {
  it('shows the station, what is to fix, the full review\'s link and the selected element\'s problems, without an editor link', async () => {
    const { view } = await stores('heading.title');
    view.setPanelMode('review');
    const panel = await mountPanel();
    const tab = panel.find('[data-fl-review-tab]');
    const expected = VIEW.problems.filter((p) => p.cmsNode === 'heading.title');

    expect(tab.find('[data-station]').attributes('data-station')).toBe(VIEW.station);
    expect(tab.find('[data-fl-to-fix]').text()).toBe(`${toFix(VIEW.problems).length} to fix`);
    expect(tab.find('[data-link="review-page"]').attributes('href')).toBe(LINE.review);
    expect(tab.find('[data-fl-review-element] h3').text()).toContain('heading.title');
    expect(tab.findAll('[data-fl-problems] [data-problem]').map((li) => Number(li.attributes('data-problem')))).toEqual(expected.map((p) => p.id).sort((a, b) => a - b));
    expect(tab.find('[data-link="editor"]').exists()).toBe(false);
  });

  it('says so of an element with no problem, and shows the whole component\'s with no selection', async () => {
    const { view, editor } = await stores('section');
    view.setPanelMode('review');
    const panel = await mountPanel();

    expect(panel.find('[data-fl-review-none]').text()).toBe('No problem is recorded on this element.');
    editor.select(null);
    await nextTick();
    const whole = VIEW.problems.filter((p) => p.cmsNode === null);
    expect(panel.find('[data-fl-review-element] h3').text()).toBe('The whole component');
    expect(panel.findAll('[data-fl-problems] [data-problem]')).toHaveLength(whole.length);
  });

  it('reports a problem on the selected element at the previewed breakpoint, which the form follows', async () => {
    const server = fakeServer();
    const { view } = await stores('heading.title', LINE, server);
    view.setPanelMode('review');
    const panel = await mountPanel();
    const form = panel.find('[data-fl-review-report] form');

    expect(form.find('[data-fl-add-element]').text()).toContain('heading.title');
    expect(form.find('[data-field="node"]').exists()).toBe(false);
    expect(menuValue(form.find('[data-field="breakpoint"]'))).toBe('base');
    view.setBreakpoint('lg');
    await nextTick();
    expect(menuValue(form.find('[data-field="breakpoint"]'))).toBe('lg');

    await form.find('[data-field="message"]').setValue('The title wraps one word early.');
    await pickMenu(form.find('[data-field="target"]'), 'preset');
    server.queue(heroWrite(ADDED));
    await form.trigger('submit');
    await flushPromises();

    expect(server.requests.at(-1)).toMatchObject({ method: 'POST', body: { message: 'The title wraps one word early.', target: 'preset', node: 'heading.title', breakpoint: 'lg' } });
    expect(server.requests.at(-1)!.url).toContain('/problems');
    expect(panel.find('[data-fl-review-status]').text()).toBe(`Problem #${ADDED.body.data!.result.id} added, to fix in the preset editor.`);
    expect((form.find('[data-field="message"]').element as HTMLTextAreaElement).value).toBe('');
  });

  it('resolves a problem where it is shown', async () => {
    const server = fakeServer();
    const { view } = await stores('heading.title', LINE, server);
    view.setPanelMode('review');
    const panel = await mountPanel();
    const first = panel.find('[data-fl-problems] [data-problem]');
    const id = Number(first.attributes('data-problem'));

    server.queue(heroWrite(DISMISSED));
    await first.find('[data-action="resolve"]').trigger('click');
    await flushPromises();

    expect(server.requests.at(-1)).toMatchObject({ method: 'POST', body: { status: 'resolved' } });
    expect(server.requests.at(-1)!.url).toContain(`/problems/${id}/close`);
  });

  it('lists the other elements with problems to fix; one selects its element at its first problem\'s breakpoint', async () => {
    const { view, editor } = await stores('heading.title');
    view.setPanelMode('review');
    const panel = await mountPanel();
    const others = panel.findAll('[data-fl-review-others] [data-element]');
    const description = others.find((button) => button.attributes('data-element') === 'heading.description');
    const first = VIEW.problems.filter((p) => p.cmsNode === 'heading.description').sort((a, b) => a.id - b.id).find((p) => p.breakpoint !== null);

    expect(others.map((button) => button.attributes('data-element'))).not.toContain('heading.title');
    expect(description?.text()).toContain(`${toFix(VIEW.problems).filter((p) => p.cmsNode === 'heading.description').length} to fix`);
    await description!.trigger('click');
    await nextTick();

    expect(editor.selection).toBe('heading.description');
    expect(view.breakpoint).toBe(first?.breakpoint ?? 'base');
  });

  it('ignores closed problems when goTo() picks the target breakpoint', async () => {
    const custom: LineView = {
      ...VIEW,
      problems: [
        { ...VIEW.problems[0]!, id: 101, cmsNode: 'heading.subtitle', status: 'resolved', breakpoint: 'sm' },
        { ...VIEW.problems[0]!, id: 102, cmsNode: 'heading.subtitle', status: 'open', breakpoint: null },
        { ...VIEW.problems[0]!, id: 103, cmsNode: 'heading.description', status: 'dismissed', breakpoint: 'sm' },
        { ...VIEW.problems[0]!, id: 104, cmsNode: 'heading.description', status: 'open', breakpoint: 'xl' },
      ],
      counts: { open: 2, sent: 0, resolved: 1, dismissed: 1 },
    };
    const { view, editor } = await stores('heading.title', LINE, fakeServer(), {}, custom);
    view.setPanelMode('review');
    view.setBreakpoint('md');
    const panel = await mountPanel();

    await panel.find('[data-fl-review-others] [data-element="heading.subtitle"]').trigger('click');
    await nextTick();
    expect(editor.selection).toBe('heading.subtitle');
    expect(view.breakpoint).toBe('md');

    await panel.find('[data-fl-review-others] [data-element="heading.description"]').trigger('click');
    await nextTick();
    expect(editor.selection).toBe('heading.description');
    expect(view.breakpoint).toBe('xl');
  });

  it('refuses Ok, saying why, while the import has problems to fix', async () => {
    const { view } = await stores('heading.title');
    view.setPanelMode('review');
    const panel = await mountPanel();
    const ok = panel.find('[data-fl-review-verdict] [data-action="ok"]');

    expect(panel.find('[data-fl-verdict-state]').text()).not.toBe('');
    expect(ok.attributes('disabled')).toBeDefined();
    expect(panel.find(`#${ok.attributes('aria-describedby')}`).text()).toBe(`Resolve or dismiss its ${toFix(VIEW.problems).length} problems to fix first.`);
  });

  it('gives Ok on an import with nothing to fix: the view follows, the status says so, and Ok is gone', async () => {
    const server = fakeServer();
    const { view } = await stores('heading.title', LINE, server, {}, CLEAN);
    view.setPanelMode('review');
    const panel = await mountPanel();
    const ok = panel.find('[data-fl-review-verdict] [data-action="ok"]');

    expect(ok.attributes('disabled')).toBeUndefined();
    expect(panel.find('[data-fl-ok-reason]').exists()).toBe(false);
    server.queue(heroWrite(OK_UNLINKED));
    await ok.trigger('click');
    await flushPromises();

    expect(server.requests.at(-1)).toMatchObject({ method: 'POST', body: { verdict: 'ok' } });
    expect(server.requests.at(-1)!.url).toContain(`/line/items/${LINE.fileKey}/${LINE.nodeId.replace(':', '-')}/verdict`);
    expect(panel.find('[data-fl-review-status]').text()).toMatch(/^Ok: this import is approved\. .*does not link to this page in Figma/);
    expect(panel.find('[data-station]').attributes('data-station')).toBe('ok');
    expect(panel.find('[data-fl-verdict-state]').text()).toMatch(/^Ok/);
    expect(panel.find('[data-fl-review-verdict] [data-action="ok"]').exists()).toBe(false);
  });

  it('says why the line refused Ok, and reads the import again', async () => {
    const server = fakeServer();
    const { view } = await stores('heading.title', LINE, server, {}, CLEAN);
    view.setPanelMode('review');
    const panel = await mountPanel();

    server.queue([OK_REFUSED.status, OK_REFUSED.body], [200, { ok: true, data: VIEW }]);
    await panel.find('[data-fl-review-verdict] [data-action="ok"]').trigger('click');
    await flushPromises();

    expect(panel.find('[data-fl-review-status]').text()).toBe(['Ok was refused.', ...OK_REFUSED.body.errors!.map((e) => e.message)].join(' '));
    expect(server.requests.at(-1)).toMatchObject({ method: 'GET' });
    expect(panel.find('[data-fl-review-verdict] [data-action="ok"]').attributes('disabled')).toBeDefined();
  });

  it('says why a review could not be read, and reads it again on request', async () => {
    const server = fakeServer();
    server.queue([503, { ok: false, errors: [{ path: '', code: 'line_unavailable', message: 'The import line\'s tables are missing.' }] }]);
    const all = setupStores(shipped('hero', 'split'), server, { line: LINE });
    all.view.setPanelMode('review');
    const review = useLineReviewStore();
    await review.load();
    const panel = await mountPanel();

    expect(review.status).toBe('error');
    expect(panel.find('[data-fl-review-error]').text()).toContain('The import line\'s tables are missing.');
    server.queue([200, { ok: true, data: VIEW }]);
    await panel.find('[data-action="retry"]').trigger('click');
    await flushPromises();
    expect(review.status).toBe('ready');
    expect(panel.find('[data-fl-review-element]').exists()).toBe(true);
  });
});

describe('the element tree', () => {
  it('marks each element with problems to fix, and none on a library preset', async () => {
    await stores('heading.title');
    const tree = mount(TreePane, { global: { plugins: [getActivePinia()!] }, attachTo: document.body });
    await nextTick();
    const title = toFix(VIEW.problems).filter((p) => p.cmsNode === 'heading.title').length;

    expect(tree.find('[data-node-id="heading.title"] [data-fl-tree-problems]').text()).toBe(`${title} to fix`);
    expect(tree.find('[data-node-id="section"] [data-fl-tree-problems]').exists()).toBe(false);
    tree.unmount();

    await stores('heading.title', null);
    const library = mount(TreePane, { global: { plugins: [getActivePinia()!] }, attachTo: document.body });
    await nextTick();
    expect(library.find('[data-fl-tree-problems]').exists()).toBe(false);
    library.unmount();
  });
});
