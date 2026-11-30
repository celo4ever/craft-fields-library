import { describe, expect, it } from 'vitest';
import { EDITOR_HOOK_ATTRIBUTES, stripEditorHooks, tokenizeHtml } from '../../src/preview/source';
import { render } from '../frame/support';

describe('stripEditorHooks (E73, §4.5)', () => {
  it('removes every editor hook and keeps the rest of the markup byte for byte', () => {
    const html = '<div class="a" data-fl-node="section" data-fl-static="" data-fl-component="hero" data-fl-preset="u1">'
      + '<a href="#" data-fl-node="button" data-fl-static="inline-flex" data-fl-server>Go</a>'
      + '<div class="relative group" data-fl-dropdown="hover" data-fl-pinned><span data-fl-node=\'x\' title="data-fl-node=&quot;y&quot;">t</span></div></div>';
    expect(stripEditorHooks(html)).toBe(
      '<div class="a"><a href="#">Go</a><div class="relative group" data-fl-dropdown="hover"><span title="data-fl-node=&quot;y&quot;">t</span></div></div>',
    );
  });

  it('leaves text and attribute values that only mention a hook alone', () => {
    const html = '<p>Use data-fl-node="x" in templates</p>';
    expect(stripEditorHooks(html)).toBe(html);
    expect(stripEditorHooks('<span title="see data-fl-node x" data-fl-node="y">t</span>')).toBe('<span title="see data-fl-node x">t</span>');
  });

  it('strips every hook from real renders and keeps the runtime hooks (HOOKS.md)', () => {
    for (const key of ['hero-split', 'nav-links-left-open', 'testimonials-grid', 'faqs-accordion', 'entries-blog']) {
      const stripped = stripEditorHooks(render(key).html);
      for (const attribute of EDITOR_HOOK_ATTRIBUTES) {
        expect(stripped).not.toMatch(new RegExp(`<[^>]*\\s${attribute}[\\s=>]`));
      }
    }
    const nav = stripEditorHooks(render('nav-links-left-open').html);
    expect(nav).toContain('data-fl-dropdown="hover"');
    expect(nav).toContain('data-fl-toggle="fl-nav-p1-menu"');
    expect(stripEditorHooks(render('faqs-accordion').html)).toContain('data-fl-faq-toggle');
  });
});

describe('tokenizeHtml', () => {
  it('covers the input exactly', () => {
    for (const key of ['hero-split', 'nav-links-left-open', 'faqs-accordion', 'entries-blog']) {
      const html = render(key).html;
      expect(tokenizeHtml(html).map((token) => token.text).join('')).toBe(html);
    }
  });

  it('splits tags into punctuation, names, attributes and values', () => {
    const tokens = tokenizeHtml('<!-- c --><a href="#x" data-fl-faq-toggle>Hi &amp; bye</a><br/>');
    expect(tokens.map((token) => [token.kind, token.text])).toEqual([
      ['comment', '<!-- c -->'],
      ['punct', '<'],
      ['tag', 'a'],
      ['space', ' '],
      ['attr', 'href'],
      ['punct', '='],
      ['value', '"#x"'],
      ['space', ' '],
      ['attr', 'data-fl-faq-toggle'],
      ['punct', '>'],
      ['text', 'Hi '],
      ['entity', '&amp;'],
      ['text', ' bye'],
      ['punct', '</'],
      ['tag', 'a'],
      ['punct', '>'],
      ['punct', '<'],
      ['tag', 'br'],
      ['punct', '/>'],
    ]);
  });

  it('keeps a stray < as text', () => {
    const tokens = tokenizeHtml('a < b');
    expect(tokens.map((token) => token.kind)).toEqual(['text']);
  });
});
