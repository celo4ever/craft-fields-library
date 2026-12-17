// The figma-prepare skill's groundCollection (its snippets.js), run on a fake figma and exported by the same file's
// exportFoundations: the collection «Ground» it builds from brand/grounds' colours is the one the foundations read
// (DESIGN-CONTRACT C22). Its export is frozen in tests/fixtures/figma/foundations-ground.json, which
// tests/Brand/FigmaFoundationsTest.php reads through FigmaFoundations::fromExport(); FL_UPDATE_GOLDENS=1 rewrites it.
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const snippets = readFileSync(join(here, '../../docs/figma/claude-skills/figma-prepare/references/snippets.js'), 'utf8');
const block = (pattern) => snippets.match(pattern)[0];
const build = new Function('figma', `${block(/const GROUND_TONES = [^\n]*\nconst groundCollection = async inks => \{[\s\S]*?\n\};\n/)}
${block(/const foundationsFingerprint = [\s\S]*?\n};\n/)}
${block(/const exportFoundations = async \(\) => \{[\s\S]*?\n\};\n/)}
return { groundCollection, exportFoundations };`);
const fixture = join(here, '../fixtures/figma/foundations-ground.json');

const TONES = ['page', 'tinted', 'dark', 'brand'];
// BrandGrounds::INKS, the names the foundations read as inks.
const INKS = ['ink-strong', 'ink', 'ink-body', 'ink-soft', 'ink-muted', 'ink-accent', 'ink-accent-strong', 'ink-surface', 'ink-surface-accent'];
// brand/grounds' shape: a colour per tone and ink, a translucent surface on the dark and brand tones.
const COLOURS = Object.fromEntries(TONES.map((tone, t) => [tone, Object.fromEntries(INKS.map((ink, i) => [ink,
  (tone === 'dark' || tone === 'brand') && ink === 'ink-surface' ? '#ffffff1a' : '#' + [t * 40 + 16, i * 24 + 8, 200 - t * 30].map((v) => v.toString(16).padStart(2, '0')).join('')]))]));

// Pre:  none
// Post: returns a fake file's figma, with the variable calls groundCollection and exportFoundations make, ids numbered
//       in the order things are made; collection(name, modes) adds a collection to it
function fakeFile() {
  const collections = [];
  const variables = [];
  let next = 0;
  const id = (kind) => `${kind}:${++next}`;
  const collection = (name, modes = ['Mode 1']) => {
    const c = {
      id: id('C'), name, variableIds: [], modes: modes.map((m) => ({ modeId: id('M'), name: m })),
      get defaultModeId() { return this.modes[0].modeId; },
      renameMode(modeId, to) { this.modes.find((m) => m.modeId === modeId).name = to; },
      addMode(to) { const modeId = id('M'); this.modes.push({ modeId, name: to }); return modeId; },
    };
    collections.push(c);
    return c;
  };
  const variable = (name, c, resolvedType) => {
    const v = { id: id('V'), name, resolvedType, scopes: ['ALL_SCOPES'], valuesByMode: {}, setValueForMode(mode, value) { this.valuesByMode[mode] = value; } };
    variables.push(v);
    c.variableIds.push(v.id);
    return v;
  };
  const figma = {
    variables: {
      getLocalVariableCollectionsAsync: async () => collections,
      getVariableByIdAsync: async (vid) => variables.find((v) => v.id === vid) ?? null,
      createVariableCollection: (name) => collection(name),
      createVariable: variable,
    },
    getLocalTextStylesAsync: async () => [],
    getLocalPaintStylesAsync: async () => [],
  };
  return { figma, collection, variable };
}

// Pre:  exported is an export; name a collection's
// Post: returns {modes: its mode names, inks: [{name, type, values {<mode name>: value}}]}
const readBack = (exported, name) => {
  const c = exported.collections.find((x) => x.name === name);
  const named = Object.fromEntries(c.modes.map((m) => [m.id, m.name]));
  return {
    modes: c.modes.map((m) => m.name),
    inks: exported.variables.filter((v) => v.collection === c.id).map((v) => ({ name: v.name, type: v.type, values: Object.fromEntries(Object.entries(v.values).map(([m, value]) => [named[m], value])) })),
  };
};

describe('the Ground collection figma-prepare builds from the Brand (groundCollection)', () => {
  it('makes the four tones its modes and the nine inks its colour variables, each tone the Brand\'s colour', async () => {
    const { figma } = fakeFile();
    const { groundCollection, exportFoundations } = build(figma);
    await groundCollection(COLOURS);
    const exported = await exportFoundations();

    expect(readBack(exported, 'Ground')).toEqual({
      modes: ['Page', 'Tinted', 'Dark', 'Brand'],
      inks: INKS.map((ink) => ({ name: ink, type: 'COLOR', values: { Page: COLOURS.page[ink], Tinted: COLOURS.tinted[ink], Dark: COLOURS.dark[ink], Brand: COLOURS.brand[ink] } })),
    });
    if (process.env.FL_UPDATE_GOLDENS === '1') writeFileSync(fixture, JSON.stringify(exported, null, 2) + '\n');
    expect(exported).toEqual(JSON.parse(readFileSync(fixture, 'utf8')));
  });

  it('brings a Ground collection already there up to date: its tone modes and its inks kept, by the names the importer reads', async () => {
    const { figma, collection, variable } = fakeFile();
    const ground = collection(' ground ', ['Page', 'Dark']);
    const accent = variable('Ink accent', ground, 'COLOR');
    const { groundCollection, exportFoundations } = build(figma);
    const made = await groundCollection(COLOURS);
    const back = readBack(await exportFoundations(), ' ground ');

    expect(made.collection).toBe(ground.id);
    expect(made.variables['ink-accent']).toBe(accent.id);
    expect(back.modes).toEqual(['Page', 'Dark', 'Tinted', 'Brand']);
    expect(back.inks.map((v) => v.name)).toEqual(['Ink accent', ...INKS.filter((ink) => ink !== 'ink-accent')]);
    expect(back.inks[0].values).toEqual({ Page: COLOURS.page['ink-accent'], Dark: COLOURS.dark['ink-accent'], Tinted: COLOURS.tinted['ink-accent'], Brand: COLOURS.brand['ink-accent'] });
  });
});
