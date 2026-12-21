import { execFileSync } from 'node:child_process';
import { readFileSync, readdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { RING_CONTRAST, cutIn, ringContrast } from '../../../resources/figma/fidelity.js';
import { expect, test, type Page } from '../test';
import { siteRoot } from '../site';

// Keyboard focus and press on SAMPLE's shipped presets, each kind of ring on each ground (the motion standard's press
// and focus, WCAG 2.4.7; that every shipped element declares its ring, and its contrast, are Pest's): each element a
// visitor reaches with the Tab key draws a solid outline of at least 2 px that it lacks at rest, of which nothing that
// clips it cuts more than half a pixel (Verify's own measure, cutIn(): a box whose overflow is not visible, at its
// rounded corners too, or the screen sideways), every element whose ring a box could cut being reached or declared
// absent by its preset (ABSENT; a video's pause control shows with the seed's loop video as the preview's sample, an
// animation's on /fixture-animation, since the preview draws no animation), and keeps it in forced colours (Windows'
// high contrast), which drop box shadows; a control over a photo, a video or a scene draws the media ring, which holds on
// six grounds swapped in for the picture under it, where the single-ink rings it replaced fail (ringContrast()), and
// one whose ring no picture lies under (a carousel's dots below its slides) holds on what it sits on; a button style shrinks to
// 97 % while pressed; and a box that holds such an element takes its hover look while the element inside it has the
// keyboard focus (Focus inside), and not after a click on it once the pointer has left, read on a FAQ item; a card's
// element takes its item hover look while the card, or something in it, has the keyboard focus (Item focus), and not
// after a click once the pointer has left, read on a Portfolio grid card. The presets are the files of the plugin the fixture site runs, rendered by
// the CP's preview from a POST (the editor's own render, which writes nothing); a style they refer to (a button's) is
// the stored one, so run it with that plugin's presets installed (presets/install between db.sh snapshot and restore),
// as a site that updates gets them. A checkbox or a radio the forms plugin hides is read on the label that draws it,
// whose Option focus shows its focus, and a link in an option's text on itself. READ-ONLY.

const COMPONENTS = resolve(siteRoot, 'plugins/fields-library/src/components');
const MANIFESTS = resolve(siteRoot, 'plugins/fields-library/schemas/manifests.json');
const RENDER = '/fl-h-focus/';
const PREVIEW_NO_ANIMATION = 'the preview draws no animation (PropResolver: a preview\'s animation prop is null)';
// The nodes atRisk() lists that a shipped preset does not show, each with what leaves it out, read in the preset's
// file: the walk cannot reach them, and one that renders fails, so the list cannot go stale. The animation pause
// controls are measured on /fixture-animation instead, where the seed shows these presets with a scene.
const ABSENT: Record<string, Record<string, string>> = {
  'hero-carousel/cinematic': {
    'controls.rotation': 'its autoPlay is off, and the rotation control renders only with it',
    'controls.dotButton': 'its controls.dots are hidden',
  },
  'hero-carousel/full-screen': { 'controls.prev': 'hidden', 'controls.next': 'hidden' },
  'entries/portfolio-grid': { button: 'hidden' },
  'content/card': { 'image.animation.pause': PREVIEW_NO_ANIMATION },
  'feature/illustrated-cards': { 'image.animation.pause': PREVIEW_NO_ANIMATION },
  'feature/split-showcase': { 'image.animation.pause': PREVIEW_NO_ANIMATION },
};
// The sample of each component whose picture slot takes a video (an fl_image_video prop): the walk posts the seed's
// loop video there, so the video's pause control renders. A video, never a picture, whose transforms would write rows
// to Craft's transform index; a video's header goes to Craft's file cache only, as on any page that shows it.
const VIDEO_SAMPLES: Record<string, string[]> = { content: ['visual'], feature: ['showcase'] };
// The presets the walks below render (the release gate in about 40 minutes, the owner's ruling of 2026-12-21): each
// kind of ring on each ground it is drawn on, and the presets whose controls an entry below records. That every shipped
// element declares its ring, and that the ring holds 3:1 on the colour its preset paints under it, is Pest's, with no
// browser (tests/Presets/FocusLooksTest.php). WebKit walks one preset, its keyboard reaching it with Alt+Tab.
const SAMPLE = {
  // An element's own ring: a button style, also pressed and in forced colours; a FAQ on the preview's plain page; a nav
  // on its dark band; and a Hero carousel, with controls declared absent and over its slides.
  own: ['button-style/primary', 'faqs/accordion', 'nav/links-right-dark', 'hero-carousel/full-screen'],
  // The media ring: a carousel's arrows over its slides and its dots below them, a video's pause controls over its
  // picture and its background, a Hero carousel's rotation and dots, a band's background video, and the strip VEILED
  // records. Each control's calibration runs on the first sampled preset that has it, so a control a veil covers is
  // never the first: Minimal carries the rotation control's, the Hero carousel's own lying under its overlay's tint.
  media: ['carousel/minimal', 'carousel/standard', 'content/image-left', 'hero-carousel/full-screen', 'section/band-slant', 'brands/scroll'],
  // A button over a picture, a second one too, on a slide VEILED records and on a CTA's background, and a button on its
  // card's plain white.
  styled: ['hero-carousel/cinematic', 'cta/text-center', 'content/card'],
  // The animations' pause controls on /fixture-animation measured on the six grounds.
  pauses: 1,
  webkit: ['button-style/primary'],
};
// The engine that measures the rings on the six grounds: the measure reads the engine's pixels, and Chromium's suffice.
const GROUNDS_ENGINE = 'chromium';

/**
 * @pre names are SAMPLE's presets.
 * @post Returns the shipped presets among them, in the walks' order.
 */
function sampled(presets: Shipped[], names: string[]): Shipped[] {
  return presets.filter((p) => names.includes(`${p.component}/${p.handle}`));
}

type Shipped = { component: string; handle: string; uid: string; variant: string; settings: unknown };

/**
 * @pre the fixture site's plugin is at plugins/fields-library.
 * @post Returns every preset that plugin ships, from src/components/<component>/presets/*.json.
 */
function shipped(): Shipped[] {
  return readdirSync(COMPONENTS)
    .filter((c) => !c.startsWith('_'))
    .flatMap((c) => {
      let files: string[];
      try {
        files = readdirSync(resolve(COMPONENTS, c, 'presets')).filter((f) => f.endsWith('.json')).sort();
      } catch {
        return [];
      }
      return files.map((f) => JSON.parse(readFileSync(resolve(COMPONENTS, c, 'presets', f), 'utf8')) as Shipped);
    });
}

type ManifestNode = { id: string; styleRef: unknown; defaultStyle: boolean; initial: { style?: Record<string, unknown>; focusRing?: string } | null; children: ManifestNode[] | null };
type Manifests = { components: Record<string, { variants: Record<string, { nodes: ManifestNode[] }> }> };
type Settings = { nodes?: Record<string, { style?: Record<string, unknown>; ref?: unknown }> };

const values = (value: unknown): unknown[] => (value !== null && typeof value === 'object' ? Object.values(value) : [value]);
const CLIPS = ['hidden', 'clip', 'auto', 'scroll'];

/**
 * @pre manifests are that plugin's exported manifests (schemas/manifests.json).
 * @post Returns the nodes of preset whose keyboard ring a box could cut: each drawn outside its box (an outside
 *       Outline offset at some state, or a style preset's) under a box whose overflow, by the preset or the manifest's
 *       initial look, is anything but visible at some breakpoint. Those are the ones the walk must reach, so that no
 *       cut it reports is 0 for want of having been there.
 */
function atRisk(preset: Shipped, manifests: Manifests): string[] {
  const own = (preset.settings as Settings).nodes ?? {};
  const style = (node: ManifestNode) => ({ ...(node.initial?.style ?? {}), ...(own[node.id]?.style ?? {}) });
  const clips = (node: ManifestNode) => ['overflow', 'overflowX', 'overflowY'].some((group) => values(style(node)[group]).some((v) => CLIPS.includes(String(v))));
  const outside = (node: ManifestNode) =>
    values(own[node.id]?.style?.outlineInset).some((v) => String(v).startsWith('out-')) || (node.styleRef !== null && (own[node.id]?.ref !== undefined || node.defaultStyle));
  const found: string[] = [];
  const walk = (nodes: ManifestNode[], clipped: boolean) => {
    for (const node of nodes) {
      if (clipped && outside(node)) found.push(node.id);
      walk(node.children ?? [], clipped || clips(node));
    }
  };
  walk(manifests.components[preset.component].variants[preset.variant].nodes, false);
  return found;
}

/**
 * @pre The fixture site is seeded (seed-fixture-content.php uploads fixture-loop.webm).
 * @post Returns the uid of the seed's loop video, read from the database, which it does not write.
 */
function loopVideo(): string {
  const sql = "SELECT e.uid FROM assets a JOIN elements e ON e.id = a.id WHERE a.filename = 'fixture-loop.webm' AND e.dateDeleted IS NULL ORDER BY e.id LIMIT 1";
  const uid = execFileSync('ddev', ['mysql', '-N', '-B', '-e', sql], { cwd: siteRoot, encoding: 'utf8' }).trim();
  expect(uid).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/);
  return uid;
}

/**
 * @pre page is signed in to the CP; video, when given, is a video asset's uid.
 * @post A request to RENDER<component>/<handle> answers the CP preview of that shipped preset's settings, posted with
 *       the session's CSRF token, video as each sample samples names for its component (VIDEO_SAMPLES by default).
 */
async function servePreviews(page: Page, presets: Shipped[], video: string | null = null, samples: Record<string, string[]> = VIDEO_SAMPLES): Promise<void> {
  await page.goto('/admin/fields-library/presets');
  const token = await page.evaluate(() => (window as unknown as { Craft: { csrfTokenValue: string } }).Craft.csrfTokenValue);
  const byPath = new Map(presets.map((p) => [`${RENDER}${p.component}/${p.handle}`, p]));
  await page.route(`**${RENDER}**`, async (route) => {
    const preset = byPath.get(new URL(route.request().url()).pathname)!;
    const keys = video === null ? [] : (samples[preset.component] ?? []);
    const own = preset.settings as Record<string, unknown>;
    const settings = keys.length === 0 ? own : { ...own, samples: { ...(own.samples as object), ...Object.fromEntries(keys.map((key) => [key, video])) } };
    const response = await route.fetch({
      url: new URL('/admin/fields-library/preview', route.request().url()).toString(),
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'text/html', 'X-CSRF-Token': token },
      postData: JSON.stringify({ component: preset.component, variant: preset.variant, settings, presetUid: preset.uid }),
    });
    await route.fulfill({ response });
  });
}

type Cut = { px: number; by: string | null };
type Stop = { node: string; name: string; style: string; width: number; offset: number; rest: string; cut: Cut | null; square: string | null };

/**
 * @pre page shows a preview; key is the engine's Tab.
 * @post Tabs from the top of the document through every element the keyboard reaches (a scene's shadow root and an
 *       embedded frame left out, being their own documents) and returns, for each, its node and text, its outline
 *       once its transition is done, its outline style at rest (read once the focus has moved on), how much of its
 *       ring what clips it cuts (Verify's cutIn()), and the rounded box whose corners a square outside ring passes, if
 *       any; a control the forms plugin hides and draws on its label (a checkbox's or a radio's clipped 1 px input) is
 *       read on that label.
 */
