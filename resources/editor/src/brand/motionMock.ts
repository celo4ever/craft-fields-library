/**
 * The Motion tab's mock of the site (docs/specs/MOTION-SYSTEM.md §8): the prototype's miniature page, drawn in an
 * iframe with the Brand's fonts and colours, its nodes carrying the role classes and hooks the site's would, so the
 * draft's motion system CSS plays on it as it would on the site. Pure: markup and CSS as text.
 */
import { GROUND_INKS } from './model';
import { motionColours, motionSystemCss } from './motionSystem';
import { AUTO, motionChoices, viewTransitionInForce } from './motionValues';
import { splitHeadline } from './split';
import type { BrandModel, MotionSample } from './types';

/** The menu's labels where the header gives fewer than four (PHP MotionSample::LINKS). */
export const FALLBACK_LINKS: ReadonlyArray<string> = ['Home', 'Work', 'Approach', 'Contact'];

/** The attribute that stands in for the pointer when a demo hovers a link or a row. */
export const DEMO_HOVER = 'data-fl-demo-hover';

const MONO = 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace';

/**
 * The mock's own look, the prototype's, in a layer before the system's `components`: on the site a preset's utilities
 * win over the system and the system over the page's base, so here the system's rules win over the mock's base, as
 * they would over a preset that sets nothing on that property.
 */
