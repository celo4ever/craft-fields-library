// Markup builders that follow resources/runtime/HOOKS.md literally, so the tests also pin the contract
// wave-3 templates emit; and event helpers that replay the sequences real browsers dispatch.

const CHEVRON = '<svg class="chevron" data-fl-chevron aria-hidden="true" viewBox="0 0 10 6" fill="none"><path d="m1 1 4 4 4-4" stroke="currentColor"/></svg>';

/**
 * @typedef {object} DropdownSpec
 * @property {string} [id]
 * @property {'hover' | 'click'} [mode]
 * @property {boolean} [rootHasLink]
 * @property {boolean} [open]
 * @property {boolean} [pinned]
 */

/**
 * @pre none.
 * @post Returns one desktop dropdown as HOOKS.md §nav.2 specifies: its list item, the trigger (or a header link beside
 *       a chevron-only toggle) and the panel, open (data-fl-open) or not; their looks are their presets' classes.
 * @param {DropdownSpec} [spec]
 * @returns {string}
 */
export function dropdownHtml(spec = {}) {
  const { id = 'dd', mode = 'hover', rootHasLink = false, open = false, pinned = false } = spec;
  const toggleAttrs = `data-fl-dropdown-toggle aria-haspopup="true" aria-expanded="${open ? 'true' : 'false'}"`;
  const trigger = rootHasLink
    ? `<div class="dd-header"><a href="/services" class="dd-link">Services</a>`
      + `<button type="button" class="dd-toggle" ${toggleAttrs} aria-label="Toggle submenu">${CHEVRON}</button></div>`
    : `<button type="button" class="dd-trigger" ${toggleAttrs}>Services${CHEVRON}</button>`;
  return `<li class="dd-item" id="${id}" data-fl-dropdown="${mode}"${pinned ? ' data-fl-pinned' : ''}>${trigger}`
    + `<div class="dd-panel" data-fl-dropdown-panel${open ? ' data-fl-open' : ''}>`
    + `<a href="/web" class="panel-link">Web</a><a href="/dev" class="panel-link">Dev</a></div></li>`;
}

/**
 * @typedef {object} NavSpec
 * @property {string} [blockId]
 * @property {DropdownSpec[]} [dropdowns]
 * @property {boolean} [menuOpen]
 * @property {boolean} [bareToggles]
 */

/**
 * @pre none.
 * @post Returns a nav as HOOKS.md §nav specifies: links with the given dropdowns, the hamburger and the mobile
 *       menu holding one link and two mobile dropdown sub-lists (items 2 and 3), the menu open (data-fl-open) or not.
 *       With bareToggles the hamburger and the sub-list toggles carry only their data-fl-toggle hook, as a site's own
 *       template may render them.
 * @param {NavSpec} [spec]
 * @returns {string}
 */
export function navHtml(spec = {}) {
  const { blockId = '7', dropdowns = [{}], menuOpen = false, bareToggles = false } = spec;
  const menuId = `fl-nav-${blockId}-menu`;
  const sub = (/** @type {number} */ n) => `fl-nav-${blockId}-sub-${n}`;
  const aria = (/** @type {string} */ target, /** @type {boolean} */ open) =>
    bareToggles ? '' : ` type="button" aria-controls="${target}" aria-expanded="${open ? 'true' : 'false'}"`;
  return `<nav class="nav" data-fl-nav>`
    + `<div class="links"><ul class="link-list"><li><a href="/" class="link">Home</a></li>`
    + dropdowns.map((d) => dropdownHtml(d)).join('')
    + `</ul></div>`
    + `<div class="mobile-bar">`
    + `<button class="menu-button" data-fl-toggle="${menuId}"${aria(menuId, menuOpen)}${bareToggles ? '' : ' aria-label="Menu"'}>`
    + `<span class="bar" data-fl-bar="1"></span><span class="bar" data-fl-bar="2"></span><span class="bar" data-fl-bar="3"></span>`
    + `</button></div>`
    + `<div id="${menuId}" class="menu"${menuOpen ? ' data-fl-open' : ''}>`
    + `<a href="/" class="mobile-link">Home</a>`
    + `<button class="mobile-dropdown" data-fl-toggle="${sub(2)}"${aria(sub(2), false)}>Services${CHEVRON}</button>`
    + `<div id="${sub(2)}" class="sub-list"><a href="/web">Web</a></div>`
    + `<button class="mobile-dropdown" data-fl-toggle="${sub(3)}"${aria(sub(3), false)}>Work${CHEVRON}</button>`
    + `<div id="${sub(3)}" class="sub-list"><a href="/case">Case</a></div>`
    + `</div></nav>`;
}

