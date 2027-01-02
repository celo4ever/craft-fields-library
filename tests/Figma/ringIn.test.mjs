// @vitest-environment happy-dom
// What Verify's focus walk reads of the focused element (resources/figma/fidelity.js): its node's key, its ring, the
// rounded box it fills and the Brand's ring from the page's templates (ringIn), and what cuts its ring (cutIn). happy-dom lays
// nothing out, so each element's box is the one its data-box gives, and the screen is 800 px wide; nor does it expand
// the overflow shorthand, so a box sets each axis.
import { afterEach, beforeEach } from 'vitest';
import { backdropIn, cutIn, ringIn } from '../../resources/figma/fidelity.js';

const layout = HTMLElement.prototype.getBoundingClientRect;
beforeEach(() => {
  HTMLElement.prototype.getBoundingClientRect = function box() {
    const [x, y, w, h] = (this.dataset.box ?? '0 0 0 0').split(' ').map(Number);
    return { x, y, left: x, top: y, width: w, height: h, right: x + w, bottom: y + h };
  };
  Object.defineProperty(document.documentElement, 'clientWidth', { value: 800, configurable: true });
});
afterEach(() => {
  HTMLElement.prototype.getBoundingClientRect = layout;
});

// Pre:  html is a render's markup; focus selects the element to focus
// Post: returns ringIn() of it, the page holding the Brand's and the media ring's templates and their rules
const focused = (html, focus) => {
  document.head.innerHTML = '<style>.ring-solid{outline-style:solid}.ring-2{outline-width:2px}.ring-out{outline-offset:2px}.ring-in{outline-offset:-2px}.ring-ink{outline-color:rgb(12, 95, 214)}.ring-black{outline-color:rgb(0, 0, 0)}.band-out{box-shadow:0px 0px 0px 2px #ffffff}.band-in{box-shadow:inset 0px 0px 0px 4px #ffffff}</style>';
  document.body.innerHTML = `${html}<template data-fl-focus-ring="outside" class="ring-solid ring-2 ring-out ring-ink"></template><template data-fl-focus-ring="inside" class="ring-solid ring-2 ring-in ring-ink"></template>`
    + '<template data-fl-focus-ring="media" class="ring-solid ring-2 ring-out ring-black band-out"></template><template data-fl-focus-ring="media-inside" class="ring-solid ring-2 ring-in ring-black band-in"></template>';
  document.querySelector(focus).focus();
  return ringIn({ root: '#fl-verify' });
};
const ring = 'outline-style:solid;outline-width:2px;outline-offset:2px;outline-color:rgb(12, 95, 214)';

describe('the focused element\'s ring (ringIn)', () => {
  it('reads it under its node\'s key, an item\'s second element as #2, with the Brand\'s ring on both sides', () => {
    const read = focused(`<div id="fl-verify" data-box="0 0 800 400"><a href="#" data-fl-node="more" data-box="10 10 80 20"></a><a href="#" data-fl-node="more" data-box="10 40 80 20" style="${ring}"></a></div>`, '[data-box="10 40 80 20"]');

    expect(read).toMatchObject({ key: 'more#2', seen: false, around: null, ring: { style: 'solid', width: '2px', offset: '2px', w: 80, h: 20 } });
    expect(read.want).toMatchObject({ outside: { style: 'solid', width: '2px', offset: '2px', color: 'rgb(12, 95, 214)' }, inside: { style: 'solid', width: '2px', offset: '-2px', color: 'rgb(12, 95, 214)' } });
  });

  it('reads the band a control over media draws beside its outline, and the media ring on both sides', () => {
    const read = focused(`<div id="fl-verify" data-box="0 0 800 400"><button data-fl-node="pause" data-box="10 10 40 40" class="ring-solid ring-2 ring-out ring-black band-out">Pause</button></div>`, 'button');

    expect(read.ring).toMatchObject({ style: 'solid', color: 'rgb(0, 0, 0)' });
    expect(read.ring.shadow).toContain('2px');
    expect(read.want.media.outside).toMatchObject({ style: 'solid', width: '2px', offset: '2px', color: 'rgb(0, 0, 0)' });
    expect(read.want.media.inside).toMatchObject({ offset: '-2px', color: 'rgb(0, 0, 0)' });
    expect(read.want.media.inside.shadow).toContain('inset');
  });

  it('probes the focus ring inside the focused element\'s ground ancestor when present', () => {
    document.head.innerHTML = '<style>.ring-solid{outline-style:solid}.ring-2{outline-width:2px}.ring-out{outline-offset:2px}.ring-in{outline-offset:-2px}.ring-ink{outline-color:rgb(12, 95, 214)}[data-fl-ground="dark"] .ring-ink,.fl-ground-dark .ring-ink{outline-color:rgb(255, 255, 255)}</style>';
    document.body.innerHTML = '<div id="fl-verify" data-box="0 0 800 400"><div data-fl-ground="dark" class="fl-ground-dark"><button data-fl-node="cta" data-box="10 10 80 30">Go</button></div></div>'
      + '<template data-fl-focus-ring="outside" class="ring-solid ring-2 ring-out ring-ink"></template>'
      + '<template data-fl-focus-ring="inside" class="ring-solid ring-2 ring-in ring-ink"></template>';
    document.querySelector('button').focus();
    const read = ringIn({ root: '#fl-verify' });

    expect(read.want.outside.color).toBe('rgb(255, 255, 255)');
    expect(read.want.inside.color).toBe('rgb(255, 255, 255)');
  });

  it('says when the element had the focus before, and reads nothing outside the render', () => {
    document.body.innerHTML = '';
    expect(focused('<div id="fl-verify"></div><button data-fl-node="x">x</button>', 'button')).toBeNull();
    focused('<div id="fl-verify"><button data-fl-node="go">Go</button></div>', 'button');
    expect(ringIn({ root: '#fl-verify' }).seen).toBe(true);
  });

  it('finds the rounded box the element fills through a wrapper of its box, and none past a box of another size', () => {
    const player = (inner) => `<div id="fl-verify" data-box="0 0 800 400"><div data-fl-node="player" data-box="20 20 400 200" style="border-radius:16px">${inner}</div></div>`;

    expect(focused(player(`<div data-box="20 20 400 200"><button data-fl-node="play" data-box="20 20 400 200" style="${ring}">Play</button></div>`), 'button').around).toEqual([16, 16, 16, 16]);
    expect(focused(player(`<div data-box="28 28 384 184"><button data-fl-node="play" data-box="28 28 384 184" style="${ring}">Play</button></div>`), 'button').around).toBeNull();
  });
});