const BASE_CSS = `@layer fl-mock, components;
@layer fl-mock {
  :root {
${GROUND_INKS.map(({ ink }) => `    --fl-${ink}: var(--fl-ground-page-${ink});`).join('\n')}
    color-scheme: light;
  }
  .fl-ground-dark {
${GROUND_INKS.map(({ ink }) => `    --fl-${ink}: var(--fl-ground-dark-${ink});`).join('\n')}
    background: var(--fl-neutral-900);
    color: var(--fl-ink);
  }
  html, body { margin: 0; }
  body { background: var(--m-paper); color: var(--m-ink); font-family: var(--fl-text-body-md-family, var(--fl-font-principal, system-ui, sans-serif)); font-size: 13px; line-height: 1.45; -webkit-font-smoothing: antialiased; }
  .m-stage { position: relative; display: flex; flex-direction: column; gap: 18px; padding: 0 24px 24px; }
  .m-nav { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; justify-content: space-between; gap: 16px; margin: 0 -24px; padding: 14px 24px 12px; background: var(--m-paper); border-bottom: 1px solid var(--m-rule); }
  .m-mark { display: inline-flex; align-items: center; padding: 6px 11px; border-radius: 999px; background: var(--m-ink); color: var(--m-paper); font-family: var(--fl-text-h1-family, inherit); font-size: 13px; font-weight: 600; line-height: 1; text-decoration: none; white-space: nowrap; }
  .m-links { display: flex; align-items: center; gap: 14px; }
  .m-link { position: relative; padding: 3px 0; color: inherit; font-size: 12px; font-weight: 500; text-decoration: none; }
  .m-hero { display: grid; gap: 14px; }
  .m-hero__text { display: flex; flex-direction: column; gap: 8px; }
  .m-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 16px; }
  .m-button { display: inline-flex; align-items: center; gap: 6px; padding: 7px 12px; border: 1px solid var(--m-ink); background: transparent; color: var(--m-ink); font-size: 11.5px; font-weight: 500; line-height: 1.2; text-decoration: none; }
  .m-button svg { display: block; width: 12px; height: 12px; }
  .m-cta { position: relative; padding: 3px 0; color: inherit; font-size: 11.5px; font-weight: 500; text-decoration: none; }
  .m-title { margin: 0; font-family: var(--fl-text-h1-family, inherit); font-size: clamp(26px, 6.5vw, 40px); font-weight: var(--fl-text-h1-weight, 600); line-height: 0.96; letter-spacing: var(--fl-text-h1-tracking, -0.02em); }
  .m-copy { display: flex; flex-direction: column; gap: 5px; }
  .m-line { display: block; height: 4px; border-radius: 1px; background: currentColor; opacity: 0.16; }
  .m-frame { width: 100%; aspect-ratio: 16 / 9; max-height: 158px; overflow: hidden; background: var(--m-tint); }
  .m-frame svg, .m-story svg, .m-card__media svg { display: block; width: 100%; height: 100%; }
  .m-meter { display: flex; align-items: center; gap: 12px; }
  .m-meter__bar { position: relative; flex: 1; height: 3px; overflow: hidden; background: var(--m-rule); }
  .m-meter__bar span { position: absolute; inset: 0 auto 0 0; width: 65%; background: var(--m-ink); }
  .m-mono { font-family: ${MONO}; font-size: 10px; font-variant-numeric: tabular-nums; white-space: nowrap; opacity: 0.65; }
  .m-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; padding: 14px 0; border-top: 1px solid var(--m-rule); border-bottom: 1px solid var(--m-rule); }
  .m-stat { display: flex; flex-direction: column; gap: 2px; }
  .m-stat strong { font-family: var(--fl-text-h1-family, inherit); font-size: 20px; font-weight: 600; line-height: 1.05; letter-spacing: -0.02em; font-variant-numeric: tabular-nums; }
  .m-stat span { font-size: 10.5px; line-height: 1.3; opacity: 0.64; }
  .m-showcase { display: grid; grid-template-columns: 65fr 35fr; align-items: center; gap: 18px; padding: 12px 0 8px; }
  .m-showcase__media { display: flex; align-items: center; justify-content: center; overflow: hidden; }
  .m-story { width: 100%; aspect-ratio: 4 / 3; overflow: hidden; transform-origin: center; background: var(--m-tint); }
  .m-showcase__text { display: flex; flex-direction: column; gap: 7px; min-width: 0; }
  .m-kicker, .m-head { font-family: ${MONO}; font-size: 9.5px; letter-spacing: 0.06em; text-transform: uppercase; opacity: 0.6; }
  .m-story-title { margin: 0; font-family: var(--fl-text-h1-family, inherit); font-size: 18px; font-weight: 600; line-height: 1.08; letter-spacing: -0.02em; }
  .m-story-copy { margin: 0; font-size: 11.5px; line-height: 1.48; opacity: 0.76; }
  .m-head { display: flex; align-items: baseline; justify-content: space-between; padding-top: 6px; opacity: 0.68; }
  .m-hint { font-size: 9px; opacity: 0.75; }
  .m-rows { display: flex; flex-direction: column; }
  .m-row { display: grid; grid-template-columns: 62px minmax(0, 1fr) auto; align-items: center; gap: 12px; padding: 9px 6px; border-bottom: 1px solid var(--m-rule); font-size: 12.5px; }
  .m-row:first-child { border-top: 1px solid var(--m-rule); }
  .m-row strong { overflow: hidden; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
  .m-row > span:first-child { font-family: ${MONO}; font-size: 10.5px; font-variant-numeric: tabular-nums; opacity: 0.68; }
  .m-room { font-size: 11px; white-space: nowrap; opacity: 0.62; }
  .m-cards { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
  .m-card { display: flex; flex-direction: column; gap: 7px; min-width: 0; }
  .m-card__media { width: 100%; aspect-ratio: 4 / 3; overflow: hidden; background: var(--m-surface); }
  .m-card__meta { display: flex; flex-direction: column; gap: 1px; }
  .m-card__meta span { font-family: ${MONO}; font-size: 9px; letter-spacing: 0.05em; text-transform: uppercase; opacity: 0.6; }
  .m-card__meta strong { overflow: hidden; font-size: 11.5px; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
  .m-quote { margin: 4px 0; padding: 20px 14px; border-top: 1px solid var(--m-rule); border-bottom: 1px solid var(--m-rule); font-family: var(--fl-text-body-lg-family, inherit); font-size: 16px; line-height: 1.38; letter-spacing: -0.01em; text-wrap: balance; }
  .m-dark { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px; padding: 18px 16px; }
  .m-dark__title { margin: 0; font-family: var(--fl-text-h1-family, inherit); font-size: 16px; font-weight: 600; line-height: 1.15; color: var(--fl-ink-strong); }
  .m-dark__actions { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; }
  .m-dark .m-button { border-color: var(--fl-ink-strong); color: var(--fl-ink-strong); }
  .m-footer { margin-top: 2px; padding: 14px 14px 10px; background: var(--m-ink); color: var(--m-paper); font-size: 10.5px; }
  .m-footer__word { margin-bottom: 10px; font-family: var(--fl-text-h1-family, inherit); font-size: 28px; font-weight: 600; line-height: 0.92; letter-spacing: -0.025em; text-transform: uppercase; }
  .m-footer__meta { display: flex; justify-content: space-between; font-size: 10px; opacity: 0.7; }
  .m-view { position: fixed; inset: 0; z-index: 20; display: flex; align-items: center; justify-content: center; background: var(--m-surface); color: var(--m-ink); font-family: ${MONO}; font-size: 11px; letter-spacing: 0.08em; text-transform: uppercase; }
}`;

