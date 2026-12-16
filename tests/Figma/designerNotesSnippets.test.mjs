// The figma-prepare skill's motion and type passes (its snippets.js, listMotion and listType), run on a fake figma: every
// note to the designer (references/designer-notes.md) is made from their rows, so each kind of row is checked whole, the
// roles the motion pass gives are the ones designer-notes.md defines (tests/Figma/DesignerNotesTest.php holds its table
// equal to MOTION_ROLES), and the type pass reads the Editor style guide's frozen export as that export states it.
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const snippets = readFileSync(join(here, '../../docs/figma/claude-skills/figma-prepare/references/snippets.js'), 'utf8');
const block = (pattern, returns) => new Function('figma', `${snippets.match(pattern)[0]}\nreturn ${returns};`);
const motionPass = block(/const MOTION_ROLES = [^\n]*\nconst listMotion = async ids => \{[\s\S]*?\n\};\n/, '{ MOTION_ROLES, listMotion }');
const typePass = block(/const listType = async ids => \{[\s\S]*?\n\};\n/, 'listType');

// Pre:  none
// Post: returns a fake file: node(props, children) adds a node (its children's parent set, findAll over its subtree)
//       and figma the Plugin API calls the passes make, reading what was added
function fakeFile({ collections = [], variables = [], textStyles = [] } = {}) {
  const nodes = new Map();
  const node = (props, children = []) => {
    const n = { visible: true, reactions: [], ...props, children };
    n.findAll = pred => n.children.flatMap(k => [...(pred(k) ? [k] : []), ...k.findAll(pred)]);
    for (const k of children) k.parent = n;
    nodes.set(n.id, n);
    return n;
  };
  const figma = {
    mixed: Symbol('mixed'),
    getNodeByIdAsync: async id => nodes.get(id) ?? null,
    getLocalTextStylesAsync: async () => textStyles,
    variables: {
      getLocalVariableCollectionsAsync: async () => collections,
      getVariableByIdAsync: async id => variables.find(v => v.id === id) ?? null,
    },
  };
  return { node, figma };
}

const alias = id => ({ type: 'VARIABLE_ALIAS', id });
const change = (destinationId, transition = null) => ({ type: 'NODE', navigation: 'CHANGE_TO', destinationId, transition });
const ease = (type, duration, extra = {}) => ({ type, duration, easing: { type: 'EASE_OUT', ...extra } });

