/**
 * What the Animation input works out from a paste (docs/specs/ANIMATIONS.md), pure: the names it posts under, the
 * preview's style sheet and each colour's choice as the paste changes.
 */
import type { AnimationData, AnimationLabels, AnimationNames, BrandColor, SceneColor, TooLong } from './types';

/**
 * @pre pasteName is the name Craft gave the fallback's paste box (`…[paste]`).
 * @post Returns the names of the input's fields under the same base; null when the name is not a paste box's.
 */
export function namesFrom(pasteName: string): AnimationNames | null {
  const match = /^(.+)\[paste\]$/.exec(pasteName);
  if (match === null) {
    return null;
  }
  const base = match[1] as string;
  return { paste: `${base}[paste]`, label: `${base}[label]`, colors: `${base}[colors]` };
}

/**
 * @pre wrapper carries the data-fl-animation-input attribute or not.
 * @post Returns its data, or null when it is missing or malformed.
 */
export function readAnimationData(wrapper: Element): AnimationData | null {
  try {
    const data = JSON.parse(wrapper.getAttribute('data-fl-animation-input') ?? '') as AnimationData;
    return typeof data === 'object' && data !== null && Array.isArray(data.brandColors) && typeof data.labels === 'object' && typeof data.urls?.parse === 'string' ? data : null;
  } catch {
    return null;
  }
}

/**
 * @pre colors are a paste's scene colours; choices map a variable to the Brand colour chosen for it.
 * @post Returns each scene colour's choice: the one it had, else null (it keeps its own colour); a variable the
 *       paste no longer holds is dropped.
 */
export function carryChoices(colors: ReadonlyArray<SceneColor>, choices: Readonly<Record<string, string | null>>): Record<string, string | null> {
  return Object.fromEntries(colors.map((color) => [color.var, choices[color.var] ?? null]));
}

/**
 * @pre capsuleCss is the capsule's own rules; css the scene's; sceneClass its root's class; choices map a variable to a
 *      Brand colour slug or null.
 * @post Returns the preview's style sheet: the capsule's rules, the scene's, then a rule on the scene's root giving each
 *       chosen colour the Brand colour's value (the CP holds no Brand variables), as the site's capsule gives it its
 *       variable.
 */
export function previewCss(capsuleCss: string, css: string, sceneClass: string, choices: Readonly<Record<string, string | null>>, brandColors: ReadonlyArray<BrandColor>): string {
  const hex = new Map(brandColors.map((color) => [color.slug, color.hex]));
  const mapped = Object.entries(choices)
    .filter(([, slug]) => slug !== null && hex.has(slug))
    .map(([name, slug]) => `  ${name}: ${hex.get(slug as string) as string};`);
  return [capsuleCss, css, mapped.length === 0 ? '' : `.${sceneClass} {\n${mapped.join('\n')}\n}`].filter((part) => part !== '').join('\n');
}

/**
 * @pre html is the scene's HTML as the server's sanitizer wrote it.
 * @post Returns it in the scene's root, as the site's capsule draws it (Snippet::sceneHtml()).
 */
export function sceneHtml(html: string, sceneClass: string): string {
  return `<div class="${sceneClass}">${html}</div>`;
}

/**
 * @pre none.
 * @post Returns the notice of a paste over its limit: the paste's or the cleaned scene's label, its sizes in KB (rounded
 *       up) in place of `{size}` and `{limit}`.
 */
export function tooLongNotice(tooLong: TooLong, labels: Pick<AnimationLabels, 'tooLongPaste' | 'tooLongScene'>): string {
  const kb = (bytes: number): string => String(Math.ceil(bytes / 1024));
  return (tooLong.what === 'paste' ? labels.tooLongPaste : labels.tooLongScene).replace('{size}', kb(tooLong.bytes)).replace('{limit}', kb(tooLong.limit));
}

/**
 * @pre removed are the report's codes; issues map a code to its sentence.
 * @post Returns the sentence of each code, in order; a code with none shows as itself.
 */
export function issueSentences(removed: ReadonlyArray<string>, issues: Readonly<Record<string, string>>): string[] {
  return removed.map((code) => issues[code] ?? code);
}
