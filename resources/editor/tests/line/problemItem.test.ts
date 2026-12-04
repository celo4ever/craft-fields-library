// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import ProblemItem from '../../src/line/ProblemItem.vue';
import type { LineProblem } from '../../src/line/types';
import { ITEM } from './support';

// A problem in plain words first (roadmap #247): what is wrong and what to do in the user guide's words for its code,
// where it is, and the importer's own words under Details.

let wrapper: VueWrapper | null = null;

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
});

/**
 * @pre over changes a pinned problem of the review.
 * @post Returns the first open problem of the pinned review with over applied.
 */
function problem(over: Partial<LineProblem>): LineProblem {
  return { ...ITEM.problems.find((item) => item.status === 'open')!, ...over };
}

describe('a problem in plain words', () => {
  it('leads with the guide’s words, its code spans as code, then where it is and what to do', () => {
    wrapper = mount(ProblemItem, {
      props: {
        problem: problem({
          code: 'contract.content_width',
          message: 'C8 · S2: “Home · Intro” pads its sides around “Card › Container”.',
          fix: 'Move the side padding into “Card › Container”.',
          plain: { what: 'No frame has its maximum width bound to `content-width`.', fix: 'Cap a `Container` at `content-width`.' },
          nodeLabel: 'Card › Container',
          cmsNode: 'card.container',
          breakpoint: null,
        }),
      },
    });
    const what = wrapper.get('[data-fl-problem-what]');

    expect(what.text()).toBe('No frame has its maximum width bound to content-width.');
    expect(what.findAll('code').map((code) => code.text())).toEqual(['content-width']);
    expect(wrapper.get('.fl-ln-problem__where').text()).toBe('Where: Card › Container');
    expect(wrapper.get('[data-fl-problem-todo]').text()).toBe('What to do: Cap a Container at content-width.');
    expect(wrapper.find('.fl-ln-problem__title').text()).not.toContain('contract.content_width');
    const details = wrapper.get('[data-fl-problem-details]');
    expect(details.attributes('open')).toBeUndefined();
    expect(details.get('.fl-ln-problem__technical').text()).toBe('contract.content_width · Source: contract · Element: card.container');
    expect(details.text()).toContain('C8 · S2: “Home · Intro” pads its sides around “Card › Container”.');
    expect(details.text()).toContain('Fix: Move the side padding into “Card › Container”.');
  });

  it('gives what to do from the problem’s own fix where the guide has none', () => {
    wrapper = mount(ProblemItem, { props: { problem: problem({ code: 'fidelity.box.off', plain: { what: 'An element’s box is off.', fix: null }, fix: 'Widen “Title”.', breakpoint: 'lg', cmsNode: 'title', nodeLabel: 'Title' }) } });

    expect(wrapper.get('[data-fl-problem-todo]').text()).toBe('What to do: Widen “Title”.');
    expect(wrapper.get('.fl-ln-problem__where').text()).toBe('Where: Title · lg');
  });

  it('shows a person’s problem as written, with nothing folded', () => {
    wrapper = mount(ProblemItem, { props: { problem: problem({ source: 'manual', code: null, severity: null, plain: null, message: 'The badge reads too small.\nMake it 14 px.', fix: null, cmsNode: null }) } });

    expect(wrapper.findAll('[data-fl-problem-what] p').map((line) => line.text())).toEqual(['The badge reads too small.', 'Make it 14 px.']);
    expect(wrapper.get('.fl-ln-problem__where').text()).toBe('Where: the whole component');
    expect(wrapper.find('[data-fl-problem-todo]').exists()).toBe(false);
    expect(wrapper.find('[data-fl-problem-details]').exists()).toBe(false);
  });

  it('shows a code the guide does not explain as the importer wrote it, its code under Details', () => {
    wrapper = mount(ProblemItem, { props: { problem: problem({ code: 'interpret.future', plain: null, message: 'Something new.', fix: 'Do this.' }) } });

    expect(wrapper.get('[data-fl-problem-what]').text()).toBe('Something new.');
    expect(wrapper.get('[data-fl-problem-todo]').text()).toBe('What to do: Do this.');
    expect(wrapper.get('[data-fl-problem-details] .fl-ln-problem__code').text()).toBe('interpret.future');
  });
});
