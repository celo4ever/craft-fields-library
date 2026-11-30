import { describe, expect, it } from 'vitest';
import { findNode } from '../../src/core/manifest';
import { effectiveTag, tagLabel, tagOptions } from '../../src/panels/tags';
import { manifest } from '../core/support';

describe('the HTML tag choices (P12)', () => {
  const title = findNode(manifest('hero'), 'default', 'heading.title');

  it('labels the heading levels and the paragraph for people', () => {
    expect(tagLabel('h1')).toBe('Heading 1 (H1)');
    expect(tagLabel('h6')).toBe('Heading 6 (H6)');
    expect(tagLabel('p')).toBe('Paragraph (P)');
  });

  it('offers a text its tags, the manifest\'s marked as the default, and none to a node whose tag is fixed', () => {
    expect(tagOptions(title).map((option) => option.label)).toEqual([
      'Heading 1 (H1) · default', 'Heading 2 (H2)', 'Heading 3 (H3)', 'Heading 4 (H4)', 'Heading 5 (H5)', 'Heading 6 (H6)', 'Paragraph (P)',
    ]);
    expect(tagOptions(title).map((option) => option.value)).toEqual(['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p']);
    expect(tagOptions(findNode(manifest('hero'), 'default', 'heading.description'))).toEqual([]);
    expect(tagOptions(null)).toEqual([]);
  });

  it('renders with the preset\'s tag, else the manifest\'s', () => {
    expect(effectiveTag(title, 'h2')).toBe('h2');
    expect(effectiveTag(title, undefined)).toBe('h1');
    expect(effectiveTag(null, 'h2')).toBeNull();
  });
});