async function tabThrough(page: Page, key: string): Promise<Stop[]> {
  await page.evaluate(() => {
    (document.activeElement as HTMLElement | null)?.blur();
    window.scrollTo(0, 0);
  });
  const stops: Stop[] = [];
  for (let guard = 0; guard < 120; guard++) {
    await page.keyboard.press(key);
    // Past the page's last element Firefox keeps the focus on it, where Chromium and WebKit move it out of the page: it
    // is blurred, so its rest outline is read as the others' are.
    await page.evaluate(() => {
      const last = document.querySelector<HTMLElement>('[data-fl-h-focus-last]');
      if (last !== null && last === document.activeElement) last.blur();
    });
    // The element just left still runs its transition back to rest; its rest outline is read once it has done.
    await page.waitForFunction(
      () => [document.activeElement, document.querySelector('[data-fl-h-focus-last]')].every((el) => (el?.getAnimations() ?? []).every((a) => a.playState !== 'running')),
      undefined,
      { polling: 50, timeout: 5_000 },
    );
    const step = await page.evaluate(() => {
      const last = document.querySelector('[data-fl-h-focus-last]');
      last?.removeAttribute('data-fl-h-focus-last');
      const rest = last === null ? null : getComputedStyle(last).outlineStyle;
      const el = document.activeElement as HTMLElement | null;
      if (el === null || el === document.body || el.hasAttribute('data-fl-h-focus-seen')) return { rest, stop: null, done: true };
      el.setAttribute('data-fl-h-focus-seen', '');
      if (el.tagName === 'IFRAME' || el.shadowRoot !== null) return { rest, stop: null, done: false };
      const hidden = el.getBoundingClientRect();
      const label = (el as HTMLInputElement).labels?.[0];
      const shown = label !== undefined && (hidden.width <= 1 || hidden.height <= 1) ? label : el;
      shown.setAttribute('data-fl-h-focus-last', '');
      const style = getComputedStyle(shown);
      const width = parseFloat(style.outlineWidth);
      const offset = parseFloat(style.outlineOffset);
      // An outline follows its element's corners: a square element that fills a rounded box (no margin on it or on the
      // boxes between, no padding in them or in the rounded box) draws its outside ring square past the box's corners.
      const sum = (s: CSSStyleDeclaration, sides: string[]) => sides.reduce((total, side) => total + parseFloat(s.getPropertyValue(side)), 0);
      const corners = ['border-top-left-radius', 'border-top-right-radius', 'border-bottom-right-radius', 'border-bottom-left-radius'];
      const margins = ['margin-top', 'margin-right', 'margin-bottom', 'margin-left'];
      const paddings = ['padding-top', 'padding-right', 'padding-bottom', 'padding-left'];
      let square: string | null = null;
      if (style.outlineStyle !== 'none' && offset >= 0 && sum(style, corners) === 0 && sum(style, margins) === 0) {
        for (let a = shown.parentElement; a !== null; a = a.parentElement) {
          const s = getComputedStyle(a);
          if (sum(s, corners) > 0) {
            if (sum(s, paddings) === 0) square = a.closest('[data-fl-node]')?.getAttribute('data-fl-node') ?? a.tagName.toLowerCase();
            break;
          }
          if (sum(s, paddings) > 0 || sum(s, margins) > 0) break;
        }
      }
      const node = el.closest('[data-fl-node]')?.getAttribute('data-fl-node') ?? el.tagName.toLowerCase();
      const text = (el.textContent ?? '').trim() || (el.getAttribute('aria-label') ?? '') || (shown.textContent ?? '').trim();
      const name = `${node} <${el.tagName.toLowerCase()}>${shown === el ? '' : ' › label'} «${text.slice(0, 30)}»`;
      return { rest, stop: { node, name, style: style.outlineStyle, width, offset, rest: '', cut: null as Cut | null, square }, done: false };
    });
    if (step.rest !== null && stops.length > 0) stops[stops.length - 1].rest = step.rest;
    if (step.done) break;
    if (step.stop !== null) {
      // Verify's own measure of what cuts a ring, on the element the stop reads (a hidden control's label included).
      step.stop.cut = (await page.evaluate(cutIn, { selector: '[data-fl-h-focus-last]' })) as Cut | null;
      stops.push(step.stop);
    }
  }
  return stops;
}

/**
 * @pre stops come from tabThrough().
 * @post Returns one line per stop whose focus draws no solid outline of 2 px or more, draws the one it has at rest,
 *       has more than half a pixel of its ring cut (cutIn()'s tolerance in Verify), or draws square corners past a
 *       rounded box's.
 */
function faults(preset: string, stops: Stop[]): string[] {
  return stops.flatMap((stop) => {
    const where = `${preset} › ${stop.name}`;
    const out: string[] = [];
    if (stop.style !== 'solid' || stop.width < 2) out.push(`${where}: focus outline ${stop.style} ${stop.width}px`);
    if (stop.rest === 'solid') out.push(`${where}: the same outline at rest`);
    if (stop.cut !== null && stop.cut.px > 0.5) out.push(`${where}: outline cut ${stop.cut.px}px by ${stop.cut.by}`);
    if (stop.square !== null) out.push(`${where}: square outline past the rounded corners of ${stop.square}`);
    return out;
  });
}

// The media ring (Registry::MEDIA_RING): a control over a photo, a video or a scene draws a black outline with a white
// band against it, of which one tone reads 3:1 on any colour (WCAG 2.4.13 as ringContrast() measures it). Each such
// control is measured with the picture under it (an image, a video, a scene, a background image) swapped for six
// grounds, the rest of the design kept, so a ring that holds on all of them holds on what an editor puts there. The
// photo grounds are the seed's photo at its own pixels, the point named under the control's centre: by their
// luminance over a 96 px square (the sky 0.21 to 0.35, the forest 0.06 to 0.24), the two-tone ring reads 4.8:1 or more
// on every pixel of either, a ring of the fixture's accent (primary 500, #5558e6) 2.1:1 at most on both, and the old
// box-shadow ring in #1199ff 1.4:1 at most on the sky.
type Ground = { name: string; colour?: string; at?: [number, number] };
const GROUNDS: Ground[] = [
  { name: 'white', colour: '#ffffff' },
  { name: 'black', colour: '#000000' },
  { name: 'grey', colour: '#777777' },
  { name: 'old blue', colour: '#1199ff' },
  { name: 'sky', at: [72, 72] },
  { name: 'forest', at: [1200, 576] },
];
// The square around each photo point whose luminance the grounds' figures hold for. Under a control whose shot is
// wider, the square is magnified to cover the shot, bilinearly: each pixel a blend of the square's, and the magnified
// square's luminance range is read against the square's own (within PHOTO_DRIFT, a blend's rounding), so the figures
// hold under any control.
const PHOTO_WINDOW = 96;
const PHOTO_DRIFT = 0.005;
// The shots reach this far past a control's box: past its outside ring and the measure's band (RING_CONTRAST.bandPx).
const RING_MARGIN = 12;
// How far, on any channel, a pixel of the band around a control moves between the white and the black ground for that
// ground to be seen there, and how far from white or black a moving pixel may be before it counts toward a veil.
const SEEN_LEVELS = 8;
// The single-ink rings the media ring replaced, drawn on a control while it has the keyboard focus, and the grounds
// each reads under 3:1 on: the measure tells them from the media ring there, or its passes would prove nothing. A ring
// drawn against the control (closer than RING_CONTRAST.nearPx, as the box shadow is) also reads against the control's
// own fill beside it, so where that fill gives it 3:1 on every side it holds by the measure's own rule, and no fail is
// expected there.
const CALIBRATION: Record<string, { css: string; fails: string[] }> = {
  'the old #1199ff ring': { css: 'outline: none !important; box-shadow: 0 0 0 2px #1199ff !important;', fails: ['grey', 'old blue', 'sky'] },
  'the accent ring': {
    css: 'outline: 2px solid var(--fl-ink-accent) !important; outline-offset: 2px !important; box-shadow: none !important;',
    fails: ['grey', 'old blue', 'sky', 'forest'],
  },
};
// What a control whose ring no picture lies under (a carousel's dots below its slides) is judged on, once: no ground
// is swapped in, and its ring holds on what it sits on.
const UNDER_RING = 'what it sits on';
// A known fault, its own work, with the one side its ring fails on, on every ground, and its cause. The test passes
// that side's fault alone, and fails once it is gone or has changed, so the entry cannot outlive it; while it holds, a
// `known` annotation says so, which the release suite's summary lists beside the known failures.
const KNOWN: Record<string, { side: string; cause: string }> = {};
// A control whose picture its page veils under its ring (a mask that fades it, an overlay that tints it), the grounds
// each calibration ring must fail on there in place of CALIBRATION's, every ring named, and the cause: a ground swapped
// into a veiled picture shows only in part, or tinted. The veil is read (veiled, on the band around the control): an
// entry whose control is no longer veiled, or where no calibration ran, fails, so the entry cannot outlive it; a veiled
// control without one keeps CALIBRATION's grounds, which then ask for an entry where they stop failing. A moving
// strip's grounds are read with it standing still at one place (stillMarquees()), so an entry holds for it.
const VEILED: Record<string, { fails: Record<string, string[]>; cause: string }> = {
  'brands/scroll › marquee.pause': {
    fails: { 'the old #1199ff ring': ['grey', 'old blue', 'sky'], 'the accent ring': ['black'] },
    cause: "the strip fades its logos toward its end (its wrapper's right fade), where its pause sits: only black, swapped in, still darkens the logos beside it enough to fail the accent ring",
  },
  'hero-carousel/cinematic › button': {
    fails: { 'the old #1199ff ring': ['white'], 'the accent ring': ['white', 'grey', 'old blue', 'sky', 'forest'] },
    cause: "its overlay tints the slides under the content: white, swapped in, reads grey there, where both rings fail; every other ground reads darker, where the old ring holds and the accent ring fails but on black",
  },
};
// A pause control its preset puts where no picture is seen, and the cause: the page draws something opaque over its
// picture there, so no ground swapped in shows around it. The test passes its having no picture under it alone, its
// ring judged on what it sits on, and fails once a picture is seen there, so the entry cannot outlive it.
const OFF_PICTURE: Record<string, string> = {};
// Every recorded control, each of which a test reaches.
const RECORDED = [...Object.keys(KNOWN), ...Object.keys(VEILED), ...Object.keys(OFF_PICTURE)];
// Each component's samples that take a video: its picture slot's and its background's.
const MEDIA_SAMPLES: Record<string, string[]> = {
  content: ['visual', 'background'],
  cta: ['visual', 'background'],
  hero: ['visual', 'background'],
  section: ['background'],
  feature: ['showcase'],
  tabs: ['tabImage'],
  timeline: ['eventImage'],
};

/**
 * @pre manifests are that plugin's exported manifests.
 * @post Returns the nodes of preset's variant whose manifest declares the media ring (focusRing media or media-inside).
 */
function mediaNodes(preset: Shipped, manifests: Manifests): string[] {
  const found: string[] = [];
  const walk = (nodes: ManifestNode[]) => {
    for (const node of nodes) {
      if (['media', 'media-inside'].includes(node.initial?.focusRing ?? '')) found.push(node.id);
      walk(node.children ?? []);
    }
  };
  walk(manifests.components[preset.component].variants[preset.variant].nodes);
  return found;
}

/**
 * @pre manifests are that plugin's exported manifests.
 * @post Returns the nodes of preset's variant a button or link style dresses (a styleRef): the controls whose ring the
 *       style draws, the Brand's on a plain ground and the media ring over a picture (Focus over an image).
 */
