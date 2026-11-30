// @vitest-environment happy-dom
// What Verify and «Check automatically» measure (resources/figma/fidelity.js): only what Figma drew. A node the build
// added after the import (a form's place, docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md §2) is hidden while measuring,
// so it neither shows nor moves the nodes Figma placed.
import { hideAdded } from '../../resources/figma/fidelity.js';

// Pre:  html is a render's markup
// Post: returns a fresh document showing it
const render = (html) => {
  document.head.innerHTML = '';
  document.body.innerHTML = html;
  return document;
};

describe('hideAdded', () => {
  it('hides every element whose node is not in the structure, and nothing else', () => {
    const doc = render('<div data-fl-node="section"><div data-fl-node="content"><div data-fl-node="form"><form></form></div><a data-fl-node="textLink"></a><a data-fl-node="textLink"></a></div></div>');

    expect(hideAdded(['section', 'content', 'textLink'], doc)).toEqual(['form']);
    expect(getComputedStyle(doc.querySelector('[data-fl-node="form"]')).display).toBe('none');
    expect(getComputedStyle(doc.querySelector('[data-fl-node="content"]')).display).not.toBe('none');
    expect(getComputedStyle(doc.querySelector('[data-fl-node="textLink"]')).display).not.toBe('none');
  });

  it('keeps the elements Build writes for a node, named after it, and hides those of an added node', () => {
    const doc = render('<div data-fl-node="section"><span data-fl-node="icon"><svg data-fl-node="icon.drawing"></svg></span>'
      + '<div data-fl-node="background"><img data-fl-node="background.video"></div><div data-fl-node="form"><label data-fl-node="form.label"></label></div></div>');

    expect(hideAdded(['section', 'icon', 'background'], doc)).toEqual(['form', 'form.label']);
    expect(getComputedStyle(doc.querySelector('[data-fl-node="icon.drawing"]')).display).not.toBe('none');
    expect(getComputedStyle(doc.querySelector('[data-fl-node="background.video"]')).display).not.toBe('none');
  });

  it('adds no rule when every node is the structure\'s, as in every import without corrections', () => {
    const doc = render('<div data-fl-node="section"><p data-fl-node="title"></p></div>');

    expect(hideAdded(['section', 'title'], doc)).toEqual([]);
    expect(doc.head.querySelectorAll('style')).toHaveLength(0);
  });
});