/**
 * @pre count >= 1.
 * @post Returns a FAQs module as HOOKS.md §faqs specifies, its ids scoped by blockId; variant
 *       'two-columns' splits the items over two columns of ceil(count/2), numbering continuously.
 * @param {string} blockId
 * @param {number} [count]
 * @param {'columns' | 'two-columns'} [variant]
 * @returns {string}
 */
export function faqsHtml(blockId, count = 3, variant = 'columns') {
  const item = (/** @type {number} */ n) => `<div class="faq-item"><h3 id="fl-faqs-${blockId}-heading-${n}">`
    + `<button type="button" aria-expanded="false" aria-controls="fl-faqs-${blockId}-panel-${n}" class="question" data-fl-faq-toggle>`
    + `<span class="question-text">Question ${n}</span>`
    + `<svg viewBox="0 0 512 512" aria-hidden="true" class="icon"><path d="M0 0"/><path class="icon-bar" d="M1 1"/></svg>`
    + `</button></h3>`
    + `<div id="fl-faqs-${blockId}-panel-${n}" role="region" aria-labelledby="fl-faqs-${blockId}-heading-${n}" aria-hidden="true" class="panel">`
    + `<div class="clip"><div class="inner"><div class="answer">Answer ${n}</div></div></div></div></div>`;
  const numbers = Array.from({ length: count }, (_, i) => i + 1);
  if (variant === 'columns') {
    return `<div class="faqs" data-block="${blockId}"><div class="list">${numbers.map(item).join('')}</div></div>`;
  }
  const half = Math.ceil(count / 2);
  const cols = [numbers.slice(0, half), numbers.slice(half)];
  return `<div class="faqs" data-block="${blockId}"><div class="grid">`
    + cols.map((col) => `<div class="col">${col.map(item).join('')}</div>`).join('')
    + `</div></div>`;
}

/**
 * A 1920 × 1080 clip and its renditions, as the video fragment lists them (media\VideoSources): the clip in H.264, and
 * beside it AV1 at 960 and 1920 px and H.264 at 960.
 * @type {{ src: string, type: string, width: number, height: number, bitrate: number, framerate: number }[]}
 */
export const VIDEO_SOURCES = [
  { src: '/uploads/clip.mp4', type: 'video/mp4; codecs="avc1.640028"', width: 1920, height: 1080, bitrate: 4000000, framerate: 30 },
  { src: '/uploads/clip.av1-960.mp4', type: 'video/mp4; codecs="av01.0.05M.08"', width: 960, height: 540, bitrate: 600000, framerate: 30 },
  { src: '/uploads/clip.av1-1920.mp4', type: 'video/mp4; codecs="av01.0.08M.08"', width: 1920, height: 1080, bitrate: 1800000, framerate: 30 },
  { src: '/uploads/clip.h264-960.mp4', type: 'video/mp4; codecs="avc1.64001F"', width: 960, height: 540, bitrate: 1200000, framerate: 30 },
];

/**
 * @pre none.
 * @post Returns a video slot as HOOKS.md §video specifies, its video id scoped by blockId: a player with its play
 *       control (unless control is false), a loop with its hidden pause control, or a YouTube embed, its poster and
 *       its own hidden play control (unless control is 'design': the design's, beside the box). A layer player or
 *       embed is its slot's layer, under the design's overlay that holds the control, beside a caption outside the
 *       slot. An embed holds its provider's player in a template, its look its node's, unless frame is false. A loop
 *       holds its source as data; with poster 'candidates' its poster's candidates (480, 1024 and 1920 px wide, 16:9)
 *       and with 'page' also the poster an eagerly loaded block gives it in the page. A player has its poster in the
 *       page, or with poster 'candidates' only the candidates, as one a block loads lazily. With sources, a player or a
 *       loop is /uploads/clip.mp4 and lists them as its data-fl-video-sources (VIDEO_SOURCES: the clip and its
 *       renditions).
 * @param {string} blockId
 * @param {'player' | 'loop' | 'embed'} mode
 * @param {{ control?: boolean | 'design', layer?: boolean, frame?: boolean, poster?: 'candidates' | 'page', sources?: boolean }} [spec]
 * @returns {string}
 */