/**
 * The camera, unlayered so it wins over every look: parts out of focus at 0.22 (the prototype's spotlight, on wrappers
 * only, so it never meets a role's own opacity), and the viewfinder's four corners. The scroll's progress is a
 * registered number, so the progress demo animates it (motionCamera's sweep) and the fill's scale and its
 * scale-corrected corners both follow it, as on the site.
 */
const CAMERA_CSS = `@property --fl-scroll-progress { syntax: '<number>'; inherits: true; initial-value: 0; }
.m-view[hidden] { display: none; }
[data-part] { cursor: pointer; }
.m-focus { position: absolute; top: 0; left: 0; z-index: 12; width: 0; height: 0; opacity: 0; pointer-events: none; }
.m-focus[data-visible] { opacity: 1; }
.m-focus i { position: absolute; width: 9px; height: 9px; border: 0 solid var(--m-ink); opacity: 0.55; }
.m-focus i:nth-child(1) { top: 0; left: 0; border-top-width: 1.5px; border-left-width: 1.5px; }
.m-focus i:nth-child(2) { top: 0; right: 0; border-top-width: 1.5px; border-right-width: 1.5px; }
.m-focus i:nth-child(3) { bottom: 0; left: 0; border-bottom-width: 1.5px; border-left-width: 1.5px; }
.m-focus i:nth-child(4) { right: 0; bottom: 0; border-right-width: 1.5px; border-bottom-width: 1.5px; }
body[data-focus="nav"] [data-part]:not([data-part="nav"]):not([data-part="actions"]),
body[data-focus="button"] [data-part]:not([data-part="actions"]),
body[data-focus="progress"] [data-part]:not([data-part="progress"]):not([data-part="nav"]),
body[data-focus="title"] [data-part]:not([data-part="hero"]),
body[data-focus="title"] :is(.m-frame-box, .m-copy),
body[data-focus="frame"] [data-part]:not([data-part="hero"]):not([data-part="stats"]):not([data-part="showcase"]),
body[data-focus="frame"][data-reveal="scrub"] [data-part="hero"],
body[data-focus="frame"]:not([data-reveal="scrub"]) [data-part="showcase"],
body[data-focus="frame"] .m-hero__text,
body[data-focus="rows"] [data-part]:not([data-part="rows"]) { opacity: 0.22; }
body[data-focus="progress"] [data-part="nav"] { opacity: 0.55; }
@media (prefers-reduced-motion: no-preference) {
  [data-part], .m-frame-box, .m-copy, .m-hero__text { transition: opacity 320ms cubic-bezier(0.25, 0.46, 0.45, 0.94); }
  .m-focus { transition: top 420ms cubic-bezier(0.22, 1, 0.36, 1), left 420ms cubic-bezier(0.22, 1, 0.36, 1), width 420ms cubic-bezier(0.22, 1, 0.36, 1), height 420ms cubic-bezier(0.22, 1, 0.36, 1), opacity 260ms cubic-bezier(0.25, 0.46, 0.45, 0.94); }
}`;

/** PHP BrandCss::PAGE_TRANSITION: the site's crossfade between pages while the view transition is on Auto and pages crossfade. */
export const PAGE_TRANSITION = `@media (prefers-reduced-motion: no-preference) {
  @view-transition {
    navigation: auto;
  }

  ::view-transition-group(root),
  ::view-transition-old(root),
  ::view-transition-new(root) {
    animation-duration: var(--fl-duration-page);
    animation-timing-function: var(--fl-ease-out);
  }
}`;

/**
 * @pre text is plain text.
 * @post Returns it escaped for HTML text and attribute values.
 */
