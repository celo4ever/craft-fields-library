import { describe, expect, it } from 'vitest';
import { lowestQuality } from '../../scripts/media-quality/measure.mjs';

/**
 * @pre scores maps a quality to an image's score at it.
 * @post Returns its scored encodes at width, sharp YUV off, of the given class.
 * @param {string} image
 * @param {number} width
 * @param {Record<number, number>} scores
 * @param {string} [kind]
 */
function encodes(image, width, scores, kind = 'graphic') {
  return Object.entries(scores).map(([q, score]) => ({ image, class: kind, width, q: Number(q), sharp: false, score, bytes: 1000 }));
}

describe('the lowest quality of a class', () => {
  it('is the one its worst image needs, not the one its average reaches', () => {
    const rows = [
      ...encodes('graphic/a.png', 1440, { 70: 91, 80: 95, 90: 98 }),
      ...encodes('graphic/b.png', 1440, { 70: 84, 80: 89.9, 90: 92 }),
      ...encodes('graphic/c.png', 1440, { 70: 99, 80: 99, 90: 99 }),
    ];

    expect(lowestQuality(rows, 90)).toEqual([
      { class: 'graphic', sharp: false, q: 90, worst: { image: 'graphic/b.png', width: 1440, score: 92 } },
    ]);
  });

  it('is none where an image never reaches the threshold', () => {
    const rows = [...encodes('graphic/a.png', 480, { 90: 95, 100: 100 }), ...encodes('graphic/b.png', 480, { 90: 80, 100: 88 })];

    expect(lowestQuality(rows, 90)).toEqual([{ class: 'graphic', sharp: false, q: null, worst: { image: 'graphic/b.png', width: 480, score: 88 } }]);
  });

  it('counts an image only at the widths it was measured at, which never pass its own', () => {
    const rows = [
      ...encodes('graphic/wide.png', 480, { 75: 91, 85: 93 }),
      ...encodes('graphic/wide.png', 3840, { 75: 90.5, 85: 94 }),
      ...encodes('graphic/narrow.png', 480, { 75: 92, 85: 96 }),
    ];

    expect(lowestQuality(rows, 90)[0]?.q).toBe(75);
  });

  it('keeps each class and each sharp YUV setting apart', () => {
    const rows = [
      ...encodes('photo/a.jpg', 1440, { 70: 91, 80: 95 }, 'photo'),
      ...encodes('graphic/a.png', 1440, { 70: 85, 80: 92 }),
      ...encodes('graphic/a.png', 1440, { 70: 90, 80: 94 }).map((row) => ({ ...row, sharp: true })),
    ];

    expect(lowestQuality(rows, 90).map(({ class: kind, sharp, q }) => [kind, sharp, q])).toEqual([
      ['graphic', false, 80],
      ['graphic', true, 70],
      ['photo', false, 70],
    ]);
  });
});