function styledNodes(preset: Shipped, manifests: Manifests): string[] {
  const found: string[] = [];
  const walk = (nodes: ManifestNode[]) => {
    for (const node of nodes) {
      if (node.styleRef !== null && node.styleRef !== undefined) found.push(node.id);
      walk(node.children ?? []);
    }
  };
  walk(manifests.components[preset.component].variants[preset.variant].nodes);
  return found;
}

type Contrast = { sides: Record<string, number | null>; ok: boolean | null };
type Shot = { width: number; height: number; data: number[] };
// Where two shots at rest differ, in the shots' pixels, and the shots' size.
type Moved = { x: [number, number]; y: [number, number]; width: number; height: number };
type RingRead = { ground: string; ring: string; contrast: Contrast; reread: Contrast; over: boolean; moved: Moved | null; visible: boolean; window: boolean; fill: boolean; veiled: boolean };
// The element's box in a shot's pixels, as ringContrast() takes it.
type ShotBox = { x: number; y: number; w: number; h: number; radii: number[]; scale: number };
// What a control's grounds swapped, kept on the page to be put back: each picture an image took the place of, and
// whether it was a video playing; each element painting behind, with its style attribute before; and the page's
// pictures before the grounds, in document order.
type Swaps = { pictures: Array<{ ground: HTMLImageElement; original: Element; playing: boolean }>; styles: Array<{ el: HTMLElement; style: string | null }>; before: Element[] };
// The pictures a ground may be swapped into, as nodes the page's before and after are compared on.
const PICTURES = 'img, video, canvas, picture, svg';
// What restoreGrounds() finds not as it was: nothing, once every swap is put back.
const RESTORED = { grounds: 0, marks: 0, pictures: 0, styles: 0, videos: 0 };

/**
 * @pre a and b are colours as [r, g, b], each 0 to 255.
 * @post Returns their contrast ratio by WCAG relative luminance, as ringContrast() reads it.
 */
