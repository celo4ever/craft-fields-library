/**
 * The Motion tab's camera over its mock (docs/specs/MOTION-SYSTEM.md §8): the spotlight, the viewfinder and the scroll
 * to a part, the demos each part plays, and what the site's runtime would do on the mock (the scroll indicator's
 * progress, the glide of the scroll pace, the When in view marks), driven here so the stage needs no runtime module.
 * The prototype's step 05 is the reference for every timing (vibe_tool.js applyCamera(), the play*Demo() functions).
 */
import { DEMO_HOVER, actionsHtml, darkActionsHtml, headlineHtml, indicatorHtml, linksHtml, mockBody } from './motionMock';
import { motionChoices, motionValues, viewTransitionInForce } from './motionValues';
import type { Zone } from './motionTab';
import type { BrandModel, MotionSample } from './types';

/** What the camera asks of its stage. */
export interface CameraHost {
  /** The draft the mock plays. */
  readonly model: () => BrandModel;
  /** A part of the mock was clicked: the zone it shows, or null for a part no group aims at. */
  readonly onPart: (zone: Zone | null) => void;
}

/** The camera over one mock document. */
export interface Camera {
  /** Writes the texts and the markup the choices change (the split, the roll's layers, the indicator). */
  render(texts: MotionSample): void;
  /** Spotlights the zone's part, moves the viewfinder to it and scrolls to it; with demo, as before its demo plays. */
  aim(zone: Zone, demo: boolean): void;
  /** Plays the zone's demo; for the overview the headline's entrance. */
  play(zone: Zone): void;
  /** Stops every demo, glide, listener and observer. */
  destroy(): void;
}

/** The part of the mock a click on it aims at. */
const PART_ZONES: Readonly<Record<string, Zone>> = { nav: 'nav', hero: 'title', actions: 'button', progress: 'progress', rows: 'rows', showcase: 'frame' };

/** The items motion.js counts among those of their list entering together (HOOKS.md §19), and the property it writes. */
const LISTED = '[class*="fl-motion-stagger-"]';
const STAGGERED = `${LISTED}, .fl-role-media, .fl-role-block`;
const INDEX = '--fl-motion-index';
/** How far a rolling node's layers travel: the runtime's fx.js TRAVEL, which the mock, running no runtime, sets itself. */
const TRAVEL = '--fl-fx-travel';

/**
 * @pre doc is the mock's document (mockDocument() loaded), win its window.
 * @post Returns the camera over it: its body written on the first render(), its listeners on.
 */