describe('the motion pass (listMotion)', () => {
  // A card set with a hover, a press and a phone menu (C16): its toggle an instance of an icon set, which changes to the
  // Open variant and swaps its own drawing on hover; the open menu's links navigate, open a popup, swap it, go back and
  // close the menu after a while.
  const run = async () => {
    const { node, figma } = fakeFile();
    const icons = node({ id: 'icons', type: 'COMPONENT_SET', name: 'Icon' }, [
      node({ id: 'menu', type: 'COMPONENT', name: 'Name=Menu', variantProperties: { Name: 'Menu' } }),
      node({ id: 'close', type: 'COMPONENT', name: 'Name=Close', variantProperties: { Name: 'Close' } }),
    ]);
    node({ id: 'about', type: 'FRAME', name: 'About' });
    node({ id: 'dialog', type: 'FRAME', name: 'Dialog' });
    node({ id: 'dialog2', type: 'FRAME', name: 'Dialog 2' });
    const toggle = node({
      id: 'toggle', type: 'INSTANCE', name: 'Toggle',
      getMainComponentAsync: async () => icons.children[0],
      reactions: [
        { trigger: { type: 'ON_CLICK' }, actions: [change('open', ease('DISSOLVE', 0.2))] },
        { trigger: { type: 'ON_HOVER' }, actions: [change('close', ease('SMART_ANIMATE', 0.12))] },
      ],
    }, [node({ id: 'glyph', type: 'VECTOR', name: 'Glyph', reactions: [{ trigger: { type: 'ON_CLICK' }, actions: [change('hover')] }] })]);
    const set = node({ id: 'card', type: 'COMPONENT_SET', name: 'Card' }, [
      node({
        id: 'default', type: 'COMPONENT', name: 'State=Default, Menu=Closed', variantProperties: { State: 'Default', Menu: 'Closed' },
        reactions: [{ trigger: { type: 'MOUSE_ENTER', delay: 0 }, actions: [change('hover', ease('SMART_ANIMATE', 0.3))] }],
      }, [
        node({ id: 'bar', type: 'FRAME', name: 'Bar' }, [toggle]),
        node({ id: 'hidden', type: 'FRAME', name: 'Hidden', visible: false, reactions: [{ trigger: { type: 'ON_CLICK' }, actions: [change('open')] }] }),
      ]),
      node({
        id: 'hover', type: 'COMPONENT', name: 'State=Hover, Menu=Closed', variantProperties: { State: 'Hover', Menu: 'Closed' },
        reactions: [
          { trigger: { type: 'MOUSE_LEAVE', delay: 0.05 }, actions: [change('default', ease('SMART_ANIMATE', 0.3))] },
          { trigger: { type: 'ON_PRESS' }, actions: [change('pressed', { type: 'SMART_ANIMATE', duration: 0.1, easing: { type: 'CUSTOM_CUBIC_BEZIER', easingFunctionCubicBezier: { x1: 0.22, y1: 1, x2: 0.36, y2: 1.000001 } } })] },
        ],
      }),
      node({ id: 'pressed', type: 'COMPONENT', name: 'State=Pressed, Menu=Closed', variantProperties: { State: 'Pressed', Menu: 'Closed' } }),
      node({
        id: 'open', type: 'COMPONENT', name: 'State=Default, Menu=Open', variantProperties: { State: 'Default', Menu: 'Open' },
        reactions: [{ trigger: { type: 'AFTER_TIMEOUT', timeout: 3 }, actions: [change('default')] }],
      }, [
        node({ id: 'link', type: 'TEXT', name: 'About', reactions: [{ trigger: { type: 'ON_CLICK' }, actions: [{ type: 'NODE', navigation: 'NAVIGATE', destinationId: 'about', transition: { type: 'DISSOLVE', duration: 0.3, easing: { type: 'EASE_IN_AND_OUT' } } }] }] }),
        node({ id: 'more', type: 'TEXT', name: 'More', reactions: [
          { trigger: { type: 'ON_CLICK' }, actions: [{ type: 'NODE', navigation: 'OVERLAY', destinationId: 'dialog', transition: null }] },
          { trigger: { type: 'ON_DRAG' }, actions: [{ type: 'NODE', navigation: 'SWAP', destinationId: 'dialog2', transition: { type: 'MOVE_IN', direction: 'LEFT', duration: 0.4, easing: { type: 'CUSTOM_SPRING', easingFunctionSpring: { mass: 1, stiffness: 300, damping: 26, initialVelocity: 0 } } } }] },
        ] }),
        node({ id: 'back', type: 'TEXT', name: 'Back', reactions: [{ trigger: { type: 'ON_CLICK' }, actions: [{ type: 'BACK' }, { type: 'URL', url: 'https://example.com' }] }] }),
        node({ id: 'leftover', type: 'FRAME', name: 'Leftover', reactions: [{ trigger: { type: 'ON_CLICK' }, action: null, actions: [] }] }),
      ]),
    ]);
    const { MOTION_ROLES, listMotion } = motionPass(figma);

    return { MOTION_ROLES, rows: (await listMotion({ Card: set.id })).Card };
  };

  it('lists every action of the set, a nested instance\'s own, and none inside an instance or on a hidden layer', async () => {
    const { rows } = await run();
    expect(rows.map(({ variant, layer, trigger }) => `${variant} · ${layer} · ${trigger}`)).toEqual([
      'State=Default, Menu=Closed · null · MOUSE_ENTER',
      'State=Default, Menu=Closed · Bar › Toggle · ON_CLICK',
      'State=Default, Menu=Closed · Bar › Toggle · ON_HOVER',
      'State=Hover, Menu=Closed · null · MOUSE_LEAVE',
      'State=Hover, Menu=Closed · null · ON_PRESS',
      'State=Default, Menu=Open · null · AFTER_TIMEOUT',
      'State=Default, Menu=Open · About · ON_CLICK',
      'State=Default, Menu=Open · More · ON_CLICK',
      'State=Default, Menu=Open · More · ON_DRAG',
      'State=Default, Menu=Open · Back · ON_CLICK',
      'State=Default, Menu=Open · Back · ON_CLICK',
      'State=Default, Menu=Open · Leftover · ON_CLICK',
    ]);
  });

  it('reads a hover, its change back and a press, each whole', async () => {
    const { rows } = await run();
    expect(rows[0]).toEqual({
      variant: 'State=Default, Menu=Closed', layer: null, trigger: 'MOUSE_ENTER', delayMs: 0, navigation: 'CHANGE_TO',
      to: 'State=Hover, Menu=Closed', changes: { State: ['Default', 'Hover'] }, role: 'hover', transition: 'SMART_ANIMATE', ms: 300, curve: 'EASE_OUT',
    });
    expect(rows[3]).toEqual({
      variant: 'State=Hover, Menu=Closed', layer: null, trigger: 'MOUSE_LEAVE', delayMs: 50, navigation: 'CHANGE_TO',
      to: 'State=Default, Menu=Closed', changes: { State: ['Hover', 'Default'] }, role: 'hover', transition: 'SMART_ANIMATE', ms: 300, curve: 'EASE_OUT',
    });
    expect(rows[4]).toEqual({
      variant: 'State=Hover, Menu=Closed', layer: null, trigger: 'ON_PRESS', navigation: 'CHANGE_TO', to: 'State=Pressed, Menu=Closed',
      changes: { State: ['Hover', 'Pressed'] }, role: 'press', transition: 'SMART_ANIMATE', ms: 100, curve: 'CUSTOM_CUBIC_BEZIER', bezier: [0.22, 1, 0.36, 1],
    });
  });

  it('reads a menu toggle on a nested instance against the set, and its own swap against its icon set', async () => {
    const { rows } = await run();
    expect(rows[1]).toEqual({
      variant: 'State=Default, Menu=Closed', layer: 'Bar › Toggle', trigger: 'ON_CLICK', navigation: 'CHANGE_TO', to: 'State=Default, Menu=Open',
      changes: { Menu: ['Closed', 'Open'] }, role: 'state', transition: 'DISSOLVE', ms: 200, curve: 'EASE_OUT',
    });
    expect(rows[2]).toEqual({
      variant: 'State=Default, Menu=Closed', layer: 'Bar › Toggle', trigger: 'ON_HOVER', navigation: 'CHANGE_TO', to: 'Icon › Name=Close',
      changes: { Name: ['Menu', 'Close'] }, role: 'state', transition: 'SMART_ANIMATE', ms: 120, curve: 'EASE_OUT',
    });
  });

  it('reads what starts by itself, a page change, a popup, a swap, the actions that go to no node and a trigger with none', async () => {
    const { rows } = await run();
    expect(rows.slice(5)).toEqual([
      {
        variant: 'State=Default, Menu=Open', layer: null, trigger: 'AFTER_TIMEOUT', timeoutMs: 3000, navigation: 'CHANGE_TO', to: 'State=Default, Menu=Closed',
        changes: { Menu: ['Open', 'Closed'] }, role: 'state', transition: null, ms: null, curve: null,
      },
      {
        variant: 'State=Default, Menu=Open', layer: 'About', trigger: 'ON_CLICK', navigation: 'NAVIGATE', to: 'About', changes: null, role: 'page',
        transition: 'DISSOLVE', ms: 300, curve: 'EASE_IN_AND_OUT',
      },
      {
        variant: 'State=Default, Menu=Open', layer: 'More', trigger: 'ON_CLICK', navigation: 'OVERLAY', to: 'Dialog', changes: null, role: 'popup',
        transition: null, ms: null, curve: null,
      },
      {
        variant: 'State=Default, Menu=Open', layer: 'More', trigger: 'ON_DRAG', navigation: 'SWAP', to: 'Dialog 2', changes: null, role: 'popup',
        transition: 'MOVE_IN', ms: 400, curve: 'CUSTOM_SPRING', spring: { mass: 1, stiffness: 300, damping: 26 },
      },
      { variant: 'State=Default, Menu=Open', layer: 'Back', trigger: 'ON_CLICK', navigation: 'BACK', to: null, changes: null, role: null, transition: null, ms: null, curve: null },
      { variant: 'State=Default, Menu=Open', layer: 'Back', trigger: 'ON_CLICK', navigation: 'URL', to: null, changes: null, role: null, transition: null, ms: null, curve: null },
      { variant: 'State=Default, Menu=Open', layer: 'Leftover', trigger: 'ON_CLICK', navigation: null, to: null, changes: null, role: null, transition: null, ms: null, curve: null },
    ]);
  });

  it('gives every role it declares, and no other', async () => {
    const { MOTION_ROLES, rows } = await run();
    const given = new Set(rows.map(r => r.role));
    given.delete(null);
    expect([...given].sort()).toEqual([...MOTION_ROLES].sort());
  });
});

