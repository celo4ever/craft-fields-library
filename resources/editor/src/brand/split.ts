/**
 * The headline split of the motion system's entrance (docs/specs/MOTION-SYSTEM.md §6), as PHP
 * render\HeadlineSplit::split() writes it for the site, so the Motion tab's mock enters as the site does
 * (tests/fixtures/brand/headline-split.json holds both to the same output).
 */

/** How a headline is split: into letters or into words. */
export type SplitMode = 'chars' | 'words';

/** HTML's whitespace, which collapses between words; a no-break space is not in it. */
const BREAKS = /([ \t\n\r\f]+)/;
const graphemes = new Intl.Segmenter(undefined, { granularity: 'grapheme' });

/**
 * @pre html is inline HTML (phrasing elements and text), as fl.inline() prints a heading's text.
 * @post Returns html unchanged when it holds no text; else <span class="fl-sys-split" aria-hidden="true"> holding it
 *       with each text run split, then <span class="fl-sys-sr"> holding html as it was. 'chars': each word a .fl-sys-w
 *       span of .fl-sys-c spans, one per grapheme; 'words': each word a .fl-sys-w span. Each indexed span carries
 *       --fl-sys-i, counted across the headline from 0; a run of whitespace is one uncounted space.
 */
export function splitHeadline(html: string, mode: SplitMode): string {
  if (decode(html.replace(/<[^>]*>/g, '')).replace(/^[ \t\n\r\f]+|[ \t\n\r\f]+$/g, '') === '') {
    return html;
  }
  let index = 0;
  let out = '';
  for (const part of html.split(/(<[^>]*>)/).filter((p) => p !== '')) {
    if (part.startsWith('<')) {
      out += part;
      continue;
    }
    for (const chunk of decode(part).split(BREAKS).filter((c) => c !== '')) {
      if (/^[ \t\n\r\f]+$/.test(chunk)) {
        out += ' ';
      } else if (mode === 'words') {
        out += `<span class="fl-sys-w" style="--fl-sys-i:${index++}">${escape(chunk)}</span>`;
      } else {
        let letters = '';
        for (const { segment } of graphemes.segment(chunk)) {
          letters += `<span class="fl-sys-c" style="--fl-sys-i:${index++}">${escape(segment)}</span>`;
        }
        out += `<span class="fl-sys-w">${letters}</span>`;
      }
    }
  }

  return `<span class="fl-sys-split" aria-hidden="true">${out}</span><span class="fl-sys-sr">${html}</span>`;
}

/**
 * @pre A document is available.
 * @post Returns text with its character references decoded.
 */
function decode(text: string): string {
  if (!text.includes('&')) {
    return text;
  }
  const area = document.createElement('textarea');
  area.innerHTML = text;

  return area.value;
}

/**
 * @pre none.
 * @post Returns text with HTML's special characters escaped as PHP's htmlspecialchars (ENT_QUOTES | ENT_HTML5) does.
 */
function escape(text: string): string {
  return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&apos;');
}
