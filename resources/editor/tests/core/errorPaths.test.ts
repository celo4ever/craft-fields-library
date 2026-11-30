import { describe, expect, it } from 'vitest';
import { parseMessagePath, targetMessages } from '../../src/core/errorPaths';
import { nodeIds } from '../../src/core/manifest';
import { manifest } from './support';

const ids = nodeIds(manifest('hero'), 'default');

describe('parseMessagePath (N11)', () => {
  it('maps the real validate errors of FI §1.5 to node, group and key', () => {
    expect(parseMessagePath('settings.nodes.section.style.paddingAll.hover', ids)).toEqual({
      section: 'nodes',
      nodeId: 'section',
      field: 'style',
      group: 'paddingAll',
      key: 'hover',
    });
    expect(parseMessagePath('settings.nodes.section.style.textColor', ids)).toEqual({ section: 'nodes', nodeId: 'section', field: 'style', group: 'textColor' });
    expect(parseMessagePath('settings.nodes.ghost', ids)).toEqual({ section: 'nodes', nodeId: 'ghost' });
    expect(parseMessagePath('settings.toggles.image', ids)).toEqual({ section: 'toggles', name: 'image' });
  });

  it('takes the longest dotted node id', () => {
    expect(parseMessagePath('settings.nodes.heading.title.style.textSize.md:hover', ids)).toEqual({
      section: 'nodes',
      nodeId: 'heading.title',
      field: 'style',
      group: 'textSize',
      key: 'md:hover',
    });
    expect(parseMessagePath('settings.nodes.heading.title', ids)).toEqual({ section: 'nodes', nodeId: 'heading.title' });
  });

  it('falls back to the first node field for unknown dotted ids', () => {
    expect(parseMessagePath('settings.nodes.a.b.extra', [])).toEqual({ section: 'nodes', nodeId: 'a.b', field: 'extra' });
    expect(parseMessagePath('settings.nodes.content.bg.hover', ids)).toEqual({ section: 'nodes', nodeId: 'content', field: 'bg', name: 'hover' });
    expect(parseMessagePath('settings.nodes.button.ref', ids)).toEqual({ section: 'nodes', nodeId: 'button', field: 'ref' });
  });

  it('names the stateRefs key and the tag of a node, as SettingsValidator writes their paths (P10, P12)', () => {
    expect(parseMessagePath('settings.nodes.button.stateRefs.lg:itemHover', ids)).toEqual({ section: 'nodes', nodeId: 'button', field: 'stateRefs', key: 'lg:itemHover' });
    expect(parseMessagePath('settings.nodes.button.stateRefs', ids)).toEqual({ section: 'nodes', nodeId: 'button', field: 'stateRefs' });
    expect(parseMessagePath('settings.nodes.heading.title.tag', ids)).toEqual({ section: 'nodes', nodeId: 'heading.title', field: 'tag' });
    expect(parseMessagePath('settings.nodes.a.b.tag', [])).toEqual({ section: 'nodes', nodeId: 'a.b', field: 'tag' });
    expect(parseMessagePath('settings.nodes.a.b.stateRefs.groupHover', [])).toEqual({ section: 'nodes', nodeId: 'a.b', field: 'stateRefs', key: 'groupHover' });
  });

  it('recognizes meta fields and request-level paths', () => {
    expect(parseMessagePath('handle', ids)).toEqual({ section: 'meta', name: 'handle' });
    expect(parseMessagePath('', ids)).toEqual({ section: 'request' });
    expect(parseMessagePath('settings', ids)).toEqual({ section: 'request' });
    expect(parseMessagePath('presets[0].settings.refs.card', ids)).toEqual({ section: 'request' });
    expect(parseMessagePath('settings.samples.visual', ids)).toEqual({ section: 'samples', name: 'visual' });
  });

  it('attaches targets to messages', () => {
    const [message] = targetMessages([{ path: 'settings.nodes.image.style.borderRadius', code: 'invalid_value', message: 'x' }], ids);
    expect(message?.target.nodeId).toBe('image');
    expect(message?.code).toBe('invalid_value');
  });
});