export function videoHtml(blockId, mode, spec = {}) {
  const sources = spec.sources ? ` data-fl-video-sources='${JSON.stringify(VIDEO_SOURCES)}'` : '';
  const id = `fl-teaser-${blockId}-video`;
  if (mode === 'embed') {
    const own = spec.control === 'design' ? ''
      : `<button type="button" class="absolute inset-0 z-10 m-auto" data-fl-video-play aria-controls="${id}" aria-label="Play video" hidden><svg aria-hidden="true"></svg></button>`;
    const design = spec.control === 'design'
      ? `<button type="button" class="play" data-fl-video-play aria-controls="${id}" aria-label="Play video"><span class="icon"></span></button>` : '';
    const box = `<div id="${id}" data-fl-video="embed" data-fl-video-src="https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ?autoplay=1&amp;rel=0&amp;playsinline=1" data-fl-video-title="Product demo"`
      + `${spec.layer ? ' data-fl-video-layer class="absolute inset-0"' : ' class="relative"'}><img src="/uploads/poster.png" alt="" class="block h-full w-full object-cover">${own}`
      + `${spec.frame === false ? '' : '<template data-fl-video-frame><iframe class="absolute inset-0 size-full"></iframe></template>'}</div>`;
    return spec.layer
      ? `<div class="teaser"><div class="slot relative isolate">${box}<div class="overlay"><span class="ring"></span>${design}</div></div><p class="caption">A caption</p></div>`
      : `<div class="slot relative">${box}${design}</div>`;
  }
  const candidates = spec.poster === undefined ? ''
    : ' data-fl-video-poster="/uploads/poster@480.webp 480w, /uploads/poster@1024.webp 1024w, /uploads/poster@1920.webp 1920w" data-fl-video-ratio="1.7778"';
  if (mode === 'player') {
    const control = spec.control === false ? ''
      : `<button type="button" class="play" data-fl-video-play aria-controls="${id}" aria-label="Play video"><span class="icon"></span></button>`;
    const video = `<video id="${id}" data-fl-video="player"${spec.layer ? ' data-fl-video-layer' : ''}${sources} src="${spec.sources ? '/uploads/clip.mp4' : '/uploads/demo.webm'}"${spec.poster === 'candidates' ? candidates : ' poster="/uploads/poster.png"'} controls preload="none" playsinline>`
      + `<track kind="captions" src="/uploads/demo.vtt" label="Captions" default></video>`;
    return spec.layer
      ? `<div class="teaser"><div class="slot relative isolate">${video}<div class="overlay"><span class="ring"></span>${control}</div></div><p class="caption">A caption</p></div>`
      : `<div class="slot relative">${video}${control}</div>`;
  }
  const poster = spec.poster === 'page' ? ' poster="/uploads/poster@1024.webp"' : '';
  return `<div class="slot relative"><video id="${id}" data-fl-video="loop" data-fl-video-src="${spec.sources ? '/uploads/clip.mp4' : '/uploads/loop.webm'}"${sources}${poster}${candidates} muted loop playsinline preload="none" tabindex="-1"></video>`
    + `<button type="button" class="group absolute bottom-3 right-3 z-10 inline-flex items-center justify-center" data-fl-video-pause aria-controls="${id}" aria-pressed="false" aria-label="Pause video" hidden>`
    + `<svg class="size-4 fill-current group-aria-pressed:hidden" aria-hidden="true"></svg><svg class="hidden size-4 fill-current group-aria-pressed:block" aria-hidden="true"></svg></button></div>`;
}

/**
 * @typedef {object} TabsSpec
 * @property {'steps' | 'items' | 'accordion'} [shape] 'steps': a tab list of buttons and one panel per key
 *           (Ilumnia Steps); 'items': items that are their own trigger and panel (Ilumnia Benefits);
 *           'accordion': the steps' tab list, then one item per key holding a header button over its panel
 *           (the library's Tabs).
 * @property {string} [id] The root's id; none when omitted.
 * @property {string[]} [keys]
 * @property {string} [active] The key rendered active: data-active on its trigger (and panel), `hidden` on
 *           the other panels. Nothing is rendered active when omitted.
 * @property {string} [defaultKey] The data-fl-tabs-default value.
 * @property {string} [activate] The data-fl-tabs-activate value.
 */