export function createCamera(doc: Document, win: Window & typeof globalThis, host: CameraHost): Camera {
  const timers: Array<ReturnType<typeof setTimeout>> = [];
  let demoRun = 0;
  const reduced = win.matchMedia?.('(prefers-reduced-motion: reduce)') ?? null;
  let rendered: { texts: MotionSample; entrance: string; roll: boolean; buttonRoll: boolean; indicator: string } | null = null;
  let observer: IntersectionObserver | null = null;
  let target = 0;
  let current = 0;
  let glide: number | null = null;
  let glideStep: number | null = null;
  let sweeping = false;
  let sweepAnimation: Animation | null = null;
  let aimed: Zone = 'overview';
  let resizeTimer: ReturnType<typeof setTimeout> | null = null;

  const q = <T extends Element = HTMLElement>(selector: string): T | null => doc.querySelector<T>(selector);
  const qa = <T extends Element = HTMLElement>(selector: string): T[] => Array.from(doc.querySelectorAll<T>(selector));
  const values = (): ReturnType<typeof motionValues> => motionValues(host.model());
  const choices = (): ReturnType<typeof motionChoices> => motionChoices(host.model());
  const still = (): boolean => reduced?.matches === true;
  const later = (ms: number, fn: () => void): void => {
    timers.push(setTimeout(fn, ms));
  };
  const reflow = (el: HTMLElement): void => {
    void el.offsetWidth;
  };
  // A padded button's label must rise its whole height, as fx.js measures it on the site as a pointer or a focus enters.
  const measure = (el: HTMLElement): void => {
    el.style.setProperty(TRAVEL, `${el.offsetHeight}px`);
  };
  const onEnter = (event: Event): void => {
    const el = event.target instanceof win.Element ? event.target.closest<HTMLElement>('.fx-text-swap') : null;
    if (el !== null) {
      measure(el);
    }
  };

  /**
   * @pre none.
   * @post Returns the glide's step: the pace's (smooth, inertia) while motion is not reduced, else 1 (a jump).
   */
  function pace(): number {
    const chosen = choices().scrollPace;
    if (still() || (chosen !== 'smooth' && chosen !== 'inertia')) {
      return 1;
    }
    return Number(values()[chosen === 'smooth' ? 'paceSmooth' : 'paceInertia']);
  }

  /** @post Returns the mock's scrollable height. */
  function maxScroll(): number {
    const root = doc.scrollingElement ?? doc.documentElement;
    return Math.max(0, root.scrollHeight - (win.innerHeight || root.clientHeight));
  }

  /** @post Returns the mock's scroll position. */
  function scrollTop(): number {
    return (doc.scrollingElement ?? doc.documentElement).scrollTop;
  }

  /**
   * @pre none.
   * @post Every indicator of the mock shows the scroll's progress, as progress.js would: --fl-scroll-progress (0–1)
   *       and the percent text with two digits; left alone while the progress demo sweeps.
   */
  function progress(): void {
    if (sweeping) {
      return;
    }
    const max = maxScroll();
    const ratio = max > 0 ? Math.min(1, Math.max(0, scrollTop() / max)) : 0;
    for (const el of qa('[data-fl-scroll-progress]')) {
      el.style.setProperty('--fl-scroll-progress', ratio.toFixed(4));
      const text = el.querySelector('.fl-sys-progress-text');
      if (text !== null) {
        text.textContent = `${String(Math.round(ratio * 100)).padStart(2, '0')}%`;
      }
    }
  }

  /** @post The glide stops where it is. */
  function stopGlide(): void {
    if (glide !== null) {
      win.cancelAnimationFrame(glide);
      glide = null;
    }
    glideStep = null;
  }

  /**
   * @pre none.
   * @post One frame of the glide: current += (target − current) × step, landing under 0.6px (pace.js's rule).
   */
  function glideFrame(): void {
    const step = glideStep ?? pace();
    const diff = target - current;
    if (step >= 0.99 || Math.abs(diff) < 0.6) {
      current = target;
      win.scrollTo(0, current);
      stopGlide();
      return;
    }
    current += diff * step;
    win.scrollTo(0, current);
    glide = win.requestAnimationFrame(glideFrame);
  }

  /**
   * @pre y is a scroll position; step, when given, the glide's step in place of the pace's.
   * @post The mock scrolls to y, held to its height: at once when instant or the step is 1, else gliding there.
   */
  function scrollTo(y: number, instant: boolean, step: number | null = null): void {
    const to = Math.max(0, Math.min(maxScroll(), y));
    if (instant || (step ?? pace()) >= 0.99) {
      stopGlide();
      target = current = to;
      win.scrollTo(0, to);
      progress();
      return;
    }
    target = to;
    current = scrollTop();
    glideStep = step;
    if (glide === null) {
      glide = win.requestAnimationFrame(glideFrame);
    }
  }

  /**
   * @pre el is a node of the mock's stage.
   * @post Returns its box from the stage's top left, by its offsets (a transform, such as the scrub's, never moves it).
   */
  function box(el: HTMLElement): { top: number; left: number; width: number; height: number } {
    const stage = q('[data-mock-stage]');
    let top = 0;
    let left = 0;
    for (let node: HTMLElement | null = el; node && node !== stage; node = node.offsetParent as HTMLElement | null) {
      top += node.offsetTop;
      left += node.offsetLeft;
    }
    return { top, left, width: el.offsetWidth, height: el.offsetHeight };
  }

  /**
   * @pre none.
   * @post Returns the node the viewfinder frames for the zone, or null for one it does not frame (overview, scroll,
   *       viewport, progress): the nav, the hero's button, the headline, the rows, and for the reveal the hero's
   *       picture or, while it scrubs, the showcase.
   */
  function framed(zone: Zone): HTMLElement | null {
    if (zone === 'nav') {
      return q('[data-part="nav"]');
    }
    if (zone === 'button') {
      return q('[data-mock-button]');
    }
    if (zone === 'title') {
      return q('[data-mock-headline]');
    }
    if (zone === 'rows') {
      return q('[data-mock-rows]');
    }
    if (zone === 'frame') {
      return choices().scrollReveal === 'scrub' ? q('[data-part="showcase"]') : q('[data-mock-frame]');
    }
    return null;
  }

  function aim(zone: Zone, demo: boolean): void {
    aimed = zone;
    const body = doc.body;
    const viewfinder = q('[data-mock-focus]');
    const spot = zone === 'overview' || zone === 'scroll' ? null : zone;
    if (spot === null) {
      delete body.dataset.focus;
    } else {
      body.dataset.focus = spot;
    }
    body.dataset.reveal = choices().scrollReveal;
    const el = framed(zone);
    if (el === null || viewfinder === null) {
      viewfinder?.removeAttribute('data-visible');
      if (zone === 'overview' && !demo) {
        scrollTo(0, false);
      }
      return;
    }
    const r = box(el);
    const stageWidth = q('[data-mock-stage]')?.offsetWidth ?? 0;
    const pad = 6;
    const top = Math.max(2, r.top - pad);
    const left = Math.max(2, r.left - pad);
    viewfinder.style.top = `${top}px`;
    viewfinder.style.left = `${left}px`;
    viewfinder.style.width = `${Math.min(Math.max(0, stageWidth - left - 2), Math.max(28, r.width + pad * 2))}px`;
    viewfinder.style.height = `${Math.max(20, r.height + pad * 2)}px`;
    viewfinder.setAttribute('data-visible', '');
    if (zone === 'frame' && demo && choices().scrollReveal === 'scrub') {
      return;
    }
    const viewport = win.innerHeight || 420;
    scrollTo(zone === 'nav' || zone === 'title' ? 0 : r.top - (viewport - Math.min(r.height, viewport - 40)) / 2, false);
  }

  /**
   * @pre none.
   * @post The demos stop where they leave the mock as a visitor would find it: no timer, no node hovered, the headline
   *       and the hero's picture released, the indicator following the scroll, the page's own view.
   */
  function clearDemos(): void {
    demoRun += 1;
    while (timers.length > 0) {
      clearTimeout(timers.pop());
    }
    for (const el of qa(`[${DEMO_HOVER}]`)) {
      el.removeAttribute(DEMO_HOVER);
    }
    for (const el of qa('[data-mock-headline][data-fl-motion], [data-mock-frame][data-fl-motion]')) {
      el.setAttribute('data-fl-in-view', '');
    }
    if (sweeping) {
      sweepAnimation?.cancel();
      sweepAnimation = null;
      sweeping = false;
      progress();
    }
    const view = q('[data-mock-view]');
    if (view !== null) {
      view.hidden = true;
    }
  }

  /**
   * @pre none.
   * @post The headline enters again as on a page's first paint: held with its hook, then released 30ms later.
   */
  function headline(): void {
    const el = q('[data-mock-headline]');
    if (el === null) {
      return;
    }
    el.classList.remove('fl-role-headline');
    el.removeAttribute('data-fl-in-view');
    reflow(el);
    el.setAttribute('data-fl-motion', '');
    el.classList.add('fl-role-headline');
    later(30, () => el.setAttribute('data-fl-in-view', ''));
  }

  /**
   * @pre none.
   * @post The nodes there are are hovered in turn, the first at once, a step of the hover's time plus 260ms (380–720)
   *       each; cleared a step and 120ms after the last.
   */
  function hoverInTurn(nodes: ReadonlyArray<HTMLElement | null | undefined>): void {
    const shown = nodes.filter((el): el is HTMLElement => el !== null && el !== undefined);
    // A demo hovers by attribute, so no pointer enters to measure a rolling node.
    shown.filter((el) => el.classList.contains('fx-text-swap')).forEach(measure);
    const step = Math.max(380, Math.min(720, Number(values().navMs) + 260));
    shown[0]?.setAttribute(DEMO_HOVER, '');
    shown.slice(1).forEach((el, i) => {
      later(step * (i + 1), () => {
        shown[i]?.removeAttribute(DEMO_HOVER);
        el.setAttribute(DEMO_HOVER, '');
      });
    });
    later(step * shown.length + 120, () => shown.at(-1)?.removeAttribute(DEMO_HOVER));
  }

  /**
   * @pre none.
   * @post The menu's second link is hovered, then its third, then the hero's link a Link style dresses (hoverInTurn()).
   */
  function nav(): void {
    const links = qa('[data-mock-link]');
    hoverInTurn([links[1], links[2], q('[data-mock-cta]')]);
  }

  /**
   * @pre none.
   * @post The hero's button is hovered for a step (hoverInTurn()).
   */
  function button(): void {
    hoverInTurn([q('[data-mock-button]')]);
  }

  /**
   * @pre none.
   * @post The rows are hovered in turn, a step of the menu's time plus 280ms (420–780) each; cleared a step and 120ms
   *       after the last.
   */
  function rows(): void {
    const items = qa('[data-mock-rows] > .m-row');
    const step = Math.max(420, Math.min(780, Number(values().navMs) + 280));
    items[0]?.setAttribute(DEMO_HOVER, '');
    items.slice(1).forEach((row, i) => {
      later(step * (i + 1), () => {
        items[i]?.removeAttribute(DEMO_HOVER);
        row.setAttribute(DEMO_HOVER, '');
      });
    });
    later(step * items.length + 120, () => items.forEach((row) => row.removeAttribute(DEMO_HOVER)));
  }

  /**
   * @pre none.
   * @post The indicator sweeps for 1250ms: its --fl-scroll-progress (a registered number, mockDocument()) a line or a
   *       bar 0.02 → 1 at 75% → 0.68, the rail 0.04 → 1 → 0.68, on the rhythm's curve, so the fill scales and its
   *       corners follow as the scroll draws them; the percentage counts 08% to 100% and back to 62%, 175ms a step;
   *       then it follows the scroll again.
   */
  function sweep(): void {
    const indicator = choices().scrollIndicator;
    const fill = q('.fl-sys-progress-fill');
    const text = q('.fl-sys-progress-text');
    if (fill === null && text === null) {
      return;
    }
    sweeping = true;
    const bar = fill?.closest<HTMLElement>('[data-fl-scroll-progress]') ?? null;
    if (bar !== null && typeof bar.animate === 'function' && !still()) {
      const from = indicator === 'rail' ? 0.04 : 0.02;
      sweepAnimation = bar.animate(
        [
          { '--fl-scroll-progress': String(from), offset: 0 },
          { '--fl-scroll-progress': '1', offset: 0.75 },
          { '--fl-scroll-progress': '0.68', offset: 1 },
        ],
        { duration: 1250, easing: String(values().ease) },
      );
    }
    if (text !== null) {
      ['08%', '24%', '48%', '76%', '94%', '100%', '62%'].forEach((value, i) => later(i * 175, () => (text.textContent = value)));
    }
    later(1250, () => {
      sweeping = false;
      sweepAnimation = null;
      progress();
    });
  }

  /**
   * @pre none.
   * @post The mock jumps to its top, glides to 56% of its height 90ms later and back to the top at 1450, 1050 or
   *       680ms (inertia, smooth, native).
   */
  function pacing(): void {
    const chosen = choices().scrollPace;
    scrollTo(0, true);
    later(90, () => scrollTo(Math.round(maxScroll() * 0.56), false));
    later(chosen === 'inertia' ? 1450 : chosen === 'smooth' ? 1050 : 680, () => scrollTo(0, false));
  }

  /**
   * @pre none.
   * @post With scrub, the showcase's picture is scrolled from 92% to 24% of the viewport (a jump, then a glide 120ms
   *       later, at the gentle step while the pace is native so the scale is seen); else the hero's picture and the
   *       three figures are held out of view with their hook and released 60ms later, from the top of the mock, the
   *       picture with its index 0 and the figures 1–3, in the page's order.
   */
  function reveal(): void {
    const option = choices().scrollReveal;
    if (option === 'scrub') {
      const story = q('[data-mock-story]');
      if (story === null) {
        return;
      }
      const top = box(story).top;
      const viewport = win.innerHeight || 420;
      scrollTo(Math.max(0, top - viewport * 0.92), true);
      later(120, () => scrollTo(Math.max(0, top - viewport * 0.24), false, pace() >= 0.99 && !still() ? Number(values().paceSmooth) : null));
      return;
    }
    scrollTo(0, false);
    const picture = q('[data-mock-frame]');
    if (picture === null || option === 'none' || option === 'auto') {
      return;
    }
    // The hero's picture and the three figures below it enter together, one after another in the page's order, as
    // motion.js counts the Brand's reveal parts that come into view in one report.
    const figures = qa('[data-part="stats"] > .fl-role-block');
    [picture, ...figures].forEach((el) => {
      el.style.transition = 'none';
      el.setAttribute('data-fl-motion', '');
      el.removeAttribute('data-fl-in-view');
    });
    [picture, ...figures].forEach((el, i) => el.style.setProperty(INDEX, String(i)));
    reflow(picture);
    [picture, ...figures].forEach((el) => {
      el.style.transition = '';
    });
    later(60, () => [picture, ...figures].forEach((el) => el.setAttribute('data-fl-in-view', '')));
  }

  /**
   * @pre none.
   * @post The mock changes to its «<site> · New view» in a same-document view transition (the system's rules play on
   *       it, or the page transition's), and back once the entrance and 260ms have passed; without view transitions, or
   *       with the instant one or reduced motion, it changes at once.
   */
  function transition(): void {
    const view = q('[data-mock-view]');
    if (view === null) {
      return;
    }
    const start = (doc as Document & { startViewTransition?: (update: () => void) => { finished?: Promise<unknown> } | undefined }).startViewTransition;
    const moving = typeof start === 'function' && viewTransitionInForce(host.model()) !== 'instant' && !still();
    const swap = (show: boolean): void => {
      view.hidden = !show;
    };
    const change = (show: boolean, then: () => void = () => {}): void => {
      if (moving && start !== undefined) {
        afterTransitions(() => {
          start.call(doc, () => swap(show));
          then();
        });
      } else {
        swap(show);
        then();
      }
    };
    change(true, () => later(Math.max(260, Number(values().enterMs) + 260), () => change(false)));
  }

  /**
   * @pre none.
   * @post fn runs once every CSS transition running in the mock has ended, at once when none runs, unless another demo
   *       starts first. Some Chromium builds crash the page when a same-document view transition starts in a frame while
   *       CSS transitions run in it (measured on 159.0.8154.6, Playwright's, with the camera's focus still fading as the
   *       demo begins; not on Chrome 159.0.8154.113, Brave 150 or WebKit), and the view changes once the camera has
   *       settled.
   */
  function afterTransitions(fn: () => void): void {
    const Transition = (win as { CSSTransition?: typeof CSSTransition }).CSSTransition;
    const running = typeof doc.getAnimations === 'function' && Transition !== undefined
      ? doc.getAnimations().filter((animation) => animation instanceof Transition && animation.playState === 'running')
      : [];
    if (running.length === 0) {
      fn();
      return;
    }
    const run = demoRun;
    void Promise.all(running.map((animation) => animation.finished.catch(() => undefined))).then(() => {
      if (run === demoRun) {
        fn();
      }
    });
  }

  function play(zone: Zone): void {
    clearDemos();
    if (zone === 'overview' || zone === 'title') {
      headline();
    } else if (zone === 'nav') {
      nav();
    } else if (zone === 'button') {
      button();
    } else if (zone === 'rows') {
      rows();
    } else if (zone === 'progress') {
      sweep();
    } else if (zone === 'scroll') {
      pacing();
    } else if (zone === 'frame') {
      reveal();
    } else {
      transition();
    }
  }

  /**
   * @pre none.
   * @post Each node with a When in view hook is marked data-fl-in-view once it is seen, as motion.js marks it (10% off
   *       the viewport's bottom, 15% of it showing), a staggered one with its index among its list's items entering in
   *       the same report; every one at once without IntersectionObserver.
   */
  function observe(): void {
    observer?.disconnect();
    const hooked = qa('[data-fl-motion]');
    if (typeof win.IntersectionObserver !== 'function') {
      hooked.forEach((el) => el.setAttribute('data-fl-in-view', ''));
      return;
    }
    observer = new win.IntersectionObserver(
      (entries, seen) => {
        // A staggered item's place among those entering in the same report, as motion.js writes it: a preset's Stagger
        // among its list's items, a part of the Brand's reveal among every such part.
        const batch = new Map<Element | Document | null, number>();
        for (const entry of entries) {
          if (entry.isIntersecting) {
            if (entry.target.matches(STAGGERED)) {
              const list = entry.target.matches(LISTED) ? entry.target.parentElement : doc;
              const index = batch.get(list) ?? 0;
              batch.set(list, index + 1);
              (entry.target as HTMLElement).style.setProperty(INDEX, String(index));
            }
            entry.target.setAttribute('data-fl-in-view', '');
            seen.unobserve(entry.target);
          }
        }
      },
      { rootMargin: '0px 0px -10% 0px', threshold: 0.15 },
    );
    hooked.forEach((el) => observer?.observe(el));
  }

  function render(texts: MotionSample): void {
    const { titleEntrance: entrance, navHover, buttonHover, scrollIndicator: indicator } = choices();
    const roll = navHover === 'roll';
    const buttonRoll = buttonHover === 'roll';
    const body = doc.body;
    if (rendered === null) {
      body.innerHTML = mockBody(texts, entrance, roll, indicator, buttonRoll);
      observe();
    } else {
      if (rendered.texts.headline !== texts.headline || rendered.entrance !== entrance) {
        const el = q('[data-mock-headline]');
        if (el !== null) {
          el.innerHTML = headlineHtml(texts.headline, entrance);
        }
      }
      if (rendered.texts.links.join('\n') !== texts.links.join('\n') || rendered.roll !== roll) {
        const menu = q('[data-mock-links]');
        const at = qa('[data-mock-link]').findIndex((l) => l.getAttribute('aria-current') === 'page');
        if (menu !== null) {
          menu.innerHTML = linksHtml(texts.links, Math.max(0, at), roll);
        }
      }
      if (rendered.roll !== roll || rendered.buttonRoll !== buttonRoll) {
        const actions = q('[data-mock-actions]');
        if (actions !== null) {
          actions.innerHTML = actionsHtml(roll, buttonRoll);
        }
        const darkActions = q('[data-mock-dark-actions]');
        if (darkActions !== null) {
          darkActions.innerHTML = darkActionsHtml(roll, buttonRoll);
        }
      }
      if (rendered.indicator !== indicator) {
        const slot = q('[data-mock-indicator]');
        if (slot !== null) {
          slot.innerHTML = indicatorHtml(indicator);
        }
      }
      if (rendered.texts.name !== texts.name) {
        for (const el of qa('[data-mock-home], [data-mock-footer]')) {
          el.textContent = texts.name;
        }
        const view = q('[data-mock-view]');
        if (view !== null) {
          view.textContent = `${texts.name} · New view`;
        }
      }
    }
    rendered = { texts, entrance, roll, buttonRoll, indicator };
    body.dataset.reveal = choices().scrollReveal;
    progress();
  }

  function onScroll(): void {
    if (glide === null) {
      current = target = scrollTop();
    }
    progress();
  }

  function onWheel(event: WheelEvent): void {
    const step = pace();
    if (step >= 0.99 || event.ctrlKey || maxScroll() <= 0) {
      return;
    }
    event.preventDefault();
    if (glide === null) {
      current = target = scrollTop();
    }
    const delta = event.deltaMode === 1 ? event.deltaY * 24 : event.deltaY;
    target = Math.max(0, Math.min(maxScroll(), target + delta * 0.95));
    glideStep = null;
    if (glide === null) {
      glide = win.requestAnimationFrame(glideFrame);
    }
  }

  function onClick(event: MouseEvent): void {
    const el = event.target instanceof win.Element ? event.target : null;
    const link = el?.closest('[data-mock-link]') ?? null;
    if (link !== null) {
      event.preventDefault();
      for (const other of qa('[data-mock-link]')) {
        other.removeAttribute('aria-current');
      }
      link.setAttribute('aria-current', 'page');
      clearDemos();
      transition();
      return;
    }
    if (el?.closest('a') != null) {
      event.preventDefault();
    }
    const part = el?.closest('[data-part]')?.getAttribute('data-part') ?? null;
    if (part !== null) {
      host.onPart(PART_ZONES[part] ?? null);
    }
  }

  function onResize(): void {
    if (resizeTimer !== null) {
      clearTimeout(resizeTimer);
    }
    resizeTimer = setTimeout(() => {
      resizeTimer = null;
      if (aimed !== 'overview') {
        aim(aimed, false);
      }
    }, 90);
  }

  win.addEventListener('scroll', onScroll, { passive: true });
  win.addEventListener('wheel', onWheel, { passive: false });
  win.addEventListener('resize', onResize);
  doc.addEventListener('click', onClick);
  doc.addEventListener('mouseover', onEnter);
  doc.addEventListener('focusin', onEnter);

  return {
    render,
    aim,
    play,
    destroy(): void {
      clearDemos();
      stopGlide();
      observer?.disconnect();
      if (resizeTimer !== null) {
        clearTimeout(resizeTimer);
      }
      win.removeEventListener('scroll', onScroll);
      win.removeEventListener('wheel', onWheel);
      win.removeEventListener('resize', onResize);
      doc.removeEventListener('click', onClick);
      doc.removeEventListener('mouseover', onEnter);
      doc.removeEventListener('focusin', onEnter);
    },
  };
}