function escape(text: string): string {
  return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

/**
 * @pre value is what GET api/brand/motion-sample answered (anything, a failure's null included); host is the CP's.
 * @post Returns the mock's texts: the answer's where they are text that is not blank, else the CP's host, the host
 *       for the name, FALLBACK_LINKS' by place for the links, and the name for the headline.
 */
export function sampleTexts(value: unknown, host: string): MotionSample {
  const given = typeof value === 'object' && value !== null ? (value as Record<string, unknown>) : {};
  const text = (v: unknown): string => (typeof v === 'string' ? v.trim() : '');
  const theHost = text(given.host) || host || 'localhost';
  const name = text(given.name) || theHost;
  const links = Array.isArray(given.links) ? given.links.map(text).filter((l) => l !== '') : [];
  return { name, host: theHost, links: FALLBACK_LINKS.map((fallback, i) => links[i] ?? fallback), headline: text(given.headline) || name };
}

/**
 * @pre entrance is the headline entrance in force.
 * @post Returns the headline's inner HTML as the site writes it: split into letters or words (split.ts) for those
 *       entrances, else the escaped text.
 */
export function headlineHtml(text: string, entrance: string): string {
  return entrance === 'chars' || entrance === 'words' ? splitHeadline(escape(text), entrance) : escape(text);
}

/**
 * @pre current indexes links.
 * @post Returns the menu's links, each a .fl-role-nav-link, the current one aria-current="page"; with roll each also
 *       .fx-text-swap holding the two text layers fx.js builds (its text, then a copy hidden from assistive technology).
 */
export function linksHtml(links: ReadonlyArray<string>, current: number, roll: boolean): string {
  return links
    .map((label, i) => {
      return `<a class="m-link fl-role-nav-link${roll ? ' fx-text-swap' : ''}" href="#" data-mock-link${i === current ? ' aria-current="page"' : ''}>${rolled(escape(label), roll)}</a>`;
    })
    .join('');
}

/**
 * @pre none.
 * @post Returns label's markup in a role that rolls: with roll the two text layers fx.js builds (its content, then a
 *       copy hidden from assistive technology), else the content itself.
 */
function rolled(content: string, roll: boolean): string {
  return roll ? `<span data-fl-fx-layer="out">${content}</span><span data-fl-fx-layer="in" aria-hidden="true">${content}</span>` : content;
}

/** The hero button's arrow, an icon as a Button style's would be. */
const ARROW = '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4" fill="none" stroke="currentColor" stroke-width="1.5"/></svg>';

/**
 * @pre linkRoll and buttonRoll say whether the link's and the button's hovers in force roll.
 * @post Returns the hero's actions, as a Button style and a Link style dress them on the site: a .fl-role-button with
 *       its label and arrow, then a .fl-role-link; each also .fx-text-swap holding its layers when its hover rolls.
 */
export function actionsHtml(linkRoll: boolean, buttonRoll: boolean): string {
  return `<a class="m-button fl-role-button${buttonRoll ? ' fx-text-swap' : ''}" href="#" data-mock-button>${rolled(`Start a project${ARROW}`, buttonRoll)}</a><a class="m-cta fl-role-link${linkRoll ? ' fx-text-swap' : ''}" href="#" data-mock-cta>${rolled('See the work', linkRoll)}</a>`;
}

/**
 * @pre linkRoll and buttonRoll say whether the link's and the button's hovers in force roll.
 * @post Returns the dark band's actions so dark-ground hover contrast is exercised on the stage alongside the hero.
 */
export function darkActionsHtml(linkRoll: boolean, buttonRoll: boolean): string {
  return `<a class="m-button fl-role-button${buttonRoll ? ' fx-text-swap' : ''}" href="#" data-mock-dark-button>${rolled(`Dark action${ARROW}`, buttonRoll)}</a><a class="m-cta fl-role-link${linkRoll ? ' fx-text-swap' : ''}" href="#" data-mock-dark-cta>${rolled('Dark link', linkRoll)}</a>`;
}

/**
 * @pre indicator is the scroll indicator in force.
 * @post Returns the indicator's markup as the site's header appends it (§7.1): a fill, or for percent its text; ''
 *       for none and Auto, which write none.
 */
export function indicatorHtml(indicator: string): string {
  if (!['hairline', 'bar', 'rail', 'percent'].includes(indicator)) {
    return '';
  }
  const inner = indicator === 'percent' ? '<span class="fl-sys-progress-text">0%</span>' : '<span class="fl-sys-progress-fill"></span>';
  return `<div class="fl-sys-progress" data-fl-scroll-progress aria-hidden="true">${inner}</div>`;
}

/** The pictures' artwork: the prototype's studio arch, in the mock's colours. */
const ARCH = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 360" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><rect width="640" height="360" style="fill:var(--m-tint)"/><path d="M168 360 V184 A152 152 0 0 1 472 184 V360 Z" style="fill:var(--m-paper);fill-opacity:.24"/><path d="M232 360 V206 A88 88 0 0 1 408 206 V360 Z" style="fill:var(--m-paper);fill-opacity:.46"/><line x1="92" y1="296" x2="548" y2="296" style="stroke:var(--m-paper);stroke-opacity:.5;stroke-width:1.5"/></svg>';

/** The cards' artwork, the prototype's three. */
const CARD_ART: ReadonlyArray<string> = [
  '<rect width="400" height="260" style="fill:var(--m-tint)"/><rect x="38" y="34" width="164" height="192" style="fill:var(--m-paper);fill-opacity:.22"/><circle cx="294" cy="126" r="68" style="fill:var(--m-paper);fill-opacity:.42"/><line x1="38" y1="196" x2="362" y2="72" style="stroke:var(--m-paper);stroke-opacity:.6;stroke-width:1.5"/>',
  '<rect width="400" height="260" style="fill:var(--m-ink)"/><path d="M0 190 Q140 120 260 156 T400 92 L400 260 L0 260 Z" style="fill:var(--m-tint);fill-opacity:.55"/><circle cx="116" cy="84" r="34" style="fill:var(--m-paper);fill-opacity:.28"/><line x1="40" y1="210" x2="360" y2="210" style="stroke:var(--m-paper);stroke-opacity:.4;stroke-width:1"/>',
  '<rect width="400" height="260" style="fill:var(--m-surface)"/><rect x="44" y="42" width="312" height="176" style="fill:none;stroke:var(--m-ink);stroke-opacity:.2;stroke-width:1"/><rect x="86" y="76" width="108" height="108" style="fill:var(--m-tint);fill-opacity:.48"/><circle cx="268" cy="130" r="54" style="fill:var(--m-ink);fill-opacity:.16"/><line x1="194" y1="130" x2="322" y2="130" style="stroke:var(--m-ink);stroke-opacity:.55;stroke-width:1.5"/>',
];

/** The mock's own copy: a neutral studio's, the prototype's sections. */
const COPY = {
  stats: [['14', 'Projects this year'], ['08', 'People in the team'], ['12', 'Years of practice']],
  kicker: 'Approach',
  storyTitle: 'Calm before, precision during.',
  storyText: 'Pages made without visual noise, with a steady rhythm that carries every visit from the first screen to the last.',
  rows: [['2026', 'Studio identity', 'Branding'], ['2025', 'Field notes', 'Editorial'], ['2024', 'Open house', 'Spaces']],
  cards: [['Identity', 'Visual system'], ['Editorial', 'Long reads'], ['Digital', 'Launch site']],
  quote: '“A good page is known by the calm it leaves once you have read it.”',
} as const;

/**
 * @pre texts are sampleTexts(); entrance and indicator are the choices in force, roll and buttonRoll whether the
 *       links' and the buttons' hovers roll.
 * @post Returns the mock's body: the indicator, the page (sticky nav with data-fl-nav, the headline, the hero
 *       picture, the hero's button and link, the ratio bar, three figures, the showcase, three rows, three cards, the quote, the footer) with the
 *       role classes and hooks the site's would carry (the first block's headline and picture without data-fl-motion),
 *       the viewfinder inside it, and the hidden «<site> · New view» of the view transition's demo.
 */
export function mockBody(texts: MotionSample, entrance: string, roll: boolean, indicator: string, buttonRoll: boolean): string {
  const name = escape(texts.name);
  return `<div data-part="progress" data-mock-indicator>${indicatorHtml(indicator)}</div>
<main class="m-stage" data-mock-stage>
<div class="m-focus" aria-hidden="true" data-mock-focus><i></i><i></i><i></i><i></i></div>
<header class="m-nav" data-part="nav" data-fl-nav><a class="m-mark" href="#" data-mock-home>${name}</a><nav class="m-links" aria-label="Main" data-mock-links>${linksHtml(texts.links, 0, roll)}</nav></header>
<section class="m-hero" data-part="hero"><div class="m-hero__text"><h1 class="m-title fl-role-headline" data-mock-headline>${headlineHtml(texts.headline, entrance)}</h1><div class="m-copy"><span class="m-line" style="width:92%"></span><span class="m-line" style="width:62%"></span></div></div><div class="m-frame-box"><div class="m-frame fl-role-media" data-mock-frame>${ARCH}</div></div></section>
<div class="m-actions" data-part="actions" data-mock-actions>${actionsHtml(roll, buttonRoll)}</div>
<div class="m-meter" data-part="meter" aria-hidden="true"><div class="m-meter__bar"><span></span></div><span class="m-mono">Image 65% · Text 35%</span></div>
<div class="m-stats" data-part="stats">${COPY.stats.map(([n, l]) => `<div class="m-stat fl-role-block" data-fl-motion><strong>${n}</strong><span>${l}</span></div>`).join('')}</div>
<section class="m-showcase" data-part="showcase"><div class="m-showcase__media"><div class="m-story fl-role-media" data-fl-motion data-mock-story>${ARCH}</div></div><div class="m-showcase__text fl-role-block" data-fl-motion><span class="m-kicker">${COPY.kicker}</span><h2 class="m-story-title">${COPY.storyTitle}</h2><p class="m-story-copy">${COPY.storyText}</p></div></section>
<div class="m-head" data-part="rows"><span>Index</span><span class="m-hint">Hover</span></div>
<div class="m-rows" data-part="rows" data-mock-rows>${COPY.rows.map(([a, b, c]) => `<div class="m-row fl-role-item"><span>${a}</span><strong>${b}</strong><span class="m-room">${c}</span></div>`).join('')}</div>
<div class="m-head" data-part="cards"><span>Selection</span><span class="m-hint">03 pieces</span></div>
<div class="m-cards" data-part="cards">${COPY.cards.map(([k, t], i) => `<article class="m-card fl-role-item"><div class="m-card__media"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260" preserveAspectRatio="xMidYMid slice" aria-hidden="true">${CARD_ART[i] ?? ''}</svg></div><div class="m-card__meta"><span>${k}</span><strong>${t}</strong></div></article>`).join('')}</div>
<div data-part="quote"><blockquote class="m-quote fl-role-block" data-fl-motion>${COPY.quote}</blockquote></div>
<section class="m-dark fl-ground-dark" data-part="dark" data-mock-dark><h2 class="m-dark__title">Dark band</h2><div class="m-dark__actions" data-mock-dark-actions>${darkActionsHtml(roll, buttonRoll)}</div></section>
<footer class="m-footer" data-part="footer"><div class="m-footer__word" data-mock-footer>${name}</div><div class="m-footer__meta"><span>Links</span><span>Contact</span><span>Newsletter</span></div></footer>
</main>
<div class="m-view" data-mock-view hidden>${name} · New view</div>`;
}

/**
 * @pre none.
 * @post Returns the iframe's document: the mock's base look and camera, the empty style elements the stage fills (its
 *       palette, the motion system's CSS, the page transition), and an empty body; its root carries
 *       data-fl-motion-ready, as a page whose runtime runs.
 */
export function mockDocument(): string {
  return `<!DOCTYPE html><html lang="en" data-fl-motion-ready><head><meta charset="utf-8"><style id="fl-mock-base">${BASE_CSS}\n${CAMERA_CSS}</style><style id="fl-mock-palette"></style><style id="fl-mock-system"></style><style id="fl-mock-page"></style></head><body></body></html>`;
}

/**
 * @pre none.
 * @post Returns the mock's palette: --m-ink, --m-paper, --m-surface, --m-tint and --m-rule, each the colour the motion
 *       system draws with (motionColours()), so the page shows the five picks.
 */
export function paletteCss(model: BrandModel): string {
  return `:root {\n${motionColours(model).map(([variable, value]) => `  ${variable.replace('--fl-sys-', '--m-')}: ${value};`).join('\n')}\n}`;
}

/**
 * @pre css is motionSystemCss()'s.
 * @post Returns it with every :hover also matching DEMO_HOVER, so a demo hovers a link or a row by the same rules the
 *       pointer does, and the rules kept for a device that hovers played on any, so the stage demos them on a tablet
 *       too; the side rail's width queries read as at a desktop's width, since the stage shows the desktop site in a
 *       frame narrower than 48rem; nothing else changes.
 */
export function demoCss(css: string): string {
  return css
    .replace(/:hover\b/g, `:is(:hover, [${DEMO_HOVER}])`)
    .replaceAll('@media (hover: hover)', '@media all')
    .replaceAll('@media (width < 48rem)', '@media not all')
    .replaceAll('@media (width >= 48rem)', '@media all');
}

/**
 * @pre none.
 * @post Returns the system CSS the mock plays: demoCss() of the draft's motionSystemCss().
 */
export function systemCss(model: BrandModel): string {
  return demoCss(motionSystemCss(model));
}

/**
 * @pre none.
 * @post Returns PAGE_TRANSITION while the view transition is on Auto and the page transition on, as the site's Brand CSS
 *       writes it then; else ''.
 */
export function pageCss(model: BrandModel): string {
  return motionChoices(model).viewTransition === AUTO && viewTransitionInForce(model) === 'fade' ? PAGE_TRANSITION : '';
}
