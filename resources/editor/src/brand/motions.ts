/**
 * The Brand page's motions (docs/specs/MOTION.md): the twin of PHP brand\BrandMotions' parse and write, which the server
 * checks again on save, CSS pasted from a design tool (Claude Design's @keyframes) read into motions, and each motion's
 * specimen CSS. A keyframe the parser refuses never reaches the page's style sheet.
 */
import type { BrandModel, BrandMotion, BrandTiming, MotionDurationToken, MotionKeyframe } from './types';

/** The library's motions every Brand keeps (PHP BrandMotions::LIBRARY), which the page edits but never removes. */
export const LIBRARY_MOTIONS: ReadonlyArray<string> = ['fade-in', 'rise', 'drop', 'slide-in-left', 'slide-in-right', 'pop', 'zoom-out', 'blur-in', 'reveal-up', 'typing', 'wiggle', 'shake', 'bounce', 'pulse', 'float', 'spin', 'blink', 'parallax-5', 'parallax-10', 'parallax-15'];

/** The properties a keyframe may animate (PHP BrandMotions::PROPERTIES). */
export const MOTION_PROPERTIES: ReadonlyArray<string> = ['opacity', 'transform', 'translate', 'scale', 'rotate', 'filter', 'clip-path', 'background-position', 'letter-spacing', 'color', 'background-color', 'box-shadow'];

/** The easings the page offers; any other cubic-bezier() or steps() is typed. */
/** The Brand curves a motion's easing may name (PHP BrandMotions::EASING_TOKENS), each with the timing token it reads. */
export const MOTION_EASING_TOKENS: Readonly<Record<string, 'easeOut' | 'easeInOut'>> = { 'brand-out': 'easeOut', 'brand-in-out': 'easeInOut' };

/** The Brand durations a motion may follow (PHP BrandMotions::DURATION_TOKENS). */
export const MOTION_DURATION_TOKENS: ReadonlyArray<MotionDurationToken> = ['fast', 'base', 'slow'];

export const MOTION_EASINGS: ReadonlyArray<string> = ['linear', 'ease', 'ease-in', 'ease-out', 'ease-in-out', 'cubic-bezier(0.2, 0.8, 0.2, 1)', 'cubic-bezier(0.34, 1.56, 0.64, 1)'];