/**
 * @pre keys are unique.
 * @post Returns one tab group as HOOKS.md §9 specifies: 'steps' renders the tab list of `<button>` triggers
 *       followed by the panels, 'items' a row of items holding a heading and a text, 'accordion' the tab list
 *       followed by one item per key: a heading holding its header button, then its panel.
 * @param {TabsSpec} [spec]
 * @returns {string}
 */
export function tabsHtml(spec = {}) {
  const { shape = 'steps', id, active, defaultKey, activate } = spec;
  const keys = spec.keys ?? (shape === 'items' ? ['modular', 'easy', 'grow'] : ['discover', 'design', 'develop']);
  const on = (/** @type {string} */ key) => (key === active ? ' data-active' : '');
  const attrs = (id !== undefined ? ` id="${id}"` : '')
    + ' data-fl-tabs'
    + (defaultKey !== undefined ? ` data-fl-tabs-default="${defaultKey}"` : '')
    + (activate !== undefined ? ` data-fl-tabs-activate="${activate}"` : '');
  if (shape === 'items') {
    return `<div class="flex gap-4 benefits"${attrs}>`
      + keys.map((key) => `<div class="item" data-fl-tab="${key}"${on(key)}><h3 class="item-title">${key}</h3><p class="item-text">About ${key}</p></div>`).join('')
      + `</div>`;
  }
  const hidden = (/** @type {string} */ key) => (active !== undefined && key !== active ? ' hidden' : '');
  if (shape === 'accordion') {
    return `<section class="steps"${attrs}>`
      + `<div class="flex steps-list">`
      + keys.map((key) => `<button type="button" class="step" data-fl-tab="${key}"${on(key)}>${key}</button>`).join('')
      + `</div><div class="items">`
      + keys.map((key) => `<div class="item"><h3><button type="button" class="header" data-fl-tab-header="${key}"${on(key)}>${key}</button></h3>`
        + `<div class="panel" data-fl-tab-panel="${key}"${on(key)}${hidden(key)}><p>${key} panel</p></div></div>`).join('')
      + `</div></section>`;
  }
  return `<section class="steps"${attrs}>`
    + `<div class="flex overflow-x-auto steps-list">`
    + keys.map((key) => `<button type="button" class="step" data-fl-tab="${key}"${on(key)}>${key}</button>`).join('')
    + `</div>`
    + keys.map((key) => `<div class="flex panel" data-fl-tab-panel="${key}"${on(key)}${hidden(key)}><p>${key} panel</p></div>`).join('')
    + `</section>`;
}

/**
 * @typedef {object} PricingSpec
 * @property {'monthly' | 'yearly'} [pressed] The period the markup presses (default 'monthly').
 * @property {boolean} [yearlyFirst] Whether the second plan lists its yearly row first.
 */

/**
 * @pre none.
 * @post Returns one pricing block as HOOKS.md §13 specifies: the switch hidden, its monthly and yearly buttons, and three
 *       plans, the first two with a monthly and a yearly price row, the third with one row and no hook.
 * @param {PricingSpec} [spec]
 * @returns {string}
 */
export function pricingHtml(spec = {}) {
  const { pressed = 'monthly', yearlyFirst = false } = spec;
  const button = (/** @type {string} */ period) => `<button type="button" class="period" data-fl-pricing-period="${period}" aria-pressed="${period === pressed}"${period === pressed ? ' data-active' : ''}>${period}</button>`;
  const row = (/** @type {string} */ period, /** @type {string} */ price) => `<div class="flex price" data-fl-pricing-price="${period}"${period === pressed ? '' : ' hidden'}><span>${price}</span></div>`;
  const plan = (/** @type {string} */ name, /** @type {string[]} */ rows) => `<div class="plan" id="${name}"><h3>${name}</h3>${rows.join('')}</div>`;
  return `<div data-fl-pricing>`
    + `<div role="group" aria-label="Billing period" data-fl-pricing-switch hidden>${button('monthly')}${button('yearly')}</div>`
    + `<div class="plans">`
    + plan('solo', [row('monthly', '$9'), row('yearly', '$90')])
    + plan('team', yearlyFirst ? [row('yearly', '$290'), row('monthly', '$29')] : [row('monthly', '$29'), row('yearly', '$290')])
    + plan('agency', ['<div class="price"><span>Custom</span></div>'])
    + `</div></div>`;
}

