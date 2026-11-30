import { describe, expect, it } from 'vitest';
import { contentPlace, defaultKeptText, deleteBlockedText, reliesOnDefault, usageKinds } from '../../src/presets/usage';
import type { ContentUsage, PresetUsage, Usage } from '../../src/types/api';

// The wording of a preset's users (API5, code review B22): content with no preset of its own relies on its
// component's default and is named as such, beside the users that chose the preset.

/**
 * @pre none.
 * @post Returns a content user of page 10's Hero field, with overrides.
 */
function content(overrides: Partial<ContentUsage> = {}): ContentUsage {
  return { elementId: 100, siteId: 1, title: 'Engine', cpEditUrl: null, type: 'entry', field: 'fl_hero_dropdown', fieldName: 'Hero', rootId: 10, ...overrides };
}

/**
 * @pre none.
 * @post Returns a preset user through via.
 */
function preset(via: PresetUsage['via']): PresetUsage {
  return { uid: `u-${via}`, component: 'cta', handle: 'text-left', via };
}

describe('usage wording', () => {
  it('names a content user «element › field», falling back to the element id and the handle', () => {
    expect(contentPlace(content())).toBe('Engine › Hero');
    expect(contentPlace(content({ title: null, fieldName: undefined }))).toBe('Element 100 › fl_hero_dropdown');
    expect(contentPlace(content({ fieldName: '' }))).toBe('Engine › fl_hero_dropdown');
    const hidden: ContentUsage = { siteId: 1, title: null, cpEditUrl: null, hidden: true, type: 'entry', field: 'fl_hero_dropdown', fieldName: 'Hero' };
    expect(contentPlace(hidden), 'a place the user may not view, which the server sends without its ids').toBe('A place you can’t view › Hero');
    expect(reliesOnDefault(content({ via: 'default' }))).toBe(true);
    expect(reliesOnDefault(content())).toBe(false);
  });

  it('counts the blocking users by kind, never the revisions', () => {
    const usage: Usage = {
      content: [content(), content({ via: 'default' }), content({ via: 'default', type: 'draft' }), content({ type: 'revision' }), content({ type: 'revision', via: 'default' })],
      presets: [preset('ref'), preset('refs'), preset('default')],
    };
    expect(usageKinds(usage)).toEqual({ direct: 3, relyingContent: 2, relyingPresets: 1 });
  });

  it('counts a page template that uses the preset as a direct user', () => {
    const usage: Usage = { content: [], presets: [], templates: [{ uid: 't1', handle: 'home', name: 'Home', paths: ['sections.0.preset'] }] };
    expect(usageKinds(usage)).toEqual({ direct: 1, relyingContent: 0, relyingPresets: 0 });
    expect(deleteBlockedText(usage, 'section')).toBe('This preset is still in use, so it cannot be deleted. Change these to another preset first, then delete it.');
  });

  it('says what to do before a delete: change the direct users, make another preset the default, or both', () => {
    expect(deleteBlockedText({ content: [content()], presets: [] }, 'hero')).toBe(
      'This preset is still in use, so it cannot be deleted. Change these to another preset first, then delete it.',
    );
    expect(deleteBlockedText({ content: [content({ via: 'default' })], presets: [] }, 'hero')).toBe(
      'This preset is the hero default and these rely on it, so it cannot be deleted. Make another hero preset the default first, then delete it.',
    );
    expect(deleteBlockedText({ content: [], presets: [preset('default')] }, 'button-style')).toBe(
      'This preset is the button-style default and these rely on it, so it cannot be deleted. Make another button-style preset the default first, then delete it.',
    );
    expect(deleteBlockedText({ content: [content(), content({ via: 'default' })], presets: [] }, 'hero')).toBe(
      'This preset is still in use, so it cannot be deleted. Change the ones that chose it to another preset and make another hero preset the default for the ones that rely on it, then delete it.',
    );
    expect(deleteBlockedText({ content: [content({ via: 'default' })], presets: [] })).toBe(
      'This preset is the default and these rely on it, so it cannot be deleted. Make another preset the default first, then delete it.',
    );
  });

  it('says who keeps a preset the default', () => {
    expect(defaultKeptText('Split', { content: [content({ via: 'default' })], presets: [] })).toBe('“Split” stays the default: blocks with no preset of their own still rely on it.');
    expect(defaultKeptText('Primary', { content: [], presets: [preset('default')] })).toBe('“Primary” stays the default: presets still fall back to it.');
    expect(defaultKeptText('Primary', { content: [content({ via: 'default' })], presets: [preset('default')] })).toBe('“Primary” stays the default: blocks and presets still rely on it.');
  });
});
