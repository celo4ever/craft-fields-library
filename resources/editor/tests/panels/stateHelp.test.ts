import { describe, expect, it } from 'vitest';
import { helpScenes } from '../../src/panels/stateHelp';

describe('the Activates on help (P9, P10, P13)', () => {
  const hover = [
    { state: 'hover', label: 'This element' },
    { state: 'itemHover', label: 'The item' },
    { state: 'groupHover', label: 'The component' },
  ];

  it('shows each hover choice where its pointer rests and which cards change, marking the one in use', () => {
    expect(helpScenes(hover, 'itemHover').map((scene) => [scene.state, scene.label, scene.pointer, scene.lit, scene.current])).toEqual([
      ['hover', 'This element', 'title', [1], false],
      ['itemHover', 'The item', 'card', [1], true],
      ['groupHover', 'The component', 'section', [1, 2], false],
    ]);
  });

  it('shows a style\'s element changing while the pointer is anywhere on its button (P13)', () => {
    expect(helpScenes([hover[0]!, { state: 'styleHover', label: 'The button' }], 'styleHover').map((scene) => [scene.state, scene.label, scene.pointer, scene.lit, scene.current])).toEqual([
      ['hover', 'This element', 'title', [1], false],
      ['styleHover', 'The button', 'card', [1], true],
    ]);
  });

  it('keeps the strip\'s choices only, and offers no help for a tab without scenes', () => {
    expect(helpScenes([hover[0]!, hover[2]!], 'hover').map((scene) => scene.state)).toEqual(['hover', 'groupHover']);
    expect(helpScenes([{ state: 'active', label: 'This element' }, { state: 'activeTab', label: 'Its tab' }], 'active')).toEqual([]);
  });
});