function contrastOf(a: number[], b: number[]): number {
  const linear = (v: number) => {
    const c = v / 255;
    return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
  };
  const luminance = ([r, g, b]: number[]) => 0.2126 * linear(r) + 0.7152 * linear(g) + 0.0722 * linear(b);
  const [la, lb] = [luminance(a), luminance(b)];
  return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

/**
 * @pre still and later are two shots at rest of the same clip.
 * @post Returns where later differs from still by RING_CONTRAST.ratio or more, with the shots' size, or null where no
 *       pixel does: a backdrop that moves that much may move while the focused shot is taken, and read as a ring in
 *       both readings alike. A smaller change counts where it changes what the measure reads (flips()).
 */
function movedBetween(still: Shot, later: Shot): Moved | null {
  const colour = (shot: Shot, i: number) => [shot.data[i * 4], shot.data[i * 4 + 1], shot.data[i * 4 + 2]];
  let [left, right, top, bottom] = [Infinity, -Infinity, Infinity, -Infinity];
  for (let i = 0; i < still.width * still.height; i++) {
    if (contrastOf(colour(still, i), colour(later, i)) < RING_CONTRAST.ratio) continue;
    const [x, y] = [i % still.width, Math.floor(i / still.width)];
    [left, right, top, bottom] = [Math.min(left, x), Math.max(right, x), Math.min(top, y), Math.max(bottom, y)];
  }
  return right < 0 ? null : { x: [left, right], y: [top, bottom], width: still.width, height: still.height };
}

/**
 * @pre first and second are ringContrast()'s readings of one focused shot, each against its own shot at rest.
 * @post Returns the sides, in first's order, whose verdict differs between them: one holds (RING_CONTRAST.share or
 *       more) where the other fails, or one is in the shots where the other is not. An edge's antialiasing that shifts
 *       between two shots at rest changes no verdict; a backdrop that moved under the ring between the shot at rest and
 *       the focused one changes the verdict its first reading gave.
 */
function flips(first: Contrast, second: Contrast): string[] {
  const verdict = (share: number | null | undefined) => (share === null || share === undefined ? null : share >= RING_CONTRAST.share);
  return Object.keys(first.sides).filter((side) => verdict(first.sides[side]) !== verdict(second.sides[side]));
}

/**
 * @pre reads come from ringsOnGrounds() for the control named where.
 * @post Returns a row per read: its ground and ring, and each side's share with the first shot at rest and with the
 *       second, which the test attaches so a side's margin to RING_CONTRAST.share can be read off a run.
 */
function shareRows(where: string, reads: RingRead[]): { where: string; ground: string; ring: string; first: Contrast['sides']; second: Contrast['sides']; veiled: boolean }[] {
  return reads.map((read) => ({ where, ground: read.ground, ring: read.ring, first: read.contrast.sides, second: read.reread.sides, veiled: read.veiled }));
}

/**
 * @pre white and black are the element's shots at rest with the white and the black ground swapped in, box its box in
 *      their pixels.
 * @post Returns, per side, the band's samples 3 to RING_MARGIN − 2 px outside the box along the middle 60 % of the
 *       side (clear of the box's antialiased edge and of the shot's), as [white, black] pixel pairs, those past the
 *       shot left out.
 */
function bandSamples(white: Shot, black: Shot, box: ShotBox): Record<string, Array<[number[], number[]]>> {
  const pixel = (shot: Shot, x: number, y: number) => {
    const i = (y * shot.width + x) * 4;
    return [shot.data[i], shot.data[i + 1], shot.data[i + 2]];
  };
  const sides: Record<string, Array<[number[], number[]]>> = { top: [], right: [], bottom: [], left: [] };
  for (let d = 3; d <= RING_MARGIN - 2; d++) {
    const out = d * box.scale;
    for (let f = 0.2; f <= 0.8 + 1e-9; f += 0.05) {
      const points: Array<[string, number, number]> = [
        ['top', box.x + f * box.w, box.y - out],
        ['right', box.x + box.w - 1 + out, box.y + f * box.h],
        ['bottom', box.x + f * box.w, box.y + box.h - 1 + out],
        ['left', box.x - out, box.y + f * box.h],
      ];
      for (const [side, x, y] of points) {
        const [px, py] = [Math.round(x), Math.round(y)];
        if (px < 0 || py < 0 || px >= white.width || py >= white.height) continue;
        sides[side].push([pixel(white, px, py), pixel(black, px, py)]);
      }
    }
  }
  return sides;
}

/**
 * @pre samples come from bandSamples().
 * @post Returns whether the ground swapped in is seen around the element: on some side, most samples move by more than
 *       SEEN_LEVELS on a channel between the white and the black ground; and whether it is veiled there: on some seen
 *       side, most moving samples are not white on the white ground, or not black on the black ground, within
 *       SEEN_LEVELS (a mask's fade, an overlay's tint), so an edge's antialiasing or a stray pixel does not veil it.
 */
function seenAround(samples: Record<string, Array<[number[], number[]]>>): { seen: boolean; veiled: boolean } {
  const moves = ([white, black]: [number[], number[]]) => white.some((v, i) => Math.abs(v - black[i]) > SEEN_LEVELS);
  const off = ([white, black]: [number[], number[]]) => white.some((v) => v < 255 - SEEN_LEVELS) || black.some((v) => v > SEEN_LEVELS);
  const seenSides = Object.values(samples)
    .filter((side) => side.filter(moves).length * 2 > side.length)
    .map((side) => side.filter(moves));
  return { seen: seenSides.length > 0, veiled: seenSides.some((moving) => moving.filter(off).length * 2 > moving.length) };
}

/**
 * @pre page shows a render with the element marked data-fl-h-focus-media in it, reached once by the keyboard, so a
 *      script's focus shows as the keyboard's, and nothing on it rotates; decoder is a blank page; photo the seed photo
 *      as a data URL; where names the element in the shots' attachments.
 * @post Returns, for each ground (GROUNDS) and each ring (the element's own, then calibrate's), ringContrast()'s of
 *       the element's ring from a shot at rest and one with the focus, the pictures the shots reach swapped for the
 *       ground first; over true. When no picture lies under the ring (within 4 px of the element's edge, on either
 *       side), nothing is swapped and it returns one read of the element's own ring on what it sits on (UNDER_RING),
 *       over false. Pictures are found once, on the first ground, by hit testing with every element made to take it, so
 *       a layer that lets clicks through (a background video's) is found, and every ground is swapped into those. Each
 *       read's moved is where a second shot at rest, taken after the focus, differs from the first by 3:1
 *       (movedBetween()), null when none does, and its reread ringContrast()'s with that second shot at rest, which
 *       flips() holds to the first (a backdrop that moves would read as a ring), the two shots attached to the test
 *       when either says so; visible whether the script's focus matched :focus-visible; window whether the photo's
 *       measured square, magnified to the shot, covers it within its luminance range; fill whether a calibration ring
 *       drawn against the element reads 3:1 against its fill beside it in the focused shot, at the middle of every
 *       side; veiled whether the ground is seen veiled around it (seenAround()), so a ground swapped in shows only in
 *       part, or tinted. A picture
 *       found under the ring that the shots at rest on the white and the black ground do not see around the element (a
 *       card that paints its own ground in front of it) makes it one with no picture under it: one read, on what it
 *       sits on, from the white ground's shot. The element is centred on the screen first; a side whose band runs past
 *       the screen's edge with more page there is left unjudged (ringContrast's open). The element keeps the focus.
 *       It fails unless the page holds no ground or mark of another control's first, and unless, its grounds read, the
 *       page has every picture back where it was (restoreGrounds()).
 */
async function ringsOnGrounds(page: Page, decoder: Page, photo: string, calibrate: string[], where: string): Promise<RingRead[]> {
  const control = page.locator('[data-fl-h-focus-media]');
  await control.evaluate((el) => el.scrollIntoView({ block: 'center', inline: 'center' }));
  const settle = () =>
    page.waitForFunction(
      () => {
        const el = document.querySelector('[data-fl-h-focus-media]');
        const grounds = [...document.querySelectorAll<HTMLImageElement>('img[data-fl-h-focus-ground]')];
        return (el?.getAnimations() ?? []).every((a) => a.playState !== 'running') && grounds.every((g) => g.complete);
      },
      undefined,
      { polling: 50, timeout: 5_000 },
    );
  const decode = (shot: Buffer): Promise<Shot> =>
    decoder.evaluate(async (b64) => {
      const image = new Image();
      image.src = `data:image/png;base64,${b64}`;
      await image.decode();
      const canvas = document.createElement('canvas');
      [canvas.width, canvas.height] = [image.width, image.height];
      const g = canvas.getContext('2d')!;
      g.drawImage(image, 0, 0);
      const data = g.getImageData(0, 0, canvas.width, canvas.height);
      return { width: data.width, height: data.height, data: Array.from(data.data) };
    }, shot.toString('base64'));
  const shoot = async (ground: Ground | null, ring: string): Promise<RingRead> => {
    await page.evaluate((css) => {
      document.getElementById('fl-h-focus-calibrate')?.remove();
      if (css === null) return;
      const style = document.createElement('style');
      style.id = 'fl-h-focus-calibrate';
      style.textContent = `[data-fl-h-focus-media]:focus-visible { ${css} }`;
      document.head.append(style);
    }, ring === 'own' ? null : CALIBRATION[ring].css);
    // At rest nothing has the focus: the control measured before keeps it, and its ring may lie in this one's shots.
    await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur());
    await settle();
    const at = await control.evaluate((el) => {
      const r = el.getBoundingClientRect();
      // The screen's top and bottom, where the page goes on past them.
      const open = { top: scrollY > 0, bottom: Math.ceil(scrollY + innerHeight) < document.documentElement.scrollHeight };
      return { x: r.left, y: r.top, w: r.width, h: r.height, scale: devicePixelRatio, view: [document.documentElement.clientWidth, document.documentElement.clientHeight], open };
    });
    const [left, top] = [Math.max(0, Math.floor(at.x - RING_MARGIN)), Math.max(0, Math.floor(at.y - RING_MARGIN))];
    const clip = { x: left, y: top, width: Math.min(at.view[0], Math.ceil(at.x + at.w + RING_MARGIN)) - left, height: Math.min(at.view[1], Math.ceil(at.y + at.h + RING_MARGIN)) - top };
    const rest = await page.screenshot({ clip });
    const visible = await control.evaluate((el) => {
      (el as HTMLElement).focus({ focusVisible: true, preventScroll: true } as FocusOptions);
      return el.matches(':focus-visible');
    });
    await settle();
    const focused = await page.screenshot({ clip });
    const look = await control.evaluate((el) => {
      const s = getComputedStyle(el);
      const r = el.getBoundingClientRect();
      const radius = (value: string) => (value.endsWith('%') ? (Math.min(r.width, r.height) * parseFloat(value)) / 100 : parseFloat(value) || 0);
      // A colour as sRGB, in whatever space the page wrote it: a canvas resolves it.
      const rgb = (colour: string) => {
        const g = document.createElement('canvas').getContext('2d')!;
        g.fillStyle = colour;
        g.fillRect(0, 0, 1, 1);
        return [...g.getImageData(0, 0, 1, 1).data.slice(0, 3)];
      };
      const shadow = s.boxShadow === 'none' ? null : (s.boxShadow.match(/(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch|color)\([^)]*\)|#[0-9a-f]{3,8}\b/i)?.[0] ?? null);
      const outline = s.outlineStyle !== 'none' && s.outlineStyle !== 'auto';
      return {
        radii: [s.borderTopLeftRadius, s.borderTopRightRadius, s.borderBottomRightRadius, s.borderBottomLeftRadius].map(radius),
        ring: outline ? rgb(s.outlineColor) : shadow === null ? null : rgb(shadow),
        // How far the ring lies off the element's edge: an outline's offset, a box shadow none.
        gap: outline ? parseFloat(s.outlineOffset) || 0 : 0,
      };
    });
    await control.evaluate((el) => (el as HTMLElement).blur());
    await settle();
    const again = await page.screenshot({ clip });
    await control.evaluate((el) => (el as HTMLElement).focus({ focusVisible: true, preventScroll: true } as FocusOptions));
    const box: ShotBox = { x: (at.x - clip.x) * at.scale, y: (at.y - clip.y) * at.scale, w: at.w * at.scale, h: at.h * at.scale, radii: look.radii.map((r) => r * at.scale), scale: at.scale };
    // An edge of the shot is open where it is the screen's: the clip reaches it and the page goes on.
    const open = { top: at.open.top && clip.y === 0, bottom: at.open.bottom && clip.y + clip.height >= at.view[1] };
    const [still, lit] = [await decode(rest), await decode(focused)];
    if (ring === 'own' && ground !== null) rests.set(ground.name, { shot: still, box });
    const contrast = ringContrast({ focused: lit, rest: still, box, ring: look.ring, limits: RING_CONTRAST, open }) as Contrast;
    const name = `${where} on ${ground?.name ?? UNDER_RING}${ring === 'own' ? '' : ` with ${ring}`}`;
    // Only a change the measure would read as a ring counts: an edge's antialiasing, repainted where a ring was drawn
    // and taken away, shifts by a few levels between two shots of a page that does not move.
    const later = rest.equals(again) ? still : await decode(again);
    const moved = later === still ? null : movedBetween(still, later);
    const reread = later === still ? contrast : (ringContrast({ focused: lit, rest: later, box, ring: look.ring, limits: RING_CONTRAST, open }) as Contrast);
    if (moved !== null || flips(contrast, reread).length > 0) {
      await test.info().attach(`${name}: at rest`, { body: rest, contentType: 'image/png' });
      await test.info().attach(`${name}: at rest again`, { body: again, contentType: 'image/png' });
    }
    // The fill beside a ring drawn against the element, one shot pixel inside the middle of each side, in the focused
    // shot, where ringContrast() reads across the edge.
    const k = Math.max(1, Math.round(at.scale));
    const beside = [[box.x + box.w / 2, box.y + k], [box.x + box.w - 1 - k, box.y + box.h / 2], [box.x + box.w / 2, box.y + box.h - 1 - k], [box.x + k, box.y + box.h / 2]];
    const pixel = ([x, y]: number[]) => {
      const i = (Math.round(y) * lit.width + Math.round(x)) * 4;
      return [lit.data[i], lit.data[i + 1], lit.data[i + 2]];
    };
    const ink = look.ring;
    const fill = ring !== 'own' && ink !== null && look.gap < RING_CONTRAST.nearPx && beside.every((point) => contrastOf(ink, pixel(point)) >= RING_CONTRAST.ratio);
    return { ground: ground?.name ?? UNDER_RING, ring, contrast, reread, over: ground !== null, moved, visible, window: ground?.at === undefined || Math.max(clip.width, clip.height) <= cover, fill, veiled: false };
  };
  const reads: RingRead[] = [];
  // The own ring's shots at rest on each ground, which tell whether the ground is seen around the element.
  const rests = new Map<string, { shot: Shot; box: ShotBox }>();
  // The side of the photo's square, magnified to the shot, under the element: 0 where its luminance left the square's.
  let cover = PHOTO_WINDOW;
  // Whether the ground is seen veiled around the element (seenAround()).
  let veiled = false;
  const clean = await page.evaluate((pictures) => {
    (window as unknown as { flHFocusSwaps?: Swaps }).flHFocusSwaps = { pictures: [], styles: [], before: [...document.querySelectorAll(pictures)] };
    return { grounds: document.querySelectorAll('[data-fl-h-focus-ground]').length, marks: document.querySelectorAll('[data-fl-h-focus-under]').length };
  }, PICTURES);
  expect(clean, `a clean page before ${where}`).toEqual({ grounds: 0, marks: 0 });
  for (const ground of GROUNDS) {
    // The pictures the shots reach become the ground: an image's own, anything else an image of its box in its place, a
    // background image the ground; at the photo's own pixels, the named point under the control's centre. They are
    // found once, on the first ground, and marked, each image put in a picture's place taking its mark: only one under
    // the ring, within 4 px of the control's edge on either side, makes the control one over a picture, for every
    // ground alike.
    const swapped = await control.evaluate(
      async (el, { colour, at: point, photo, margin, squareSide, drift, first }) => {
        const r = el.getBoundingClientRect();
        // A photo ground is its measured square around the point, magnified to cover the shot: drawn bilinearly from a
        // copy of the square alone, every pixel a blend of the square's own, its luminance range read against theirs.
        let src = photo;
        let at = point;
        let side = squareSide;
        let held = true;
        const range = (canvas: HTMLCanvasElement) => {
          const d = canvas.getContext('2d')!.getImageData(0, 0, canvas.width, canvas.height).data;
          const linear = (v: number) => (v / 255 <= 0.04045 ? v / 255 / 12.92 : ((v / 255 + 0.055) / 1.055) ** 2.4);
          let [low, high] = [1, 0];
          for (let i = 0; i < d.length; i += 4) {
            const l = 0.2126 * linear(d[i]) + 0.7152 * linear(d[i + 1]) + 0.0722 * linear(d[i + 2]);
            [low, high] = [Math.min(low, l), Math.max(high, l)];
          }
          return [low, high];
        };
        if (colour !== undefined) {
          src = `data:image/svg+xml,${encodeURIComponent(`<svg xmlns="http://www.w3.org/2000/svg" width="8" height="8"><rect width="8" height="8" fill="${colour}"/></svg>`)}`;
        } else if (point !== undefined) {
          const image = new Image();
          image.src = photo;
          await image.decode();
          const square = document.createElement('canvas');
          [square.width, square.height] = [squareSide, squareSide];
          square.getContext('2d')!.drawImage(image, point[0] - squareSide / 2, point[1] - squareSide / 2, squareSide, squareSide, 0, 0, squareSide, squareSide);
          // The shot's reach, rounded out to whole pixels on each side.
          side = Math.max(squareSide, Math.ceil(Math.max(r.width, r.height) + 2 * margin + 2));
          const magnified = document.createElement('canvas');
          [magnified.width, magnified.height] = [side, side];
          const g = magnified.getContext('2d')!;
          g.imageSmoothingEnabled = true;
          g.imageSmoothingQuality = 'low';
          g.drawImage(square, 0, 0, side, side);
          const [[low, high], [mlow, mhigh]] = [range(square), range(magnified)];
          held = mlow >= low - drift && mhigh <= high + drift;
          src = magnified.toDataURL();
          at = [side / 2, side / 2];
        }
        if (first) {
          const points: Array<[number, number, boolean]> = [];
          for (const f of [0.1, 0.3, 0.5, 0.7, 0.9]) {
            for (const d of [-3, 4, margin - 1]) {
              const ring = d < margin - 1;
              points.push([r.left + f * r.width, r.top - d, ring], [r.right + d, r.top + f * r.height, ring], [r.left + f * r.width, r.bottom + d, ring], [r.left - d, r.top + f * r.height, ring]);
            }
          }
          const picture = (e: Element): Element | null => {
            if (e.matches('img, video, canvas, picture') || (e as HTMLElement).shadowRoot) return e;
            const svg = e.closest('svg');
            if (svg !== null && svg.closest('button, a, [role="button"]') === null) return svg.ownerSVGElement ?? svg;
            return /url\(/.test(getComputedStyle(e).backgroundImage) ? e : null;
          };
          // Hit testing skips an element that lets clicks through, as a background video's layer does: while the
          // search runs, every element takes it.
          const reach = document.createElement('style');
          reach.textContent = '* { pointer-events: auto !important; }';
          document.head.append(reach);
          const found = new Set<Element>();
          let under = false;
          try {
            for (const [x, y, ring] of points) {
              for (const e of document.elementsFromPoint(x, y)) {
                if (e === el || el.contains(e)) continue;
                const p = picture(e);
                if (p !== null && (!p.contains(el) || !p.matches('img, video, canvas, picture, svg'))) {
                  found.add(p);
                  if (ring) under = true;
                }
              }
            }
          } finally {
            reach.remove();
          }
          if (!under) return { over: false, side, held };
          found.forEach((m) => m.setAttribute('data-fl-h-focus-under', ''));
        }
        const c = { x: r.left + r.width / 2, y: r.top + r.height / 2 };
        const swaps = (window as unknown as { flHFocusSwaps: Swaps }).flHFocusSwaps;
        for (const m of document.querySelectorAll('[data-fl-h-focus-under]')) {
          const box = m.getBoundingClientRect();
          const position = at === undefined ? 'center' : `${c.x - box.left - at[0]}px ${c.y - box.top - at[1]}px`;
          const paintsBehind = !m.hasAttribute('data-fl-h-focus-ground') && !m.matches('img, video, canvas, picture, svg') && !(m as HTMLElement).shadowRoot;
          if (paintsBehind) {
            if (!swaps.styles.some((swap) => swap.el === m)) swaps.styles.push({ el: m as HTMLElement, style: m.getAttribute('style') });
            const s = (m as HTMLElement).style;
            s.setProperty('background-image', `url("${src}")`, 'important');
            s.setProperty('background-repeat', 'no-repeat', 'important');
            s.setProperty('background-size', at === undefined ? 'cover' : 'auto', 'important');
            s.setProperty('background-position', position, 'important');
            continue;
          }
          let g = m as HTMLImageElement;
          if (!m.hasAttribute('data-fl-h-focus-ground')) {
            g = document.createElement('img');
            g.setAttribute('data-fl-h-focus-ground', '');
            g.setAttribute('data-fl-h-focus-under', '');
            g.setAttribute('class', m.getAttribute('class') ?? '');
            g.setAttribute('style', m.getAttribute('style') ?? '');
            g.alt = '';
            g.style.width = `${box.width}px`;
            g.style.height = `${box.height}px`;
            swaps.pictures.push({ ground: g, original: m, playing: m instanceof HTMLMediaElement && !m.paused });
            m.replaceWith(g);
          }
          g.src = src;
          g.style.setProperty('object-fit', at === undefined ? 'cover' : 'none', 'important');
          g.style.setProperty('object-position', position, 'important');
        }
        return { over: true, side, held };
      },
      { colour: ground.colour, at: ground.at, photo, margin: RING_MARGIN, squareSide: PHOTO_WINDOW, drift: PHOTO_DRIFT, first: ground === GROUNDS[0] },
    );
    if (!swapped.over) {
      reads.push(await shoot(null, 'own'));
      break;
    }
    cover = swapped.held ? swapped.side : 0;
    reads.push(await shoot(ground, 'own'));
    // A picture lies under the ring where the ground swapped into it is seen around the element, which the first two
    // grounds, white and black, tell. One the page covers there (a card's own fill in front of it) leaves the element
    // on what it sits on, judged on the white ground's shot, which shows it wherever the ground is not seen.
    if (ground === GROUNDS[1]) {
      const [white, black] = [rests.get(GROUNDS[0].name)!, rests.get(GROUNDS[1].name)!];
      const sight = seenAround(bandSamples(white.shot, black.shot, black.box));
      if (!sight.seen) {
        reads.splice(0, reads.length, { ...reads[0], ground: UNDER_RING, over: false });
        break;
      }
      veiled = sight.veiled;
    }
    for (const ring of calibrate) reads.push(await shoot(ground, ring));
  }
  expect(await restoreGrounds(page), `the page after ${where}'s grounds is the page before them`).toEqual(RESTORED);
  return reads.map((read) => ({ ...read, veiled: read.over && veiled }));
}

/**
 * @pre page holds a control's grounds, swapped in by ringsOnGrounds() and recorded in its flHFocusSwaps.
 * @post Each picture is back in its ground's place, a video that was playing plays again, each element painting behind
 *       has its style attribute as before, and no mark or calibration style is left. Returns how many of each are not
 *       as they were (RESTORED's keys): grounds and marks left, the page's pictures not the same nodes in the same
 *       order as before the grounds, style attributes that differ, and videos whose playing differs.
 */
async function restoreGrounds(page: Page): Promise<typeof RESTORED> {
  return page.evaluate(async (pictures) => {
    const holder = window as unknown as { flHFocusSwaps?: Swaps };
    const swaps = holder.flHFocusSwaps ?? { pictures: [], styles: [], before: [...document.querySelectorAll(pictures)] };
    holder.flHFocusSwaps = undefined;
    for (const { ground, original } of swaps.pictures) ground.replaceWith(original);
    for (const { el, style } of swaps.styles) {
      if (style === null) el.removeAttribute('style');
      else el.setAttribute('style', style);
    }
    document.querySelectorAll('[data-fl-h-focus-under]').forEach((e) => e.removeAttribute('data-fl-h-focus-under'));
    document.getElementById('fl-h-focus-calibrate')?.remove();
    const videos = swaps.pictures.filter((swap) => swap.playing).map((swap) => swap.original as HTMLMediaElement);
    await Promise.all(videos.map((video) => video.play().catch(() => undefined)));
    const after = [...document.querySelectorAll(pictures)];
    return {
      grounds: document.querySelectorAll('[data-fl-h-focus-ground]').length,
      marks: document.querySelectorAll('[data-fl-h-focus-under]').length,
      pictures: Math.max(after.length, swaps.before.length) - swaps.before.filter((e, i) => after[i] === e).length,
      styles: swaps.styles.filter(({ el, style }) => el.getAttribute('style') !== style).length,
      videos: swaps.pictures.filter(({ original, playing }) => original instanceof HTMLMediaElement && original.paused === playing).length,
    };
  }, PICTURES);
}

/**
 * @pre reads come from ringsOnGrounds() for the control named where; known, when given, is the one side KNOWN records
 *      its ring failing on.
 * @post Returns one line per read that fails: the control's own ring not holding (on a ground, or on what it sits on
 *       when no picture lies under its ring); a calibration ring holding on a ground it reads under 3:1 on, where the
 *       control's fill beside it does not give it 3:1 either (fill); a focus a script gave that did not show as the
 *       keyboard's; two shots at rest that differ, and where; or a shot the photo's square, magnified, does not cover.
 *       With known, an own ring failing on that side alone passes, and one line says so when any own ring does not fail
 *       that way. With fails, VEILED's grounds for each calibration ring stand in for CALIBRATION's, and one line says
 *       so when the control's picture is not veiled or no calibration ran.
 */
function mediaFaults(where: string, reads: RingRead[], known: string | null = null, fails: Record<string, string[]> | null = null): string[] {
  const lines = reads.flatMap((read) => {
    const at = `${where} on ${read.ground}${read.ring === 'own' ? '' : ` with ${read.ring}`}`;
    const sides = Object.entries(read.contrast.sides).map(([side, share]) => `${side} ${share}`).join(', ');
    const out: string[] = [];
    if (!read.visible) out.push(`${at}: a script's focus did not match :focus-visible`);
    if (read.moved !== null) out.push(`${at}: two shots at rest differ, at x ${read.moved.x.join('–')} and y ${read.moved.y.join('–')} of the ${read.moved.width}×${read.moved.height} px shot`);
    const flipped = flips(read.contrast, read.reread);
    if (flipped.length > 0) out.push(`${at}: two shots at rest read differently: ${flipped.map((side) => `${side} ${read.contrast.sides[side]} with the first, ${read.reread.sides[side]} with the second`).join('; ')}`);
    if (!read.window) out.push(`${at}: the photo's measured ${PHOTO_WINDOW} px square, magnified, does not cover the shot or leaves its luminance range`);
    if (read.ring === 'own' && read.contrast.ok !== true && !(known !== null && failing(read) === known)) out.push(`${at}: the ring does not hold (${sides})${read.over ? '' : ', with no picture under it'}`);
    if (read.ring !== 'own' && read.over && (fails?.[read.ring] ?? CALIBRATION[read.ring].fails).includes(read.ground) && !read.fill && read.contrast.ok !== false) out.push(`${at}: holds (${sides}), where it must fail`);
    return out;
  });
  if (known !== null && !knownHolds(reads, known)) lines.push(`${where}: its known fault, the ${known} side alone on every ground, is gone or has changed: take it out of KNOWN`);
  if (fails !== null && !reads.some((read) => read.veiled)) lines.push(`${where}: its picture is no longer veiled: take it out of VEILED`);
  if (fails !== null && !reads.some((read) => read.ring !== 'own')) lines.push(`${where}: VEILED records its calibration, and none ran here`);
  return lines;
}

/**
 * @pre read comes from ringsOnGrounds().
 * @post Returns the sides its ring does not hold on (under RING_CONTRAST.share), joined with commas, '' for none.
 */
function failing(read: RingRead): string {
  return Object.entries(read.contrast.sides)
    .filter(([, share]) => share !== null && share < RING_CONTRAST.share)
    .map(([side]) => side)
    .join();
}

/**
 * @pre reads come from ringsOnGrounds(); side is a side KNOWN records.
 * @post Returns whether the control's own ring fails on that side alone on every ground read.
 */
function knownHolds(reads: RingRead[], side: string): boolean {
  return reads.filter((read) => read.ring === 'own').every((read) => failing(read) === side);
}

test('the sample names shipped presets: a media control in each media one, a button or link in each styled one', () => {
  const manifests = JSON.parse(readFileSync(MANIFESTS, 'utf8')) as Manifests;
  const presets = shipped();
  const names = presets.map((p) => `${p.component}/${p.handle}`);
  expect([...SAMPLE.own, ...SAMPLE.media, ...SAMPLE.styled, ...SAMPLE.webkit].filter((name) => !names.includes(name))).toEqual([]);
  expect(sampled(presets, SAMPLE.media).filter((p) => mediaNodes(p, manifests).length === 0)).toEqual([]);
  expect(sampled(presets, SAMPLE.styled).filter((p) => styledNodes(p, manifests).length === 0)).toEqual([]);
  // Every entry recorded below is read by a walk of the sample.
  const walked = [...SAMPLE.media, ...SAMPLE.styled];
  expect(RECORDED.filter((where) => !walked.includes(where.split(' › ')[0]))).toEqual([]);
});

test('every element of the sample\'s presets shows its focus ring by keyboard, in forced colours too, and a button style shrinks while pressed', async ({ page, browserName }) => {
  test.setTimeout(600_000);
  // The glob reached the shipped presets: 90 is the count the library shipped at 1.9.4.
  expect(shipped().length).toBeGreaterThanOrEqual(90);
  expect(Object.keys(ABSENT).filter((name) => !shipped().some((p) => `${p.component}/${p.handle}` === name))).toEqual([]);
  const presets = sampled(shipped(), browserName === 'webkit' ? SAMPLE.webkit : SAMPLE.own);
  await servePreviews(page, presets, loopVideo());
  const key = browserName === 'webkit' ? 'Alt+Tab' : 'Tab';
  const manifests = JSON.parse(readFileSync(MANIFESTS, 'utf8')) as Manifests;
  const found: string[] = [];
  const missed: string[] = [];
  const unreached: string[] = [];
  for (const preset of presets) {
    const name = `${preset.component}/${preset.handle}`;
    await page.emulateMedia({ forcedColors: 'none' });
    await page.goto(`${RENDER}${name}`, { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready.then(() => undefined));
    const stops = await tabThrough(page, key);
    if (stops.length === 0) unreached.push(name);
    found.push(...faults(name, stops));
    const seen = new Set(stops.map((stop) => stop.node));
    const absent = ABSENT[name] ?? {};
    const rendered = await page.evaluate(
      (ids) => ids.filter((id) => [...document.querySelectorAll(`[data-fl-node="${id}"]`)].some((el) => el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden')),
      Object.keys(absent),
    );
    found.push(...rendered.map((id) => `${name} › ${id}: declared absent (${absent[id]}) but rendered`));
    const state = (id: string) => (seen.has(id) ? 'reached' : id in absent ? 'absent' : 'MISSED');
    const risky = atRisk(preset, manifests);
    if (risky.length > 0) console.log(`${browserName} ${name}: at risk ${risky.map((id) => `${id} ${state(id)}`).join(', ')}`);
    missed.push(...risky.filter((id) => state(id) === 'MISSED').map((id) => `${name} › ${id}`));
    if (browserName === 'chromium' && name === SAMPLE.own[0]) {
      await page.emulateMedia({ forcedColors: 'active' });
      await page.goto(`${RENDER}${name}`, { waitUntil: 'networkidle' });
      found.push(...faults(`${name} (forced colours)`, await tabThrough(page, key)));
    }
    if (preset.component === 'button-style') {
      await page.emulateMedia({ forcedColors: 'none' });
      await page.goto(`${RENDER}${name}`, { waitUntil: 'networkidle' });
      const button = page.locator('[data-fl-node="button"]').first();
      const box = (await button.boundingBox())!;
      await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
      await page.mouse.down();
      await page.waitForFunction(() => (document.querySelector('[data-fl-node="button"]')?.getAnimations() ?? []).every((a) => a.playState !== 'running'), undefined, { polling: 50, timeout: 5_000 });
      const scale = await button.evaluate((el) => getComputedStyle(el).scale);
      await page.mouse.up();
      // A button that does not scale reads none, its scale 1.
      const value = scale === 'none' ? 1 : scale.endsWith('%') ? parseFloat(scale) / 100 : parseFloat(scale.split(' ')[0]);
      if (Math.abs(value - 0.97) > 0.001) found.push(`${name} › button: pressed scale ${scale}`);
    }
  }
  // A walk that reached nothing passes nothing.
  expect(unreached).toEqual([]);
  expect(found).toEqual([]);
  // Every element whose ring a box could cut was reached, or its preset declares it absent, so a cut of 0 is a
  // measure, not an absence.
  expect(missed).toEqual([]);
});

test('every animation\'s pause control on /fixture-animation keeps its whole focus ring, which the preview cannot draw', async ({ page, browserName }) => {
  // The seed's scenes, on Content's Image left and Card, Features' Illustrated cards and Split showcase, and Hero's
  // Split (seed-fixture-content.php, fixture-animation-pauses.php).
  await page.goto('/fixture-animation', { waitUntil: 'networkidle' });
  const total = await page.locator('[data-fl-animation-control]').count();
  expect(total).toBe(7);
  const reached = new Set<number>();
  const cuts: string[] = [];
  for (let i = 0; i < 200 && reached.size < total; i++) {
    await page.keyboard.press(browserName === 'webkit' ? 'Alt+Tab' : 'Tab');
    const index = await page.evaluate(() => {
      document.querySelector('[data-fl-h-focus-last]')?.removeAttribute('data-fl-h-focus-last');
      const at = [...document.querySelectorAll('[data-fl-animation-control]')].indexOf(document.activeElement as Element);
      if (at >= 0) document.activeElement!.setAttribute('data-fl-h-focus-last', '');
      return at;
    });
    if (index < 0 || reached.has(index)) continue;
    reached.add(index);
    const cut = (await page.evaluate(cutIn, { selector: '[data-fl-h-focus-last]' })) as Cut | null;
    if (cut !== null && cut.px > 0.5) cuts.push(`pause control ${index + 1}: outline cut ${cut.px}px by ${cut.by}`);
  }
  expect(reached.size).toBe(total);
  expect(cuts).toEqual([]);
});

/**
 * @pre page shows a render; key is the engine's Tab; selector picks the elements to mark.
 * @post Tabs from the top of the document through every element the keyboard reaches and marks, in the order reached,
 *       the first element matching selector of each id (its data-fl-h-focus-pause, else its node's) among ids (any when
 *       null), or with every each of them, the second on as <id>#2 and so on, data-fl-h-focus-media-index n and
 *       data-fl-h-focus-id its id; returns the ids marked.
 *       Moving the focus into a carousel stops its rotation for good, but on its rotation control (carousel.js), which
 *       the media test presses.
 */
async function markReached(page: Page, key: string, selector: string, ids: string[] | null, every = false): Promise<string[]> {
  await page.evaluate(() => {
    (document.activeElement as HTMLElement | null)?.blur();
    window.scrollTo(0, 0);
  });
  const marked: string[] = [];
  for (let guard = 0; guard < 150; guard++) {
    await page.keyboard.press(key);
    const step = await page.evaluate(
      ({ selector, ids, count, every }) => {
        const el = document.activeElement;
        if (el === null || el === document.body || el.hasAttribute('data-fl-h-focus-walked')) return { done: true, id: null };
        el.setAttribute('data-fl-h-focus-walked', '');
        if (!el.matches(selector)) return { done: false, id: null };
        const node = el.getAttribute('data-fl-h-focus-pause') ?? el.closest('[data-fl-node]')?.getAttribute('data-fl-node') ?? `#${count}`;
        if (ids !== null && !ids.includes(node)) return { done: false, id: null };
        const taken = [...document.querySelectorAll('[data-fl-h-focus-media-index]')].filter((e) => {
          const id = e.getAttribute('data-fl-h-focus-id')!;
          return id === node || id.startsWith(`${node}#`);
        }).length;
        if (taken > 0 && !every) return { done: false, id: null };
        const id = taken === 0 ? node : `${node}#${taken + 1}`;
        el.setAttribute('data-fl-h-focus-media-index', String(count));
        el.setAttribute('data-fl-h-focus-id', id);
        return { done: false, id };
      },
      { selector, ids, count: marked.length, every },
    );
    if (step.done) break;
    if (step.id !== null) marked.push(step.id);
  }
  return marked;
}

/**
 * @pre page shows a render, the walk done (markReached()).
 * @post Every track of each marquee on it that has a control stands still: its animation off and the track moved along
 *       its axis so that the item nearest past the control, among the items listed twice, has its centre in line with
 *       the control's centre, a move within the loop's own range (from minus half the track to 0), so a place the
 *       strip passes through. Returns, per track, its axis and the move in px, or null where no item lies past the
 *       control within that range (the track then stands where it starts).
 *       A strip runs while its own control has the focus (marquee.js holds it for focus on anything else) and at
 *       rest, so its control's shots would meet the strip wherever its clock had carried it; this place, from the
 *       layout alone, is the same in every engine and every run, and puts an item under the control's ring.
 */
async function stillMarquees(page: Page): Promise<Array<{ axis: string; move: number | null }>> {
  return page.evaluate(() =>
    [...document.querySelectorAll('[data-fl-marquee]')].flatMap((marquee) => {
      const control = marquee.querySelector('[data-fl-marquee-control]');
      if (control === null) return [];
      return [...marquee.querySelectorAll<HTMLElement>('[data-fl-marquee-track]')].map((track) => {
        const vertical = /marquee-y/.test(getComputedStyle(track).animationName);
        track.style.setProperty('animation', 'none', 'important');
        track.style.setProperty('transform', 'none', 'important');
        const centre = (r: DOMRect) => (vertical ? r.top + r.height / 2 : r.left + r.width / 2);
        const at = centre(control.getBoundingClientRect());
        const box = track.getBoundingClientRect();
        const half = (vertical ? box.height : box.width) / 2;
        const moves = [...track.children].map((item) => at - centre(item.getBoundingClientRect())).filter((move) => move <= 0 && move > -half);
        const move = moves.length > 0 ? Math.max(...moves) : null;
        if (move !== null) track.style.setProperty('transform', vertical ? `translateY(${move}px)` : `translateX(${move}px)`, 'important');
        return { axis: vertical ? 'y' : 'x', move: move === null ? null : Math.round(move * 10) / 10 };
      });
    }),
  );
}

test('every media control of the sample\'s presets draws a ring that holds on any picture under it: six grounds, where the single-ink rings it replaced fail', async ({ page, browserName }) => {
  test.skip(browserName !== GROUNDS_ENGINE, `the six grounds are measured in ${GROUNDS_ENGINE}`);
  test.setTimeout(600_000);
  const manifests = JSON.parse(readFileSync(MANIFESTS, 'utf8')) as Manifests;
  const media = shipped().filter((p) => mediaNodes(p, manifests).length > 0);
  for (const [where, entry] of Object.entries(VEILED)) expect(Object.keys(entry.fails).sort(), `VEILED names every calibration ring at ${where}`).toEqual(Object.keys(CALIBRATION).sort());
  // The presets with a control over a picture: 37 when the media ring shipped.
  expect(media.length).toBeGreaterThanOrEqual(37);
  const presets = sampled(media, SAMPLE.media);
  await servePreviews(page, presets, loopVideo(), MEDIA_SAMPLES);
  const decoder = await page.context().newPage();
  const photo = `data:image/jpeg;base64,${readFileSync(new URL('../fixtures/sample-photo.jpg', import.meta.url)).toString('base64')}`;
  const key = browserName === 'webkit' ? 'Alt+Tab' : 'Tab';
  const found: string[] = [];
  const measured = new Set<string>();
  const reached = new Set<string>();
  const calibrated = new Set<string>();
  const overPictures = new Set<string>();
  const shares: ReturnType<typeof shareRows> = [];
  for (const preset of presets) {
    const name = `${preset.component}/${preset.handle}`;
    // The preview draws no animation: an animation's pause control is measured on /fixture-animation.
    const ids = mediaNodes(preset, manifests).filter((id) => !id.endsWith('animation.pause'));
    await page.goto(`${RENDER}${name}`, { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready.then(() => undefined));
    const marked = await markReached(page, key, '*', ids);
    const rendered = await page.evaluate(
      (ids) => ids.filter((id) => [...document.querySelectorAll(`[data-fl-node="${id}"]`)].some((el) => el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden')),
      ids,
    );
    found.push(...rendered.filter((id) => !marked.includes(id)).map((id) => `${name} › ${id}: rendered, but the keyboard never reached it`));
    // The walk leaves a carousel rotating where its rotation control had the keyboard, which does not stop it
    // (carousel.js): the reader's press stops it, so no slide moves under a control between its shots.
    for (const rotation of await page.locator('[data-fl-carousel-control="rotation"]').all()) {
      if (!(await rotation.isVisible()) || (await rotation.getAttribute('data-fl-paused')) !== null) continue;
      await rotation.press('Enter');
      await expect(rotation).toHaveAttribute('data-fl-paused', '');
    }
    // A strip runs under its own control's focus and at rest: it stands still at one place, from the layout.
    const strips = await stillMarquees(page);
    if (strips.length > 0) {
      const at = strips.map((strip) => `${strip.axis} ${strip.move === null ? '0px, no item past its control' : `${strip.move}px`}`).join(', ');
      test.info().annotations.push({ type: 'still strip', description: `${name}: ${at}` });
      console.log(`${browserName} ${name}: strip stilled at ${at}`);
    }
    for (const id of marked) {
      await page.evaluate((id) => {
        document.querySelector('[data-fl-h-focus-media]')?.removeAttribute('data-fl-h-focus-media');
        document.querySelector(`[data-fl-h-focus-id="${CSS.escape(id)}"]`)!.setAttribute('data-fl-h-focus-media', '');
      }, id);
      const calibrate = calibrated.has(id) ? [] : Object.keys(CALIBRATION);
      const reads = await ringsOnGrounds(page, decoder, photo, calibrate, `${name} › ${id}`);
      if (calibrate.length > 0 && reads.every((read) => read.over)) calibrated.add(id);
      if (reads.some((read) => read.over)) overPictures.add(id);
      const known = KNOWN[`${name} › ${id}`];
      shares.push(...shareRows(`${name} › ${id}`, reads));
      found.push(...mediaFaults(`${name} › ${id}`, reads, known?.side ?? null, VEILED[`${name} › ${id}`]?.fails ?? null));
      if (known !== undefined && knownHolds(reads, known.side)) {
        test.info().annotations.push({ type: 'known', description: `${name} › ${id}: the ${known.side} side on every ground: ${known.cause}` });
      }
      // A video's pause control sits in the box of the picture it pauses: with no picture under its ring, the search
      // missed that picture, and the grounds were never swapped in, unless OFF_PICTURE records it.
      const off = OFF_PICTURE[`${name} › ${id}`];
      const bare = reads.some((read) => !read.over);
      if (id.endsWith('.pause') && bare && off === undefined) found.push(`${name} › ${id}: no picture under it to swap`);
      if (off !== undefined && !bare) found.push(`${name} › ${id}: a picture is seen under it: take it out of OFF_PICTURE`);
      if (off !== undefined && bare) test.info().annotations.push({ type: 'known', description: `${name} › ${id}: no picture under it: ${off}` });
      measured.add(`${preset.component} ${id}`);
      reached.add(`${name} › ${id}`);
      const own = reads.filter((read) => read.ring === 'own');
      console.log(`${browserName} ${name} › ${id}: ${own.map((read) => `${read.ground} ${read.contrast.ok ? 'holds' : 'FAILS'}`).join(', ')}${own.some((read) => !read.over) ? ' (no picture under it)' : ''}`);
    }
  }
  await test.info().attach('ring shares', { body: JSON.stringify(shares), contentType: 'application/json' });
  expect(found).toEqual([]);
  // A known fault, a veiled picture, or a pause off its picture is read where it is recorded, or its entry would pass
  // unread.
  expect(recordedFor(manifests, mediaNodes).filter((where) => !reached.has(where))).toEqual([]);
  // Every entry is a media control's or a styled control's, which the test below reads: none outlives its control.
  const recorded = [...recordedFor(manifests, mediaNodes), ...recordedFor(manifests, styledNodes)];
  expect(RECORDED.filter((where) => !recorded.includes(where))).toEqual([]);
  // Each component with a video or carousel control had one measured, and each kind of control was calibrated over a
  // picture: a measure that never ran passes nothing.
  const kinds = [...new Set(presets.filter((p) => mediaNodes(p, manifests).some((id) => !id.endsWith('animation.pause'))).map((p) => p.component))].sort();
  expect([...new Set([...measured].map((m) => m.split(' ')[0]))].sort()).toEqual(kinds);
  expect(calibrated.size).toBeGreaterThan(0);
  expect([...overPictures].filter((id) => !calibrated.has(id)), 'each kind of control over a picture, calibrated over one').toEqual([]);
});

/**
 * @pre manifests are that plugin's exported manifests; nodesOf picks a preset's nodes (mediaNodes(), styledNodes()).
 * @post Returns the RECORDED entries whose control is one of the nodes nodesOf picks: the entries a test over
 *       those nodes must reach.
 */
function recordedFor(manifests: Manifests, nodesOf: (preset: Shipped, manifests: Manifests) => string[]): string[] {
  const presets = new Map(shipped().map((p) => [`${p.component}/${p.handle}`, p]));
  return RECORDED.filter((where) => {
    const [name, id] = where.split(' › ');
    const preset = presets.get(name);
    return preset !== undefined && nodesOf(preset, manifests).includes(id.replace(/#\d+$/, ''));
  });
}

test('every button and link the sample\'s presets put over a picture draws the media ring there, a button after the first too: six grounds, where the single-ink rings fail', async ({ page, browserName }) => {
  test.skip(browserName !== GROUNDS_ENGINE, `the six grounds are measured in ${GROUNDS_ENGINE}`);
  test.setTimeout(600_000);
  const manifests = JSON.parse(readFileSync(MANIFESTS, 'utf8')) as Manifests;
  const presets = sampled(shipped().filter((p) => styledNodes(p, manifests).length > 0), SAMPLE.styled);
  await servePreviews(page, presets, loopVideo(), MEDIA_SAMPLES);
  const decoder = await page.context().newPage();
  const photo = `data:image/jpeg;base64,${readFileSync(new URL('../fixtures/sample-photo.jpg', import.meta.url)).toString('base64')}`;
  const key = browserName === 'webkit' ? 'Alt+Tab' : 'Tab';
  const found: string[] = [];
  const overPictures: string[] = [];
  const reached = new Set<string>();
  const calibrated = new Set<string>();
  const shares: ReturnType<typeof shareRows> = [];
  for (const preset of presets) {
    const name = `${preset.component}/${preset.handle}`;
    await page.goto(`${RENDER}${name}`, { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready.then(() => undefined));
    const marked = await markReached(page, key, '*', styledNodes(preset, manifests), true);
    // As in the media test: the reader's press stops a carousel the walk left rotating.
    for (const rotation of await page.locator('[data-fl-carousel-control="rotation"]').all()) {
      if (!(await rotation.isVisible()) || (await rotation.getAttribute('data-fl-paused')) !== null) continue;
      await rotation.press('Enter');
      await expect(rotation).toHaveAttribute('data-fl-paused', '');
    }
    for (const id of marked) {
      const where = `${name} › ${id}`;
      const inMark = await page.evaluate((id) => {
        document.querySelector('[data-fl-h-focus-media]')?.removeAttribute('data-fl-h-focus-media');
        const el = document.querySelector(`[data-fl-h-focus-id="${CSS.escape(id)}"]`)!;
        el.setAttribute('data-fl-h-focus-media', '');
        return el.closest('[data-fl-media]') !== null;
      }, id);
      // Every styled control is read, marked or not: one with a picture under its ring and no mark around it draws the
      // Brand's ring over a photo, the fault Focus over an image is for. With no picture under it, one shot.
      const kind = `${preset.component} ${id.replace(/#\d+$/, '')}`;
      const calibrate = calibrated.has(kind) ? [] : Object.keys(CALIBRATION);
      const reads = await ringsOnGrounds(page, decoder, photo, calibrate, where);
      const over = reads.some((read) => read.over);
      reached.add(where);
      if (over && !inMark) found.push(`${where}: a picture under its ring, but no Focus over an image mark around it`);
      if (!over && !inMark) continue;
      if (over && calibrate.length > 0) calibrated.add(kind);
      if (over) overPictures.push(where);
      // Inside the mark with no picture under it (a card that paints its own ground in front of the picture): the
      // media ring is judged on what it sits on, as the media test judges a control with no picture under it.
      if (!over) test.info().annotations.push({ type: 'no picture under it', description: where });
      shares.push(...shareRows(where, reads));
      const known = KNOWN[where];
      found.push(...mediaFaults(where, reads, known?.side ?? null, VEILED[where]?.fails ?? null));
      if (known !== undefined && knownHolds(reads, known.side)) {
        test.info().annotations.push({ type: 'known', description: `${where}: the ${known.side} side on every ground: ${known.cause}` });
      }
      const own = reads.filter((read) => read.ring === 'own');
      console.log(`${browserName} ${where}: ${own.map((read) => `${read.ground} ${read.contrast.ok ? 'holds' : 'FAILS'}`).join(', ')}${over ? '' : ' (no picture under it)'}`);
    }
  }
  await test.info().attach('ring shares', { body: JSON.stringify(shares), contentType: 'application/json' });
  expect(found).toEqual([]);
  // A known fault, or a veiled picture, of a styled control is read where it is recorded.
  expect(recordedFor(manifests, styledNodes).filter((where) => !reached.has(where))).toEqual([]);
  // A measure that never ran passes nothing: a styled control over a picture, a button after the first among them.
  expect(overPictures.length).toBeGreaterThan(0);
  expect(overPictures.filter((where) => /#\d+$/.test(where)), 'a button after the first, over a picture').not.toEqual([]);
});

test('a button after the first keeps over a picture the media ring its first style draws, where its own style has no look there, and the accent ring on a plain ground', async ({ page, browserName }) => {
  const hero = shipped().find((p) => p.component === 'hero' && p.handle === 'centered')!;
  await servePreviews(page, [hero], loopVideo(), MEDIA_SAMPLES);
  await page.goto(`${RENDER}hero/centered`, { waitUntil: 'networkidle' });
  // The buttons over the picture, named once, so they are found again once the mark is off.
  await page.evaluate(() => document.querySelectorAll('[data-fl-media] [data-fl-node="button"]').forEach((el, i) => el.setAttribute('data-fl-h-focus-tie', String(i))));
  const buttons = page.locator('[data-fl-h-focus-tie]');
  expect(await buttons.count()).toBeGreaterThanOrEqual(2);
  // A key press first, as the walk gives ringsOnGrounds(): a focus by script then matches :focus-visible in each
  // engine.
  await page.keyboard.press(browserName === 'webkit' ? 'Alt+Tab' : 'Tab');
  // strip takes out the button's own looks under Focus over an image, as a style after the first with none there has
  // it: its accent ring under not-first:focus-visible: (0,3,0) is then all that answers the first style's media ring
  // (0,4,0), whatever order the CSS writes them in.
  const ring = (index: number, strip = false) =>
    buttons.nth(index).evaluate((el, strip) => {
      if (strip) el.setAttribute('class', (el.getAttribute('class') ?? '').split(/\s+/).filter((token) => !token.startsWith('not-first:[[data-fl-media]')).join(' '));
      (el as HTMLElement).focus({ focusVisible: true, preventScroll: true } as FocusOptions);
      const style = getComputedStyle(el);
      // The accent as it resolves where the button sits.
      const probe = document.createElement('span');
      probe.style.color = 'var(--fl-ink-accent)';
      el.parentElement!.append(probe);
      const accent = getComputedStyle(probe).color;
      probe.remove();
      return { visible: el.matches(':focus-visible'), color: style.outlineColor, style: style.outlineStyle, shadow: style.boxShadow, accent };
    }, strip);
  for (const [index, strip] of [[0, false], [1, false], [1, true]] as const) {
    const read = await ring(index, strip);
    const what = `button ${index + 1}${strip ? ', its own looks there taken out' : ''}`;
    expect(read, what).toMatchObject({ visible: true, color: 'rgb(0, 0, 0)', style: 'solid' });
    expect(read.shadow, what).toContain('rgb(255, 255, 255)');
  }
  // The same buttons on a plain ground, the mark taken off: the accent ring.
  await page.evaluate(() => document.querySelectorAll('[data-fl-media]').forEach((el) => el.removeAttribute('data-fl-media')));
  for (const index of [0, 1]) {
    const read = await ring(index);
    expect(read.accent, `button ${index + 1}: the accent is not black there`).not.toBe('rgb(0, 0, 0)');
    expect(read, `button ${index + 1} on a plain ground`).toMatchObject({ visible: true, color: read.accent, style: 'solid' });
  }
});

test('an animation\'s pause control on /fixture-animation draws a ring that holds on any picture: the scene swapped for six grounds', async ({ page, browserName }) => {
  test.skip(browserName !== GROUNDS_ENGINE, `the six grounds are measured in ${GROUNDS_ENGINE}`);
  test.setTimeout(300_000);
  // The seed's scenes (fixture-animation-pauses.php), as the cut test above reads them; run it with this plugin's
  // presets installed and the site's CSS built from them, as a site that updates has.
  await page.goto('/fixture-animation', { waitUntil: 'networkidle' });
  const total = await page.locator('[data-fl-animation-control]').count();
  expect(total).toBe(7);
  const decoder = await page.context().newPage();
  const photo = `data:image/jpeg;base64,${readFileSync(new URL('../fixtures/sample-photo.jpg', import.meta.url)).toString('base64')}`;
  const key = browserName === 'webkit' ? 'Alt+Tab' : 'Tab';
  // Each control is its own: the seven share their node's id, so they are told apart by their place.
  await page.evaluate(() => document.querySelectorAll('[data-fl-animation-control]').forEach((el, i) => el.setAttribute('data-fl-h-focus-pause', String(i + 1))));
  const marked = await markReached(page, key, '[data-fl-animation-control]', null);
  expect(marked.length).toBe(total);
  const found: string[] = [];
  const shares: ReturnType<typeof shareRows> = [];
  for (const [i, id] of marked.slice(0, SAMPLE.pauses).entries()) {
    await page.evaluate((id) => {
      document.querySelector('[data-fl-h-focus-media]')?.removeAttribute('data-fl-h-focus-media');
      document.querySelector(`[data-fl-h-focus-id="${CSS.escape(id)}"]`)!.setAttribute('data-fl-h-focus-media', '');
    }, id);
    const reads = await ringsOnGrounds(page, decoder, photo, i === 0 ? Object.keys(CALIBRATION) : [], `pause control ${i + 1}`);
    shares.push(...shareRows(`pause control ${i + 1}`, reads));
    found.push(...mediaFaults(`pause control ${i + 1}`, reads));
    if (reads.some((read) => !read.over)) found.push(`pause control ${i + 1}: no scene under it to swap`);
  }
  await test.info().attach('ring shares', { body: JSON.stringify(shares), contentType: 'application/json' });
  expect(found).toEqual([]);
});

test('a ring\'s cut is read off the engine\'s own layout: at a clipping edge, in a rounded corner and at the screen\'s side, and not with room or past a box that does not hold it', async ({ page }) => {
  // Each ring reaches 4 px past its 40 px box (2 px wide, 2 px out); a box's own corners are square.
  await page.setContent(`<style>
    body { margin: 0 }
    .clip { position: relative; width: 200px; height: 120px; overflow: hidden; margin: 40px }
    .ring { position: absolute; width: 40px; height: 40px; border-radius: 0; outline: 2px solid #000; outline-offset: 2px }
  </style>
  <div class="clip"><div class="ring" id="edge" style="right: 1px; top: 40px"></div></div>
  <div class="clip"><div class="ring" id="room" style="right: 8px; top: 40px"></div></div>
  <div class="clip" style="border-radius: 24px"><div class="ring" id="corner" style="right: 6px; bottom: 6px"></div></div>
  <div class="ring" id="side" style="left: 0; top: 600px"></div>
  <div style="position: relative; width: 300px; margin: 40px"><div style="overflow: hidden; width: 200px; height: 120px"><div class="ring" id="held" style="right: -2px; top: 40px"></div></div></div>`);
  const cut = (id: string) => page.evaluate(cutIn, { selector: `#${id}` }) as Promise<Cut>;
  // 4 px of reach, 1 px of room.
  expect((await cut('edge')).px).toBeCloseTo(3, 1);
  expect(await cut('room')).toEqual({ px: 0, by: null });
  // 6 px of room on both edges clears a square box, not a 24 px corner: the ring's corner lies 2 px in from each edge.
  expect((await cut('corner')).px).toBeCloseTo(Math.hypot(22, 22) - 24, 1);
  expect(await cut('side')).toEqual({ px: 4, by: 'viewport' });
  // An absolute element is held by its positioned box, not by the static one that clips between them.
  expect(await cut('held')).toEqual({ px: 0, by: null });
});

test('two shots at rest differ where a change of 3:1 lies, and read differently where a side holds with one and fails with the other', () => {
  // A 40 px shot of a 16 px box at 12, 12, its pixels the fill but where paint gives one; around() is how far a pixel
  // lies outside the box, 0 within it.
  const shot = (fill: number[], paint: (x: number, y: number) => number[] | undefined = () => undefined): Shot => {
    const data: number[] = [];
    for (let y = 0; y < 40; y++) for (let x = 0; x < 40; x++) data.push(...(paint(x, y) ?? fill), 255);
    return { width: 40, height: 40, data };
  };
  const around = (x: number, y: number) => Math.max(12 - x, x - 27, 12 - y, y - 27, 0);
  const read = (focused: Shot, rest: Shot) => ringContrast({ focused, rest, box: { x: 12, y: 12, w: 16, h: 16, radii: [0, 0, 0, 0], scale: 1 }, ring: black, limits: RING_CONTRAST }) as Contrast;
  const [white, black, edge, light, dim] = [[255, 255, 255], [0, 0, 0], [30, 30, 30], [90, 90, 90], [80, 80, 80]];
  // The media ring on a black ground: a white band against the box, the black outline past it. An edge beside the
  // ring drifts 30 levels into the ring's black between the two shots at rest, under 3:1: no region, no flip.
  const ringed = shot(black, (x, y) => ([1, 2].includes(around(x, y)) ? white : undefined));
  const drifting = shot(black, (x, y) => ((x === 8 || x === 31) && y === 20 ? edge : undefined));
  expect(movedBetween(drifting, drifting)).toBeNull();
  expect(flips(read(ringed, drifting), read(ringed, drifting))).toEqual([]);
  expect(movedBetween(drifting, shot(black))).toBeNull();
  expect([read(ringed, drifting).ok, read(ringed, shot(black)).ok]).toEqual([true, true]);
  expect(flips(read(ringed, drifting), read(ringed, shot(black)))).toEqual([]);
  // A black ring on a grey that reads 3.04:1 against it, where the left of the box darkens to 2.6:1 before the focused
  // shot: the first shot at rest has its left side hold, the second, as the focused shot, has it fail; under 3:1.
  const box = (x: number, y: number) => (around(x, y) === 0 ? black : undefined);
  const first = shot(light, box);
  const second = shot(light, (x, y) => box(x, y) ?? (x < 12 ? dim : undefined));
  const focused = shot(light, (x, y) => box(x, y) ?? ([1, 2].includes(around(x, y)) ? black : x < 12 ? dim : undefined));
  expect(movedBetween(first, second)).toBeNull();
  expect([read(focused, first).sides.left, read(focused, second).sides.left]).toEqual([1, 0]);
  expect(flips(read(focused, first), read(focused, second))).toEqual(['left']);
  // A change by 3:1 outside every side's band: a region, no flip.
  const lit = shot(black, (x, y) => (x === 1 && y === 1 ? white : undefined));
  expect(movedBetween(shot(black), lit)).toEqual({ x: [1, 1], y: [1, 1], width: 40, height: 40 });
  expect(flips(read(ringed, shot(black)), read(ringed, lit))).toEqual([]);
});

/**
 * @pre page is signed in to the CP.
 * @post page shows the shipped FAQ Accordion's preview; returns its first item and a read of the item's background
 *       once its transitions have ended.
 */
async function accordionItem(page: Page) {
  const accordion = shipped().find((preset) => preset.component === 'faqs' && preset.handle === 'accordion');
  expect(accordion).toBeDefined();
  await servePreviews(page, [accordion!]);
  await page.goto(`${RENDER}faqs/accordion`, { waitUntil: 'networkidle' });
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
  const item = page.locator('[data-fl-node="item"]').first();
  const background = async (): Promise<string> => {
    await item.evaluate((el) => Promise.all(el.getAnimations().map((animation) => animation.finished)));
    return item.evaluate((el) => getComputedStyle(el).backgroundColor);
  };
  return { item, background };
}

test('a FAQ item takes its hover look while its question has the keyboard focus (Focus inside)', async ({ page, browserName }) => {
  const { item, background } = await accordionItem(page);
  const rest = await background();
  await item.hover();
  const hovered = await background();
  await page.mouse.move(0, 0);
  expect(await background()).toBe(rest);
  await page.keyboard.press(browserName === 'webkit' ? 'Alt+Tab' : 'Tab');
  expect(await page.evaluate(() => document.activeElement?.getAttribute('data-fl-node'))).toBe('question');
  expect(await item.evaluate((el) => el.contains(document.activeElement))).toBe(true);
  expect(hovered).not.toBe(rest);
  expect(await background()).toBe(hovered);
});

// Chromium and Firefox focus a button a click presses, without :focus-visible; WebKit leaves the focus where it was.
test('a FAQ item drops its hover look once the pointer leaves, even with its question focused by a click', async ({ page }) => {
  const { item, background } = await accordionItem(page);
  const rest = await background();
  await item.locator('[data-fl-node="question"]').click();
  await page.mouse.move(0, 0);
  expect(await background()).toBe(rest);
});

/**
 * @pre page is signed in to the CP.
 * @post The shipped Portfolio grid is shown. Returns its first two cards, a link added to the first card's title (its
 *       click does nothing), and a reader of a card's picture opacity once its transition is done. The shipped cards
 *       hold nothing the keyboard reaches (their button is hidden), so the link stands for a card's title link (the
 *       title lies over the card's lower part, so only a link in it takes a click there), and the second card is made
 *       focusable itself, as a card that is its own link is; the page changes, nothing is saved.
 */
async function portfolioCards(page: Page) {
  const grid = shipped().find((preset) => preset.component === 'entries' && preset.handle === 'portfolio-grid');
  expect(grid).toBeDefined();
  await servePreviews(page, [grid!]);
  await page.goto(`${RENDER}entries/portfolio-grid`, { waitUntil: 'networkidle' });
  const cards = page.locator('[data-fl-node="item"]');
  await cards.first().evaluate((card) => {
    const link = card.ownerDocument.createElement('a');
    link.href = '#';
    link.textContent = 'Open';
    link.setAttribute('data-h-focus', 'link');
    link.addEventListener('click', (event) => event.preventDefault());
    card.querySelector('[data-fl-node="title"]')!.append(link);
  });
  await cards.nth(1).evaluate((card) => card.setAttribute('tabindex', '0'));
  const opacity = async (card: number): Promise<string> => {
    const picture = cards.nth(card).locator('[data-fl-node="image"]');
    await picture.evaluate((el) => Promise.all(el.getAnimations().map((animation) => animation.finished)));
    return picture.evaluate((el) => getComputedStyle(el).opacity);
  };
  return { cards, link: cards.first().locator('[data-h-focus="link"]'), opacity };
}

test('a card takes its hover look while a link in it, or the card itself, has the keyboard focus (Item focus)', async ({ page, browserName }) => {
  const { cards, opacity } = await portfolioCards(page);
  const rest = await opacity(0);
  await cards.first().hover();
  const hovered = await opacity(0);
  await page.mouse.move(0, 0);
  expect(hovered).not.toBe(rest);
  expect(await opacity(0)).toBe(rest);
  for (let i = 0; i < 10 && (await page.evaluate(() => document.activeElement?.getAttribute('data-h-focus'))) !== 'link'; i++) {
    await page.keyboard.press(browserName === 'webkit' ? 'Alt+Tab' : 'Tab');
  }
  expect(await page.evaluate(() => document.activeElement?.getAttribute('data-h-focus'))).toBe('link');
  expect(await opacity(0)).toBe(hovered);
  await page.keyboard.press(browserName === 'webkit' ? 'Alt+Tab' : 'Tab');
  expect(await cards.nth(1).evaluate((card) => card === document.activeElement)).toBe(true);
  expect([await opacity(0), await opacity(1)]).toEqual([rest, hovered]);
});

// Chromium and Firefox focus a link or a focusable box a click presses, without :focus-visible; WebKit leaves the focus
// where it was.
test('a card drops its hover look once the pointer leaves, even with its link or itself focused by a click', async ({ page }) => {
  const { cards, link, opacity } = await portfolioCards(page);
  const rest = await opacity(0);
  await link.click();
  await page.mouse.move(0, 0);
  expect(await opacity(0)).toBe(rest);
  await cards.nth(1).click();
  await page.mouse.move(0, 0);
  expect(await opacity(1)).toBe(rest);
});