const SELECTOR = /^(?:from|to|(?:100|[1-9]?\d)(?:\.\d+)?%)$/;
/** A motion's keyframes as text, at most (PHP BrandMotions::MAX_KEYFRAMES). */
export const MAX_KEYFRAMES = 8192;
const VALUE = /^[a-zA-Z0-9\s.,%()#+\-/]+$/;
const FORBIDDEN = /url\(|image-set\(|expression\(|var\((?!--fl-[a-z0-9-]+\))/i;
const EASING = /^(?:linear|ease|ease-in|ease-out|ease-in-out|step-start|step-end|cubic-bezier\(\s*-?\d*\.?\d+\s*,\s*-?\d*\.?\d+\s*,\s*-?\d*\.?\d+\s*,\s*-?\d*\.?\d+\s*\)|steps\(\s*\d{1,3}\s*(?:,\s*(?:jump-start|jump-end|jump-none|jump-both|start|end)\s*)?\))$/;

/**
 * @pre none.
 * @post Returns the keyframes of css (a keyframe rule's body), or null when anything in it is no keyframe of allowed
 *       properties and plain values, when a value's parentheses do not balance, or when it is longer than MAX_KEYFRAMES
 *       (PHP BrandMotions::parse(); tests/fixtures/brand/motion-keyframes.json holds both to the same cases).
 */
export function parseKeyframes(css: string): MotionKeyframe[] | null {
  if (css.length > MAX_KEYFRAMES) {
    return null;
  }
  const text = css.replace(/\/\*[\s\S]*?\*\//g, '').trim();
  const blocks = [...text.matchAll(/([^{}]+)\{([^{}]*)\}/g)];
  if (text === '' || blocks.length === 0 || text.replace(/[^{}]+\{[^{}]*\}/g, '').trim() !== '') {
    return null;
  }
  const keyframes: MotionKeyframe[] = [];
  for (const [, selectors = '', body = ''] of blocks) {
    const at = selectors.split(',').map((s) => s.trim().toLowerCase());
    if (!at.every((s) => SELECTOR.test(s))) {
      return null;
    }
    const declarations: Array<[string, string]> = [];
    for (const declaration of body.split(';').map((d) => d.trim()).filter((d) => d !== '')) {
      const colon = declaration.indexOf(':');
      const property = colon === -1 ? '' : declaration.slice(0, colon).trim().toLowerCase();
      const value = colon === -1 ? '' : declaration.slice(colon + 1).trim().replace(/\s+/g, ' ');
      if (!MOTION_PROPERTIES.includes(property) || value === '' || !VALUE.test(value) || !balanced(value) || FORBIDDEN.test(value)) {
        return null;
      }
      declarations.push([property, value]);
    }
    keyframes.push({ at, declarations });
  }
  return keyframes;
}

/**
 * @pre none.
 * @post Returns whether every parenthesis of value closes one opened before it, and all close.
 */
function balanced(value: string): boolean {
  let depth = 0;
  for (const character of value) {
    depth += character === '(' ? 1 : character === ')' ? -1 : 0;
    if (depth < 0) {
      return false;
    }
  }
  return depth === 0;
}

/**
 * @pre keyframes are parseKeyframes()'.
 * @post Returns them as CSS, one keyframe a line (PHP BrandMotions::write()).
 */
export function writeKeyframes(keyframes: ReadonlyArray<MotionKeyframe>): string {
  return keyframes.map((k) => `${k.at.join(', ')} { ${k.declarations.map(([p, v]) => `${p}: ${v}`).join('; ')} }`).join('\n');
}

/**
 * @pre none.
 * @post Returns whether easing is a CSS timing function the server accepts.
 */
export function validEasing(easing: string): boolean {
  return Object.hasOwn(MOTION_EASING_TOKENS, easing.trim()) || EASING.test(easing.trim());
}

/**
 * @pre motion's duration and easing are valid.
 * @post Returns its duration and easing as CSS values, a Brand token as its variable (PHP BrandMotions::timingCss()).
 */
export function motionTimingCss(motion: BrandMotion): [string, string] {
  const duration = typeof motion.duration === 'number' ? `${motion.duration}ms` : `var(--fl-duration-${motion.duration})`;
  const easing = Object.hasOwn(MOTION_EASING_TOKENS, motion.easing) ? `var(--fl-ease-${motion.easing.slice('brand-'.length)})` : motion.easing;
  return [duration, easing];
}

/**
 * @pre motion's duration and easing are valid; timing is the Brand's.
 * @post Returns the ms and the CSS easing it plays with, a Brand token read from timing.
 */
export function motionTiming(motion: BrandMotion, timing: BrandTiming): { duration: number; easing: string } {
  const token = MOTION_EASING_TOKENS[motion.easing];
  return { duration: typeof motion.duration === 'number' ? motion.duration : timing[motion.duration], easing: token === undefined ? motion.easing : timing[token] };
}

/**
 * @pre none.
 * @post Returns a kebab-case slug of name ('Glow pulse' → 'glow-pulse'), '' when nothing of it is a CSS name.
 */
export function motionSlug(name: string): string {
  return name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
}

/**
 * @pre none.
 * @post Returns the motions css declares (each `@keyframes <name> { … }` whose body parses, named from its name), each
 *       with the duration, easing and repeats an `animation` shorthand naming it gives, else 600 ms, ease-out, once;
 *       and the names of the keyframe rules that do not parse.
 */
export function motionsFromCss(css: string): { motions: BrandMotion[]; skipped: string[] } {
  const text = css.replace(/\/\*[\s\S]*?\*\//g, '');
  const motions: BrandMotion[] = [];
  const skipped: string[] = [];
  const at = /@(?:-webkit-)?keyframes\s+([A-Za-z_][\w-]*)\s*\{/g;
  for (let match = at.exec(text); match !== null; match = at.exec(text)) {
    const name = match[1] ?? '';
    let depth = 1;
    let end = at.lastIndex;
    for (; end < text.length && depth > 0; end++) {
      depth += text[end] === '{' ? 1 : text[end] === '}' ? -1 : 0;
    }
    const keyframes = parseKeyframes(text.slice(at.lastIndex, end - 1));
    at.lastIndex = end;
    if (keyframes === null) {
      skipped.push(name);
      continue;
    }
    const shorthand = new RegExp(`animation\\s*:[^;{}]*\\b${name.replace(/[-]/g, '\\-')}\\b([^;{}]*)`).exec(text)?.[0] ?? '';
    const ms = /(\d*\.?\d+)(ms|s)\b/.exec(shorthand);
    const easing = /(cubic-bezier\([^)]*\)|steps\([^)]*\)|ease-in-out|ease-in|ease-out|ease|linear)/.exec(shorthand)?.[1] ?? 'ease-out';
    const repeats = /\binfinite\b/.test(shorthand) ? 'infinite' : (/\s(10|[1-9])(?:\s|$)/.exec(shorthand)?.[1] ?? '1');
    const duration = ms === null ? 600 : Math.round(parseFloat(ms[1] ?? '0') * (ms[2] === 's' ? 1000 : 1));
    motions.push({
      slug: '',
      name: name.replace(/[-_]+/g, ' ').replace(/^\w/, (c) => c.toUpperCase()),
      keyframes,
      duration: Math.min(20000, Math.max(50, duration)),
      easing: validEasing(easing) ? easing : 'ease-out',
      iterations: repeats,
    });
  }
  return { motions, skipped };
}

/**
 * @pre motion's keyframes are parseKeyframes()' and its easing validEasing(); name is a CSS identifier.
 * @post Returns its specimen's CSS: its keyframes under name, and the class name that plays them once more each time
 *       its element is drawn again.
 */
export function specimenCss(motion: BrandMotion, name: string): string {
  const [duration, easing] = motionTimingCss({ ...motion, easing: validEasing(motion.easing) ? motion.easing : 'ease-out' });
  const iterations = /^(?:10|[1-9]|infinite)$/.test(motion.iterations) ? motion.iterations : '1';
  return `@keyframes ${name} { ${writeKeyframes(motion.keyframes).replace(/\n/g, ' ')} }\n.${name} { animation: ${name} ${duration} ${easing} 0ms ${iterations} both; }`;
}

/**
 * @pre model is a Brand model whose motions the server validated.
 * @post Returns, as PHP BrandMotions::css($model, false) does, each motion's keyframes and its class, which plays it only
 *       without reduced motion, its timing read from the variables a preset's Motion sets.
 */
export function motionsCss(model: BrandModel): string {
  return (model.motions ?? [])
    .map((motion) => {
      const name = `fl-motion-${motion.slug}`;
      const frames = writeKeyframes(motion.keyframes).split('\n').map((line) => `  ${line}`).join('\n');
      const [duration, easing] = motionTimingCss(motion);
      const timing = `var(--fl-motion-duration, ${duration}) var(--fl-motion-ease, ${easing}) calc(var(--fl-motion-delay, 0ms) + min(var(--fl-motion-index, 0) * var(--fl-motion-step, 0ms), var(--fl-stagger-span, 400ms))) var(--fl-motion-iterations, ${motion.iterations}) both`;
      return `@keyframes ${name} {\n${frames}\n}\n.${name} {\n  @media (prefers-reduced-motion: no-preference) {\n    animation: ${name} ${timing};\n  }\n}`;
    })
    .join('\n\n');
}

