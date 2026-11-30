// @vitest-environment happy-dom
// What Verify and «Check automatically» read of each node's look (resources/figma/fidelity.js styleIn): its computed
// colour, background, type, visibility and opacity, per element in document order, a switched node's per item.
import { styleIn } from '../../resources/figma/fidelity.js';

// Pre:  html is a render's markup
// Post: returns a fresh document showing it
const render = (html) => {
  document.head.innerHTML = '';
  document.body.innerHTML = html;
  return document;
};

describe('styleIn', () => {
  it('reads each element\'s computed look, every occurrence of a node in document order', () => {
    const doc = render('<div data-fl-node="section" style="background-color: rgb(250, 250, 248)"><p data-fl-node="title" style="color: rgb(32, 33, 31); font-size: 16px; font-weight: 500; line-height: 24px; letter-spacing: -0.4px">A</p><p data-fl-node="title" style="color: rgb(49, 84, 233); font-size: 16px">B</p></div>');
    const styles = styleIn({ switched: {} }, doc);

    expect(styles.section[0].background).toBe('rgb(250, 250, 248)');
    expect(styles.title).toHaveLength(2);
    expect(styles.title[0]).toMatchObject({ color: 'rgb(32, 33, 31)', fontSize: '16px', fontWeight: '500', lineHeight: '24px', letterSpacing: '-0.4px' });
    expect(styles.title[1].color).toBe('rgb(49, 84, 233)');
  });

  it('reads a switched node once per item of its list, null where the item does not render it', () => {
    const doc = render('<ul><li data-fl-node="card"><b data-fl-node="badge" style="color: rgb(255, 0, 0)">New</b></li><li data-fl-node="card"></li></ul>');

    expect(styleIn({ switched: { badge: 'card' } }, doc).badge.map((s) => s?.color ?? null)).toEqual(['rgb(255, 0, 0)', null]);
  });
});