/**
 * @pre none.
 * @post Returns a marquee as HOOKS.md §14 renders it: a root holding its pause control (hidden until the runtime, not
 *       pressed) and two moving tracks; without control, the control is left out, as a preset hiding it everywhere asks;
 *       with link, the first track holds a link, as a site's item block may wrap a logo in one.
 * @param {{ control?: boolean, link?: boolean }} [spec]
 * @returns {string}
 */
export function marqueeHtml(spec = {}) {
  const { control = true, link = false } = spec;
  const button = '<button type="button" data-fl-marquee-control aria-pressed="false" aria-label="Pause animation" hidden><svg aria-hidden="true"></svg></button>';
  return `<div data-fl-marquee><div class="relative">${control ? button : ''}<div class="track" data-fl-marquee-track>${link ? '<a class="logo" href="#clients">Client</a>' : ''}</div></div>`
    + '<div class="relative"><div class="track" data-fl-marquee-track></div></div></div>';
}

/**
 * @pre none.
 * @post Returns an image slot's animation as HOOKS.md §20 specifies: its box, its capsule written as a declarative
 *       shadow root (which innerHTML leaves a template, as a page inserted without the HTML parser does) and, unless
 *       control is false, its hidden pause control; with trigger, the capsule plays on that hover (its
 *       data-fl-animation-trigger), and with item, the slot sits in an item with a link, the item's hook on it.
 * @param {{ control?: boolean, trigger?: string | null, item?: boolean }} [spec]
 * @returns {string}
 */
export function animationHtml(spec = {}) {
  const { control = true, trigger = null, item = false } = spec;
  const button = '<button type="button" data-fl-animation-control aria-pressed="false" aria-label="Pause animation" hidden><svg aria-hidden="true"></svg><svg aria-hidden="true"></svg></button>';
  const slot = `<div class="relative"><div data-fl-animation${trigger === null ? '' : ` data-fl-animation-trigger="${trigger}"`} aria-hidden="true"><template shadowrootmode="open"><style>.dot { color: red; }</style><div class="dot"></div></template></div>${control ? button : ''}</div>`;
  return item ? `<article data-fl-animation-item>${slot}<a href="#more">More</a></article><a href="#out">Outside</a>` : slot;
}

/**
 * @typedef {object} PopupSpec
 * @property {string} [id]
 * @property {string} [opens]
 * @property {string} [delay]
 * @property {string} [depth]
 * @property {string} [shows]
 * @property {string} [days]
 * @property {boolean} [pinned]
 */

/**
 * @pre none.
 * @post Returns one popup as HOOKS.md §18 specifies: a dialog with its id, name and option hooks, its panel holding its
 *       Close button and some content; pinned, it is open and marked as the editor's preview renders it.
 * @param {PopupSpec} [spec]
 * @returns {string}
 */
export function popupHtml(spec = {}) {
  const { id = 'news', opens = 'link', delay = '5', depth = '50', shows = 'always', days = '7', pinned = false } = spec;
  const preview = pinned ? ' open data-fl-open data-fl-pinned="popup"' : '';
  return `<dialog id="${id}" aria-label="News" data-fl-popup data-fl-popup-opens="${opens}" data-fl-popup-delay="${delay}" data-fl-popup-depth="${depth}" data-fl-popup-shows="${shows}" data-fl-popup-days="${days}"${preview}>`
    + `<div class="panel"${pinned ? ' data-fl-open' : ''}><button type="button" class="close" data-fl-popup-close aria-label="Close"><svg aria-hidden="true"></svg></button>`
    + '<p class="inside">Inside</p></div></dialog>';
}

/**
 * @pre none.
 * @post Appends html to document.body inside a fresh div and returns that div.
 * @param {string} html
 * @returns {HTMLElement}
 */
export function mount(html) {
  const host = document.createElement('div');
  host.innerHTML = html;
  document.body.appendChild(host);
  return host;
}