describe('the type pass (listType)', () => {
  const R = v => Math.round(v * 10000) / 10000;

  it('reads the Editor style guide\'s text styles per Font Size mode as its frozen export states them', async () => {
    const exported = JSON.parse(readFileSync(join(here, '../fixtures/figma/foundations-editor-style-guide.json'), 'utf8'));
    const collections = exported.collections.map(c => ({
      id: c.id, name: c.name, defaultModeId: c.defaultModeId, modes: c.modes.map(m => ({ modeId: m.id, name: m.name })),
      variableIds: exported.variables.filter(v => v.collection === c.id).map(v => v.id),
    }));
    const variables = exported.variables.map(v => ({
      id: v.id, name: v.name, variableCollectionId: v.collection,
      valuesByMode: Object.fromEntries(Object.entries(v.values).map(([mode, value]) => [mode, value && value.alias ? alias(value.alias) : value])),
    }));
    const textStyles = exported.textStyles.map(s => ({
      id: `S:${s.key}`, name: s.name, fontName: { family: s.family, style: s.style }, fontSize: s.size, textCase: s.textCase,
      lineHeight: s.lineHeight, letterSpacing: s.letterSpacing,
      boundVariables: Object.fromEntries([['fontSize', s.sizeVariable], ['lineHeight', s.lineHeightVariable], ['letterSpacing', s.letterSpacingVariable]].filter(([, id]) => id).map(([k, id]) => [k, alias(id)])),
    }));
    const { figma } = fakeFile({ collections, variables, textStyles });
    const rows = await typePass(figma)({});

    const fontSize = exported.collections.find(c => c.name === 'Font Size');
    expect(rows).toHaveLength(17);
    rows.forEach((row, i) => {
      const s = exported.textStyles[i];
      const size = exported.variables.find(v => v.id === s.sizeVariable).values;
      expect(row).toEqual({
        name: s.name, family: s.family, fontStyle: s.style, italic: false, case: s.textCase, kind: s.name.startsWith('Marks/') ? 'mark' : 'body', marks: [],
        modes: Object.fromEntries(fontSize.modes.map(m => [m.name, { size: R(size[m.id]), lineHeight: R(s.lineHeight.value / 100), letterSpacing: R(s.letterSpacing.value / 100) }])),
      });
    });
    expect(rows.find(r => r.name === 'display').modes).toEqual({
      Desktop: { size: 90, lineHeight: 0.99, letterSpacing: -0.075 },
      Mobile: { size: 40, lineHeight: 0.99, letterSpacing: -0.075 },
    });
  });

  // A file of its own: a Font Size collection with Desktop and Mobile, a primitive collection a size aliases, a heading
  // whose line height and tracking are px variables, a body style in px, a caption with an automatic line height, an
  // italic quote, a mark, and a set whose #h2 and #h3 layers name the headings (one of them a text of mixed styles).
  const file = () => {
    const sizes = { id: 'fs', name: 'Font Size', defaultModeId: 'd', modes: [{ modeId: 'd', name: 'Desktop' }, { modeId: 'm', name: 'Mobile' }] };
    const primitives = { id: 'p', name: 'Primitives', defaultModeId: 'p1', modes: [{ modeId: 'p1', name: 'Value' }] };
    const variables = [
      { id: 'v:h2', variableCollectionId: 'fs', valuesByMode: { d: 40, m: 28 } },
      { id: 'v:h2lh', variableCollectionId: 'fs', valuesByMode: { d: 44, m: 33.6 } },
      { id: 'v:h2ls', variableCollectionId: 'fs', valuesByMode: { d: -0.8, m: -0.28 } },
      { id: 'v:h3', variableCollectionId: 'fs', valuesByMode: { d: alias('v:24'), m: 20 } },
      { id: 'v:24', variableCollectionId: 'p', valuesByMode: { p1: 24 } },
    ];
    const style = (id, name, props) => ({ id, name, fontName: { family: 'Inter', style: 'Regular' }, textCase: 'ORIGINAL', boundVariables: {}, letterSpacing: { unit: 'PERCENT', value: 0 }, lineHeight: { unit: 'PERCENT', value: 150 }, ...props });
    const textStyles = [
      style('s:h2', 'Heading 2', { fontSize: 40, boundVariables: { fontSize: alias('v:h2'), lineHeight: alias('v:h2lh'), letterSpacing: alias('v:h2ls') } }),
      style('s:h3', 'Heading 3', { fontSize: 24, fontName: { family: 'Inter', style: 'Semi Bold' }, boundVariables: { fontSize: alias('v:h3') } }),
      style('s:body', 'Body', { fontSize: 16, lineHeight: { unit: 'PIXELS', value: 24 }, letterSpacing: { unit: 'PIXELS', value: -0.32 } }),
      style('s:caption', 'Caption', { fontSize: 12, lineHeight: { unit: 'AUTO' }, textCase: 'UPPER' }),
      style('s:quote', 'Quote', { fontSize: 20, fontName: { family: 'Lora', style: 'Medium Italic' } }),
      style('s:mark', 'Marks/Accent', { fontSize: 16 }),
    ];
    return { collections: [sizes, primitives], variables, textStyles };
  };
  const marked = (node, figma) => node({ id: 'set', type: 'COMPONENT_SET', name: 'Section' }, [
    node({ id: 'v1', type: 'COMPONENT', name: 'Breakpoint=Desktop' }, [
      node({ id: 't1', type: 'TEXT', name: 'Title #h2', textStyleId: 's:h2' }),
      node({ id: 'card', type: 'INSTANCE', name: 'Card' }, [
        node({ id: 't2', type: 'TEXT', name: 'Name #h3', textStyleId: figma.mixed, getStyledTextSegments: () => [{ textStyleId: 's:h3' }, { textStyleId: 's:h2' }] }),
      ]),
      node({ id: 't3', type: 'TEXT', name: 'Lead', textStyleId: 's:body' }),
    ]),
  ]);

  it('reads variables in px, an alias in its own collection, px and automatic values, italics, marks and #h marks', async () => {
    const { node, figma } = fakeFile(file());
    const set = marked(node, figma);
    const rows = Object.fromEntries((await typePass(figma)({ Section: set.id })).map(r => [r.name, r]));

    expect(rows['Heading 2']).toEqual({
      name: 'Heading 2', family: 'Inter', fontStyle: 'Regular', italic: false, case: 'ORIGINAL', kind: 'heading', marks: ['#h2', '#h3'],
      modes: { Desktop: { size: 40, lineHeight: 1.1, letterSpacing: -0.02 }, Mobile: { size: 28, lineHeight: 1.2, letterSpacing: -0.01 } },
    });
    expect(rows['Heading 3']).toMatchObject({ kind: 'heading', marks: ['#h3'], fontStyle: 'Semi Bold', modes: { Desktop: { size: 24, lineHeight: 1.5 }, Mobile: { size: 20, lineHeight: 1.5 } } });
    expect(rows.Body).toMatchObject({ kind: 'body', marks: [], modes: { Desktop: { size: 16, lineHeight: 1.5, letterSpacing: -0.02 } } });
    expect(rows.Caption).toMatchObject({ case: 'UPPER', modes: { Mobile: { size: 12, lineHeight: 'auto', letterSpacing: 0 } } });
    expect(rows.Quote).toMatchObject({ italic: true, kind: 'body' });
    expect(rows['Marks/Accent']).toMatchObject({ kind: 'mark', marks: [] });
  });

  it('reads one mode, all, in a file with no Font Size collection', async () => {
    const { collections, variables, textStyles } = file();
    const { figma } = fakeFile({ collections: collections.filter(c => c.name !== 'Font Size'), variables, textStyles: textStyles.slice(2, 3) });
    expect(await typePass(figma)({})).toEqual([{
      name: 'Body', family: 'Inter', fontStyle: 'Regular', italic: false, case: 'ORIGINAL', kind: 'body', marks: [],
      modes: { all: { size: 16, lineHeight: 1.5, letterSpacing: -0.02 } },
    }]);
  });
});