// Pre:  html as focused()'s; selector, when given, selects the element to measure instead of the focused one
// Post: returns cutIn() of it
const cut = (html, focus, selector) => {
  focused(html, focus);
  return cutIn(selector === undefined ? {} : { selector });
};
const clipping = (style, box, own = ring) => `<div id="fl-verify" data-box="0 0 800 400"><div data-fl-node="player" data-box="20 20 400 200" style="overflow-x:hidden;overflow-y:hidden;${style}"><button data-fl-node="play" data-box="${box}" style="${own}">Play</button></div></div>`;

describe('what cuts the ring (cutIn)', () => {
  it('measures how far a box that clips cuts the ring\'s outer edge, and names it', () => {
    // The ring's square corner lies 4 px past both edges: the farthest point.
    expect(cut(clipping('', '20 20 400 200'), 'button')).toEqual({ px: 5.66, by: 'player' });
    expect(cut(clipping('', '40 40 100 40'), 'button')).toEqual({ px: 0, by: null });
    expect(cut(clipping('', '20 20 400 200').replaceAll('overflow-x:hidden;overflow-y:hidden;', ''), 'button')).toEqual({ px: 0, by: null });
  });

  it('cuts a ring past the screen\'s side, and not past its top', () => {
    const loose = (box) => `<div id="fl-verify" data-box="0 0 800 400"><button data-fl-node="play" data-box="${box}" style="${ring}">Play</button></div>`;

    expect(cut(loose('700 20 100 40'), 'button')).toEqual({ px: 4, by: 'viewport' });
    expect(cut(loose('20 0 100 40'), 'button')).toEqual({ px: 0, by: null });
  });

  it('follows a clipping box\'s rounded corners: 1 px from its edge cut, 8 px clear, and cut in its corner where a straight edge test reads nothing', () => {
    expect(cut(clipping('border-radius:8px', '21 100 80 30'), 'button').px).toBe(3);
    expect(cut(clipping('border-radius:8px', '28 28 80 30'), 'button').px).toBe(0);
    // Its outer edge clears the player's straight edges by 2 px, but not the arc of its 24 px corner.
    expect(cut(clipping('border-radius:24px', '26 26 80 30'), 'button').px).toBeGreaterThan(7);
  });

  it('cuts an inside ring on a square element that fills a rounded box at its corners, and not once it takes the box\'s corners', () => {
    const inside = 'outline-style:solid;outline-width:2px;outline-offset:-2px;outline-color:rgb(12, 95, 214)';

    expect(cut(clipping('border-radius:10px', '20 20 400 200', inside), 'button').px).toBeGreaterThan(4);
    expect(cut(clipping('border-radius:10px', '20 20 400 200', `${inside};border-radius:10px`), 'button')).toEqual({ px: 0, by: null });
  });

  it('has nothing cut off an element with no outline, whatever its offset', () => {
    expect(cut(clipping('', '20 20 400 200', 'outline-style:none;outline-width:2px;outline-offset:2px'), 'button')).toEqual({ px: 0, by: null });
  });

  it('counts only a box that is the element\'s containing block or holds it, as CSS clips', () => {
    // An absolute button in a clipping wrapper, the wrapper static or positioned, inside a positioned parent.
    const absolute = (wrapper) => `<div id="fl-verify" data-box="0 0 800 400"><div data-fl-node="slide" data-box="20 20 400 200" style="position:relative"><div data-fl-node="track" data-box="20 20 400 200" style="overflow-x:hidden;overflow-y:hidden;${wrapper}"><button data-fl-node="next" data-box="380 100 40 40" style="position:absolute;${ring}">Next</button></div></div></div>`;
    // A fixed button in a positioned box that clips, the box transformed or not.
    const fixed = (box) => `<div id="fl-verify" data-box="0 0 800 400"><div data-fl-node="popup" data-box="20 20 400 200" style="position:relative;overflow-x:hidden;overflow-y:hidden;${box}"><button data-fl-node="close" data-box="380 20 40 40" style="position:fixed;${ring}">Close</button></div></div>`;

    expect(cut(absolute(''), 'button')).toEqual({ px: 0, by: null });
    expect(cut(absolute('position:relative'), 'button').by).toBe('track');
    expect(cut(fixed(''), 'button')).toEqual({ px: 0, by: null });
    expect(cut(fixed('transform:translateX(0px)'), 'button').by).toBe('popup');
  });

  it('measures the element a selector names, a label that draws a hidden input\'s ring, else the focused one', () => {
    const label = `<div id="fl-verify" data-box="0 0 800 400"><div data-fl-node="form" data-box="20 20 400 200" style="overflow-x:hidden;overflow-y:hidden"><input type="checkbox" id="agree" data-box="0 0 0 0"><label for="agree" data-box="20 60 100 20" style="${ring}">Agree</label></div></div>`;

    expect(cut(label, 'input', 'label[for="agree"]')).toEqual({ px: 4, by: 'form' });
    document.body.innerHTML = '';
    expect(cutIn({ selector: '#none' })).toBeNull();
  });
});

