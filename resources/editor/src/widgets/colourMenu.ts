/**
 * The colour list (docs/specs/P7-EDITOR-UX.md §6g): a colour group's options as the colour widgets' SelectMenu lists them,
 * read from each option's swatch (DisplayBuilder::swatch()) and the Brand's CSS variables, in four groups:
 * - the colours that follow the background (an ink's swatch is its page tone's variable), detailed with what they
 *   take on the page;
 * - each Brand scale, its stops one strip of cells headed by the scale, detailed with their hex;
 * - the single colours (`--fl-c-<slug>`, a Figma file's «navy / bg»), detailed with their hex;
 * - the fixed colours: white, black, the registry's literals, a custom gradient, a stored value the group lacks.
 * A colour whose Brand variable the Brand does not write (a scale it switched off) paints nothing and is left out,
 * unless it is the value shown, which stays among the fixed colours, said to be off.
 */
import type { SelectMenuOption } from '../presets/ui/selectMenu';
import type { WidgetOption } from './types';

export const FOLLOWS_HEADING = 'Follows the background';
export const SINGLES_HEADING = 'Single colours';
export const FIXED_HEADING = 'Fixed colours';
export const OFF_DETAIL = 'Off in the Brand';

const VAR = /var\((--fl-[a-z0-9-]+)\)/g;
const GROUND = /^var\(--fl-ground-/;
const STOP = /^var\(--fl-(?!c-|ground-)([a-z0-9]+(?:-[a-z0-9]+)*)-(?:50|[1-9]00)\)$/;
const SINGLE = /^var\(--fl-c-[a-z0-9-]+\)$/;
const REFERENCE = /^var\(--fl-([a-z0-9-]+)\)$/;

/**
 * @pre options are a colour group's options in registry order; vars are the Brand's CSS variables (boot.brand.vars);
 *      shown is the value the widget shows (its own, else the inherited one), or null.
 * @post Returns the SelectMenu options of the docblock, in its four groups and, within each, registry order (a scale's
 *       group where its first stop comes); every scale stop is a strip; nothing is added that options lack.
 */
export function colourOptions(options: ReadonlyArray<WidgetOption>, vars: Readonly<Record<string, string>>, shown: string | null): SelectMenuOption[] {
  const names = new Map(options.flatMap((option) => (option.swatch === null ? [] : [[option.swatch, option.label] as const])));
  // A variable's value names the token it refers to, by its option's label where one has it, else reads as written.
  const nameOf = (value: string | undefined): string | null => {
    if (value === undefined) {
      return null;
    }
    const reference = REFERENCE.exec(value);
    return reference === null ? value : (names.get(value) ?? reference[1]!);
  };
  const follows: SelectMenuOption[] = [];
  const scales = new Map<string, SelectMenuOption[]>();
  const singles: SelectMenuOption[] = [];
  const fixed: SelectMenuOption[] = [];
  for (const option of options) {
    const swatch = option.swatch;
    const refs = swatch === null ? [] : [...swatch.matchAll(VAR)].map((match) => match[1]!);
    const base = { value: option.value, label: option.label, swatch };
    if (refs.some((ref) => vars[ref] === undefined)) {
      if (option.value === shown) {
        fixed.push({ ...base, group: FIXED_HEADING, detail: OFF_DETAIL });
      }
      continue;
    }
    const stop = swatch?.match(STOP) ?? null;
    if (swatch !== null && GROUND.test(swatch)) {
      follows.push({ ...base, group: FOLLOWS_HEADING, detail: nameOf(vars[refs[0]!]) });
    } else if (stop !== null) {
      const heading = stop[1]!.charAt(0).toUpperCase() + stop[1]!.slice(1);
      scales.set(heading, [...(scales.get(heading) ?? []), { ...base, group: heading, detail: nameOf(vars[refs[0]!]), strip: true }]);
    } else if (swatch !== null && SINGLE.test(swatch)) {
      singles.push({ ...base, group: SINGLES_HEADING, detail: nameOf(vars[refs[0]!]) });
    } else {
      fixed.push({ ...base, group: FIXED_HEADING, detail: null });
    }
  }
  return [...follows, ...[...scales.values()].flat(), ...singles, ...fixed];
}