/**
 * @pre selector matches an element under root.
 * @post Returns the first match, failing the test when there is none.
 * @param {string} selector
 * @param {ParentNode} [root]
 * @returns {HTMLElement}
 */
export function $(selector, root = document) {
  const el = root.querySelector(selector);
  if (el === null) {
    throw new Error(`No element matches ${selector}.`);
  }
  return /** @type {HTMLElement} */ (el);
}

/**
 * @pre none.
 * @post Returns every match of selector under root.
 * @param {string} selector
 * @param {ParentNode} [root]
 * @returns {HTMLElement[]}
 */
export function $$(selector, root = document) {
  return /** @type {HTMLElement[]} */ (Array.from(root.querySelectorAll(selector)));
}

/**
 * @pre none.
 * @post Dispatches a bubbling pointer event of type on el.
 * @param {Element} el
 * @param {string} type
 * @param {{ pointerType?: string, relatedTarget?: EventTarget | null }} [init]
 * @returns {void}
 */
export function pointer(el, type, init = {}) {
  el.dispatchEvent(new PointerEvent(type, {
    bubbles: true,
    cancelable: true,
    pointerType: init.pointerType ?? 'mouse',
    relatedTarget: init.relatedTarget ?? null,
  }));
}

/**
 * @pre from and to are elements of the document, or null for outside the window.
 * @post Dispatches what a mouse moving from `from` to `to` produces: pointerout on from, pointerover on to.
 * @param {Element | null} from
 * @param {Element | null} to
 * @param {string} [pointerType]
 * @returns {void}
 */
export function movePointer(from, to, pointerType = 'mouse') {
  if (from !== null) {
    pointer(from, 'pointerout', { pointerType, relatedTarget: to });
  }
  if (to !== null) {
    pointer(to, 'pointerover', { pointerType, relatedTarget: from });
  }
}

/**
 * @pre el is in the document.
 * @post Replays a desktop mouse click: pointerdown, focus (as mousedown focuses buttons), pointerup, click
 *       with detail 1. Returns the click event.
 * @param {HTMLElement} el
 * @returns {MouseEvent}
 */
export function mouseClick(el) {
  pointer(el, 'pointerdown');
  el.focus();
  pointer(el, 'pointerup');
  const click = new PointerEvent('click', { bubbles: true, cancelable: true, detail: 1, pointerType: 'mouse' });
  el.dispatchEvent(click);
  return click;
}

/**
 * @pre el is in the document.
 * @post Replays a touch tap: pointerover/pointerdown/pointerup/pointerout (touch), then the compatibility
 *       focus when focuses (Android) and a click with detail 1 and pointerType touch.
 * @param {HTMLElement} el
 * @param {boolean} [focuses]
 * @returns {void}
 */
export function touchTap(el, focuses = true) {
  pointer(el, 'pointerover', { pointerType: 'touch' });
  pointer(el, 'pointerdown', { pointerType: 'touch' });
  pointer(el, 'pointerup', { pointerType: 'touch' });
  pointer(el, 'pointerout', { pointerType: 'touch' });
  if (focuses) {
    el.focus();
  }
  el.dispatchEvent(new PointerEvent('click', { bubbles: true, cancelable: true, detail: 1, pointerType: 'touch' }));
}

/**
 * @pre el is in the document.
 * @post Replays keyboard activation (Enter/Space on a button): a click with detail 0.
 * @param {HTMLElement} el
 * @returns {void}
 */
export function keyActivate(el) {
  el.dispatchEvent(new PointerEvent('click', { bubbles: true, cancelable: true, detail: 0 }));
}

/**
 * @pre none.
 * @post Dispatches keydown key on the focused element (or body), bubbling to the document.
 * @param {string} key
 * @returns {void}
 */
export function press(key) {
  const target = document.activeElement ?? document.body;
  target.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true }));
}

/**
 * @pre none.
 * @post Empties the body, blurs the focused element and cancels any pending pointer gesture, so state from a
 *       previous test cannot leak into the next.
 * @returns {void}
 */
export function reset() {
  const active = /** @type {HTMLElement | null} */ (document.activeElement);
  if (active !== null && active !== document.body) {
    active.blur();
  }
  document.body.innerHTML = '';
  document.dispatchEvent(new PointerEvent('pointercancel', { bubbles: true }));
}