// Pre:  html as focused()'s; focus selects the element to focus
// Post: returns backdropIn() of it, the page's stack at a point being every element whose data-box holds it, the last
//       in document order on top, as happy-dom stacks nothing
const backdrop = (html, focus) => {
  focused(html, focus);
  document.elementsFromPoint = (x, y) => [...document.querySelectorAll('[data-box]')].filter((el) => {
    const [left, top, w, h] = el.dataset.box.split(' ').map(Number);
    return x >= left && x < left + w && y >= top && y < top + h;
  }).reverse();
  return backdropIn();
};
const navy = 'background-color:rgb(6, 44, 156)';

describe('what a focused element\'s ring sits on (backdropIn)', () => {
  it('names the node that paints under each side\'s ring, past one that paints nothing', () => {
    const read = backdrop(`<div id="fl-verify" data-box="0 0 800 400"><div data-fl-node="pill" data-box="0 0 400 100" style="${navy}"><div data-fl-node="row" data-box="0 0 400 100"><a href="#" data-fl-node="link" data-box="20 20 80 20" style="${ring}">Go</a></div></div></div>`, 'a');

    expect(read).toEqual({ top: { node: 'pill', media: false }, right: { node: 'pill', media: false }, bottom: { node: 'pill', media: false }, left: { node: 'pill', media: false } });
  });

  it('says an image, a video or a drawing under the ring is media', () => {
    const read = backdrop(`<div id="fl-verify" data-box="0 0 800 400"><div data-fl-node="hero" data-box="0 0 400 100"><img data-fl-node="hero.background" data-box="0 0 400 100" alt=""><a href="#" data-fl-node="link" data-box="20 20 80 20" style="${ring}">Go</a></div></div>`, 'a');

    expect(read.top).toEqual({ node: 'hero.background', media: true });
  });

  it('reads the element\'s own fill under a ring drawn inside it, and nothing where nothing paints', () => {
    const inside = 'outline-style:solid;outline-width:2px;outline-offset:-4px';
    const read = backdrop(`<div id="fl-verify" data-box="0 0 800 400"><button data-fl-node="play" data-box="20 20 80 40" style="${inside};${navy}">Play</button><a href="#" data-fl-node="more" data-box="200 20 80 20" style="${ring}">More</a></div>`, 'button');

    expect(read.left).toEqual({ node: 'play', media: false });
    expect(backdrop(`<div id="fl-verify" data-box="0 0 800 400"><a href="#" data-fl-node="more" data-box="200 20 80 20" style="${ring}">More</a></div>`, 'a')).toEqual({ top: null, right: null, bottom: null, left: null });
  });
});
