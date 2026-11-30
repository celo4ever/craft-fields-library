import { describe, expect, it } from 'vitest';
import { publishedAssets } from '../../resources/build/published-assets.js';

/**
 * @pre files are a bundle's entries ({fileName, type?, source?, originalFileNames?}, an asset unless typed);
 *      manifest is the build's manifest option.
 * @post Returns the error the guard raises for them, or null when it lets them through.
 * @param {Array<Record<string, unknown>>} files
 * @param {boolean | string} [manifest]
 * @returns {string | null}
 */
function check(files, manifest = 'manifest.json') {
  const plugin = publishedAssets();
  plugin.configResolved({ build: { manifest } });
  const bundle = Object.fromEntries(files.map((file) => [file.fileName, { type: 'asset', ...file }]));
  try {
    plugin.generateBundle.call({ error: (message) => { throw new Error(message); } }, {}, bundle);

    return null;
  } catch (error) {
    return error.message;
  }
}

describe('the site build publishes only its code, images and fonts (published-assets)', () => {
  it('lets the build\'s own code, its manifest, images and fonts through', () => {
    expect(check([
      { fileName: 'assets/app-1.js', type: 'chunk' },
      { fileName: 'assets/app-1.css', source: '.a{background:url(data:image/png;base64,AA)}.b{src:url("data:font/woff2;base64,AA")}.c{background:url(/dist/assets/x-1.webp)}' },
      { fileName: 'assets/x-1.webp', source: new Uint8Array([1]) },
      { fileName: 'assets/f-1.woff2', source: new Uint8Array([1]) },
      { fileName: 'assets/app-1.css.map', source: '{}' },
      { fileName: 'manifest.json', source: '{}' },
    ])).toBeNull();
    expect(check([{ fileName: '.vite/manifest.json', source: '{}' }], true)).toBeNull();
  });

  it('fails on a CSS data: URI that is no image or font, as a .env a url() names comes out inlined', () => {
    expect(check([{ fileName: 'assets/app-1.css', source: '.x{background-image:url(data:application/octet-stream;base64,RFVNTVk=)}' }]))
      .toBe('assets/app-1.css inlines a application/octet-stream data: URI: a url() of the CSS names a file that is no image or font, and the site build publishes nothing else.');
    expect(check([{ fileName: 'assets/app-1.css', source: new TextEncoder().encode(".x{--y:url( 'data:text/plain;base64,AA')}") }]))
      .toContain('inlines a text/plain data: URI');
  });

  it('fails on a JS file a url() emitted, since the build\'s own JS is always chunks (SECURITY-REVIEW-2026-11.md F3)', () => {
    expect(check([{ fileName: 'assets/outside-1.js', source: 'X', originalFileNames: ['/tmp/outside.js'] }]))
      .toBe('assets/outside-1.js (from /tmp/outside.js) is a JS file a url() of the CSS emitted: the build\'s own JS is its chunks, and the site build publishes nothing else.');
    expect(check([{ fileName: 'assets/outside-1.js.map', source: '{}' }])).toContain('is a source map of nothing the build made');
    expect(check([{ fileName: 'assets/app-1.js', type: 'chunk' }, { fileName: 'assets/app-1.js.map', source: '{}' }])).toBeNull();
  });

  it('fails on an emitted file that is no image or font, naming where it came from', () => {
    expect(check([{ fileName: 'assets/.env-1', source: 'X', originalFileNames: ['.env'] }]))
      .toBe('assets/.env-1 (from .env) is no image or font: a url() of the CSS names another file, and the site build publishes nothing else.');
    expect(check([{ fileName: 'manifest.json', source: '{}' }], false)).toContain('manifest.json is no image or font');
  });
});
